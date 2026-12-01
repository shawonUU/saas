@extends('authority.admin.layout')
@section('content')
<div class="aa-page-head"><div><div class="aa-overline">{{t('Subscription Plans','সাবস্ক্রিপশন প্ল্যান')}}</div><h1>{{ $plan ? t('Edit Plan','প্ল্যান সম্পাদনা') : t('Create Plan','প্ল্যান তৈরি') }}</h1><p>{{t('Choose category features once; the same global modules are reused.','ক্যাটাগরি অনুযায়ী ফিচার বাছুন; একই গ্লোবাল মডিউল ব্যবহার হবে।')}}</p></div><a class="aa-button secondary" href="{{route('authority.admin.businesses.subscriptions.plans.index')}}">{{t('Back','ফিরুন')}}</a></div>
<form method="post" action="{{ $plan?route('authority.admin.businesses.subscriptions.plans.update',$plan->id):route('authority.admin.businesses.subscriptions.plans.store') }}">@csrf @if($plan) @method('PUT') @endif
<div class="aa-card"><div class="aa-grid cols-3">
<label class="aa-label">{{t('Business Category','বিজনেস ক্যাটাগরি')}}<select class="aa-field" name="business_category_id" id="plan-category" required @disabled((bool)$plan)>@foreach($categories as $category)<option value="{{$category->id}}" @selected((int)($plan?->business_category_id??0)===(int)$category->id)>{{t($category->name,$category->name_bn)}}</option>@endforeach</select>@if($plan)<input type="hidden" name="business_category_id" value="{{$plan->business_category_id}}">@endif</label>
<label class="aa-label">Name<input class="aa-field" name="name" value="{{old('name',$plan?->name)}}" required></label><label class="aa-label">Slug<input class="aa-field" name="slug" value="{{old('slug',$plan?->slug)}}" required></label>
<label class="aa-label">Price<input class="aa-field" type="number" step=".01" min="0" name="price" value="{{old('price',$plan?->price??0)}}" required></label>
<label class="aa-label">Currency<input class="aa-field" name="currency" maxlength="3" value="{{old('currency',$plan?->currency??'BDT')}}" required></label>
<label class="aa-label">{{t('Billing Cycle','বিলিং চক্র')}}<select class="aa-field" name="billing_cycle"><option value="Monthly" @selected(($plan?->billing_cycle??'Monthly')==='Monthly')>Monthly</option><option value="Yearly" @selected(($plan?->billing_cycle??'Monthly')==='Yearly')>Yearly</option></select></label>
<label class="aa-label">{{t('Billing Interval','বিলিং ইন্টারভ্যাল')}}<input class="aa-field" type="number" min="1" max="120" name="billing_interval" value="{{$plan?->billing_interval??1}}"></label>
<label class="aa-label">{{t('Trial Days','ট্রায়াল দিন')}}<input class="aa-field" type="number" min="0" max="365" name="trial_days" value="{{$plan?->trial_days??0}}"></label>
<label class="aa-label">{{t('Status','স্ট্যাটাস')}}<select class="aa-field" name="is_active"><option value="1" @selected($plan?->is_active??true)>Active</option><option value="0" @selected($plan && !$plan->is_active)>Inactive</option></select></label>
<label class="aa-label aa-full">{{t('Description','বিবরণ')}}<textarea class="aa-field" name="description" rows="2">{{$plan?->description}}</textarea></label>
</div></div>
<div class="aa-card"><h2>{{t('Module → Menu → Child Menu entitlements','মডিউল → মেনু → চাইল্ড মেনু অনুমতি')}}</h2><p class="aa-muted">{{t('Only mapped features from the selected category can be enabled.','নির্বাচিত ক্যাটাগরির অনুমোদিত ফিচারগুলোই চালু করা যাবে।')}}</p>
@foreach($tree as $module)<div class="aa-tree-module" data-feature-row data-type="module" data-id="{{$module->id}}"><label><input type="checkbox" name="features[module][{{$module->id}}]" value="1" @checked(in_array($module->id,$selected['module']))> <strong>{{t($module->name,$module->name_bn)}}</strong></label>
@foreach($module->menus as $menu)<div class="aa-tree-menu" data-feature-row data-type="menu" data-id="{{$menu->id}}"><label><input type="checkbox" name="features[menu][{{$menu->id}}]" value="1" @checked(in_array($menu->id,$selected['menu']))> {{t($menu->name,$menu->name_bn)}}</label>
@foreach($menu->children as $child)<div class="aa-tree-child" data-feature-row data-type="child" data-id="{{$child->id}}"><label><input type="checkbox" name="features[child][{{$child->id}}]" value="1" @checked(in_array($child->id,$selected['child']))> {{t($child->name,$child->name_bn)}}</label></div>@endforeach</div>@endforeach</div>@endforeach
<div class="aa-toolbar"><button class="aa-button">{{t('Save Plan','প্ল্যান সংরক্ষণ')}}</button></div>
</div></form>
@php $allowed=[
 'module'=>\App\Models\BusinessCategoryModule::query()->get()->groupBy('business_category_id')->map(fn($r)=>$r->pluck('module_id')->all())->all(),
 'menu'=>\App\Models\BusinessCategoryMenu::query()->get()->groupBy('business_category_id')->map(fn($r)=>$r->pluck('menu_id')->all())->all(),
 'child'=>\App\Models\BusinessCategoryChildMenu::query()->get()->groupBy('business_category_id')->map(fn($r)=>$r->pluck('child_menu_id')->all())->all(),
]; @endphp
@push('scripts')<script>
(()=>{const allowed=@js($allowed),cat=document.getElementById('plan-category');function sync(){const id=cat.value;document.querySelectorAll('[data-feature-row]').forEach(row=>{const ids=allowed[row.dataset.type]?.[id]||[],ok=ids.map(String).includes(row.dataset.id);row.hidden=!ok;const cb=row.querySelector(':scope > label > input');if(cb){cb.disabled=!ok;if(!ok)cb.checked=false}})}cat.addEventListener('change',sync);sync()})();
</script>@endpush
@endsection