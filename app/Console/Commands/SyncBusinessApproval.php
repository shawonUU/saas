<?php
namespace App\Console\Commands;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalTriggerService;
use Illuminate\Console\Command;
use Throwable;
class SyncBusinessApproval extends Command
{
    protected $signature='approval:sync-triggers';
    protected $description='Install safe business master-data approval triggers (run after migrate)';
    public function handle(ApprovalTriggerService $service): int
    {
        try{$tables=$service->sync();$this->info('Approval trigger sets installed: '.count($tables));foreach($tables as $table)$this->line('  '.$table);return self::SUCCESS;}
        catch(Throwable $e){$this->error($e->getMessage());return self::FAILURE;}
    }
}
