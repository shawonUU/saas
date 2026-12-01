<?php
declare(strict_types=1);
/**
 * NexaBiz Authority Admin access recovery, based on app(20261130-134004).zip
 * Run from project root, beside artisan. Does NOT change application source files.
 * Check: php authority_admin_access_recovery.php --email=admin@example.com --check
 * Apply: php authority_admin_access_recovery.php --email=admin@example.com --apply
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
function usage(int $status = 1): never
{
    echo "Usage:\n";
    echo "  php authority_admin_access_recovery.php --email=ACTUAL_AUTHORITY_ADMIN_EMAIL --check\n";
    echo "  php authority_admin_access_recovery.php --email=ACTUAL_AUTHORITY_ADMIN_EMAIL --apply\n";
    exit($status);
}
$options = getopt('', ['email:', 'check', 'apply', 'help']);
if (isset($options['help'])) usage(0);
$email = strtolower(trim((string)($options['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Please specify the existing Authority Admin login email with --email=.\n");
    usage();
}
if (isset($options['check']) === isset($options['apply'])) usage();
$apply = isset($options['apply']);
$root = __DIR__;
if (!is_file($root.'/artisan') || !is_file($root.'/vendor/autoload.php') || !is_file($root.'/bootstrap/app.php')) {
    fwrite(STDERR, "Copy this file into the Laravel project root (beside artisan) with Composer vendor installed.\n");
    exit(1);
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $requiredTables = [
        'authority_users', 'authority_modules', 'authority_menus', 'authority_child_menus',
        'authority_roles', 'authority_role_accesses', 'authority_user_accesses',
        'authority_permissions', 'authority_role_permissions', 'authority_user_permissions',
    ];
    $missing = array_values(array_filter($requiredTables, fn($t) => !\Illuminate\Support\Facades\Schema::hasTable($t)));
    if ($missing) {
        throw new RuntimeException('Missing Authority tables: '.implode(', ', $missing).'. Run php artisan migrate --force first.');
    }
    foreach (['role_id','is_super_admin'] as $field) {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('authority_users', $field)) {
            throw new RuntimeException("Missing authority_users.$field. Run php artisan migrate --force first.");
        }
    }
    $user = \App\Models\AuthorityUser::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first();
    if (!$user) throw new RuntimeException('No AuthorityUser found for this email. No account will be created.');
    if ($user->trashed()) throw new RuntimeException('Authority user is deleted; recovery refused.');
    if (!$user->is_active || $user->approval_status !== 'Approved') {
        throw new RuntimeException('Authority user must be Active and Approved; recovery refused.');
    }
    $role = $user->role;
    echo "Authority account: {$user->email} (ID: {$user->id})\n";
    echo "Status: Active / Approved\n";
    echo 'Role: '.($role?->name ?? 'None')."\n";
    echo 'Super Admin: '.($user->is_super_admin ? 'Yes' : 'No')."\n";
    echo 'Navigation counts (modules / menus / child menus): '
        .\Illuminate\Support\Facades\DB::table('authority_modules')->whereNull('deleted_at')->count().' / '
        .\Illuminate\Support\Facades\DB::table('authority_menus')->whereNull('deleted_at')->count().' / '
        .\Illuminate\Support\Facades\DB::table('authority_child_menus')->whereNull('deleted_at')->count()."\n";
    $accessCheck = app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class);
    echo 'Dashboard permission: '.($accessCheck->can($user, 'dashboard', 'overview') ? 'GRANTED' : 'DENIED')."\n";
    if (!$apply) {
        echo "CHECK ONLY: No data changed.\n";
        echo "If this is the intended PRIMARY Authority Admin, use --apply.\n";
        exit(0);
    }
    $otherSupers = \App\Models\AuthorityUser::where('is_super_admin',true)->where('id','!=',$user->id)
        ->where('is_active',true)->where('approval_status','Approved')->count();
    if ($otherSupers > 0) {
        throw new RuntimeException("Another active Super Admin account already exists ($otherSupers). Refusing to grant a second Super Admin automatically.");
    }
    // Use the project's existing idempotent seeder, with an explicitly verified admin identity.
    // The outer transaction rolls back all work if the post-seed checks fail.
    \Illuminate\Support\Facades\DB::transaction(function () use ($email, $user): void {
        config()->set('saas.authority_seed_email', $email);
        app(\Database\Seeders\AuthorityAdminSeeder::class)->run();
        $fresh = $user->fresh(['role']);
        $access = app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class);
        $nav = app(\App\Services\Authority\Admin\Settings\NavigationManagement\AuthorityNavigation::class);
        $roleGrants = \Illuminate\Support\Facades\DB::table('authority_role_accesses')
            ->where('role_id', $fresh->role_id)->where('can_view',true)->count();
        if (!$fresh->is_super_admin || !$fresh->role || !$fresh->role->is_active || $roleGrants === 0
            || !$access->can($fresh, 'dashboard', 'overview') || $nav->forUser($fresh)->isEmpty()) {
            throw new RuntimeException('Post-seed verification failed; transaction rolled back.');
        }
    });
    $fresh = $user->fresh(['role']);
    $nav = app(\App\Services\Authority\Admin\Settings\NavigationManagement\AuthorityNavigation::class);
    $visible = $nav->forUser($fresh);
    echo "RECOVERY OK: Super Admin enabled and Authority navigation/role grants seeded.\n";
    echo 'Assigned role: '.($fresh->role?->name ?? 'None')."\n";
    echo "Visible Authority modules: ".$visible->count()."\n";
    echo 'Dashboard access: '.(app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class)
        ->can($fresh,'dashboard','overview') ? 'GRANTED' : 'DENIED')."\n";
    echo "Next: php artisan optimize:clear, then log out and log in again at admin.saas.test.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "RECOVERY STOPPED: {$e->getMessage()}\n");
    exit(1);
}
