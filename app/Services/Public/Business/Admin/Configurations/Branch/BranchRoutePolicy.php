<?php
namespace App\Services\Public\Business\Admin\Configurations\Branch;

use App\Services\Public\Business\Admin\Settings\Notifications\NotificationRoutes;
use App\Services\Public\Business\Admin\Settings\Subscription\SubscriptionRoutes;

/** Explicit route allowlist shared by runtime and branch:verify. Unknown routes stay primary-only. */
final class BranchRoutePolicy
{
    public static function classify(string $name): string
    {
        $scoped=in_array($name,[
            'business.admin.inventory.stock-in.index','business.admin.inventory.stock-in.store',
            'business.admin.inventory.po-receive.index','business.admin.inventory.po-receive.show','business.admin.inventory.po-receive.store',
            'business.admin.inventory.stock.stock-report.index','business.admin.inventory.stock.stock-ledger.index','business.admin.inventory.stock.low-stock.index',
            'business.admin.inventory.movements.stock-transfer.index','business.admin.inventory.movements.stock-transfer.store','business.admin.inventory.movements.stock-adjustment.index','business.admin.inventory.movements.stock-adjustment.store','business.admin.inventory.movements.wastage.index','business.admin.inventory.movements.wastage.store'],true);
        $scoped=$scoped||in_array($name,[
            'business.admin.purchase.purchase-orders.index','business.admin.purchase.purchase-orders.create','business.admin.purchase.purchase-orders.show','business.admin.purchase.purchase-orders.store','business.admin.purchase.purchase-orders.approve','business.admin.purchase.purchase-orders.receive',
            'business.admin.purchase.receiving.index','business.admin.purchase.receiving.create','business.admin.purchase.receiving.store',
            'business.admin.finance.expenses.expense-list.index','business.admin.finance.expenses.new-expense.store'],true);
        $scoped=$scoped||in_array($name,[
            'business.admin.sales.create-order.index','business.admin.sales.create-order.store','business.admin.sales.online-orders.index',
            'business.admin.sales.orders.send-kot','business.admin.sales.orders.kot','business.admin.sales.orders.ready-delivery',
            'business.admin.sales.orders.print',
            'business.admin.sales.orders.index','business.admin.sales.orders.create','business.admin.sales.orders.store','business.admin.sales.orders.show','business.admin.sales.orders.cancel',
            'business.admin.sales.retail-pos.index','business.admin.sales.retail-pos.quote','business.admin.sales.retail-pos.store','business.admin.sales.retail-pos.receipt',
            'business.admin.sales.returns.index','business.admin.sales.returns.create','business.admin.sales.returns.store','business.admin.sales.returns.refund','business.admin.sales.reports.sales-summary.index',
            'business.admin.finance.receivables.collections.index','business.admin.finance.receivables.collections.store','business.admin.finance.receivables.customer-dues.index','business.admin.finance.payables.vendor-payments.index','business.admin.finance.payables.vendor-payments.store'],true);
        $scoped=$scoped||in_array($name,['business.admin.restaurant.production.index','business.admin.restaurant.production.store','business.admin.inventory.movements.ingredient-consumption.index'],true);
        $scoped=$scoped||in_array($name,[
            'business.admin.configurations.dining-areas.index','business.admin.configurations.dining-areas.store','business.admin.configurations.dining-areas.update','business.admin.configurations.dining-areas.destroy',
            'business.admin.configurations.tables.index','business.admin.configurations.tables.store','business.admin.configurations.tables.update','business.admin.configurations.tables.destroy',
            'business.admin.restaurant.dining.table-map.index','business.admin.restaurant.dining.reservations.index','business.admin.restaurant.dining.reservations.store','business.admin.restaurant.dining.reservations.update','business.admin.restaurant.dining.reservations.cancel'],true);
        $restaurant=in_array($name,array_map(fn($suffix)=>'business.admin.sales.restaurant-pos.'.$suffix,['index','tables','quote','store','show','update','send','checkout','pay','close','cancel','void','serve','receipt','kot']),true)||in_array($name,array_map(fn($suffix)=>'business.admin.restaurant.kitchen-display.kitchen-tickets.'.$suffix,['index','data','update','kot']),true);
        $scoped=$scoped||$restaurant||in_array($name,[
            'business.admin.logistics.delivery.delivery-list.show','business.admin.logistics.delivery.delivery-list.print',
            'business.admin.ecommerce.online-orders.fulfillment.show','business.admin.ecommerce.online-orders.fulfillment.print',
            'business.admin.logistics.cod.cod-collection.index','business.admin.logistics.cod.cod-collection.store','business.admin.logistics.reports.delivery-report.index',
            'business.admin.ecommerce.online-orders.online-order-list.index','business.admin.ecommerce.online-orders.online-order-list.show','business.admin.ecommerce.online-orders.online-order-list.submit','business.admin.ecommerce.online-orders.online-order-list.cancellation.review',
            'business.admin.ecommerce.online-orders.return-requests.index','business.admin.ecommerce.online-orders.return-requests.review',
            'business.admin.ecommerce.online-orders.fulfillment.index','business.admin.ecommerce.online-orders.fulfillment.update','business.admin.logistics.delivery.delivery-list.index','business.admin.logistics.delivery.delivery-list.update',
            'business.admin.finance.banking.bank-reconciliation.index','business.admin.finance.banking.bank-reconciliation.settle'],true);
        $scoped=$scoped||in_array($name,[
            'business.admin.finance.ledger.journal-entries.index','business.admin.finance.ledger.general-ledger.index','business.admin.finance.financial-reports.trial-balance.index','business.admin.finance.financial-reports.profit-loss.index','business.admin.finance.financial-reports.cash-flow.index','business.admin.finance.financial-reports.balance-sheet.index','business.admin.finance.payables.vendor-bills.index',
            'business.admin.finance.ledger.journal-entries.manual.index','business.admin.finance.ledger.journal-entries.manual.store','business.admin.finance.banking.bank-transfers.index','business.admin.finance.banking.bank-transfers.store'],true);
        $scoped=$scoped||$name==='business.admin.restaurant.reports.food-cost-report.index'||in_array($name,['business.admin.sales.settings.pos-settings.index','business.admin.sales.settings.pos-settings.update'],true);
        $scoped=$scoped||in_array($name,['business.admin.configurations.products.index','business.admin.configurations.products.branch-settings.index','business.admin.configurations.products.branch-settings.update'],true);
        $scoped=$scoped||in_array($name,['business.admin.settings.business.business-date.index','business.admin.settings.business.business-date.branch.index','business.admin.settings.business.business-date.branch.update','business.admin.settings.business.business-date.branch.close'],true);
        $scoped=$scoped||in_array($name,['business.admin.hr.employees.employee-list.index','business.admin.hr.employees.employee-list.store','business.admin.hr.employees.employee-list.update','business.admin.hr.attendance.daily-attendance.index','business.admin.hr.attendance.daily-attendance.store'],true);
        $safe=in_array($name,[
            'business.admin.dashboard','business.admin.branch-context.switch',
            'business.admin.approval.pending-approvals.index','business.admin.approval.pending-approvals.decision','business.admin.approval.pending-approvals.notifications.read','business.admin.approval.pending-approvals.reassign',
            'business.admin.settings.business.profile.password',
            'business.admin.settings.notifications.my-notifications.index','business.admin.settings.notifications.my-notifications.latest',
            'business.admin.settings.business.notifications.index','business.admin.settings.business.notifications.latest'],true)
            || in_array($name, NotificationRoutes::personalWrites(), true);
        $management=in_array($name,[
            'business.admin.settings.notifications.notification-management.index','business.admin.settings.business.notifications.management',
            'business.admin.authorization.users.branch-access.update',
            'business.admin.configurations.branch.index','business.admin.configurations.branch.store','business.admin.configurations.branch.update',
            'business.admin.configurations.warehouse.index','business.admin.configurations.warehouse.store','business.admin.configurations.warehouse.update',
            'business.admin.settings.locations.warehouses.index','business.admin.settings.locations.warehouses.store','business.admin.settings.locations.warehouses.update',
            'business.admin.approval.approval-workflows.index','business.admin.approval.approval-workflows.store','business.admin.approval.approval-workflows.update',
            'business.admin.settings.audit.activity-logs.index','business.admin.settings.audit.activity-logs.record'],true)
            || in_array($name, NotificationRoutes::managementWrites(), true)
            || in_array($name, SubscriptionRoutes::all(), true);
        return $management?'management':($scoped?'scoped':($safe?'personal':'legacy-primary'));
    }
}
