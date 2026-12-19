# Sales / Kitchen / Delivery / Returns — Verification

Prepared 15 December 2026 for the attached `app(20261215-055131).zip`.

## Result summary

| Check | Result | Scope |
|---|---|---|
| Functional and regression selection | **177 tests, 1,288 assertions passed** | SQLite isolated test database; new workflow plus relevant previous POS/restaurant/accounting/branch/approval cases |
| Native MySQL-compatible workflow | **21 tests, 192 assertions passed** | Isolated MariaDB 11.8.9 using Laravel mysql driver; DeliveryLifecycle, EcommerceFulfillmentReturn, SalesDeliveryScreens |
| Approval review HTTP rendering | **2 tests, 24 assertions passed** | Actual assigned-reviewer page shows delivery recipient/carrier and return receipt/restock details; final approval effects still checked |
| Latest admin form/page rendering | **1 test, 44 assertions passed** | Actual HTTP create/list/detail/packing/report/COD/returns and EN/BN navigation |
| PHP syntax | **93 changed non-Blade PHP files passed** | Services, controllers, models, migrations, seeders, routes, tests |
| Compiled Blade syntax | **338 compiled templates passed** | Whole supplied project; includes fixed Approval and Authority Access templates |
| Route inventory | **449 routes; zero duplicate route names** | Includes source, kitchen, delivery, COD and report endpoints |
| Standalone installer | **34 fixture checks passed** | Dry run, apply, verify, conflict/symlink/path guards, backups, reapply, injected failure recovery |
| Browser checks | See final UI result below | Real rendered synthetic-data pages, not a connection to the user's live store |

Counts across runs overlap. The 177-test selection is not a claim that every test in the repository was executed or passed. Final approval/UI reruns exercised the last view fixes after the broader regression run.

### Runtime

- PHP 8.4.28; project requires PHP 8.3 or newer.
- Laravel 13.42.0 from the supplied Composer lockfile, installed only in the isolated verification copy.
- SQLite `:memory:` for the main automated test selection.
- MariaDB 11.8.9, strict mysql-driver configuration, temporary isolated database for native schema, triggers and acceptance tests.
- Chromium headless 143 for rendered UI inspection.
- Production `.env` was excluded from the test copy. Test mail/cache/session used array drivers. No live payment, shipment, customer notification, or business database was used.

## Functional cases exercised

The selection verifies only-online listing, immutable source and POS order type, final-approval posting, old pending POS snapshot preservation, KOT idempotency, branch/tenant access, kitchen entitlement, original restaurant draft and paid preparation behavior, once-only stock/accounting, explicit logistics handoff, valid stages, stale HTTP version rejection, address/assignment guards, final delivery approval, failed/retry/returned flows, uncertain courier booking protection, and COD receipts through Finance.

Return tests cover physical receipt, pending-quantity reservation, sellable versus damaged stock, original warehouse posting, cash refund limits and retained delivery charge, returned-to-origin online approval/permission, customer-owned order visibility, accurate progress, and notification fact gating/deduplication.

| Test class | Tests | Assertions in broad run |
|---|---:|---:|
| `BranchCatalogPricingTest` | 8 | 29 |
| `BranchOnlineOperationsTest` | 6 | 42 |
| `BranchRestaurantPosTest` | 6 | 30 |
| `BranchSalesOperationsTest` | 6 | 43 |
| `BusinessOperationalNotificationTest` | 7 | 27 |
| `CourierDeliveryBookingTest` | 2 | 25 |
| `DeliveryLifecycleTest` | 11 | 86 |
| `DirectCrudMenuTest` | 2 | 50 |
| `DocumentOnlineActionsApprovalTest` | 6 | 42 |
| `DocumentRestaurantMasterApprovalTest` | 6 | 27 |
| `DocumentRestaurantOnlineApprovalTest` | 5 | 47 |
| `DocumentSalesApprovalTest` | 6 | 65 |
| `EcommerceFulfillmentReturnTest` | 9 | 68 |
| `OrderWorkspaceKitchenStateTest` | 3 | 10 |
| `RestaurantLifecycleTest` | 17 | 157 |
| `RestaurantOperationsTest` | 13 | 68 |
| `RestaurantPosPrintTest` | 4 | 28 |
| `RestaurantPosSettingsTest` | 14 | 88 |
| `RestaurantQuickSaleTest` | 14 | 133 |
| `RestaurantSharedIntegrationTest` | 11 | 53 |
| `RetailAccountingFlowTest` | 2 | 11 |
| `RetailWarehouseLedgerTest` | 3 | 9 |
| `SalesDeliveryNavigationTest` | 2 | 15 |
| `SalesDeliveryScreensTest` | 1 | 44 |
| `SalesDeliveryUpgradeTest` | 3 | 15 |
| `SalesKitchenFulfillmentTest` | 10 | 76 |

## Native schema and audit results

The full migration chain was run on an empty dedicated MariaDB database, followed by baseline fixture seeding and the targeted navigation seeder. The database was created specifically for verification; these commands were not run against business data.

- Native status conversion and the new sales/delivery migration completed.
- MariaDB's SQL-quoted literal defaults exposed an existing compatibility issue; the status migration now normalizes only explicitly allowed finite values before applying ENUM DDL.
- `statuses:inspect`: **47 mapped columns checked; 0 internal non-ENUM status columns; 0 issues**.
- `audit:sync-triggers` and `approval:sync-triggers`: completed.
- `audit:verify-triggers`: **128 application tables; 0 missing columns/triggers**.
- `approval:verify-triggers`: passed; no legacy master approval triggers remain.
- `audit:diagnose`: actual INSERT, UPDATE and DELETE were captured in audit logs; the probe transaction was rolled back.
- The subsequent native database feature run passed 21 tests/192 assertions.

The native execution used MariaDB. Oracle MySQL itself and the user's hosting configuration were not available for execution.

## Known baseline checks outside the accepted selection

### Two obsolete RestaurantPosSettings cases

A broad initial run reached these unchanged test cases:

- `test_runtime_reads_only_the_dedicated_table_even_when_legacy_json_changes`
- `test_migration_copies_legacy_settings_and_reruns_preserve_newer_settings`

Both refer to a legacy `businesses.restaurant_pos_settings` column absent from the supplied schema; the historical migration expected by the second case is also absent. The current source uses the dedicated restaurant settings table. These two cases were explicitly excluded from the final 177-test selection. No fictional legacy production column was added to satisfy them. The other 14 RestaurantPosSettings tests passed.

### Global approval coverage diagnostic

`approval:coverage --strict` reports 138 mapped Business Admin write routes, 39 excluded non-posting routes, 114 document-registered write routes and six unmapped existing routes:

- `business.admin.password.email`
- `business.admin.password.update`
- `business.admin.login.post`
- `business.admin.logout`
- `business.admin.sales.quotations.convert`
- `business.admin.sales.quotations.store`

The diagnostic and scope resolver match the original attachment. Authentication routes are not financial documents; the two old quotation routes are outside the requested create-order/fulfillment flow. New Sales/KOT/Ready/Logistics/COD write routes are registered. Therefore the global strict diagnostic is recorded as a known non-green check, not silently reported as passing.

## Browser and UI verification

**20 real HTTP-rendered pages × 3 display modes = 60 browser render checks passed.** No page-level horizontal overflow, excessive table expansion or inline JavaScript errors remained. The sales table was additionally checked at 320, 390 and 620 pixels, with order-link hit testing, visible summaries, desktop seven-column layout, dark mode and an empty state.

Actual Laravel HTTP responses were captured with synthetic business/customer data, then loaded in Chromium at desktop 1440×1000, mobile 390×844 and dark desktop settings. This allowed real inline layout/JS checks, including quantity/price recalculation (two items × 600 = 1,200), state forms, table controls and bilingual text.

Manual screenshot inspection found and corrected mobile detail grid overflow, an over-wide order table hidden behind its sticky Actions cell, duplicate page-size controls, duplicate alerts, empty filter card wrappers, and missing mobile order summaries. Approval modal data is covered by additional real HTTP tests.

The supplied archive does not contain its storefront `public/assets` bundle. External assets/network were blocked in visual verification. The supplied inline customer account sections were inspected, but the original storefront header/footer/theme assets and external checkout/gateway scripts must be exercised in the user's full staging installation.

## Provider and deployment limits

Courier tests use HTTP fakes. Real Pathao/REDX credentials, live merchant address mapping, callback/webhook registration and real payment gateway settlement were not exercised. No paid or external messages were sent. Existing provider branch and approval restrictions remain in place.

The installer does not run database migrations. It verifies source hashes, preserves edited-source conflicts and writes private backups. The 34 isolated installer fixtures include failure recovery and preservation of concurrent edits when rollback cannot safely finish. Windows-compatible paths are handled, but an actual Windows/Laragon execution was unavailable.

Follow `SALES_DELIVERY_WORKFLOW_BN.md` for exact deployment commands, targeted seeding, trigger verification, background worker considerations and paired source/database rollback.
