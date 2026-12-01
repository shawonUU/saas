@php $grant=$grants->get($type.':'.$node->id); @endphp
<div class="aa-tree-row"><strong>{{$label}}</strong><div class="aa-rights">
@foreach(['view'=>t('View','দেখা'),'create'=>t('Create','তৈরি'),'update'=>t('Update','আপডেট'),'delete'=>t('Delete','মুছা')] as $action=>$labelAction)
@php $value=$grant?->{'can_'.$action}; @endphp
<label>{{$labelAction}}<select name="grants[{{$type}}][{{$node->id}}][{{$action}}]" aria-label="{{$label}} - {{$labelAction}}">
<option value="inherit" @selected($value===null)>—</option><option value="allow" @selected($value!==null && (int)$value===1)>✓</option><option value="deny" @selected($value!==null && (int)$value===0)>×</option>
</select></label>
@endforeach
</div></div>