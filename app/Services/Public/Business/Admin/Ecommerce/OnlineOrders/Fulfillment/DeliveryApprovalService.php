<?php
namespace App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryChangeRequest;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Finance\FinanceDocumentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class DeliveryApprovalService extends FinanceDocumentService
{
    protected function action(): string {return Actions::FULFILLMENT;}
    protected function permission(): string {return 'update';}
    protected function model(): string {return DeliveryChangeRequest::class;}
    protected function ready(): void {parent::ready();if(!Schema::hasTable('delivery_change_requests'))$this->fail('Run Phase 4C migration.');}
    protected function rules(): array {return ['order_id'=>'required|integer|min:1','delivery_status'=>'required|in:pending,packed,shipped,delivered','tracking_number'=>'nullable|string|max:120'];}
    protected function submissionLocation(Business $b,BusinessUser $actor,array $data): array {return app(SalesLocation::class)->target($b,$actor,'orders',(int)$data['order_id']);}
    private function order(Business $b,int $id): Order
    {
        $o=Order::where('business_id',$b->id)->whereNull('deleted_at')->where('channel','online')->lockForUpdate()->findOrFail($id);
        if($o->status!=='confirmed'||($o->posting_status!==null&&($o->approval_status!=='Approved'||$o->posting_status!=='posted')))$this->fail('Only confirmed and posted online orders may be fulfilled.');
        if(\App\Models\Retail\CourierShipment::where('business_id',$b->id)->where('order_id',$id)->whereIn('status',['processing','unknown'])->exists())$this->fail('Resolve the uncertain courier booking before changing delivery.');
        return $o;
    }
    private function transition(Order $o,string $status): void
    {
        $rank=['pending'=>0,'packed'=>1,'shipped'=>2,'delivered'=>3];
        if(!isset($rank[$o->delivery_status],$rank[$status])||$rank[$status]<$rank[$o->delivery_status])$this->fail('Delivery status cannot go backwards.','delivery_status');
    }
    protected function createDocument(Business $b,array $data,array $identity): Model
    {
        $o=$this->order($b,(int)$data['order_id']);$this->transition($o,$data['delivery_status']);
        if(DeliveryChangeRequest::where('business_id',$b->id)->where('order_id',$o->id)->whereNull('deleted_at')->where('approval_status','Pending')->exists())$this->fail('Delivery change already awaiting approval.');
        return DeliveryChangeRequest::create($identity+['order_id'=>$o->id,'previous_status'=>$o->delivery_status,'previous_tracking'=>$o->tracking_number,'delivery_status'=>$data['delivery_status'],'tracking_number'=>$data['tracking_number']??null]);
    }
    public function snapshot(Business $b,int $id): array
    {
        $doc=$this->document($b,$id);$o=$this->order($b,(int)$doc->order_id);
        return $this->review($b,$doc,'Delivery '.$o->order_no,'Manual delivery status change',0,['order'=>$o->order_no,'previous_status'=>$doc->previous_status,'previous_tracking'=>$doc->previous_tracking,'new_status'=>$doc->delivery_status,'new_tracking'=>$doc->tracking_number])+['order_id'=>(int)$o->id,'current_status'=>$o->delivery_status,'current_tracking'=>$o->tracking_number]+app(SalesLocation::class)->snapshot($doc);
    }
    protected function validateDocument(Business $b,Model $doc): void
    {
        $o=$this->order($b,(int)$doc->order_id);app(SalesLocation::class)->same($b,$doc,$o);$this->transition($o,$doc->delivery_status);
        if($o->delivery_status!==$doc->previous_status||(string)$o->tracking_number!==(string)$doc->previous_tracking)$this->fail('Delivery changed since submission. Cancel and resubmit.');
    }
    protected function postDocument(Business $b,Model $doc): void
    {$this->order($b,(int)$doc->order_id)->update(['delivery_status'=>$doc->delivery_status,'tracking_number'=>$doc->tracking_number]);}
}
