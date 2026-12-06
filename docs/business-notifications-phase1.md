# Business notifications — Phase 1

## Scope
This patch is based on `app(20261205-072235).zip`. It retains the current Laravel `notifications` table, existing approval history, tenant/branch access restrictions, and existing navbar UI. The first integrated business events are registered document-approval assignments, overdue notices, escalations, reassignment and final decisions already emitted by `ApprovalHistory`. Legacy HTTP replay, automatic approvals with no approval event, other business events, authority notifications, native mobile push, WhatsApp and SMS are not yet integrated. No existing stock/account posting logic is replaced.

## Install on local/staging first
Back up the database and project. Stop scheduler, queue and notification workers. Put the PHP installer next to artisan. Run `--check`, `php artisan down`, `--apply`. If any step fails, stop and resolve it before proceeding. Run:

```powershell
composer dump-autoload
php artisan optimize:clear
php artisan migrate
php artisan audit:sync-triggers
php artisan approval:verify-triggers
php artisan view:cache
php artisan notifications:status
php artisan up
```

Use a dedicated terminal for `php artisan notifications:dispatch --watch` (polls committed approval events every two seconds). The scheduler also runs a one-shot recovery pass every minute if enabled. The worker should be supervised in production and restarted after config or code changes. The bell uses 30-second visible-tab HTTP polling even when Pusher is disabled; when Pusher is configured it receives a private invalidation event and immediately refetches unread count/list. If the worker is not running the bell imports its recipient's recent committed events itself, without calling providers.

## Optional Pusher setup
The project lockfile includes Guzzle 8, so the adapter uses Pusher PHP SDK ^7.3 (supports Guzzle 8). Install dependencies in your own project, review composer changes and run composer audit. Do not replace existing broadcasting configurations.

```powershell
composer require "pusher/pusher-php-server:^7.3"
npm install pusher-js
New-Item -ItemType Directory -Force public/js
Copy-Item node_modules/pusher-js/dist/web/pusher.min.js public/js/pusher.min.js
```

Configure in `.env` using the actual Pusher Channels app credentials:

```dotenv
NOTIFICATION_PUSHER_ENABLED=true
PUSHER_APP_ID=
PUSHER_APP_KEY=
PUSHER_APP_SECRET=
PUSHER_APP_CLUSTER=ap2
```

Choose the actual cluster from the Pusher dashboard. Do not expose the secret or put it in the browser. The adapter uses Pusher directly for notification events, leaving `BROADCAST_CONNECTION` unchanged. Only the notification ID is broadcast; the authorized same-origin HTTP endpoint rechecks current permissions.

## Optional Browser Push setup

```powershell
composer require "minishlink/web-push:^11.0"
php artisan notifications:vapid
```

Copy the newly generated key pair to `.env`; keep the private key secret. Configure a contact email in VAPID_SUBJECT. Do not rotate existing keys casually. This adapter uses the PSR-18 client constructor of web-push-php v11. Confirm PHP curl, mbstring and openssl extensions are installed. Use trusted HTTPS for `admin.{business}.your-domain`. This implementation deliberately requires HTTPS on the registration endpoint, including development domains.

```dotenv
NOTIFICATION_WEB_PUSH_ENABLED=true
VAPID_PUBLIC_KEY=
VAPID_PRIVATE_KEY=
VAPID_SUBJECT=mailto:YOUR_ADMIN_EMAIL
```

After `php artisan optimize:clear`, restart the notification worker. Open the bell → View all notifications → Enable browser notifications and grant permission. The browser worker uses the dedicated `/notifications-sw/` scope (does not replace a root application service worker). This implementation binds subscription to a login session and expires it after `SESSION_LIFETIME` minutes without renewal. While the application is open the client renews the subscription. Normal logout revokes the session's subscriptions, and an account switch requires explicit re-enabling. Provider-accepted pushes may still arrive after logout; push/email content is intentionally generic and contains no financial or identity details. Browser/OS permissions, network, TTL, and background process behavior determine actual delivery. Mobile web push on supported browsers is not native mobile push.

## Optional email
Set up the existing Laravel SMTP mail configuration and then `NOTIFICATION_EMAIL_ENABLED=true`. Only a verified business user who opts in will be queued for email. No official digest or template editor yet. Generic message text avoids leaking private data. Prefer a real mail transport rather than the log/array mailer when testing actual delivery.

## Data and safety
- One notification per approval event/recipient (unique database keys). Approval history remains immutable apart from existing read state and new sync metadata. Pre-install approval history imports silently; historical events do not generate external sends.
- `business_notification_preferences`, `business_push_subscriptions` and `business_notification_deliveries` record settings, encrypted subscription, and transport state. They are intentionally excluded from business document audit triggers to avoid logging transport secrets or transient states. Existing approval audit remains enabled.
- Delivery claims are atomic. Provider failures cannot roll back approval/stock/finance; external calls occur only in the worker. Pusher retries up to 3 attempts. Ambiguous Web Push/email outcomes are recorded as `uncertain`, not automatically resent. `accepted` means provider/transport accepted, not necessarily delivered to device. Inspect `php artisan notifications:status`. No public send endpoint is exposed.
- Browser subscription endpoints are restricted to known HTTPS push service domains. Logout revokes server-side session subscriptions. Push URLs are fixed same-origin routes. Approval notifications are rechecked against tenant, subscription, approval menu and branch visibility when read and sent.
- Only business-admin portal is integrated. Fullscreen POS does not gain the bell automatically if its page does not use the shared admin layout. Web Push or Pusher provider connectivity is not established by source installation alone.

## Tests
Use an isolated test database, not your business data:

```powershell
php artisan test --filter=BusinessNotificationSystemTest
php artisan test --filter=DocumentPurchaseApprovalTest
php artisan test --filter=AdvancedApprovalWorkflowTest
php artisan test --filter=BranchFinalSecurityTest
```

Smoke test with two approvers: submit a PO, verify only first reviewer is notified, approve step one, verify next reviewer, final approve, verify requester; confirm no additional stock or journal entries. Test revoked access, read state, two browser tabs, denied/allowed push permission, logout, and expired subscription. Test Pusher separately with both real credentials and worker running. Inspect `notifications:status` and provider dashboards. Actual Laravel/DB/provider tests were not run in the packaging environment.
