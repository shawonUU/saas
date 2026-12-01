<dialog class="ap-dialog" id="{{$dialogId}}"><form method="POST" action="{{$postUrl}}">@csrf <input type="hidden" name="_form_scope" value="{{$entry ? 'edit-'.$entry->id : 'create'}}"> @if($entry)@method('PUT')@endif
<div class="ap-dialog-head"><h2>{{$entry?t('Edit Approval Workflow','ওয়ার্কফ্লো পরিবর্তন'):t('Create Approval Workflow','ওয়ার্কফ্লো তৈরি')}}</h2><button type="button" class="ap-btn" data-ap-close aria-label="Close">✕</button></div>
<div class="ap-dialog-body">
<label class="ap-field">{{t('Workflow name','ওয়ার্কফ্লো নাম')}}<input name="name" required maxlength="160" value="{{$entry?->name ?? ''}}" placeholder="{{t('e.g. Master Data Approval','যেমন: মাস্টার ডেটা অনুমোদন')}}"></label>
<label class="ap-field">{{t('Module / Menu / Child Menu','মডিউল / মেনু / চাইল্ড মেনু')}}
<select name="scope_key" required @disabled((bool)$entry)><option value="">{{t('Select scope','স্কোপ নির্বাচন')}}</option>
@foreach($scopeOptions as $scope)<option value="{{$scope['key']}}" @selected(($entry?->scope_key??'')===$scope['key']) @disabled(!$scope['supported'])>{{$scope['name']}} @unless($scope['supported'])— {{t('Integration required','ইন্টিগ্রেশন প্রয়োজন')}}@endunless</option>@endforeach
</select>@if($entry)<input type="hidden" name="scope_key" value="{{$entry->scope_key}}">@endif</label>
<label class="ap-field">{{t('Approval rule','অনুমোদনের নিয়ম')}}<select name="is_enabled"><option value="1" @selected($entry?->is_enabled)>{{t('Enabled → New record Pending','চালু → নতুন রেকর্ড Pending')}}</option><option value="0" @selected(!$entry?->is_enabled)>{{t('Disabled → New record Approved','বন্ধ → নতুন রেকর্ড Approved')}}</option></select></label>
<div class="ap-steps"><strong>{{t('Approval steps (maximum 3)','অনুমোদনের ধাপ (সর্বোচ্চ ৩)')}}</strong>
@for($i=0;$i<3;$i++)<label class="ap-field ap-step">{{t('Step','ধাপ')}} {{$i+1}}<select name="step_roles[]"><option value="">{{$i===0?t('Owner / Admin','Owner / Admin'):t('No additional step','আর ধাপ নয়')}}</option>@foreach($roleOptions as $role)<option value="{{$role->id}}" @selected(($entry?->steps->get($i)?->approver_role_id??'')==$role->id)>{{$role->name}}</option>@endforeach</select></label>@endfor
</div>
<label class="ap-field">{{t('Notes','নোট')}}<textarea name="description" maxlength="1000">{{$entry?->description}}</textarea></label>
<div class="ap-note">{{t('Pending records do not become Approved until every selected step approves. Workflow edits only affect future submissions.','সব ধাপ অনুমোদন না করলে Pending রেকর্ড Approved হবে না। পরিবর্তন ভবিষ্যতের আবেদন থেকে কার্যকর।')}}</div>
</div><div class="ap-dialog-footer"><button type="button" class="ap-btn" data-ap-close>{{t('Cancel','বাতিল')}}</button><button class="ap-btn primary" type="submit">{{t('Save Workflow','সংরক্ষণ')}}</button></div></form></dialog>
