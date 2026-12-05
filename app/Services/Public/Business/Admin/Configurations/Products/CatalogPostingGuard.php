<?php
namespace App\Services\Public\Business\Admin\Configurations\Products;

use App\Models\Business;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;

/** Reject pending/failed new products at the shared stock boundary. Legacy records are not reclassified. */
final class CatalogPostingGuard
{
    public static function checkVariant(Business $b,int $variantId,string $source): void {
        if(!Schema::hasTable('catalog_change_requests'))return; // Compatibility for historical migrations.
        $variant=DB::table('variants')->where('business_id',$b->id)->where('id',$variantId)->lockForUpdate()->first(['id','product_id']);
        if(!$variant)abort(404);
        $query=DB::table('catalog_change_requests')->where('business_id',$b->id)->where('scope','products')->where('record_id',$variant->product_id);
        if((clone $query)->where('operation','create')->where('approval_status','!=','Approved')->exists())self::fail('Product creation has not been approved.');
        // Managed catalog opening stock can only be posted while an approved revision is executing.
        if($source==='opening'&&(clone $query)->exists()&&(DB::transactionLevel()<1||!(clone $query)->where('approval_status','Approved')->where('posting_status','posting')->lockForUpdate()->first()))self::fail('Opening inventory posting is not authorized.');
    }
    private static function fail(string $message): never {throw ValidationException::withMessages(['approval'=>$message]);}
}
