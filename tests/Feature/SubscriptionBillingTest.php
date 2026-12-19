<?php

namespace Tests\Feature;

use App\Models\{AuthorityUser, Business, BusinessCategory, BusinessRole, BusinessSubscription, BusinessUser, BusinessUserAccess, Menu, Module, SubscriptionPlan, SubscriptionPlanMenu, SubscriptionPlanModule, User};
use App\Models\Authority\Admin\Authorization\Roles\AuthorityRole;
use App\Models\Authority\Admin\Authorization\AccessControl\AuthorityRoleAccess;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\{AuthorityPermission, AuthorityRolePermission};
use App\Models\Authority\Admin\Businesses\Subscriptions\PaymentMethods\AuthorityPaymentMethod;
use App\Models\Authority\Admin\Businesses\Subscriptions\Payments\SubscriptionPayment;
use App\Models\Authority\Admin\NavigationManagement\Modules\AuthorityModule;
use App\Models\Authority\Admin\NavigationManagement\Menus\AuthorityMenu;
use App\Models\Authority\Admin\NavigationManagement\ChildMenus\AuthorityChildMenu;
use App\Services\Authority\Admin\Businesses\Subscriptions\Payments\{SubscriptionBillingService, SubscriptionSslCommerz};
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http, Storage};
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Platform billing authorization, confirmation, entitlements and immutable receipt tests. */
class SubscriptionBillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(10, 0));
        $this->seed(ModuleMenuSeeder::class);
        Http::preventStrayRequests();
    }

    private function tenant(string $domain = 'billing-store'): array
    {
        $identity = User::create(['name' => 'Billing Owner', 'email' => $domain.'@example.test', 'approval_status' => 'Approved']);
        $business = Business::create(['owner_id' => $identity->id, 'category_id' => BusinessCategory::where('slug', 'retail')->value('id'),
            'name' => 'Billing Store', 'domain' => $domain, 'email' => $identity->email, 'phone' => '01712345678',
            'address' => 'Store address, Dhaka', 'approval_status' => 'Approved']);
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Owner', 'is_owner' => true, 'approval_status' => 'Approved']);
        $owner = BusinessUser::create(['business_id' => $business->id, 'user_id' => $identity->id, 'role_id' => $role->id,
            'name' => $identity->name, 'email' => $identity->email, 'password' => 'test-only-password', 'approval_status' => 'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        return [$business, $owner];
    }

    private function authority(bool $super = true): AuthorityUser
    {
        $identity = User::create(['name' => 'Authority Reviewer', 'email' => 'authority-'.Str::random(8).'@example.test', 'is_active' => true, 'approval_status' => 'Approved']);
        $role = AuthorityRole::create(['name' => 'Payment Reviewer', 'is_active' => true, 'approval_status' => 'Approved']);
        return AuthorityUser::create(['user_id' => $identity->id, 'role_id' => $role->id, 'name' => $identity->name,
            'email' => $identity->email, 'password' => 'test-only-password', 'is_super_admin' => $super, 'is_active' => true, 'approval_status' => 'Approved']);
    }

    private function plan(Business $business, array $attributes = []): SubscriptionPlan
    {
        $plan = SubscriptionPlan::create(['business_category_id' => $business->category_id, 'name' => 'Commerce Monthly',
            'slug' => 'commerce-'.Str::lower(Str::random(10)), 'price' => 1200, 'currency' => 'BDT', 'billing_cycle' => 'Monthly',
            'billing_interval' => 1, 'approval_status' => 'Approved', ...$attributes]);
        // Deliberately omit Settings: the narrowly authorized renewal page must remain available.
        $module = Module::where('slug', 'sales')->sole();
        $menu = Menu::where('module_id', $module->id)->where('slug', 'orders')->sole();
        SubscriptionPlanModule::create(['subscription_plan_id' => $plan->id, 'business_category_id' => $business->category_id,
            'module_id' => $module->id, 'is_enabled' => true, 'approval_status' => 'Approved']);
        SubscriptionPlanMenu::create(['subscription_plan_id' => $plan->id, 'business_category_id' => $business->category_id,
            'menu_id' => $menu->id, 'is_enabled' => true, 'approval_status' => 'Approved']);
        return $plan;
    }

    private function method(string $type = 'manual', array $attributes = []): AuthorityPaymentMethod
    {
        return AuthorityPaymentMethod::create(['name' => $type === 'manual' ? 'Authority bank transfer' : 'Authority SSLCommerz',
            'type' => $type, 'currency' => 'BDT', 'account_name' => $type === 'manual' ? 'Platform owner' : null,
            'account_number' => $type === 'manual' ? 'PLATFORM-001' : null, 'instructions' => 'Include the business name in the reference.',
            'credentials' => $type === 'sslcommerz' ? ['store_id' => 'platform-merchant', 'store_password' => 'platform-test-secret', 'sandbox' => true] : null,
            'approval_status' => 'Approved', ...$attributes]);
    }

    private function input(SubscriptionPlan $plan, ?AuthorityPaymentMethod $method = null, array $extra = []): array
    {
        return ['plan_id' => $plan->id, 'payment_method_id' => $method?->id, 'request_key' => (string) Str::uuid(),
            'payment_reference' => 'TRANSFER-'.Str::random(12), 'payer_city' => 'Dhaka', 'payer_country' => 'Bangladesh', ...$extra];
    }

    private function checkout(Business $business, BusinessUser $owner, SubscriptionPlan $plan, AuthorityPaymentMethod $method): SubscriptionPayment
    {
        return app(SubscriptionBillingService::class)->checkout($business, $owner, $this->input($plan, $method));
    }

    private function valid(SubscriptionPayment $payment, array $extra = []): array
    {
        return ['status' => 'VALID', 'tran_id' => $payment->reference, 'val_id' => 'VAL-'.$payment->reference,
            'amount' => $payment->amount, 'currency_amount' => $payment->amount, 'currency' => $payment->currency,
            'currency_type' => $payment->currency, 'risk_level' => '0', 'store_id' => 'platform-merchant',
            'store_amount' => 1164, 'bank_tran_id' => 'BANK-'.$payment->reference, ...$extra];
    }

    private function fakeValidation(array $data): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['*/validator/api/validationserverAPI.php*' => Http::response($data)]);
    }

    private function expectValidation(callable $operation, string $field = 'payment'): void
    {
        try {
            $operation();
            $this->fail('Expected the invalid billing operation to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function tenantUrl(Business $business, string $suffix = 'index', array $parameters = []): string
    {
        return route('business.admin.settings.subscription.'.$suffix, ['business' => $business->domain, ...$parameters]);
    }

    private function capture(string $name, TestResponse $response): void
    {
        $directory = getenv('BILLING_UI_CAPTURE_DIR');
        if (!$directory) return;
        if (!is_dir($directory)) mkdir($directory, 0770, true);
        file_put_contents($directory.'/'.$name.'.html', $response->getContent());
    }

    public function test_manual_payment_waits_for_authority_and_uses_frozen_amount_term_and_account(): void
    {
        [$business, $owner] = $this->tenant();
        $service = app(SubscriptionBillingService::class);
        $basic = $service->current($business);
        $plan = $this->plan($business);
        $method = $this->method();
        $input = $this->input($plan, $method, ['amount' => 1, 'currency' => 'USD', 'billing_interval' => 99]);
        $payment = $service->checkout($business, $owner, $input);
        $this->assertSame('pending', $payment->status);
        $this->assertSame($basic->id, $service->current($business)->id);
        $this->assertEquals(1200, $payment->amount);
        $this->assertSame('BDT', $payment->currency);
        $this->assertSame(1, $payment->billing_interval);
        $this->assertSame($payment->id, $service->checkout($business, $owner, $input)->id);
        $this->expectValidation(fn () => $service->checkout($business, $owner, [...$input, 'payer_note' => 'Changed details']));
        $plan->update(['price' => 9000, 'billing_cycle' => 'Yearly', 'billing_interval' => 3, 'name' => 'Repriced plan']);
        $method->update(['account_number' => 'NEW-ACCOUNT']);
        $reviewer = $this->authority();
        $confirmed = $service->approve($payment, $reviewer, 'Bank deposit matched.');
        $this->assertSame('paid', $confirmed->status);
        $this->assertSame('Commerce Monthly', $confirmed->plan_name);
        $this->assertSame('PLATFORM-001', $confirmed->method_snapshot['account_number']);
        $this->assertSame('2027-01-15', $confirmed->period_ends_at->toDateString());
        $this->assertSame($confirmed->id, $service->approve($payment, $reviewer, 'Repeated click')->id);
        $this->assertSame(2, BusinessSubscription::where('business_id', $business->id)->count());
        $this->assertSame('canceled', $basic->fresh()->subscription_status);
        $tree = app(BusinessNavigation::class)->forBusiness($business, $owner);
        $this->assertSame(['sales', 'settings'], $tree->pluck('slug')->all());
        $this->assertSame(['orders'], $tree->firstWhere('slug', 'sales')->menus->pluck('slug')->all());
        $this->assertSame(['subscription'], $tree->firstWhere('slug', 'settings')->menus->pluck('slug')->all());
        $this->assertDatabaseCount('journals', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('approval_requests', 0);
        $this->expectValidation(fn () => $confirmed->update(['amount' => 1]));
        $confirmed->refresh();
        $this->expectValidation(fn () => $confirmed->update(['period_ends_at' => now()->addYears(5)]));
    }

    public function test_renewal_preserves_remaining_time_plan_change_starts_now_and_expired_plan_can_be_restored(): void
    {
        [$business, $owner] = $this->tenant();
        $service = app(SubscriptionBillingService::class);
        $authority = $this->authority();
        $method = $this->method();
        $plan = $this->plan($business);
        $first = $service->approve($this->checkout($business, $owner, $plan, $method), $authority, 'Matched');
        $this->travelTo(now()->addDays(10));
        $renewed = $service->approve($this->checkout($business, $owner, $plan, $method), $authority, 'Renewal');
        $this->assertSame('2027-02-15', $renewed->period_ends_at->toDateString());
        $this->assertSame($first->period_ends_at->toDateTimeString(), $first->fresh()->period_ends_at->toDateTimeString());
        $this->assertSame('2026-12-25', $renewed->period_starts_at->toDateString());
        $yearly = $this->plan($business, ['name' => 'Yearly Commerce', 'billing_cycle' => 'Yearly']);
        $changed = $service->approve($this->checkout($business, $owner, $yearly, $method), $authority, 'Plan changed');
        $this->assertSame('2027-12-25', $changed->period_ends_at->toDateString());
        $this->travelTo(now()->setDate(2027, 12, 26));
        $tree = app(BusinessNavigation::class)->forBusiness($business, $owner);
        $this->assertSame(['settings'], $tree->pluck('slug')->all());
        $this->assertSame(['subscription'], $tree->sole()->menus->pluck('slug')->all());
        $restored = $service->approve($this->checkout($business, $owner, $plan, $method), $authority, 'Expired plan renewed');
        $this->assertSame('2028-01-26', $restored->period_ends_at->toDateString());
        $this->assertTrue(app(BusinessNavigation::class)->forBusiness($business, $owner)->contains('slug', 'sales'));
    }

    public function test_authority_manual_record_requires_received_confirmation_and_duplicate_references_cannot_credit_twice(): void
    {
        [$business, $owner] = $this->tenant();
        [$other, $otherOwner] = $this->tenant('other-billing-store');
        $plan = $this->plan($business);
        $method = $this->method();
        $service = app(SubscriptionBillingService::class);
        $authority = $this->authority();
        $input = $this->input($plan, $method);
        $this->expectValidation(fn () => $service->record($business, $authority, $input), 'received_confirmed');
        $payment = $service->record($business, $authority, [...$input, 'received_confirmed' => 1]);
        $this->assertSame('paid', $payment->status);
        $this->assertSame('authority', $payment->requested_actor);
        $this->assertSame($payment->id, $service->record($business, $authority, [...$input, 'received_confirmed' => 1])->id);
        $this->expectValidation(fn () => $service->checkout($other, $otherOwner, $this->input($plan, $method, [
            'payment_reference' => strtolower($input['payment_reference']),
        ])));
        $pending = $this->checkout($business, $owner, $plan, $method);
        $this->expectValidation(fn () => $service->reject($pending, $authority, ''));
        $service->reject($pending, $authority, 'No matching deposit');
        $this->assertSame('rejected', $pending->fresh()->status);
        $this->expectValidation(fn () => $service->approve($pending, $authority, 'Cannot approve rejected request'));
        $this->assertSame(2, BusinessSubscription::where('business_id', $business->id)->count());
    }

    public function test_free_plan_requires_explicit_checkout_and_foreign_or_inactive_plans_are_rejected(): void
    {
        [$business, $owner] = $this->tenant();
        $service = app(SubscriptionBillingService::class);
        $basic = $service->current($business)->plan;
        $this->expectValidation(fn () => $service->checkout($business, $owner, $this->input($basic)));
        BusinessSubscription::where('business_id', $business->id)->update(['ends_at' => now()->subMinute()]);
        $this->assertNull($service->current($business));
        $payment = $service->checkout($business, $owner, $this->input($basic));
        $this->assertSame('free', $payment->kind);
        $this->assertSame('paid', $payment->status);
        $this->assertNull($payment->period_ends_at);
        $this->assertSame($basic->id, $service->current($business)->plan_id);
        $inactive = $this->plan($business, ['is_active' => false]);
        $method = $this->method();
        $this->expectValidation(fn () => $service->checkout($business, $owner, $this->input($inactive, $method)));
        $foreign = $this->plan($business, ['business_category_id' => BusinessCategory::where('slug', 'restaurant')->value('id')]);
        $this->expectValidation(fn () => $service->checkout($business, $owner, $this->input($foreign, $method)));
        $this->assertDatabaseCount('subscription_payments', 1);
    }

    public function test_gateway_uses_authority_credentials_and_frozen_price_and_rejects_untrusted_redirect_hosts(): void
    {
        [$business, $owner] = $this->tenant();
        $plan = $this->plan($business);
        $method = $this->method('sslcommerz');
        $payment = $this->checkout($business, $owner, $plan, $method);
        $method->update(['credentials' => ['store_id' => 'replacement', 'store_password' => 'replacement-secret', 'sandbox' => false]]);
        $plan->update(['price' => 9999]);
        Http::fake(['*/gwprocess/v4/api.php' => Http::response(['status' => 'SUCCESS',
            'GatewayPageURL' => 'https://sandbox.sslcommerz.com/checkout?session=test-checkout', 'sessionkey' => 'test-checkout'])]);
        $gateway = app(SubscriptionSslCommerz::class);
        $url = $gateway->start($payment);
        $this->assertSame($url, $gateway->start($payment));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
            && $request['store_id'] === 'platform-merchant' && $request['store_passwd'] === 'platform-test-secret'
            && $request['total_amount'] === '1200.00' && $request['currency'] === 'BDT'
            && $request['tran_id'] === $payment->reference && $request['product_profile'] === 'non-physical-goods'
            && $request['ipn_url'] === route('authority.subscription.gateway.callback').'?notification=1');
        $this->assertStringNotContainsString('platform-test-secret', DB::table('subscription_payments')->where('id', $payment->id)->value('gateway_credentials'));
        $this->assertStringNotContainsString('platform-test-secret', $payment->toJson());
        $this->assertArrayNotHasKey('credentials', $method->toArray());
        $second = $this->checkout($business, $owner, $plan, $this->method('sslcommerz'));
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['*/gwprocess/v4/api.php' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sslcommerz.example.test/steal'])]);
        $this->expectValidation(fn () => $gateway->start($second));
        $this->assertSame('uncertain', $second->fresh()->gateway_status);
        $this->assertNull($second->fresh()->gateway_url);
    }

    public function test_gateway_checks_every_payment_fact_and_risk_review_never_activates_automatically(): void
    {
        [$business, $owner] = $this->tenant();
        $service = app(SubscriptionBillingService::class);
        $basic = $service->current($business);
        $payment = $this->checkout($business, $owner, $this->plan($business), $this->method('sslcommerz'));
        $valid = $this->valid($payment);
        $gateway = app(SubscriptionSslCommerz::class);
        foreach ([['status' => 'FAILED'], ['tran_id' => 'FOREIGN'], ['val_id' => 'FOREIGN'], ['amount' => '1.00'],
            ['currency_amount' => '1.00'], ['currency' => 'USD'], ['currency_type' => 'USD'], ['store_id' => 'tenant-merchant'], ['risk_level' => '2']] as $invalid) {
            $this->fakeValidation(array_replace($valid, $invalid));
            $this->assertFalse($gateway->confirm($payment, $valid['val_id']));
            $this->assertSame('pending', $payment->fresh()->status);
            $this->assertSame($basic->id, $service->current($business)->id);
        }
        $this->fakeValidation(array_replace($valid, ['risk_level' => '1']));
        $this->assertTrue($gateway->confirm($payment, $valid['val_id']));
        $this->assertSame('review', $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->paid_at);
        $this->assertNull($payment->fresh()->activated_at);
        $this->assertSame($basic->id, $service->current($business)->id);
        $authority = $this->authority();
        if (getenv('BILLING_UI_CAPTURE_DIR')) {
            $this->actingAs($authority, 'authority');
            foreach (['en', 'bn'] as $locale) {
                $this->withSession(['portal_lang' => $locale]);
                $response = $this->get(route('authority.admin.businesses.subscriptions.payments.show', ['payment' => $payment->id]))
                    ->assertOk()->assertViewHas('canApproveReviewed', true);
                $this->capture('authority-payment-risk-review-'.$locale, $response);
            }
        }
        $this->expectValidation(fn () => $service->approve($payment, $authority, 'Unacknowledged review'));
        $this->expectValidation(fn () => $service->approve($payment, $authority, '', true));
        $confirmed = $service->approve($payment, $authority, 'Merchant reviewed payer and the matching bank transaction.', true);
        $this->assertSame('paid', $confirmed->status);
        $this->assertNotNull($confirmed->subscription_id);
        $this->assertEquals(1164, $confirmed->gateway_net_amount);
        $this->assertEquals(1200, $confirmed->amount);
    }

    public function test_signed_in_or_public_callback_fields_cannot_mark_paid_and_repeated_valid_callback_is_idempotent(): void
    {
        [$business, $owner] = $this->tenant();
        $payment = $this->checkout($business, $owner, $this->plan($business), $this->method('sslcommerz'));
        $callback = route('authority.subscription.gateway.callback').'?notification=1';
        $this->postJson($callback, ['tran_id' => $payment->reference, 'status' => 'VALID', 'amount' => 1200])->assertOk()->assertJson(['confirmed' => false]);
        $this->postJson($callback, ['tran_id' => $payment->reference, 'status' => 'CANCELLED'])->assertOk()->assertJson(['confirmed' => false]);
        $this->assertSame('pending', $payment->fresh()->status);
        Http::assertNothingSent();
        $valid = $this->valid($payment);
        $this->fakeValidation($valid);
        $this->postJson($callback, ['tran_id' => $payment->reference, 'val_id' => $valid['val_id'], 'status' => 'FAILED', 'amount' => 1])
            ->assertOk()->assertJson(['confirmed' => true]);
        $payment->refresh();
        $period = $payment->period_ends_at->toDateTimeString();
        $subscription = $payment->subscription_id;
        $this->assertSame('paid', $payment->status);
        $this->travelTo(now()->addDay());
        $this->postJson($callback, ['tran_id' => $payment->reference, 'val_id' => $valid['val_id']])->assertOk()->assertJson(['confirmed' => true]);
        Http::assertSentCount(1);
        $this->assertSame($period, $payment->fresh()->period_ends_at->toDateTimeString());
        $this->assertSame($subscription, $payment->fresh()->subscription_id);
        $this->assertDatabaseCount('business_subscriptions', 2);
        $this->assertDatabaseCount('journals', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_missed_callback_can_be_recovered_and_revoked_eligibility_keeps_verified_payment_for_review(): void
    {
        [$business, $owner] = $this->tenant();
        $plan = $this->plan($business);
        $payment = $this->checkout($business, $owner, $plan, $this->method('sslcommerz'));
        $valid = $this->valid($payment);
        Http::fake([
            '*/validator/api/merchantTransIDvalidationAPI.php*' => Http::response(['element' => [$valid]]),
            '*/validator/api/validationserverAPI.php*' => Http::response($valid),
        ]);
        $plan->update(['is_active' => false]);
        $this->assertTrue(app(SubscriptionSslCommerz::class)->verify($payment));
        Http::assertSentCount(2);
        $payment->refresh();
        $this->assertSame('review', $payment->status);
        $this->assertNotNull($payment->gateway_validated_at);
        $this->assertNotNull($payment->paid_at);
        $this->assertNull($payment->subscription_id);
        $this->assertDatabaseCount('business_subscriptions', 1);
        $this->expectValidation(fn () => app(SubscriptionBillingService::class)->approve($payment, $this->authority(), 'Reviewed', true));
    }

    public function test_sandbox_payment_cannot_activate_or_start_in_production_even_after_an_environment_switch(): void
    {
        [$business, $owner] = $this->tenant();
        $plan = $this->plan($business);
        $method = $this->method('sslcommerz');
        $payment = $this->checkout($business, $owner, $plan, $method);
        $this->app->instance('env', 'production');
        try {
            $this->assertFalse($method->isReady());
            $this->expectValidation(fn () => app(SubscriptionBillingService::class)->checkout($business, $owner, $this->input($plan, $method)));
            $this->expectValidation(fn () => app(SubscriptionSslCommerz::class)->start($payment));
            Http::assertNothingSent();
            $valid = $this->valid($payment);
            $this->fakeValidation($valid);
            $this->assertTrue(app(SubscriptionSslCommerz::class)->confirm($payment, $valid['val_id']));
            $this->assertSame('review', $payment->fresh()->status);
            $this->assertNull($payment->fresh()->subscription_id);
            $this->expectValidation(fn () => app(SubscriptionBillingService::class)->approve($payment, $this->authority(), 'Test payment reviewed', true));
            $this->assertDatabaseCount('business_subscriptions', 1);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_business_checkout_proof_is_private_scoped_and_does_not_bypass_authority_or_write_permission(): void
    {
        Storage::fake('local');
        [$business, $owner] = $this->tenant();
        [$other, $otherOwner] = $this->tenant('billing-proof-other');
        $plan = $this->plan($business);
        $method = $this->method();
        $this->actingAs($owner, 'business_admin');
        $data = $this->input($plan, $method, ['proof' => UploadedFile::fake()->create('bank-receipt.pdf', 4, 'application/pdf')]);
        $this->post($this->tenantUrl($business, 'checkout'), $data)->assertRedirect();
        $payment = SubscriptionPayment::where('business_id', $business->id)->sole();
        $this->assertSame('pending', $payment->status);
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->get($this->tenantUrl($business, 'proof', ['payment' => $payment->id]))->assertOk()
            ->assertDownload('bank-receipt.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $response = $this->get($this->tenantUrl($business, 'show', ['payment' => $payment->id]))->assertOk()
            ->assertDontSee($payment->proof_path)->assertSee('Awaiting verification');
        $this->capture('business-payment-pending', $response);
        $this->flushSession();
        $this->actingAs($otherOwner, 'business_admin');
        $this->get($this->tenantUrl($other, 'show', ['payment' => $payment->id]))->assertNotFound();
        $this->get($this->tenantUrl($other, 'proof', ['payment' => $payment->id]))->assertNotFound();
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Billing viewer', 'approval_status' => 'Approved']);
        $identity = User::create(['name' => 'Viewer', 'email' => 'billing-viewer@example.test', 'approval_status' => 'Approved']);
        $viewer = BusinessUser::create(['business_id' => $business->id, 'user_id' => $identity->id, 'role_id' => $role->id,
            'name' => $identity->name, 'email' => $identity->email, 'password' => 'test-only-password', 'all_branches' => true, 'approval_status' => 'Approved']);
        $module = Module::where('slug', 'settings')->sole();
        $menu = Menu::where('module_id', $module->id)->where('slug', 'subscription')->sole();
        BusinessUserAccess::create(['business_user_id' => $viewer->id, 'module_id' => $module->id, 'menu_id' => $menu->id,
            'can_view' => true, 'can_create' => false, 'approval_status' => 'Approved']);
        $this->flushSession();
        $this->actingAs($viewer, 'business_admin');
        $this->get($this->tenantUrl($business))->assertOk()->assertViewHas('canManage', false);
        $this->postJson($this->tenantUrl($business, 'checkout'), $this->input($plan, $method))->assertForbidden();
        $this->postJson(route('authority.admin.businesses.subscriptions.payments.approve', ['payment' => $payment->id]))->assertUnauthorized();
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertDatabaseCount('subscription_payments', 1);
    }

    public function test_business_and_authority_screens_render_in_both_languages_without_exposing_credentials(): void
    {
        [$business, $owner] = $this->tenant();
        $plan = $this->plan($business);
        $manual = $this->method();
        $ssl = $this->method('sslcommerz');
        $payment = $this->checkout($business, $owner, $plan, $manual);
        $online = $this->checkout($business, $owner, $plan, $ssl);
        $this->actingAs($owner, 'business_admin');
        foreach (['en', 'bn'] as $locale) {
            $this->withSession(['portal_lang' => $locale]);
            $response = $this->get($this->tenantUrl($business))->assertOk()->assertViewHas('canManage', true)
                ->assertDontSee('platform-test-secret')->assertDontSee('platform-merchant');
            $this->capture('business-subscription-'.$locale, $response);
            $response = $this->get($this->tenantUrl($business, 'show', ['payment' => $online->id]))->assertOk()
                ->assertDontSee('platform-test-secret')->assertDontSee('platform-merchant');
            $this->capture('business-payment-online-'.$locale, $response);
        }
        $this->flushSession();
        $this->actingAs($this->authority(), 'authority');
        foreach (['en', 'bn'] as $locale) {
            $this->withSession(['portal_lang' => $locale]);
            foreach ([
                'payments.index' => [], 'payments.show' => ['payment' => $payment->id],
                'payment-methods.index' => [], 'payment-methods.edit' => ['record' => $ssl->id],
            ] as $suffix => $parameters) {
                $response = $this->get(route('authority.admin.businesses.subscriptions.'.$suffix, $parameters))->assertOk()
                    ->assertDontSee('platform-test-secret')->assertDontSee('platform-merchant');
                $this->capture('authority-'.str_replace('.', '-', $suffix).'-'.$locale, $response);
            }
        }
    }

    public function test_authority_record_and_gateway_credentials_have_separate_permissions_and_secrets_are_never_flashed(): void
    {
        [$business] = $this->tenant();
        $plan = $this->plan($business);
        $manual = $this->method();
        $staff = $this->authority(false);
        $module = AuthorityModule::create(['slug' => 'businesses', 'name' => 'Businesses', 'approval_status' => 'Approved']);
        $menu = AuthorityMenu::create(['module_id' => $module->id, 'slug' => 'subscriptions', 'name' => 'Subscriptions', 'approval_status' => 'Approved']);
        $scopes = [['module', $module], ['menu', $menu]];
        foreach (['payments', 'payment-methods'] as $slug) {
            $scopes[] = ['child', AuthorityChildMenu::create(['menu_id' => $menu->id, 'slug' => $slug, 'name' => $slug,
                'route_name' => 'authority.admin.businesses.subscriptions.'.$slug.'.index', 'approval_status' => 'Approved'])];
        }
        foreach ($scopes as [$type, $node]) {
            AuthorityRoleAccess::create(['role_id' => $staff->role_id, 'scope_type' => $type, 'scope_id' => $node->id,
                'can_view' => true, 'can_create' => true, 'can_update' => true, 'approval_status' => 'Approved']);
        }
        $this->actingAs($staff, 'authority');
        $recordUrl = route('authority.admin.businesses.subscriptions.payments.store');
        $methodUrl = route('authority.admin.businesses.subscriptions.payment-methods.index');
        $input = $this->input($plan, $manual, ['business_id' => $business->id, 'received_confirmed' => 1]);
        $this->get(route('authority.admin.businesses.subscriptions.payments.index'))->assertOk()
            ->assertViewHas('canCreate', false)->assertViewHas('canReview', false);
        $this->postJson($recordUrl, $input)->assertForbidden();
        $this->get($methodUrl)->assertForbidden();

        $permission = AuthorityPermission::create(['key' => 'subscription.payment.manage', 'name' => 'Review subscription payments', 'approval_status' => 'Approved']);
        AuthorityRolePermission::create(['role_id' => $staff->role_id, 'permission_id' => $permission->id, 'approval_status' => 'Approved']);
        $this->postJson($recordUrl, [...$input, 'received_confirmed' => 0])->assertUnprocessable()->assertJsonValidationErrors('received_confirmed');
        $this->post($recordUrl, $input)->assertRedirect();
        $this->assertDatabaseHas('subscription_payments', ['request_key' => $input['request_key'], 'status' => 'paid']);
        $this->get($methodUrl)->assertForbidden();

        $permission = AuthorityPermission::create(['key' => 'subscription.payment-method.manage', 'name' => 'Configure authority merchant', 'approval_status' => 'Approved']);
        AuthorityRolePermission::create(['role_id' => $staff->role_id, 'permission_id' => $permission->id, 'approval_status' => 'Approved']);
        $this->get($methodUrl)->assertOk();
        $gatewayInput = ['name' => 'Live platform gateway', 'type' => 'sslcommerz', 'currency' => 'USD', 'is_active' => 1,
            'store_id' => 'authority-setup-store', 'store_password' => 'authority-setup-secret', 'sandbox' => 1];
        $this->post(route('authority.admin.businesses.subscriptions.payment-methods.store'), $gatewayInput)
            ->assertRedirect()->assertSessionHasErrors('currency')->assertSessionMissing('_old_input.store_id')->assertSessionMissing('_old_input.store_password');
        $this->assertSame(0, AuthorityPaymentMethod::where('type', 'sslcommerz')->count());
        $this->post(route('authority.admin.businesses.subscriptions.payment-methods.store'), [...$gatewayInput, 'currency' => 'BDT'])->assertRedirect();
        $method = AuthorityPaymentMethod::where('type', 'sslcommerz')->sole();
        $this->assertSame('authority-setup-secret', $method->credentials['store_password']);
        $this->assertStringNotContainsString('authority-setup-secret', DB::table('authority_payment_methods')->where('id', $method->id)->value('credentials'));
        $this->get(route('authority.admin.businesses.subscriptions.payment-methods.edit', ['record' => $method->id]))->assertOk()
            ->assertDontSee('authority-setup-store')->assertDontSee('authority-setup-secret');
        $this->put(route('authority.admin.businesses.subscriptions.payment-methods.update', ['record' => $method->id]),
            [...$gatewayInput, 'name' => 'Renamed gateway', 'currency' => 'BDT', 'store_id' => '', 'store_password' => ''])->assertRedirect();
        $this->assertSame('authority-setup-secret', $method->fresh()->credentials['store_password']);
        $this->assertSame('authority-setup-store', $method->fresh()->credentials['store_id']);
        $this->assertDatabaseCount('journals', 0);
        $this->assertDatabaseCount('payments', 0);
    }
}
