<?php
namespace App\Http\Controllers\Public\Business\Public\Ecommerce\Account\Notifications;
use App\Http\Controllers\Controller;
use App\Services\Public\Business\Public\Ecommerce\Account\Notifications\CustomerOrderNotifications;
use Illuminate\Http\Request;
final class NotificationsController extends Controller
{
    public function index(Request $r,CustomerOrderNotifications $service){$business=$r->attributes->get('current_business');$customer=$r->user('business_customer');$q=$service->visible($business,$customer);$unread=(clone $q)->whereNull('n.read_at')->count();$notices=$q->when($r->query('status')==='unread',fn($q)=>$q->whereNull('n.read_at'))->orderByDesc('n.id')->paginate(20,['n.*'])->withQueryString();return view('public.business.public.ecommerce.account.notifications',compact('business','customer','unread','notices'));}
    public function read(Request $r,CustomerOrderNotifications $service,string $business,int $notice){$q=$service->visible($r->attributes->get('current_business'),$r->user('business_customer'))->where('n.id',$notice);abort_unless((clone $q)->exists(),404);$q->whereNull('n.read_at')->update(['read_at'=>now()]);return back();}
    public function readAll(Request $r,CustomerOrderNotifications $service){$service->visible($r->attributes->get('current_business'),$r->user('business_customer'))->whereNull('n.read_at')->update(['read_at'=>now()]);return back();}
}
