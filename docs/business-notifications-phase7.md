# Phase 7 — Authority Notification Management

## Scope and baseline
Upgrade from the original `app(20261205-072235).zip` with Phases 1–6 installed and migrated. Existing Business Admin notification behavior, business document approvals, stock/account posting, and provider configuration are retained. Authority features use the existing `authority` guard and Authority module/menu/child permissions; they do not use the Business Admin guard or grant additional business access.

## Installation (staging first)
Back up the database and source. Stop notification workers, scheduler, queues and any other process writing application data. Put `install_business_notifications_phase7.php` beside `artisan`. Resolve any preflight conflict instead of overwriting local changes. The installer verifies exact normalized source hashes, creates an original-file backup, and applies source only. It does not execute migrations.

```powershell
php install_business_notifications_phase7.php --check
php artisan down
php install_business_notifications_phase7.php --apply
composer dump-autoload
php artisan optimize:clear
php artisan migrate
php artisan audit:sync-triggers
php artisan approval:verify-triggers
php artisan view:cache
php install_business_notifications_phase7.php --check
php artisan up
php artisan notifications:platform
php artisan notifications:status
```

Restart the existing `php artisan notifications:dispatch --watch` and `php artisan schedule:work` (or the production cron/supervisor). `notifications:platform` is registered for every minute with overlap prevention. This new command runs the platform lifecycle observation and announcement publication; the existing dispatch worker still handles actual Pusher and other existing provider deliveries. No new package, provider credentials or `.env` entries are required. Do not execute multiple schedules unnecessarily. If any setup command fails, stop and review before reopening. Do not run migrations or feature tests against the only copy of production data. Roll back by restoring the matching database backup and saved source files; migration down intentionally does not erase history.

## Authority UI and access
Authority Admin (`admin.<root-domain>`) → Authority Settings → Notifications:

- Dashboard: delivery rows by channel and tenant, period filter (7/30/90 days), statuses, attempts, confirmed Twilio delivery, issues, optional cost estimate, and global worker heartbeat.
- Notification Center: lifecycle events and announcement history; business/event-group/read filters and personal mark-read. Navbar bell link includes an unread count capped at 99+ and visible-tab polling every 30 seconds. Authority inbox access is platform-wide, not a tenant document permission.
- Channel Access: allowlist for each business's Pusher, Web Push, Mobile Push, Email, WhatsApp and SMS. Initially all six are allowed (existing provider switches, rules, consent and limits still apply). No In-App switch. Settings changes restrict new queue rows and sends checked after the change; provider calls already in progress cannot be recalled. Disabling channels does not erase existing history, revoke device registrations or disable OTP verification. Re-enabling does not recreate previously skipped messages. Business settings retain their local preferences; the delivery overview identifies authority-restricted channels.
- Announcements: create plain-text EN/BN notices for selected businesses (up to 500 IDs per request) or all active, approved businesses at creation. Uses existing modal and select styles. Explicit confirmation and a unique form request UUID are required. Snapshotted targets are processed asynchronously; an inactive/deleted business or missing eligible owner is skipped. Only active, approved business owners (matching business, global owner identity and owner role) receive an In-App notice and optional Pusher invalidation. No paid or other external announcement sends; no arbitrary URL, HTML, financial details or customer contact fields. Publishing a target means an owner notice was persisted, not that a device received a message. New businesses created after targeting are not automatically enrolled. The user is responsible for writing safe, non-private announcement text.
- Global Templates: edit EN/BN platform lifecycle titles and messages for future observations. Existing records and ordinary business event templates are not overwritten. Announcements use the entered campaign text.

Only super administrators receive the new pages automatically. Existing staff roles are not elevated, including the existing non-super Admin role. Grant explicit parent module, menu and child view access through Authority Authorization / Roles & Access or User Access Control. Announcement creation requires child `create`; template/channel changes require child `update`. Personal mark-read requires inbox view. Existing navigation rows, inactive flags and role assignments are not overwritten. Authority access is global: only grant these permissions to trusted platform staff. The channel, template and campaign records have actor IDs and are covered by the existing audit synchronization; transient platform receipt/state/event tables are excluded from general audit triggers.

## Lifecycle observation
The scheduled scanner rotates through 100 non-deleted businesses per run, with a durable cursor and transaction lock. It observes committed current states, not every transition. It does not modify subscriptions or business state.

- New registrations since activation: one authority notice per business, plus observed approval state. An already-approved old business does not create historical registration or approval notices. Old businesses still pending at initial observation are shown. Subsequent observed approved/pending/rejected/cancelled/suspended changes produce authority notices. Approved changes also create eligible owner In-App notifications.
- Expiring subscriptions: within seven days of the current valid subscription's `ends_at`, once per business/subscription/end timestamp. Matches the application's active subscription and category/plan eligibility. A delayed owner notification rechecks the current subscription and skips a superseded or extended expiration.
- Expired subscriptions: authority-only notice when the existing active-status record has ended and no eligible replacement is found. This does not change the subscription status or unlock expired tenants. Records already explicitly marked canceled/inactive/expired by another process, trial-only dates and subscriptions lacking an end date are not treated as ended active plans by this scanner. Expiring owner reminders arrive before the plan ends; delivery after expiry and owner SaaS-account portal reminders are not part of this phase.
- Existing expired/expiring subscriptions may be observed on the first scan. A complete rotation can take several minutes on a large platform. Intermediate changes between scans can be missed. These are notifications, not a subscription audit trail.

Per-business event keys, per-recipient notification keys and campaign request UUIDs prevent repeated publication. Owner-target rows are processed in bounded batches of 100; failed targets receive a five-minute retry delay. Unprocessed targets older than seven days are skipped. New owner notices use the common business notification service and are visible only to current eligible owner users. A business notice always stays within its original business. Pusher carries only the existing notification-ID invalidation. Authority notices use database-backed, per-user read receipts (not native push). Platform messages are persisted in plain text; HTML is escaped by Blade and existing text rendering. Do not enter sensitive information in templates or announcements.

## Cost and monitoring definitions
The dashboard aggregates delivery records **created** in the selected date range; retries may occur later. Transport accepted is not device delivery, and Twilio confirmed means provider `delivered` or `read` where available. Worker attempts are claim attempts, not billable segments or actual API usage. The optional estimate is accepted SMS rows × entered SMS unit rate + accepted WhatsApp rows × entered WhatsApp unit rate. It excludes real segment billing, failed/uncertain paid attempts, taxes, OTP and other charges. Rates are provided by the operator for each filter request (BDT/USD), not fetched or persisted. It is not a provider invoice. Existing configured message/verification caps are displayed separately; Phase 4 budget behavior remains unchanged. No live cost API, invoice reconciliation, provider opt-out callback or paid-channel campaign is included. For very large installations, profile aggregate queries, full business selection and scan batches; add appropriate indexes or a dedicated outbox when needed.

## Verification
Use an isolated database. The repository's `phpunit.xml` uses in-memory SQLite; confirm your local environment before running `RefreshDatabase` tests.

```powershell
php artisan test --filter=AuthorityNotificationTest
php artisan test --filter=AuthorityAdminAccessTest
php artisan test --filter=AuthoritySeederFullAccessTest
php artisan test --filter=BusinessNotificationSystemTest
php artisan test --filter=BusinessOperationalNotificationTest
php artisan route:list --name=authority.admin.notifications
php artisan schedule:list
```

Smoke test with two active businesses and three authority users: super admin, view-only, and no notification access. Check unauthorized GET/POST, cross-business selection, selected announcement vs all, same request submitted twice, owner role revocation, personal mark-read isolation, channel denial for only one tenant, and a plan end within seven days followed by an extension before publication. Confirm no journal/stock/approval data changes. Verify actual Pusher refresh with configured credentials. Check authority navbar badge and mobile view, dark mode, selection control behavior and successful Blade compilation. Review the authority audit log after changes. The supplied archive lacks installed Composer dependencies and a configured Laravel database; syntax checks, source installation and standalone policy checks can be run here, but the new Laravel feature tests, Blade compilation, database migrations, and live provider delivery must be executed in your staging environment.
