<?php
namespace App\Console\Commands;
use App\Services\Public\Business\Admin\Settings\Audit\ActivityLogs\AuditSchemaService;
use App\Services\Public\Business\Admin\Settings\Audit\ActivityLogs\AuditWriteProbe;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DiagnoseBusinessAudit extends Command
{
    protected $signature='audit:diagnose {--repair : Reinstall missing/current table row triggers before probe}';
    protected $description='Verify actual INSERT / UPDATE / DELETE rows reach audit_logs in a rolled-back transaction';
    public function handle(AuditSchemaService $schema, AuditWriteProbe $probe): int
    {
        if(DB::getDriverName()!=='mysql'){$this->error('Requires MySQL/MariaDB');return self::FAILURE;}
        if($this->option('repair')){
            try {$result=$schema->sync();$this->info('Synced audit triggers: '.json_encode($result));}
            catch(Throwable $e){$this->error('Audit sync failed: '.$e->getMessage());return self::FAILURE;}
        }
        $verification=$schema->verify();$missing=$verification['missing'];
        $this->info('Auditable tables: '.$verification['tables'].'; missing or mismatched: '.count($missing));
        foreach(array_slice($missing,0,40) as $item)$this->warn($item);
        if($missing)return self::FAILURE;
        $result=$probe->run();$this->line('Transactional write probe: '.json_encode($result));
        if(!$result['ok']||$missing){$this->error('Audit is NOT fully operational. Fix privilege/trigger errors, then rerun with --repair.');return self::FAILURE;}
        $this->info('AUDIT OK: INSERT / UPDATE / DELETE captured; probe transaction rolled back.');return self::SUCCESS;
    }
}
