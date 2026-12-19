<?php

namespace App\Services\Public\Business\Admin\Sales\Orders;

use App\Models\Business;
use App\Models\Configurations\Variant;
use App\Models\Sales\Discount;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Public\Business\Admin\Sales\Orders\OrderItem;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use App\Services\Public\Business\Admin\Finance\Payments;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Sales\RestaurantPos\RecipeConsumption;
use App\Services\Public\Business\Admin\Sales\RestaurantPos\RestaurantOrderPricing;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Sales
{
    /** The optional draft is loaded by the restaurant workflow, never from a client price payload. */
    public function create(Business $business, array $data, string $channel = 'admin', ?Order $draft = null): Order
    {
        return DB::transaction(function () use ($business, $data, $channel, $draft): Order {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            if (!in_array($channel, ['admin', 'online', 'pos', 'restaurant'], true)) $this->fail('channel', t('Invalid order source.', 'অর্ডারের উৎস সঠিক নয়।'));
            $source = $channel === 'online' ? 'online' : 'admin';
            $orderType = match ($channel) { 'pos' => 'retail_pos', 'restaurant' => 'restaurant', default => 'standard' };
            if(in_array($channel,['admin','pos'],true)&&app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->current($business)&&!app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->current($business)->is_default)$this->fail('branch','Use the branch-aware sales document service.');
            if(in_array($channel,['admin','pos'],true)) \App\Services\Public\Business\Admin\Sales\SalesPostingGuard::requireNoWorkflow($business,$channel==='admin'?'orders':'retail-pos');
            $registry=app(\App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry::class);
            $action=match($channel){'restaurant'=>$registry::RESTAURANT_BILL,'online'=>$registry::ONLINE_ORDER,default=>null};
            if($action && $registry->configuredWorkflow($business,$action)) $this->fail('approval','This sale requires document approval. Use the registered checkout flow.');
            $key = (string) ($data['request_key'] ?? '');
            $onlineHash=$channel==='online'?hash('sha256',json_encode(array_diff_key($data,array_flip(['branch_id','warehouse_id'])),JSON_THROW_ON_ERROR)):null;
            $location=[];

            if ($draft) {
                $draft = Order::where('business_id', $business->id)->where('order_type', 'restaurant')
                    ->lockForUpdate()->findOrFail($draft->id);
                if ($draft->status === 'confirmed') {
                    return $draft;
                }
                if ($draft->status !== 'draft' || $channel !== 'restaurant' || $draft->branch_id!==null || $draft->posting_status!==null || $draft->approval_input!==null) {
                    $this->fail('order', t('This check cannot be posted.', 'এই বিলটি পোস্ট করা যাবে না।'));
                }
                $lines = app(RestaurantOrderPricing::class)->storedLines($business, $draft);
            } else {
                if ($channel === 'restaurant') {
                    $this->fail('order', t('Save the restaurant check before billing.', 'বিল করার আগে রেস্তোরাঁর অর্ডার সংরক্ষণ করুন।'));
                }
                if ($key !== '') {
                    $existing = Order::where('business_id', $business->id)->where('request_key', $key)->first();
                    if ($existing) {
                        if ($existing->channel !== $source || $existing->order_type !== $orderType || $existing->status === 'draft' || $existing->approval_input!==null) {
                            $this->fail('request_key', t('The sale reference belongs to another operation.', 'বিক্রয় রেফারেন্সটি অন্য কাজের জন্য ব্যবহার করা হয়েছে।'));
                        }

                        if($channel==='online'&&($existing->request_hash!==null&&$existing->request_hash!==$onlineHash||$existing->deleted_at))$this->fail('request_key','Checkout reference already used with different data.');
                        return $existing;
                    }
                }
                if($channel==='online'){
                    $location=app(\App\Services\Public\Business\Admin\Configurations\Branch\PrimaryWarehouseAvailability::class)->location($business);
                    $days=app(\App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BusinessDateService::class);$day=$days->current($business);$day=$day->newQuery()->whereKey($day->id)->lockForUpdate()->firstOrFail();
                    if($days->status($day)['overdue'])$this->fail('business_date','Close the overdue business day before posting.');
                    $data=array_replace($data,$location);
                    // Check the exact source warehouse and recipe needs before creating any order.
                    $this->prepareDocument($business,$data,$channel);
                }
                if(in_array($channel,['admin','pos'],true))app(\App\Services\Public\Business\Admin\Configurations\Products\BranchCatalogPricing::class)->assertLegacySale($business,$data['items']);
                $lines = $this->saleLines($business, $data['items'], $channel);
            }

            [$lines,$totals,$costTotal]=$this->prepareTotals($business,$data,$channel,$lines);
            $values = [
                'status' => 'confirmed', 'posted_at' => now(), 'subtotal' => $totals['subtotal'], 'discount' => $totals['discount'],
                'coupon_code' => $totals['code'] ?: null, 'shipping' => $totals['shipping'],
                'tax' => $totals['tax'], 'total' => $totals['total'],
            ];
            if ($draft) {
                $draft->update($values);
                $order = $draft;
            } else {
                $order = Order::create(array_merge($values, $location, $channel==='online'?['approval_status'=>'Approved','approved_by'=>null,'approved_at'=>now(),'posting_status'=>'posting','request_hash'=>$onlineHash]:[], [
                    'business_id' => $business->id,
                    'order_no' => getGenerateCode(Order::where('business_id', $business->id), 'order_no', 'SO'),
                    'request_key' => $key ?: null, 'customer_id' => $data['customer_id'] ?? null,
                    'channel' => $source, 'order_type' => $orderType,
                    'service_type' => $channel === 'online' ? 'delivery' : ($data['service_type'] ?? 'counter'),
                    'paid' => 0, 'credited' => 0,
                    'customer_name' => $data['customer_name'] ?? null, 'customer_email' => $data['customer_email'] ?? null,
                    'customer_phone' => $data['customer_phone'] ?? null, 'customer_address' => $data['customer_address'] ?? null,
                ]));
            }

            foreach ($lines as $line) {
                $itemValues = [
                    'cost' => $line['cost'], 'recipe_snapshot' => $line['recipe'],
                    'price' => $line['price'], 'line_total' => $line['amount'],
                ];
                if ($draft) {
                    if ($line['item']->kitchen_status === 'draft') {
                        $itemValues['base_price'] = $line['base_price'];
                        $itemValues['modifier_snapshot'] = $line['modifiers'];
                    }
                    $line['item']->update($itemValues);
                } else {
                    OrderItem::create(array_merge($itemValues, [
                        'business_id' => $business->id, 'order_id' => $order->id, 'variant_id' => $line['variant']->id,
                        'name' => $line['product']->name, 'quantity' => $line['qty'], 'returned_quantity' => 0,
                        ...($channel==='online'?['approval_status'=>'Approved','approved_at'=>now()]:[]),
                    ]));
                }

            }
            $mysql=$channel==='online'&&DB::getDriverName()==='mysql';
            if($mysql){$oldDate=DB::selectOne('SELECT @saas_business_date AS value')->value;DB::statement('SET @saas_business_date=?',[$day->open_date->toDateString()]);}
            try{
                $this->postLines($business,$order,$data,$lines,$totals,$costTotal);
                if($channel==='online')$order->update(['posting_status'=>'posted','posting_business_date'=>$day->open_date->toDateString()]);
            }finally{if($mysql)DB::statement('SET @saas_business_date=?',[$oldDate]);}

            return $order->fresh();
        });
    }


    private function prepareTotals(Business $business,array $data,string $channel,array $lines): array
    {
        $totals = $this->totals($business, $data, array_sum(array_column($lines, 'amount')), $channel);
        if (array_key_exists('expected_total', $data) && abs($totals['total'] - (float) $data['expected_total']) > .001) {
            $this->fail('expected_total', t('Prices or charges changed. Review and save the check again.', 'মূল্য বা চার্জ পরিবর্তন হয়েছে। বিল যাচাই করে আবার সংরক্ষণ করুন।'));
        }

        $recipes = app(RecipeConsumption::class);
        $costTotal = 0;
        foreach ($lines as &$line) {
            $frozen = isset($line['item']) ? $line['item']->recipe_snapshot : null;
            $line['recipe'] = $recipes->snapshot($business, $line['variant'], $frozen);
            if ($line['recipe']) {
                $lineCost = $recipes->lineCost($line['recipe'], $line['qty']);
                $line['cost'] = round($lineCost / $line['qty'], 5);
                $costTotal += $lineCost;
            } elseif ($line['product']->track_stock) {
                $costTotal += round($line['qty'] * $line['cost'], 2);
            }
        }
        unset($line);
        $costTotal = round($costTotal, 2);

        return [$lines,$totals,$costTotal];
    }
    private function postLines(Business $business,Order $order,array $data,array $lines,array $totals,float $costTotal): void
    {
        $recipes=app(RecipeConsumption::class);
        foreach($lines as $line){
            if ($line['product']->track_stock) {
                app(Inventory::class)->move($business, $line['variant'], -$line['qty'], 'sale', $line['cost'], 'order', $order->id, $order->order_no, $order->warehouse_id===null?null:(int)$order->warehouse_id);
            } elseif ($line['recipe']) {
                $recipes->consume($business, $order, $line['recipe'], $line['qty']);
            }
        }

        $entries = [
            '1200' => [$totals['total'], 0],
            '4000' => [0, round($totals['base'] - ($totals['inclusive'] ? $totals['tax'] : 0), 2)],
            '4100' => [0, $totals['shipping']], '2100' => [0, $totals['tax']],
            '5000' => [$costTotal, 0], '1300' => [0, $costTotal],
        ];
        $entries = array_filter($entries, fn (array $entry): bool => $entry[0] > 0 || $entry[1] > 0);
        if ($entries) {
            app(Accounting::class)->post($business, 'order', $order->id, $order->order_no, $entries);
        }
        if (! empty($data['pay_amount'])) {
            app(Payments::class)->payOrder($business, $order, (float) $data['pay_amount'], (string) ($data['payment_method'] ?? 'cash'), (string) ($data['payment_reference'] ?? ''));
        }

    }

    /** Prepare without changing stock, journals, order balances or payments. */
    public function prepareDocument(Business $business,array $data,string $channel): array
    {
        if(!in_array($channel,['admin','pos','online'],true) || DB::transactionLevel()<1)$this->fail('approval','Invalid sales preparation.');
        $branch=null;
        if(in_array($channel,['admin','pos'],true)&&isset($data['branch_id'],$data['warehouse_id']))$branch=(int)app(\App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation::class)->verify($business,(int)$data['branch_id'],(int)$data['warehouse_id'])->branch_id;
        if(in_array($channel,['admin','pos'],true)&&$branch===null)app(\App\Services\Public\Business\Admin\Configurations\Products\BranchCatalogPricing::class)->assertLegacySale($business,$data['items']);
        $lines=$this->saleLines($business,$data['items'],$channel,$branch);
        return $this->prepareApprovalLines($business,$data,$channel,$lines);
    }
    public function prepareRestaurantDocument(Business $business,Order $order,array $data): array
    {
        if(DB::transactionLevel()<1 || (int)$order->business_id!==(int)$business->id || $order->order_type!=='restaurant' || $order->status!=='draft')$this->fail('approval','Invalid restaurant bill preparation.');
        $location=app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->identity($business,$order);
        return $this->prepareApprovalLines($business,array_replace($data,$location),'restaurant',app(RestaurantOrderPricing::class)->storedLines($business,$order));
    }
    private function prepareApprovalLines(Business $business,array $data,string $channel,array $lines): array
    {
        [$lines,$totals,$costTotal]=$this->prepareTotals($business,$data,$channel,$lines);
        $needs=[];$items=[];
        foreach($lines as $line){
            $variant=$line['variant'];$product=$line['product'];$qty=$line['qty'];
            if($product->is_ingredient)$this->fail('items','Ingredients cannot be sold directly.');
            if($product->track_stock)$needs[$variant->id]=($needs[$variant->id]??0)+$qty;
            foreach($line['recipe'] as $ingredient){$amount=round($qty*$ingredient['quantity'],3);if($amount<=0)$this->fail('items','Recipe quantity below stock precision.');$i=$ingredient['ingredient_variant_id'];$needs[$i]=($needs[$i]??0)+$amount;}
            $items[]=['variant_id'=>(int)$variant->id,'name'=>(string)$product->name,'quantity'=>number_format($qty,3,'.',''),'price'=>number_format($line['price'],2,'.',''),'cost'=>number_format($line['cost'],5,'.',''),'total'=>number_format($line['amount'],2,'.',''),'tracked'=>(bool)$product->track_stock,'recipe'=>$line['recipe']];
            if($channel==='restaurant') $items[array_key_last($items)]+=['item_id'=>(int)$line['item']->id,'base_price'=>number_format($line['base_price'],2,'.',''),'modifiers'=>$line['modifiers']];
        }
        $warehouseId=null;
        if(in_array($channel,['admin','pos','restaurant','online'],true)&&isset($data['warehouse_id'],$data['branch_id'])){
            $warehouseId=(int)app(\App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation::class)->verify($business,(int)$data['branch_id'],(int)$data['warehouse_id'])->id;
        }
        foreach($needs as $variantId=>$qty){
            $stock=DB::table('warehouse_stocks as s')->join('warehouses as w','w.id','=','s.warehouse_id')->where('s.business_id',$business->id)->where('w.business_id',$business->id)->when($warehouseId,fn($q)=>$q->where('w.id',$warehouseId),fn($q)=>$q->where('w.code','MAIN'))->where('w.is_active',true)->whereNull('w.deleted_at')->where('s.variant_id',$variantId)->value('s.quantity')??0;
            $variant=Variant::where('business_id',$business->id)->findOrFail($variantId);
            if(round((float)$stock-$qty,3)<0 || round((float)$variant->stock-$qty,3)<0)$this->fail('stock','Insufficient available stock.');
        }
        $frozenTotals=[];foreach($totals as $key=>$value)$frozenTotals[$key]=is_float($value)?number_format($value,2,'.',''):$value;
        return ['lines'=>$lines,'totals'=>$totals,'costTotal'=>$costTotal,'snapshot'=>['totals'=>$frozenTotals,'items'=>$items,'cost_total'=>number_format($costTotal,2,'.','')]];
    }
    /** Post the already-saved document, never create a second order. */
    public function postDocument(Business $business,Order $order,array $data,array $prepared): void
    {
        $order=Order::where('business_id',$business->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($order->id);
        if(DB::transactionLevel()<1 || $order->approval_status!=='Approved'||$order->posting_status!=='posting'||$order->status!=='draft')$this->fail('approval','Order posting not authorized.');
        $order->update(['status'=>'confirmed','posted_at'=>now()]);
        $this->postLines($business,$order,$data,$prepared['lines'],$prepared['totals'],$prepared['costTotal']);
        $order->items()->where('business_id',$business->id)->update(['approval_status'=>'Approved','approved_by'=>$order->approved_by,'approved_at'=>$order->approved_at]);
    }

    /** Common authoritative discount, tax and delivery calculation for every sales channel. */
    public function totals(Business $business, array $data, float $subtotal, string $channel = 'admin'): array
    {
        $subtotal = round($subtotal, 2);
        if (! is_finite($subtotal) || $subtotal < 0 || $subtotal > 999999999999) {
            $this->fail('items', t('The order amount is invalid.', 'অর্ডারের মূল্য সঠিক নয়।'));
        }
        $discount = 0;
        $code = strtoupper(trim((string) ($data['coupon_code'] ?? '')));
        if ($code !== '') {
            $coupon = Discount::where('business_id', $business->id)->where('code', $code)
                ->where('is_active', true)->whereNull('deleted_at')->first();
            if (! $coupon || ($coupon->starts_at && now()->lt($coupon->starts_at)) || ($coupon->ends_at && now()->gt($coupon->ends_at))) {
                $this->fail('coupon_code', t('Coupon is invalid or expired.', 'কুপনটি ভুল অথবা মেয়াদ শেষ।'));
            }
            $discount = $coupon->type === 'percent'
                ? round($subtotal * min((float) $coupon->value, 100) / 100, 2)
                : (float) $coupon->value;
        } elseif ($channel !== 'online') {
            $discount = round((float) ($data['discount'] ?? 0), 2);
        }
        $discount = max(0, min($discount, $subtotal));
        $shipping = round((float) ($data['shipping'] ?? 0), 2);
        if ($channel === 'online') {
            $shipping = 0;
            if (! empty($data['shipping_method_id'])) {
                $method = DB::table('config_shipping_methods')->where('approval_status','Approved')->where('business_id', $business->id)
                    ->where('is_active', true)->whereNull('deleted_at')->where('id', $data['shipping_method_id'])->first();
                if (! $method) {
                    $this->fail('shipping_method_id', t('Invalid shipping method.', 'ডেলিভারি পদ্ধতি সঠিক নয়।'));
                }
                $shipping = round((float) $method->charge, 2);
            }
        }
        if (! is_finite($shipping) || $shipping < 0 || $shipping > 999999999999) {
            $this->fail('shipping', t('Invalid delivery charge.', 'ডেলিভারি চার্জ সঠিক নয়।'));
        }
        $rate = 0;
        $inclusive = false;
        if ($channel !== 'online' && ! empty($data['tax_id'])) {
            $tax = DB::table('config_taxes')->where('approval_status','Approved')->where('business_id', $business->id)->where('is_active', true)
                ->whereNull('deleted_at')->where('id', $data['tax_id'])->first();
            if (! $tax) {
                $this->fail('tax_id', t('Invalid tax.', 'কর সঠিক নয়।'));
            }
            $rate = (float) $tax->rate;
            $inclusive = $tax->calculation_type === 'inclusive';
        }
        $base = round($subtotal - $discount, 2);
        $tax = $inclusive && $rate > 0 ? round($base - $base / (1 + $rate / 100), 2) : round($base * $rate / 100, 2);
        $total = round($base + $shipping + ($inclusive ? 0 : $tax), 2);

        return compact('subtotal', 'discount', 'shipping', 'tax', 'total', 'inclusive', 'base', 'code');
    }

    private function saleLines(Business $business, array $rows, string $channel, ?int $branch = null): array
    {
        $lines = [];
        foreach ($rows as $row) {
            $variant = Variant::with('product')->where('business_id', $business->id)->where('is_active', true)
                ->whereNull('deleted_at')->lockForUpdate()->findOrFail($row['variant_id']);
            $product = $variant->product;
            $qty = round((float) $row['quantity'], 3);
            if (! $product || ! $product->is_active
                || (int) $product->business_id !== (int) $business->id || ! is_finite($qty) || $qty <= 0
                || ($channel === 'online' && $product->is_ingredient)) {
                $this->fail('items', t('Invalid or inactive product.', 'পণ্যটি সঠিক নয় অথবা নিষ্ক্রিয়।'));
            }
            if ($product->track_stock && (float) $variant->stock < $qty) {
                $this->fail('items', t('Insufficient stock: ', 'পর্যাপ্ত স্টক নেই: ').$variant->sku);
            }
            $price = $branch===null?(float)$variant->price:app(\App\Services\Public\Business\Admin\Configurations\Products\BranchCatalogPricing::class)->price($business,$variant,$branch);
            $cost = (float) $variant->cost;
            $amount = round($qty * $price, 2);
            if ($price < 0 || ! is_finite($amount)) {
                $this->fail('items', t('Invalid product price.', 'পণ্যের মূল্য সঠিক নয়।'));
            }
            $lines[] = compact('variant', 'product', 'qty', 'price', 'cost', 'amount');
        }
        if (! $lines || array_sum(array_column($lines, 'amount')) <= 0) {
            $this->fail('items', t('Select at least one priced item.', 'মূল্যযুক্ত অন্তত একটি পণ্য নির্বাচন করুন।'));
        }

        return $lines;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
