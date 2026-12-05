<?php

namespace App\Http\Controllers\Public\Business\Admin\Sales\Settings\PosSettings;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Sales\Settings\PosSettings\PosSettingsService;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,DocumentLocation};
use App\Services\Public\Business\Admin\Sales\Settings\PosSettings\BranchPosSettingsApprovalService;

class PosSettingsController extends Controller
{
    public function index(Request $request, Access $access, PosSettingsService $settings, BusinessNavigation $navigation): View
    {
        $data = $access->check($request, 'sales', 'settings', 'pos-settings');
        if (! $this->restaurantPosEnabled($data['business'], $navigation)) {
            $data['module'] = $data['modules']->firstWhere('slug', 'sales');
            $data['menu'] = $data['module']->menus->firstWhere('slug', 'settings');
            $data['child'] = $data['menu']->children->firstWhere('slug', 'pos-settings');
            $data['child']->loadMissing('menu.module');

            return view('public.business.admin.feature', $data);
        }
        $data['permissions'] = $access->permissions($data, 'sales', 'settings', 'pos-settings');
        $branchId=app(DocumentLocation::class)->selectedBranch($data['business'],$data['user']);
        $data['posBranch']=app(BranchAccess::class)->active($data['business'])->findOrFail($branchId);
        $data['posHasOverride']=$settings->override($data['business'],$branchId)!==null;
        $data['restaurantPosSettings'] = $settings->forBranch($data['business'],$branchId);
        $data['posFormVersion']=app(BranchPosSettingsApprovalService::class)->formVersion($data['business'],$branchId);
        $data['posPendingChange']=DB::table('branch_pos_setting_requests')->where('business_id',$data['business']->id)->where('branch_id',$branchId)->where('approval_status','Pending')->first();

        return view('public.business.admin.sales.settings.pos-settings.index', $data);
    }

    public function update(Request $request, Access $access, BranchPosSettingsApprovalService $settings, BusinessNavigation $navigation): RedirectResponse
    {
        $data = $access->check($request, 'sales', 'settings', 'pos-settings', 'update');
        abort_unless($this->restaurantPosEnabled($data['business'], $navigation), 403);
        $branchId=app(DocumentLocation::class)->selectedBranch($data['business'],$data['user']);
        $validated = $request->validate([
            'branch_id'=>[app(BranchAccess::class)->multiple($data['business'])?'required':'nullable','integer','min:1'],
            'inherit_default'=>'sometimes|boolean',
            'settings_version'=>[app(BranchAccess::class)->multiple($data['business'])?'required':'nullable','string','size:64'],
            'restaurant_pos' => 'required|array:kitchen_mode,auto_send_to_kitchen,default_service|required_array_keys:kitchen_mode,auto_send_to_kitchen,default_service',
            'restaurant_pos.kitchen_mode' => 'required|string|in:off,optional,required',
            'restaurant_pos.auto_send_to_kitchen' => 'required|boolean',
            'restaurant_pos.default_service' => 'required|string|in:takeaway,dine_in,delivery',
        ], [
            'restaurant_pos.required' => t('Choose the kitchen mode, automatic kitchen sending and default service.', 'কিচেনের ধরন, স্বয়ংক্রিয়ভাবে কিচেনে পাঠানো এবং ডিফল্ট সেবা নির্বাচন করুন।'),
            'restaurant_pos.array' => t('Choose only the available restaurant POS settings.', 'রেস্টুরেন্ট পসের নির্ধারিত সেটিংসগুলোই নির্বাচন করুন।'),
            'restaurant_pos.required_array_keys' => t('Choose the kitchen mode, automatic kitchen sending and default service.', 'কিচেনের ধরন, স্বয়ংক্রিয়ভাবে কিচেনে পাঠানো এবং ডিফল্ট সেবা নির্বাচন করুন।'),
            'restaurant_pos.kitchen_mode.in' => t('Choose Off, Optional or Required for kitchen tracking.', 'কিচেন ট্র্যাকিংয়ের জন্য বন্ধ, ঐচ্ছিক বা বাধ্যতামূলক নির্বাচন করুন।'),
            'restaurant_pos.auto_send_to_kitchen.boolean' => t('Choose whether billing sends items to the kitchen.', 'বিল নিশ্চিত করলে খাবার কিচেনে যাবে কি না নির্বাচন করুন।'),
            'restaurant_pos.default_service.in' => t('Choose Counter / Takeaway, Dine-in or Delivery as the default service.', 'ডিফল্ট সেবা হিসেবে কাউন্টার / টেকঅ্যাওয়ে, ডাইন-ইন বা ডেলিভারি নির্বাচন করুন।'),
        ]);
        abort_unless((int)($validated['branch_id']??$branchId)===$branchId,409,'Branch changed. Reload the settings page.');
        $change=$settings->submit($data['business'],$data['user'],$branchId,$validated['restaurant_pos'],(bool)($validated['inherit_default']??false),$validated['settings_version']??null);

        return redirect()->route('business.admin.sales.settings.pos-settings.index', ['business' => $data['business']->domain])
            ->with('success',$change->approval_status==='Approved'?t('POS settings updated.', 'পস সেটিংস আপডেট হয়েছে।'):t('POS settings change is pending approval. Current settings remain effective.','পস সেটিংস পরিবর্তন অনুমোদনের অপেক্ষায়। বর্তমান সেটিংস কার্যকর থাকবে।'));
    }

    private function restaurantPosEnabled(Business $business, BusinessNavigation $navigation): bool
    {
        return $navigation->forBusiness($business)->firstWhere('slug', 'sales')?->menus->contains('slug', 'restaurant-pos') ?? false;
    }
}
