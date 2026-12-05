<?php
namespace App\Console\Commands;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalTriggerService;
use Illuminate\Console\Command;
class VerifyBusinessApproval extends Command
{
    protected $signature='approval:verify-triggers';
    protected $description='Report missing safe business approval INSERT triggers';
    public function handle(ApprovalTriggerService $service): int
    {
        $missing=$service->verify();if(isset($missing['error'])){$this->error($missing['error']);return self::FAILURE;}
        if($missing){foreach($missing as $name)$this->error('Missing: '.$name);return self::FAILURE;}
        $this->info('Approval trigger verification passed. No legacy master approval triggers should remain. Run document Create/Approve smoke tests before production.');return self::SUCCESS;
    }
}
