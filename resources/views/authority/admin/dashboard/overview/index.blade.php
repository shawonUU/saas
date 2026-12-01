@extends('authority.admin.layout')
@section('content')
<div class="aa-page-head"><div><div class="aa-overline">{{ t('PLATFORM OVERVIEW','প্ল্যাটফর্ম সারাংশ') }}</div><h1>{{ t('Authority Dashboard','অথরিটি ড্যাশবোর্ড') }}</h1><p>{{ t('A clear view of the platform and the actions that need attention.','প্ল্যাটফর্মের বর্তমান অবস্থা ও প্রয়োজনীয় কাজ এক নজরে দেখুন।') }}</p></div><span class="aa-status positive">● {{t('Console active','কনসোল সক্রিয়')}}</span></div>
<div class="aa-card aa-dashboard-hero"><h2>{{t('Your platform. One control center.','আপনার প্ল্যাটফর্ম, একটি কন্ট্রোল সেন্টার।')}}</h2><p>{{t('Manage businesses, subscriptions, navigation and access without switching workspaces.','ব্যবসা, সাবস্ক্রিপশন, নেভিগেশন এবং অ্যাক্সেস একই জায়গায় নিয়ন্ত্রণ করুন।')}}</p></div>
<div class="aa-grid cols-4">
@foreach([[t('Total businesses','মোট বিজনেস'),$businesses,'◈'],[t('Pending approval','অনুমোদনের অপেক্ষায়'),$pending,'◷'],[t('Business categories','বিজনেস ক্যাটাগরি'),$categories,'▦'],[t('Subscription plans','সাবস্ক্রিপশন প্ল্যান'),$plans,'✧']] as $stat)
<div class="aa-card aa-card-stat"><small>{{ $stat[0] }}</small><strong>{{ number_format($stat[1]) }}</strong><span class="aa-stat-glyph" aria-hidden="true">{{ $stat[2] }}</span></div>
@endforeach
</div>
<div class="aa-card aa-quick-card"><h2>{{t('Quick management','দ্রুত পরিচালনা')}}</h2>
@php $access=app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class);$me=auth('authority')->user(); @endphp
@if($access->can($me,'businesses','directory'))<a class="aa-quick-link" href="{{route('authority.admin.businesses.directory.index')}}"><span>{{t('Business Directory','বিজনেস তালিকা')}}</span><span>↗</span></a>@endif
@if($access->can($me,'businesses','subscriptions','plans'))<a class="aa-quick-link" href="{{route('authority.admin.businesses.subscriptions.plans.index')}}"><span>{{t('Subscription Plans','সাবস্ক্রিপশন প্ল্যান')}}</span><span>↗</span></a>@endif
@if($access->can($me,'authorization','users'))<a class="aa-quick-link" href="{{route('authority.admin.authorization.users.index')}}"><span>{{t('Authority Users','অথরিটি ইউজার')}}</span><span>↗</span></a>@endif
@if($access->can($me,'platform-settings','navigation','modules'))<a class="aa-quick-link" href="{{route('authority.admin.navigation.modules.index')}}"><span>{{t('Authority Navigation','অথরিটি নেভিগেশন')}}</span><span>↗</span></a>@endif
</div>
@endsection
