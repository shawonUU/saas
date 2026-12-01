<?php
namespace App\Services\Public\Business\Admin\Approval\ApprovalWorkflows;

use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Capture the original submission without executing any controller, stock or ledger write. */
class DeferredApprovalService
{
    public function stage(Request $request, int $businessId, BusinessUser $actor, object $workflow, string $action): \Symfony\Component\HttpFoundation\Response
    {
        $name=(string)$request->route()?->getName();
        // These endpoints may send irreversible requests outside our MySQL transaction.
        // Never silently queue an external payment, webhook or courier booking for generic replay.
        if (preg_match('/(?:^|\.)(?:courier|webhooks|payment-gateway|payment-gateways|sslcommerz|external-api)(?:\.|$)/i', $name)) {
            throw ValidationException::withMessages(['approval'=>t(
                'This external integration needs an idempotent approval adapter before an approval rule can run.',
                'এই বাইরের সার্ভিসে approval চালুর আগে আলাদা নিরাপদ adapter প্রয়োজন।'
            )]);
        }
        $raw = json_encode($request->input(), JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        if (strlen($raw) > 1024 * 1024) {
            throw ValidationException::withMessages(['approval'=>t('The request is too large to queue for approval.', 'অনুমোদনের জন্য তথ্যের আকার খুব বড়।')]);
        }
        $requestKey = $request->input('request_key');
        $requestKey = is_string($requestKey) && Str::isUuid($requestKey) ? $requestKey : null;
        if ($requestKey) {
            $existing=DB::table('approval_deferred_actions')->where('business_id',$businessId)
                ->where('route_name',$request->route()->getName())->where('request_key',$requestKey)->first();
            if ($existing && (int)$existing->requested_by === (int)$actor->id) {
                if ($existing->approval_status !== 'Pending') abort(409, 'This approval request was already processed.');
                return $this->pendingResponse($request, (int)$existing->approval_request_id);
            }
            if ($existing) abort(409, 'Approval request key already belongs to another user.');
        }
        $descriptors=[]; $paths=[];
        try {
            $files = Arr::dot($request->allFiles());
            if (count($files) > 12) throw ValidationException::withMessages(['approval'=>t('Only 12 files can be queued per request.', 'এক আবেদনে সর্বোচ্চ ১২টি ফাইল রাখা যাবে।')]);
            foreach ($files as $field=>$file) {
                if (!$file instanceof \Illuminate\Http\UploadedFile || !$file->isValid() || ($file->getSize() ?: 0) > 12 * 1024 * 1024) {
                    throw ValidationException::withMessages(['approval'=>t('An attachment is invalid or exceeds 12 MB.', 'ফাইল সঠিক নয় অথবা ১২ MB-এর বেশি।')]);
                }
                $path='approval_pending/'.$businessId.'/'.Str::uuid().'.enc';
                // Private disk, encrypted at rest; never expose or run these files before approval.
                if (!Storage::disk('local')->put($path, Crypt::encryptString(file_get_contents($file->getRealPath())))) {
                    throw new \RuntimeException('Could not save encrypted approval attachment.');
                }
                $paths[]=$path;
                $descriptors[$field]=['path'=>$path,'name'=>mb_substr(basename($file->getClientOriginalName()),0,200),'mime'=>$file->getMimeType()];
            }
            $parameters=[];
            foreach ($request->route()->parameters() as $key=>$value) {
                $parameters[$key] = $value instanceof \App\Models\Business ? $value->domain : ($value instanceof \Illuminate\Database\Eloquent\Model ? $value->getRouteKey() : (string)$value);
            }
            $id=DB::transaction(function () use ($request,$businessId,$actor,$workflow,$action,$raw,$descriptors,$parameters,$requestKey) {
                $id=DB::table('approval_deferred_actions')->insertGetId([
                    'business_id'=>$businessId,'requested_by'=>$actor->id,
                    'route_name'=>(string)$request->route()->getName(),
                    'http_method'=>$request->getMethod(),'action_type'=>$action,
                    'is_json'=>$request->isJson(),'expects_json'=>$request->expectsJson(),
                    'request_key'=>$requestKey,
                    'route_parameters'=>json_encode($parameters, JSON_THROW_ON_ERROR),
                    'encrypted_payload'=>Crypt::encryptString($raw),
                    'encrypted_files'=>$descriptors ? Crypt::encryptString(json_encode($descriptors,JSON_THROW_ON_ERROR)) : null,
                    'approval_status'=>'Pending','created_at'=>now(),'updated_at'=>now(),
                ]);
                $queue=ApprovalRequest::create([
                    'business_id'=>$businessId,'workflow_id'=>$workflow->id,
                    'subject_table'=>'approval_deferred_actions','subject_id'=>(string)$id,
                    'requested_by'=>$actor->id,'approval_status'=>'Pending','current_step'=>1,
                ]);
                DB::table('approval_deferred_actions')->where('id',$id)->update(['approval_request_id'=>$queue->id]);
                return $queue->id;
            });
        } catch (\Throwable $exception) {
            foreach ($paths as $path) Storage::disk('local')->delete($path);
            throw $exception;
        }
        return $this->pendingResponse($request, $id);
    }

    private function pendingResponse(Request $request, int $id): \Symfony\Component\HttpFoundation\Response
    {
        if ($request->expectsJson()) return response()->json([
            'approval_status'=>'Pending', 'approval_request_id'=>$id,
            'message'=>t('Saved for approval. No business transaction has been posted.', 'অনুমোদনের অপেক্ষায় রাখা হয়েছে; কোনো লেনদেন পোস্ট হয়নি।'),
        ],202);
        return redirect()->back()->with('success',t('Request #','আবেদন #').$id.' — '.t('Pending approval. No business transaction posted.','অনুমোদনের অপেক্ষায়। কোনো লেনদেন পোস্ট হয়নি।'));
    }
}
