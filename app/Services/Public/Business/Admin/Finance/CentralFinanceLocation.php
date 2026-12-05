<?php
namespace App\Services\Public\Business\Admin\Finance;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,DocumentLocation};
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

/** Location attribution only; accounts and liquidity remain business-wide. */
final class CentralFinanceLocation
{
    public function __construct(private BranchAccess $access,private DocumentLocation $locations) {}
    public function assertAccess(Business $business,BusinessUser $actor): void
    {
        abort_unless((int)$actor->business_id===(int)$business->id,403);
        // Historical inactive branches must not turn a restricted user into a central finance user.
        abort_unless($this->access->global($business,$actor)||DB::table('branches')->where('business_id',$business->id)->count()===1,403,'Business-wide financial access is required.');
        abort_unless($this->access->allowed($business,$actor)->isNotEmpty(),403);
    }
    public function identity(Business $business,BusinessUser $actor,array $data): array
    {
        $this->assertAccess($business,$actor);
        return ['branch_id'=>($data['finance_scope']??'central')==='selected'?$this->locations->selectedBranch($business,$actor):null];
    }
    public function validate(Business $business,object $document): void
    {
        if($document->branch_id!==null&&!$this->access->active($business)->whereKey($document->branch_id)->exists())throw ValidationException::withMessages(['branch_id'=>'Financial document branch is unavailable.']);
    }
    public function authorize(Business $business,BusinessUser $actor,object $document,bool $submission): void
    {
        $this->assertAccess($business,$actor);
        if($document->branch_id===null)return;
        $this->validate($business,$document);
        abort_unless($this->access->allowed($business,$actor)->contains('id',(int)$document->branch_id),403);
        if($submission)$this->locations->assertCurrent($business,$actor,$document);
    }
}
