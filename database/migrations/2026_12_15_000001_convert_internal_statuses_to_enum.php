<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Safe conversion of application-owned finite state columns to MySQL native ENUM.
 * Preflight ALL tables before running any MySQL implicit-commit DDL.
 * Vendor-provided arbitrary status (e.g. provider_status) is intentionally kept as raw metadata.
 * A snapshot of MySQL and a maintenance window are mandatory for production.
 */
return new class extends Migration {
    private function definitions(): array
    {
        return [
            'business_subscriptions' => [
                'subscription_status' => ['pending', 'active', 'trial', 'expired', 'canceled', 'cancelled', 'past_due', 'suspended', 'inactive'],
            ],
            'quotations' => [
                'status' => ['draft', 'open', 'accepted', 'rejected', 'converted', 'cancelled', 'expired', 'closed'],
            ],
            'abandoned_carts' => [
                'status' => ['abandoned', 'recovered', 'converted', 'expired', 'active'],
            ],
            'gateway_payments' => [
                'status' => ['initiated', 'init_failed', 'paid', 'failed', 'cancelled', 'refunded', 'unknown', 'pending'],
            ],
            'courier_shipments' => [
                'status' => ['pending', 'processing', 'submitted', 'unknown', 'in_transit', 'delivered', 'cancelled', 'returned', 'failed', 'packed'],
            ],
            'ecommerce_cancellation_requests' => [
                'status' => ['pending', 'approved', 'rejected', 'cancelled', 'posted', 'processed'],
            ],
            'restaurant_productions' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'restaurant_wastages' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'approval_requests' => [
                'execution_status' => ['not_started', 'queued', 'processing', 'executed', 'completed', 'succeeded', 'failed', 'blocked', 'unknown'],
            ],
            'master_data_requests' => [
                'approval_status' => ['Pending', 'Approved', 'Rejected', 'Cancelled'],
            ],
            'catalog_change_requests' => [
                'approval_status' => ['Pending', 'Approved', 'Rejected', 'Cancelled'],
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'orders' => [
                'channel' => ['admin', 'online', 'pos', 'restaurant'],
                'status' => ['draft', 'confirmed', 'cancelled', 'returned'],
                'service_type' => ['dine_in', 'takeaway', 'delivery', 'counter'],
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'order_items' => [
                'kitchen_status' => ['draft', 'queued', 'preparing', 'ready', 'served', 'void'],
            ],
            'purchases' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'returns' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'purchase_orders' => [
                'status' => ['draft', 'submitted', 'pending', 'approved', 'ordered', 'partially_received', 'received', 'completed', 'rejected', 'cancelled', 'closed'],
            ],
            'stock_transfers' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'manual_journals' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'cash_transfers' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'expenses' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'restaurant_reservations' => [
                'status' => ['confirmed', 'seated', 'cancelled', 'completed', 'no_show', 'pending'],
            ],
            'stock_adjustments' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'finance_payment_requests' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'sales_action_requests' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'delivery_change_requests' => [
                'previous_status' => ['pending', 'packed', 'shipped', 'delivered'],
                'delivery_status' => ['pending', 'packed', 'shipped', 'delivered'],
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'gateway_settlement_requests' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
            'branch_access_requests' => [
                'approval_status' => ['Pending', 'Approved', 'Rejected', 'Cancelled'],
            ],
            'branch_pos_setting_requests' => [
                'approval_status' => ['Pending', 'Approved', 'Rejected', 'Cancelled'],
            ],
            'branch_variant_requests' => [
                'approval_status' => ['Pending', 'Approved', 'Rejected', 'Cancelled'],
            ],
            'hr_employees' => [
                'approval_status' => ['Pending', 'Approved', 'Rejected', 'Cancelled'],
            ],
            'hr_employee_requests' => [
                'approval_status' => ['Pending', 'Approved', 'Rejected', 'Cancelled'],
            ],
            'hr_attendances' => [
                'attendance_status' => ['Present', 'Absent', 'Leave', 'Off'],
                'approval_status' => ['Pending', 'Approved', 'Rejected', 'Cancelled'],
            ],
            'authority_notification_states' => [
                'state' => ['pending', 'approved', 'rejected', 'cancelled', 'suspended'],
            ],
            'business_notification_deliveries' => [
                'channel' => ['in_app', 'pusher', 'web_push', 'browser_push', 'mobile_push', 'email', 'sms', 'whatsapp'],
                'status' => ['queued', 'processing', 'sent', 'failed', 'delivered', 'unknown', 'retry', 'cancelled', 'skipped', 'accepted', 'uncertain', 'expired'],
            ],
            'business_notification_phone_consents' => [
                'channel' => ['sms', 'whatsapp'],
            ],
            'notification_phone_suppressions' => [
                'channel' => ['sms', 'whatsapp'],
            ],
            'stock_in_receipts' => [
                'posting_status' => ['not_posted', 'posting', 'posted', 'failed', 'reversed'],
            ],
        ];
    }

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            // The production conversion remains MySQL-only; feature tests use an
            // isolated SQLite database with native CHECK-backed enums in migrations.
            if (DB::getDriverName() === 'sqlite' && app()->environment('testing')) return;
            throw new RuntimeException('Status ENUM migration requires MySQL. Do not execute on SQLite tests.');
        }
        $schema = DB::getDatabaseName();
        $changes = [];
        foreach ($this->definitions() as $table => $fields) {
            foreach ($fields as $column => $allowed) {
                $meta=DB::table('information_schema.COLUMNS')->where('TABLE_SCHEMA',$schema)
                    ->where('TABLE_NAME',$table)->where('COLUMN_NAME',$column)
                    ->first(['COLUMN_TYPE','COLUMN_DEFAULT','IS_NULLABLE','EXTRA']);
                if (!$meta) continue; // Optional module not installed.
                if (str_starts_with(strtolower($meta->COLUMN_TYPE),'enum(')) continue;
                if (! preg_match('/^(var)?char\(|^text$/i', (string)$meta->COLUMN_TYPE)) {
                    throw new RuntimeException("Unexpected status column type: {$table}.{$column} = {$meta->COLUMN_TYPE}");
                }
                $distinct=DB::table($table)->whereNotNull($column)->distinct()->pluck($column)->all();
                $bad=array_values(array_diff($distinct,$allowed));
                if ($bad) throw new RuntimeException("Unsupported status {$table}.{$column}: ".json_encode(array_slice($bad,0,20)).'. NO schema was changed; review/extend finite allowed values explicitly.');
                // MariaDB exposes literal defaults as SQL-quoted strings; MySQL
                // exposes their value. Match only our finite whitelist, never
                // evaluate a metadata expression or silently accept a new state.
                foreach ($allowed as $value) {
                    if ($meta->COLUMN_DEFAULT === DB::getPdo()->quote($value)) {
                        $meta->COLUMN_DEFAULT = $value;
                        break;
                    }
                }
                if ($meta->IS_NULLABLE === 'YES' && $meta->COLUMN_DEFAULT === 'NULL') {
                    $meta->COLUMN_DEFAULT = null;
                }
                if ($meta->COLUMN_DEFAULT !== null && !in_array($meta->COLUMN_DEFAULT,$allowed,true)) {
                    throw new RuntimeException("Unexpected default {$table}.{$column}: {$meta->COLUMN_DEFAULT}");
                }
                $changes[]=compact('table','column','allowed','meta');
            }
        }
        // MySQL ALTER TABLE commits implicitly. All bad values/defaults were checked above.
        foreach ($changes as $change) {
            ['table'=>$table,'column'=>$column,'allowed'=>$allowed,'meta'=>$meta]=$change;
            $values=implode(',',array_map(fn($v)=>DB::getPdo()->quote($v),$allowed));
            $nullable=$meta->IS_NULLABLE==='YES'?'NULL':'NOT NULL';
            $default=$meta->COLUMN_DEFAULT===null?'DEFAULT NULL':'DEFAULT '.DB::getPdo()->quote($meta->COLUMN_DEFAULT);
            if ($meta->COLUMN_DEFAULT===null && $nullable==='NOT NULL') $default='';
            $tableSql='`'.str_replace('`','``',$table).'`';
            $columnSql='`'.str_replace('`','``',$column).'`';
            DB::statement("ALTER TABLE {$tableSql} MODIFY COLUMN {$columnSql} ENUM({$values}) {$nullable} {$default}");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Restoring VARCHAR columns requires a DBA-reviewed reverse migration or database backup. Refusing unsafe implicit rollback.');
    }
};
