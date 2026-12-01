<div class="aa-grid">
@if($kind==='menu')
<label class="aa-label aa-full">{{t('Parent Module','প্যারেন্ট মডিউল')}}<select class="aa-field" name="module_id" required><option value="">{{t('Select Module','মডিউল নির্বাচন')}}</option>@foreach($modules as $mod)<option value="{{$mod->id}}" @selected((int)($item?->module_id??0)===(int)$mod->id)>{{t($mod->name,$mod->name_bn)}}</option>@endforeach</select></label>
@elseif($kind==='child')
<label class="aa-label aa-full">{{t('Parent Menu','প্যারেন্ট মেনু')}}<select class="aa-field" name="menu_id" required><option value="">{{t('Select Menu','মেনু নির্বাচন')}}</option>@foreach($modules as $mod)@foreach($mod->menus as $m)<option value="{{$m->id}}" @selected((int)($item?->menu_id??0)===(int)$m->id)>{{t($mod->name,$mod->name_bn)}} / {{t($m->name,$m->name_bn)}}</option>@endforeach @endforeach</select></label>
@endif
<label class="aa-label">{{t('English Name','ইংরেজি নাম')}}<input class="aa-field" name="name" value="{{$item?->name}}" maxlength="150" required></label>
<label class="aa-label">{{t('Bangla Name','বাংলা নাম')}}<input class="aa-field" name="name_bn" value="{{$item?->name_bn}}" maxlength="150"></label>
<label class="aa-label">{{t('Slug','স্লাগ')}}<input class="aa-field" name="slug" value="{{$item?->slug}}" maxlength="150" required placeholder="sample-slug"></label>
<label class="aa-label">{{t('Icon','আইকন')}}<input class="aa-field" name="icon" value="{{$item?->icon}}" maxlength="100" placeholder="layout-dashboard"></label>
@if($kind==='menu')<input type="hidden" name="route" value="{{$item?->route}}"><input type="hidden" name="permission" value="{{$item?->permission}}">@endif
@if($kind==='child')<label class="aa-label">{{t('Route path','রুট পাথ')}}<input class="aa-field" name="route" value="{{$item?->route}}" placeholder="/products" maxlength="255"></label><label class="aa-label">{{t('Permission key','পারমিশন কী')}}<input class="aa-field" name="permission" value="{{$item?->permission}}" maxlength="150" placeholder="products.view"></label>@endif
<label class="aa-label">{{t('Sort Order','ক্রম')}}<input class="aa-field" name="sort_order" type="number" min="0" max="10000" value="{{$item?->sort_order??0}}"></label>
<label class="aa-label">{{t('Status','স্ট্যাটাস')}}<select class="aa-field" name="is_active"><option value="1" @selected($item?->is_active??true)>{{t('Active','সক্রিয়')}}</option><option value="0" @selected($item && !$item->is_active)>{{t('Inactive','নিষ্ক্রিয়')}}</option></select></label>
</div>
