<?php
namespace App\Services\Public\Business\Admin\Configurations\Products;

use App\Models\{Business,BusinessUser};
use App\Models\Configurations\Variant;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalActionRegistry as Actions};
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,DocumentLocation};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BranchCatalogApprovalService
{
    public function __construct(private ApprovalEngine $engine,private BranchCatalogPricing $pricing,private BranchAccess $branches){}
    private function fail(string $message): never {throw ValidationException::withMessages(['branch_catalog'=>$message]);}
    private function doc(Business $b,int $id): object
    {
        $d=DB::table('branch_variant_requests')->where('business_id',$b->id)->where('id',$id)->first();abort_unless($d,404);return $d;
    }
    private function variant(Business $b,int $id): Variant
    {
        return Variant::with('product')->where('business_id',$b->id)->whereNull('deleted_at')->findOrFail($id);
    }
    public function state(Business $b,int $branch,Variant $v,?object $row=null,bool $loaded=false): array
    {
        abort_unless((int)$v->business_id===(int)$b->id&&(int)$v->product?->business_id===(int)$b->id,403);
        if(!$loaded)$row=$this->pricing->overrides($b,$branch,[(int)$v->id])->get($v->id);
        return ['base_price'=>number_format((float)$v->price,2,'.',''),'product_id'=>(int)$v->product_id,'sku'=>(string)$v->sku,'product_name'=>(string)$v->product->name,'override'=>$row===null?null:['available'=>(bool)$row->is_available,'price'=>$row->selling_price===null?null:number_format((float)$row->selling_price,2,'.','')]];
    }
    public function version(array $state): string {return hash('sha256',json_encode($state,JSON_THROW_ON_ERROR));}
    private function assertEligible(Business $b,int $branch,Variant $v): void
    {
        $this->pricing->branch($b,$branch);
        if(!$v->is_active||!$v->product?->is_active||$v->product?->is_ingredient||$v->product?->deleted_at||(int)$v->product?->business_id!==(int)$b->id)$this->fail('Only active saleable variants can be configured.');
        $primary=(int)$this->branches->ensureDefault($b)->id;
        $open=DB::table('orders')->where('business_id',$b->id)->whereNull('deleted_at')->whereIn('channel',['admin','pos','restaurant'])->where('status','draft')->where(fn($q)=>$q->where('channel','restaurant')->orWhereNull('approval_status')->orWhereNotIn('approval_status',['Rejected','Cancelled']))->where(function($q)use($branch,$primary){$q->where('branch_id',$branch);if($branch===$primary)$q->orWhereNull('branch_id');})->whereIn('id',DB::table('order_items')->where('business_id',$b->id)->where('variant_id',$v->id)->whereNull('deleted_at')->select('order_id'))->exists();
        if($open)$this->fail('Finish or cancel affected draft/pending sales before changing local prices or availability.');
    }
    public function submit(Business $b,BusinessUser $actor,int $branch,int $variant,array $input,string $version): object
    {
        return DB::transaction(function()use($b,$actor,$branch,$variant,$input,$version){
            $this->engine->lockBusiness($b);$this->engine->ready();$actor=$this->engine->actor($b,$actor);$this->engine->authorize($b,$actor,Actions::BRANCH_CATALOG,'update');
            abort_unless(app(DocumentLocation::class)->selectedBranch($b,$actor)===$branch,409,'Branch changed. Reload the page.');
            $v=$this->variant($b,$variant);$this->assertEligible($b,$branch,$v);$before=$this->state($b,$branch,$v);
            if(!hash_equals($this->version($before),$version))$this->fail('Catalog changed. Reload before submitting.');
            $data=validator($input,['reset'=>'nullable|boolean','available'=>'required|boolean','price'=>'nullable|numeric|decimal:0,2|min:0|max:9999999999.99'])->validate();
            $after=!empty($data['reset'])?null:['available'=>(bool)$data['available'],'price'=>isset($data['price'])?number_format((float)$data['price'],2,'.',''):null];
            if($after===$before['override'])$this->fail('No settings changed.');
            if(DB::table('branch_variant_requests')->where('business_id',$b->id)->where('branch_id',$branch)->where('pending_key',$variant)->exists())$this->fail('A change for this variant is already pending.');
            $id=DB::table('branch_variant_requests')->insertGetId(['business_id'=>$b->id,'branch_id'=>$branch,'variant_id'=>$variant,'requested_by'=>$actor->id,'before_data'=>json_encode($before,JSON_THROW_ON_ERROR),'after_data'=>json_encode($after,JSON_THROW_ON_ERROR),'pending_key'=>$variant,'approval_status'=>'Pending','created_at'=>now(),'updated_at'=>now()]);
            $this->engine->submit($b,$actor,Actions::BRANCH_CATALOG,(int)$id,'update');return $this->doc($b,(int)$id);
        });
    }
    public function snapshot(Business $b,int $id): array
    {
        $d=$this->doc($b,$id);$before=json_decode($d->before_data,true,512,JSON_THROW_ON_ERROR);$after=json_decode($d->after_data,true,512,JSON_THROW_ON_ERROR);
        $display=fn($override)=>['available'=>($override['available']??true)?'Yes':'No','selling_price'=>$override['price']??$before['base_price'],'source'=>$override===null?'Business default':'Branch override'];
        return ['number'=>$before['sku'].' / branch #'.$d->branch_id,'branch_id'=>(int)$d->branch_id,'total'=>0,'items'=>[],'notes'=>$before['product_name'],'master_data'=>['menu'=>'configurations.products','record_id'=>(int)$d->variant_id,'operation'=>'update','before'=>$display($before['override']),'after'=>$display($after)],'original'=>$before,'proposed'=>$after];
    }
    public function validateSubmission(Business $b,int $id): void
    {
        $d=$this->doc($b,$id);$v=$this->variant($b,(int)$d->variant_id);$this->assertEligible($b,(int)$d->branch_id,$v);
        if($d->approval_status!=='Pending'||$this->state($b,(int)$d->branch_id,$v)!==json_decode($d->before_data,true,512,JSON_THROW_ON_ERROR))$this->fail('Catalog or approved override changed. Cancel and submit again.');
    }
    public function markSubmitted(Business $b,int $id): void {$this->validateSubmission($b,$id);}
    public function completeApproval(Business $b,int $id,int $actor,string $decision,ApprovalEngine $engine): void
    {
        $engine->assertGrant($b,Actions::BRANCH_CATALOG,$id,$actor,$decision);$d=$this->doc($b,$id);
        if($decision==='Approved'){
            $this->validateSubmission($b,$id);$requester=$engine->actor($b,BusinessUser::where('business_id',$b->id)->findOrFail($d->requested_by));$engine->authorize($b,$requester,Actions::BRANCH_CATALOG,'update');$this->branches->assertSubject($b,$requester,Actions::BRANCH_CATALOG,$id);
            $after=json_decode($d->after_data,true,512,JSON_THROW_ON_ERROR);$keys=['business_id'=>$b->id,'branch_id'=>$d->branch_id,'variant_id'=>$d->variant_id];$query=DB::table('branch_variant_settings')->where($keys);
            if($after===null)$query->delete();
            else { $values=['is_available'=>$after['available'],'selling_price'=>$after['price'],'updated_at'=>now()];if($query->exists())$query->update($values);else DB::table('branch_variant_settings')->insert($keys+$values+['created_at'=>now()]); }
        }
        if(DB::table('branch_variant_requests')->where('business_id',$b->id)->where('id',$id)->where('approval_status','Pending')->update(['approval_status'=>$decision,'pending_key'=>null,'decided_by'=>$actor,'decided_at'=>now(),'updated_at'=>now()])!==1)$this->fail('Change already completed.');
    }
}
