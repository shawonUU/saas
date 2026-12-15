<?php

namespace App\Http\Controllers\Public\Business\Admin\Settings\Integrations\ApiKeys;

use App\Http\Controllers\Controller;
use App\Models\Retail\Integration;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Logistics\Courier\CourierBooking\Redx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class IntegrationController extends Controller
{
    public function index(Request $request, Access $access)
    {
        $v=$access->check($request,'settings','integrations','api-keys');
        $v['integrations']=Integration::where('business_id',$v['business']->id)->get()->keyBy('provider');
        $v['canUpdate']=$access->permissions($v,'settings','integrations','api-keys')['update']??false;
        return view('public.business.admin.retail.integrations.index',$v);
    }

    public function store(Request $request, Access $access)
    {
        $v=$access->check($request,'settings','integrations','api-keys','update');
        $input=$request->validate([
            'provider'=>'required|in:sslcommerz,pathao,redx',
            'is_active'=>'required|boolean','sandbox'=>'required|boolean',
            'store_id'=>'nullable|string|max:120','store_password'=>'nullable|string|max:200',
            'client_id'=>'nullable|string|max:200','client_secret'=>'nullable|string|max:200',
            'username'=>'nullable|string|max:200','password'=>'nullable|string|max:200',
            'pathao_store_id'=>'nullable|integer|min:1',
            'sender_name'=>'nullable|string|max:255','sender_phone'=>'nullable|string|max:40',
            'access_token'=>'nullable|string|max:2048','pickup_store_id'=>'nullable|integer|min:1',
        ]);
        $row=Integration::firstOrNew(['business_id'=>$v['business']->id,'provider'=>$input['provider']]);
        $settings=$row->exists?($row->settings??[]):[];
        // Secrets are never rendered back into password fields and blank inputs preserve old values.
        foreach(['store_id','store_password','client_id','client_secret','username','password','pathao_store_id','sender_name','sender_phone','access_token','pickup_store_id'] as $key){
            if(isset($input[$key])&&$input[$key]!=='') $settings[$key]=$input[$key];
        }
        $settings['sandbox']=(bool)$input['sandbox'];
        $required=match($input['provider']) {
            'sslcommerz'=>['store_id','store_password'],
            'pathao'=>['client_id','client_secret','username','password','pathao_store_id','sender_name','sender_phone'],
            'redx'=>['access_token','pickup_store_id'],
        };
        if($input['is_active'])foreach($required as $key){
            if(empty($settings[$key]))throw ValidationException::withMessages([$key=>t('Required to activate integration.','ইন্টিগ্রেশন চালু করতে প্রয়োজন।')]);
        }
        $row->fill(['settings'=>$settings,'is_active'=>(bool)$input['is_active']])->save();
        return back()->with('success',t('Provider settings saved.','প্রোভাইডার সেটিংস সংরক্ষিত হয়েছে।'));
    }

    public function test(Request $request, Access $access, Redx $redx)
    {
        $v=$access->check($request,'settings','integrations','api-keys','update');
        $input=$request->validate(['provider'=>'required|in:redx,pathao']);
        if($input['provider']==='redx') $success=$redx->check($v['business']);
        else {
            $i=Integration::where('business_id',$v['business']->id)->where('provider','pathao')->where('is_active',true)->firstOrFail();
            $settings=$i->settings;
            $base=!empty($settings['sandbox'])?'https://courier-api-sandbox.pathao.com':'https://api-hermes.pathao.com';
            $response=Http::acceptJson()->timeout(15)->post($base.'/aladdin/api/v1/issue-token',[
                'client_id'=>$settings['client_id'],'client_secret'=>$settings['client_secret'],
                'username'=>$settings['username'],'password'=>$settings['password'],'grant_type'=>'password',
            ]);
            $success=$response->successful()&& (bool)($response->json('access_token')??$response->json('data.access_token'));
        }
        return back()->with($success?'success':'error',$success?t('Connection verified.','সংযোগ সফল।'):t('Connection test failed. Check credentials/environment.','সংযোগ পরীক্ষা ব্যর্থ। তথ্য ও environment যাচাই করুন।'));
    }
}
