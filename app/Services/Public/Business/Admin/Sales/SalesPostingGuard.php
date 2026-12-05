<?php
namespace App\Services\Public\Business\Admin\Sales;

use App\Models\Business;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;

class SalesPostingGuard
{
    /** Legacy direct service calls may operate only when their corresponding sales workflow is absent. */
    public static function requireNoWorkflow(Business $business,string $menu): void
    {
        if (!Schema::hasTable('approval_workflows')) return;
        $module=DB::table('modules')->where('slug','sales')->whereNull('deleted_at')->first();
        if (!$module) return;
        $row=DB::table('menus')->where('module_id',$module->id)->where('slug',$menu)->whereNull('deleted_at')->first();
        $keys=['module:'.$module->id];if($row)$keys[]='menu:'.$row->id;
        if($row&&Schema::hasColumn('approval_workflows','action_key')&&DB::table('approval_workflows')->where('business_id',$business->id)->where('module_id',$module->id)->where('menu_id',$row->id)->whereNotNull('action_key')->where('is_enabled',true)->exists())self::fail('This legacy sales path is covered by an action policy. Use its registered document service.');
        if(DB::table('approval_workflows')->where('business_id',$business->id)->whereIn('scope_key',$keys)->where('is_enabled',true)->exists()) self::fail('This sales action requires a document approval. Submit it through its registered menu.');
    }
    public static function requireOnlineReview(Business $business,\App\Models\Public\Business\Admin\Sales\Orders\Order $order,string $action): void
    {
        if($order->channel!=='online')return;
        if(app(\App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry::class)->configuredWorkflow($business,$action)) self::fail('This online action requires the E-Commerce customer request approval path.');
    }
    public static function fail(string $message): never { throw ValidationException::withMessages(['approval'=>$message]); }
    /** Managed order/return documents can write stock and journals only inside their posting transaction. */
    public static function check(Business $business,string $source,?int $id): void
    {
        if($source==='order_cancel'){
            if(Schema::hasTable('sales_action_requests') && DB::transactionLevel()>0 && DB::table('sales_action_requests')->where('business_id',$business->id)->where('kind','cancel')->where('document_id',$id)->whereNull('deleted_at')->where('approval_status','Approved')->where('posting_status','posting')->lockForUpdate()->first())return;
            if(DB::table('orders')->where('business_id',$business->id)->where('id',$id)->whereNotNull('branch_id')->exists())self::fail('Located sale reversal requires its approved cancellation instruction.');
            self::requireNoWorkflow($business,'orders');return;
        }
        if(!in_array($source,['order','return'],true))return;
        $table=$source==='order'?'orders':'returns';
        if(!Schema::hasColumn($table,'posting_status'))return;
        $row=DB::table($table)->where('business_id',$business->id)->where('id',$id)->whereNull('deleted_at')->lockForUpdate()->first();
        if(!$row)self::fail('Sales source document missing.');
        // Historical and unmigrated channels use NULL. They keep their existing lifecycle.
        if(($row->posting_status!==null||($row->branch_id??null)!==null) && (DB::transactionLevel()<1 || $row->approval_status!=='Approved' || $row->posting_status!=='posting')) self::fail('Sales document posting is not authorized.');
        if($source==='order' && $row->status!=='confirmed')self::fail('Only a confirmed sale may post.');
    }
    public static function approvedAction(Business $business,int $id,string $kind,int $target): object
    {
        if(DB::transactionLevel()<1)self::fail('Sales action requires a transaction.');
        $row=DB::table('sales_action_requests')->where('business_id',$business->id)->where('id',$id)->where('kind',$kind)->where('document_id',$target)->whereNull('deleted_at')->where('approval_status','Approved')->where('posting_status','posting')->lockForUpdate()->first();
        if(!$row)self::fail('Sales action is not approved for posting.');
        $source=DB::table($kind==='cancel'?'orders':'returns')->where('business_id',$business->id)->where('id',$target)->lockForUpdate()->first();
        if(!$source)self::fail('Sales action source is missing.');
        app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->same($business,$row,$source);
        return $row;
    }
}
