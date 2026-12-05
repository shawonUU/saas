<?php
namespace App\Services\Public\Business\Admin\Hr\Employees\EmployeeList;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalActionRegistry as Actions};
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use Illuminate\Support\Facades\{DB,Schema,Validator};
use Illuminate\Validation\ValidationException;

/** Employment assignments do not confer account permissions. Access remains in BranchMembershipService. */
final class EmployeeService
{
    public function __construct(private ApprovalEngine $engine,private BranchAccess $branches){}
    public function ready(): bool {return Schema::hasTable('hr_employees')&&Schema::hasTable('hr_employee_branches')&&Schema::hasTable('hr_employee_requests');}
    private function fail(string $message): never {throw ValidationException::withMessages(['employee'=>$message]);}
    private function central(Business $b,BusinessUser $actor): void {abort_unless($this->branches->global($b,$this->engine->actor($b,$actor)),403,'Business-wide HR administration is required.');}
    private function record(Business $b,int $id): object { $r=DB::table('hr_employees')->where('business_id',$b->id)->where('id',$id)->lockForUpdate()->first();abort_unless($r,404);return $r; }
    private function doc(Business $b,int $id): object { $r=DB::table('hr_employee_requests')->where('business_id',$b->id)->where('id',$id)->lockForUpdate()->first();abort_unless($r,404);return $r; }
    private function decode(string $s): array {return json_decode($s,true,512,JSON_THROW_ON_ERROR);}
    public function branchIds(Business $b,int $id): array {return DB::table('hr_employee_branches')->where('business_id',$b->id)->where('employee_id',$id)->orderBy('branch_id')->pluck('branch_id')->map(fn($v)=>(int)$v)->all();}
    private function state(Business $b,object $r): array
    {
        return ['code'=>$r->code,'name'=>$r->name,'name_bn'=>$r->name_bn,'designation'=>$r->designation,'primary_branch_id'=>(int)$r->primary_branch_id,'business_user_id'=>$r->business_user_id===null?null:(int)$r->business_user_id,'is_active'=>(bool)$r->is_active,'branch_ids'=>$this->branchIds($b,(int)$r->id),'approval_status'=>$r->approval_status];
    }
    private function normalized(Business $b,array $input,?int $id=null): array
    {
        $v=Validator::make($input,['code'=>'required|string|max:40|regex:/^[A-Za-z0-9_-]+$/D','name'=>'required|string|max:150','name_bn'=>'nullable|string|max:150','designation'=>'nullable|string|max:150','primary_branch_id'=>'required|integer|min:1','business_user_id'=>'nullable|integer|min:1','is_active'=>'required|boolean','branch_ids'=>'required|array|min:1|max:100','branch_ids.*'=>'required|integer|min:1|distinct'])->validate();
        $ids=array_map('intval',$v['branch_ids']);sort($ids,SORT_NUMERIC);$primary=(int)$v['primary_branch_id'];
        if(!in_array($primary,$ids,true)||$this->branches->active($b)->whereIn('id',$ids)->count()!==count($ids))$this->fail('Primary branch must be one of the selected active branches in this business.');
        $link=empty($v['business_user_id'])?null:(int)$v['business_user_id'];
        if($link!==null){
            if(!BusinessUser::where('business_id',$b->id)->where('is_active',true)->where('approval_status','Approved')->whereKey($link)->exists())$this->fail('Select an active approved user of this business.');
            if(DB::table('hr_employees')->where('business_id',$b->id)->where('business_user_id',$link)->when($id,fn($q)=>$q->where('id','!=',$id))->exists())$this->fail('This user is already linked to an employee.');
        }
        $code=strtoupper(trim($v['code']));$name=trim($v['name']);if($name==='')$this->fail('Employee name is required.');
        if(DB::table('hr_employees')->where('business_id',$b->id)->where('code',$code)->when($id,fn($q)=>$q->where('id','!=',$id))->exists())$this->fail('Employee code already exists.');
        return ['code'=>$code,'name'=>$name,'name_bn'=>$v['name_bn']??null,'designation'=>$v['designation']??null,'primary_branch_id'=>$primary,'business_user_id'=>$link,'is_active'=>(bool)$v['is_active'],'branch_ids'=>$ids];
    }
    public function version(Business $b,int $id): string {return hash('sha256',json_encode($this->state($b,$this->record($b,$id)),JSON_THROW_ON_ERROR));}
    public function submit(Business $b,BusinessUser $actor,array $input,?int $employeeId=null,?string $version=null): object
    {
        abort_unless($this->ready(),503,'Run HR branch migration first.');
        return DB::transaction(function()use($b,$actor,$input,$employeeId,$version){
            $this->engine->lockBusiness($b);$this->central($b,$actor);$operation=$employeeId===null?'create':'update';$this->engine->authorize($b,$actor,Actions::EMPLOYEE,$operation);
            $after=$this->normalized($b,$input,$employeeId);
            if($employeeId===null){
                $employeeId=DB::table('hr_employees')->insertGetId(['business_id'=>$b->id,'code'=>$after['code'],'name'=>$after['name'],'name_bn'=>$after['name_bn'],'designation'=>$after['designation'],'primary_branch_id'=>$after['primary_branch_id'],'is_active'=>false,'approval_status'=>'Pending','created_by'=>$actor->id,'created_at'=>now(),'updated_at'=>now()]);
            }else{
                if(!$version||!hash_equals($this->version($b,$employeeId),$version))$this->fail('Employee changed. Reload the form.');
                if($this->record($b,$employeeId)->code!==$after['code'])$this->fail('Employee code is immutable.');
            }
            if(DB::table('hr_employee_requests')->where('business_id',$b->id)->where('pending_key',$employeeId)->exists())$this->fail('An employee change is already pending.');
            $before=$this->state($b,$this->record($b,$employeeId));
            $id=DB::table('hr_employee_requests')->insertGetId(['business_id'=>$b->id,'employee_id'=>$employeeId,'primary_branch_id'=>$after['primary_branch_id'],'operation'=>$operation,'before_data'=>json_encode($before,JSON_THROW_ON_ERROR),'after_data'=>json_encode($after,JSON_THROW_ON_ERROR),'requested_by'=>$actor->id,'pending_key'=>$employeeId,'approval_status'=>'Pending','created_at'=>now(),'updated_at'=>now()]);
            $this->engine->submit($b,$actor,Actions::EMPLOYEE,(int)$id,$operation);return $this->doc($b,(int)$id);
        });
    }
    public function snapshot(Business $b,int $id): array
    {
        $d=$this->doc($b,$id);$after=$this->decode($d->after_data);$before=$this->decode($d->before_data);$display=fn($a)=>array_replace($a,['branch_ids'=>implode(', ',$a['branch_ids'])]);
        return ['number'=>$after['code'],'branch_id'=>(int)$d->primary_branch_id,'total'=>'0.00','items'=>[],'notes'=>'Employee assignment / account reference (no permission grant)','master_data'=>['menu'=>'hr.employees.employee-list','record_id'=>(int)$d->employee_id,'operation'=>$d->operation,'before'=>$display($before),'after'=>$display($after)]];
    }
    public function validateSubmission(Business $b,int $id): void
    {
        $d=$this->doc($b,$id);$e=$this->record($b,(int)$d->employee_id);$after=$this->decode($d->after_data);
        if($d->approval_status!=='Pending'||(int)$d->pending_key!==(int)$e->id||$this->state($b,$e)!==$this->decode($d->before_data)||$after!==$this->normalized($b,$after,(int)$e->id)||$after['primary_branch_id']!==(int)$d->primary_branch_id)$this->fail('Employee or assignment changed. Cancel and submit a new request.');
        if(DB::table('hr_attendances')->where('business_id',$b->id)->where('employee_id',$e->id)->where('approval_status','Pending')->exists())$this->fail('Resolve pending attendance before changing this employee.');
    }
    public function markSubmitted(Business $b,int $id): void {$this->validateSubmission($b,$id);}
    public function completeApproval(Business $b,int $id,int $actor,string $decision,ApprovalEngine $engine): void
    {
        $engine->assertGrant($b,Actions::EMPLOYEE,$id,$actor,$decision);$d=$this->doc($b,$id);
        if($d->approval_status!=='Pending')$this->fail('Employee request already completed.');
        if($decision==='Approved'){
            $requester=BusinessUser::where('business_id',$b->id)->findOrFail($d->requested_by);$this->central($b,$requester);$engine->authorize($b,$requester,Actions::EMPLOYEE,$d->operation);$this->validateSubmission($b,$id);
            $data=$this->decode($d->after_data);$ids=$data['branch_ids'];unset($data['branch_ids']);
            DB::table('hr_employees')->where('business_id',$b->id)->where('id',$d->employee_id)->update($data+['approval_status'=>'Approved','approved_by'=>$actor,'approved_at'=>now(),'updated_at'=>now()]);
            DB::table('hr_employee_branches')->where('business_id',$b->id)->where('employee_id',$d->employee_id)->whereNotIn('branch_id',$ids)->delete();
            foreach($ids as $branch)DB::table('hr_employee_branches')->insertOrIgnore(['business_id'=>$b->id,'employee_id'=>$d->employee_id,'branch_id'=>$branch,'created_at'=>now(),'updated_at'=>now()]);
        }elseif($d->operation==='create')DB::table('hr_employees')->where('business_id',$b->id)->where('id',$d->employee_id)->where('approval_status','Pending')->update(['approval_status'=>$decision,'is_active'=>false,'updated_at'=>now()]);
        DB::table('hr_employee_requests')->where('business_id',$b->id)->where('id',$id)->where('approval_status','Pending')->update(['approval_status'=>$decision,'pending_key'=>null,'decided_by'=>$actor,'decided_at'=>now(),'updated_at'=>now()]);
    }
    public function assigned(Business $b,int $branch)
    {
        return DB::table('hr_employees')->where('business_id',$b->id)->where('approval_status','Approved')->where('is_active',true)->whereIn('id',DB::table('hr_employee_branches')->where('business_id',$b->id)->where('branch_id',$branch)->select('employee_id'));
    }
}
