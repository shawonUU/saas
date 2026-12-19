<?php
namespace App\Services\Public\Business\Admin\Sales\Pos;

use App\Models\Business;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Sales\Orders\SalesOrderApprovalService;

class RetailSaleApprovalService extends SalesOrderApprovalService
{
    protected function action(): string { return Actions::RETAIL_SALE; }
    protected function orderType(): string { return 'retail_pos'; }
    protected function rules(): array
    {
        return parent::rules()+['expected_total'=>'required|numeric|min:0|decimal:0,2','payment_mode'=>'required|in:full,partial,due','tendered'=>'required|numeric|min:0|decimal:0,2|max:999999999999'];
    }
    protected function normalized(Business $business,array $data): array
    {
        $data=parent::normalized($business,$data);$data['shipping']=0;if(isset($data['_order_workflow_version']))$data['service_type']='counter';return $data;
    }
    protected function payment(Business $business,array $data,array $totals,bool $checkPolicy=true): array
    {
        $total=round((float)$totals['total'],2);if(abs($total-(float)$data['expected_total'])>.001)$this->fail('Price changed. Review the cart and try again.','expected_total');$tendered=round((float)$data['tendered'],2);$mode=$data['payment_mode'];$method=$data['payment_method']??'cash';
        $paid=$mode==='due'?0:($mode==='full'?$total:$tendered);
        if($mode==='full'&&($tendered<$total||($method==='bank'&&$tendered!==$total)))$this->fail('Check the received amount.','tendered');
        if($mode==='partial'&&($paid<=0||$paid>=$total))$this->fail('Partial payment must be below total.','tendered');
        if($paid<$total&&empty($data['customer_id']))$this->fail('Select a registered customer for credit sales.','customer_id');
        $registry=app(Actions::class);
        if($checkPolicy && $paid>0 && $registry->workflowFor($business,$this->action(),['total'=>number_format((float)$totals['total'],2,'.','')]+array_intersect_key($data,array_flip(['branch_id','warehouse_id']))))$this->fail('Approval-required POS sales must use Due with a registered customer; collect payment separately after approval.','payment_mode');
        $data['pay_amount']=$paid;return parent::payment($business,$data,$totals,$checkPolicy);
    }
}
