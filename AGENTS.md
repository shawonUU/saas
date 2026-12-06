# AGENTS.md — SaaS ERP Engineering Instructions

These instructions apply to the entire repository: new features, fixes, refactors, reports, integrations, migrations, UI changes and deployment work. Follow applicable directory-specific instructions as well. The repository and verified database schema are the source of truth; never assume an earlier design or patch is installed.

## 1. Required reading and startup

Before editing:
- Read `docs/SAAS_FEATURE_DEVELOPMENT_GUIDELINE.md` in full and any relevant feature documentation. It contains the detailed impact matrix, integration references, testing requirements and definition of done.
- If that guide is missing, follow this file, report the missing documentation and inspect the applicable implementation. Do not invent missing architecture.
- Inspect `git status --short`, the current Laravel routes, middleware, schema/migrations, models, services, views, shared components, tests and relevant configuration. Preserve unrelated changes.
- Check `php -v`, `composer -V`, `composer.json`, lockfiles and actual installed dependencies when relevant. Use the project's installed Laravel/PHP versions and existing build tools. Never print `.env` secrets.
- Reuse the existing implementation. Do not create a parallel ERP or rewrite working features unnecessarily.
- Identify the portal, Module → Menu → Child Menu, actors, permissions, business/branch ownership, lifecycle, business date, inventory/accounting impact, audit, notification, reports and tests. Mark non-applicable concerns N/A. Keep this assessment proportionate to the task.

Implement the requested feature when requirements are sufficient; do not stop at a plan. Ask only for material unresolved business decisions, such as ambiguous accounting treatment or destructive changes. Report assumptions and blockers.

## 2. Architecture and file organization — mandatory

Keep the existing portal boundaries and **Public → Business → Admin → Module → Menu → Child Menu** hierarchy for Business Admin features. Match the hierarchy across Controllers, Services, Models, Routes and Views. Use dedicated files per component; omit a Child Menu level if the Menu itself is the leaf. Use the corresponding existing Authority or Public/Customer hierarchy for other portals.

Illustrative leaf structure (verify real names before adding files):

```text
app/Http/Controllers/Public/Business/Admin/<Module>/<Menu>/<ChildMenu>/
app/Services/Public/Business/Admin/<Module>/<Menu>/<ChildMenu>/
app/Models/Public/Business/Admin/<Module>/<Menu>/<ChildMenu>/
routes/Public/Business/Admin/<Module>/<Menu>/<ChildMenu>/routes.php
resources/views/public/business/admin/<module>/<menu>/<child-menu>/
database/migrations/
tests/Feature/
```

- Controllers handle authorization, validation, service calls and responses. Services own business rules, posting, state changes and transactions. Models own relationships, casts, scopes and applicable metadata. Blade/JS handle presentation, not authoritative accounting or authorization.
- Reuse shared services/models/components; do not duplicate them just to match a directory tree. Follow existing naming and route conventions.
- Register new navigation and stable machine keys in the existing module/menu/category/plan/entitlement system. Maintain permission-aware sidebar/topbar and route includes. Preserve existing keys and access grants.
- Review `ModuleMenuSeeder` before rerunning it: the baseline seeder prunes omitted definitions. Prefer targeted, additive, idempotent registration when appropriate. Never remove unrelated menus or reset existing roles/plans.

## 3. Authentication, tenant isolation and authorization

Keep the four existing authentication contexts separate (verify `config/auth.php` and route groups): `authority`, `saas_user`, `business_admin`, `business_customer`. Never treat a SaaS identity, authority role, customer session or matching email as automatic business-admin access.

- Resolve the current tenant server-side using existing business context (`currentBusiness()` / `current_business`). Never trust an incoming `business_id`, branch ID, user ID or record ID as authorization.
- Scope every tenant-owned list, lookup, detail, write, aggregate, dropdown, export, print, API and background job by the correct business and applicable branch/warehouse/customer ownership. Verify related IDs as well as the parent record. Global definitions are scoped according to their actual ownership.
- Enforce the complete access chain: Authority entitlement → business category/subscription/plan → module/menu/child access → effective role/user permission → record/location restrictions. Lower-level grants cannot bypass higher-level restrictions.
- Reuse existing authorization resolver (`Authorization/AccessControl/Access.php`) and route middleware. Enforce view/create/update/delete and relevant special actions server-side, including approve/post/pay/refund/reverse/export where applicable. Hidden buttons are not security.
- Check active/approved business, account, role and subscription where required. Do not allow privilege escalation. Permission changes/revocations must take effect without requiring logout; invalidate/refresh relevant caches.
- Keep customer access limited to that customer's own records. Test cross-tenant, cross-branch and wrong-guard requests. Scope cache keys, queued payloads, locks and file access.

## 4. Branch, warehouse and business date

- Review and explicitly classify new Business Admin routes using `BranchRoutePolicy` (`scoped`, `management`, `personal`, or justified `legacy-primary`). Do not treat an unmapped/default legacy route as fully branch-aware.
- Reuse `BranchAccess`, `DocumentLocation`, `LedgerLocation` and related location services. Validate active/approved permitted branch and warehouse, persist the original document location, and check both ends of a transfer. Never substitute an approver's current branch for the source branch.
- Resolve the effective business/branch posting date through `BusinessDateService`, `BranchDayService` and `BranchDayPostingGuard`. Check day-open/closing/overdue restrictions using existing rules and locks. Do not use `now()` as an arbitrary financial date or bypass closed-day guards.
- Keep business date, branch date, creation time, approval time and posting time semantically distinct. Reports and schedules must use their intended date basis. Do not infer unknown historical locations or dates.

## 5. Database and validation

- Inspect existing migrations, types, constraints, indexes and naming before adding schema. Use safe incremental migrations; preserve existing records and compatible relationships. No destructive migration, `migrate:fresh`, `db:wipe` or resetting seeders on business data.
- For applicable ERP models reuse `ErpCrud`, existing code generation and common metadata conventions: `code`, creator/updater/deleter, IP/user-agent metadata, active/approval fields, business date, timestamps and soft-delete fields. Verify `ErpCommonColumnsTest`; do not blindly apply ERP columns to technical tables.
- Use consistent decimal precision and rounding for money/quantity/cost; server-calculated totals are authoritative. Validate required fields, ranges, status transitions, active related records and scoped uniqueness/ownership. Reject duplicates and invalid references.
- Use parameter binding, Blade escaping, CSRF protection and authorized file access; validate upload type/size. Do not log secrets or raw sensitive payloads.
- Use transactions, durable idempotency keys/unique constraints and appropriate row locks for concurrent writes, document numbering and posting. Avoid network calls inside locked transactions. Preserve reliable rollback behavior.

## 6. Approval workflow — use the existing engine

Reuse `ApprovalEngine`, `ApprovalActionRegistry`, `ApprovalPolicyResolver`, `ApprovalHistory` and applicable scope/approver policies. Register applicable new document actions against the exact Module → Menu → Child Menu and existing workflow resolver. Do not build a second approval system.

- Match existing policy specificity (Child Menu → Menu → Module). Support configurable/unlimited sequential steps assigned to named eligible business users, not a hardcoded three-step or role-only flow. Preserve workflow snapshots, assigned approver identity, history and existing self-approval restrictions.
- Draft, Pending, Approved, Rejected/Cancelled and Posted have distinct meanings. Intermediate approvals must not apply actual stock, accounting or irreversible external effects. Applicable effects occur only on authorized final approval and successful posting. No workflow: follow the existing guarded auto-approval/posting path.
- Keep approval, operational and posting status separate. Recheck requester/approver authorization, document version/state, original location, business day and posting requirements. On error no partial journal/stock/posting state may remain.
- Use the registered document service/transaction for financial posting; do not blindly replay HTTP controllers or external provider calls. Never permit alternative endpoints to bypass approval. Posted history requires authorized reversal/return/refund rather than destructive edits.
- Review unmapped actions and route coverage; do not assume public/API/CLI/import routes are automatically protected. Document justified non-posting exemptions. Use existing approval notifications; do not send duplicate assignment notices.

## 7. Inventory and accounting

Determine applicable stock and financial effects before coding. Prepare a posting matrix (event, source, account mapping, debit, credit, quantity/cost, location/date, payment and reversal). If the feature is read-only or non-posting, mark the effects N/A.

**Inventory:** Reuse `Inventory/Movements/Inventory.php`, `InventoryPostingGuard` and existing movement/document services. Post traceable movements by business, branch, warehouse and variant, with original source and cost snapshot. Lock relevant stock rows, respect negative-stock/reservation rules and existing valuation/unit conventions. Reconcile warehouse and aggregate variant balances. Never update stock balances directly to bypass the movement ledger. Transfers and reversals must have linked traceable movements.

**Accounting:** Reuse `Finance/Ledger/JournalEntries/Accounting.php`, `Finance/Payments.php`, `FinancePostingGuard` and configured Chart of Accounts. Every journal must balance and reference the source, business, location, posting date and valid accounts. Recheck totals, outstanding amounts, payment methods, partial payments and refund limits. Do not hardcode account IDs or invent missing account mappings. Make posting atomic and idempotent; never duplicate a journal or record pending payment instructions as settled.

Existing simplified purchase flow: PO approval has no stock or financial posting; posted GRN increases Inventory and Accounts Payable; posted vendor payment reduces Accounts Payable and Cash/Bank. Verify the current implementation before changing it. New GRNI, VAT, invoice matching, landed-cost or advance accounting requires explicit business treatment; do not assume it exists.

Never directly edit/delete posted financial or stock history. Use the established approved reversal mechanism. Reconcile applicable Stock Ledger, valuation, Journal Entries, General Ledger, Trial Balance, Balance Sheet, P&L, Cash Flow, Vendor Bills and Customer Dues. Exclude pending/unposted records according to existing report rules.

## 8. Audit and activity logs

- Reuse `BusinessAuditContext`, `AuditSchemaService`, `AuditTableResolver`, existing `audit_logs` and approval history. New domain tables must be included in existing audit policy where applicable; justify technical/private transport exclusions.
- Record the correct actor, tenant, source, branch/business date, operation and meaningful before/after values. Preserve approval decisions and reasons. Verify actual audit capture for Eloquent, bulk/SQL, worker and CLI actions that the feature uses.
- Never log passwords, credentials, OTPs, device/access tokens or unnecessary personal data. Review sensitive-field redaction and encryption.
- After applicable schema changes, sync/verify audit and approval triggers and test the audit write probe. Do not declare audit healthy based on trigger counts alone. No duplicate audit infrastructure.

## 9. Notification integration

Reuse the existing Phase 1–9 notification architecture where installed. Notification delivery must never determine whether a successful ERP transaction is committed. Do not introduce direct Pusher/FCM/SMTP/Twilio sends in business posting controllers.

- Assess whether the feature needs a useful notification; do not notify every trivial action. For a new operational event, register a stable event key with the exact Module/Menu/Child, approved/committed source fact, original location, authorized internal link, immutable occurrence key, eligible recipients and EN/BN message/priority. Integrate the existing `OperationalEventRegistry`, collector/scanner, common notification service and `NotificationDeliveryQueue`; a UI-only event definition is insufficient.
- Reuse existing ApprovalHistory events for assignment/reassignment/decisions/overdue/escalation. Do not disable eligible mandatory approval In-App notices or override the assigned workflow recipient.
- Enforce business event rules, active recipient/role/menu/branch access, authority channel access, user preferences, verified contacts/devices and provider configuration. Selection cannot grant document access. Preserve owner-only and paid-channel restrictions; no automatic expansion of WhatsApp/SMS allowlists.
- In-App is the main record; Pusher refreshes the authorized inbox. Browser push, mobile push, email, WhatsApp and SMS remain optional. Keep external content generic; no confidential business/customer data in payloads. Preserve `{message}` in custom In-App message templates as required by the existing editor.
- Deduplicate by source occurrence and recipient, use the existing atomic delivery queue, and recheck authorization at send time. Do not resend ambiguous paid/email/push outcomes blindly. Distinguish provider acceptance from actual delivery.
- Keep authority, business-admin and customer notices separate. For scheduled work define timezone, date basis, cadence, overlap locks, catch-up policy, expiry and idempotency; reuse existing scheduler/worker. Preserve provider consent/opt-out and privacy rules.
- Verify the event appears in Notification Management and test allowed/denied recipients, approval/posting timing, duplicate prevention, opt-out, queue failures and provider-independent In-App behavior. Polling may miss intermediate states; use a durable transactional outbox design if exact event capture is a real requirement.

## 10. UI/UX, localization and reports

- Follow existing layout, Inter font, spacing, typography, icons, colors, dark/light themes and responsive desktop/tablet/mobile design. Reuse the existing Business/Authority sidebar, topbar, header, shared list UI, forms, modal, approval badge and export components. Use the current Customers list or relevant comparable screen as a reference.
- All visible UI text, validation, messages, status labels, report labels and notifications must support English/Bangla using `t('English', 'বাংলা')` and existing translation conventions. Keep machine keys untranslated.
- **Searchable selects must allow typing inside the select control itself. Never add a separate search input above the select.** Reuse the project's existing searchable select pattern, including inside modals.
- Maintain meaningful filters, search, pagination, per-page, sortable/visible columns and export controls where appropriate. All counts, totals, detail and exports must use the same authorized data scope and date basis.
- Keep forms usable: required markers, field errors, accessible focus, loading/empty states, prevent double submission and confirm irreversible actions. Maintain existing print/POS behavior. Do not hide buttons through unreadable color contrast or break dropdown/modal overflow.
- Use bounded queries, database pagination/aggregation, eager loading and appropriate indexes; avoid N+1 and loading unbounded datasets. Do not create a second ledger or compute authoritative financial totals from notification rows.

## 11. Testing and definition of done

Use a dedicated isolated test database; never run `RefreshDatabase` or destructive test fixtures against business data. Add targeted automated tests and run existing relevant regression tests. Check applicable cases:

- Happy path plus input validation and invalid state transitions.
- Wrong portal, cross-tenant/branch access, unauthorized CRUD/export, revoked role/plan and current permission refresh.
- Draft/pending/rejected effects; multi-step/final approval and no-workflow paths; closed day, location and failed-posting rollback.
- Concurrent submit/post/payment, duplicate requests, stock/ledger balance, reports and reversal reconciliation.
- Audit capture/redaction, notification eligibility, deduplication, channel restrictions and failure isolation.
- Bilingual UI, searchable selects, mobile/tablet layouts, JS/Blade rendering, print/export and existing regressions.
- Safe migration on existing data, correct navigation/registration and deployment readiness.

Run relevant checks (verify commands exist in the current checkout; use only applicable commands):

```sh
php artisan route:list
php artisan test --filter=RelevantFeatureTest
php artisan view:cache
php artisan approval:coverage --strict
php artisan approval:verify-triggers
php artisan audit:diagnose
php artisan notifications:doctor
php artisan notifications:status
```

Use PHP/JS lint and the existing frontend build where applicable. Record the actual commands/results. If vendor dependencies, DB, browser, provider credentials or runtime are unavailable, explicitly mark those tests not run. Static syntax/source checks are not proof of live correctness.

## 12. Deployment, dependencies and operational safety

- No destructive DB/Git operations, force-push, hardcoded tenant/branch/domain/currency/timezone/COA IDs, secrets committed to code, or unnecessary package/framework changes. Use existing configuration and env placeholders. Never expose production credentials.
- Keep changes focused and preserve unrelated uncommitted work. Do not silently overwrite user modifications. Review dependency/lockfile changes and obtain authorization for external installation or risky operations.
- Provide source and database backup/rollback requirements, safe migrations, targeted menu registration, applicable audit/approval trigger sync, cache clear/rebuild and smoke tests. Run mutating deployment commands only in the intended authorized environment; review before running them on production.
- If notification workers/configuration changed, restart the existing dedicated watcher (`php artisan notifications:dispatch --watch`) and scheduler (`php artisan schedule:work` locally or managed production scheduling), not duplicate processes. Review `NOTIFICATION_DISPATCH_SCHEDULE_FALLBACK`, run `notifications:doctor --live` after a successful cycle. No background delivery guarantee without running infrastructure.
- Existing Laravel Boost bootstrap is optional setup guidance, not a requirement to reinstall dependencies on every task. If PHP/Composer or Boost is missing, diagnose and report; install only when needed and authorized. When explicitly setting up Boost, the baseline setup uses `composer require laravel/boost --dev` and `php artisan boost:install`; review compatibility first. Preserve these project-specific instructions outside generated guideline blocks and re-read the file after generation. Do not execute downloaded prerequisite scripts automatically.

## 13. Required final handover

For every implementation provide a proportionate handover:
- What changed, how it behaves and the actual affected file paths.
- Feature impact summary: portal/menu, permissions/branch/date, approval, inventory, accounts, audit, notification, reports and UI; N/A where appropriate.
- Migration/configuration/registration instructions and any new dependency or provider prerequisite.
- Actual tests run and results; explicitly list failed, blocked or untested checks.
- Safe installation/rollback instructions and outstanding risks or assumptions.

Do not claim a feature complete merely because files were created. Completion requires applicable integrations and verification; distinguish prepared source from installed, tested and production-ready functionality.

**Detailed standard:** `docs/SAAS_FEATURE_DEVELOPMENT_GUIDELINE.md`. Keep that document and this file synchronized when approved project architecture changes. Use current code and verified requirements over stale examples; document any necessary deviation rather than silently bypassing a safeguard.
