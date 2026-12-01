@php $grant=$grants->get($type.':'.$node->id); @endphp
<div class="aa-tree-row"><strong>{{$label}}</strong><div class="aa-rights">
@foreach(['view'=>t('View','দেখা'),'create'=>t('Create','তৈরি'),'update'=>t('Update','আপডেট'),'delete'=>t('Delete','মুছা')] as $action=>$name)
<label>{{$name}}<input type="checkbox" name="grants[{{$type}}][{{$node->id}}][{{$action}}]" value="1" @checked((bool)($grant?->{'can_'.$action}??false)) @disabled($role->is_system)></label>
@endforeach
</div></div>