<?php
namespace Tests\Feature\Authority;

use App\Models\AuthorityUser;
use App\Models\User;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;
use Database\Seeders\AuthorityAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthoritySeederFullAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_configured_authority_admin_receives_full_access(): void
    {
        config()->set('saas.authority_seed_email', 'authority@saas.test');
        $owner = User::create(['name' => 'Authority Admin', 'email' => 'authority@saas.test', 'approval_status' => 'Approved']);
        $admin = AuthorityUser::create([
            'user_id' => $owner->id, 'name' => 'Authority Admin', 'email' => 'authority@saas.test',
            'password' => 'temporary-password-123', 'approval_status' => 'Approved', 'is_active' => true,
        ]);
        $otherGlobal = User::create(['name' => 'Other Authority', 'email' => 'other@example.test', 'approval_status' => 'Approved']);
        $other = AuthorityUser::create([
            'user_id' => $otherGlobal->id, 'name' => 'Other Authority', 'email' => 'other@example.test',
            'password' => 'temporary-password-123', 'approval_status' => 'Approved', 'is_active' => true,
        ]);

        $this->seed(AuthorityAdminSeeder::class);
        $admin->refresh();
        $this->assertTrue($admin->is_super_admin);
        $this->assertNotNull($admin->role_id);
        $this->assertTrue(app(AuthorityAccess::class)->can($admin, 'authorization', 'users', null, 'delete'));
        $this->assertFalse($other->fresh()->is_super_admin);

        // Re-seeding is idempotent and does not change an existing account password.
        $hashedPassword = $admin->password;
        $count = \App\Models\Authority\Admin\NavigationManagement\Modules\AuthorityModule::count();
        $this->seed(AuthorityAdminSeeder::class);
        $this->assertSame($hashedPassword, $admin->fresh()->password);
        $this->assertSame($count, \App\Models\Authority\Admin\NavigationManagement\Modules\AuthorityModule::count());
    }
}
