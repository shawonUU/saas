<?php
namespace App\Services\Public\Business\Admin\Sales\Settings\PosSettings;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalActionRegistry as Actions};
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,DocumentLocation};
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** An approved change affects new checks only, never existing order workflow snapshots. */
final class BranchPosSettingsApprovalService
{
    public function __construct(private ApprovalEngine $engine,private BranchAccess $branches,private PosSettingsService $settings){}
    private function fail(string $message): never {throw ValidationException::withMessages(['restaurant_pos'=>$message]);}
    private function doc(Business $business,int $id): object
    {
        $row=DB::table('branch_pos_setting_requests')->where('business_id',$business->id)->where('id',$id)->first();abort_unless($row,404);return $row;
    }
    private function enabled(Business $b): void
    {
        abort_unless(app(BusinessNavigation::class)->forBusiness($b)->firstWhere('slug','sales')?->menus->contains('slug','restaurant-pos'),403);
    }
    private function state(Business $b,int $branch): array
    {
        $override=$this->settings->override($b,$branch);
        return ['override'=>$override,'effective'=>$override??$this->settings->forBusiness($b)];
    }
    public function formVersion(Business $b,int $branch): string
    {
        return hash('sha256',json_encode([(int)$b->id,$branch,$this->branches->multiple($b),$this->state($b,$branch)],JSON_THROW_ON_ERROR));
    }
    private function mode(Business $b,int $branch,bool $inherit): string
    {
        // Preserve the old dedicated business settings row for a sole primary branch.
        if(!$this->branches->multiple($b)&&$branch===(int)$this->branches->ensureDefault($b)->id&&$this->settings->override($b,$branch)===null){
            if($inherit)$this->fail('This branch already uses the shared settings.');
            return 'shared';
        }
        return $inherit?'inherit':'override';
    }
    public function submit(Business $b,BusinessUser $actor,int $branch,array $values,bool $inherit=false,?string $version=null): object
    {
        return DB::transaction(function()use($b,$actor,$branch,$values,$inherit,$version){
            $this->engine->lockBusiness($b);$this->engine->ready();$actor=$this->engine->actor($b,$actor);$this->enabled($b);
            $this->engine->authorize($b,$actor,Actions::POS_SETTINGS,'update');
            abort_unless(app(DocumentLocation::class)->selectedBranch($b,$actor)===$branch,409,'Branch changed. Reload the settings page.');
            if($version!==null&&!hash_equals($this->formVersion($b,$branch),$version))$this->fail('POS settings changed. Reload before submitting.');
            $mode=$this->mode($b,$branch,$inherit);$before=$this->state($b,$branch);
            $validated=validator($values,['kitchen_mode'=>'required|in:off,optional,required','auto_send_to_kitchen'=>'required|boolean','default_service'=>'required|in:takeaway,dine_in,delivery'])->validate();
            $after=$inherit?$this->settings->forBusiness($b):$this->settings->normalize($validated);
            if(DB::table('branch_pos_setting_requests')->where('business_id',$b->id)->where('pending_key',$branch)->exists())$this->fail('This branch already has a pending POS settings change.');
            $id=DB::table('branch_pos_setting_requests')->insertGetId(['business_id'=>$b->id,'branch_id'=>$branch,'requested_by'=>$actor->id,'mode'=>$mode,'before_data'=>json_encode($before,JSON_THROW_ON_ERROR),'after_data'=>json_encode($after,JSON_THROW_ON_ERROR),'pending_key'=>$branch,'approval_status'=>'Pending','created_at'=>now(),'updated_at'=>now()]);
            $this->engine->submit($b,$actor,Actions::POS_SETTINGS,(int)$id,'update');return $this->doc($b,(int)$id);
        });
    }
    public function snapshot(Business $b,int $id): array
    {
        $d=$this->doc($b,$id);$before=json_decode($d->before_data,true,512,JSON_THROW_ON_ERROR);$after=json_decode($d->after_data,true,512,JSON_THROW_ON_ERROR);
        $old=$before['effective']+['source'=>$before['override']===null?'Business default':'Branch override'];
        $new=$after+['source'=>$d->mode==='override'?'Branch override':'Business default'];
        return ['number'=>'POS settings / branch #'.$d->branch_id,'branch_id'=>(int)$d->branch_id,'total'=>0,'items'=>[],'notes'=>'New restaurant orders only','master_data'=>['menu'=>'sales.settings.pos-settings','record_id'=>(int)$d->branch_id,'operation'=>'update','before'=>$old,'after'=>$new]];
    }
    public function validateSubmission(Business $b,int $id): void
    {
        $d=$this->doc($b,$id);$this->enabled($b);$branch=(int)$d->branch_id;
        if($d->approval_status!=='Pending'||$this->mode($b,$branch,$d->mode==='inherit')!==$d->mode||$this->state($b,$branch)!==json_decode($d->before_data,true,512,JSON_THROW_ON_ERROR))$this->fail('POS settings or branch scope changed. Cancel and submit again.');
        $after=json_decode($d->after_data,true,512,JSON_THROW_ON_ERROR);
        if($this->settings->normalize($after)!==$after||($d->mode==='inherit'&&$after!==$this->settings->forBusiness($b)))$this->fail('The proposed settings or inherited default changed. Submit again.');
    }
    public function markSubmitted(Business $b,int $id): void {$this->validateSubmission($b,$id);}
    public function completeApproval(Business $b,int $id,int $actor,string $decision,ApprovalEngine $engine): void
    {
        $engine->assertGrant($b,Actions::POS_SETTINGS,$id,$actor,$decision);$d=$this->doc($b,$id);
        if($decision==='Approved'){
            $this->validateSubmission($b,$id);$requester=$engine->actor($b,BusinessUser::where('business_id',$b->id)->findOrFail($d->requested_by));
            $engine->authorize($b,$requester,Actions::POS_SETTINGS,'update');$this->branches->assertSubject($b,$requester,Actions::POS_SETTINGS,$id);
            $this->settings->applyApproved($b,$d,$actor,$engine);
        }
        if(DB::table('branch_pos_setting_requests')->where('business_id',$b->id)->where('id',$id)->where('approval_status','Pending')->update(['approval_status'=>$decision,'pending_key'=>null,'decided_by'=>$actor,'decided_at'=>now(),'updated_at'=>now()])!==1)$this->fail('POS settings change already completed.');
    }
}
