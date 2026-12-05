<?php
namespace App\Services\Public\Business\Admin\Configurations\Approval;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Original rows for creates; immutable change documents for updates and deletions. */
final class MasterDataApprovalService
{
    public function __construct(private ApprovalEngine $engine) {}
    private function fail(string $message): never {throw ValidationException::withMessages(['approval'=>$message]);}
    private function ready(): void
    {
        $this->engine->ready();
        if(!Schema::hasTable('master_data_requests'))$this->fail('Run the Phase 5A master data approval migration first.');
    }
    private function document(Business $business,int $id): object
    {
        $doc=DB::table('master_data_requests')->where('business_id',$business->id)->where('id',$id)->first();
        abort_unless($doc,404);
        return $doc;
    }
    private function target(Business $business,string $slug,int $id): Model
    {
        $model=MasterDataRegistry::definition($slug)['model'];
        return $model::where('business_id',$business->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($id);
    }
    private function values(Business $business,string $slug,Model $row): array
    {
        $out=[];
        foreach(array_keys(MasterDataRegistry::rules($business,$slug,(int)$row->id)) as $field){
            $v=$row->getAttribute($field);$out[$field]=$v===null?null:(is_bool($v)?$v:(string)$v);
        }
        return $out;
    }
    private function defaultCurrencies(Business $business,string $slug): array
    {
        if($slug!=='currencies')return [];
        return DB::table('config_currencies')->where('business_id',$business->id)->whereNull('deleted_at')->where('is_default',true)->orderBy('id')->pluck('id')->map(fn($id)=>(int)$id)->all();
    }
    private function fingerprint(Business $business,string $slug,Model $row): string
    {
        return hash('sha256',json_encode([$this->values($business,$slug,$row),(string)$row->approval_status,(string)$row->code,$this->defaultCurrencies($business,$slug)],JSON_THROW_ON_ERROR));
    }
    private function decode(?string $json): array {return $json===null?[]:json_decode($json,true,512,JSON_THROW_ON_ERROR);}
    private function assertDeletable(Business $business,string $slug,Model $row): void
    {
        if($slug==='categories'&&DB::table('config_sub_categories')->where('business_id',$business->id)->where('category_id',$row->id)->whereNull('deleted_at')->exists())$this->fail('This category has sub-categories. Delete them first.');
    }
    public function submit(Business $business,BusinessUser $actor,string $slug,string $operation,array $input,?int $recordId=null): object
    {
        $this->ready();
        if(!in_array($operation,MasterDataRegistry::operations($slug),true)||(($operation==='create')!==($recordId===null)))$this->fail('Invalid master data action.');
        $def=MasterDataRegistry::definition($slug);$action=MasterDataRegistry::action($slug);
        return DB::transaction(function()use($business,$actor,$slug,$operation,$input,$recordId,$def,$action){
            $this->engine->lockBusiness($business);$this->engine->authorize($business,$actor,$action,$operation);
            $before=[];$after=[];
            $dining=in_array($slug,['dining-areas','tables'],true);
            if($dining)$input['branch_id']=app(\App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation::class)->selectedBranch($business,$actor);
            if($operation==='create'){
                $after=MasterDataRegistry::validate($business,$slug,$input);
                $fields=array_replace($after,['business_id'=>$business->id,'approval_status'=>'Pending','is_active'=>false,'approved_by'=>null,'approved_at'=>null]);
                if($slug==='currencies')$fields['is_default']=false;
                if($slug==='customers')$fields['user_id']=null;
                $model=$def['model'];$row=$model::create($fields);
                $row=$this->target($business,$slug,(int)$row->id);
            }else{
                $row=$this->target($business,$slug,(int)$recordId);
                if($dining)abort_unless((int)$row->branch_id===(int)$input['branch_id'],403,'Dining master is outside the current branch.');
                if($row->approval_status!=='Approved')$this->fail('Only approved master records may be changed. Cancel a pending request using Pending Approvals.');
                if(DB::table('master_data_requests')->where('business_id',$business->id)->where('master_slug',$slug)->where('record_id',$row->id)->where('approval_status','Pending')->exists())$this->fail('This record already has a pending change request.');
                $before=$this->values($business,$slug,$row);
                if($operation==='update')$after=MasterDataRegistry::validate($business,$slug,array_replace($before,$input),(int)$row->id);
                else $this->assertDeletable($business,$slug,$row);
                RestaurantMasterRules::check($business,$slug,$row,$operation,$after);
            }
            // One outstanding change per record; history remains available after completion.
            $id=DB::table('master_data_requests')->insertGetId([
                'business_id'=>$business->id,'master_slug'=>$slug,'record_id'=>$row->id,'operation'=>$operation,
                'requested_by'=>$actor->id,'before_data'=>json_encode($before,JSON_THROW_ON_ERROR),'after_data'=>json_encode($after,JSON_THROW_ON_ERROR),
                'target_hash'=>$this->fingerprint($business,$slug,$row),'pending_key'=>$slug.':'.$row->id,'approval_status'=>'Pending','created_at'=>now(),'updated_at'=>now(),
            ]);
            $this->engine->submit($business,$actor,$action,(int)$id,$operation);
            return $this->document($business,(int)$id);
        });
    }
    public function toggleCampaign(Business $business,BusinessUser $actor,int $recordId): object
    {
        $this->ready();
        return DB::transaction(function()use($business,$actor,$recordId){
            $this->engine->lockBusiness($business);
            $this->engine->authorize($business,$actor,MasterDataRegistry::action('campaigns'),'update');
            $row=$this->target($business,'campaigns',$recordId);
            return $this->submit($business,$actor,'campaigns','update',['is_active'=>!$row->is_active],$recordId);
        });
    }
    public function message(object $document): string
    {
        return $document->approval_status==='Pending'?t('Request submitted for approval. No live changes applied.','অনুমোদনের আবেদন জমা হয়েছে। কার্যকর তথ্যে পরিবর্তন হয়নি।'):t('Saved successfully.','সফলভাবে সংরক্ষিত হয়েছে।');
    }
    public function pendingChanges(Business $business,string $slug,array $ids): array
    {
        MasterDataRegistry::definition($slug);
        if(!$ids||!Schema::hasTable('master_data_requests'))return [];
        return DB::table('master_data_requests')->where('business_id',$business->id)->where('master_slug',$slug)->whereIn('record_id',$ids)->where('approval_status','Pending')->get(['id','record_id','operation'])->keyBy('record_id')->all();
    }
    public function snapshot(Business $business,int $id): array
    {
        $doc=$this->document($business,$id);$row=$this->target($business,$doc->master_slug,(int)$doc->record_id);
        return ['number'=>$doc->master_slug.' / '.$row->code,'total'=>0,'notes'=>'Master data change — '.$doc->operation,'items'=>[],
            'master_data'=>['menu'=>$doc->master_slug,'record_id'=>(int)$doc->record_id,'operation'=>$doc->operation,'before'=>$this->decode($doc->before_data),'after'=>$this->decode($doc->after_data)],
            'target_hash'=>$this->fingerprint($business,$doc->master_slug,$row),'submitted_hash'=>$doc->target_hash]+(in_array($doc->master_slug,['dining-areas','tables'],true)?['branch_id'=>(int)$row->branch_id]:[]);
    }
    public function validateSubmission(Business $business,int $id): void
    {
        $doc=$this->document($business,$id);$row=$this->target($business,$doc->master_slug,(int)$doc->record_id);
        if(!in_array($doc->operation,MasterDataRegistry::operations($doc->master_slug),true)||$doc->approval_status!=='Pending'||$doc->pending_key!==$doc->master_slug.':'.$doc->record_id||$row->approval_status!==($doc->operation==='create'?'Pending':'Approved')||!hash_equals($doc->target_hash,$this->fingerprint($business,$doc->master_slug,$row)))$this->fail('Master record changed or is no longer available. Cancel and submit again.');
        if($doc->operation==='delete')$this->assertDeletable($business,$doc->master_slug,$row);
        else MasterDataRegistry::validate($business,$doc->master_slug,$this->decode($doc->after_data),(int)$row->id);
        RestaurantMasterRules::check($business,$doc->master_slug,$row,$doc->operation,$this->decode($doc->after_data));
    }
    public function markSubmitted(Business $business,int $id): void {$this->validateSubmission($business,$id);}
    public function completeApproval(Business $business,int $id,int $actor,string $decision,ApprovalEngine $engine): void
    {
        $doc=$this->document($business,$id);$slug=$doc->master_slug;
        $engine->assertGrant($business,MasterDataRegistry::action($slug),$id,$actor,$decision);
        if($doc->approval_status!=='Pending')$this->fail('Master change already processed.');
        if($decision==='Approved'){
            $this->validateSubmission($business,$id);
            $requester=BusinessUser::where('business_id',$business->id)->findOrFail($doc->requested_by);
            $engine->authorize($business,$requester,MasterDataRegistry::action($slug),$doc->operation);
            $row=$this->target($business,$slug,(int)$doc->record_id);
            if($doc->operation==='delete'){
                $row->update(['is_active'=>false,'approved_by'=>$actor,'approved_at'=>now()]);$row->delete();
            }else{
                $fields=MasterDataRegistry::validate($business,$slug,$this->decode($doc->after_data),(int)$row->id);
                if($slug==='currencies'&&$fields['is_default'])DB::table('config_currencies')->where('business_id',$business->id)->whereNull('deleted_at')->where('id','!=',$row->id)->where('is_default',true)->update(['is_default'=>false,'updated_at'=>now()]);
                $row->update(array_replace($fields,['approval_status'=>'Approved','approved_by'=>$actor,'approved_at'=>now()]));
            }
        }elseif($doc->operation==='create'){
            // Rejection/cancellation does not activate or remove the original row.
            $def=MasterDataRegistry::definition($slug);
            DB::table($def['table'])->where('business_id',$business->id)->where('id',$doc->record_id)->where('approval_status','Pending')->update(['approval_status'=>$decision,'is_active'=>false,'updated_at'=>now()]);
        }
        $changed=DB::table('master_data_requests')->where('business_id',$business->id)->where('id',$id)->where('approval_status','Pending')->update(['approval_status'=>$decision,'pending_key'=>null,'decided_by'=>$actor,'decided_at'=>now(),'updated_at'=>now()]);
        if($changed!==1)$this->fail('Master approval state changed. Reload before reviewing.');
    }
}
