# Inventory receiving ও Subscription billing — installation এবং ব্যবহার

প্রস্তুতির তারিখ: ১৫ ডিসেম্বর ২০২৬। এই update বর্তমান Sales / Delivery / Returns এবং Sales Order Print update-সহ source-এর ওপর তৈরি। এটি Laravel project-এর source patch; production server বা live merchant account-এ এই কাজের অংশ হিসেবে install/payment করা হয়নি।

## ১. কী পরিবর্তন হয়েছে

### Inventory

| Menu | কাজ |
|---|---|
| Stock In | PO ছাড়া সরাসরি product, quantity ও rate দিয়ে stock entry; নির্ধারিত accounting source অনুযায়ী posting। |
| PO Receive | Approved purchase order থেকে পুরো বা আংশিক receipt; received, pending এবং available quantity দেখা। |
| Stock | Stock Report, Stock Ledger, Low Stock আগের মতো থাকবে। |
| Stock Movements | Transfer, adjustment, count, consumption, wastage-এর existing menu থাকবে। |

Stock In এবং PO Receive আলাদা entry path। Purchase Order তৈরি/অনুমোদন Purchase module-এই হবে। পুরোনো receiving endpoint-এর approval বা pending quantity check এড়িয়ে নতুন পথে posting করা যাবে না।

### Business Admin

`Settings → Subscription` থেকে business-এর category অনুযায়ী active plan, বর্তমান subscription, মেয়াদ এবং payment history দেখা যাবে। অনুমোদিত admin plan নির্বাচন করে authority-এর configured payment method দিয়ে payment করতে পারবেন।

### Authority

`Businesses → Subscriptions`-এ Plans এবং Assignments-এর সঙ্গে যোগ হয়েছে:

- **Payment Methods** — manual transfer/deposit এবং SSLCommerz merchant configuration।
- **Subscription Payments** — payment list, detail, proof, manual payment entry, approve/reject এবং gateway verification।

Authority merchant/bank account-ই subscription payment গ্রহণ করবে। Tenant-এর ecommerce SSLCommerz credentials, customer orders, sales payments বা tenant accounting journal এই platform billing-এর জন্য ব্যবহার হয় না।

## ২. Stock In-এর accounting

| Receipt source | Stock | Debit | Credit |
|---|---|---|---|
| Opening balance | Quantity × rate অনুযায়ী বৃদ্ধি | Inventory | Opening Equity |
| Owner contribution | Quantity × rate অনুযায়ী বৃদ্ধি | Inventory | Owner Capital |
| Free receipt | Quantity বাড়ে, cost শূন্য | Monetary journal নেই | Monetary journal নেই |

Form-এ source অনুযায়ী accounting explanation আছে। Accounts-এর existing mapping ব্যবহার হয়; account ID hardcode করা হয়নি। Supplier-এর purchase এবং payment-এর existing Purchase Receiving / Vendor Payments flow বজায় আছে। Stock In-এ কোনো অজানা cash/bank/supplier offset ধরে journal তৈরি করা হয় না।

Receipt pending থাকলে stock বা monetary journal post হয় না। Applicable workflow না থাকলে existing guarded posting path কাজ করে; workflow থাকলে final approval-এর পরে posting হয়। Current branch, warehouse, saved source location এবং business day-এর নিয়ম বজায় থাকে।

## ৩. Partial PO Receive

১. Purchase module থেকে PO তৈরি ও approve করুন।
২. `Inventory → PO Receive` খুলুন। Open, partial এবং completed PO filter করা যায়।
৩. PO খুললে প্রতিটি item-এর Ordered, Received, Pending, Available, Rate এবং Receive Now quantity দেখা যাবে।
৪. যতটুকু এসেছে ততটুকু quantity দিন। Rate saved PO থেকে নেওয়া হয়।
৫. Receipt submit করুন। Approval থাকলে pending হবে; না থাকলে valid open-day/location-এর মধ্যে post হবে।
৬. বাকি delivery এলে একই PO আবার receive করুন।

উদাহরণ: PO quantity ১০০; posted receive ৩০; আরেকটি pending receipt ২০ হলে এখন সর্বোচ্চ ৫০ receive করা যাবে। Pending ২০ reject হলে সেই quantity আবার available হবে। শেষ approval-এর সময়ও remaining quantity পুনরায় যাচাই হয়।

PO receipt posting-এ Inventory debit এবং Supplier Payable credit হয়। Payment পরে `Vendor Payments` দিয়ে হবে। New PO Receive endpoint-এ supplier payment input পাঠালে তা reject হবে। Receipt submit retry হলে একই request key দিয়ে দ্বিতীয়বার stock/journal তৈরি হবে না।

## ৪. Approval configuration

Existing Approval Workflows screen-এ scope নির্বাচন করুন:

- `Inventory → Stock In` — action `inventory.stock-in.post`।
- `Inventory → PO Receive` — action `inventory.po-receive.post`।

Existing sequential approval engine, named approvers, branch permission এবং history পুনর্ব্যবহার করা হয়েছে। Pending quantity posting নয়; এটি অতিরিক্ত receipt আটকানোর reservation। Rejection reserve release করে।

Native ENUM-এর সঙ্গে মিলিয়ে partial PO receipt এখন canonical `partially_received` status লেখে; পুরোনো `partial` value থাকলে reader তা বুঝতে পারে। Rejected/Cancelled approval-এর execution state canonical `blocked` হয় এবং `executed_at` শূন্য থাকে, ফলে প্রত্যাখ্যান ও reservation release বাস্তব database-এ rollback হয় না।

পুরোনো `Purchase → Receiving` policy PO-backed receipt-এর জন্য নতুন screen-এও কার্যকর হয়। নতুন PO Receive policy থাকলে পুরোনো PO receive path-ও সেটি মানবে। দুই scope-এ আলাদা overlapping workflow থাকলে system submit আটকে স্পষ্ট message দেখাবে; একটি applicable policy রাখুন। PO ছাড়া পুরোনো direct Purchase Receiving-এর নিয়ম আলাদা থাকবে।

Business-এর Subscription checkout/gateway request tenant stock/accounts approval-এর deferred HTTP replay-এ যায় না। এগুলো authority payment verification দ্বারা নিয়ন্ত্রিত। এতে approval replay থেকে payment initiation duplicate হওয়ার পথ বন্ধ থাকে।

## ৫. Subscription-এর আচরণ

### Payment পদ্ধতি

- **Manual:** authority bank/MFS/deposit instructions দেখে payment করে reference এবং optional proof জমা দিন। Authority যাচাই করে approve করার আগে plan active হবে না। Duplicate reference আবার ব্যবহার করা যায় না।
- **SSLCommerz:** authority-এর নিজের merchant Store ID ও Store Password configure করুন। Checkout gateway-তে হবে; callback body-তে `success` লিখলেই plan active হবে না। Server-side validation-এ transaction, amount, currency, validation ID ও risk মিলতে হবে।
- **Free plan:** price শূন্য হলে eligible admin-এর explicit selection-এ activate হয়; payment method লাগে না। Basic plan-এর আগের non-expiring আচরণ বজায় থাকে।

Gateway risk/revoked plan/business eligibility-র কারণে verified payment review-তে থাকতে পারে। Risk review accept করতে authority-এর পৃথক permission, explicit confirmation এবং reason লাগে। Unverified pending gateway payment শুধু manual approve করে active করা যায় না। IPN না এলে authorized authority user `Verify with gateway` দিয়ে provider record পুনরায় যাচাই করতে পারবেন।

`Paid and activated` যাচাই/নিশ্চিত করা payment এবং plan activation বোঝায়। Gateway net amount/fee-এর পরে bank settlement সম্পন্ন হয়েছে—এমন দাবি করা হয় না। Authority bank reconciliation/refund automation এই update-এর অংশ নয়।

### Renewal এবং plan change

- একই active paid plan renew করলে বর্তমান expiry-এর সঙ্গে নতুন billing term যোগ হয়। অবশিষ্ট paid সময় নষ্ট হয় না।
- মেয়াদ শেষ হলে নতুন term confirmation-এর সময় থেকে শুরু হয়।
- অন্য plan নিলে confirmation-এর সময় থেকে নতুন plan কার্যকর হয়; পুরোনো active assignment বন্ধ হয়।
- Prorated credit, automatic recurring charge এবং auto-renew payment নেই। Checkout-এর আগে এই terms দেখা যায়।
- Payment তৈরি হওয়ার সময় plan price, currency, billing term এবং merchant method details snapshot হয়; পরে method/plan edit করলে pending payment-এর original amount বা receipt description বদলায় না।
- `APP_ENV=production`-এ SSLCommerz sandbox payment দিয়ে real subscription activate করা যাবে না। Local/testing-এ sandbox verification ব্যবহার করা যায়।
- Existing database-এর timestamp সীমার কারণে অস্বাভাবিক দীর্ঘ term-এর expiry ২০৩৭ পার হলে MySQL-এ activation আটকে review করতে হবে; সাধারণ মাসিক/বার্ষিক term-এর ব্যবহার unaffected।

## ৬. Access, private proof এবং audit

Business owner অথবা explicit billing permission পাওয়া, business-wide access-সহ active approved admin এই menu ব্যবহার করতে পারবেন। `View` এবং `Create` আলাদা। Create permission checkout/gateway initiation-এর জন্য দরকার।

Expired subscription হলেও eligible billing admin শুধু billing menu দিয়ে renew করতে পারবেন। এতে sales, inventory বা অন্যান্য expired operational access খুলবে না। Inactive business/category/role, explicit module/menu denial এবং cross-business record access বন্ধ থাকবে। Targeted seeder ordinary staff-কে billing permission নিজে থেকে দেয় না।

Authority access-এর জন্য child menu permission-এর সঙ্গে প্রয়োজনীয় extra permission দিন:

| Extra permission | ব্যবহার |
|---|---|
| `subscription.payment-method.manage` | Authority payment method/merchant credential configuration |
| `subscription.payment.manage` | Payment record, verification, approve/reject ও reviewed payment decision |

Existing system Admin-এর নতুন entries additive registration পায়; অন্য authority users/roles promote হয় না। Existing explicit deny/inactive/deleted grant বজায় থাকে। Super admin-এর existing access model অপরিবর্তিত।

Payment proof private storage-এ থাকে। Public storage URL দিয়ে পাওয়া যায় না; scoped business/authority route দিয়ে download হয়। Upload type ও size server-side validate হয়। Merchant credentials encrypted ও model serialization থেকে hidden। Validation failure-এ credentials session-এর old input হিসেবে flash হয় না।

New payment tables existing SQL audit system-এর অন্তর্ভুক্ত। Credential/session/hash, checkout gateway URL এবং private proof path audit JSON থেকে বাদ যায়। Subscription receipt audit date tenant-এর open operating day থেকে নেওয়া হয় না; platform receipt date ব্যবহার হয়।

Inventory stock/journal/PO receiving reports existing posted facts থেকেই চলে। Pending receipts ledger total বাড়ায় না। Existing approval notification এবং subscription expiry notice infrastructure বজায় থাকে; এই update নতুন external email/SMS/WhatsApp provider call যোগ করে না।

## ৭. Install করার ধাপ

### প্রয়োজনীয় base

এই patch-এর base হলো এই session-এর `sales_delivery_workflow_patch.php` ও `sales_order_print_patch.php` update-সহ source। আগে সেগুলো install না হয়ে থাকলে ক্রমানুসারে apply করুন। আপনার হাতে আরও নতুন/custom source থাকলে dry-run-এর conflict list অনুযায়ী merge করুন; local edit force overwrite করবেন না।

PHP/Laravel-এর existing project dependencies ব্যবহার হয়েছে; নতুন Composer বা npm dependency লাগবে না। Source zip-এ changed/new files, manifest ও verification summary থাকবে। `.env`, live credentials, production database বা `vendor` package রাখা হয়নি।

### Backup এবং source patch

Source ও database আলাদা করে backup নিন। PHP patch file Laravel project root-এ রেখে terminal খুলুন:

```bash
php inventory_subscription_patch.php --dry-run
php inventory_subscription_patch.php --apply
php inventory_subscription_patch.php --verify
```

অন্য directory থেকে চালালে:

```bash
php inventory_subscription_patch.php --dry-run --root="C:\laragon\www\my-project"
```

Default mode dry-run। Installer আগে সব source hash, path এবং collision যাচাই করে। Conflict থাকলে source লেখার আগে থামে। Original source backup হয় `storage/app/private/inventory_subscription_patch_backups/`-এ। Apply আবার চালালে identical installed files দ্বিতীয়বার পরিবর্তন করে না। Installer নিজে Artisan/database command চালায় না।

### Database এবং targeted registration

নিচের command নির্বাচিত Laravel project root-এ চালান:

```bash
php artisan optimize:clear
php artisan migrate --path=database/migrations/2026_12_15_000010_create_authority_payment_methods_table.php --force
php artisan migrate --path=database/migrations/2026_12_15_000011_create_subscription_payments_table.php --force
php artisan db:seed --class=InventorySubscriptionNavigationSeeder --force
php artisan audit:sync-triggers
php artisan approval:sync-triggers
php artisan audit:verify-triggers
php artisan approval:verify-triggers
php artisan audit:diagnose
php artisan approval:coverage --strict
php artisan statuses:inspect
php artisan view:cache
```

দুটি new table: `authority_payment_methods` এবং `subscription_payments`। New status/type/cycle/actor fields ENUM। Inventory receipt-এর জন্য নতুন table লাগেনি। Live upgrade-এ `ModuleMenuSeeder`, `AuthorityAdminSeeder`, `migrate:fresh` বা `db:wipe` চালাবেন না। Fresh install-এর baseline seeders-ও update করা আছে; existing install-এর জন্য শুধু targeted seeder প্রয়োজন।

`bootstrap/app.php`-এ gateway callback-এর exact CSRF exception এবং sensitive old-input exclusion আছে। Installer কেবল এই নির্দিষ্ট bootstrap file-টি বদলায়; cache বা `.env` নয়।

### Merchant setup

১. Authority panel-এর Payment Methods-এ manual method বা SSLCommerz method তৈরি করুন।
২. SSLCommerz-এর ক্ষেত্রে আপনার authority merchant-এর প্রকৃত Store ID/Store Password দিন এবং environment মিলিয়ে mode নির্বাচন করুন।
৩. Merchant callback route হবে authority host-এ `/subscription/payments/sslcommerz/callback`। IPN একই route-এর notification query ব্যবহার করে। Public HTTPS reachability এবং merchant configuration নিশ্চিত করুন।
৪. Business category অনুযায়ী plan price/currency/term এবং allowed modules আগের Plans screen থেকে configure করুন। SSLCommerz integration এই update-এ BDT payment গ্রহণ করে।
৫. Delegated authority reviewer এবং business billing admin-এর প্রয়োজনীয় menu/extra/create permission দিন।

Production merchant credentials পাওয়া যায়নি এবং কোনো live payment চালানো হয়নি। Provider tests fake responses দিয়ে করা হয়েছে। Live enable করার আগে নিজের merchant-এর অনুমোদিত test transaction দিয়ে initiation, IPN/validation এবং visible activation যাচাই করুন। Sandbox-কে production activation-এর shortcut হিসেবে ব্যবহার করবেন না।

## ৮. Verification

সব পরীক্ষা আলাদা safe runtime/database-এ হয়েছে। Production `.env` পড়া বা পরিবর্তন করা হয়নি। PHP 8.4.28 / Laravel 13.42.0 runtime এবং native MariaDB 11.8.9 ব্যবহার হয়েছে।

| যাচাই | ফলাফল |
|---|---|
| Automated tests | সর্বশেষ combined run ও focused rerun-এর unique **৯৪টি test / ১,১৭৩টি assertion pass**; একই test দুবার গোনা হয়নি। |
| UI/browser | **২০টি বাস্তব HTTP page × ৫ viewport/theme mode, ৮৪৫টি check pass**; final PO correction-এর পর আরও **৫টি inventory page-এ ২১০টি focused check pass**। |
| Routes | **৪৭১টি route**, duplicate name বা domain/method/path নেই। |
| Source PHP | **৫২টি changed/new PHP file** syntax check pass। |
| Installer | **৬টি actual-package check** এবং **৩৮টি safety fixture check pass**—dry-run, apply, verify, repeat apply, source backup, local-edit conflict, collision, unsafe path এবং failed-write recovery-সহ। |
| Blade | **৩৬৩টি compiled view**, PHP syntax error নেই। |
| Native migration | Preserved pre-update fixture-এ **১৭০ → ১৭২ migrations**; repeat run **১৭২ → ১৭২**, duplicate schema/seed নয়। |
| Native audit | **১৩০টি auditable table**, missing/mismatched trigger বা column **০**। New দুই table-এর INSERT/UPDATE/DELETE capture হয়েছে। |
| Approval coverage | **১৩৯টি covered write, unmapped ০**। ১১৫টি document-registered এবং ২৪টি mapped legacy write আলাদা report হয়। |
| Status/ENUM | **৪৭টি mapped status column**-এ internal non-enum বা issue **০**; new billing fields-এ **৮টি invalid ENUM value** বাস্তব database reject করেছে। |
| Inventory/accounts | Direct Stock In, partial PO receipt, pending reservation, final approval, rejection release এবং duplicate posting prevention pass; inventory debit ও সংশ্লিষ্ট credits মিলে balanced journal হয়েছে। |
| Subscription | Manual verification, encrypted credentials, same-plan renewal, plan change, amount/currency mismatch, forged/repeated callback, risk review, missed callback recovery, private proof, production sandbox prevention pass। |
| Data preservation | Existing posted receipt, stock, journal, custom plan price, workflow এবং explicit denial-এর fingerprint অপরিবর্তিত; targeted seeder পুনরায় চালিয়েও denial বদলায়নি। |
| Isolation | Native transactional probe rollback হয়েছে; private server বন্ধ করা হয়েছে; external payment request **০**। |

মূল combined suite-এর একটি Bangla redirect assertion-এ test client session cookie carry করছিল না। Test fixture সংশোধনের পর সংশ্লিষ্ট সব inventory suite এবং HTTP case pass করেছে; production session middleware বদলানো হয়নি। Consolidated report প্রতিটি test-এর সর্বশেষ result রাখে।

Native database পরীক্ষায় পাওয়া `partial`/`partially_received` এবং `not_applicable`/`blocked` mismatch source-এ সংশোধিত হয়েছে; এগুলো শুধু SQLite syntax test দিয়ে ধরা সম্ভব হয়নি।

ZIP-এর `docs/verification/`-এ machine-readable automated test, UI এবং native database summary রয়েছে। Live SSLCommerz merchant/settlement, physical production deployment এবং বাস্তব user load পরীক্ষা করা হয়নি।

### Approval coverage report-এর অর্থ

Login, logout ও password-reset-এর চারটি নির্দিষ্ট auth write operational approval document নয়। পুরোনো Quotation-এর দুইটি guarded write শুধু global Sales/Quotations feature অনুপস্থিত বা inactive হলে `DISABLED` হিসেবে দেখায় এবং controller সেগুলো প্রত্যাখ্যান করে। Existing custom installation-এ Quotation চালু থাকলে normal scope scan চলবে; Sales approval থাকলে legacy conversion-এর আগের refusal বজায় থাকবে। Unknown route বা custom handler-এর coverage failure আড়াল করা হয়নি। `--strict` route scope coverage যাচাই করে; এটি পুরো project-এর প্রতিটি legacy write-কে document service-এ migrate করা হয়েছে—এমন দাবি নয়।

## ৯. Rollback

Source backup manifest অনুযায়ী modified original files restore করুন এবং এই package-এর newly added files প্রয়োজনমতো সরান। Application caches clear করুন। নতুন billing table-এ real payment data থাকলে শুধু migration rollback করে সেগুলো drop করবেন না। Schema/source rollback-এর জন্য matching database backup অথবা data-preserving reviewed rollback দরকার।

এই কাজের source-এ `AGENTS.md`-এ উল্লেখিত `docs/SAAS_FEATURE_DEVELOPMENT_GUIDELINE.md` পাওয়া যায়নি। Existing AGENTS instructions, বাস্তব source, schema এবং isolated runtime checks অনুসরণ করা হয়েছে।
