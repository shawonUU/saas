<?php
namespace App\Http\Controllers\Public\Business\Admin\Sales\Returns;
use App\Http\Controllers\Controller;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Sales\Returns\SaleRefundApprovalService;
use Illuminate\Http\Request;
class RefundController extends Controller
{
    public function refund(Request $r,Access $a,SaleRefundApprovalService $service)
    {
        $v=$a->check($r,'sales','returns',null,'update');$record=$service->submit($v['business'],$v['user'],$r->all());
        return back()->with('success',$record->posting_status==='posted'?t('Refund posted.','রিফান্ড পোস্ট হয়েছে।'):t('Refund saved for approval. No payment posted.','রিফান্ড অনুমোদনের জন্য সংরক্ষিত। পেমেন্ট পোস্ট হয়নি।'));
    }
}
