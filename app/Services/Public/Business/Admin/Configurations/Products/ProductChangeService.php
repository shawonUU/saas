<?php
namespace App\Services\Public\Business\Admin\Configurations\Products;

use App\Models\Business;
use App\Models\Configurations\{Product,Variant,RecipeItem};
use App\Services\Public\Business\Admin\Configurations\Approval\CatalogApprovalService;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BusinessDateService;
use Illuminate\Support\Facades\{DB,Validator,Storage};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ProductChangeService
{
    private const FIELDS=['name','name_bn','sku','barcode','description','specifications','image_url','price','compare_at_price','cost','category_id','sub_category_id','brand_id','unit_id','track_stock','is_active','kitchen_station_id','is_ingredient','approval_status'];
    private const VARIANT_FIELDS=['id','sku','barcode','size_id','color_id','price','cost','image_path','is_active','approval_status','deleted_at'];
    private function fail(string $message,string $field='approval'): never {throw ValidationException::withMessages([$field=>$message]);}
    private function product(Business $b,int $id): Product {return Product::where('business_id',$b->id)->lockForUpdate()->findOrFail($id);}
    private function variants(Business $b,Product $p) {return Variant::where('business_id',$b->id)->where('product_id',$p->id)->whereNull('deleted_at')->orderBy('id')->lockForUpdate()->get();}
    private function values(Business $b,Product $p): array {return ['product'=>$p->only(self::FIELDS),'variants'=>$this->variants($b,$p)->map(fn($v)=>$v->only(self::VARIANT_FIELDS))->all()];}
    public function target(Business $b,object $d): array {return $this->values($b,$this->product($b,(int)$d->record_id));}
    private function existingChange(Business $b,Product $p): void {
        if(DB::table('catalog_change_requests')->where('business_id',$b->id)->where('pending_key','product:'.$p->id)->exists())$this->fail('This product already has a pending change.');
        if(DB::table('catalog_change_requests')->where('business_id',$b->id)->where('scope','products')->where('record_id',$p->id)->where('operation','create')->where('approval_status','!=','Approved')->exists())$this->fail('Only approved products may be changed.');
    }
    private function rules(array $input, Business $business, ?Product $product = null): array
    {
        $b = $business->id;
        if ($product?->is_ingredient && ! (bool)($input['track_stock'] ?? false)) {
            throw ValidationException::withMessages(['track_stock' => t('Ingredients must track stock.', 'উপকরণের স্টক ট্র্যাক করতে হবে।')]);
        }
        if ($product && (bool) $product->track_stock !== (bool)($input['track_stock'] ?? false) && DB::table('order_items as items')->join('orders', 'orders.id', '=', 'items.order_id')->where('items.business_id', $b)->where('orders.business_id', $b)->where('orders.order_type', 'restaurant')->where('orders.status', 'draft')->whereIn('items.variant_id', $product->variants()->pluck('id'))->whereNotIn('items.kitchen_status', ['draft', 'void'])->exists()) {
            throw ValidationException::withMessages(['track_stock' => t('Bill the food already sent to the kitchen before changing its stock tracking.', 'স্টক ট্র্যাকিং পরিবর্তনের আগে রান্নাঘরে পাঠানো খাবারের বিল সম্পন্ন করুন।')]);
        }
        if ($product && (bool) $product->track_stock !== (bool)($input['track_stock'] ?? false) && $product->variants()->where('stock', '!=', 0)->exists()) {
            throw ValidationException::withMessages(['track_stock' => t('Clear the existing stock through inventory movements before changing stock tracking.', 'স্টক ট্র্যাকিং পরিবর্তনের আগে ইনভেন্টরি মুভমেন্ট দিয়ে বিদ্যমান স্টক নিষ্পত্তি করুন।')]);
        }

        return Validator::make($input,['name' => 'required|string|max:255', 'name_bn' => 'nullable|string|max:255', 'kitchen_station_id' => ['nullable', 'integer', Rule::exists('config_kitchen_stations', 'id')->where('business_id', $b)->where('is_active', true)->where('approval_status', 'Approved')->whereNull('deleted_at')], 'sku' => ['required', 'string', 'max:100', Rule::unique('products', 'sku')->where('business_id', $b)->ignore($product?->id)],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('products', 'barcode')->where('business_id', $b)->ignore($product?->id)], 'description' => 'nullable|string|max:2000', 'specification_lines' => 'nullable|string|max:12000', 'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096', 'price' => 'required|numeric|min:0', 'compare_at_price' => 'nullable|numeric|min:0', 'cost' => 'required|numeric|min:0',
            'category_id' => ['nullable', Rule::exists('config_categories', 'id')->where('business_id', $b)->where('approval_status','Approved')->where('is_active',true)->whereNull('deleted_at')],
            'sub_category_id' => ['nullable', Rule::exists('config_sub_categories', 'id')->where('business_id', $b)->where('approval_status','Approved')->where('is_active',true)->whereNull('deleted_at')->where('category_id', ($input['category_id'] ?? null))],
            'brand_id' => ['nullable', Rule::exists('config_brands', 'id')->where('business_id', $b)->where('approval_status','Approved')->where('is_active',true)->whereNull('deleted_at')],
            'unit_id' => ['nullable', Rule::exists('config_units', 'id')->where('business_id', $b)->where('approval_status','Approved')->where('is_active',true)->whereNull('deleted_at')],
            'track_stock' => 'required|boolean', 'is_active' => 'required|boolean',
            'variants' => 'required|array|min:1|max:80', 'variants.*.id' => 'nullable|integer', 'variants.*.sku' => 'nullable|string|max:100', 'variants.*.barcode' => 'nullable|string|max:100',
            'variants.*.size_id' => ['nullable', Rule::exists('config_sizes', 'id')->where('business_id', $b)->where('approval_status','Approved')->where('is_active',true)->whereNull('deleted_at')],
            'variants.*.color_id' => ['nullable', Rule::exists('config_colors', 'id')->where('business_id', $b)->where('approval_status','Approved')->where('is_active',true)->whereNull('deleted_at')],
            'variants.*.price' => 'required|numeric|min:0', 'variants.*.cost' => 'required|numeric|min:0',
            'variants.*.opening_stock' => 'nullable|numeric|min:0|max:99999999', 'variants.*.image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096'])->validate();
    }

    private function specificationJson(string $lines): string
    {
        $items = [];
        foreach (preg_split('/\R/u', $lines) as $line) {
            if (count($items) >= 80) {
                break;
            }
            $pair = explode('|', $line, 2);
            if (count($pair) < 2) {
                continue;
            }
            $label = trim(mb_substr($pair[0], 0, 120));
            $value = trim(mb_substr($pair[1], 0, 350));
            if ($label !== '' && $value !== '') {
                $items[] = ['name' => $label, 'value' => $value];
            }
        }

        return json_encode($items, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }


    private function fields(array $data,array $images=[]): array {
        $fields=collect($data)->except(['variants','image','specification_lines'])->all();
        $fields['specifications']=$this->specificationJson($data['specification_lines']??'');
        if(isset($images['product']))$fields['image_url']=$images['product'];
        return $fields;
    }
    private function variantFields(array $row,?string $image=null): array {
        $fields=['size_id'=>$row['size_id']??null,'color_id'=>$row['color_id']??null,'price'=>$row['price'],'cost'=>$row['cost']];
        if(array_key_exists('barcode',$row))$fields['barcode']=$row['barcode'];
        if($image!==null)$fields['image_path']=$image;
        return $fields;
    }
    private function addVariant(Business $b,Product $p,array $row,?string $image,int $actor=0,bool $draft=true): Variant {
        $fields=$this->variantFields($row,$image);$prefix=mb_substr($p->sku,0,80).'-V';$n=1;
        do {$fields['sku']=$prefix.str_pad((string)$n++,3,'0',STR_PAD_LEFT);}while(Variant::where('business_id',$b->id)->where('sku',$fields['sku'])->exists());
        return Variant::create(array_replace($fields,['business_id'=>$b->id,'product_id'=>$p->id,'stock'=>0,'approval_status'=>$draft?'Pending':'Approved','is_active'=>!$draft,'approved_by'=>$draft?null:$actor,'approved_at'=>$draft?null:now()]));
    }
    private function validateVariants(Business $b,?Product $p,array $data,bool $newDocument): void {
        $seen=[];$barcodes=[];$rows=$p?$this->variants($b,$p)->keyBy('id'):collect();
        foreach($data['variants'] as $row){
            $id=(int)($row['id']??0);$old=$id?$rows->get($id):null;
            if($id&&(!$old||isset($seen[$id])))$this->fail('Invalid or duplicate variant ID.','variants');
            if($id)$seen[$id]=true;
            $barcode=$row['barcode']??null;
            if($barcode!==null&&$barcode!==''){
                $key=mb_strtolower(trim($barcode));
                if(isset($barcodes[$key])||Variant::where('business_id',$b->id)->where('barcode',$barcode)->when($id,fn($q)=>$q->where('id','!=',$id))->exists())$this->fail('Duplicate variant barcode.','variants');
                $barcodes[$key]=true;
            }
            if($old&&(float)$old->stock>0&&round((float)$old->cost,2)!==round((float)$row['cost'],2))$this->fail('Cost of existing stock is valued through receiving; post a purchase instead.','variants');
            $opening=(float)($row['opening_stock']??0);
            if($opening>0&&(!$data['track_stock']||($old&&!$newDocument)))$this->fail('Opening stock is allowed only for a new stock-tracked variant.','variants');
            if($opening>0&&round($opening,3)<=0)$this->fail('Opening quantity is too small.','variants');
            if($opening>0&&(!is_finite($opening*(float)$row['cost'])||$opening*(float)$row['cost']>99999999999999))$this->fail('Opening inventory amount exceeds supported precision.','variants');
        }
    }
    private function disabling(Business $b,Product $p): void {
        $ids=$this->variants($b,$p)->pluck('id');
        if(RecipeItem::where('business_id',$b->id)->where('approval_status','Approved')->where('is_active',true)->whereNull('deleted_at')->where(fn($q)=>$q->whereIn('food_variant_id',$ids)->orWhereIn('ingredient_variant_id',$ids))->exists())$this->fail('Remove active recipe dependencies before deactivating this product.');
        if(DB::table('order_items as items')->join('orders','orders.id','=','items.order_id')->where('items.business_id',$b->id)->where('orders.business_id',$b->id)->where('orders.status','draft')->whereIn('items.variant_id',$ids)->exists())$this->fail('Close existing draft orders before deactivating this product.');
    }
    public function prepare(Business $b,string $operation,array $input,?int $id): array {
        if(($operation==='create')!==($id===null))$this->fail('Invalid product action.');
        $p=$id?$this->product($b,$id):null;
        if($p)$this->existingChange($b,$p);
        $before=$p?$this->values($b,$p):[];
        if($operation==='delete'){$this->disabling($b,$p);return ['id'=>$id,'key'=>'product:'.$id,'before'=>$before,'after'=>['is_active'=>false],'target'=>$before];}
        $data=$this->rules($input,$b,$p);
        $this->validateVariants($b,$p,$data,false);
        if($p&&!$data['is_active'])$this->disabling($b,$p);
        // Original image service is used; no client-supplied storage paths are accepted.
        // Store uploaded assets now, but do not change live image references during update approval.
        $images=['variants'=>[]];
        if(!empty($data['image']))$images['product']=app(ProductImageService::class)->upload($data['image'],$b);
        unset($data['image']);$data['variants']=array_values($data['variants']);
        foreach($data['variants'] as $i=>&$row){if(!empty($row['image']))$images['variants'][$i]=app(ProductImageService::class)->upload($row['image'],$b);unset($row['image']);}unset($row);
        if(!$p){
            $p=Product::create(array_replace($this->fields($data,$images),['business_id'=>$b->id,'is_active'=>false,'approval_status'=>'Pending','approved_by'=>null,'approved_at'=>null]));
            foreach($data['variants'] as $i=>&$row){$v=$this->addVariant($b,$p,$row,$images['variants'][$i]??null);$row['id']=$v->id;}unset($row);
            $p=$this->product($b,(int)$p->id);
        }
        return ['id'=>$p->id,'key'=>'product:'.$p->id,'before'=>$before,'after'=>['data'=>$data,'images'=>$images],'target'=>$this->values($b,$p)];
    }
    public function total(array $after): string {return number_format(array_sum(array_map(fn($r)=>round((float)($r['opening_stock']??0),3)*round((float)$r['cost'],2),$after['data']['variants']??[])),2,'.','');}
    private function checkImages(Business $b,array $images): void {
        foreach(array_merge(isset($images['product'])?[$images['product']]:[],array_values($images['variants']??[])) as $path){
            if(!is_string($path)||!str_starts_with($path,'businesses/'.$b->id.'/products/')||str_contains($path,'..')||!Storage::disk('public')->exists($path))$this->fail('Product image is missing or invalid.');
        }
    }
    public function validate(Business $b,object $d,array $after): void {
        $p=$this->product($b,(int)$d->record_id);$draft=$d->operation==='create';
        if($draft){
            if($p->is_active||$p->approval_status!=='Pending'||$this->variants($b,$p)->contains(fn($v)=>$v->is_active||$v->approval_status!=='Pending'||(float)$v->stock!==0.0))$this->fail('Pending product or variants were modified.');
        }
        if($d->operation==='delete'){$this->disabling($b,$p);return;}
        $data=$this->rules($after['data'],$b,$p);$this->validateVariants($b,$p,$data,$draft);$this->checkImages($b,$after['images']);
        if(!$draft&&!$data['is_active'])$this->disabling($b,$p);
    }
    private function openStock(Business $b,Variant $v,array $row): void {
        $qty=round((float)($row['opening_stock']??0),3);$cost=round((float)$row['cost'],2);
        if($qty<=0)return;
        if((float)$v->stock!==0.0||DB::table('stock_movements')->where('business_id',$b->id)->where('source_type','opening')->where('source_id',$v->id)->exists()||DB::table('journals')->where('business_id',$b->id)->where('source_type','opening')->where('source_id',$v->id)->exists())$this->fail('Opening stock has already been posted.');
        app(Inventory::class)->move($b,$v,$qty,'opening',$cost,'opening',$v->id,'Opening stock');
        $amount=round($qty*$cost,2);if($amount>0)app(Accounting::class)->post($b,'opening',$v->id,'Opening inventory '.$v->sku,['1300'=>[$amount,0],'3000'=>[0,$amount]]);
    }
    public function apply(Business $b,object $d,array $after,int $actor): int {
        \App\Services\Public\Business\Admin\Configurations\Approval\CatalogApprovalService::assertExecuting($b,$d,$after,'products');
        $p=$this->product($b,(int)$d->record_id);
        if($d->operation==='delete'){$p->update(['is_active'=>false,'approval_status'=>'Approved','approved_by'=>$actor,'approved_at'=>now()]);return (int)$p->id;}
        $data=$after['data'];$images=$after['images'];$draft=$d->operation==='create';
        $hasOpening=collect($data['variants'])->contains(fn($r)=>(float)($r['opening_stock']??0)>0);
        $mysql=DB::getDriverName()==='mysql';$old=null;$date=null;
        if($hasOpening){$days=app(BusinessDateService::class);$state=$days->current($b);$state=$state->newQuery()->whereKey($state->id)->lockForUpdate()->firstOrFail();if($days->status($state)['overdue'])$this->fail('Close the overdue business day before posting opening stock.','business_date');$date=$state->open_date->toDateString();if($mysql){$old=DB::selectOne('SELECT @saas_business_date AS value')->value;DB::statement('SET @saas_business_date=?',[$date]);}}
        try {
            $p->update(array_replace($this->fields($data,$images),['approval_status'=>'Approved','approved_by'=>$actor,'approved_at'=>now()]));
            foreach($data['variants'] as $i=>$row){
                $id=(int)($row['id']??0);$image=$images['variants'][$i]??null;
                if($id){$v=$this->variants($b,$p)->firstWhere('id',$id);abort_unless($v,404);$fields=$this->variantFields($row,$image);$fields+=['approval_status'=>'Approved','approved_by'=>$actor,'approved_at'=>now()];if($draft)$fields['is_active']=true;$v->update($fields);}
                else $v=$this->addVariant($b,$p,$row,$image,$actor,false);
                if($draft||!$id)$this->openStock($b,$v,$row);
            }
            if($date!==null)DB::table('catalog_change_requests')->where('business_id',$b->id)->where('id',$d->id)->update(['posting_business_date'=>$date]);
        }finally{if($hasOpening&&$mysql)DB::statement('SET @saas_business_date=?',[$old]);}
        return (int)$p->id;
    }
    public function reject(Business $b,object $d,string $decision): void {
        if($d->operation!=='create')return;
        $p=$this->product($b,(int)$d->record_id);
        $p->update(['approval_status'=>$decision,'is_active'=>false]);
        Variant::where('business_id',$b->id)->where('product_id',$p->id)->where('approval_status','Pending')->update(['approval_status'=>$decision,'is_active'=>false]);
    }
}
