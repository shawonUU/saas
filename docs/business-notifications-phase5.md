# Business Notification System — Phase 5: Central Notification Management

## Baseline and installation

Requires the original app(20261205-072235).zip with Phases 1, 2, 3 and 4 installed and migrated. This source-only patch adds owner-only central management using the existing Settings / Business / Notifications hierarchy. It does not install provider SDKs, edit `.env`, create a sidebar menu or modify the database during installer execution. Stop queue, scheduler and notification workers. Back up the project and database. In the Laravel root (place installer beside artisan):

```powershell
php install_business_notifications_phase5.php --check
php artisan down
php install_business_notifications_phase5.php --apply
composer dump-autoload
php artisan optimize:clear
php artisan migrate
php artisan audit:sync-triggers
php artisan approval:verify-triggers
php artisan view:cache
php install_business_notifications_phase5.php --check
php artisan notifications:status
php artisan up
php artisan notifications:dispatch --watch
```

Stop if a command fails. The installer verifies source hashes, refuses conflicts, requires the file maintenance driver and writes source backups into `storage/app/notification-patch-backups`. It accepts the installed Phase 4 source (including LF/CRLF normalization), not arbitrary custom modifications. `--check` never writes. Source backup is not database backup. Restore matching project and database backups for a complete rollback; notification migration down methods deliberately refuse destructive rollback. Keep the installer outside public web root. No new credentials are needed. Reuse the Phase 1–4 provider setup instructions. Start just one dedicated worker; the existing scheduler may still run its recovery passes as described in Phase 1.

## Find the settings

Sign in to the business admin portal as a business owner. Open the navbar bell, View all notifications, then Notification Management. The new URL is `/settings/business/notifications/management`. Owner-only GET and POST actions check the current business, active and approved account, and business ownership. The routes are classified as business management (non-posting configuration); personal mute is classified as a personal write. Existing surrounding authentication, branch middleware, tenant resolution and CSRF protections remain in force. No authority portal change is made.

The management page has a 30-day delivery overview, provider configuration indicators, module/menu/child filters, event list, rule editor, and paginated delivery logs. The catalog includes 7 existing approval event types and 28 registered operational events. It displays supported event definitions even when a business's subscription/category does not expose the corresponding menu; saving a rule does not enable that module. Generic approval events are grouped under Approval / Pending Approvals, not per source document module. New event keys must be implemented by developers in the committed event collector/registry; arbitrary events or user-supplied URLs cannot be created from this UI. Use the existing button to reach the page; a standalone navigation/seeder integration is outside this patch.

## Policy semantics

- Rules are scoped to business + event, not global or shared across tenants. Default rules retain Phase 4 routing. Use Reset to defaults to delete a custom rule. Rule changes apply to new notices on import and pending sends on their next policy check. Already-created in-app notices remain in history; no replay/backfill is initiated. Disabled operational receipts are marked processed without creating a notice, so re-enabling does not replay them. Approval in-app and workflow recipients are always mandatory if the recipient is eligible under existing approval visibility. No changes to approval steps, stock, sales, finance or business date posting.
- Operational recipient settings: default eligible recipients, eligible owners only, or up to 200 selected active users. Selection is an additional restriction, never a grant of menu, subscription, role, branch or document access. Previously owner-only operational events remain owner-only, regardless of selection. The selected user list shows active approved business users, not guaranteed eligible users of each event; access is rechecked at publish and delivery. Central rules cannot grant access. Existing notices retain their original authorized recipient, subject to ongoing existing access checks.
- Channel settings include Pusher, Browser Push, Mobile Push, Email, WhatsApp and SMS. In-App is implicit whenever the event is enabled. Pusher may be turned off without disabling HTTP bell polling. Turning on a free external channel for routine events requires explicit business configuration and the existing user opt-in/device registration/verified email. Existing paid-channel allowlists and limits remain strict: WhatsApp is limited to the Phase 4 important events and SMS to critical overdue/escalation events. The UI and server both reject attempts to expand paid-channel allowlists. No rule bypasses consent, provider configuration, target validity, staleness, unread/current-task checks, or eligibility. Unknown legacy approval types retain their previous behavior. Previously accepted provider messages cannot be recalled; a policy update racing an already-started provider call may not prevent that call.
- Personal event preferences are in each user's existing Notification Center. Users may mute external alerts (email, browser push, mobile push, WhatsApp and SMS) for a specific registered event, or follow business defaults. Pusher/in-app remain available subject to the business rule; existing personal per-channel consent controls are unchanged. Users cannot enable an external channel against an owner policy or opt in other users. Existing rules are rechecked immediately before the transport adapter, without locking ERP writes during provider I/O.
- Priority: Normal (0), High (1), Critical (2). New delivery rows store the priority when queued; the worker selects highest priority first, oldest ID first within that priority. Existing rows retain normal priority and already-queued priorities are not recomputed when the rule changes. The in-app list marks High/Critical. Long continuous critical queues may delay routine messages; monitor backlog. Priority does not guarantee OS-level delivery urgency.
- English and Bangla titles and message templates are optional, plain-text, in-app only. Leave empty to use original text. `{message}` must be retained in a custom message so the original document/branch context remains present (the existing UI truncates long previews). URLs, event keys, recipients and data scope are not configurable through templates. External payloads remain the existing generic messages; approved Twilio template content is still set at provider level. Do not insert sensitive content into templates. Previously stored messages are unchanged.
- Delivery logs show tenant-wide operational metadata only: channel, priority, status, attempts, failure code and timestamps. No provider credentials, endpoints, tokens, phone numbers, email addresses or notification text are exposed. Dashboard counts represent delivery records per target/channel, not unique messages or actual receipt. Accepted = provider accepted (not confirmed delivered); uncertain = outcome unknown. Filter uncertain/failed/expired rows for troubleshooting. No automatic/manual resend button for ambiguous outcomes. Provider-configured indicators are not live health probes. Filters on the event catalog and logs are separate.
- The new rule table is eligible for the existing MySQL audit triggers, with updated_by stored; user mute records are excluded like other personal notification preferences. Run audit:sync-triggers after migrate and verify audit operation using existing diagnostics. This patch adds no new approval-controlled business action.

## Verify on staging

The installer was generated against the decoded Phase 1–4 manifests, not an independently supplied current live repository. PHP syntax checks and source-install tests are performed in the packaging environment. Full Laravel/Blade compilation, DB migration, middleware, audit/branch integration and provider delivery require your project with dependencies, a dedicated test database, and provider configuration. Do not run RefreshDatabase tests against business data.

```powershell
php artisan test --filter=BusinessNotificationSystemTest
php artisan test --filter=BusinessOperationalNotificationTest
php artisan route:list --path=settings/business/notifications
php artisan notifications:status
```

Test scenarios included in updated existing feature tests: mandatory approval assignee despite a manipulated rule, custom bilingual message and priority metadata, muted queued email skipped, non-owner access blocked, selected unauthorized operational user excluded, disabled event consumed without replay, no stock/journal effects. Existing tests cover approval steps, read state, tenant/branch isolation and device/phone consent. Manually verify owner page opens on the correct business; staff cannot open or POST to it. Select a module/menu/child, edit one operational event, change channel settings, choose an eligible user, and create a new committed transaction. Check notice, queued rows, and live policy suppression after muting. Try two businesses; rule updates and dashboard totals must remain isolated. Review notification logs and provider status. Test both languages, responsive layout, rule audit and branch authorization before production.

## Remaining work

Notification provider callbacks and delivery receipts, WhatsApp/SMS opt-out webhooks, delivery health/retention and provider monitoring, safe explicit retry of proven-not-sent deliveries, broader event coverage (including unregistered document transitions), source-module-specific approval rules, delegated configuration permissions, and application-wide menu seeder integration remain separate extensions. Native app push still requires Firebase and app registration; WhatsApp/SMS require actual provider setup, approved templates and consent. No provider is enabled automatically.
