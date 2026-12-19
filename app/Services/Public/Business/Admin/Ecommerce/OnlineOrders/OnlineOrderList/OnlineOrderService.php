<?php
namespace App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
class OnlineOrderService {
 public function query(Business $business){return Order::where('business_id',$business->id)->where('channel','online')->whereNull('deleted_at');}
 public function workspace(Business $business,BusinessUser $actor){return app(SalesLocation::class)->scope($this->query($business),$business,$actor)->whereNull('deleted_at');}
 public function orderIds(Business $business,BusinessUser $actor){return $this->workspace($business,$actor)->select('id');}
 public function customer(Business $business,int $customerId){return $this->query($business)->where('customer_id',$customerId);}
}
