@php $catalogState=($catalogStatuses??collect())->get($record->id); @endphp
@if($catalogState)<span class="ret-help">{{ t('Approval','অনুমোদন') }}: {{ $catalogState->approval_status }} · {{ $catalogState->operation }}</span>@endif
@if(!$catalogState || ($catalogState->approval_status!=='Pending' && !($catalogState->operation==='create' && $catalogState->approval_status!=='Approved')))
<a class="ret-btn alt" href="{{ route('business.admin.configurations.products.edit',['record'=>$record->id]) }}">{{ t('View / Edit','দেখুন / সম্পাদনা') }}</a>

@if($record->is_active)<form method="POST" action="{{ route('business.admin.configurations.products.destroy',['record'=>$record->id]) }}" data-confirm="{{ t('Deactivate this product?','পণ্যটি নিষ্ক্রিয় করবেন?') }}" onsubmit="return confirm(this.dataset.confirm)" style="display:inline">@csrf @method('DELETE')<button class="ret-btn alt" type="submit">{{ t('Deactivate','নিষ্ক্রিয়') }}</button></form>@endif

@else<span class="ret-help">{{ t('Review in Pending Approvals','অনুমোদনের তালিকায় দেখুন') }}</span>@endif
