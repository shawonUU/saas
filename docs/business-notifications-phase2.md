# Business Notifications — Phase 2: operational events

Baseline: `app(20261205-072235).zip` with `install_business_notifications_phase1.php` installed. This is a source-only patch; no provider credentials or dependencies are modified. Back up source and database and stop all queue, scheduler and notification workers before installing.

## Install

```powershell
php install_business_notifications_phase2.php --check
php artisan down
php install_business_notifications_phase2.php --apply
composer dump-autoload
php artisan optimize:clear
php artisan migrate
php artisan audit:sync-triggers
php artisan approval:verify-triggers
php artisan view:cache
php install_business_notifications_phase2.php --check
php artisan up
php artisan notifications:scan-operations
php artisan notifications:status
```

Run one `php artisan notifications:dispatch --watch` worker (restart the Phase 1 worker). It imports operational facts approximately every 15 seconds, processes pending notification events and delivers the previously configured channels. Delivery latency depends on backlog, provider and worker. No new provider package/configuration is required beyond Phase 1. `notifications:scan-operations` collects facts and publishes In-App notices only; it does not call providers. Do not schedule both a watcher and repeated scans unnecessarily. If a source query fails, the command fails, logs the event type and leaves already collected events intact; the worker continues importing and delivering other notifications. Check schema/DB connectivity; never mark a failed event as processed manually.

## Event and recipient policy

Definitions live in `OperationalEventRegistry::EVENTS`. Operational messages use the approved source document or actual committed transaction; creation of an unposted online order is explicitly a *received* event rather than a posting. The operational scan reads source tables, never changes financial or stock records, and does not call provider APIs. An event receipt is unique by business, event type, source ID and occurrence. Import locks the receipt, inserts recipient notices and delivery rows and marks it processed in one notification-only transaction. Retries are delayed five minutes after a publishing error. The ERP transaction is not involved.

Routine posted sales, returns/refunds, expenses, journals, transfers of cash/bank and production use owner-only notification defaults; owners must also have the relevant subscription/menu and branch access. Purchase order approval, goods receipt, inventory transfer, online orders, kitchen items, reservations, delivery changes, approved HR absence and day reminders target active users entitled to the exact list/menu and source branch. Inventory transfer recipients must have access to **both** source and destination branches. Central records are visible only to business-wide users entitled to the relevant event. No automatic branch switching or cross-tenant delivery. Notifications are hidden when current access is revoked. Menu permissions do not grant branch access and vice versa. Links lead to existing list pages; users can select the event branch from the existing switcher if needed.

Routine events queue Pusher invalidations only (In-App stays available without any provider). New online orders, low stock and closing reminders/overdue alerts can additionally queue Web Push and Email, if opted in and configured. Phase 1 approval notification behavior is unchanged. External messages remain generic; no financial amount, customer contact or private HR data leaves the application. Mobile Push, WhatsApp and SMS and customizable per-event settings remain future phases.

## Collection rules

- Approved PO (`approved_at`), approved+posted receipts/sales/returns and sales cancellation/refund action records (`posted_at`), stock transfer/adjustment/wastage, production, expenses, manual vouchers, bank transfers, settlement and manual delivery documents (`posted_at`). Legacy purchase return paths and other unmigrated operations are not included.
- Payments require a committed payment journal and matching original tenant/branch/warehouse. Pending payment instructions do not count. Customer/vendor payments, not arbitrary payment types.
- New online orders use committed creation time; rejected/cancelled records are excluded when collected. No duplicate online posting event. This does not send customers a notification.
- Kitchen items use `sent_at` / `ready_at`, current queued/preparing or ready state, and original order location. A KOT with several items may produce several notifications; short-lived states that finish between scans may be missed. This is a notification system, not an authoritative KOT event stream.
- Low stock uses the current project's threshold of 5 units, applied per tracked variant/warehouse, for recent stock updates after activation. One alert per warehouse-stock record per application calendar day. It is not a configurable reorder point or a complete initial stock audit. Recovery and re-entry on the same day do not re-alert. No alert for an unchanged pre-install low stock row.
- HR alerts only for approved absence; no employee name is included. No payroll/leave/roster integrations.
- Manual day reminders use the existing date service's read-only status calculation. One reminder and one overdue notice per open day; if first observed overdue, only overdue is generated. These do not close days. Already overdue open dates may be announced on the first scan.

The activation timestamp excludes old completed facts. Old drafts approved/posted after activation are discovered. Timestamp equality at installation second may include a record posted in that second. Provider delivery is limited to recent unread events (24 hours); In-App history can be collected later. Unknown/unallocated historical locations are not inferred. The scan observes committed current state, not every intermediate transition. Notification history records observations and is not proof of current status. At scale, profile scan queries and worker fan-out before deploying; source indexing or a transactional event outbox may be necessary. This patch does not promise exactly-once device delivery.

## Verify

With an isolated test database (see `phpunit.xml`; never run RefreshDatabase against business data):

```powershell
php artisan test --filter=BusinessOperationalNotificationTest
php artisan test --filter=BusinessNotificationSystemTest
```

Create a draft PO and verify no operation notice. Submit/approve it and run the scanner, then run again to check deduplication. Post a GRN, sale and payment, check original branch attribution. Create low stock in a test warehouse; check a user with/without Low Stock permission and branch membership. Revoke access and verify the notice disappears. Confirm closing reminders do not change the business date. Verify Pusher/Browser Push/Email with real provider credentials. `notifications:status` shows collected event counts, pending imports and delayed retries without exposing provider secrets. Laravel runtime and provider delivery have not been tested in the supplied archive environment.

## Future feature development

Use `OperationalEventRegistry` for a stable event key, authorized menu/child scope, fixed list URL and bilingual labels. Add a bounded scanner query against committed source facts with persistent location and an immutable occurrence key. Make sure successful events require actual posting/approval, not only a record's existence. A business event may be non-posting (such as an order received); describe it accurately. Do not accept arbitrary recipient IDs or URLs from clients. Always preserve the common `NotificationService` for recipient-specific notice persistence and channel delivery. Add feature tests for rollback, deduplication, permission revocation, cross-tenant/branch visibility and provider isolation. Do not use notification delivery as a business posting prerequisite.
