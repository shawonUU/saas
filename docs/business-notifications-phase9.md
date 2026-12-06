# Business Notifications — Phase 9: final hardening and production verification

Baseline: `app(20261205-072235).zip` with Phases 1–8 applied, not a fresh project. The final planned source phase adds bounded delivery recovery, queue diagnostics, role checks, device-registration limits, indexes and a read-only readiness command. It does not add new notification channels, rewrite posting or approval logic, modify real provider accounts, install Composer dependencies or change `.env`.

## 1. Install safely (Laragon / Windows)

Use a staging clone first. Back up the project and database, stop the supervised watcher, Laravel scheduler, queue and notification jobs, and review your existing provider configuration. Do not install against a live busy database. Index creation may lock or rebuild large MySQL tables; profile on staging and schedule maintenance. Place `install_business_notifications_phase9.php` beside `artisan`.

```powershell
php install_business_notifications_phase9.php --check
php artisan down
php install_business_notifications_phase9.php --apply
composer dump-autoload
php artisan optimize:clear
php artisan migrate
php artisan audit:sync-triggers
php artisan approval:verify-triggers
php artisan view:cache
php artisan notifications:doctor
php artisan notifications:status
php artisan schedule:list
php install_business_notifications_phase9.php --check
```

If a command fails, stop and reconcile it. The installer requires file-based maintenance mode (`storage/framework/down`) and verifies the baseline source hashes; changed source must be merged, never forcibly overwritten. The generated backup manifest and original changed files are under `storage/app/notification-patch-backups/`. That is a source backup, not a database backup. Do not serve the project/storage directory publicly. The migration only adds indexes to existing tables and its down method removes only those indexes. Restore verified source/database backups if needed; do not roll back earlier notification history migrations indiscriminately. The installer does not run migrations. No new packages are required for Phase 9; optional dependencies from earlier phases are still needed when those channels are enabled.

## 2. Queue behavior

- `NotificationDeliveryQueue` centralizes claim, completion and recovery. A transaction locks the selected queued row and atomically assigns a unique claim token; final status updates require the same token and processing state. Delayed retries and future jobs are excluded from claims. The worker gives one oldest-first opportunity per ten claim attempts, with remaining claims priority-first. This is a simple fairness policy, not a latency guarantee or per-tenant rate scheduler.
- A dispatch batch processes up to 50 claims or starts no further calls after 25 seconds of delivery-loop time. A provider request already started is not interrupted, and scans/imports before this loop may also take time. The worker checks maintenance before each claim. Existing polling of committed events remains; no guarantees that intermediate source transitions are captured. Operational scanning/publishing is grouped at the existing 15-second cadence. Customer/platform/automation commands use the scheduler. High-load installations still need query profiling and potentially durable transactional event outboxes.
- Recovery runs at most once per 60 seconds per worker (or through the explicit recovery command). Each pass handles at most 200 stale processing rows, 200 expired queued rows and 200 exhausted queued rows. Stale means claimed more than 15 minutes ago or a processing row has no claim timestamp. A compare-and-set condition ensures a stale claim cannot overwrite a newer one. Fresh Pusher invalidations can requeue if fewer than three attempts; duplicate invalidations only cause refetch. Other interrupted delivery channels become `uncertain`. Unknown outcomes are never automatically resent for Email, SMS, WhatsApp, Web Push or Mobile Push.
- A failure before entering the channel adapter can retry (up to three total claim attempts); once the adapter is invoked, a thrown error is conservatively treated as an unknown outcome, except for safe Pusher invalidations. Failed preflight attempts reaching the cap become `failed`. A queued row older than 24 hours becomes `skipped` with `expired_before_dispatch`; the existing age check on the notice itself still applies. This does not delete notice history, approval records or deduplication keys. Paid channels retain their stricter event-age/consent/authority/cost rules. Provider timeout, worker crash or loss of connection may happen after acceptance; this system does not promise exactly-once external delivery.
- On every send, the existing notification, current business/user, event status, read state, role/branch access, provider gate and preferences are checked again. Approval event/request/recipient identity is explicitly matched. A race between the last authorization check and an already in-flight provider request cannot be recalled. `accepted` means transport acceptance, not device delivery; a Twilio receipt may separately show `delivered` or `read`.

Safe operator commands:

```powershell
php artisan notifications:recover
php artisan notifications:recover --apply
php artisan notifications:doctor
php artisan notifications:doctor --live
```

`notifications:recover` is read-only without `--apply`. The apply variant runs a bounded pass when not in maintenance mode; it never calls a provider. It is not a bulk retry of failed/uncertain deliveries. For ambiguous messages, consult the provider dashboard, check the original notification and avoid manually changing database rows to queued. A later legitimate source event is independent of a prior delivery.

## 3. Schema, permissions and dashboards

Seven non-unique indexes target stale processing recovery, old queue cleanup, tenant due queues, tenant/global delivery date filters, recipient inbox ordering and approval event import. Existing unique constraints remain intact. Check `EXPLAIN` and measured query latency on your real MySQL version/data before declaring a performance gain; index write and storage overhead also matters.

Notification-specific access now requires an active approved Business, an active approved BusinessUser and an active approved role belonging to that same business. This closes stale/deleted/foreign role access to the notification inbox and external adapter. Notification management continues to be owner-only (personal preferences remain personal); it does not grant additional document, branch or module access. Business roles are mandatory in the baseline business_users schema. If an existing employee loses notifications because their role is invalid, correct the role assignment through the normal authorization UI, not by removing the guard. A revoked role may hide existing notices; no notification content is deleted. An event missed while access was revoked is not retroactively guaranteed.

Browser Push registration now serializes on the same business user row and limits active subscriptions to 10 per user, like native device registration. Existing active subscriptions above the cap can still be renewed; revoke unused devices before adding a new one. Endpoint reuse across users remains prohibited; encrypted subscription storage is retained. Email configured to the `log` or `array` mailer outside testing is skipped rather than recorded as sent. For production configure a real transport; review failover mailer targets too. Provider credentials, tokens, message bodies and phone numbers are not exposed in the new diagnostics.

Both Business Notification Management and Authority Notification Dashboard now display due count, oldest due time, interrupted processing, expired queued and uncertain counts for all ages (for the relevant business or Authority selected tenant/all tenants). These diagnostics are deliberately separate from time-filtered historical usage. Operational and customer scanners now record distinct health heartbeats. Health means the command completed; it does not prove every event imported or delivered. The doctor separately counts delayed source imports. Authority reporting remains aggregate; no device identifiers are introduced.

## 4. Deployment modes

Choose ONE dispatch mode; the other automation/maintenance commands still need a scheduler. The new setting has default `true` to preserve earlier installations. For a supervised dedicated watcher, set this in your actual `.env` yourself:

```dotenv
NOTIFICATION_DISPATCH_SCHEDULE_FALLBACK=false
```

For scheduler-only mode leave it `true` and do not launch the watcher. Scheduler-only delivery is slower and throughput is limited by the scheduled batch. A dedicated watcher and one-shot fallback can coexist (claims are atomic) but duplicate source scans waste work; use one intentionally. After config changes rebuild cache and restart long-lived processes. For local Laragon, finish installation, then:

```powershell
php artisan optimize:clear
php artisan up
```

Dedicated mode, terminal 1:

```powershell
php artisan notifications:dispatch --watch
```

Terminal 2 (both modes):

```powershell
php artisan schedule:work
```

After at least one successful cycle, in a third terminal run `php artisan notifications:doctor --live`. Use a proper process supervisor in production; a terminal closing stops local work. On Windows use a managed Windows service/task mechanism under the appropriate service account; don't run the worker as SYSTEM/admin unnecessarily.

### Linux deployment example (adapt paths, PHP executable and account)

Example systemd unit (only in dedicated mode; place in `/etc/systemd/system/erp-notifications.service` if your environment uses systemd):

```ini
[Unit]
Description=ERP notification dispatcher
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
User=erp
Group=erp
WorkingDirectory=/var/www/erp
ExecStart=/usr/bin/php artisan notifications:dispatch --watch
Restart=always
RestartSec=5
TimeoutStopSec=90

[Install]
WantedBy=multi-user.target
```

Run one scheduler via the application service account's crontab (not simultaneously with `schedule:work`):

```cron
* * * * * cd /var/www/erp && /usr/bin/php artisan schedule:run >> /var/log/erp-scheduler.log 2>&1
```

Create the log destination with appropriate ownership and rotation; restrict access. Run `systemctl daemon-reload` and enable/start the unit only after the staging test and reviewed production migration. Stop it before migrations and restart after code/config deployments. Use shared cache locks if scheduler runs on multiple hosts; preferably schedule from a single host. Keep `APP_DEBUG=false`, real HTTPS for admin/customer hosts and verified providers. Never regenerate APP_KEY or expose `.env`, Firebase service-account JSON, VAPID private key, Pusher secret, Twilio credentials, storage backups or notification logs publicly. Inspect mail transport timeouts; bounded worker batches do not force an already running transport call to finish.

## 5. Readiness and test plan

`notifications:doctor` reports phase schema/index presence, required configuration of enabled optional channels, worker/scheduler heartbeat, queue age and delayed imports. Optional disabled channels are `OFF`, not failures. `--live` requires recent dispatch, operational, automation, platform and customer heartbeats, plus provider polling when enabled. Old/unknown retention heartbeat and backlog are warnings to review; heartbeat success is not proof of delivery. A new deployment may not yet have run the daily retention job. A `FAIL` row gives a nonzero exit code. The doctor makes no network calls to providers and does not output secret values. It cannot validate provider credentials, actual HTTPS host configuration, DNS, mailbox deliverability, native device setup, or all schema and data integrity conditions.

Run only against an isolated disposable test database. The original phpunit.xml points to SQLite `:memory:`, but verify the actual process env, config cache, DB connection and APP_ENV before using any RefreshDatabase suite. Also run representative tests on a dedicated MySQL staging database for locking, migration/index and tenant scenarios. Never point RefreshDatabase at a real business database. Do not run providers with production credentials in automated tests. Review composer dependencies and audit.

```powershell
php artisan test --filter=NotificationProductionTest
php artisan test --filter=BusinessNotificationSystemTest
php artisan test --filter=BusinessOperationalNotificationTest
php artisan test --filter=AuthorityNotificationTest
php artisan test --filter=AdvancedNotificationIntegrationTest
php artisan test --filter=AdvancedApprovalWorkflowTest
php artisan test --filter=DocumentPurchaseApprovalTest
php artisan test --filter=BranchFinalSecurityTest
php artisan test --filter=EcommerceCustomerAccountTest
```

Acceptance matrix (manual tests in staging):

| Scenario | Required result |
|---|---|
| Approval submitted and approved step by step | Only assigned authorized reviewer notified; next reviewer/final requester gets correct notice; stock and journal effects exactly as before |
| Re-run same scanner and simultaneous claim | No duplicate notice/delivery row; each claim token completed once |
| Interrupted provider delivery | Pusher may retry within limits; SMS/WhatsApp/Email/other push remain uncertain; no blind resend |
| Role, module, branch or tenant revoked | Existing notice hidden when unauthorized and subsequent delivery skipped; direct cross-user/cross-tenant read denied |
| Business channel disabled or recipient consent revoked | New or not-yet-sent channel requests blocked; In-App rules preserved |
| Phone STOP and re-opt-in | Signature verified, repeated STOP idempotent, renewed explicit ERP consent required |
| Browser / native device switch, logout, expiry | No cross-account token use; stale device not sent; permission respected |
| Customer orders and requests | Only logged-in owner of order sees milestones; no automatic paid customer messaging |
| Scheduler and summaries | One eligible occurrence per period; owner totals reconcile with posted source records; no unposted ERP effect |
| Authority management | Menu permission checks, tenant selection, owner-only announcement, no contact details in aggregate dashboard |
| Load and recovery | Measure query plans, p95 queue age, provider latency and scan time; validate capacity using representative data |

Provider-specific live staging smoke tests are still required for all enabled channels. A mock HTTP response or successful syntax check is not confirmation of external delivery. Use test accounts and opted-in test recipients.

## 6. Packaging verification and known limitations

The eight preceding installers were applied in order to a reconstructed copy of the original uploaded source archive. Phase 9 source packaging is checked independently. The archive environment has no installed Laravel vendor directory, Composer executable, MySQL instance or PDO drivers, so Laravel execution, actual database migrations/locking tests, Blade compilation, provider delivery, and full performance benchmarks cannot be executed here. The new feature tests are supplied for staging, not claimed as passed. The standalone retry-policy and source installer checks do not prove complete runtime behavior. See the accompanying answer for exact packaging check results. There is no Phase 10 planned; completion of production readiness requires successful deployment, live tests and monitoring, not just applying the nine installers.
