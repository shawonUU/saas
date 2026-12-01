@php
$key=$scopeType.':'.$entry->id;
$grant=$grants->get($key);
$roleGrant=$roleEntries->get($key);
@endphp
<div class="aau-scope-row"><div class="aau-scope-name"><strong>{{$entryLabel}}</strong><small>{{ucfirst($scopeType)}} · {{$entry->slug}}</small></div><div class="aau-rights">
@foreach($actions as $action=>$actionLabel)
@php
$value=$grant?->{'can_'.$action};
$state=$value===null ? 'inherit' : ((int)$value===1 ? 'allow' : 'deny');
$roleAllowed=(bool)($roleGrant?->{'can_'.$action} ?? false);
@endphp
<label class="aau-right"><span>{{$actionLabel}} <small>{{t('Role:','রোল:')}} {{$roleAllowed?t('Yes','হ্যাঁ'):t('No','না')}}</small></span><select class="aau-field" name="grants[{{$scopeType}}][{{$entry->id}}][{{$action}}]" aria-label="{{$entryLabel}} - {{$actionLabel}}" @disabled(!$canEdit)><option value="inherit" @selected($state==='inherit')>{{t('Inherit','রোল')}}</option><option value="allow" @selected($state==='allow')>{{t('Allow','অনুমতি')}}</option><option value="deny" @selected($state==='deny')>{{t('Deny','নিষেধ')}}</option></select></label>
@endforeach
</div></div>
