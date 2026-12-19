# All Orders — Invoice, Challan ও Bill Print

প্রস্তুত: ১৫ ডিসেম্বর ২০২৬

এই update আগের `sales_delivery_workflow_patch.php` প্রয়োগ করার পরের source-এর জন্য। এতে All Orders, Online Orders এবং Order Details থেকে একই অর্ডারের Invoice, Delivery Challan ও Bill প্রিন্ট করা যায়। এটি source update; live server-এ নিজে থেকে deploy বা database command চালায় না।

## কোথায় পাবেন

**Sales → All Orders → অর্ডারের Actions → Print**

Print চাপলে তিনটি অপশন দেখা যাবে। একই সুবিধা Sales → Online Orders এবং Order Details-এও আছে। অপশন নির্বাচন করলে নতুন ট্যাবে preview খুলবে। সেখান থেকে **Print** চাপুন; browser-এর **Save as PDF** দিয়েও সংরক্ষণ করা যাবে। Preview-এর উপরের Invoice / Challan / Bill tab দিয়ে ডকুমেন্ট বদলানো যায়।

| ডকুমেন্ট | কাগজ | যা থাকবে |
|---|---|---|
| Invoice | A4 portrait | ব্যবসার logo ও যোগাযোগ, মূল branch, customer, order reference/date, পণ্য, পরিমাণ, একক দাম, subtotal, discount, tax, delivery charge, total, আদায়কৃত টাকা, return credit, refund ও due |
| Delivery Challan | A4 portrait | প্রাপক ও ঠিকানা, পণ্য ও পরিমাণ, returned quantity, courier/rider, tracking, নির্দেশনা এবং প্রস্তুতকারী/প্রেরক/গ্রহণকারীর স্বাক্ষর |
| Bill Print | 80 mm অথবা 58 mm | ছোট thermal bill; পণ্য, দাম ও হিসাব; restaurant order হলে table, guest count, modifiers এবং সংরক্ষিত tendered/change |

Challan-এ কোনো unit price, line amount, total বা payment breakdown থাকে না।

## প্রিন্ট সেটিংস

- Invoice/Challan: **A4, Portrait, Scale 100%** নির্বাচন করুন।
- Bill: preview থেকে **80 mm** বা **58 mm** নির্বাচন করে printer driver-এ একই paper width দিন। 80 mm কাগজে content width 74 mm; 58 mm কাগজে 52 mm; দুই পাশে 3 mm margin থাকে। Default 80 mm।
- Browser-এর **Headers and footers** বন্ধ রাখুন, যাতে URL ও browser-এর তারিখ ছাপা না হয়।
- বাংলা ও ইংরেজি portal language অনুসরণ করে। Font stack-এ Noto Sans Bengali ও Windows-এর Nirmala UI আছে।
- Preview controls ও navigation কাগজে প্রিন্ট হবে না। Dark mode-এ preview toolbar বদলায়; প্রিন্টের কাগজ সাদা থাকে।
- বেশি পণ্য হলে A4-তে পরের পাতায় table heading ও order reference পুনরায় আসে। পুরো পণ্য তালিকা এক পাতায় জোর করে ছোট করা হয় না।

## হিসাব ও অর্ডারের অবস্থা

**একই অর্ডারের পুনরায় প্রিন্ট:** নতুন invoice sequence, payment, sale, stock movement বা journal তৈরি হয় না। ডকুমেন্টে বিদ্যমান `order_no`-ই order reference। নতুন invoice number বা VAT registration বানিয়ে দেওয়া হয় না।

**সংরক্ষিত দাম:** অর্ডার তৈরির সময়ের `order_items.name`, `price`, `quantity`, `line_total`, modifier snapshot এবং অর্ডারের total ব্যবহার করা হয়। পরে catalogue-এ নাম বা দাম বদলালে পুরোনো বিল বদলে যায় না। Void/deleted item বাদ যায়।

**Tax:** সিস্টেমে tax-inclusive ও exclusive—দুই ধরনের হিসাব আছে। তাই stored `total` অপরিবর্তিত থাকে; প্রিন্ট করার সময় tax আবার যোগ করে হিসাব করা হয় না। Tax-এর পাশে “Included if applicable” দেখানো হয়।

**Pending / Draft:** স্পষ্ট provisional/approval status দেখায়। মোট টাকা provisional হিসেবে দেখায়; আদায় ও বকেয়ার payment confirmation rows দেখায় না।

**Cancelled / Reversed:** cancelled/reversed অবস্থা স্পষ্ট থাকে। Cancelled order-এ due শূন্য; মূল অর্ডারের পরিমাণ ও দাম reference হিসেবে থাকে।

**Return:** মূল quantity ও invoice amount অপরিবর্তিত থাকে, returned quantity আলাদা দেখায়। Invoice/Bill-এ return credit, বাস্তবে refunded amount এবং remaining credit আলাদা থাকে। শুধু একই business/order এবং মূল branch/warehouse-এর approved posted return থেকে refund নেওয়া হয়; approved legacy return-এর null posting marker সমর্থিত। Pending refund instruction-কে paid refund হিসেবে দেখানো হয় না।

`Collected` হলো অর্ডারে সংরক্ষিত মোট আদায়কৃত টাকা। Return credit ও refunded amount একই সংখ্যার মধ্যে মিশিয়ে দেওয়া হয় না। স্বাভাবিক posted order-এর due হলো `max(0, total - credited - paid)`। প্রযোজ্য ক্ষেত্রে remaining credit হলো `max(0, paid - refunded - max(0, total - credited))`। এগুলো print summary; কোনো নতুন accounting posting নয়।

## ইনস্টল

### পূর্বশর্ত

আগের Sales → Delivery → Returns workflow update source ও তার প্রয়োজনীয় migration/seeder সম্পন্ন থাকতে হবে। এই print patch সেই source version-এর ওপর তৈরি। PHP 8.3+ এবং PHP zlib extension প্রয়োজন; project-এর বিদ্যমান Laravel dependencies-ই ব্যবহার করে।

`sales_order_print_patch.php` Laravel project root-এ রাখুন—যেখানে `artisan` আছে। এরপর terminal থেকে:

```bash
php sales_order_print_patch.php --dry-run
php sales_order_print_patch.php --apply
php sales_order_print_patch.php --verify
php artisan optimize:clear
php artisan view:cache
```

অন্য directory থেকে চালালে project path দিন:

```bash
php sales_order_print_patch.php --dry-run --root="C:\laragon\www\your-project"
php sales_order_print_patch.php --apply --root="C:\laragon\www\your-project"
```

**এই print update-এর জন্য নতুন migration, seeder, provider setup বা package install নেই।** আগের workflow patch আগে থেকেই ইনস্টল থাকলে তার migration/seeder আবার চালাতে হবে না। Application-এ route caching ব্যবহার করলে বিদ্যমান deployment নিয়ম অনুযায়ী cache পুনরায় তৈরি করতে পারেন।

### Installer কী যাচাই করে

Default mode `--dry-run`: কোনো source লেখে না। `--apply` আগে সব affected file-এর SHA-256 মেলায়, তারপর পুরোনো source backup রেখে নতুন source বসায়। কোনো file locally modified হলে, expected original না থাকলে, new-file collision বা unsafe path থাকলে পুরো apply থামে; জোর করে user edit overwrite করে না। একই patch আবার apply করলে ইতিমধ্যে মিলে যাওয়া file পরিবর্তন করে না।

Version conflict এলে আগের workflow patch-এর source এবং নিজের পরিবর্তন মিলিয়ে merge করতে হবে। `--force` দিয়ে bypass করার কোনো ব্যবস্থা নেই। Source ZIP-এ পূর্ণ changed file, manifest ও এই নির্দেশনা আছে; patch installer-ই version check ও backup করে। ZIP সরাসরি overwrite করলে সেই check পাওয়া যাবে না।

### Backup ও rollback

প্রতিবার বাস্তবে source পরিবর্তন করার আগে backup ও `manifest.json` থাকে:

```text
storage/app/private/sales_order_print_patch_backups/<timestamp>/
```

Rollback প্রয়োজন হলে সেই manifest-এর path অনুযায়ী replaced file তার backup থেকে ফেরত দিন; শুধু manifest-এ চিহ্নিত এই patch-এর newly added file সরান। পরে `php artisan optimize:clear` চালান। Installer কোনো database পরিবর্তন করে না, তাই এই print update-এর আলাদা database rollback নেই। Backup দিয়ে পরে করা নিজের পরিবর্তন overwrite করার আগে current source-এর কপি রাখুন।

## Architecture ও access

| অংশ | বাস্তবায়ন |
|---|---|
| Portal / menu | Business Admin → Sales → Orders; existing effective Orders view permission |
| Route | `GET orders/{order}/print/{document}`; document শুধু `invoice`, `challan`, `bill` |
| Business / branch | `Access::check()` + `SalesLocation::scope()`; related data-তেও business ও মূল location যাচাই |
| Route policy | `BranchRoutePolicy`-তে explicit `scoped` |
| Order date | সংরক্ষিত `business_date`; না থাকলে order creation date |
| Approval / inventory / accounts | Read-only print; কোনো approval decision বা posting নেই |
| Audit / notifications | নতুন table বা notification event নেই; trigger/worker পরিবর্তন দরকার নেই |
| Privacy | Private/no-store response; customer/product input Blade-escaped |
| Navigation | নতুন menu বা permission grant তৈরি হয় না; তিনটি print option একই dialog-এ |

Backend files:

```text
app/Http/Controllers/Public/Business/Admin/Sales/Orders/OrderPrintController.php
app/Services/Public/Business/Admin/Sales/Orders/OrderPrintDocument.php
app/Services/Public/Business/Admin/Configurations/Branch/BranchRoutePolicy.php
routes/Public/Business/Admin/Sales/Orders/routes.php
```

UI ও test:

```text
resources/views/public/business/admin/sales/orders/print/
resources/views/public/business/admin/sales/orders/partials/actions.blade.php
resources/views/public/business/admin/sales/orders/partials/scripts.blade.php
resources/views/public/business/admin/sales/orders/partials/print-dialog.blade.php
resources/views/public/business/admin/sales/orders/show.blade.php
tests/Feature/SalesOrderPrintTest.php
```

Order Details-এর পুরোনো duplicate POS print links এক Print menu-তে নেওয়া হয়েছে। Retail POS ও Restaurant POS-এর নিজস্ব existing print screens এবং routes-এ কোনো পরিবর্তন করা হয়নি।

## যাচাইয়ের ফল

আলাদা test application ও SQLite in-memory database-এ যাচাই করা হয়েছে; supplied project-এর `.env` বা live database ব্যবহার করা হয়নি।

- **১৫টি automated test / ৩১১টি assertion পাস।** এর মধ্যে ১০টি নতুন print test এবং ৫টি existing order/POS regression test। Invoice/Challan/Bill render, stored price, HTML escaping, tax-inclusive total, return/refund, draft/cancelled অবস্থা, wrong business/branch, permission revoke, subscription entitlement এবং wrong guard পরীক্ষা হয়েছে। Restaurant table/guests/modifiers/tendered/change-ও পরীক্ষা হয়েছে।
- **Read-only প্রমাণ:** print ও reprint-এর আগে-পরে order, items, returns, payments, journals, journal lines, stock movements, warehouse stocks ও variants মিলিয়ে পরিবর্তন পাওয়া যায়নি।
- **Browser: ২৩টি captured HTTP page/state-এ ১০২টি check পাস।** Desktop, 320 px mobile, dark mode, print media, dialog-এর scoped links, Escape এবং focus return পরীক্ষা হয়েছে। Horizontal overflow বা JavaScript error পাওয়া যায়নি। বাংলা, pending/cancelled/returned এবং বড় order-ও অন্তর্ভুক্ত।
- **৭টি browser-generated PDF যাচাই।** A4 portrait dimension, 80/58 mm width, বাংলা এবং ৩০ পণ্যের বহুপাতার Invoice/Challan-এ শেষ পণ্য ও প্রতিটি পাতায় order reference আছে; ফাঁকা page নেই।
- **Syntax/routes:** changed ৫টি non-Blade PHP file এবং compiled ৩৪৮টি Blade PHP file lint পাস। ৪৫০টি route-এ duplicate route name নেই; print route শুধু GET/HEAD।
- **Installer:** পূর্বের workflow source-এর isolated fixture-এ dry-run → apply → verify → reapply সফল; backup-এর bytes ও ZIP/source hash মিলে। Modified-original এবং new-file-collision—দুই ক্ষেত্রেই কোনো source লেখার আগে apply প্রত্যাখ্যান করে।

পুনরায় focused test চালাতে dedicated test environment-এ:

```bash
php artisan test --filter="SalesOrderPrintTest|SalesDeliveryScreensTest|RestaurantPosPrintTest"
```

Source ZIP-এর `docs/verification/`-এ automated ও browser verification result আছে।

এখানে live business database, hosting deployment অথবা physical printer ব্যবহার করা হয়নি। Desktop browser print/PDF output যাচাই করা হয়েছে; নিজের printer driver-এ প্রথমবার paper size ও margins মিলিয়ে একটি bill প্রিন্ট করুন।

Repository-এর `AGENTS.md` অনুসরণ করা হয়েছে। সেখানে উল্লেখ করা `docs/SAAS_FEATURE_DEVELOPMENT_GUIDELINE.md` supplied source-এ নেই; বর্তমান verified routes, schema, services ও tests অনুসরণ করা হয়েছে।
