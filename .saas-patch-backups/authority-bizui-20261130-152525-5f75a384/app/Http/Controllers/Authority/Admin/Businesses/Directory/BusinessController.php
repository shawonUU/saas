<?php
namespace App\Http\Controllers\Authority\Admin\Businesses\Directory;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\Request;
class BusinessController extends Controller
{
    public function index(Request $request)
    {
        $q=Business::with(['category','owner']);
        if ($request->filled('search')) {
            $s=mb_substr(trim($request->query('search')),0,100);
            $q->where(fn($query)=>$query->where('name','like','%'.$s.'%')->orWhere('domain','like','%'.$s.'%'));
        }
        if (in_array($request->query('status'),['Approved','Pending','Rejected','Cancelled'],true))
            $q->where('approval_status',$request->query('status'));
        return view('authority.admin.businesses.directory.index',['records'=>$q->latest('id')->paginate(20)->withQueryString()]);
    }
    public function update(Request $request,int $record)
    {
        $business=Business::findOrFail($record);
        $data=$request->validate(['approval_status'=>['required','in:Approved,Pending,Rejected,Cancelled'],'is_active'=>['required','boolean']]);
        $key=(!$data['is_active'] || $data['approval_status']!=='Approved') ? 'business.suspend' : 'business.approve';
        abort_unless(app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class)
            ->extra(\Illuminate\Support\Facades\Auth::guard('authority')->user(),$key),403);
        $business->update($data);
        return back()->with('success',t('Business status updated.','বিজনেস স্ট্যাটাস আপডেট হয়েছে।'));
    }
}
