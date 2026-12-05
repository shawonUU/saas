<?php
namespace App\Services\Public\Business\Admin\Configurations\Branch;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalActionRegistry as Actions};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Branch access revisions never take effect until the registered action completes. */
final class BranchMembershipService
{
    public function __construct(private ApprovalEngine $engine,private BranchAccess $branches){}
    private function fail(string $message): never {throw ValidationException::withMessages(['branch_ids'=>$message]);}
    private function target(Business $b,int $id): BusinessUser
    {
        $u=BusinessUser::where('business_id',$b->id)->lockForUpdate()->findOrFail($id);abort_if($u->isOwnerOf($b)||$u->role?->is_owner,403);return $u;
    }
    private function state(Business $b,BusinessUser $u): array
    {
        return ['all_branches'=>(bool)$u->all_branches,'branch_ids'=>DB::table('business_user_branches')->where('business_id',$b->id)->where('business_user_id',$u->id)->orderBy('branch_id')->pluck('branch_id')->map(fn($id)=>(int)$id)->all()];
    }
    private function normalize(Business $b,array $ids,bool $all): array
    {
        $ids=array_values(array_unique(array_map('intval',$ids)));sort($ids,SORT_NUMERIC);
        if((!$all&&!$ids)||($ids&&$this->branches->active($b)->whereIn('id',$ids)->count()!==count($ids)))$this->fail('Select active branches from this business.');
        return ['all_branches'=>$all,'branch_ids'=>$ids];
    }
    private function document(Business $b,int $id): object
    {
        $row=DB::table('branch_access_requests')->where('business_id',$b->id)->where('id',$id)->first();abort_unless($row,404);return $row;
    }
    private function decode(string $json): array {return json_decode($json,true,512,JSON_THROW_ON_ERROR);}
    public function submit(Business $b,BusinessUser $actor,int $target,array $ids,bool $all): object
    {
        return DB::transaction(function()use($b,$actor,$target,$ids,$all){
            $this->engine->lockBusiness($b);$actor=$this->engine->actor($b,$actor);abort_unless($actor->isOwnerOf($b),403);$this->engine->authorize($b,$actor,Actions::BRANCH_ACCESS,'update');
            $u=$this->target($b,$target);$before=$this->state($b,$u);$after=$this->normalize($b,$ids,$all);
            if($before===$after)$this->fail('No branch access changes to submit.');
            if(DB::table('branch_access_requests')->where('business_id',$b->id)->where('pending_key',$target)->exists())$this->fail('This user already has a pending branch access change.');
            $id=DB::table('branch_access_requests')->insertGetId(['business_id'=>$b->id,'target_user_id'=>$target,'requested_by'=>$actor->id,'before_data'=>json_encode($before,JSON_THROW_ON_ERROR),'after_data'=>json_encode($after,JSON_THROW_ON_ERROR),'pending_key'=>$target,'approval_status'=>'Pending','created_at'=>now(),'updated_at'=>now()]);
            $this->engine->submit($b,$actor,Actions::BRANCH_ACCESS,(int)$id,'update');return $this->document($b,(int)$id);
        });
    }
    public function snapshot(Business $b,int $id): array
    {
        $d=$this->document($b,$id);$display=fn($data)=>['all_branches'=>$data['all_branches'],'branch_ids'=>implode(', ',$data['branch_ids'])];
        return ['number'=>'Branch access / user #'.$d->target_user_id,'total'=>0,'items'=>[],'notes'=>'Branch access change','master_data'=>['menu'=>'authorization.users','record_id'=>(int)$d->target_user_id,'operation'=>'update','before'=>$display($this->decode($d->before_data)),'after'=>$display($this->decode($d->after_data))]];
    }
    public function validateSubmission(Business $b,int $id): void
    {
        $d=$this->document($b,$id);$u=$this->target($b,(int)$d->target_user_id);$after=$this->decode($d->after_data);
        if($d->approval_status!=='Pending'||$this->state($b,$u)!==$this->decode($d->before_data)||$this->normalize($b,$after['branch_ids'],$after['all_branches'])!==$after)$this->fail('Branch access or membership changed. Cancel and submit a new request.');
    }
    public function markSubmitted(Business $b,int $id): void {$this->validateSubmission($b,$id);}
    public function completeApproval(Business $b,int $id,int $actor,string $decision,ApprovalEngine $engine): void
    {
        $engine->assertGrant($b,Actions::BRANCH_ACCESS,$id,$actor,$decision);$d=$this->document($b,$id);
        if($decision==='Approved'){
            $this->validateSubmission($b,$id);$requester=$engine->actor($b,BusinessUser::where('business_id',$b->id)->findOrFail($d->requested_by));abort_unless($requester->isOwnerOf($b),403);$engine->authorize($b,$requester,Actions::BRANCH_ACCESS,'update');
            $u=$this->target($b,(int)$d->target_user_id);$after=$this->decode($d->after_data);$ids=$after['branch_ids'];
            $u->update(['all_branches'=>$after['all_branches']]);
            DB::table('business_user_branches')->where('business_id',$b->id)->where('business_user_id',$u->id)->whereNotIn('branch_id',$ids)->delete();
            foreach($ids as $branch)DB::table('business_user_branches')->insertOrIgnore(['business_id'=>$b->id,'business_user_id'=>$u->id,'branch_id'=>$branch,'created_at'=>now(),'updated_at'=>now()]);
        }
        if(DB::table('branch_access_requests')->where('business_id',$b->id)->where('id',$id)->where('approval_status','Pending')->update(['approval_status'=>$decision,'pending_key'=>null,'decided_by'=>$actor,'decided_at'=>now(),'updated_at'=>now()])!==1)$this->fail('Approval already completed.');
    }
}
