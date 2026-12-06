@if(isset($catalogPending) && $catalogPending->isNotEmpty())
<section class="cfg-panel ui-record-panel">
 <h2>{{ t('Pending catalog changes','অপেক্ষমাণ পণ্য ও রেসিপি পরিবর্তন') }}</h2>
 <p class="ret-help">{{ t('These requests have not changed live stock, pricing or recipes. Review them in Pending Approvals. Showing up to 100 requests.','এই আবেদনগুলো কার্যকর স্টক, মূল্য বা রেসিপি পরিবর্তন করেনি। Pending Approvals-এ পর্যালোচনা করুন। সর্বোচ্চ ১০০টি আবেদন দেখানো হচ্ছে।') }}</p>
 <div class="cfg-table-scroll"><table class="cfg-table ret-table"><thead><tr><th>{{ t('Request','আবেদন') }}</th><th data-admin-actions>{{ t('Action','কার্যক্রম') }}</th><th>{{ t('Record ID','রেকর্ড আইডি') }}</th><th>{{ t('Requested details','আবেদিত বিবরণ') }}</th><th>{{ t('Approval Status','অনুমোদনের অবস্থা') }}</th></tr></thead><tbody>
 @foreach($catalogPending as $change)
 @php $proposal=json_decode($change->after_data,true); @endphp
 <tr><td>CAT-{{ $change->id }}</td><td>{{ $change->operation }}</td><td>{{ $change->record_id ?? '—' }}</td><td>@if(isset($proposal['data'])){{ $proposal['data']['name'] ?? '' }} · {{ $proposal['data']['sku'] ?? '' }}@elseif(isset($proposal['food_variant_id'])){{ t('Food variant','খাবারের ভ্যারিয়েন্ট') }} #{{ $proposal['food_variant_id'] }} / {{ t('Ingredient variant','উপকরণ ভ্যারিয়েন্ট') }} #{{ $proposal['ingredient_variant_id'] }} · {{ $proposal['quantity'] }}@elseif(array_key_exists('is_ingredient',$proposal??[])){{ $proposal['is_ingredient']?t('Assign','বরাদ্দ'):t('Unassign','বরাদ্দ বাতিল') }}@else{{ t('Deactivate or remove','নিষ্ক্রিয় বা সরান') }}@endif</td><td>@include('portals.partials.approval-status',['approvalRecord'=>$change])</td></tr>
 @endforeach
 </tbody></table></div>
</section>
@endif
