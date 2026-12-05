<form class="ret-card" method="POST" action="{{ $record ? route('business.admin.hr.employees.employee-list.update',['business'=>$businessKey,'record'=>$record->id]) : route('business.admin.hr.employees.employee-list.store',['business'=>$businessKey]) }}">
@csrf @if($record) @method('PUT') <input type="hidden" name="version" value="{{ $versions[$record->id] }}"> @endif
<input type="hidden" name="branch_context_id" value="{{ $branchId }}">
<div class="ret-grid">
<div class="ret-field"><label>{{ t('Employee code','কর্মী কোড') }} *</label><input class="ret-input" name="code" maxlength="40" pattern="[A-Za-z0-9_-]+" required value="{{ $record?->code ?? '' }}" @readonly($record!==null)></div>
<div class="ret-field"><label>{{ t('Name','নাম') }} *</label><input class="ret-input" name="name" maxlength="150" required value="{{ $record?->name ?? '' }}"></div>
<div class="ret-field"><label>{{ t('Bangla name','বাংলা নাম') }}</label><input class="ret-input" name="name_bn" maxlength="150" value="{{ $record?->name_bn ?? '' }}"></div>
<div class="ret-field"><label>{{ t('Designation','পদবি') }}</label><input class="ret-input" name="designation" maxlength="150" value="{{ $record?->designation ?? '' }}"></div>
<div class="ret-field"><label>{{ t('Primary branch','প্রধান শাখা') }} *</label><select class="ret-input" name="primary_branch_id" required>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((int)($record?->primary_branch_id ?? $branchId)===(int)$branch->id)>{{ navName($branch) }}</option>@endforeach</select></div>
<div class="ret-field"><label>{{ t('Linked business user (optional)','সংযুক্ত বিজনেস ইউজার (ঐচ্ছিক)') }}</label><select class="ret-input" name="business_user_id"><option value="">{{ t('No login linked','লগইন সংযুক্ত নেই') }}</option>@foreach($members as $member)<option value="{{ $member->id }}" @selected((int)($record?->business_user_id??0)===(int)$member->id)>{{ $member->name }} (#{{ $member->id }})</option>@endforeach @if($record?->business_user_id&&!$members->contains('id',$record->business_user_id))<option value="{{ $record->business_user_id }}" selected disabled>{{ t('Previous user is unavailable; select another or unlink','আগের ইউজার পাওয়া যাচ্ছে না; নতুন ইউজার নির্বাচন করুন বা সংযোগ সরান') }}</option>@endif</select></div>
</div>
@php($assignedIds=$record?($assignments->get($record->id,collect())->pluck('branch_id')->map(fn($id)=>(int)$id)->all()):[$branchId])
@php($assignedIds=$assignedIds?:[(int)($record?->primary_branch_id??$branchId)])
<div class="ret-field" style="margin-top:12px"><label>{{ t('Assigned branches (include primary branch)','নির্ধারিত শাখাসমূহ (প্রধান শাখাসহ)') }} *</label><div style="display:flex;flex-wrap:wrap;gap:12px">@foreach($branches as $branch)<label><input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}" @checked(in_array((int)$branch->id,$assignedIds,true))> {{ navName($branch) }}</label>@endforeach</div></div>
<input type="hidden" name="is_active" value="0"><label style="display:block;margin:12px 0"><input type="checkbox" name="is_active" value="1" @checked($record?((bool)$record->is_active||$record->approval_status!=='Approved'):true)> {{ t('Active employee','সক্রিয় কর্মী') }}</label>
<p>{{ t('Employment assignment and login permissions are separate. To grant or revoke workspace access, use Configurations → Branch → User Branch Access.','কর্মীর শাখা নির্ধারণ ও লগইন অনুমতি আলাদা। ওয়ার্কস্পেস অ্যাক্সেস দিতে বা সরাতে কনফিগারেশন → শাখা → ইউজার শাখা অ্যাক্সেস ব্যবহার করুন।') }}</p>
<button class="ret-btn">{{ t('Submit','জমা দিন') }}</button>
</form>
