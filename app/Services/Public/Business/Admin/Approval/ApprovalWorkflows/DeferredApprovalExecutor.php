<?php
namespace App\Services\Public\Business\Admin\Approval\ApprovalWorkflows;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Execute a queued, originally authorized route only AFTER its final human approval.
 * Replaying reuses the original Laravel controller/service (no parallel sales/stock logic).
 */
class DeferredApprovalExecutor
{
    public function execute(ApprovalRequest $queue, Business $business): void
    {
        $deferred=DB::table('approval_deferred_actions')->where('business_id',$business->id)
            ->where('approval_request_id',$queue->id)->lockForUpdate()->first();
        if (!$deferred || $deferred->approval_status !== 'Pending' || $deferred->executed_at) {
            throw ValidationException::withMessages(['decision'=>t('The queued action has already been processed.', 'আবেদনটি আগেই প্রক্রিয়াকৃত।')]);
        }
        if (in_array($deferred->route_name, \App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry::routes(),true)) {
            throw ValidationException::withMessages(['decision'=>'This legacy document request cannot be replayed after the upgrade. Cancel and resubmit the document.']);
        }
        if(app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->multiple($business))throw ValidationException::withMessages(['decision'=>'Legacy approval cannot safely replay in a multi-branch business. Reject or cancel this request; no source operation was executed.']);
        if((int)$deferred->requested_by!==(int)$queue->requested_by||$queue->subject_table!=='approval_deferred_actions'||(string)$deferred->id!==(string)$queue->subject_id)throw ValidationException::withMessages(['decision'=>'Legacy request identity mismatch.']);
        $original=BusinessUser::with('role')->where('business_id',$business->id)
            ->where('is_active',true)->where('approval_status','Approved')->find($deferred->requested_by);
        if (!$original) throw ValidationException::withMessages(['decision'=>t('Original requester is no longer active.', 'মূল আবেদনকারী এখন সক্রিয় নন।')]);
        app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->assertBusinessWide($business,$original);
        $params=json_decode($deferred->route_parameters, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($params) || ($params['business']??null) !== $business->domain) {
            throw ValidationException::withMessages(['decision'=>t('Original business scope does not match.', 'আবেদনের বিজনেস স্কোপ মিলছে না।')]);
        }
        $route=Route::getRoutes()->getByName($deferred->route_name);
        if (!$route || !str_starts_with($deferred->route_name,'business.admin.') || str_starts_with($deferred->route_name,'business.admin.approval.')) {
            throw ValidationException::withMessages(['decision'=>t('The original route is no longer available.', 'মূল রুটটি আর পাওয়া যাচ্ছে না।')]);
        }
        if (str_contains($deferred->route_name, '.logistics.courier.') || str_contains($deferred->route_name, '.online-orders.fulfillment.courier.')) {
            throw ValidationException::withMessages(['decision'=>t('Courier API booking requires a dedicated idempotent approval adapter. No external booking was sent.', 'কুরিয়ার API বুকিংয়ের জন্য আলাদা idempotent approval adapter লাগবে। কোনো বাইরের বুকিং পাঠানো হয়নি।')]);
        }
        $method=strtoupper($deferred->http_method);
        if (!in_array($method,$route->methods(),true)) {
            throw ValidationException::withMessages(['decision'=>t('The source action method has changed. Review the workflow.', 'মূল কাজের HTTP method পরিবর্তিত হয়েছে। Workflow যাচাই করুন।')]);
        }
        $url=route($deferred->route_name,$params);
        $data=json_decode(Crypt::decryptString($deferred->encrypted_payload),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new \RuntimeException('Malformed deferred request payload.');
        $files=[]; $temp=[];
        $oldRequest=app('request');
        $oldUser=Auth::guard('business_admin')->user();
        $oldDefault=Auth::getDefaultDriver();
        try {
            if ($deferred->encrypted_files) {
                $manifest=json_decode(Crypt::decryptString($deferred->encrypted_files),true,512,JSON_THROW_ON_ERROR);
                foreach ($manifest as $field=>$file) {
                    if (!str_starts_with($file['path'],'approval_pending/'.$business->id.'/')) throw new \RuntimeException('Unsafe attachment location.');
                    $encrypted=Storage::disk('local')->get($file['path']);
                    $local=tempnam(sys_get_temp_dir(),'approval_');
                    if ($encrypted===null || $local===false || file_put_contents($local,Crypt::decryptString($encrypted))===false) throw new \RuntimeException('Missing or corrupt approval attachment.');
                    $temp[]=$local;
                    Arr::set($files, $field, new \Illuminate\Http\UploadedFile($local,$file['name'],$file['mime']??null,null,true));
                }
            }
            $json = (bool)$deferred->is_json;
            $req=Request::create($url,$method,$json?[]:$data,[], $files,
                ['HTTP_ACCEPT'=>$deferred->expects_json?'application/json':'text/html','CONTENT_TYPE'=>$json?'application/json':'application/x-www-form-urlencoded'],
                $json?json_encode($data,JSON_THROW_ON_ERROR):null);
            if ($oldRequest->hasSession()) $req->setLaravelSession($oldRequest->session());
            $route->bind($req);
            $req->setRouteResolver(fn()=>$route);
            $req->attributes->set('current_business',$business);
            $req->attributes->set('auth_guard','business_admin');
            app()->instance('request',$req);
            Auth::shouldUse('business_admin');
            Auth::guard('business_admin')->setUser($original);
            // Revalidate CURRENT business membership, menu entitlement and CRUD permission.
            $scope=app(ApprovalScopeResolver::class)->forRequest($req);
            if (!$scope) throw new \RuntimeException('Deferred route no longer maps to a business menu.');
            $action=app(ApprovalScopeResolver::class)->action($deferred->route_name,$method);
            app(Access::class)->check($req,$scope['module'],$scope['menu'],$scope['child'],$action??'update');
            DB::statement('SET @saas_approval_target_table=NULL, @saas_approval_required=0, @saas_approval_workflow_id=NULL, @saas_actor_id=?, @saas_actor_type=?, @saas_actor_name=?, @saas_actor_guard=?',[$original->id,get_class($original),$original->name,'business_admin']);
            app(Router::class)->substituteBindings($route);
            app(Router::class)->substituteImplicitBindings($route);
            $response=$route->run();
            if ($response instanceof \Illuminate\Http\JsonResponse) {
                $result=$response->getData(true);
                if (($result['success']??true)===false || !empty($result['errors'])) {
                    throw ValidationException::withMessages(['decision'=>t('The source endpoint reported an error; nothing was approved.', 'মূল কাজটি ব্যর্থ হয়েছে; কিছু অনুমোদন হয়নি।')]);
                }
            }
            if ($response instanceof \Symfony\Component\HttpFoundation\Response && $response->getStatusCode()>=400) {
                throw ValidationException::withMessages(['decision'=>t('Original action failed at approval. Please check the source record and retry.', 'অনুমোদনের সময় মূল কাজটি ব্যর্থ হয়েছে। মূল তথ্য যাচাই করুন।')]);
            }
            // Status and business data are committed in the same database transaction by the reviewer.
            DB::table('approval_deferred_actions')->where('id',$deferred->id)->where('approval_status','Pending')
                ->update(['approval_status'=>'Approved','executed_at'=>now(),'updated_at'=>now()]);
            DB::afterCommit(fn()=> $this->purgeFiles($deferred));
        } finally {
            app()->instance('request',$oldRequest);
            Auth::guard('business_admin')->setUser($oldUser);
            Auth::shouldUse($oldDefault);
            DB::statement('SET @saas_approval_target_table=NULL, @saas_approval_required=NULL, @saas_approval_workflow_id=NULL, @saas_actor_id=?, @saas_actor_type=?, @saas_actor_name=?, @saas_actor_guard=?',[$oldUser?->id,$oldUser?get_class($oldUser):null,$oldUser?->name,$oldUser?'business_admin':null]);
            foreach ($temp as $path) @unlink($path);
        }
    }

    public function markRejected(ApprovalRequest $queue, Business $business, string $status): void
    {
        DB::table('approval_deferred_actions')->where('approval_request_id',$queue->id)
            ->where('business_id',$business->id)->where('approval_status','Pending')
            ->update(['approval_status'=>$status,'updated_at'=>now()]);
        $deferred=DB::table('approval_deferred_actions')->where('business_id',$business->id)
            ->where('approval_request_id',$queue->id)->first();
        if ($deferred) DB::afterCommit(fn()=> $this->purgeFiles($deferred));
    }

    private function purgeFiles(object $deferred): void
    {
        try {
            if (!$deferred->encrypted_files) return;
            foreach (json_decode(Crypt::decryptString($deferred->encrypted_files),true) ?: [] as $item) {
                if (str_starts_with((string)($item['path']??''), 'approval_pending/'.$deferred->business_id.'/')) {
                    Storage::disk('local')->delete($item['path']);
                }
            }
        } catch (\Throwable $e) { report($e); }
    }

}
