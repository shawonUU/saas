<?php

namespace App\Http\Controllers\Public\Business\Public;

use App\Http\Controllers\Controller;
use App\Models\Configurations\Product;
use App\Models\Configurations\Variant;
use App\Services\Public\Business\Admin\Sales\Orders\Sales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ShopController extends Controller
{
    public function index(Request $r)
    {
        $b = $r->attributes->get('current_business');

        $query = Product::where('business_id', $b->id)
            ->where('is_active', true)
            ->whereHas('variants', fn($q) => $q->where('is_active', true));

        if ($q = trim((string) $r->query('q', ''))) {
            $query->where('name', 'like', '%' . mb_substr($q, 0, 100) . '%');
        }

        $products = $query->with([
            'variants' => fn($q) => app(\App\Services\Public\Business\Admin\Configurations\Branch\PrimaryWarehouseAvailability::class)->selectStock($b,$q->where('is_active', true)->with(['size', 'color']))
        ])->latest()->paginate(24)->withQueryString();

        $shippings = DB::table('config_shipping_methods')->where('approval_status','Approved')->whereNull('deleted_at')
            ->where('business_id', $b->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $campaigns = \App\Models\Retail\Campaign::where('business_id', $b->id)
            ->where('is_active', true)->where('approval_status','Approved')->whereNull('deleted_at')
            ->where(fn($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->get();

        $onlinePaymentEnabled = app(\App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BranchDayService::class)->gatewayAvailable($b) && !app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderApprovalService::class)->required($b) && \App\Models\Retail\Integration::where('business_id', $b->id)
            ->where('provider', 'sslcommerz')
            ->where('is_active', true)
            ->exists();

        return view('public.business.public.retail.shop', compact(
            'b',
            'products',
            'shippings',
            'campaigns',
            'onlinePaymentEnabled'
        ));
    }

    public function checkout(Request $r, Sales $sales)
    {
        $b = $r->attributes->get('current_business');

        // Build the shipping address from the visible fields as well as supporting the
        // older checkout form. A missing/stale JavaScript hidden field cannot lose it.
        if(is_string($r->input('address_line'))&&trim($r->input('address_line'))!==''){
            $parts=[];
            foreach(['address_line','city','district'] as $field){
                if(is_string($r->input($field))&&trim($r->input($field))!=='')$parts[]=trim($r->input($field));
            }
            $r->merge(['customer_address'=>implode(', ',$parts)]);
        }

        $d = $r->validate([
            'request_key' => 'required|uuid',
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|string|max:40',
            'customer_email' => 'nullable|required_if:payment_choice,sslcommerz|email|max:255',
            'payment_choice' => 'required|in:cod,sslcommerz',
            'marketing_opt_in' => 'nullable|boolean',
            'customer_address' => 'required|string|max:2000',
            'address_line' => 'nullable|string|max:1400',
            'customer_note' => 'nullable|string|max:450',
            'district' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'emergency_phone' => 'nullable|string|max:40',
            'coupon_code' => 'nullable|string|max:50',
            'shipping_method_id' => 'nullable|integer',
            'items' => 'required|array|min:1|max:100',
            'items.*.variant_id' => 'required|integer|distinct',
            'items.*.quantity' => 'required|integer|min:1|max:999'
        ]);

        if (!empty($d['customer_note'])) {
            $d['customer_address'] .= "\nNote: " . $d['customer_note'];
        }

        if (!empty($d['emergency_phone'])) {
            $d['customer_address'] .= "\nAlt phone: " . $d['emergency_phone'];
        }
        if(mb_strlen($d['customer_address'])>2000)throw \Illuminate\Validation\ValidationException::withMessages(['customer_address'=>t('Please shorten the address or delivery note.','ঠিকানা বা ডেলিভারি নোট সংক্ষিপ্ত করুন।')]);
        unset($d['address_line']);

        if ($d['payment_choice'] === 'sslcommerz') {
            if(!app(\App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BranchDayService::class)->gatewayAvailable($b))throw \Illuminate\Validation\ValidationException::withMessages(['payment'=>'Online prepayment is unavailable while the fulfillment branch uses independent day closing.']);
            app(\App\Services\SslCommerz::class)->integration($b);
        }

        $customer = \Illuminate\Support\Facades\Auth::guard('business_customer')->user();
        if ($customer && (int)$customer->business_id === (int)$b->id && $customer->is_active && $customer->approval_status === 'Approved') {
            $d['customer_id'] = $customer->id;
        }
        $order = app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderApprovalService::class)->checkout($b,$d);
        $r->session()->put('checkout.completed.'.$b->id.'.'.$order->order_no,true);

        if (!empty($d['request_key'])) {
            \App\Models\Retail\AbandonedCart::where('business_id', $b->id)
                ->where('cart_key', $d['request_key'])
                ->update(['status' => 'converted']);
        }

        if ($d['payment_choice'] === 'sslcommerz') {
            return redirect()->to(
                \Illuminate\Support\Facades\URL::temporarySignedRoute(
                    'business.customer.gateway.start',
                    now()->addMinutes(15),
                    ['business' => $b->domain, 'order' => $order->order_no]
                )
            );
        }

        return redirect()->route('business.customer.shop.success', [
            'order' => $order->order_no
        ])->with('success', t(
            'Order placed successfully.',
            'অর্ডার সফলভাবে গ্রহণ করা হয়েছে।'
        ));
    }

    public function saveCart(Request $r)
    {
        $b = $r->attributes->get('current_business');

        $d = $r->validate([
            'request_key' => 'required|uuid',
            'marketing_opt_in' => 'accepted',
            'customer_name' => 'nullable|string|max:255',
            'customer_phone' => 'required|string|max:40',
            'items' => 'required|array|min:1|max:100',
            'items.*.variant_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:999'
        ]);

        $subtotal = 0;
        $items = [];

        foreach ($d['items'] as $line) {
            $variant = Variant::where('business_id', $b->id)
                ->where('is_active', true)
                ->with('product')
                ->findOrFail($line['variant_id']);

            if (!$variant->product?->is_active) {
                abort(422);
            }

            $subtotal += round((float) $variant->price * (int) $line['quantity'], 2);

            $items[] = [
                'variant_id' => $variant->id,
                'quantity' => (int) $line['quantity']
            ];
        }

        \App\Models\Retail\AbandonedCart::updateOrCreate(
            [
                'business_id' => $b->id,
                'cart_key' => $d['request_key']
            ],
            [
                'customer_name' => $d['customer_name'] ?? null,
                'customer_phone' => $d['customer_phone'],
                'items' => json_encode($items),
                'subtotal' => round($subtotal, 2),
                'status' => 'abandoned'
            ]
        );

        return response()->json(['saved' => true]);
    }

    public function success(Request $r, string $business, string $order)
    {
        $b = $r->attributes->get('current_business');
        $customer=$r->user('business_customer');
        $trackedOrderId=$customer&&(int)$customer->business_id===(int)$b->id
            ?\App\Models\Public\Business\Admin\Sales\Orders\Order::where('business_id',$b->id)->where('customer_id',$customer->id)->where('channel','online')->whereNull('deleted_at')->where('order_no',$order)->value('id'):null;

        return view('public.business.public.ecommerce.checkout.success', [
            'business' => $b,
            'orderNo' => $order,
            'trackedOrderId'=>$trackedOrderId,
            'clearCheckoutCart'=>(bool)$r->session()->pull('checkout.completed.'.$b->id.'.'.$order,false),
            'categories' => app(
                \App\Services\Public\Business\Public\Ecommerce\Catalog\Products\CatalogService::class
            )->categories($b)
        ]);
    }
}
