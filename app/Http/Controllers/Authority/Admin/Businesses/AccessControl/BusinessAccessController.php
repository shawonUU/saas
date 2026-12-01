<?php
namespace App\Http\Controllers\Authority\Admin\Businesses\AccessControl;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\Request;
class BusinessAccessController extends Controller
{
    public function index(Request $request)
    {
        $query=Business::with('category')->orderBy('name');
        $list=app(\App\Services\Authority\Admin\Shared\Lists\AuthorityListService::class);
        $list->filter($query,$request,[
            'id'=>['number','id'],'business'=>['textAny',['name','domain']],
            'category'=>['relation','category','name']
        ]);
        if($response=$list->export($query,$request,[
            'id'=>['label'=>'ID'],'name'=>['label'=>'Business'],
            'domain'=>['label'=>'Domain'],'category.name'=>['label'=>'Category']
        ],'Business Access'))return $response;
        return view('authority.admin.businesses.access-control.index',[
            'records'=>$query->paginate($list->perPage($request,20))->withQueryString()
        ]);
    }
}
