@extends('authority.admin.layout')
@section('content')
<div class="aa-page-head"><div><div class="aa-overline">{{ t('Platform overview','প্ল্যাটফর্ম সারাংশ') }}</div><h1>{{ t('Authority Dashboard','অথরিটি ড্যাশবোর্ড') }}</h1><p>{{ t('Manage businesses, subscriptions and access from one place.','সব ব্যবসা, সাবস্ক্রিপশন ও অ্যাক্সেস এক জায়গায়।') }}</p></div></div>
<div class="aa-grid cols-4">
@foreach([[t('Businesses','বিজনেস'),$businesses],[t('Pending approval','অপেক্ষমান'),$pending],[t('Business categories','বিজনেস ক্যাটাগরি'),$categories],[t('Subscription plans','সাবস্ক্রিপশন প্ল্যান'),$plans]] as $item)
<div class="aa-card aa-card-stat"><small>{{ $item[0] }}</small><strong>{{ number_format($item[1]) }}</strong></div>
@endforeach
</div>
<div class="aa-card"><h2>{{ t('Quick management','দ্রুত পরিচালনা') }}</h2><div class="aa-actions">
@if(app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class)->can(auth('authority')->user(),'businesses','directory'))<a class="aa-button secondary" href="{{route('authority.admin.businesses.directory.index')}}">{{t('Business Directory','বিজনেস তালিকা')}}</a>@endif
@if(app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class)->can(auth('authority')->user(),'businesses','subscriptions','plans'))<a class="aa-button secondary" href="{{route('authority.admin.businesses.subscriptions.plans.index')}}">{{t('Subscription Plans','সাবস্ক্রিপশন প্ল্যান')}}</a>@endif
@if(app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class)->can(auth('authority')->user(),'authorization','users'))<a class="aa-button secondary" href="{{route('authority.admin.authorization.users.index')}}">{{t('Authority Users','অথরিটি ইউজার')}}</a>@endif
</div></div>
@endsection