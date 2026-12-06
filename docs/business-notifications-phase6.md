# Business Notifications — Phase 6: Automation & Monitoring

## Installation

Baseline: original project with notification phases 1–5 installed and migrated. The patch is source-only. It does not enable a provider, send messages, edit `.env` or migrate a database by itself. Back up source and database; stop scheduler, queue and notification workers before applying. Install on local/staging first. Place the PHP installer beside `artisan`.

```powershell
php install_business_notifications_phase6.php --check
php artisan down
php install_business_notifications_phase6.php --apply
composer dump-autoload
php artisan optimize:clear
php artisan migrate
php artisan audit:sync-triggers
php artisan approval:verify-triggers
php artisan view:cache
php install_business_notifications_phase6.php --check
php artisan notifications:status
php artisan up
```

Stop on any failure. Installer uses normalized source hashes and refuses local conflicts; reconcile the current code rather than force-overwriting it. Source backups go to `storage/app/notification-patch-backups`. The migration is deliberately non-destructive on rollback (restore the matching verified project and database backup if needed). Keep installers outside public web directories.

In local Windows/Laragon, use two terminal windows (restart existing workers rather than creating duplicates):

```powershell
php artisan notifications:dispatch --watch
```

```powershell
php artisan schedule:work
```

In production, use the existing supervised notification worker and Laravel scheduler/cron (`php artisan schedule:run` once per minute) instead of a second scheduler. The scheduler runs the existing one-shot dispatch recovery, `notifications:automate` every minute, `notifications:maintain --provider` every five minutes, and `notifications:maintain --retention` daily at 03:30 in the **application scheduler timezone**. Scheduled commands use overlap locks; manual commands should not run concurrently with them. Long dispatch/poll batches may delay subsequent scheduled work. Profile at real tenant volume and supervise both processes. Keep the cache lock backend shared if using several application servers. Scheduling does not change any accounting business date or close any day.

## Configuration and semantics

Open Navbar Bell > View all notifications > Notification Management as business owner. The Automation panel is in the existing Settings / Business / Notifications hierarchy. No new sidebar route or authority access. Only an active, approved owner of the resolved business may save automation settings; surrounding session authentication, CSRF and branch-route classification remain intact.

All three automation switches are **off by default**. Save timezone (IANA, default `Asia/Dhaka`), one shared local time (default 09:00), weekly run day (Monday default) and minimum approval idle hours (24 default, 1–168 allowed). Configure each scheduled event's recipient restriction, priority, free channels and bilingual in-app template via the existing event editor. The three new keys are:

- `automation.daily-summary`: previous complete local calendar day.
- `automation.weekly-summary`: previous seven complete local calendar days, ending before the chosen run day.
- `automation.approval-reminder`: currently assigned pending approval requests whose request `updated_at` is at least the configured number of hours old. This is an idle-request reminder, not a recalculation of the workflow's original SLA. One reminder opportunity per local calendar day, no automatic escalation or approvals.

Only today's due occurrence is considered; no historical missed dates are replayed. An outage after today's scheduled time can be recovered before local midnight. Settings saved after today's scheduled time first apply at the next eligible occurrence. Changing settings is revision-guarded; already recorded notices are not withdrawn. Daily and weekly can both run on the same day. DST-observing zones use Carbon local time normalization; test a timezone with DST before relying on exact execution time. For Bangladesh, no DST adjustment is expected.

The calendar summary contains a snapshot count of the recipient's own currently visible approval/operational/alert notices, and the unread count when generated. It is not a sales/finance/HR financial report. No summary is created when there is no visible activity in the window. Scheduled notices themselves are excluded from summary counts. No customer name, transaction amount or document detail is copied into the summary. Previously recorded summaries retain their aggregate historical snapshot if access later changes. Reminders use current approval visibility and assignee, and recheck pending status, idle age and access at dispatch. Historical in-app reminder records remain history, not evidence that a task is still pending.

Each schedule generation checks current active business/user, same business, configured recipient restriction, and existing document/branch/menu visibility. A business schedule row is locked during each recipient's notification-only transaction; stable per-recipient occurrence keys and the original unique notification/delivery constraints protect against duplicates after a partial failure. A completed occurrence with no eligible recipients is still considered complete; no replay on re-enabling rules. A recipient who becomes eligible after that occurrence completes waits until a future occurrence. The scan loops enabled businesses/users; test large memberships and query load before rollout. Failure in one business is logged by ID and others continue. The source posting/approval workflow remains untouched.

In-App notices plus configured Pusher invalidations are the default when a schedule is enabled. Enable Email, Browser Push or Mobile Push on each of the three event rules if needed; original verified email, device registration, opt-in, user event mute, channel/provider availability and policy checks still apply. Paid channels are prohibited for the scheduled events. External messages are still generic (sign in to review the summary); financial details and counts remain inside the portal. Read notices, stale notices and reminders whose tasks are no longer pending do not trigger further external messages. The Scheduled tab in Notification Center filters these notices.

## Delivery health and provider status

The management page displays last started/success/error for shared worker, automation scheduler, provider monitor and retention task. Health is command activity, not proof that every import/provider send succeeded. A stale dispatch or automation heartbeat (over five minutes) needs review; provider monitoring uses a 30-minute threshold, retention 26 hours. Each business sees its own oldest due queue record and last-30-day delivery statistics. CLI diagnostics are deployment-wide and intended for system operators only.

Phase 6 records Twilio message SID, last reported provider status and numeric error code on newly processed SMS/WhatsApp jobs with a valid provider response. Original delivery `status` and provider `provider_status` are intentionally separate. Provider acceptance is not delivery; a later provider `undelivered` or `failed` can coexist with local `accepted`. A `read` result is only available for channels/recipients where the provider supplies a read receipt. Pusher, Web Push, FCM and mail continue to record transport acceptance, not confirmed device delivery.

For live status monitoring, add to `.env` after the Phase 4 Twilio credentials are configured:

```dotenv
NOTIFICATION_PROVIDER_STATUS_ENABLED=true
```

Then run `php artisan optimize:clear` and restart the scheduler and worker. The authenticated Twilio Message resource GET is used instead of a publicly reachable callback endpoint, to avoid opening an unsigned webhook or requiring webhook routing changes. See https://www.twilio.com/docs/messaging/api/message-resource . It verifies account and SID, stores only normalized status and numeric error code, never logs/returns provider message body, phone number or credentials. Polling is bounded to 20 due records per invocation and the first three days after acceptance; a message without a captured SID (including earlier phase history and ambiguous interrupted sends) cannot be reconciled automatically. Polling failures leave the prior observation intact and delay the next attempt. Terminal receipt states stop polling; delivered WhatsApp may be checked for a read receipt for the remaining three-day window. If the account changes or historical SIDs expire, check the original provider dashboard. No resend is triggered by a provider status or monitor failure. No opt-out callback, public webhook or callbacks for other providers are implemented.

Delivery logs can filter by both local status and observed provider result, with counts of observed results. Use `failed`, `undelivered` and `canceled` provider states to investigate. Provider error codes are diagnostic only, not automatic retry instructions. An uncertain result requires manual verification; this phase adds no manual send/retry button. Review Twilio console and the corresponding channel settings before sending another message through a legitimate new event.

## Retention

Retention is **off by default**, or choose 30/60/90/180/365 days per business. The daily task removes only provider identifiers and claim tokens/next-poll data from old terminal delivery rows (accepted, skipped, expired, failed), and sets `retired_at`. It processes up to 1,000 matching rows per business per invocation. It does not delete in-app notices, event receipts, delivery row identity, provider result/error code, summary history, approval history or uncertain/processing/queued records. This is transport metadata minimization rather than a full data-deletion policy. It has no effect on Twilio's own retention; configure provider-side retention separately. The scheduler's retention job may be disabled by setting retention to indefinite for the business. Existing device/contact retention is unchanged. Automation configuration stores `updated_by` and revision; its table and heartbeat table are excluded from ERP row triggers so runtime progress writes cannot create business-document audit traffic. This is not a new immutable configuration audit log.

## Diagnostics and validation

```powershell
php artisan notifications:status
php artisan notifications:automate
php artisan notifications:maintain --provider
php artisan notifications:maintain --retention
php artisan schedule:list
```

The last command is read-only; the others can publish scheduled notices or update delivery metadata as documented. Do not run manual commands alongside scheduled instances without a maintenance/testing plan. Verify with real test users and an isolated database, never `RefreshDatabase` against business data:

```powershell
php artisan test --filter=BusinessNotificationSystemTest
php artisan test --filter=BusinessOperationalNotificationTest
```

The supplied feature tests cover summary generation/deduplication, authorized pending reminders and revocation, mocked Twilio status polling, retention identity preservation and previous phase regression checks. Additional staging checks: choose a local time a few minutes ahead, enable daily summary with previous-day activity, run schedule work, verify one notice per recipient and none in a different tenant; repeat scan; disable scheduling and confirm future occurrences stop; revoke access; check owner-only routes; verify external channels only with actual credentials and user consent; test worker restart/health thresholds; test provider status monitor with a real test message and compare against provider console. Use `php artisan view:cache` to validate Blade compilation. No full Laravel runtime, DB or live provider testing was possible in the source-only packaging environment.

## Scope deferred

Delivery webhooks with signature verification, provider opt-out processing, full notification history deletion policy, safe explicitly approved resend flow, reporting digests with actual sales/finance totals, separate times per schedule, authority-level operations console and dedicated notification menu seeder integration are separate enhancements. No stock, accounts, sales, HR or business-day postings were modified.
