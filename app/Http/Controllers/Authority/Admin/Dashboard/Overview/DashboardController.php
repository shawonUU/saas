<?php
namespace App\Http\Controllers\Authority\Admin\Dashboard\Overview;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\SubscriptionPlan;
use App\Models\AuthorityUser;
class DashboardController extends Controller
{
    public function index()
    {
        return view('authority.admin.dashboard.overview.index',[
            'businesses'=>Business::count(),'pending'=>Business::where('approval_status','Pending')->count(),
            'categories'=>BusinessCategory::count(),'plans'=>SubscriptionPlan::count(),
            'staff'=>AuthorityUser::count(),
        ]);
    }
}
