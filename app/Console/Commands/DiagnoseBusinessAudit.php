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
        $tables=Schema::getTableListing();$missing=[];
        foreach($tables as $table) {
            if(!preg_match('/^[a-zA-Z0-9_]+$/',(string)$table)||in_array($table,['audit_logs','migrations','cache','cache_locks','jobs','failed_jobs','job_batches','sessions','saas_sessions','authority_sessions','business_sessions','customer_sessions','notifications',
                'password_reset_tokens','business_password_reset_tokens','customer_password_reset_tokens','saas_password_reset_tokens','authority_password_reset_tokens'],true))continue;
            if(!in_array('id',Schema::getColumnListing($table),true))continue;
            foreach(['ai','au','ad'] as $kind){$name='saas_'.substr(sha1($table),0,20).'_'.$kind;
                if(!DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA',DB::getDatabaseName())->where('TRIGGER_NAME',$name)->exists())$missing[]=$table.' '.$kind;
            }
        }
        $this->info('Missing table-event triggers: '.count($missing));foreach(array_slice($missing,0,40) as $item)$this->warn($item);
        $result=$probe->run();$this->line('Transactional write probe: '.json_encode($result));
        if(!$result['ok']||$missing){$this->error('Audit is NOT fully operational. Fix privilege/trigger errors, then rerun with --repair.');return self::FAILURE;}
        $this->info('AUDIT OK: INSERT / UPDATE / DELETE captured; probe transaction rolled back.');return self::SUCCESS;
    }
}
