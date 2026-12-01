@php
$plan = $plan ?? null;
$formKey = $formKey ?? ($plan ? 'plan-'.$plan->id : 'plan-create');
$selected = $plan ? [
    'module'=>$plan->modules->where('is_enabled',true)->pluck('module_id')->map(fn($id)=>(int)$id)->all(),
    'menu'=>$plan->menus->where('is_enabled',true)->pluck('menu_id')->map(fn($id)=>(int)$id)->all(),
    'child'=>$plan->childMenus->where('is_enabled',true)->pluck('child_menu_id')->map(fn($id)=>(int)$id)->all(),
] : ['module'=>[],'menu'=>[],'child'=>[]];
@endphp
<div class="aa-grid cols-3">
<label class="aa-label">{{t('Business Category','বিজনেস ক্যাটাগরি')}}<select class="aa-field" name="business_category_id" data-plan-category required @disabled((bool)$plan)><option value="">{{t('Select category','ক্যাটাগরি নির্বাচন')}}</option>@foreach($categories as $cat)<option value="{{$cat->id}}" @selected((int)($plan?->business_category_id??0)===(int)$cat->id)>{{t($cat->name,$cat->name_bn)}}</option>@endforeach</select>@if($plan)<input type="hidden" name="business_category_id" value="{{$plan->business_category_id}}">@endif</label>
<label class="aa-label">{{t('Plan name','প্ল্যান নাম')}}<input class="aa-field" name="name" value="{{$plan?->name}}" maxlength="150" required></label>
<label class="aa-label">Slug<input class="aa-field" name="slug" value="{{$plan?->slug}}" maxlength="150" required></label>
<label class="aa-label">{{t('Price','মূল্য')}}<input class="aa-field" type="number" step=".01" min="0" name="price" value="{{$plan?->price??0}}" required></label>
<label class="aa-label">{{t('Currency','মুদ্রা')}}<input class="aa-field" name="currency" maxlength="3" value="{{$plan?->currency??'BDT'}}" required></label>
<label class="aa-label">{{t('Billing cycle','বিলিং চক্র')}}<select class="aa-field" name="billing_cycle"><option value="Monthly" @selected(($plan?->billing_cycle??'Monthly')==='Monthly')>{{t('Monthly','মাসিক')}}</option><option value="Yearly" @selected(($plan?->billing_cycle??'Monthly')==='Yearly')>{{t('Yearly','বার্ষিক')}}</option></select></label>
<label class="aa-label">{{t('Billing interval','বিলিং ইন্টারভ্যাল')}}<input class="aa-field" type="number" name="billing_interval" min="1" max="120" value="{{$plan?->billing_interval??1}}" required></label>
<label class="aa-label">{{t('Trial days','ট্রায়াল দিন')}}<input class="aa-field" type="number" name="trial_days" min="0" max="365" value="{{$plan?->trial_days??0}}" required></label>
<label class="aa-label">{{t('Status','স্ট্যাটাস')}}<select class="aa-field" name="is_active"><option value="1" @selected($plan?->is_active??true)>{{t('Active','সক্রিয়')}}</option><option value="0" @selected($plan && !$plan->is_active)>{{t('Inactive','নিষ্ক্রিয়')}}</option></select></label>
<label class="aa-label aa-full">{{t('Description','বিবরণ')}}<textarea class="aa-field" name="description" rows="2" maxlength="2000">{{$plan?->description}}</textarea></label>
</div>
<section class="aa-plan-features"><div class="aa-form-section">{{t('Module → Menu → Child Menu entitlements','মডিউল → মেনু → চাইল্ড মেনু অনুমতি')}}</div><p>{{t('Only features mapped to the selected business category can be selected.','নির্বাচিত ক্যাটাগরির অনুমোদিত ফিচারগুলোই নির্বাচন করা যাবে।')}}</p>
@foreach($tree as $module)
<div class="aa-tree-module" data-plan-row data-type="module" data-id="{{$module->id}}"><label><input type="checkbox" name="features[module][{{$module->id}}]" value="1" @checked(in_array($module->id,$selected['module']))> <strong>{{t($module->name,$module->name_bn)}}</strong></label>
@foreach($module->menus as $menu)
<div class="aa-tree-menu" data-plan-row data-type="menu" data-id="{{$menu->id}}"><label><input type="checkbox" name="features[menu][{{$menu->id}}]" value="1" @checked(in_array($menu->id,$selected['menu']))> {{t($menu->name,$menu->name_bn)}}</label>
@foreach($menu->children as $child)
<div class="aa-tree-child" data-plan-row data-type="child" data-id="{{$child->id}}"><label><input type="checkbox" name="features[child][{{$child->id}}]" value="1" @checked(in_array($child->id,$selected['child']))> {{t($child->name,$child->name_bn)}}</label></div>
@endforeach</div>
@endforeach</div>
@endforeach
</section>
