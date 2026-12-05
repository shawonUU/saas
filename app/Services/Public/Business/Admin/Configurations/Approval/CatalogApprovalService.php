<?php
namespace App\Services\Public\Business\Admin\Configurations\Approval;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Configurations\Products\ProductChangeService;
use App\Services\Public\Business\Admin\Configurations\Ingredients\IngredientChangeService;
use App\Services\Public\Business\Admin\Configurations\Recipes\RecipeChangeService;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;

/** Catalog revisions are original business documents, not serialized HTTP requests. */
final class CatalogApprovalService
{
    public const ACTIONS=['products'=>'configurations.products.revise','ingredients'=>'configurations.ingredients.revise','recipes'=>'configurations.recipes.revise'];
    public function __construct(private ApprovalEngine $engine) {}
    public static function action(string $scope): string {return self::ACTIONS[$scope]??throw ValidationException::withMessages(['approval'=>'Unknown catalog action.']);}
    public static function routes(): array {
        return ['business.admin.configurations.products.store','business.admin.configurations.products.update','business.admin.configurations.products.destroy','business.admin.configurations.ingredients.store','business.admin.configurations.ingredients.destroy','business.admin.configurations.recipes.store','business.admin.configurations.recipes.update','business.admin.configurations.recipes.destroy'];
    }
    private function handler(string $scope): object {return match($scope){'products'=>app(ProductChangeService::class),'ingredients'=>app(IngredientChangeService::class),'recipes'=>app(RecipeChangeService::class),default=>throw ValidationException::withMessages(['approval'=>'Unknown catalog scope.'])};}
    private function ready(): void {$this->engine->ready();if(!Schema::hasTable('catalog_change_requests'))$this->fail('Run the catalog approval migration first.');}
    private function fail(string $message): never {throw ValidationException::withMessages(['approval'=>$message]);}
    public static function json(array $data): string {return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
    public static function decode(string $data): array {return json_decode($data,true,512,JSON_THROW_ON_ERROR);}
    public static function hash(array $data): string {return hash('sha256',self::json($data));}
    public function document(Business $b,int $id): object { $this->ready();$doc=DB::table('catalog_change_requests')->where('business_id',$b->id)->where('id',$id)->lockForUpdate()->first();abort_unless($doc,404);return $doc; }
    public function submit(Business $b,BusinessUser $actor,string $scope,string $operation,array $data,?int $recordId=null): object {
        $this->ready();$action=self::action($scope);$handler=$this->handler($scope);
        if(!in_array($operation,['create','update','delete'],true))$this->fail('Invalid catalog operation.');
        return DB::transaction(function()use($b,$actor,$scope,$operation,$data,$recordId,$action,$handler){
            $this->engine->lockBusiness($b);$this->engine->authorize($b,$actor,$action,$operation);
            // Product/ingredient revisions share a lock key; recipe create reserves the food/ingredient pair.
            $prepared=$handler->prepare($b,$operation,$data,$recordId);
            if(DB::table('catalog_change_requests')->where('business_id',$b->id)->where('pending_key',$prepared['key'])->exists())$this->fail('This catalog record already has a pending revision.');
            $id=DB::table('catalog_change_requests')->insertGetId(['business_id'=>$b->id,'scope'=>$scope,'operation'=>$operation,'record_id'=>$prepared['id'], 'requested_by'=>$actor->id,'before_data'=>self::json($prepared['before']),'after_data'=>self::json($prepared['after']),'target_hash'=>self::hash($prepared['target']),'pending_key'=>$prepared['key'],'approval_status'=>'Pending','posting_status'=>'not_posted','created_at'=>now(),'updated_at'=>now()]);
            $this->engine->submit($b,$actor,$action,(int)$id,$operation);
            return $this->document($b,(int)$id);
        });
    }
    public static function assertExecuting(Business $b,object $d,array $after,string $scope): void {
        if(DB::transactionLevel()<1||$d->scope!==$scope)abort(403,'No catalog execution grant.');
        $row=DB::table('catalog_change_requests')->where('business_id',$b->id)->where('id',$d->id)->where('scope',$scope)->where('operation',$d->operation)->where('approval_status','Approved')->where('posting_status','posting')->lockForUpdate()->first();
        if(!$row||$row->record_id!==$d->record_id||self::decode($row->after_data)!==$after)abort(403,'No catalog execution grant.');
    }
    public function snapshot(Business $b,int $id): array {
        $d=$this->document($b,$id);$handler=$this->handler($d->scope);$after=self::decode($d->after_data);
        return ['number'=>'CAT-'.$d->id,'notes'=>$d->scope.' / '.$d->operation,'total'=>$handler->total($after),'items'=>[],
            'catalog_change'=>['scope'=>$d->scope,'operation'=>$d->operation,'record_id'=>$d->record_id,'before'=>self::decode($d->before_data),'after'=>$after],
            'target_hash'=>self::hash($handler->target($b,$d)),'submitted_hash'=>$d->target_hash];
    }
    public function validateSubmission(Business $b,int $id): void {
        $d=$this->document($b,$id);$handler=$this->handler($d->scope);
        if($d->approval_status!=='Pending'||$d->posting_status!=='not_posted'||!$d->pending_key||!hash_equals($d->target_hash,self::hash($handler->target($b,$d))))$this->fail('Catalog document or live data changed. Cancel and resubmit.');
        $handler->validate($b,$d,self::decode($d->after_data));
    }
    public function markSubmitted(Business $b,int $id): void {$this->validateSubmission($b,$id);}
    public function completeApproval(Business $b,int $id,int $actor,string $decision,ApprovalEngine $engine): void {
        $d=$this->document($b,$id);$action=self::action($d->scope);$engine->assertGrant($b,$action,$id,$actor,$decision);
        if($d->approval_status!=='Pending'||$d->posting_status!=='not_posted')$this->fail('Catalog request already processed.');
        $handler=$this->handler($d->scope);
        if($decision==='Approved'){
            $this->validateSubmission($b,$id);
            $requester=BusinessUser::where('business_id',$b->id)->findOrFail($d->requested_by);$engine->authorize($b,$requester,$action,$d->operation);
            DB::table('catalog_change_requests')->where('business_id',$b->id)->where('id',$id)->update(['approval_status'=>'Approved','posting_status'=>'posting','updated_at'=>now()]);
            $record=$handler->apply($b,$d,self::decode($d->after_data),$actor);
            DB::table('catalog_change_requests')->where('business_id',$b->id)->where('id',$id)->update(['record_id'=>$record,'posting_status'=>'posted']);
        }else $handler->reject($b,$d,$decision);
        DB::table('catalog_change_requests')->where('business_id',$b->id)->where('id',$id)->update(['approval_status'=>$decision,'pending_key'=>null,'decided_by'=>$actor,'decided_at'=>now(),'updated_at'=>now()]);
    }
    public function pending(Business $b,string $scope): \Illuminate\Support\Collection {
        self::action($scope);$this->ready();
        return DB::table('catalog_change_requests')->where('business_id',$b->id)->where('scope',$scope)->where('approval_status','Pending')->orderByDesc('id')->limit(100)->get(['id','record_id','operation','created_at','after_data']);
    }
    public function message(object $d): string {return $d->approval_status==='Pending'?t('Submitted for approval. No live stock or accounting change.','অনুমোদনের আবেদন জমা হয়েছে। স্টক বা হিসাবে পরিবর্তন হয়নি।'):t('Saved successfully.','সফলভাবে সংরক্ষিত হয়েছে।');}
}
