<?php
namespace App\Http\Controllers\Public\Business\Admin\Ecommerce\OnlineMarketing;
use App\Http\Controllers\Controller;
use App\Models\Retail\Campaign;
use App\Models\Retail\AbandonedCart;
use App\Models\Sales\Discount;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
class MarketingController extends Controller {
 public function campaigns(Request $r,Access $a){$v=$a->check($r,'ecommerce','online-marketing','campaigns');$v['records']=Lists::page(Campaign::where('business_id',$v['business']->id)->whereNull('deleted_at'),$r,['id'=>'number','name'=>'text','coupon_code'=>'text','is_active'=>'number','approval_status'=>'text','starts_at'=>'date','ends_at'=>'date']);$v['coupons']=Discount::where('business_id',$v['business']->id)->get();$v['permissions']=$a->permissions($v,'ecommerce','online-marketing','campaigns');$v['pendingChanges']=app(MasterDataApprovalService::class)->pendingChanges($v['business'],'campaigns',$v['records']->pluck('id')->all());return view('public.business.admin.retail.marketing.campaigns',$v);}
 public function store(Request $r,Access $a,MasterDataApprovalService $service){$v=$a->check($r,'ecommerce','online-marketing','campaigns','create');$doc=$service->submit($v['business'],$v['user'],'campaigns','create',$r->all());return back()->with('success',$service->message($doc));}
 public function toggle(Request $r,string $business,int $record,Access $a,MasterDataApprovalService $service){$v=$a->check($r,'ecommerce','online-marketing','campaigns','update');$doc=$service->toggleCampaign($v['business'],$v['user'],$record);return back()->with('success',$service->message($doc));}
 public function abandoned(Request $r,Access $a){$v=$a->check($r,'ecommerce','online-marketing','abandoned-carts');$v['records']=Lists::page(AbandonedCart::where('business_id',$v['business']->id)->where('status','abandoned'),$r,['id'=>'number','customer_name'=>'text','customer_phone'=>'text','subtotal'=>'number','created_at'=>'date']);return view('public.business.admin.retail.marketing.abandoned',$v);}
}
