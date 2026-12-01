<div class="aa-grid">
@if($type==='menu')
<label class="aa-label aa-full">{{ t('Module','মডিউল') }}<select class="aa-field" name="module_id" required>@foreach($modules as $m)<option value="{{$m->id}}" @selected((int)($item?->module_id??0)===(int)$m->id)>{{t($m->name,$m->name_bn)}}</option>@endforeach</select></label>
@elseif($type==='child')
<label class="aa-label aa-full">{{t('Menu','মেনু')}}<select class="aa-field" name="menu_id" required>@foreach($menus as $m)<option value="{{$m->id}}" @selected((int)($item?->menu_id??0)===(int)$m->id)>{{t($m->module?->name,'')}} / {{t($m->name,$m->name_bn)}}</option>@endforeach</select></label>
@endif
<label class="aa-label">{{t('Name','নাম')}}<input class="aa-field" name="name" value="{{$item?->name}}" required maxlength="150"></label>
<label class="aa-label">{{t('Bangla name','বাংলা নাম')}}<input class="aa-field" name="name_bn" value="{{$item?->name_bn}}" maxlength="150"></label>
<label class="aa-label">Slug<input class="aa-field" name="slug" value="{{$item?->slug}}" @readonly((bool)$item) required placeholder="menu-slug"><small>{{t('Cannot change after creation','তৈরির পর পরিবর্তন করা যায় না')}}</small></label>
<label class="aa-label">{{t('Icon','আইকন')}}<input class="aa-field" name="icon" value="{{$item?->icon}}"></label>
@if($type!=='module')
<label class="aa-label aa-full">{{t('Existing Laravel route name','বিদ্যমান Laravel রুটের নাম')}}<input class="aa-field" name="route_name" value="{{$item?->route_name}}" placeholder="authority.admin.businesses.directory.index"><small>{{t('Blank is allowed for parent-only menu.','প্যারেন্ট মেনুতে খালি রাখা যাবে।')}}</small></label>
@endif
<label class="aa-label">{{t('Sort order','ক্রম')}}<input class="aa-field" type="number" name="sort_order" min="0" value="{{$item?->sort_order??0}}"></label>
<label class="aa-label">{{t('Status','স্ট্যাটাস')}}<select class="aa-field" name="is_active"><option value="1" @selected($item?->is_active??true)>{{t('Active','সক্রিয়')}}</option><option value="0" @selected($item && !$item->is_active)>{{t('Inactive','নিষ্ক্রিয়')}}</option></select></label>
</div>