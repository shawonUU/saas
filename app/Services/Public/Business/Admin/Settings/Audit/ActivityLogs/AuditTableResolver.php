<?php

namespace App\Services\Public\Business\Admin\Settings\Audit\ActivityLogs;

class AuditTableResolver
{
    private const TABLES = [
        'hr/employees/employee-list'=>'hr_employees','hr/attendance/daily-attendance'=>'hr_attendances',
        'configurations/branch'=>'branches','configurations/warehouse'=>'warehouses','settings/locations/warehouses'=>'warehouses',
        'inventory/stock-in'=>'stock_in_receipts',
        'inventory/po-receive'=>'purchases',
        'settings/subscription'=>'subscription_payments',
        'inventory/movements/stock-transfer'=>'stock_transfers', 'inventory/movements/stock-adjustment'=>'stock_adjustments',
        'inventory/movements/wastage'=>'restaurant_wastages','restaurant/production'=>'restaurant_productions',
        'sales/settings/pos-settings'=>'branch_pos_setting_requests',
        'configurations/products/branch-settings'=>'branch_variant_requests',
        'sales/orders'=>'orders', 'sales/quotations'=>'quotations', 'sales/returns'=>'returns',
        'sales/create-order'=>'orders', 'sales/online-orders'=>'orders',
        'purchase/purchase-orders'=>'purchase_orders', 'purchase/receiving'=>'purchases',
        'purchase/purchase-returns'=>'purchase_returns',
        'retail/orders'=>'orders', 'retail/purchases'=>'purchases', 'retail/returns'=>'returns',
        'retail/quotations'=>'quotations', 'retail/payments'=>'payments', 'retail/discounts'=>'discounts',
        'retail/expenses'=>'expenses', 'retail/accounts'=>'accounts', 'retail/warehouses'=>'warehouses',
        'retail/manual_journals'=>'manual_journals', 'retail/purchase_orders'=>'purchase_orders',
        'retail/purchase_returns'=>'purchase_returns', 'retail/courier'=>'courier_shipments',
        'retail/delivery'=>'courier_shipments', 'retail/bank_transfers'=>'cash_transfers',
        'retail/gateway_settlements'=>'gateway_payments',
        'finance/banking/bank-reconciliation'=>'gateway_settlement_requests',
        'ecommerce/online-orders/fulfillment'=>'delivery_change_requests',
        'logistics/delivery/delivery-list'=>'delivery_change_requests',
        'logistics/courier/courier-booking'=>'courier_shipments',
        'logistics/cod/cod-collection'=>'finance_payment_requests',
    ];
    public static function fromPath(string $path): ?string
    {
        foreach (self::TABLES as $slug => $table) if (str_contains($path, str_replace('_','-', $slug))) return $table;
        return null;
    }
}
