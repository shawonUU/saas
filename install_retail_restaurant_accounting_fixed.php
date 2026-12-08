<?php
/**
 * Accounting.php-only Retail + Restaurant installer.
 * This does not add any config/migration/controller/service/route files.
 * Commands: --check | --apply | --sync | --rollback
 *
 * IMPORTANT: --sync mutates EXISTING account rows. Back up the DB beforehand.
 * Rollback restores only Accounting.php, NOT database rows changed by --sync.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$mode = $argv[1] ?? '--check';
if (count($argv) > 2 || !in_array($mode, ['--check', '--apply', '--sync', '--rollback'], true)) {
    fwrite(STDERR, "Usage: php install_retail_restaurant_accounting.php --check|--apply|--sync|--rollback\n");
    exit(2);
}
$root = __DIR__;
if (!is_file($root.'/artisan') || !is_file($root.'/bootstrap/app.php')) {
    fwrite(STDERR, "Run from your Laravel root, beside artisan.\n");
    exit(2);
}
$relative = 'app/Services/Public/Business/Admin/Finance/Ledger/JournalEntries/Accounting.php';
$path = $root.'/'.$relative;
$backup = $root.'/storage/app/private/retail_restaurant_accounting_original.bak';
if (!is_file($path) || is_link($path) || is_link($backup)) {
    fwrite(STDERR, "Missing or unsafe Accounting.php or backup path.\n");
    exit(2);
}
$known = [
    'c2234156b00b39ca43883ae4ff3f497e941689652a60ecb6d6d667811a3e91f9' => 'the last uploaded Accounting.php',
    '5084f5ce92d8f3cb35fa3938bd2a72e92845b7912088013c4bd995f854dd176a' => 'the original project ZIP Accounting.php',
];
$newHash = 'b635e4461a8e6c03be8dbf7ee25b3902c808c4daa2d65cbfe9a6e70446c183d8';
$packed = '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';
$new = gzuncompress(base64_decode($packed, true));
if (!is_string($new) || hash('sha256', $new) !== $newHash) {
    throw new RuntimeException('Installer payload integrity check failed.');
}

function atomicInstall(string $path, string $content): void
{
    $directory = dirname($path);
    $tmp = tempnam($directory, '.accounting_tmp_');
    if ($tmp === false) throw new RuntimeException('Could not stage replacement.');
    try {
        if (file_put_contents($tmp, $content, LOCK_EX) !== strlen($content)) {
            throw new RuntimeException('Could not write staged Accounting.php.');
        }
        chmod($tmp, fileperms($path) & 0777);
        if (!rename($tmp, $path)) throw new RuntimeException('Could not replace Accounting.php.');
    } finally {
        if (is_file($tmp)) unlink($tmp);
    }
}

$lock = fopen($root.'/artisan', 'rb');
if (!$lock || !flock($lock, $mode === '--check' ? LOCK_SH : LOCK_EX)) {
    throw new RuntimeException('Could not obtain installer lock.');
}
try {
    $current = file_get_contents($path);
    if (!is_string($current)) throw new RuntimeException('Cannot read Accounting.php.');
    $hash = hash('sha256', $current);
    // Windows/Git may check out the exact supplied PHP file with CRLF endings.
    $normalizedHash = hash('sha256', str_replace("\r\n", "\n", $current));
    $sourceHash = isset($known[$hash]) ? $hash : $normalizedHash;

    if ($mode === '--check') {
        echo 'Accounting.php: ';
        echo $hash === $newHash
            ? "ALREADY UPDATED\n"
            : (isset($known[$sourceHash]) ? "PATCHABLE ({$known[$sourceHash]})\n" : "UNRECOGNIZED VERSION: do not auto-overwrite\n");
        echo "Category defaults: Retail 35, Restaurant 40, master codes 44.\n";
        echo "Only Accounting.php application source will change.\n";
        exit(isset($known[$sourceHash]) || $hash === $newHash ? 0 : 3);
    }
    if ($mode === '--apply') {
        if ($hash === $newHash) { echo "Already applied.\n"; exit(0); }
        if (!isset($known[$sourceHash])) throw new RuntimeException('Accounting.php differs from the supplied versions. Refusing overwrite.');
        if (is_file($backup)) throw new RuntimeException('Existing backup found. Resolve it before a new apply.');
        $backupDir = dirname($backup);
        if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true) && !is_dir($backupDir)) {
            throw new RuntimeException('Cannot create private backup directory.');
        }
        if (file_put_contents($backup, $current, LOCK_EX) !== strlen($current)) {
            throw new RuntimeException('Cannot write original backup.');
        }
        try {
            token_get_all($new, TOKEN_PARSE);
            atomicInstall($path, $new);
        } catch (Throwable $e) {
            unlink($backup);
            throw $e;
        }
        echo "UPDATED: {$relative}\n";
        echo "Original saved to: storage/app/private/retail_restaurant_accounting_original.bak\n";
        echo "Take a DB backup and run --sync to reconcile existing system accounts.\n";
        exit(0);
    }
    if ($mode === '--rollback') {
        if ($hash !== $newHash || !is_file($backup)) {
            throw new RuntimeException('Unsafe rollback: file differs or original backup missing.');
        }
        $old = file_get_contents($backup);
        if (!is_string($old) || !isset($known[hash('sha256', str_replace("\r\n", "\n", $old))])) {
            throw new RuntimeException('Backup hash mismatch.');
        }
        atomicInstall($path, $old);
        unlink($backup);
        echo "RESTORED original Accounting.php. Database changes from --sync are NOT reversed.\n";
        exit(0);
    }
    if ($mode === '--sync') {
        if ($hash !== $newHash) throw new RuntimeException('Apply this installer before --sync.');
        // Match Laravel's artisan bootstrap: load Composer before bootstrap/app.php.
        // This is needed for Illuminate\Foundation\Application and the App\ namespace.
        $autoload = $root.'/vendor/autoload.php';
        if (!is_file($autoload)) {
            throw new RuntimeException(
                'Composer dependencies are missing: vendor/autoload.php. Run composer install in the Laravel project root.'
            );
        }
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        require_once $autoload;
        if (!class_exists(\Illuminate\Foundation\Application::class)) {
            throw new RuntimeException(
                'Laravel framework is not autoloadable. Check vendor/laravel/framework and run composer install.'
            );
        }
        $app = require $root.'/bootstrap/app.php';
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $service = app(\App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting::class);
        $total = 0;
        $retail = 0;
        $restaurant = 0;
        \App\Models\Business::query()
            ->whereHas('category', static fn ($q) => $q->whereIn('slug', ['general-retail', 'retail', 'restaurant']))
            ->with('category')
            ->chunkById(100, static function ($businesses) use ($service, &$total, &$retail, &$restaurant): void {
                foreach ($businesses as $business) {
                    $service->ensure($business);
                    $total++;
                    $slug = $business->category->slug;
                    if ($slug === 'restaurant') $restaurant++;
                    else $retail++;
                    echo "SYNCED business_id={$business->id} category={$slug}\n";
                }
            });
        echo "Finished. Businesses={$total}, Retail={$retail}, Restaurant={$restaurant}.\n";
        echo "History and custom accounts retained; unrelated unused system accounts removed.\n";
        exit(0);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: '.$e->getMessage()."\n");
    exit(1);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
