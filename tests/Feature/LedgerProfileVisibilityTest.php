<?php

namespace Tests\Feature;

use App\Models\Accounts\{Account, Journal, JournalLine, ManualJournal};
use App\Models\{Business, BusinessCategory, BusinessRole, BusinessUser, User};
use App\Models\Public\Business\Admin\Configurations\Branch\Branch;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Finance\ChartOfAccounts\LedgerProfile;
use App\Services\Public\Business\Admin\Finance\FinanceReportScope;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\ManualJournalService;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LedgerProfileVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function retail(string $domain): Business
    {
        $owner = User::create(['name' => 'Owner', 'email' => $domain.'@test.local', 'approval_status' => 'Approved']);
        $category = BusinessCategory::firstOrCreate(['slug' => 'retail'], ['name' => 'Retail', 'approval_status' => 'Approved']);

        return Business::create([
            'owner_id' => $owner->id, 'category_id' => $category->id,
            'name' => $domain, 'domain' => $domain, 'approval_status' => 'Approved',
        ]);
    }

    private function account(Business $business, string $code, bool $system = true): Account
    {
        return Account::create([
            'business_id' => $business->id, 'code' => $code, 'name' => 'Ledger '.$code,
            'type' => $code === '1000' ? 'asset' : 'income', 'is_system' => $system, 'is_active' => true,
        ]);
    }

    public function test_legacy_chart_retains_custom_and_posted_accounts_and_scopes_history_to_the_report(): void
    {
        $business = $this->retail('ledger-profile');
        $other = $this->retail('ledger-other');
        $cash = $this->account($business, '1000');
        $tuition = $this->account($business, '4040');
        $this->account($business, '4050');
        $this->account($business, '4060', false);
        $this->account($business, '4040-LOCAL');
        $this->account($other, '4040');

        $outlet = Branch::create(['business_id' => $business->id, 'code' => 'OUTLET', 'name' => 'Outlet', 'is_active' => true, 'approval_status' => 'Approved']);
        $journal = Journal::create([
            'business_id' => $business->id, 'branch_id' => $outlet->id, 'source_type' => 'profile_test',
            'source_id' => 1, 'memo' => 'Earlier tuition payment', 'posted_at' => '2026-06-10 12:00:00',
        ]);
        foreach ([[$cash, 200, 0], [$tuition, 0, 200]] as [$account, $debit, $credit]) {
            JournalLine::create([
                'business_id' => $business->id, 'journal_id' => $journal->id, 'account_id' => $account->id,
                'debit' => $debit, 'credit' => $credit,
            ]);
        }

        $this->assertEqualsCanonicalizing(['1000', '4040', '4060', '4040-LOCAL'], LedgerProfile::chart($business)->pluck('code')->all());
        $this->assertEqualsCanonicalizing(['1000', '4060', '4040-LOCAL'], LedgerProfile::selectable($business)->pluck('code')->all());
        $this->assertFalse(LedgerProfile::chart($other)->where('accounts.code', '4040')->exists());

        $reports = app(FinanceReportScope::class);
        $branch = ['filter' => (string) $outlet->id];
        $matching = $reports->balances($business, $branch, ['from' => '2026-06-10', 'to' => '2026-06-10']);
        $this->assertEquals(200, $matching->firstWhere('id', $tuition->id)->credit);
        $this->assertEquals($matching->sum('debit'), $matching->sum('credit'));
        $this->assertFalse($matching->contains('code', '4050'));
        $this->assertFalse($reports->balances($business, $branch, ['to' => '2026-06-09'])->contains('id', $tuition->id));
        $this->assertFalse($reports->balances($business, ['filter' => 'unallocated'])->contains('id', $tuition->id));
    }

    public function test_manual_journal_revalidates_an_existing_draft_but_rejects_new_selection_of_its_legacy_account(): void
    {
        $this->seed(ModuleMenuSeeder::class);
        $business = $this->retail('ledger-draft');
        app(BusinessSubscriptionService::class)->activateBasic($business);
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Owner', 'is_owner' => true, 'approval_status' => 'Approved']);
        $actor = BusinessUser::create([
            'business_id' => $business->id, 'role_id' => $role->id, 'user_id' => $business->owner_id, 'name' => 'Owner',
            'email' => $business->owner->email, 'password' => 'secret-secret', 'approval_status' => 'Approved',
        ]);
        $cash = $this->account($business, '1000');
        $tuition = $this->account($business, '4040');
        $lines = [
            ['account_id' => $cash->id, 'account_code' => $cash->code, 'account_name' => $cash->name, 'debit' => '200.00', 'credit' => '0.00'],
            ['account_id' => $tuition->id, 'account_code' => $tuition->code, 'account_name' => $tuition->name, 'debit' => '0.00', 'credit' => '200.00'],
        ];
        $draft = ManualJournal::create([
            'business_id' => $business->id, 'reference_no' => 'JV-OLD', 'description' => 'Earlier submission', 'voucher_type' => 'JV',
            'draft_lines' => json_encode($lines, JSON_THROW_ON_ERROR), 'approval_status' => 'Pending', 'posting_status' => 'not_posted',
        ]);
        $manual = app(ManualJournalService::class);
        $manual->validateSubmission($business, $draft->id);

        try {
            $manual->submit($business, $actor, [
                'request_key' => (string) Str::uuid(), 'voucher_type' => 'JV', 'description' => 'New voucher',
                'lines' => [
                    ['account_id' => $cash->id, 'debit' => 200, 'credit' => 0],
                    ['account_id' => $tuition->id, 'debit' => 0, 'credit' => 200],
                ],
            ]);
            $this->fail('Accepted a category-ineligible account on a new voucher.');
        } catch (ModelNotFoundException $exception) {
            $this->assertSame(Account::class, $exception->getModel());
        }
        $this->assertDatabaseCount('manual_journals', 1);
        $tuition->update(['is_active' => false]);
        $this->expectException(ValidationException::class);
        $manual->validateSubmission($business, $draft->id);
    }
}
