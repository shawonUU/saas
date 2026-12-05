@extends('public.business.admin.layout')
@section('content')
<div class="ret-page listui-page">
@include('public.business.admin.retail._styles')
@include('public.business.admin.shared.list-ui.styles')
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div><main class="workspace-content">
<div class="ret-title cfg-heading"><div><button type="button" class="ret-btn alt ret-mobile-nav" data-ws-sidebar-toggle>☰</button><div class="cfg-eyebrow">{{ t('Human Resources','মানবসম্পদ') }}</div><h1>{{ t('Employee List','কর্মী তালিকা') }}</h1><p>{{ $central?t('Business-wide employee directory','বিজনেসের সকল কর্মী'):t('Active employees assigned to the current branch','বর্তমান শাখার সক্রিয় কর্মী') }}</p></div></div>
@if(session('success'))<div class="ret-card" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ret-card" role="alert">@foreach($errors->all() as $message)<div>{{ $message }}</div>@endforeach</div>@endif
@if($central&&($permissions['create']??false))
<div class="listui-add"><button type="button" class="ret-btn" data-listui-open="employee-create">+ {{ t('Add Employee','কর্মী যোগ করুন') }}</button></div>
<div class="listui-overlay" id="employee-create" data-listui-modal hidden><div class="listui-dialog" role="dialog" aria-modal="true" tabindex="-1"><div class="listui-dialog-head"><h2>{{ t('Add Employee','কর্মী যোগ করুন') }}</h2><button type="button" class="listui-dialog-close" data-listui-close>×</button></div><div class="listui-dialog-body">@include('public.business.admin.hr.employees.employee-list._form',['record'=>null])</div></div></div>
@endif
<div class="ret-card"><div class="ret-table-wrap"><table class="ret-table"><thead><tr><th>{{ t('Code','কোড') }}</th><th>{{ t('Name','নাম') }}</th><th>{{ t('Designation','পদবি') }}</th><th>{{ t('Primary Branch','প্রধান শাখা') }}</th>@if($central)<th>{{ t('Assigned Branches','নির্ধারিত শাখা') }}</th><th>{{ t('User link','ইউজার সংযোগ') }}</th><th>{{ t('Approval','অনুমোদন') }}</th><th>{{ t('Active','সক্রিয়') }}</th><th>{{ t('Action','কাজ') }}</th>@endif</tr></thead><tbody>
@forelse($records as $record)<tr><td>{{ $record->code }}</td><td>{{ app()->getLocale()==='bn'&&$record->name_bn?$record->name_bn:$record->name }}</td><td>{{ $record->designation??'—' }}</td><td>{{ $branches->firstWhere('id',$record->primary_branch_id)?->name ?? ($central?'#'.$record->primary_branch_id:'—') }}</td>
@if($central)<td>{{ $branches->whereIn('id',$assignments->get($record->id,collect())->pluck('branch_id')->all())->pluck('name')->implode(', ')?:'—' }}</td><td>{{ $record->business_user_id?($members->firstWhere('id',$record->business_user_id)?->name??'#'.$record->business_user_id):'—' }}</td><td>{{ $record->approval_status }} @if($pending->has($record->id))<small>· {{ t('Change pending','পরিবর্তন অপেক্ষমাণ') }}</small>@endif</td><td>{{ $record->is_active?t('Yes','হ্যাঁ'):t('No','না') }}</td><td>@if(($permissions['update']??false)&&!$pending->has($record->id))<button type="button" class="ret-btn alt" data-listui-open="employee-edit-{{ $record->id }}">{{ t('Edit','সম্পাদনা') }}</button>@endif</td>@endif</tr>
@empty<tr><td colspan="{{ $central?9:4 }}">{{ t('No employees found.','কোনো কর্মী পাওয়া যায়নি।') }}</td></tr>@endforelse
</tbody></table></div>{{ $records->links() }}</div>
@if($central&&($permissions['update']??false))@foreach($records as $record)@if(!$pending->has($record->id))
<div class="listui-overlay" id="employee-edit-{{ $record->id }}" data-listui-modal hidden><div class="listui-dialog" role="dialog" aria-modal="true" tabindex="-1"><div class="listui-dialog-head"><h2>{{ t('Edit Employee','কর্মী সম্পাদনা') }} · {{ $record->code }}</h2><button type="button" class="listui-dialog-close" data-listui-close>×</button></div><div class="listui-dialog-body">@include('public.business.admin.hr.employees.employee-list._form',['record'=>$record])</div></div></div>
@endif @endforeach @endif
</main></div>
@include('public.business.admin.shared.list-ui.scripts')
@endsection
