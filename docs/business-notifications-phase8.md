# Business Notifications — Phase 8: customer updates, owner reports, provider opt-out

Baseline: original `app(20261205-072235).zip` with Phases 1–7 installed, including the Phase 7 authority migration. This is a source-only upgrade. Back up the database and project; stop all scheduler, queue and notification workers. Copy the installer next to `artisan` and run:

```powershell
php install_business_notifications_phase8.php --check
php artisan down
php install_business_notifications_phase8.php --apply
composer dump-autoload
php artisan optimize:clear
php artisan migrate
php artisan audit:sync-triggers
php artisan approval:verify-triggers
php artisan view:cache
php artisan notifications:status
php artisan up
```

Stop if any check fails. The installer checks source hashes and does not overwrite conflicting local modifications; reconcile them manually. It makes a source backup, not a database backup. Keep the original database backup; schema rollback intentionally requires restoring the matching backup. No credentials or live `.env` file are modified. Resume the existing `php artisan notifications:dispatch --watch` and `php artisan schedule:work` (or production cron/supervisor). Do not start duplicate workers or schedulers.

## 1. Customer account notification center

The existing `business_customer` portal under `{business}.<root-domain>` now includes Account → Notifications with unread count, all/unread filters, individual mark-read, mark-all-read, and a link to the existing authorized order detail page. No business-admin notification or device token is shared with customers. Current business/customer IDs come from the authenticated guard and tenant resolver. The customer must still own the non-deleted online order when reading or marking a notice. Inactive accounts/businesses cannot access the inbox. Old entries become invisible if ownership changes or an order is deleted. The notifications table stores event keys and order IDs, not order contents or private contact details.

`php artisan notifications:customers` is scheduled every minute; run it manually to smoke-test. It scans committed online-order facts and reviewed return/cancellation requests. It uses the original source order/customer/business tuple and a unique event key. It never writes orders, stock, accounts or approvals. For order reception and confirmation it uses created/posted timestamps; confirmation requires approved and posted status. Packed/shipped/delivered require the current approved, posted, confirmed order. Cancelled/rejected use current order state; decisions use the matching request's reviewed time. Only sources observed at/after migration activation are eligible; old orders updated after activation can produce an observed current-state notice. No full historical replay. Each order milestone or request decision is recorded once per customer, not every repeated transition. Short-lived states can be missed between scans; notifications may appear together, in observation rather than exact transition order. Open the order for its current authoritative status. Guest checkouts without a customer ID are excluded. No marketing, customer email, WhatsApp, SMS, native customer push, payment reminder or refund confirmation is sent. These require separate customer contact verification/consent and reliable payment facts. Customer updates are In-App only and refresh on visiting/reloading the inbox. There is no new customer Pusher channel.

## 2. Owner report snapshots

Business Admin → Notification Center → Notification Management → Notification Automation. Enable any of the new independent toggles: Owner: posted sales snapshot, Owner: low stock snapshot, Owner: posted expense snapshot. They are off by default and share the existing selected IANA timezone and daily run time. The Phase 6 calendar rules, no missed-day replay, revision lock and recipient/occurrence deduplication remain in effect. Daily sales and expense snapshots use the previous local calendar day's posted_at interval (not business date); stock is current at the time of collection. Run `php artisan notifications:automate` for a due occurrence, not repeatedly to force past notices.

- Sales: currently approved, posted and non-cancelled confirmed/returned order documents in the previous day; count and sum of stored order totals. Not net revenue, not adjusted by returns/refunds, not a cash collection or tax report. Does not count unposted online orders or legacy rows without posted_at.
- Inventory: count of current active approved tracked product/variant warehouse-stock records at or below 5 units, including zero or negative quantity. The threshold follows the existing low-stock convention. Only existing warehouse-stock rows; no stock row is invented. This is warehouse/variant-level, not unique products or the per-branch low-stock report total.
- Finance: approved and posted expense documents in the previous day; count and sum of stored expense amounts. Not P&L, balance sheet, cash flow or net profit. Central/unallocated/legacy branch records are not included. Monetary amounts are stored document values in the application's existing amount convention; no currency conversion is performed.

Only the business's active approved owner login with an active approved owner role, business-wide branch access, and current subscription/menu/child permission receives each summary. Counts include currently active approved accessible branches; these are business-wide snapshots, while the linked original reports remain branch-selected. The report scope is rechecked when reading existing summaries and before Pusher delivery. These reports use separate notice categories under the Owner reports filter. Event configuration keys are `automation.owner-sales`, `automation.owner-stock`, `automation.owner-finance`. In-App and optional Pusher invalidation only; no report content leaves the ERP via a paid channel, email or push. Existing rules, enabled settings, and authority Pusher gate still apply. No change to journal, payment, inventory or business-day processing. Existing 7-day subscription-expiry notifications from Phase 7 remain in place; this phase does not add a new billing or subscription notification engine.

## 3. Provider opt-out management

Phase 4's Twilio OTP and per-user consent remain required. Platform-wide, channel-specific suppression is now enforced at queue eligibility, consent enabling and just before sending. A shared phone number on another tenant is also blocked for that channel; different channels remain independent. No plaintext phone or message body is stored in suppression/receipt tables. The hash is HMAC using the application's existing app key. Do not rotate APP_KEY without a planned encrypted-contact and suppression migration. Suppression checks fail closed if the migration is missing or decryption fails. Opt-out does not affect In-App notifications or other channels, and does not prohibit the separate user-initiated OTP verification workflow. Provider acceptance before revocation cannot be recalled.

Manual suppression is available to trusted server operators, with the phone entered at a masked prompt (not as a CLI argument):

```powershell
php artisan notifications:phone-optout sms block
php artisan notifications:phone-optout whatsapp block
```

For provider-confirmed re-opt-in only, run the corresponding `release` command and confirm. Release does NOT restore the old ERP consent. The user must explicitly enable the channel again; the new consent must have a timestamp after release. If re-enabling in the same second is ineffective, repeat after a second. Phone contact and provider verification expiry checks still apply. Twilio synchronous opt-out rejection codes 21610 and 30630 also suppress the attempted channel. Asynchronous delivery status polling remains the Phase 6 behavior, not a complete provider opt-out event stream. Never release a suppression simply because the user logs in again, changes tenant or reverifies their number.

### Optional signed SMS STOP webhook

This is disabled by default; no public webhook is necessary for existing channels. For automatic SMS opt-out collection, use the official Twilio PHP SDK:

```powershell
composer require twilio/sdk
composer audit
```

Configure a real HTTPS endpoint on the root domain (not the business/admin subdomain) and the Twilio ACCOUNT Auth Token, distinct from the API key secret used for sends. Keep secrets outside Git/public directories. Example `.env`:

```dotenv
NOTIFICATION_TWILIO_OPTOUT_ENABLED=false
NOTIFICATION_TWILIO_OPTOUT_URL=https://your-root-domain/notifications/twilio/opt-out
TWILIO_AUTH_TOKEN=
```

Review Twilio's Advanced Opt-Out behavior and compatibility before enabling it: https://www.twilio.com/docs/messaging/tutorials/advanced-opt-out . It may require contacting support to disable it after enabling. If your SMS Messaging Service is eligible, configure its incoming message webhook for POST to the exact configured HTTPS URL. Configure the existing TWILIO_ACCOUNT_SID and TWILIO_SMS_MESSAGING_SERVICE_SID for that same account/service. Enable the environment switch only after deploying the SDK and migrating, then clear/rebuild config cache. The endpoint validates X-Twilio-Signature with the official RequestValidator, exact configured URL and original POST fields, then matches the configured AccountSid/MessagingServiceSid. Only validated `OptOutType=STOP` with a valid sender and MessageSid creates a suppression. Duplicate MessageSids are ignored. It returns empty TwiML; Twilio handles its own acknowledgement. START and HELP deliberately do not auto-release ERP consent. Manual release after verified provider re-opt-in is the supported path. No unauthenticated customer/tenant can suppress another recipient. Twilio security reference: https://www.twilio.com/docs/usage/security . Only this exact callback path is exempt from CSRF; no other CSRF behavior is changed. Do not reuse this route for WhatsApp unless separately implementing and testing its provider-specific inbound behavior. For WhatsApp, use manual suppression and synchronous provider rejection handling. If the provider doesn't supply STOP webhooks, manage opt-outs at provider and in ERP; the endpoint cannot recover missed historical STOPs. Monitor webhook failures and provider logs; do not log raw request bodies/auth tokens or phone hashes.

## 4. Validation and limitations

The supplied archive has no installed Composer vendor dependencies or running Laravel database. Packaging checks PHP syntax and source installer behavior. Feature tests are included, not executed here. In staging with isolated SQLite/MySQL test data, run:

```powershell
php artisan test --filter=AdvancedNotificationIntegrationTest
php artisan test --filter=EcommerceCustomerAccountTest
php artisan test --filter=BusinessNotificationSystemTest
php artisan test --filter=BusinessOperationalNotificationTest
php artisan test --filter=AuthorityNotificationTest
php artisan route:list --name=business.customer.notifications
php artisan route:list --name=notifications.twilio.opt-out
php artisan schedule:list
```

Check two customers in one tenant and in separate tenants. Create new online orders, post them, change delivery state, review return/cancellation requests, run the scanner twice and verify no duplicate, no cross-customer mark-read, and visibility removal after deletion/reassignment. Test all report toggles with an active owner, disabled module/menu and expired plan; check branch coverage and reconcile totals against deliberately posted source records for the same timezone interval. Test unauthorized report recipients and disabled authority Pusher; inspect business transaction tables to confirm no extra posting. Test real Twilio signed STOP, invalid signature, wrong account/service, duplicate webhook, STOP followed by START and explicit ERP re-consent. Test SMS and WhatsApp independently. Inspect migration, Blade compilation, permission behavior, and provider logs before enabling in production. Profile scanner queries and owner snapshot generation on large databases; current batch scans are bounded by event but still query source tables. Phase 9 is final production/security/performance verification, not proof of live functionality yet.
