# Sales → Kitchen → Delivery → Return: ব্যবহার ও ইনস্টল নির্দেশনা

প্রস্তুতির তারিখ: ১৫ ডিসেম্বর ২০২৬। ভিত্তি: এই কথোপকথনে দেওয়া `app(20261215-055131).zip`। এটি ওই source version-এর জন্য প্রস্তুত update; live server-এ install করা হয়নি।

## ১. সরবরাহ করা ফাইল

| ফাইল | কাজ |
|---|---|
| `sales_delivery_workflow_patch.php` | এক ফাইলে সম্পূর্ণ source patch। আগে checksum যাচাই করে; `--apply` দিলে source backup রেখে পরিবর্তন করে। |
| `sales_delivery_workflow_sources.zip` | পরিবর্তিত ও নতুন প্রতিটি ফাইলের সম্পূর্ণ source, মূল project-এর folder structure অনুযায়ী; সঙ্গে manifest ও যাচাইয়ের রিপোর্ট। |
| `sales_delivery_workflow_README_BN.md` | এই ব্যবহার, installation এবং verification নির্দেশনা। |

PHP patch এবং ZIP একই পরিবর্তন বহন করে। দুটো আলাদাভাবে install করতে হবে না। ZIP সম্পূর্ণ নতুন Laravel installation নয়; বিদ্যমান project-এর জন্য পরিবর্তিত source। `.env`, customer data, database dump, `vendor` বা পরীক্ষার runtime সরবরাহের মধ্যে নেই। Composer/package lock পরিবর্তন করা হয়নি; feature-এর জন্য নতুন package লাগবে না।

## ২. Channel ও menu

### Order source

`orders.channel` এখন native database ENUM: **`online`, `admin`**। নতুন order-এ অন্য value গ্রহণ করা হবে না।

| পুরোনো channel | নতুন channel | সংরক্ষিত order type |
|---|---|---|
| `online` | `online` | `standard` |
| `admin` | `admin` | `standard` |
| `pos` | `admin` | `retail_pos` |
| `restaurant` | `admin` | `restaurant` |

POS/restaurant-এর প্রয়োজনীয় পরিচয় আলাদা `order_type` ENUM-এ থাকে। ফলে channel মাত্র দুইটি রেখেও recipe, kitchen, restaurant report এবং POS permission কাজ করে। পুরোনো approval snapshot/hash পুনরায় লেখা হয় না। Soft-deleted পুরোনো order-ও migration-এর mapping-এর মধ্যে থাকে। পরিচিত তালিকার বাইরে পুরোনো value পাওয়া গেলে migration schema পরিবর্তনের আগেই থামে এবং কোন column/value ঠিক করতে হবে জানায়।

### Sales

1. **Create Order** — customer/recipient, product, quantity, delivery address, charge ও payment দিয়ে order তৈরি।
2. **All Orders** — online/admin সব অনুমোদিত order; source, order/payment/delivery state, date ও kitchen filter।
3. **Online Orders** — শুধু `channel=online`; filter বদলে admin order দেখা যাবে না।
4. বিদ্যমান POS, Restaurant POS, Sales Returns, Discounts, Reports ও Settings সংশ্লিষ্ট category/plan অনুযায়ী থাকে।

### Delivery & Logistics

| Menu | কাজ |
|---|---|
| Deliveries → Delivery Workspace | প্রস্তুত order, packing, courier/rider assignment, dispatch, delivery outcome, retry ও history |
| Courier → Courier Bookings | উপলব্ধ provider booking, consignment/tracking, provider status refresh |
| Cash on Delivery → COD Collections | বাস্তবে পাওয়া টাকা existing Finance collection হিসেবে রেকর্ড |
| Reports → Delivery Report | state, amount, paid/credit/due, attempts ও delivery timestamp |

অকার্যকর seeded delivery/courier/settings/report placeholder সরানো হয়েছে। পুরোনো database-এ তাদের historical ID/grant মুছে না দিয়ে inactive করা হয়। কার্যকর menu, existing approval scope এবং custom permission বজায় থাকে। নতুন Sales menu বিদ্যমান Orders access থেকে প্রয়োজনীয় permission পায়; আগে থেকে থাকা deny/disabled access overwrite হয় না। একই কাজের পুরোনো Ecommerce link প্রয়োজন অনুযায়ী sidebar থেকে আড়াল হলেও পুরোনো route ও authorization key রাখা হয়েছে।

## ৩. দৈনন্দিন order flow

### Order তৈরি ও kitchen

Create Order-এ fulfilment হিসেবে Delivery, Counter অথবা Takeaway নির্বাচন করা যায়। Delivery-এর জন্য recipient name, phone ও address প্রয়োজন। Registered customer বাছাই করলেও আলাদা recipient দেওয়া যায়। Product dropdown-এর ভেতরেই search, quantity/amount preview এবং barcode/SKU entry আছে; server save করার সময় price, discount, stock ও tax আবার যাচাই করে।

Approval workflow থাকলে প্রথমে order pending থাকে। Final approval/posting-এর আগে নতুন সাধারণ admin/online order-এর preparation ও delivery action চালু হয় না। No-workflow configuration বিদ্যমান guarded posting path ব্যবহার করে।

Kitchen-enabled business-এ **Send KOT** দিলে order Kitchen Display-তে আসে। KOT বারবার পাঠালে duplicate sale, stock deduction বা journal হয় না। Kitchen preparing/ready update করলে Sales details-এ সেই অবস্থা দেখা যায়। Kitchen menu entitlement না থাকা retail business-এ অপ্রয়োজনীয় KOT action দেখানো হয় না।

বিদ্যমান Restaurant POS-এর draft → KOT → bill/payment flow বজায় থাকে। পুরোনো restaurant bill ও নতুন approval-managed document আলাদা নিয়মে যাচাই হয়; নতুন online/admin order-এর approval gate এতে শিথিল হয় না।

### Delivery handoff

Sales details থেকে **Ready for Delivery** করলে order Delivery & Logistics-এর queue-তে আসে। Order approved/posted এবং প্রয়োজনীয় kitchen preparation সম্পূর্ণ হতে হবে। Recipient name, phone ও address dispatch-এর আগে সম্পূর্ণ করতে হবে। শুধু sale তৈরি করলেই logistics queue ভরে যাবে না।

| বর্তমান অবস্থা | পরবর্তী কাজ |
|---|---|
| `pending` | Sales-এ প্রস্তুতি; Ready for Delivery দিয়ে queue-তে পাঠানো |
| `ready` | তথ্য যাচাই, packing, courier/rider নির্ধারণ |
| `packed` | carrier/tracking বা own rider তথ্য নিশ্চিত করে dispatch |
| `shipped` | delivery successful অথবা failed outcome রেকর্ড |
| `delivered` | delivered timestamp; প্রয়োজন হলে COD আদায়/return |
| `failed` | কারণসহ retry-এর জন্য ready করা অথবা parcel ফেরত গ্রহণ |
| `returned` | store-এ ফেরত আসা parcel; অনুমোদিত stock return/credit আলাদাভাবে করা |

UI-তে `shipped`-কে Dispatched এবং `returned`-কে Returned to store হিসেবে বোঝানো হয়েছে। অসম্ভব stage jump, stale version বা pending conflicting instruction প্রত্যাখ্যান হয়। প্রতিবার HTTP delivery update-এ displayed version আবশ্যক; পুরোনো form দিয়ে নতুন তথ্য overwrite করা যায় না। Dispatch হয়ে গেলে recipient পরিবর্তন আটকে যায়। Outcome reason, timestamps, attempt count এবং change history থাকে।

### Courier ও own rider

Ready/Packed order courier booking-এর উপযুক্ত। Own rider-এর ক্ষেত্রে name/phone দিতে হয়। Packing slip-এ order, recipient, products ও delivery information পাওয়া যায়। Provider-এর status এবং application-এর delivery outcome আলাদা থাকে: API booking সফল হওয়া মানেই parcel dispatched বা টাকা received নয়।

Existing Pathao/REDX configuration ব্যবহার করা হয়। Live credentials, merchant store/address setup এবং provider approval বিদ্যমান থাকতে হবে। বর্তমান integration-এর pickup configuration primary branch-ভিত্তিক; অন্য branch-এ manual booking/own rider ব্যবহার করুন। কোনো applicable courier/delivery approval policy থাকলে merchant portal-এ booking করে অনুমোদিত tracking-update flow ব্যবহার করতে হয়; external booking deferred HTTP replay দিয়ে করা হয় না।

এক order/provider-এর পুরোনো unique booking reservation বজায় আছে। Returned/cancelled shipment-এর পর একই provider-এ দ্বিতীয় automatic API booking এই update-এ নেই। আগের courier outcome resolve করে manual নতুন consignment বা own rider দিয়ে retry করা যায়। Retry-তে পুরোনো tracking স্বয়ংক্রিয়ভাবে নতুন shipment-এর tracking হিসেবে ব্যবহার হয় না। Uncertain API result-এর ক্ষেত্রে অন্ধভাবে আবার booking পাঠানো হয় না।

## ৪. COD, return ও refund-এর হিসাব

### COD

**Delivered করা এবং টাকা আদায় রেকর্ড করা আলাদা কাজ।** COD Collections-এ amount, Cash/Bank এবং receipt/settlement reference দিয়ে বাস্তবে পাওয়া টাকা রেকর্ড করতে হবে। Partial receipt ও বাকি due দেখা যায়। Applicable Finance approval থাকলে final posting পর্যন্ত `paid` বাড়ে না। একই request আবার submit হলে duplicate collection হয় না; due-এর বেশি নেওয়া যায় না।

Courier fee আলাদা expense; net settlement-কে order-এর full payment বানিয়ে দেওয়া হয়নি। COD entry করতে COD Collections-এর Create access এবং Finance → Receivables → Collections-এর Create access দুটোই প্রয়োজন।

### Sales return

Customer নিজের delivered online order-এর eligible quantity return request করতে পারে। Request দিলেই stock বা credit বাড়ে না। Pending customer request ও pending admin return quantity reserve করে; একই quantity একাধিক return-এ ব্যবহার করা যায় না। Customer অন্য customer/business-এর order দেখতে বা return করতে পারে না।

Delivery order-এর staff return-এর আগে **পণ্য বাস্তবে হাতে এসেছে** নিশ্চিত করতে হবে। Delivered order বা store-এ ফিরে আসা parcel-এর return গ্রহণ করা যায়। Stock disposition staff ঠিক করে:

| Received item | Stock | Customer credit / cost |
|---|---|---|
| Sellable / Restock | Original warehouse-এ eligible quantity ফেরত যায় | Eligible credit; original eligible COGS reversal |
| Damaged / Unusable | Sellable stock বাড়ে না | Eligible customer credit; COGS reversal হয় না |

Applicable return approval থাকলে final approval-এর আগে কোনো stock/credit posting হয় না। Online returned-to-origin parcel-এর receipt existing online-return permission/workflow মেনে হয়। শুধু delivery status `returned` করলেই automatic inventory বা credit তৈরি হয় না।

### Refund

Return credit এবং cash refund আলাদা। Refund form-এ eligible return searchable dropdown ও সর্বোচ্চ refundable amount দেখানো হয়। আসল received money, আগের refund ও retained due হিসাব করে server limit যাচাই করে; অনুমোদিত refund document ছাড়া cash/bank কমে না।

**এই project-এর বিদ্যমান policy অনুযায়ী delivery/shipping charge refundable নয়।** তাই unpaid returned parcel-এ shipping due থেকে যেতে পারে। এই update অন্য accounting policy অনুমান করে shipping বাদ দেয়নি।

## ৫. Customer end ও UX

- নিজের online order history, confirmed বনাম awaiting confirmation, packing/dispatch/delivered/failure/returned progress দেখা যায়।
- Tracking, প্রয়োজনীয় rider information, return request, posted return credit এবং বাস্তবে দেওয়া refund আলাদাভাবে দেখায়।
- Pending/unposted online order staff approval/rejection flow-এ থাকে। Existing eligible approved/unpaid/pre-KOT/pre-dispatch cancellation policy বজায় থাকে।
- Checkout validation fail হলে address, quantities ও request key থাকে। শুধু arbitrary success URL খোলার কারণে cart clear হয় না; successful checkout/verified callback প্রয়োজন।
- English/Bangla, light/dark palette, searchable selects, mobile layout, validation feedback ও double-submit protection existing components-এর সঙ্গে মিলিয়ে রাখা হয়েছে।
- Approval review-তে recipient, carrier/rider, tracking, outcome reason এবং return-এর physical receipt/restock সিদ্ধান্ত দেখা যায়। Approval ও Authority access screen-এ পাওয়া Blade syntax সমস্যাও ঠিক করা হয়েছে।
- Existing notification scanner নতুন committed operational facts ব্যবহার করে; duplicate notice প্রতিরোধ আছে। Scheduler/notification worker চালু না থাকলে background notice delivery হবে না।

## ৬. Install — বিদ্যমান project-এর root folder-এ

আপনার local/staging copy-তে আগে প্রয়োগ করুন। Production migration-এর আগে current source এবং সম্পূর্ণ database backup রাখুন। ENUM পরিবর্তন MySQL/MariaDB-তে implicit commit করে; source backup database backup-এর বিকল্প নয়।

### প্রথমে source যাচাই

`sales_delivery_workflow_patch.php`-কে project root-এ রাখুন—যেখানে `artisan` ও `composer.json` আছে। Laragon Terminal বা server terminal থেকে:

```bash
php sales_delivery_workflow_patch.php --dry-run
```

এটি কোনো source/DB পরিবর্তন করে না। আপনার source uploaded version বা ইতিমধ্যে patched version-এর সঙ্গে না মিললে সংশ্লিষ্ট path জানিয়ে থামে। নিজের পরবর্তী modification জোর করে overwrite করবেন না; ওই file-গুলো review/merge করতে হবে।

### Apply ও migrate

Maintenance mode চালু করে source/DB backup নিশ্চিত করার পরে:

```bash
php artisan down
php sales_delivery_workflow_patch.php --apply
php sales_delivery_workflow_patch.php --verify
php artisan optimize:clear

php artisan migrate --path=database/migrations/2026_12_15_000001_convert_internal_statuses_to_enum.php --force
php artisan migrate --path=database/migrations/2026_12_15_000002_complete_sales_delivery_workflow.php --force

php artisan db:seed --class=SalesDeliveryNavigationSeeder --force
php artisan audit:sync-triggers
php artisan approval:sync-triggers
php artisan audit:verify-triggers
php artisan approval:verify-triggers
php artisan audit:diagnose
php artisan statuses:inspect
php artisan view:cache
php artisan up
```

প্রথম ENUM migration আগে করা থাকলে Laravel সেটি আবার চালাবে না। MariaDB quoted default handling-ও সংশোধন করা হয়েছে। দ্বিতীয় migration existing data রেখে নতুন workflow fields/indexes যোগ করে ও channel mapping করে। SQLite support শুধুমাত্র isolated automated test-এর জন্য; production native ENUM-এর জন্য MySQL-compatible database প্রয়োজন।

কোনো command ব্যর্থ হলে পরের deployment step চালাবেন না; output-এর কারণ ঠিক করে একই idempotent step আবার চালান। Migration error উপেক্ষা করে application চালু করবেন না।

**Existing installation-এ পুরো `ModuleMenuSeeder`/`DatabaseSeeder` পুনরায় চালাবেন না।** এই update-এর targeted `SalesDeliveryNavigationSeeder` যথেষ্ট; baseline seeder unrelated navigation/plan definition prune করতে পারে। Fresh blank installation-এর initial seeding আলাদা বিষয়।

Patch `storage/app/private/sales_delivery_patch_backups/`-এ source backup ও manifest রাখে। এটি database, credentials বা uploaded asset backup করে না। Install শেষে public web access থেকে PHP installer সরিয়ে রাখা যায়; এটি CLI ছাড়া চলবে না।

Existing long-running queue/notification processes থাকলে deployment-এর স্বাভাবিক restart করুন। বর্তমান scheduler/notification configuration-ই ব্যবহার করুন; নতুন duplicate worker চালু করবেন না।

### Rollback

এই schema upgrade-এর `down()` ইচ্ছাকৃতভাবে destructive reverse migration চালায় না। নতুন delivery state/history তৈরি হওয়ার পর enum ছোট করলে data হারাতে পারে। Rollback প্রয়োজন হলে maintenance mode-এ matching pre-install database snapshot এবং corresponding original source backup একসঙ্গে restore করুন। শুধু source ফিরিয়ে দিয়ে নতুন schema/data রেখে দেওয়া নিরাপদ rollback নয়।

## ৭. কী কী integrate করা হয়েছে

| বিষয় | বাস্তবায়ন |
|---|---|
| Permission | Existing Access + category/plan/user grants; new menu grant Orders থেকে সীমিতভাবে copy |
| Tenant / branch / warehouse | Scoped list/detail/write/export/print; persisted source location |
| Business date | Existing posting/branch day guards; report date filter হলো order date |
| Approval | Existing document engine, final approval snapshots, stable old scopes |
| Inventory | Sale posting/approved sellable return-এ existing movement ledger; KOT/delivery-তে দ্বিতীয় posting নয় |
| Accounts | Existing sale/payment/return/refund journal; delivery কোনো payment নয় |
| Audit | Existing order/delivery-change/finance-request audit, schema sync ও transactional probe |
| Notification | Existing internal/customer scanner, source facts ও deduplication |
| Routes / folders | Existing Public → Business → Admin → Module → Menu → Child hierarchy; shared services/models reused |

মূল নতুন implementation: `Sales/Orders/OrderKitchenService.php`, `Logistics/Delivery/DeliveryList/DeliveryWorkflow.php`, `DeliveryWorkspace.php`, `Logistics/Cod/CodCollection/CodCollectionService.php`, নতুন Sales/menu controllers/routes, Logistics views এবং customer `Account/Orders/OrderProgress.php`। সম্পূর্ণ affected path/hash তালিকা ZIP-এর `manifest.json`-এ আছে।

## ৮. Verification ও বাকি সীমা

চূড়ান্ত test result এবং exact counts `docs/SALES_DELIVERY_VERIFICATION.md`-এ দেওয়া আছে। Feature checks-এ isolated database, synthetic customer/order এবং fake courier HTTP ব্যবহার করা হয়েছে। Production `.env` চালানো বা live customer/provider-এর কাছে request/message পাঠানো হয়নি।

মূল যাচাই: sale→KOT→delivery, online/admin isolation, stale form protection, multi-step approval, once-only stock/journal/collection, return reservation, damaged/restock treatment, refund limits, customer HTTP pages, menu permission, old POS migration এবং actual browser desktop/mobile/dark rendering। MySQL-compatible isolated MariaDB-তে migration/ENUM এবং audit insert/update/delete probe-ও চালানো হয়েছে।

সম্পূর্ণ project-এর পুরোনো দুটি RestaurantPosSettings test supplied archive-এ নেই এমন `businesses.restaurant_pos_settings` column এবং পুরোনো migration file ধরে লেখা। সেগুলোর production schema অনুমান করে নতুন column/migration বানানো হয়নি। Global `approval:coverage --strict`-এ existing login/password/logout ও quotation write route-এর mapping gap আলাদা করে report করা হয়েছে; নতুন Sales/KOT/Delivery/COD write routes mapped।

Supplied ZIP-এ `public/assets` storefront bundle নেই। Existing references অক্ষত রাখা হয়েছে; customer HTTP/Blade ও inline behavior যাচাই করা হয়েছে, কিন্তু আপনার আসল asset bundle, browser/session, payment gateway এবং live merchant courier দিয়ে staging smoke test এখনও দরকার। Live delivery API/payment settlement সফল হয়েছে—এমন দাবি করা হচ্ছে না।

Repository-র `AGENTS.md`-এ উল্লেখিত `docs/SAAS_FEATURE_DEVELOPMENT_GUIDELINE.md` attachment-এ ছিল না; উপস্থিত architecture, code, schema এবং `AGENTS.md` অনুসরণ করা হয়েছে।

## ৯. Install শেষে নিজের staging-এ সংক্ষিপ্ত smoke test

1. Admin delivery order তৈরি করুন; All Orders-এ Admin দেখায় এবং Online Orders-এ আসে না। Ecommerce checkout order Online Orders-এ আসে।
2. Kitchen business হলে KOT দিন; Kitchen Display থেকে ready করুন। এরপর Sales থেকে Ready for Delivery দিন।
3. Logistics-এ Packed → rider/courier assignment → Dispatched → Delivered করুন; paid amount নিজে থেকে বাড়ে কি না পরীক্ষা করুন—বাড়বে না।
4. COD receipt submit করুন; workflow থাকলে final approval দিন। Due/paid ও Finance collection মিলিয়ে দেখুন।
5. Sellable item return ও damaged item return আলাদাভাবে করুন। Original warehouse stock ও customer credit যাচাই করুন; eligible cash refund আলাদাভাবে দিন।
6. অন্য branch/customer/user দিয়ে access পরীক্ষা করুন; customer নিজের online order-এর progress ও refund information দেখছে কি না মিলিয়ে নিন।

