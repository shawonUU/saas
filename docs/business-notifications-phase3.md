# Business Notifications — Phase 3: native mobile push

Baseline: the existing Phase 1 and Phase 2 notification source installers for `app(20261205-072235).zip`. This patch updates only the business-admin notification subsystem. Firebase Cloud Messaging (FCM) HTTP v1 adds a `mobile_push` target to the existing durable delivery queue. No changes to financial/stock posting, approvals, Pusher, Browser Push, or Email delivery policy. WhatsApp/SMS and event-specific preferences are intentionally separate future work. No native Android/iOS project is present in the recovered sources; the native client must be integrated separately using the bridge below.

## Install

Back up database and source. Stop all notification, queue and scheduler workers. Copy `install_business_notifications_phase3.php` next to `artisan`. On local/staging first:

```powershell
php install_business_notifications_phase3.php --check
php artisan down
php install_business_notifications_phase3.php --apply
composer dump-autoload
php artisan optimize:clear
php artisan migrate
php artisan audit:sync-triggers
php artisan approval:verify-triggers
php artisan view:cache
php artisan notifications:status
php install_business_notifications_phase3.php --check
php artisan up
```

Stop at any error; do not bypass hash conflicts. Source backups are in `storage/app/notification-patch-backups`; database backups are your responsibility. The installer does not modify `.env`, install packages or execute migrations. Existing Phase 1 and 2 migrations must already have run. Restart the same `php artisan notifications:dispatch --watch` worker after configuring FCM. In-App and other channels remain functional when Mobile Push is disabled.

## Firebase configuration

1. Create/use a Firebase project for the business-admin mobile app; add the Android package and iOS bundle identifiers actually used by your app. Enable the Firebase Cloud Messaging API (HTTP v1). Use a dedicated server service account with permission to send FCM messages, not an unrestricted personal credential. For iOS configure the APNs key and required Apple Push entitlements in Firebase and the native app.
2. Store the server's service-account JSON privately outside the web root and Git repository. On a local Windows machine, an example private location is `C:/private-erp/firebase-service-account.json`. Restrict read access to the worker. This JSON is NOT `google-services.json` or `GoogleService-Info.plist` (the client configuration files). Do not include the service-account JSON in a mobile app, front-end bundle, screenshot, chat or commit.
3. Set actual values in `.env`, using forward slashes on Windows:

```dotenv
NOTIFICATION_MOBILE_PUSH_ENABLED=true
FCM_PROJECT_ID=your-firebase-project-id
GOOGLE_APPLICATION_CREDENTIALS="C:/private-erp/firebase-service-account.json"
```

4. PHP must have OpenSSL and HTTPS network access to `oauth2.googleapis.com` and `fcm.googleapis.com`. No new Composer package is required. The adapter signs the service-account JWT and obtains a short-lived OAuth access token; the worker caches it in process memory. Configure trusted HTTPS for your business-admin domains. Do not enable TLS bypasses. If using a reverse proxy, configure Laravel trusted proxies correctly. Run `php artisan optimize:clear` and restart the worker.
5. `php artisan notifications:status` checks migration and local configuration, not live authentication, APNs setup or delivery. Check a real Android/iOS device to verify.

References: https://firebase.google.com/docs/cloud-messaging/send/v1-api and https://firebase.google.com/docs/cloud-messaging/error-codes .

## Native app integration contract (not a compiled app)

The backend serves the existing `business_admin` session-authenticated portal. Each device token is registered by the current signed-in business user with explicit consent, on trusted HTTPS. The app must use the same session and CSRF context as the portal (e.g. inside the trusted business-admin WebView). Do not invent a public unauthenticated push registration endpoint or transfer session cookies to a different origin. For a separate token-authenticated REST app, adapt the authenticated API and security model in a future patch; do not disable CSRF to make this work.

New POST routes under the existing `/settings/business/notifications/mobile` prefix:

- `/register`: JSON `{ "token": "FCM_TOKEN", "platform": "android", "consent": true }` (platform `android` or `ios`; requires explicit opt-in and OS permission).
- `/refresh`: JSON `{ "token": "FCM_TOKEN" }`; `{ "ok": false }` means the app must display disabled/expired and request explicit enable again. It never re-enables a revoked or expired device.
- `/revoke`: JSON `{ "token": "FCM_TOKEN" }`; revokes only the current account/session token.
- `/revoke-all`: authenticated, CSRF-protected personal action; disables every current account device. The notification center exposes this action.

The included `public/js/business-mobile-notifications.js` is loaded by the business-admin layout. From the authenticated HTTPS page, the trusted native app can invoke these methods with a real FCM registration token (not a Firebase server key):

```js
await window.erpMobileNotifications.enable(fcmToken, platform); // explicit user action only
const result = await window.erpMobileNotifications.refresh(fcmToken); // foreground/periodic refresh
await window.erpMobileNotifications.disable(fcmToken); // opt-out, before logout
window.erpMobileNotifications.notificationReceived(); // refetch in-app notifications
```

If using Capacitor, one compatible option is `@capacitor-firebase/messaging` (select the version matching your existing Capacitor major). Configure the native Firebase SDK and follow the plugin's Android/iOS installation guide: https://capawesome.io/docs/plugins/firebase/cloud-messaging/ . Unlike an APNs token, an FCM registration token from Firebase Messaging works for the HTTP v1 endpoint on either platform. In a bundled native client use `FirebaseMessaging.requestPermissions()`, check `receive === 'granted'`, then `FirebaseMessaging.getToken()`. Pass the resulting token through your trusted native-to-portal bridge or same-origin session-authenticated request. Do not assume a remote WebView automatically exposes the bundled plugin. There is no native project in this patch to modify or build.

Native UI requirements: offer a user-controlled enable and disable button; update UI only after server success. Check OS permission on resume; on denial revoke the registration. On `tokenReceived` (rotation), revoke the old token if known and prompt to enable the new token. On account switching or logout, revoke server registration and delete the SDK token; on 409, delete the old token and obtain a new one. Do not automatically re-enable a device when a refresh returns false. On `notificationReceived` refresh the notification bell; on user tap open the current authenticated portal notification center (`/settings/business/notifications`) after verifying the active account. Do not trust external URLs or arbitrary payloads. Keep tokens out of logs, crash reporting, DOM and localStorage.

## Delivery & privacy

- Only approved/authorized recipients already selected by Phases 1/2 get mobile alerts: approval events and high-priority operational events (new online order, low stock, business/branch day closing). Routine posted operations continue to use In-App and Pusher. No bulk delivery or customer messaging is introduced.
- The existing worker rechecks the recipient, tenant, plan/menu/branch visibility, unread status and recent/current event before sending. Mobile device token is encrypted at rest, uniquely hashed across accounts, limited to 10 active devices per account, and bound to a login session. Device registration expires after the configured `SESSION_LIFETIME` without authenticated refresh. This deliberately limits background notifications after an abandoned session; normal logout/account switch revokes linked devices. Device expiration does not change the actual Laravel session. A native long-lived authentication design is outside this patch.
- FCM sends generic content only. It does not receive ERP document data, customer contact, tenant URL, amounts or staff details. Notification delivery cannot roll back stock, finance or approvals. An already-accepted message may arrive after opt-out/logout. In-app history remains available even if FCM is unavailable.
- An FCM-specific `UNREGISTERED` response revokes the device. Other errors use the existing `uncertain` outcome; no blind automatic retry of mobile sends (including explicit provider rejections). `accepted` means the provider accepted the request, not that the phone displayed it. No public arbitrary send/test endpoint. The audit trigger exclusion avoids recording encrypted device tokens and ephemeral registration state; also redact HTTP request/response bodies from any external APM/debug logger. Keep `APP_DEBUG=false` in production.

## Verify

Use an isolated test database, never live business data:

```powershell
php artisan test --filter=BusinessNotificationSystemTest
php artisan test --filter=BusinessOperationalNotificationTest
```

Register two mobile devices for one approver. Submit a purchase document and verify a single in-app notice with two mobile delivery rows; repeat import and verify no duplicates. Check that a different account cannot use the same token. Revoke access before dispatch and verify no external delivery. Test no permission, logout, all-device disable, app foreground/background, expired session, invalid token, token rotation and Firebase/APNs failures. Confirm Browser Push, Pusher and Email still work. Run `php artisan notifications:status` for delivery counts without credentials. Inspect a device for actual delivery; if using iOS, verify APNs setup too.

This installer was assembled from the exact Phase 1/2 installer payloads, not from a running copy of the user's repository. PHP/JS syntax and source installer preflight/apply can be checked on a reconstructed baseline. Full Laravel runtime, database migration, feature tests, actual Firebase connectivity, and native app builds require the user's local/staging project and credentials.
