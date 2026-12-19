# Business Admin Sidebar — একই navigation, পরিষ্কার UI

প্রস্তুতের তারিখ: ১৫ ডিসেম্বর ২০২৬

## এই আপডেটে কী বদলেছে

Business Admin-এর interactive page-গুলো একই sidebar component, style এবং JavaScript controller ব্যবহার করবে। Dashboard, configurations, authorization, inventory, purchase, sales, delivery, ecommerce requests, subscription, approval, Retail POS ও Restaurant POS-এর sidebar-এর আকার ও আচরণ একই করা হয়েছে।

আগে বিভিন্ন page-এর CSS sidebar-এর width, padding, border ও active color বদলে দিচ্ছিল। একাধিক mobile click handler একই drawer নিয়ন্ত্রণ করছিল। দুইটি POS-এ sidebar ছিল না। এই আপডেট সেগুলো ঠিক করে।

### ব্যবহার

- Desktop-এ sidebar 280px; header বা sidebar-এর collapse button দিয়ে 80px icon rail করা যায়। আবার একই button চাপলে পূর্ণ menu দেখা যায়।
- Icon rail-এর module icon চাপলে sidebar খুলে সেই module দেখা যায়।
- Business ও user অনুযায়ী collapse preference মনে রাখা হয়। Module খোলা ও sidebar scroll-এর preference branch অনুযায়ী আলাদা থাকে।
- একই সময়ে একটি module খোলা থাকে; বর্তমান page-এর module ও প্রয়োজনীয় child menu নিজে থেকে খুলে যায়।
- Menu search বাংলা ও ইংরেজি দুই নামেই কাজ করে। Search clear করলে আগের খোলা menu ফিরে আসে। ফল না পেলে পরিষ্কার message দেখা যায়।
- Mobile/tablet-এ 1050px বা কম width হলে header-এর navigation button দিয়ে drawer খোলে। Close button, বাইরে overlay বা Escape দিয়ে বন্ধ হয়। Search থাকলে প্রথম Escape search মুছে দেয়; পরের Escape drawer বন্ধ করে।
- Mobile drawer খোলা থাকলে keyboard focus drawer-এর মধ্যে থাকে; বন্ধ করলে যে button দিয়ে খোলা হয়েছিল সেখানে ফেরে।
- Menu list নিজের জায়গায় scroll করে; business identity, search এবং user/logout অংশ ব্যবহারযোগ্য থাকে।
- Light/dark theme, বাংলা/ইংরেজি label, active link ও keyboard focus-এর আলাদা style আছে।

### কোন navigation দেখা যাবে

একই business, user এবং branch-এর জন্য সব page-এ একই অনুমোদিত menu দেখা যাবে। Existing business category, subscription, role/user permission এবং branch access-এর নিয়ম আগের authorization service থেকেই আসে।

পুরোনো Ecommerce Online Orders/Fulfillment URL saved link থেকে খুললে, সংশ্লিষ্ট Sales/Delivery destination অনুমোদিত ও sidebar-এ visible থাকলে তার active item দেখাবে। Replacement menu অনুমোদিত না থাকলে পুরোনো অনুমোদিত menu-ই active থাকবে। এটি navigation display-এর পরিবর্তন; route permission পরিবর্তন করে না।

Retail POS ও Restaurant POS-এর নিজস্ব cart/order/payment logic এবং guarded branch selector রাখা হয়েছে। POS-এ header আরেকটি branch-switch form দেখায় না; POS-এর নিজস্ব selector ব্যবহার করতে হবে। Restaurant POS-এর language control shared header-এ আছে এবং existing draft/pending-request guard ব্যবহার করে।

Invoice, challan, bill, KOT, receipt, PDF/export এবং login page-এর নিজস্ব layout রাখা হয়েছে। এগুলোতে sidebar যোগ করা হয়নি। Customer storefront বা Authority sidebar এই package বদলায় না।

## ফাইল

- `business_admin_sidebar_patch.php`: command দিয়ে source update করার installer।
- `business_admin_sidebar_sources.zip`: পরিবর্তিত source, test, manifest ও verification report।
- `business_admin_sidebar_README_BN.md`: এই নির্দেশনা।

এটি incremental update। Base source হলো এই project-এর ১৫ ডিসেম্বর ২০২৬-এর Sales/Delivery workflow, Sales Order Print এবং Inventory/Subscription update-এর পরের source। Installer প্রতিটি existing file-এর SHA-256 মিলিয়ে তারপর লিখবে। আপনার local file আলাদা হলে অনুমান করে overwrite করবে না; conflict জানিয়ে থামবে।

## ইনস্টল

Project-এর `artisan` ও `composer.json` যে folder-এ আছে সেখানে PHP patch file রাখুন। Laragon Terminal-এ সেই folder খুলুন।

প্রথমে কী বদলাবে দেখুন:

```bash
php business_admin_sidebar_patch.php --dry-run
```

Preflight ঠিক থাকলে apply করুন:

```bash
php business_admin_sidebar_patch.php --apply
php business_admin_sidebar_patch.php --verify
php artisan optimize:clear
php artisan view:cache
```

তারপর browser refresh করুন। অন্য directory থেকে চালালে সঠিক project root দিন:

```bash
php business_admin_sidebar_patch.php --dry-run --root="C:\laragon\www\your-project"
php business_admin_sidebar_patch.php --apply --root="C:\laragon\www\your-project"
```

এই update-এর জন্য migration, seeder, Composer package বা frontend build লাগবে না। Installer application-এর `.env` বা database পরিবর্তন করে না। Menu/module permission বদলাতে কোনো seeder চালাতে হবে না।

### Conflict দেখালে

Installer যে file-এর conflict দেখাবে, ZIP-এর matching source ও আপনার current source মিলিয়ে merge করুন। পুরোনো patch না থাকলে আগে project-এর সঠিক baseline তৈরি করতে হবে। Unrelated file পরিবর্তন করে বা force overwrite করে conflict এড়িয়ে যাবেন না।

যদি আগে ZIP দিয়ে একই content বসানো থাকে, installer তা already applied হিসেবে গ্রহণ করবে। আবার apply করলে একই content-এর জন্য আরেকটি backup তৈরি করবে না।

### Backup

Apply-এর আগে পরিবর্তিত existing source-এর backup এখানে থাকবে:

```text
storage/app/private/business_admin_sidebar_patch_backups/<timestamp>/
```

Backup manifest-এ original path, checksum ও backup path আছে। প্রয়োজন হলে replaced file restore করে এই package-এর নতুন file-গুলো manifest অনুযায়ী সরিয়ে application cache clear করুন। এটি source-only update; database schema বা business transaction পরিবর্তন করে না।

## যাচাই

আলাদা test environment-এ PHP 8.4.28, Laravel 13.42.0 এবং SQLite memory database দিয়ে যাচাই করা হয়েছে। নিজের production database বা payment provider ব্যবহার করা হয়নি।

| যাচাই | ফলাফল |
|---|---|
| Sidebar consistency, legacy/canonical active link, permission, expiry ও print/auth exclusion | ৬টি HTTP test, ৩২৫ assertions — পাস |
| Existing navigation/route/menu এবং secondary-branch visibility | আরও ২২টি test, ১৪৮ assertions — পাস |
| মোট automated PHP tests | ২৮টি test, ৪৭৩ assertions — পাস |
| Real HTTP response capture | ২০টি page family × বাংলা/ইংরেজি = ৪০টি response |
| Browser layout ও interaction | ২১২টি scenario, ৪,৪০১টি check — সব পাস |
| Blade compilation ও compiled PHP syntax | ৩৬৬টি view — পাস |
| Changed PHP/Blade এবং shared sidebar JavaScript syntax | পাস |
| Installer | dry-run, apply, verify, repeat-apply, modified-file conflict, new-file collision — যাচাই করা হয়েছে |

Browser verification-এ 1280px desktop, 390px mobile, 320px narrow screen, light/dark theme, POS-এর 1050/1051px breakpoint এবং 620px height পরীক্ষা করা হয়েছে। Sidebar-এর একরকম width/spacing/color, current menu, collapse preference, বাংলা/ইংরেজি search, empty search result, search clear, keyboard, focus return, overlay/Escape close, footer visibility এবং horizontal overflow পরীক্ষা করা হয়েছে।

JavaScript error, page-wide horizontal overflow, sidebar mismatch বা browser write attempt পাওয়া যায়নি। All Orders, Inventory-এর তিন স্তরের menu, Subscription, Retail POS ও Restaurant POS-এর screenshot আলাদাভাবে দেখে যাচাই করা হয়েছে। POS-এর cart ও checkout/KOT/bill control viewport-এ ব্যবহারযোগ্য আছে।

এই কাজের যাচাই navigation ও layout-এর জন্য। Browser test-এ নতুন sale, stock receive বা actual payment submit করা হয়নি। Installer file backup-এর byte এবং ZIP-এর source checksum-ও মিলিয়ে দেখে package তৈরি করা হয়েছে। বিস্তারিত JSON report ZIP-এর `docs/verification/` folder-এ আছে।

## ভবিষ্যতে নতুন page যোগ করার সময়

Interactive Business Admin page-এ `public.business.admin.layout` ব্যবহার করুন। Existing page pattern অনুযায়ী `.workspace-layout`, `.ret-page` অথবা `.business-admin-shell`-এর direct child হিসেবে একবার `public.business.admin.sidebar` include করুন। একই page-এ দ্বিতীয় sidebar বা sidebar script যোগ করবেন না।

Main layout শেষে canonical `partials/sidebar-styles` এবং `partials/sidebar-script` একবার load হয়। কোনো feature page থেকে sidebar-এর width/color/mobile click handler আলাদাভাবে লিখবেন না। Navigation data-এর source `SidebarNavigation::forRequest`; controller-এর page-local `$modules` দিয়ে sidebar বানাবেন না।

Shared component file-গুলো:

```text
resources/views/public/business/admin/sidebar.blade.php
resources/views/public/business/admin/partials/sidebar-icons.blade.php
resources/views/public/business/admin/partials/sidebar-styles.blade.php
resources/views/public/business/admin/partials/sidebar-script.blade.php
```

Sidebar presentation authorization-এর বিকল্প নয়। নতুন route-এর existing access/branch checks এবং page permission যথারীতি রাখতে হবে।
