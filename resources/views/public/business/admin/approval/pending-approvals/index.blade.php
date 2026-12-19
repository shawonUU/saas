@extends('public.business.admin.layout')
@push('styles')
@include('public.business.admin.configurations._workspace_styles')
@include('public.business.admin.approval._styles')
@endpush
@section('content')
@php $key=request()->route('business'); @endphp
<div class="workspace-layout approval-page">
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
<div class="ap-head"><div><small>{{ t('Approval / Queue','অনুমোদন / তালিকা') }}</small><h1>{{ t('Pending Approvals','অপেক্ষারত অনুমোদন') }}</h1><p>{{ t('Each step is assigned to one named user, in sequence.','প্রতিটি ধাপ ক্রমানুসারে একজন নির্দিষ্ট ইউজারের দায়িত্বে থাকবে।') }}</p></div><a class="ap-btn" href="{{ route('business.admin.approval.approval-workflows.index',['business'=>$key]) }}">{{ t('Workflows','ওয়ার্কফ্লো') }}</a></div>
@if($errors->any())<div class="ap-notice ap-warning" role="alert"><strong>{{ t('Review could not be saved.','সিদ্ধান্ত সংরক্ষণ হয়নি।') }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="ap-toolbar" style="flex-wrap:wrap">
@foreach(['inbox'=>t('My Pending Approvals','আমার অপেক্ষমাণ অনুমোদন'),'mine'=>t('My Requests','আমার আবেদন'),'history'=>t('Approval History','অনুমোদনের ইতিহাস')]+($isOwner?['all'=>t('All Requests','সব আবেদন')]:[]) as $k=>$label)
<a class="ap-btn {{ $tab===$k?'primary':'' }}" href="{{ route('business.admin.approval.pending-approvals.index',['business'=>$key,'tab'=>$k]) }}">{{ $label }}</a>@endforeach
</div>
<details class="ap-card" style="padding:12px;margin-bottom:12px"><summary>{{ t('Approval notifications','অনুমোদন বিজ্ঞপ্তি') }} ({{ $unread }} {{ t('unread','অপঠিত') }})</summary>
@forelse($notifications as $notice)<div class="ap-note">#{{ $notice->approval_request_id }} · {{ $notice->event_type }} · {{ t('Step','ধাপ') }} {{ $notice->step_order }} · {{ $notice->created_at }} @if(!$notice->read_at) · {{ t('New','নতুন') }} @endif</div>@empty <p>{{ t('No notifications','কোনো বিজ্ঞপ্তি নেই') }}</p>@endforelse
@if($unread)<form method="POST" action="{{ route('business.admin.approval.pending-approvals.notifications.read',['business'=>$key]) }}">@csrf<button class="ap-btn">{{ t('Mark all read','সব পড়া হয়েছে') }}</button></form>@endif
</details>
<section class="ap-card">
<form class="ap-toolbar" method="GET"><input type="hidden" name="tab" value="{{ $tab }}"><span style="margin-right:auto">{{ $records->total() }} {{ t('matching records','রেকর্ড') }}</span><select name="approval_status" class="ap-btn"><option value="All" @selected($status==='All')>All</option><option value="Pending" @selected($status==='Pending')>Pending</option>@foreach(['Approved','Rejected','Cancelled'] as $filterStatus)<option value="{{ $filterStatus }}" @selected($status===$filterStatus)>{{ $filterStatus }}</option>@endforeach</select><button class="ap-btn primary" type="submit">{{ t('Filter','ফিল্টার') }}</button><a class="ap-btn" href="{{ route('business.admin.approval.pending-approvals.index',['business'=>$key]) }}">{{ t('Reset','রিসেট') }}</a></form>
<div class="ap-table-scroll"><table class="ap-table"><thead><tr><th>#</th><th>{{ t('Workflow','ওয়ার্কফ্লো') }}</th><th>{{ t('Record','রেকর্ড') }}</th><th>{{ t('Requested by','আবেদনকারী') }}</th><th>{{ t('Step / Assigned to','ধাপ / দায়িত্বপ্রাপ্ত') }}</th><th scope="col">{{ t('Approval Status','অনুমোদনের অবস্থা') }}</th><th data-admin-actions>{{ t('Actions','অ্যাকশন') }}</th></tr></thead><tbody>
@forelse($records as $item)
    @php $action = $actions[$item->id] ?? ['review'=>false,'cancel'=>false,'approver'=>'—']; @endphp
    <tr data-audit-table="approval_requests" data-audit-id="{{ $item->id }}">
        <td>{{ $item->id }}<small>{{ $item->created_at?->format('d M Y H:i') }}</small></td>
        <td><strong>{{ $item->workflow?->name ?? '—' }}</strong>@if($item->workflow_version_id)<small>v{{ $versions->get($item->workflow_version_id)?->version_no }}</small>@endif</td>
        <td class="ap-record">@if($item->subject_table === 'approval_deferred_actions')
            @php $queued = $deferredActions->get($item->id); @endphp
            <strong>{{ $queued?->route_name ?? t('Deferred action','অপেক্ষমাণ কাজ') }}</strong>
            <small>{{ strtoupper((string)($queued?->action_type ?? 'write')) }} · {{ t('Not posted before final approval','শেষ অনুমোদনের আগে কোনো পোস্টিং নয়') }}</small>
        @elseif($item->action_key)<strong>{{ $snapshots[$item->id]['number'] ?? ($item->subject_table.' #'.$item->subject_id) }}</strong><small>{{ $item->action_key }} · {{ $item->execution_status }}</small>@else<strong>{{ $item->subject_table }} #{{ $item->subject_id }}</strong>@endif</td>
        <td>{{ $item->requested_by ?: t('System','সিস্টেম') }}</td>
        <td><strong>{{ $item->current_step }} / {{ $action['step_count'] ?? $item->workflow?->steps?->count() ?? 1 }}</strong><small>{{ $action['approver'] }}</small>@if($item->step_due_at)<small>{{ t('Due','সময়সীমা') }}: {{ $item->step_due_at }} @if(now()->gt($item->step_due_at)) · {{ t('Overdue','বিলম্বিত') }} @endif</small>@endif</td>
        <td>@include('portals.partials.approval-status',['approvalRecord'=>$item])</td>
        <td>
            @if($action['review'] || $action['cancel'])
                <button type="button" class="ap-btn primary" data-ap-open="ap-decision-{{ $item->id }}">{{ $action['review'] ? t('Review','যাচাই') : t('Cancel Request','আবেদন বাতিল') }}</button>
            @else
                <button type="button" class="ap-btn" data-ap-open="ap-decision-{{ $item->id }}">{{ t('Details','বিস্তারিত') }}</button>
                <span class="ap-badge">{{ $item->approval_status === 'Pending' ? t('Waiting for approver','অনুমোদনকারীর অপেক্ষায়') : t('Processed','নিষ্পত্তি') }}</span>
            @endif
            @if($action['reassign']??false)<details><summary>{{ t('Reassign current step','বর্তমান ধাপের দায়িত্ব বদল') }}</summary><form method="POST" action="{{ route('business.admin.approval.pending-approvals.reassign',['business'=>$key,'record'=>$item->id]) }}">@csrf<input type="hidden" name="expected_step" value="{{ $item->current_step }}"><input type="hidden" name="expected_assignee" value="{{ $item->current_assignee_id }}"><label class="ap-field">{{ t('New approver','নতুন অনুমোদনকারী') }}<select name="to_user_id" required><option value="">{{ t('Choose a user','ইউজার বাছুন') }}</option>@foreach($users as $person)@if($person->id!=$item->requested_by && $person->id!=$item->current_assignee_id && $person->id!=auth('business_admin')->id())<option value="{{ $person->id }}">{{ $person->name }}</option>@endif @endforeach</select></label><label class="ap-field">{{ t('Reason','কারণ') }}<textarea name="reason" maxlength="2000" required></textarea></label><button class="ap-btn">{{ t('Reassign','দায়িত্ব বদল') }}</button></form></details>@endif
        </td>
    </tr>
@empty
    <tr><td colspan="7">{{ t('No matching approval requests.','কোনো আবেদন পাওয়া যায়নি।') }}</td></tr>
@endforelse
</tbody></table></div><div class="ap-pagination"><span>{{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} / {{ $records->total() }}</span>{{ $records->onEachSide(1)->links() }}</div></section>
@foreach($records as $item)
    @php $action = $actions[$item->id] ?? ['review'=>false,'cancel'=>false,'approver'=>'—']; @endphp
        <dialog class="ap-dialog" id="ap-decision-{{ $item->id }}"><form method="POST" action="{{ route('business.admin.approval.pending-approvals.decision',['business'=>$key,'record'=>$item->id]) }}">
            @csrf <input type="hidden" name="expected_step" value="{{ $item->current_step }}"><input type="hidden" name="_decision_record" value="{{ $item->id }}">
            <div class="ap-dialog-head"><h2>{{ t('Review approval request','অনুমোদনের আবেদন যাচাই') }} #{{ $item->id }}</h2><button type="button" class="ap-btn" data-ap-close aria-label="{{ t('Close','বন্ধ') }}">✕</button></div>
            <div class="ap-dialog-body">
                <div class="ap-note"><strong>{{ $item->workflow?->name }}</strong> · {{ $item->subject_table === 'approval_deferred_actions' ? ($deferredActions->get($item->id)?->route_name ?? 'Deferred') : $item->subject_table.' #'.$item->subject_id }}<br>{{ t('Step','ধাপ') }} {{ $item->current_step }} / {{ $action['step_count'] ?? $item->workflow?->steps?->count() ?? 1 }} · {{ $action['approver'] }}</div>
                @if(isset($snapshots[$item->id]))
                    @php $snapshot=$snapshots[$item->id]; @endphp
                    <div class="ap-note"><strong>{{ $snapshot['number'] }}</strong><br>@if(isset($snapshot['branch_id'])){{ t('Branch ID','শাখা আইডি') }}: {{ $snapshot['branch_id'] }} · @endif @if(isset($snapshot['supplier_id'])){{ t('Supplier ID','সরবরাহকারী আইডি') }}: {{ $snapshot['supplier_id'] }} · @endif @if(isset($snapshot['from_warehouse_id'])){{ t('From warehouse ID','উৎস গুদাম আইডি') }}: {{ $snapshot['from_warehouse_id'] }} → {{ t('To warehouse ID','গন্তব্য গুদাম আইডি') }}: {{ $snapshot['to_warehouse_id'] }} · @endif @if(isset($snapshot['warehouse_id'])){{ t('Warehouse ID','গুদাম আইডি') }}: {{ $snapshot['warehouse_id'] }} · @endif {{ t('Total','মোট') }}: {{ $snapshot['total'] }}<br>{{ $snapshot['notes'] ?? '' }}
                    @if(isset($snapshot['channel']))<br>{{ t('Channel','চ্যানেল') }}: {{ $snapshot['channel'] }} · {{ t('Customer ID','কাস্টমার আইডি') }}: {{ $snapshot['customer_id'] }}<br>{{ t('Subtotal','সাবটোটাল') }}: {{ $snapshot['subtotal'] }} · {{ t('Discount','ছাড়') }}: {{ $snapshot['discount'] }} · {{ t('Tax','কর') }}: {{ $snapshot['tax'] }} · {{ t('Shipping','ডেলিভারি') }}: {{ $snapshot['shipping'] }}@endif
                    @if(isset($snapshot['order_id']))<br>{{ t('Order ID','অর্ডার আইডি') }}: {{ $snapshot['order_id'] }}@endif
                    @if(isset($snapshot['delivery_status'])) · {{ t('Delivery','ডেলিভারি') }}: {{ $snapshot['delivery_status'] }}@endif
                    @if(isset($snapshot['calculation']['tax']))<br>{{ t('Return tax','রিটার্ন কর') }}: {{ $snapshot['calculation']['tax'] }}@endif
                    @if(array_key_exists('received', $snapshot['calculation'] ?? []))<br>{{ t('Goods physically received','পণ্য সরাসরি গ্রহণ করা হয়েছে') }}: {{ $snapshot['calculation']['received'] ? t('Yes','হ্যাঁ') : t('No','না') }}@endif
                    @if(isset($snapshot['requested_payment']))<br>{{ t('Payment on posting','পোস্টিংয়ের সময় পেমেন্ট') }}: {{ $snapshot['requested_payment'] }} ({{ $snapshot['payment_method'] }})@endif</div>
                    @if(isset($snapshot['customer_request_id']))<div class="ap-note">{{ t('Customer request','গ্রাহকের আবেদন') }} #{{ $snapshot['customer_request_id'] }} · {{ t('Order','অর্ডার') }} #{{ $snapshot['request_order_id'] }}<br>{{ t('Review note','পর্যালোচনা নোট') }}: {{ $snapshot['review_note'] ?? '—' }}</div>@endif
                    @if(isset($snapshot['catalog_change']))
                    @php $catalog=$snapshot['catalog_change']; @endphp
                    <div class="ap-note"><strong>{{ $catalog['scope'] }} · {{ strtoupper($catalog['operation']) }}</strong> · #{{ $catalog['record_id'] ?? '—' }}</div>
                    @php
                        $left=$catalog['before'];$right=$catalog['after'];
                        if($catalog['scope']==='products'){
                            $left=($left['product']??[])+['variants'=>$left['variants']??[]];
                            if(isset($right['data'])){$right=$right['data']+['new_images'=>$right['images']??[]];}
                        }
                        $left=\Illuminate\Support\Arr::dot($left);$right=\Illuminate\Support\Arr::dot($right);
                        $displayValue=fn($value)=>is_bool($value)?($value?t('Yes','হ্যাঁ'):t('No','না')):(is_array($value)?json_encode($value,JSON_UNESCAPED_UNICODE):($value??'—'));
                    @endphp
                    <div class="ap-table-scroll"><table class="ap-table"><thead><tr><th>{{ t('Field','ফিল্ড') }}</th><th>{{ t('Current value','বর্তমান মান') }}</th><th>{{ t('Requested value','আবেদিত মান') }}</th></tr></thead><tbody>
                    @foreach(array_unique(array_merge(array_keys($left),array_keys($right))) as $field)<tr><td>{{ $field }}</td><td>{{ $displayValue($left[$field]??null) }}</td><td>{{ array_key_exists($field,$right)?$displayValue($right[$field]):'—' }}</td></tr>@endforeach
                    </tbody></table></div>
                    @elseif(isset($snapshot['master_data']))
                    @php $master=$snapshot['master_data']; $before=$master['before']; $after=$master['after']; @endphp
                    <div class="ap-note"><strong>{{ $master['menu'] }} · {{ strtoupper($master['operation']) }}</strong> · #{{ $master['record_id'] }}</div>
                    <div class="ap-table-scroll"><table class="ap-table"><thead><tr><th>{{ t('Field','ফিল্ড') }}</th><th>{{ t('Current value','বর্তমান মান') }}</th><th>{{ t('Requested value','আবেদিত মান') }}</th></tr></thead><tbody>
                    @foreach(array_unique(array_merge(array_keys($before),array_keys($after))) as $field)<tr><td>{{ $field }}</td><td>{{ is_bool($before[$field]??null)?(($before[$field]??false)?'Yes':'No'):($before[$field]??'—') }}</td><td>{{ is_bool($after[$field]??null)?(($after[$field]??false)?'Yes':'No'):($after[$field]??'—') }}</td></tr>@endforeach
                    </tbody></table></div>
                    @elseif(isset($snapshot['finance_details']))
                    <div class="ap-note">@php $financeLabels=['method'=>t('Method','পদ্ধতি'),'expense_date'=>t('Expense date','খরচের তারিখ'),'direction'=>t('Direction','দিক'),'reference'=>t('Reference','রেফারেন্স'),'voucher_type'=>t('Voucher type','ভাউচারের ধরন'),'kind'=>t('Payment type','পেমেন্টের ধরন'),'document_id'=>t('Document ID','ডকুমেন্ট আইডি'),'document_no'=>t('Document number','ডকুমেন্ট নম্বর'),'party_id'=>t('Party ID','গ্রাহক/সরবরাহকারী আইডি'),'order'=>t('Order','অর্ডার'),'order_id'=>t('Order ID','অর্ডার আইডি'),'gateway_payment_id'=>t('Gateway payment ID','গেটওয়ে পেমেন্ট আইডি'),'gross'=>t('Gross','মোট'),'fee'=>t('Fee','ফি'),'net'=>t('Net','নিট'),'bank_reference'=>t('Bank reference','ব্যাংক রেফারেন্স'),'previous_status'=>t('Previous delivery status','আগের ডেলিভারি অবস্থা'),'previous_tracking'=>t('Previous tracking','আগের ট্র্যাকিং'),'new_status'=>t('Requested delivery status','আবেদিত ডেলিভারি অবস্থা'),'new_tracking'=>t('Requested tracking','আবেদিত ট্র্যাকিং')]; @endphp @foreach($snapshot['finance_details'] as $field=>$value)@if(isset($financeLabels[$field]))<div><strong>{{ $financeLabels[$field] }}:</strong> {{ $value }}</div>@endif @endforeach</div>
                    @if(!empty($snapshot['journal_lines']))<div class="ap-table-scroll"><table class="ap-table"><thead><tr><th>{{ t('Account','হিসাব') }}</th><th>{{ t('Debit','ডেবিট') }}</th><th>{{ t('Credit','ক্রেডিট') }}</th></tr></thead><tbody>@foreach($snapshot['journal_lines']??[] as $line)<tr><td>{{ $line['account'] }}</td><td>{{ $line['debit'] }}</td><td>{{ $line['credit'] }}</td></tr>@endforeach</tbody></table></div>@endif
                    @if(isset($snapshot['finance_details']['delivery_details']))
                    @php
                        $deliveryDetails=$snapshot['finance_details']['delivery_details'];
                        $deliveryDetailLabels=['customer_name'=>t('Recipient name','প্রাপকের নাম'),'customer_phone'=>t('Recipient phone','প্রাপকের ফোন'),'customer_address'=>t('Delivery address','ডেলিভারি ঠিকানা'),'delivery_method'=>t('Delivery method','ডেলিভারির পদ্ধতি'),'courier_name'=>t('Courier','কুরিয়ার'),'tracking_number'=>t('Tracking number','ট্র্যাকিং নম্বর'),'rider_name'=>t('Rider name','রাইডারের নাম'),'rider_phone'=>t('Rider phone','রাইডারের ফোন'),'delivery_instructions'=>t('Delivery instructions','ডেলিভারির নির্দেশনা')];
                    @endphp
                    <div class="ap-note"><strong>{{ t('Requested delivery details','আবেদিত ডেলিভারি তথ্য') }}</strong>
                    @foreach($deliveryDetailLabels as $field=>$label)<div><strong>{{ $label }}:</strong> {{ $deliveryDetails[$field] ?? '—' }}</div>@endforeach
                    @if(filled($snapshot['finance_details']['reason']??null))<div><strong>{{ t('Confirmation / reason','নিশ্চিতকরণ / কারণ') }}:</strong> {{ $snapshot['finance_details']['reason'] }}</div>@endif
                    </div>
                    @endif
                    @else
                    @php
                        $showRestock = collect($snapshot['items'])->contains(fn($line) => array_key_exists('restock', $line));
                    @endphp
                    <div class="ap-table-scroll"><table class="ap-table"><thead><tr><th>{{ t('Variant ID','ভ্যারিয়েন্ট আইডি') }}</th><th>{{ t('Quantity','পরিমাণ') }}</th><th>{{ t('Cost','মূল্য') }}</th><th>{{ t('Selling price','বিক্রয় মূল্য') }}</th>@if($showRestock)<th>{{ t('Stock disposition','স্টকে ফেরতের সিদ্ধান্ত') }}</th>@endif<th>{{ t('Total','মোট') }}</th></tr></thead><tbody>@foreach($snapshot['items'] as $line)<tr><td>{{ $line['variant_id'] }}</td><td>{{ $line['quantity'] }}</td><td>{{ $line['cost'] }}</td><td>{{ $line['price'] ?? '—' }}</td>@if($showRestock)<td>{{ ($line['restock'] ?? true) ? t('Return to sellable stock','বিক্রিযোগ্য স্টকে ফেরত') : t('Damaged / no restock','ক্ষতিগ্রস্ত / স্টকে নয়') }}</td>@endif<td>{{ $line['total'] }}</td></tr>@endforeach</tbody></table></div>
                    @endif
                @endif
                @if($item->execution_branch_dates)<div class="ap-note"><strong>{{ t('Execution branch dates','কার্যকর হওয়ার শাখার তারিখ') }}</strong>@foreach((array)json_decode($item->execution_branch_dates,true) as $branchId=>$date)<div>{{ t('Branch ID','শাখা আইডি') }} {{ $branchId }}: {{ $date }}</div>@endforeach</div>@endif
                <div class="ap-note"><strong>{{ t('Decision history','সিদ্ধান্তের ইতিহাস') }}</strong>@foreach($item->decisions as $d)<div>{{ t('Step','ধাপ') }} {{ $d->step_order }} · User #{{ $d->actor_id }} · {{ $d->decision }} · {{ $d->created_at }} · {{ $d->comment }}</div>@endforeach
                @foreach($reassignments->get($item->id,collect()) as $r)<div>{{ t('Reassigned','দায়িত্ব বদল') }}: #{{ $r->from_user_id }} → #{{ $r->to_user_id }} · by #{{ $r->assigned_by }} · {{ $r->reason }} · {{ $r->created_at }}</div>@endforeach</div>
                @if($action['review'] || $action['cancel'])
                <label class="ap-field">{{ t('Decision','সিদ্ধান্ত') }}<select name="decision" required>
                    @if($action['review'])<option value="Approved">{{ t('Approve','অনুমোদন') }}</option><option value="Rejected">{{ t('Reject','প্রত্যাখ্যান') }}</option>@endif
                    @if($action['cancel'])<option value="Cancelled">{{ t('Cancel request','আবেদন বাতিল') }}</option>@endif
                </select></label>
                <label class="ap-field">{{ t('Reason / comment','কারণ / মন্তব্য') }}<textarea name="comment" maxlength="2000"></textarea></label>@endif
            </div>
            <div class="ap-dialog-footer"><button type="button" class="ap-btn" data-ap-close>{{ t('Close','বন্ধ') }}</button>@if($action['review'] || $action['cancel'])<button class="ap-btn primary" type="submit">{{ t('Confirm Decision','সিদ্ধান্ত নিশ্চিত করুন') }}</button>@endif</div>
        </form></dialog>
@endforeach
</main></div>
@php $approvalDecisionReopen=old('_decision_record'); @endphp
@push('scripts')
<script>(()=>{
    const reopen=@js($approvalDecisionReopen);
    if(reopen)document.getElementById('ap-decision-'+reopen)?.showModal();
    document.querySelectorAll('[data-ap-open]').forEach(button=>button.addEventListener('click',()=>document.getElementById(button.dataset.apOpen)?.showModal()));
    document.querySelectorAll('[data-ap-close]').forEach(button=>button.addEventListener('click',()=>button.closest('dialog')?.close()));
})();</script>
@endpush
@endsection
