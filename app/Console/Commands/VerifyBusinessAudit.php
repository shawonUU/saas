<?php
namespace App\Console\Commands;
use App\Services\Public\Business\Admin\Settings\Audit\ActivityLogs\AuditSchemaService;
use Illuminate\Console\Command;
class VerifyBusinessAudit extends Command
{
    protected $signature='audit:verify-triggers';
    protected $description='Verify table, event and timing of MySQL audit triggers';
    public function handle(AuditSchemaService $schema): int
    {
        $result=$schema->verify();$this->info($result['tables'].' application tables checked; '.count($result['missing']).' missing columns/triggers.');
        foreach($result['missing'] as $item)$this->error($item);
        if($result['missing'])$this->warn('Review the database and run audit:sync-triggers during maintenance.');
        return $result['missing']?self::FAILURE:self::SUCCESS;
    }
}
