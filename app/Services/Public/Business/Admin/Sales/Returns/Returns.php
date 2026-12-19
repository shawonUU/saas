<?php

namespace App\Services\Public\Business\Admin\Sales\Returns;

use App\Models\Business;
use App\Models\Configurations\Variant;
use App\Models\Inventory\StockMovement;
use App\Models\Ecommerce\ReturnRequest;
use App\Models\Public\Business\Admin\Restaurant\Dining\Reservations\Reservation;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Public\Business\Admin\Sales\Orders\OrderItem;
use App\Models\Public\Business\Admin\Sales\Returns\ReturnItem;
use App\Models\Public\Business\Admin\Sales\Returns\SaleReturn;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Returns
{
    public function create(Business $business,array $data): SaleReturn
    {
        return DB::transaction(function()use($business,$data){
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            \App\Services\Public\Business\Admin\Sales\SalesPostingGuard::requireNoWorkflow($business,'returns');
            $prepared=$this->prepare($business,$data);
            if($prepared['order']->branch_id!==null)throw ValidationException::withMessages(['approval'=>'Use the branch-aware return document service.']);
            \App\Services\Public\Business\Admin\Sales\SalesPostingGuard::requireOnlineReview($business,$prepared['order'],\App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry::ONLINE_RETURN);
            $return=SaleReturn::create(['business_id'=>$business->id,'order_id'=>$prepared['order']->id,'amount'=>$prepared['amount'],'reason'=>$data['reason']??null,'approval_status'=>'Approved']);
            $this->saveItems($business,$return,$prepared);
            $this->postLines($business,$return,$prepared);
            return $return->fresh();
        });
    }
    public function prepare(Business $business,array $data,?int $excludeReturnId=null,?int $customerRequestId=null): array
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Return preparation requires a transaction.');
        $data=Validator::make($data,[
            'order_id'=>'required|integer|min:1','reason'=>'nullable|string|max:255',
            'received'=>'nullable|boolean','items'=>'required|array|min:1|max:100',
            'items.*.order_item_id'=>'required|integer|distinct','items.*.quantity'=>'required|numeric|decimal:0,3|min:0|max:999999',
            'items.*.restock'=>'nullable|boolean',
        ])->validate();
        $order = Order::where('business_id', $business->id)->lockForUpdate()->findOrFail($data['order_id']);
        if ($order->deleted_at || !in_array($order->status,['confirmed','returned'],true) || ($order->posting_status!==null && ($order->posting_status!=='posted'||$order->approval_status!=='Approved'))) {
            throw ValidationException::withMessages(['order_id' => t('Only a posted sale can be returned.', 'শুধু পোস্ট করা বিক্রয় রিটার্ন করা যাবে।')]);
        }
        $deliveryOrder=$order->channel==='online'||$order->service_type==='delivery';
        if($deliveryOrder && !in_array($order->delivery_status,['delivered','returned'],true)){
            throw ValidationException::withMessages(['order_id'=>t('Receive the delivered goods or returned parcel before creating a return.','ডেলিভারি হওয়া পণ্য বা ফেরত আসা পার্সেল গ্রহণ করার পরে রিটার্ন তৈরি করুন।')]);
        }
        if($deliveryOrder && !($data['received']??false)){
            throw ValidationException::withMessages(['received'=>t('Confirm that the returned goods have been physically received.','ফেরত পণ্য হাতে পাওয়ার বিষয়টি নিশ্চিত করুন।')]);
        }
        $ids = array_column($data['items'], 'order_item_id');
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['items' => t('Select each return item once.', 'প্রতিটি রিটার্ন পণ্য একবার নির্বাচন করুন।')]);
        }
        $returnLines = [];
        $sales = 0;
        $cost = 0;
        $subtotal = (float) $order->subtotal;
        // Invoice net revenue excludes shipping and VAT in both inclusive and exclusive tax modes.
        $invoiceNet = round((float) $order->total - (float) $order->shipping - (float) $order->tax, 2);
        // Restore only finished goods actually withdrawn by this sale, using its original warehouse.
        // Later product settings cannot turn a cooked-food refund into raw-stock restoration.
        $stockSales = StockMovement::where('business_id', $business->id)->where('source_type', 'order')
            ->where('source_id', $order->id)->where('kind', 'sale')->where('quantity', '<', 0)
            ->orderBy('id')->get()->keyBy('variant_id');
        // Reserve quantities already submitted for review. Pending customer requests linked to a
        // sales return are counted once through return_items, never twice through both tables.
        $customerReserved=ReturnRequest::where('business_id',$business->id)->where('order_id',$order->id)
            ->whereNull('deleted_at')->where('status','pending')->whereNull('sale_return_id')
            ->when($customerRequestId,fn($q)=>$q->where('id','!=',$customerRequestId))
            ->select('order_item_id')->selectRaw('SUM(quantity) AS quantity')->groupBy('order_item_id')->pluck('quantity','order_item_id');
        $documentReserved=DB::table('return_items as i')->join('returns as r',fn($j)=>$j->on('r.id','=','i.return_id')->on('r.business_id','=','i.business_id'))
            ->where('r.business_id',$business->id)->where('r.order_id',$order->id)->whereNull('r.deleted_at')->whereNull('i.deleted_at')
            ->where('r.approval_status','Pending')->where('r.posting_status','not_posted')
            ->when($excludeReturnId,fn($q)=>$q->where('r.id','!=',$excludeReturnId))
            ->select('i.order_item_id')->selectRaw('SUM(i.quantity) AS quantity')->groupBy('i.order_item_id')->pluck('quantity','i.order_item_id');
        foreach ($data['items'] as $row) {
            $item = OrderItem::where('business_id', $business->id)->where('order_id', $order->id)->whereNull('deleted_at')->where(fn ($q) => $q->whereNull('kitchen_status')->orWhere('kitchen_status', '!=', 'void'))->lockForUpdate()->findOrFail($row['order_item_id']);
            $qty = round((float) $row['quantity'], 3);
            if ($qty === 0.0) {
                continue;
            }if (!is_finite($qty) || $qty < 0 || $qty > round((float) $item->quantity - (float) $item->returned_quantity - (float)($customerReserved[$item->id]??0) - (float)($documentReserved[$item->id]??0), 3)) {
                throw ValidationException::withMessages(['items' => t('Return quantity exceeds the remaining quantity. Review any pending return requests first.','ফেরতের পরিমাণ অবশিষ্ট পরিমাণের বেশি। অপেক্ষমাণ রিটার্ন আবেদন আগে পর্যালোচনা করুন।')]);
            }
            // Round each line; final return carries any remaining discount rounding difference.
            $net = round($qty * (float) $item->price * ($subtotal > 0 ? $invoiceNet / $subtotal : 1), 2);
            $sales += $net;
            $stockSale = $stockSales->get($item->variant_id);
            $restock=(bool)($row['restock']??true);
            $lineCost = $stockSale && $restock ? round($qty * (float) $item->cost, 2) : 0;
            $cost += $lineCost;
            $returnLines[] = compact('item', 'qty', 'net', 'lineCost', 'stockSale','restock');
        }
        if (! $returnLines) {
            throw ValidationException::withMessages(['items' => t('Enter a return quantity for at least one item.','অন্তত একটি পণ্যের ফেরতের পরিমাণ লিখুন।')]);
        }
        $sales = round($sales, 2);
        $cost = round($cost, 2);
        $previous = SaleReturn::where('business_id', $business->id)->whereNull('deleted_at')->posted()->where('order_id', $order->id)->sum('amount');
        $allReturning = true;
        foreach ($order->items()->where('business_id', $business->id)->whereNull('deleted_at')->where(fn ($q) => $q->whereNull('kitchen_status')->orWhere('kitchen_status', '!=', 'void'))->get() as $item) {
            $requested = collect($returnLines)->first(fn ($x) => $x['item']->id === $item->id)['qty'] ?? 0;
            if (round((float) $item->returned_quantity + $requested, 3) < round((float) $item->quantity, 3)) {
                $allReturning = false;
                break;
            }
        }
        // Treat delivery charge as non-refundable; tax is allocated based on net item value.
        $tax = round((float) $order->tax * ($subtotal > 0 ? array_sum(array_map(fn ($x) => $x['qty'] * (float) $x['item']->price, $returnLines)) / $subtotal : 0), 2);
        $previousTax = DB::table('journals')->where('journals.business_id', $business->id)->where('source_type', 'return')->whereIn('source_id', SaleReturn::where('business_id', $business->id)->whereNull('deleted_at')->posted()->where('order_id', $order->id)->pluck('id'))
            ->join('journal_lines', 'journal_lines.journal_id', '=', 'journals.id')->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')->where('accounts.code', '2100')->sum('journal_lines.debit');
        if ($allReturning) {
            $tax = round((float) $order->tax - $previousTax, 2);
        }
        if ($allReturning) {
            $sales = round($invoiceNet - ($previous - $previousTax), 2);
        }
        $amount = round($sales + $tax, 2);
        if (!is_finite($amount) || $amount <= 0 || $amount > round((float)$order->total-(float)$order->shipping-(float)$previous,2)+.00001 || $sales<0 || $tax<0) {
            throw ValidationException::withMessages(['items' => t('The return amount exceeds the remaining item credit.','রিটার্নের টাকা অবশিষ্ট পণ্যমূল্যের চেয়ে বেশি।')]);
        }
        $snapshot=['amount'=>number_format($amount,2,'.',''),'sales'=>number_format($sales,2,'.',''),'tax'=>number_format($tax,2,'.',''),'cost'=>number_format($cost,2,'.',''),'all_returning'=>$allReturning,'items'=>[],'received'=>$deliveryOrder];
        foreach($returnLines as $line)$snapshot['items'][]=['order_item_id'=>(int)$line['item']->id,'variant_id'=>(int)$line['item']->variant_id,'quantity'=>number_format($line['qty'],3,'.',''),'total'=>number_format($line['net'],2,'.',''),'cost'=>number_format($line['lineCost'],2,'.',''),'warehouse_id'=>$line['stockSale']?(int)$line['stockSale']->warehouse_id:null,'restock'=>$line['restock']];
        return compact('order','returnLines','sales','tax','cost','amount','allReturning','snapshot');
    }
    public function saveItems(Business $business,SaleReturn $return,array $prepared): void
    {
        foreach($prepared['returnLines'] as $line)ReturnItem::create(['business_id'=>$business->id,'return_id'=>$return->id,'order_item_id'=>$line['item']->id,'quantity'=>$line['qty'],'amount'=>$line['net'],'restock'=>$line['restock'],'approval_status'=>$return->posting_status===null?'Approved':'Pending']);
    }
    public function postDocument(Business $business,SaleReturn $return,array $prepared): void
    {
        $return=SaleReturn::where('business_id',$business->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($return->id);
        if(DB::transactionLevel()<1||$return->approval_status!=='Approved'||$return->posting_status!=='posting')throw ValidationException::withMessages(['approval'=>'Return posting is not authorized.']);
        $this->postLines($business,$return,$prepared);
        $return->items()->where('business_id',$business->id)->update(['approval_status'=>'Approved','approved_by'=>$return->approved_by,'approved_at'=>$return->approved_at]);
    }
    private function postLines(Business $business,SaleReturn $return,array $prepared): void
    {
        ['order'=>$order,'returnLines'=>$returnLines,'sales'=>$sales,'tax'=>$tax,'cost'=>$cost,'amount'=>$amount,'allReturning'=>$allReturning]=$prepared;
        foreach($returnLines as $line){
            $item=$line['item'];
            $item->increment('returned_quantity', $line['qty']);
            $variant = Variant::where('business_id', $business->id)->findOrFail($item->variant_id);
            if ($line['stockSale'] && $line['restock']) {
                app(Inventory::class)->move($business, $variant, $line['qty'], 'return', (float) $item->cost, 'return', $return->id, 'Customer return', $line['stockSale']->warehouse_id);
            }
        }
        $entries = ['4200' => [$sales, 0], '1200' => [0, $amount]];
        if ($tax > 0) {
            $entries['2100'] = [$tax, 0];
        }if ($cost > 0) {
            $entries['1300'] = [$cost, 0];
            $entries['5000'] = [0, $cost];
        }
        app(Accounting::class)->post($business, 'return', $return->id, 'Sales return '.$order->order_no, $entries);
        $order->increment('credited', $amount);
        if ($allReturning) {
            $order->update(['status' => 'returned']);
            if ($order->order_type === 'restaurant') {
                $order->update(['restaurant_closed_at' => $order->restaurant_closed_at ?? now(), 'restaurant_version' => $order->restaurant_version + 1]);
                Reservation::where('business_id', $business->id)->where('order_id', $order->id)->where('status', 'seated')->update(['status' => 'completed']);
            }
        }

    }
}
