<div class="aa-grid">
<label class="aa-label">{{t('Permission name','পারমিশন নাম')}}<input class="aa-field" name="name" value="{{$permission?->name}}" maxlength="255" required></label>
<label class="aa-label">{{t('Unique key','ইউনিক কী')}}<input class="aa-field" name="key" value="{{$permission?->key}}" maxlength="255" placeholder="task.assign" required></label>
<label class="aa-label">{{t('Module','মডিউল')}}<select class="aa-field gp-module" name="module_id" required><option value="">{{t('Choose module','মডিউল নির্বাচন')}}</option>@foreach($modules as $module)<option value="{{$module->id}}" @selected((int)($permission?->module_id??0)===(int)$module->id)>{{t($module->name,$module->name_bn)}}</option>@endforeach</select></label>
<label class="aa-label">{{t('Menu','মেনু')}}<select class="aa-field gp-menu" name="menu_id" data-selected="{{$permission?->menu_id}}"><option value="">—</option></select></label>
<label class="aa-label">{{t('Child Menu','চাইল্ড মেনু')}}<select class="aa-field gp-child" name="child_menu_id" data-selected="{{$permission?->child_menu_id}}"><option value="">—</option></select></label>
<label class="aa-label">{{t('Status','স্ট্যাটাস')}}<select class="aa-field" name="is_active"><option value="1" @selected($permission?->is_active??true)>{{t('Active','সক্রিয়')}}</option><option value="0" @selected($permission && !$permission->is_active)>{{t('Inactive','নিষ্ক্রিয়')}}</option></select></label>
<label class="aa-label aa-full">{{t('Description (optional)','বিবরণ (ঐচ্ছিক)')}}<textarea class="aa-field" name="description" rows="2" maxlength="2000">{{$permission?->description}}</textarea></label>
</div>
