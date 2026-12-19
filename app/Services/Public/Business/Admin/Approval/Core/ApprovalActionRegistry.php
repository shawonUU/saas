<?php
namespace App\Services\Public\Business\Admin\Approval\Core;

use App\Services\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderService;
use App\Services\Public\Business\Admin\Purchase\Receiving\Purchases;
use Illuminate\Support\Facades\DB;
use App\Services\Public\Business\Admin\Configurations\Approval\{MasterDataRegistry,MasterDataApprovalService};
use Illuminate\Validation\ValidationException;
use App\Services\Public\Business\Admin\Configurations\Approval\CatalogApprovalService;

/** Stable action keys. No controller or HTTP request is replayed. */
class ApprovalActionRegistry
{
    public const PO = 'purchase.order.submit';
    public const GRN = 'purchase.receiving.post';
    public const STOCK_IN = 'inventory.stock-in.post';
    public const PO_RECEIVE = 'inventory.po-receive.post';
    public const TRANSFER = 'inventory.stock-transfer.post';
    public const ADJUSTMENT = 'inventory.stock-adjustment.post';
    public const PRODUCTION = 'restaurant.production.post';
    public const WASTAGE = 'inventory.wastage.post';
    public const EXPENSE = 'finance.expense.post';
    public const MANUAL_JOURNAL = 'finance.manual-journal.post';
    public const BANK_TRANSFER = 'finance.bank-transfer.post';
    public const VENDOR_PAYMENT = 'finance.vendor-payment.post';
    public const CUSTOMER_COLLECTION = 'finance.customer-collection.post';
    public const SALE = 'sales.order.confirm';
    public const RETAIL_SALE = 'sales.retail-pos.confirm';
    public const SALE_RETURN = 'sales.return.post';
    public const SALE_CANCEL = 'sales.order.cancel';
    public const SALE_REFUND = 'sales.return.refund';
    public const RESTAURANT_BILL = 'sales.restaurant-pos.bill';
    public const ONLINE_ORDER = 'ecommerce.online-order.confirm';
    // Non-posting restaurant operations are explicit service-controlled actions, not replayed HTTP requests.
    public const RESTAURANT_ROUTES = [
        'business.admin.sales.restaurant-pos.store', 'business.admin.sales.restaurant-pos.update',
        'business.admin.sales.restaurant-pos.send', 'business.admin.sales.restaurant-pos.checkout',
        'business.admin.sales.restaurant-pos.pay', 'business.admin.sales.restaurant-pos.close',
        'business.admin.sales.restaurant-pos.cancel', 'business.admin.sales.restaurant-pos.void',
        'business.admin.sales.restaurant-pos.serve',
    ];
    public const ONLINE_ROUTES = ['business.admin.ecommerce.online-orders.online-order-list.submit'];
    public const ONLINE_RETURN = 'ecommerce.return.post';
    public const ONLINE_CANCEL = 'ecommerce.order.cancel';
    public const FULFILLMENT = 'ecommerce.fulfillment.update';
    public const LOGISTICS_DELIVERY = 'logistics.delivery.update';
    public const GATEWAY_SETTLEMENT = 'finance.gateway-settlement.post';
    public const ONLINE_REVIEW_ROUTES = [
        'business.admin.ecommerce.online-orders.return-requests.review',
        'business.admin.ecommerce.online-orders.online-order-list.cancellation.review',
        'business.admin.ecommerce.online-orders.fulfillment.update',
        'business.admin.logistics.delivery.delivery-list.update',
        'business.admin.finance.banking.bank-reconciliation.settle',
        'business.admin.ecommerce.online-orders.fulfillment.courier.book',
        'business.admin.logistics.courier.courier-booking.book',
    ];
    public const SALES_ROUTES = [
        'business.admin.sales.create-order.store',
        'business.admin.sales.orders.store',
        'business.admin.sales.retail-pos.store',
        'business.admin.sales.returns.store',
        'business.admin.sales.orders.cancel',
        'business.admin.sales.returns.refund',
        // Operational guards authorize the source order; they post no stock or money.
        'business.admin.sales.orders.send-kot',
        'business.admin.sales.orders.ready-delivery',
        // COD uses the existing CUSTOMER_COLLECTION document approval service.
        'business.admin.logistics.cod.cod-collection.store',
        // Provider reconciliation must never be replayed through deferred HTTP approval.
        'business.admin.logistics.courier.courier-booking.refresh',
        'business.admin.logistics.courier.courier-booking.clear',
        'business.admin.ecommerce.online-orders.fulfillment.courier.refresh',
        'business.admin.ecommerce.online-orders.fulfillment.courier.clear',
    ];
    public const FINANCE_ROUTES = [
        'business.admin.finance.expenses.new-expense.store',
        'business.admin.finance.ledger.journal-entries.manual.store',
        'business.admin.finance.banking.bank-transfers.store',
        'business.admin.finance.payables.vendor-payments.store',
        'business.admin.finance.receivables.collections.store',
    ];
    // Keep the Phase 1 constant stable for the historical migration.
    public const INVENTORY_ROUTES = [
        'business.admin.inventory.stock-in.store',
        'business.admin.inventory.po-receive.store',
        'business.admin.inventory.movements.stock-transfer.store',
        'business.admin.inventory.movements.stock-adjustment.store',
        'business.admin.inventory.movements.wastage.store',
    ];
    public const EMPLOYEE = 'hr.employee.change';
    public const ATTENDANCE = 'hr.attendance.record';
    public const BRANCH_CATALOG = 'configurations.products.branch-settings';
    public const POS_SETTINGS = 'sales.pos-settings.change';
    public const BRANCH_ACCESS = 'authorization.users.branch-access.change';
    public static function routes(): array { return array_merge(['business.admin.hr.employees.employee-list.store','business.admin.hr.employees.employee-list.update','business.admin.hr.attendance.daily-attendance.store','business.admin.authorization.users.branch-access.update','business.admin.restaurant.production.store','business.admin.sales.settings.pos-settings.update','business.admin.configurations.products.branch-settings.update'],self::ROUTES,self::INVENTORY_ROUTES,self::FINANCE_ROUTES,self::SALES_ROUTES,self::RESTAURANT_ROUTES,self::ONLINE_ROUTES,self::ONLINE_REVIEW_ROUTES,MasterDataRegistry::routes(),CatalogApprovalService::routes()); }
    public const ROUTES = [
        'business.admin.purchase.purchase-orders.store',
        'business.admin.purchase.purchase-orders.approve',
        'business.admin.purchase.purchase-orders.receive',
        'business.admin.purchase.receiving.store',
    ];
    public function definition(string $action): array
    {
        $catalog=array_search($action,CatalogApprovalService::ACTIONS,true);
        if($catalog!==false)return ['table'=>'catalog_change_requests','module'=>'configurations','menu'=>$catalog,'service'=>CatalogApprovalService::class];
        if($action===MasterDataRegistry::action('campaigns'))return ['table'=>'master_data_requests','module'=>'ecommerce','menu'=>'online-marketing','child'=>'campaigns','service'=>MasterDataApprovalService::class];
        if(preg_match('/^configurations\.([a-z-]+)\.change$/D',$action,$matches)){
            MasterDataRegistry::definition($matches[1]);
            if($action!==MasterDataRegistry::action($matches[1]))throw ValidationException::withMessages(['approval'=>'Invalid master action scope.']);
            return ['table'=>'master_data_requests','module'=>'configurations','menu'=>$matches[1],'service'=>MasterDataApprovalService::class];
        }
        return match ($action) {
            self::EMPLOYEE => ['table'=>'hr_employee_requests','module'=>'hr','menu'=>'employees','child'=>'employee-list','service'=>\App\Services\Public\Business\Admin\Hr\Employees\EmployeeList\EmployeeService::class],
            self::ATTENDANCE => ['table'=>'hr_attendances','module'=>'hr','menu'=>'attendance','child'=>'daily-attendance','service'=>\App\Services\Public\Business\Admin\Hr\Attendance\DailyAttendance\AttendanceService::class],
            self::BRANCH_CATALOG => ['table'=>'branch_variant_requests','module'=>'configurations','menu'=>'products','service'=>\App\Services\Public\Business\Admin\Configurations\Products\BranchCatalogApprovalService::class],
            self::POS_SETTINGS => ['table'=>'branch_pos_setting_requests','module'=>'sales','menu'=>'settings','child'=>'pos-settings','service'=>\App\Services\Public\Business\Admin\Sales\Settings\PosSettings\BranchPosSettingsApprovalService::class],
            self::BRANCH_ACCESS => ['table'=>'branch_access_requests','module'=>'authorization','menu'=>'users','service'=>\App\Services\Public\Business\Admin\Configurations\Branch\BranchMembershipService::class],
            self::PO => ['table'=>'purchase_orders','module'=>'purchase','menu'=>'purchase-orders','service'=>PurchaseOrderService::class],
            self::GRN => ['table'=>'purchases','module'=>'purchase','menu'=>'receiving','service'=>Purchases::class],
            self::PO_RECEIVE => ['table'=>'purchases','module'=>'inventory','menu'=>'po-receive','service'=>\App\Services\Public\Business\Admin\Inventory\PoReceive\PoReceiveService::class],
            self::STOCK_IN => ['table'=>'stock_in_receipts','module'=>'inventory','menu'=>'stock-in','service'=>\App\Services\Public\Business\Admin\Inventory\StockIn\StockInService::class],
            self::TRANSFER => ['table'=>'stock_transfers','module'=>'inventory','menu'=>'movements','child'=>'stock-transfer','service'=>\App\Services\Public\Business\Admin\Inventory\Movements\StockTransfer\StockTransferService::class],
            self::ADJUSTMENT => ['table'=>'stock_adjustments','module'=>'inventory','menu'=>'movements','child'=>'stock-adjustment','service'=>\App\Services\Public\Business\Admin\Inventory\Movements\StockAdjustment\StockAdjustmentService::class],
            self::PRODUCTION => ['table'=>'restaurant_productions','module'=>'restaurant','menu'=>'production','service'=>\App\Services\Public\Business\Admin\Restaurant\Production\ProductionService::class],
            self::WASTAGE => ['table'=>'restaurant_wastages','module'=>'inventory','menu'=>'movements','child'=>'wastage','service'=>\App\Services\Public\Business\Admin\Inventory\Movements\Wastage\WastageService::class],
            self::EXPENSE => ['table'=>'expenses','module'=>'finance','menu'=>'expenses','child'=>'new-expense','service'=>\App\Services\Public\Business\Admin\Finance\Expenses\NewExpense\ExpenseService::class],
            self::MANUAL_JOURNAL => ['table'=>'manual_journals','module'=>'finance','menu'=>'ledger','child'=>'journal-entries','service'=>\App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\ManualJournalService::class],
            self::BANK_TRANSFER => ['table'=>'cash_transfers','module'=>'finance','menu'=>'banking','child'=>'bank-transfers','service'=>\App\Services\Public\Business\Admin\Finance\Banking\BankTransfers\BankTransferService::class],
            self::VENDOR_PAYMENT => ['table'=>'finance_payment_requests','module'=>'finance','menu'=>'payables','child'=>'vendor-payments','service'=>\App\Services\Public\Business\Admin\Finance\Payables\VendorPayments\VendorPaymentService::class],
            self::CUSTOMER_COLLECTION => ['table'=>'finance_payment_requests','module'=>'finance','menu'=>'receivables','child'=>'collections','service'=>\App\Services\Public\Business\Admin\Finance\Receivables\Collections\CustomerCollectionService::class],
            self::RESTAURANT_BILL => ['table'=>'orders','module'=>'sales','menu'=>'restaurant-pos','service'=>\App\Services\Public\Business\Admin\Sales\RestaurantPos\RestaurantBillApprovalService::class],
            self::ONLINE_ORDER => ['table'=>'orders','module'=>'ecommerce','menu'=>'online-orders','child'=>'online-order-list','service'=>\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderApprovalService::class],
            self::ONLINE_RETURN => ['table'=>'returns','module'=>'ecommerce','menu'=>'online-orders','child'=>'return-requests','service'=>\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests\OnlineReturnApprovalService::class],
            self::ONLINE_CANCEL => ['table'=>'sales_action_requests','module'=>'ecommerce','menu'=>'online-orders','child'=>'online-order-list','service'=>\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineCancellationApprovalService::class],
            self::FULFILLMENT => ['table'=>'delivery_change_requests','module'=>'ecommerce','menu'=>'online-orders','child'=>'fulfillment','service'=>\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryApprovalService::class],
            self::LOGISTICS_DELIVERY => ['table'=>'delivery_change_requests','module'=>'logistics','menu'=>'delivery','child'=>'delivery-list','service'=>\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\LogisticsDeliveryApprovalService::class],
            self::GATEWAY_SETTLEMENT => ['table'=>'gateway_settlement_requests','module'=>'finance','menu'=>'banking','child'=>'bank-reconciliation','service'=>\App\Services\Public\Business\Admin\Finance\Banking\BankReconciliation\GatewaySettlementApprovalService::class],
            self::SALE => ['table'=>'orders','module'=>'sales','menu'=>'orders','service'=>\App\Services\Public\Business\Admin\Sales\Orders\SalesOrderApprovalService::class],
            self::RETAIL_SALE => ['table'=>'orders','module'=>'sales','menu'=>'retail-pos','service'=>\App\Services\Public\Business\Admin\Sales\Pos\RetailSaleApprovalService::class],
            self::SALE_RETURN => ['table'=>'returns','module'=>'sales','menu'=>'returns','service'=>\App\Services\Public\Business\Admin\Sales\Returns\SalesReturnApprovalService::class],
            self::SALE_CANCEL => ['table'=>'sales_action_requests','module'=>'sales','menu'=>'orders','service'=>\App\Services\Public\Business\Admin\Sales\Orders\SaleCancellationApprovalService::class],
            self::SALE_REFUND => ['table'=>'sales_action_requests','module'=>'sales','menu'=>'returns','service'=>\App\Services\Public\Business\Admin\Sales\Returns\SaleRefundApprovalService::class],
            default => throw ValidationException::withMessages(['approval'=>'Unknown document approval action.']),
        };
    }
    public function scope(string $action): array
    {
        $d=$this->definition($action);
        $module=DB::table('modules')->where('slug',$d['module'])->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->first();
        $menu=$module ? DB::table('menus')->where('module_id',$module->id)->where('slug',$d['menu'])->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->first() : null;
        if (!$menu) throw ValidationException::withMessages(['approval'=>'Document approval scope is missing or inactive.']);
        $child=null;
        if (isset($d['child'])) {
            $child=DB::table('child_menus')->where('menu_id',$menu->id)->where('slug',$d['child'])->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->first();
            if (!$child) throw ValidationException::withMessages(['approval'=>'Document approval child menu is missing or inactive.']);
        }
        return ['module_id'=>(int)$module->id,'menu_id'=>(int)$menu->id,'child_menu_id'=>$child ? (int)$child->id : null];
    }
    public function actions(): array
    {
        return array_merge([self::EMPLOYEE,self::ATTENDANCE,self::BRANCH_CATALOG,self::POS_SETTINGS,self::BRANCH_ACCESS,self::PO,self::GRN,self::PO_RECEIVE,self::STOCK_IN,self::TRANSFER,self::ADJUSTMENT,self::WASTAGE,self::PRODUCTION,self::EXPENSE,self::MANUAL_JOURNAL,self::BANK_TRANSFER,self::VENDOR_PAYMENT,self::CUSTOMER_COLLECTION,self::SALE,self::RETAIL_SALE,self::SALE_RETURN,self::SALE_CANCEL,self::SALE_REFUND,self::RESTAURANT_BILL,self::ONLINE_ORDER,self::ONLINE_RETURN,self::ONLINE_CANCEL,self::FULFILLMENT,self::LOGISTICS_DELIVERY,self::GATEWAY_SETTLEMENT],array_map(fn($slug)=>MasterDataRegistry::action($slug),array_keys(MasterDataRegistry::MODELS)),array_values(CatalogApprovalService::ACTIONS));
    }
    /** Read-only discovery: with no document facts, treat a conditional rule as potentially applicable. */
    public function configuredWorkflow(\App\Models\Business $business,string $action,?array $snapshot=null): ?object
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('approval_workflows')) return null;
        $d=$this->definition($action);
        $module=DB::table('modules')->where('slug',$d['module'])->whereNull('deleted_at')->first();
        if (!$module) return null;
        $menu=DB::table('menus')->where('module_id',$module->id)->where('slug',$d['menu'])->whereNull('deleted_at')->first();
        $child=$menu && isset($d['child']) ? DB::table('child_menus')->where('menu_id',$menu->id)->where('slug',$d['child'])->whereNull('deleted_at')->first() : null;
        if($menu && (!isset($d['child'])||$child) && \Illuminate\Support\Facades\Schema::hasColumn('approval_workflows','action_key')){
            $scope=['module_id'=>(int)$module->id,'menu_id'=>(int)$menu->id,'child_menu_id'=>$child?(int)$child->id:null];
            $specific=app(ApprovalPolicyResolver::class)->specific($business,$action,$scope,$snapshot);
            if($specific)return $specific;
        }
        $keys=array_values(array_filter([$child?'child:'.$child->id:null,$menu?'menu:'.$menu->id:null,'module:'.$module->id]));
        $rank=array_flip($keys);
        return DB::table('approval_workflows')->where('business_id',$business->id)->where('is_enabled',true)->whereIn('scope_key',$keys)->get()->sortBy(fn($r)=>$rank[$r->scope_key]??99)->first();
    }
    /** Action-specific policies take precedence, then ordinary Child > Menu > Module fallback. */
    public function workflowFor(\App\Models\Business $business,string $action,?array $snapshot=null): ?object
    {
        $this->scope($action); // enforce active registered scope at submission
        $primary=$this->configuredWorkflow($business,$action,$snapshot);
        $alternate=match($action){
            self::PO_RECEIVE=>self::GRN,
            // Both receive screens must honor the same policy for PO-backed receipts.
            self::GRN=>!empty($snapshot['purchase_order_id']) ? self::PO_RECEIVE : null,
            self::ONLINE_RETURN=>self::SALE_RETURN,
            // Returned-to-origin parcels have no customer-delivered return request.
            // Their Sales receipt still honors the online return policy and its approvers.
            self::SALE_RETURN=>(($snapshot['order_channel']??null)==='online' && ($snapshot['delivery_status']??null)==='returned') ? self::ONLINE_RETURN : null,
            self::ONLINE_CANCEL=>self::SALE_CANCEL,self::FULFILLMENT=>self::LOGISTICS_DELIVERY,self::LOGISTICS_DELIVERY=>self::FULFILLMENT,default=>null,
        };
        $other=$alternate?$this->configuredWorkflow($business,$alternate,$snapshot):null;
        if($action===MasterDataRegistry::action('warehouse')){
            $legacy=DB::table('child_menus as c')->join('menus as n','n.id','=','c.menu_id')->join('modules as m','m.id','=','n.module_id')->where('m.slug','settings')->where('n.slug','locations')->where('c.slug','warehouses')->whereNull('c.deleted_at')->whereNull('n.deleted_at')->whereNull('m.deleted_at')->first(['m.id as module_id','n.id as menu_id','c.id as child_id']);
            if($legacy){$keys=['child:'.$legacy->child_id,'menu:'.$legacy->menu_id,'module:'.$legacy->module_id];$rank=array_flip($keys);$other=DB::table('approval_workflows')->where('business_id',$business->id)->where('is_enabled',true)->whereIn('scope_key',$keys)->get()->sortBy(fn($r)=>$rank[$r->scope_key]??99)->first();}
        }
        if($primary&&$other&&(int)$primary->id!==(int)$other->id)throw ValidationException::withMessages(['approval'=>'Two approval workflows cover this operation. Configure only one of the overlapping scopes before submitting.']);
        return $primary??$other;
    }
    public function service(string $action): object { return app($this->definition($action)['service']); }
}
