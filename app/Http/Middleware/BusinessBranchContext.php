<?php
namespace App\Http\Middleware;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Unported operational routes remain business-wide, only in the original workspace. */
class BusinessBranchContext
{
    public function handle(Request $request,Closure $next): Response
    {
        $business=$request->attributes->get('current_business');$actor=Auth::guard('business_admin')->user();$access=app(BranchAccess::class);
        abort_unless($business instanceof Business&&$actor instanceof BusinessUser&&(int)$actor->business_id===(int)$business->id,403);
        abort_unless($access->ready(),503,'Run the branch migration first.');
        $allowed=$access->allowed($business,$actor);abort_if($allowed->isEmpty(),403,'No active branch has been assigned. Contact the business owner.');
        $key=$access->sessionKey($business,$actor);$saved=$request->session()->get($key);$selected=$allowed->firstWhere('id',$saved)??$allowed->firstWhere('id',$access->employeePreference($business,$actor))??$allowed->first();
        $request->session()->put($key,(int)$selected->id);$request->attributes->set('current_branch',$selected);$request->attributes->set('available_branches',$allowed);
        $dayStatus=app(\App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BranchDayService::class)->status($business,(int)$selected->id);
        $request->attributes->set('branch_day_status',$dayStatus);
        $multiple=$access->multiple($business);$request->attributes->set('multiple_branches',$multiple);
        $name=(string)$request->route()?->getName();
        $policy=\App\Services\Public\Business\Admin\Configurations\Branch\BranchRoutePolicy::classify($name);
        $scoped=$policy==='scoped';$management=$policy==='management';$safe=$scoped||$policy==='personal';
        if(in_array($name,['business.admin.finance.ledger.journal-entries.manual.index','business.admin.finance.ledger.journal-entries.manual.store','business.admin.finance.banking.bank-transfers.index','business.admin.finance.banking.bank-transfers.store','business.admin.finance.financial-reports.balance-sheet.index'],true))app(\App\Services\Public\Business\Admin\Finance\CentralFinanceLocation::class)->assertAccess($business,$actor);
        if((str_starts_with($name,'business.admin.sales.restaurant-pos.')||str_starts_with($name,'business.admin.restaurant.kitchen-display.'))&&$request->headers->has('X-Branch-Context')&&(string)$request->header('X-Branch-Context')!==(string)$selected->id)abort(409,'Branch changed. Reload this workspace.');
        if($multiple){
            if($management)$access->assertBusinessWide($business,$actor);
            elseif(!$safe){$access->assertBusinessWide($business,$actor);abort_unless($selected->is_default,403,'This feature is not branch-aware yet. Switch to the primary branch for the existing business-wide workspace.');}
            if($scoped&&!in_array($request->method(),['GET','HEAD','OPTIONS'],true)&&(string)$request->input('branch_context_id')!==(string)$selected->id)throw ValidationException::withMessages(['branch_context_id'=>'Branch changed. Reload the form before submitting.']);
        }
        return $next($request);
    }
}
