@extends('authority.admin.layout')
@section('content')
@php $aaDefaultPerPage=25; $aaListColumns=[['key'=>'time','type'=>'date'],['key'=>'business','type'=>'text'],['key'=>'record','type'=>'text'],['key'=>'action','type'=>'text'],['key'=>'actor','type'=>'text'],['key'=>null,'type'=>null]]; @endphp

<div class="aa-page-head"><div><div class="aa-overline">{{ t('Audit & Security','অডিট ও নিরাপত্তা') }}</div><h1>{{ t('Global Activity Logs','গ্লোবাল অ্যাক্টিভিটি লগ') }}</h1><p>{{ t('Database activity across the platform.','প্ল্যাটফর্ম জুড়ে ডাটাবেস পরিবর্তনের ইতিহাস।') }}</p></div></div>
<div class="aa-card aa-list-card">@include('authority.admin.partials.list-toolbar')
<div class="aa-scroll"><table class="aa-table"><thead><tr><th>{{t('Time','সময়')}}</th><th>{{t('Business','বিজনেস')}}</th><th>{{t('Record','রেকর্ড')}}</th><th>{{t('Action','অ্যাকশন')}}</th><th>{{t('Actor','কার্যকারী')}}</th><th>{{t('Changes','পরিবর্তন')}}</th></tr>@include('authority.admin.partials.list-filter-row')</thead><tbody>
@forelse($logs as $log)<tr><td>{{$log->created_at}}</td><td>{{$log->business_id??'Global'}}</td><td>{{$log->subject_table}} #{{$log->subject_id}}</td><td>{{$log->action}}</td><td>{{$log->actor_name?:($log->actor_id?:'System')}}</td><td><details><summary>{{t('View','দেখুন')}}</summary><pre style="white-space:pre-wrap;word-break:break-all;max-width:450px;font-size:10px">{{json_encode(['before'=>$log->old_values,'after'=>$log->new_values],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)}}</pre></details></td></tr>
@empty<tr><td colspan="6">{{t('No logs.','কোনো লগ নেই।')}}</td></tr>@endforelse
</tbody></table></div>@include('authority.admin.partials.list-pagination',['paginator'=>$logs])</div>
@endsection