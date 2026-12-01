<?php
namespace App\Http\Controllers\Authority\Admin\Businesses\Directory;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\Request;
class BusinessController extends Controller
{
    public function index(Request $request)
    {
        $query=Business::with(['category','owner'])->latest('id');
        $list=app(\App\Services\Authority\Admin\Shared\Lists\AuthorityListService::class);
        $list->filter($query,$request,[
            'id'=>['number','id'],'business'=>['textAny',['name','domain']],
            'category'=>['relation','category','name'], 'approval'=>['exact','approval_status'],
            'status'=>['bool','is_active']
        ]);
        if($response=$list->export($query,$request,[
            'id'=>['label'=>'ID'],'name'=>['label'=>'Business'],'domain'=>['label'=>'Domain'],
            'category.name'=>['label'=>'Category'],'approval_status'=>['label'=>'Approval'],
            'is_active'=>['label'=>'Active']
        ],'Businesses'))return $response;
        return view('authority.admin.businesses.directory.index',[
            'records'=>$query->paginate($list->perPage($request,20))->withQueryString()
        ]);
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
