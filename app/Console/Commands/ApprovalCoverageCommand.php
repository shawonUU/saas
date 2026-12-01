<?php
namespace App\Console\Commands;

use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalScopeResolver;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/** Diagnostic only: discover write routes that cannot be mapped to an approval scope. */
class ApprovalCoverageCommand extends Command
{
    protected $signature = 'approval:coverage {--strict : Exit with error if any write route has no approval scope}';
    protected $description = 'Audit Business Admin write routes for Module/Menu/Child Menu approval coverage (read only)';

    public function handle(ApprovalScopeResolver $resolver): int
    {
        $mapped=0; $unmapped=[]; $excluded=[];
        foreach (Route::getRoutes() as $route) {
            $name=(string)$route->getName();
            if (!str_starts_with($name,'business.admin.') || str_starts_with($name,'business.admin.approval.')) continue;
            foreach (array_intersect($route->methods(), ['POST','PUT','PATCH','DELETE']) as $method) {
                $action=$resolver->action($name, $method);
                if ($action===null) { $excluded[]=$method.' '.$name; continue; }
                $request=Request::create('http://localhost/dashboard',$method);
                $request->setRouteResolver(fn()=>$route);
                if ($resolver->forRequest($request)) $mapped++;
                else $unmapped[]=$method.' '.$name;
            }
        }
        $this->line("Covered Business Admin write routes: {$mapped}");
        $this->line('Excluded non-posting routes: '.count($excluded));
        $this->line('UNMAPPED write routes: '.count($unmapped));
        foreach ($unmapped as $name) $this->warn('UNMAPPED: '.$name);
        $this->line('WARNING: this static route scan cannot verify source-level side effects, external APIs, or public storefront routes.');
        if ($unmapped && $this->option('strict')) return self::FAILURE;
        return self::SUCCESS;
    }
}
