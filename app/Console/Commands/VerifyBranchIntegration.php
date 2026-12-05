<?php
namespace App\Console\Commands;

use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchIntegrityCheck,BranchRoutePolicy};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Throwable;

/** A release diagnostic, not a proof of runtime authorization. */
final class VerifyBranchIntegration extends Command
{
    protected $signature='branch:verify {--strict : Also fail when pending legacy or pre-upgrade requests need review} {--routes : Print all named admin workspace routes and their branch policy}';
    protected $description='Read-only branch/tenant reference and approval registry diagnostics';
    public function handle(BranchIntegrityCheck $integrity,ApprovalActionRegistry $registry): int
    {
        try{$result=$integrity->inspect();}catch(Throwable $e){$this->error('Branch integrity scan could not complete: '.$e->getMessage());return self::FAILURE;}
        $errors=$result['errors'];$warnings=$result['warnings'];$counts=['scoped'=>0,'management'=>0,'personal'=>0,'legacy-primary'=>0];
        $auth=['home','login','login.post','logout','password.request','password.email','password.reset','password.update'];$routes=[];
        foreach(Route::getRoutes() as $route){
            $name=(string)$route->getName();if(!str_starts_with($name,'business.admin.'))continue;
            if(in_array(substr($name,strlen('business.admin.')),$auth,true))continue;
            $middleware=$route->gatherMiddleware();$policy=BranchRoutePolicy::classify($name);$counts[$policy]++;$routes[$name]=$route;
            foreach(['portal.auth:business_admin','business.resolve','business.branch.context','business.approval.context'] as $gate)if(!in_array($gate,$middleware,true))$errors[]=$name.' missing middleware '.$gate;
            if($this->option('routes'))$this->line(implode('|',$route->methods()).' '.$name.' ['.$policy.']');
        }
        foreach(array_unique($registry::routes()) as $name)if(!isset($routes[$name]))$errors[]='Registered approval route missing: '.$name;
        foreach(array_unique($registry->actions()) as $action){
            try{$def=$registry->definition($action);$registry->scope($action);if(!class_exists($def['service'])){$errors[]='Missing handler '.$action;continue;}foreach(['snapshot','validateSubmission','markSubmitted','completeApproval'] as $method)if(!method_exists($def['service'],$method))$errors[]=$action.' missing handler method '.$method;}
            catch(Throwable $e){$errors[]='Action definition/scope not ready: '.$action.' ('.$e->getMessage().')';}
        }
        foreach($counts as $type=>$number)$this->line('Workspace routes '.$type.': '.$number);
        foreach($result['counts'] as $label=>$number)if($number!==0||$this->option('routes'))$this->line($label.': '.$number);
        foreach($warnings as $message)$this->warn('REVIEW: '.$message);
        foreach($errors as $message)$this->error('ERROR: '.$message);
        if($errors||($warnings&&$this->option('strict'))){$this->error('Branch verification needs attention. No database rows were modified.');return self::FAILURE;}
        $this->info('Branch reference and registered route checks passed. No database rows were modified.');
        $this->warn('This is not a production safety certification. Legacy-primary routes, public APIs, financial reconciliation and concurrent postings still require runtime tests.');
        return self::SUCCESS;
    }
}
