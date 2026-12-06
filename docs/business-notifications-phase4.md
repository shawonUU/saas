# Business Notifications — Phase 4: WhatsApp and SMS

Baseline: the exact Phase 3 source installer, itself built on Phase 1 and 2. This patch adds optional business-admin WhatsApp and SMS notifications using Twilio Messaging and Twilio Verify. It does not modify ERP posting logic, financial/stock records, approval workflows, mobile FCM, Pusher, Browser Push or Email. Provider credentials and live application source are not present. The provider choice is a replaceable implementation decision, not a requirement to use Twilio forever. No new Composer dependency is required.

## Install

Back up source and database and stop all notification, queue and scheduler workers. Place the installer next to artisan. Run on staging first and stop on any error:

```powershell
php install_business_notifications_phase4.php --check
php artisan down
php install_business_notifications_phase4.php --apply
composer dump-autoload
php artisan optimize:clear
php artisan migrate
php artisan audit:sync-triggers
php artisan approval:verify-triggers
php artisan view:cache
php artisan notifications:status
php install_business_notifications_phase4.php --check
php artisan up
```

The installer checks hashes (normalizing CRLF), refuses changed files rather than overwriting unrelated work, saves original source files in `storage/app/notification-patch-backups`, and writes no database data. The migration requires phases 1–3. If preflight conflicts, merge against the current project rather than bypassing checks. Database rollback requires a tested backup. Keep all three new features disabled until provider setup is complete.

## Twilio setup

Create a dedicated Twilio project/subaccount and appropriate API key (one that can use Verify and Messaging); store API key secret in private `.env`, never in browser/client/source control. Create a Verify service and enable SMS verification with the desired countries (Bangladesh by default), fraud protection and provider-side rate/spending limits. Create an SMS Messaging Service with a registered/authorized sender for the recipient country. For WhatsApp, register an approved business sender, attach it to a dedicated WhatsApp Messaging Service, and have a static outbound utility template approved. Use the actual Content SID of the approved template. Example template text (no variables, no private ERP data):

> ERP alert: You have a new important notification. Sign in to your ERP portal to review it. Manage alerts in Notifications.

The SMS body uses the same generic notice. Do not use an arbitrary marketing template or include customer names, invoice amounts, document IDs, tenant links or private details. Set up the provider's supported STOP/opt-out handling for your sender and honor requests received via WhatsApp as well. This patch includes personal opt-out in the ERP, not an inbound webhook or automated provider opt-out synchronization; reconcile provider opt-outs separately and disable an opted-out ERP recipient when requested. Do not deploy until local sender registration, messaging rules, carrier support, consent text, and provider opt-out procedure have been checked. Twilio trial and sandbox limitations apply. Verify and messaging incur charges; actual rates and Bangladesh carrier availability require confirmation with the provider. Firebase is independent of this patch.

Example `.env` (keep false until the corresponding service is ready):

```dotenv
NOTIFICATION_PHONE_VERIFY_ENABLED=false
NOTIFICATION_WHATSAPP_ENABLED=false
NOTIFICATION_SMS_ENABLED=false
NOTIFICATION_PHONE_ALLOWED_PREFIXES=+8801
NOTIFICATION_PHONE_DAILY_OTP_LIMIT=100
NOTIFICATION_PHONE_DAILY_MESSAGE_LIMIT=500
TWILIO_ACCOUNT_SID=
TWILIO_API_KEY_SID=
TWILIO_API_KEY_SECRET=
TWILIO_VERIFY_SERVICE_SID=
TWILIO_SMS_MESSAGING_SERVICE_SID=
TWILIO_WHATSAPP_MESSAGING_SERVICE_SID=
TWILIO_WHATSAPP_FROM=whatsapp:+YOUR_APPROVED_NUMBER
TWILIO_WHATSAPP_CONTENT_SID=
```

Use actual `AC`, `SK`, `VA`, `MG`, `HX` SIDs, not placeholders. Enable verification first. Enable only configured messaging channels. HTTPS and trusted reverse proxy configuration are required for verification/preferences, even for development. The controller uses current authenticated business-admin context and existing CSRF protection. PHP needs TLS connectivity to `verify.twilio.com` and `api.twilio.com`. No third-party endpoint can be supplied by users. Use separate sender services for SMS/WhatsApp. `notifications:status` reports configuration shape only, not live provider health. After configuration, run `php artisan optimize:clear` and restart the existing `php artisan notifications:dispatch --watch` worker. No separate paid-channel worker is needed.

Official references: https://www.twilio.com/docs/verify/api/verification ; https://www.twilio.com/docs/verify/api/verification-check ; https://www.twilio.com/docs/messaging/api/message-resource ; https://www.twilio.com/docs/content/session-definitions .

## User workflow

Open navbar bell → View all notifications → WhatsApp & SMS alerts. Enter your own number (`017…` is normalized to `+88017…`), explicitly agree to the verification SMS, then verify the code. Phone verification is per business user and session-bound for the ten-minute challenge. OTP is verified by Twilio, not stored locally. Wrong, expired or superseded challenges cannot enable a channel; a restart is required after a lost check response. Choose WhatsApp and/or SMS separately. New verification revokes both prior consents; enable the desired channel again. A number change does not replace the old verified number until the new OTP succeeds. Remove phone disables both channels and clears pending contact data. Verification expires after 90 days. While enabled, phone alerts can arrive while logged out; unlike native push they are not tied to the login session. No bulk sends, customer marketing or public send/test endpoint. Recheck the account's active status and access at dispatch; contact removal or revoked access cannot recall an already provider-accepted message. Configure debug/APM/proxy logs to redact phone, code, Twilio authorization and request/response data. Audit triggers intentionally exclude these private transport tables. Expired/pending contact data remains encrypted until reverify/remove or controlled retention cleanup; consent rows retain timestamped channel history and IDs, not phone plaintext. Avoid rotating Laravel APP_KEY without an encryption/key migration plan.

## Default routing and cost controls

- WhatsApp: approval assignment/reassignment/overdue/escalation, new online order, low stock, business/branch closing overdue. SMS: only overdue approvals/escalations and overdue business/branch closing. Approval completion, routine sales, payments, and stock postings do not send paid alerts. These are initial code-owned defaults, not yet business-configurable event rules.
- Only new unread notices selected by the existing authorized event service are eligible; queue and worker both enforce event allowlists and one-hour age. Consent must precede the event timestamp (same-second events are conservatively skipped). Consent-specific target IDs prevent old jobs being sent after disable/re-enable. Existing tenant/branch/menu checks remain in the dispatcher; historical source facts still have the Phase 2 observation limitations.
- Durable DB UTC-day counters: default global 100 verification starts and 500 combined WhatsApp/SMS send attempts per day; 3 verification starts per account, 5 per number; 5 send attempts per account per channel, 10 per number per channel. Two-minute OTP cooldown, maximum five code checks per challenge, plus route throttles. Attempts consume budget even on errors. Configurable global caps are safety limits, not provider billing guarantees (segments, provider retries, failed verification charges, etc.). When capped, paid delivery is skipped rather than delayed; in-app remains. Configure provider-side hard limits and review budget in your deployment. Budget rows contain HMAC identifiers rather than plaintext numbers. A missed or capped paid notification is not guaranteed to arrive later.
- Worker uses existing delivery deduplication, unread/current authorization checks and `queued`/`processing`/`accepted`/`skipped`/`uncertain` statuses. Provider failure or timeout is not blindly retried. `accepted` means provider acceptance only. No delivery receipt webhook or actual delivery status reconciliation is implemented; use the Twilio dashboard. Failed/uncertain attempts never roll back a business transaction. OTP verification is separate from the dispatch worker and occurs only as a user-initiated request.

## Verification plan

Use an isolated test DB, not business data. Run `php artisan test --filter=BusinessNotificationSystemTest` and `php artisan test --filter=BusinessOperationalNotificationTest`. Added HTTP-fake tests cover verification/session binding, consent, deduplication, WhatsApp-only assignment, cross-user target rejection, generic approved template send, opt-out/re-enable invalidation, and daily global cap. Run end-to-end smoke tests with your approved sender and test number: verify, check wrong/expired OTP, enable both channels, submit a purchase document (only WhatsApp), simulate overdue approval (both channels), verify revoked permission before dispatch, remove phone, expire contact and check budget exhaustion. Check `notifications:status` and provider dashboard. Use the real app, DB and credentials to validate migrations, Blade rendering, authorization and sender/carrier delivery; source reconstruction does not include the full Laravel runtime.

## Next phase

Business-level event/channel settings, event-level recipient rules where authorized, notification templates and delivery monitoring are the next layer. This patch deliberately leaves per-event settings code-owned and does not add customer-facing campaigns.
