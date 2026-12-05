<?php
namespace App\Services\Public\Business\Admin\Configurations\Approval;

use App\Models\Business;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Explicit allowlist for document-based master data changes (Phases 5A and 5B). */
final class MasterDataRegistry
{
    public const MODELS = [
        'branch' => ['model'=>\App\Models\Public\Business\Admin\Configurations\Branch\Branch::class,'table'=>'branches'],
        'warehouse' => ['model'=>\App\Models\Configurations\Warehouse::class,'table'=>'warehouses'],
        'customers' => ['model'=>\App\Models\BusinessCustomer::class,'table'=>'business_customers'],
        'suppliers' => ['model'=>\App\Models\Configurations\Supplier::class,'table'=>'config_suppliers'],
        'units' => ['model'=>\App\Models\Configurations\Unit::class,'table'=>'config_units'],
        'sizes' => ['model'=>\App\Models\Configurations\Size::class,'table'=>'config_sizes'],
        'colors' => ['model'=>\App\Models\Configurations\Color::class,'table'=>'config_colors'],
        'brands' => ['model'=>\App\Models\Configurations\Brand::class,'table'=>'config_brands'],
        'categories' => ['model'=>\App\Models\Configurations\Category::class,'table'=>'config_categories'],
        'sub-categories' => ['model'=>\App\Models\Configurations\SubCategory::class,'table'=>'config_sub_categories'],
        'taxes' => ['model'=>\App\Models\Configurations\Tax::class,'table'=>'config_taxes'],
        'currencies' => ['model'=>\App\Models\Configurations\Currency::class,'table'=>'config_currencies'],
        'payment-methods' => ['model'=>\App\Models\Configurations\PaymentMethod::class,'table'=>'config_payment_methods'],
        'shipping-methods' => ['model'=>\App\Models\Configurations\ShippingMethod::class,'table'=>'config_shipping_methods'],
        'dining-areas' => ['model'=>\App\Models\Configurations\DiningArea::class,'table'=>'config_dining_areas'],
        'tables' => ['model'=>\App\Models\Configurations\DiningTable::class,'table'=>'config_dining_tables'],
        'kitchen-stations' => ['model'=>\App\Models\Configurations\KitchenStation::class,'table'=>'config_kitchen_stations'],
        'modifiers' => ['model'=>\App\Models\Public\Business\Admin\Configurations\Modifiers\Modifier::class,'table'=>'config_modifiers'],
        'campaigns' => ['model'=>\App\Models\Retail\Campaign::class,'table'=>'campaigns'],
    ];
    public static function definition(string $slug): array
    {
        return self::MODELS[$slug] ?? throw ValidationException::withMessages(['approval'=>'Unknown master data type.']);
    }
    public static function action(string $slug): string
    {
        self::definition($slug);
        return $slug==='campaigns'?'ecommerce.online-marketing.campaigns.change':'configurations.'.$slug.'.change';
    }
    public static function operations(string $slug): array
    {
        self::definition($slug);
        return in_array($slug,['campaigns','branch','warehouse'],true)?['create','update']:['create','update','delete'];
    }
    public static function routes(): array
    {
        $routes=[];
        foreach(array_keys(self::MODELS) as $slug){
            if($slug==='campaigns'){
                $routes[]='business.admin.ecommerce.online-marketing.campaigns.store';
                $routes[]='business.admin.ecommerce.online-marketing.campaigns.toggle';
                continue;
            }
            foreach(in_array($slug,['branch','warehouse'],true)?['store','update']:['store','update','destroy'] as $operation)$routes[]='business.admin.configurations.'.$slug.'.'.$operation;
            if($slug==='warehouse')foreach(['store','update'] as $operation)$routes[]='business.admin.settings.locations.warehouses.'.$operation;
        }
        return $routes;
    }
    public static function tables(): array {return array_column(self::MODELS,'table');}
    public static function rules(Business $business,string $slug,?int $id=null): array
    {
        return match($slug) {
            'branch' => [
                'code'=>['required','alpha_dash','max:30',Rule::unique('branches','code')->where('business_id',$business->id)->ignore($id)],
                'name'=>'required|string|max:255','name_bn'=>'nullable|string|max:255','address'=>'nullable|string|max:1000','phone'=>'nullable|string|max:40','is_active'=>'required|boolean',
            ],
            'warehouse' => [
                'code'=>['required','alpha_dash','max:30',Rule::unique('warehouses','code')->where('business_id',$business->id)->ignore($id)],
                'name'=>'required|string|max:255','branch_id'=>['required','integer',Rule::exists('branches','id')->where('business_id',$business->id)->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')],'is_active'=>'required|boolean',
            ],
            'customers' => [
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
            'email' => ['nullable', 'email:rfc', 'max:255', Rule::unique('business_customers', 'email')->where('business_id', $business->id)->ignore($id)],
            'address' => 'nullable|string|max:2000',
            'address_bn' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:2000',
            'is_active' => 'required|boolean',
        ],
            'suppliers' => [
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
            'email' => 'nullable|email:rfc|max:255',
            'address' => 'nullable|string|max:2000',
            'address_bn' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:2000',
            'is_active' => 'required|boolean',
        ],
            'units' => [
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'symbol' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'is_active' => 'required|boolean',
        ],
            'sizes' => [
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'is_active' => 'required|boolean',
        ],
            'colors' => [
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'hex_code' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'description' => 'nullable|string|max:2000',
            'is_active' => 'required|boolean',
        ],
            'brands' => [
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'is_active' => 'required|boolean',
        ],
            'categories' => [
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'is_active' => 'required|boolean',
        ],
            'sub-categories' => [
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'category_id' => ['required', 'integer', Rule::exists('config_categories', 'id')->where('business_id', $business->id)->whereNull('deleted_at')->where('is_active', true)->where('approval_status','Approved')],
            'description' => 'nullable|string|max:2000',
            'is_active' => 'required|boolean',
        ],
            'taxes' => [
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'rate' => 'required|numeric|min:0|max:100',
            'calculation_type' => 'required|in:exclusive,inclusive',
            'description' => 'nullable|string|max:2000',
            'is_active' => 'required|boolean',
        ],
            'currencies' => [
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/', Rule::unique('config_currencies', 'currency_code')->where('business_id', $business->id)->whereNull('deleted_at')->ignore($id)],
            'symbol' => 'required|string|max:20',
            'exchange_rate' => 'required|numeric|min:0|max:999999999',
            'is_default' => 'required|boolean',
            'is_active' => 'required|boolean',
        ],
            'payment-methods' => [
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'method_type' => 'required|in:cash,card,bank,mobile,other',
            'details' => 'nullable|string|max:2000',
            'is_active' => 'required|boolean',
        ],
            'shipping-methods' => [
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'charge' => 'required|numeric|min:0|max:999999999',
            'estimated_days' => 'nullable|integer|min:0|max:1000000',
            'description' => 'nullable|string|max:2000',
            'is_active' => 'required|boolean',
        ],
            'dining-areas' => [
                'branch_id'=>['required','integer',Rule::exists('branches','id')->where('business_id',$business->id)->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')],
                'name'=>'required|string|max:255','name_bn'=>'nullable|string|max:255',
                'description'=>'nullable|string|max:2000','is_active'=>'required|boolean',
            ],
            'kitchen-stations' => [
                'name'=>'required|string|max:255','name_bn'=>'nullable|string|max:255',
                'description'=>'nullable|string|max:2000','is_active'=>'required|boolean',
            ],
            'tables' => [
                'branch_id'=>['required','integer',Rule::exists('branches','id')->where('business_id',$business->id)->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')],
                'name'=>'required|string|max:255','name_bn'=>'nullable|string|max:255',
                'description'=>'nullable|string|max:2000','is_active'=>'required|boolean',
                'dining_area_id'=>['required','integer',Rule::exists('config_dining_areas','id')->where('business_id',$business->id)->where('is_active',true)->where('approval_status','Approved')->whereNull('deleted_at')],
                'capacity'=>'required|integer|min:1|max:1000',
            ],
            'modifiers' => [
                'name'=>'required|string|max:255','name_bn'=>'nullable|string|max:255',
                'price'=>'required|numeric|decimal:0,2|min:0|max:999999999','is_active'=>'required|boolean',
                'product_id'=>['nullable','integer',Rule::exists('products','id')->where('business_id',$business->id)->where('is_ingredient',false)->whereNull('deleted_at')],
            ],
            'campaigns' => [
                'name'=>'required|string|max:255','banner_text'=>'nullable|string|max:255',
                'coupon_code'=>['nullable','string',Rule::exists('discounts','code')->where('business_id',$business->id)],
                'starts_at'=>'nullable|date','ends_at'=>'nullable|date|after:starts_at','is_active'=>'required|boolean',
            ],
            default => throw ValidationException::withMessages(['approval'=>'Unknown master data type.']),
        };
    }
    public static function validate(Business $business,string $slug,array $data,?int $id=null): array
    {
        if($slug==='customers')$data['email']=isset($data['email'])&&is_string($data['email'])?(trim($data['email'])!==''?mb_strtolower(trim($data['email'])):null):($data['email']??null);
        if($slug==='currencies'&&isset($data['currency_code'])&&is_string($data['currency_code']))$data['currency_code']=strtoupper(trim($data['currency_code']));
        if(in_array($slug,['branch','warehouse'],true)&&isset($data['code'])&&is_string($data['code']))$data['code']=strtoupper(trim($data['code']));
        $data=Validator::make($data,self::rules($business,$slug,$id))->validate();
        $data['is_active']=(bool)$data['is_active'];
        if(in_array($slug,['branch','warehouse'],true)){
            if(!$data['is_active'])throw ValidationException::withMessages(['is_active'=>'Location deactivation requires the later dependency-management phase.']);
            if($id){$old=\Illuminate\Support\Facades\DB::table(self::definition($slug)['table'])->where('business_id',$business->id)->where('id',$id)->first();
                if(!$old||$old->code!==$data['code']||($slug==='warehouse'&&(int)$old->branch_id!==(int)$data['branch_id']))throw ValidationException::withMessages(['code'=>'Location code and warehouse branch are immutable.']);}
            if(!$id&&$data['code']==='MAIN')throw ValidationException::withMessages(['code'=>'MAIN is reserved for the primary location.']);
        }
        if(in_array($slug,['dining-areas','tables'],true)){
            if($id){$old=\Illuminate\Support\Facades\DB::table(self::definition($slug)['table'])->where('business_id',$business->id)->where('id',$id)->first();
                if(!$old||(int)$old->branch_id!==(int)$data['branch_id'])throw ValidationException::withMessages(['branch_id'=>'Dining branch is immutable.']);}
            if($slug==='tables'&&!\Illuminate\Support\Facades\DB::table('config_dining_areas')->where('business_id',$business->id)->where('branch_id',$data['branch_id'])->where('id',$data['dining_area_id'])->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->exists())throw ValidationException::withMessages(['dining_area_id'=>'Choose an approved dining area in this branch.']);
        }
        if($slug==='modifiers'){
            $data['name']=trim($data['name']);
            $data['product_id']=$data['product_id']??null;
        }
        if($slug==='campaigns')foreach(['starts_at','ends_at'] as $field){
            $data[$field]=empty($data[$field])?null:\Illuminate\Support\Carbon::parse($data[$field])->format('Y-m-d H:i:s');
        }
        if($slug==='currencies')$data['is_default']=(bool)$data['is_default'];
        return $data;
    }
}
