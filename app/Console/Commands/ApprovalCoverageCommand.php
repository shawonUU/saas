<?php
namespace App\Console\Commands;

use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalScopeResolver;
use App\Services\Public\Business\Admin\Settings\Notifications\NotificationRoutes;
use App\Services\Public\Business\Admin\Sales\Quotations\QuotationAvailability;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/** Diagnostic only: discover write routes that cannot be mapped to an approval scope. */
class ApprovalCoverageCommand extends Command
{
    protected $signature = 'approval:coverage {--strict : Exit with error if any write route has no approval scope} {--document-only : Fail when any mapped write route is still outside the document registry}';
    protected $description = 'Audit Business Admin write routes for Module/Menu/Child Menu approval coverage (read only)';

    public function handle(ApprovalScopeResolver $resolver): int
    {
        $mapped=0; $unmapped=[]; $excluded=[]; $disabled=[]; $document=[];$legacy=[];$registry=\App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry::routes();
        $notificationWrites = array_merge(NotificationRoutes::personalWrites(), NotificationRoutes::managementWrites());
        foreach (Route::getRoutes() as $route) {
            $name=(string)$route->getName();
            if (!str_starts_with($name,'business.admin.') || str_starts_with($name,'business.admin.approval.')) continue;
            foreach (array_intersect($route->methods(), ['POST','PUT','PATCH','DELETE']) as $method) {
                if($name==='business.admin.branch-context.switch'||in_array($name,$notificationWrites,true)){$excluded[]=$method.' '.$name;continue;}
                $action=$resolver->action($name, $method);
                if ($action===null) { $excluded[]=$method.' '.$name; continue; }
                if ($reason=QuotationAvailability::disabledReason($route)) { $disabled[]=$method.' '.$name.' — '.$reason; continue; }
                $request=Request::create('http://localhost/dashboard',$method);
                $request->setRouteResolver(fn()=>$route);
                if ($resolver->forRequest($request)) { $mapped++; if(in_array($name,$registry,true))$document[]=$method.' '.$name;else $legacy[]=$method.' '.$name; }
                else $unmapped[]=$method.' '.$name;
            }
        }
        $this->line("Covered Business Admin write routes: {$mapped}");
        $this->line('Excluded non-posting routes: '.count($excluded));
        $this->line('Disabled feature write routes: '.count($disabled));
        foreach ($disabled as $name) $this->line('DISABLED: '.$name);
        $this->line('UNMAPPED write routes: '.count($unmapped));
        foreach ($unmapped as $name) $this->warn('UNMAPPED: '.$name);
        $this->line('Document-registered write routes: '.count($document));
        $this->line('Mapped routes outside document registry: '.count($legacy));
        if($this->option('document-only'))foreach($legacy as $name)$this->warn('REVIEW: '.$name);
        if($this->option('document-only')&&($unmapped||$legacy))return self::FAILURE;
        $this->line('WARNING: this static route scan cannot verify source-level side effects, external APIs, or public storefront routes.');
        if ($unmapped && $this->option('strict')) return self::FAILURE;
        return self::SUCCESS;
    }
}
