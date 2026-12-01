<?php
namespace App\Http\Controllers\Authority\Admin\Businesses\AccessControl;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\Request;
class BusinessAccessController extends Controller
{
    public function index(Request $request)
    {
        $q=Business::with('category');
        if ($request->filled('search')) $q->where('name','like','%'.mb_substr($request->query('search'),0,100).'%');
        return view('authority.admin.businesses.access-control.index',['records'=>$q->orderBy('name')->paginate(20)->withQueryString()]);
    }
}
