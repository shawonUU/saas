@if($record->draft_lines)
<details><summary>{{ t('Voucher lines','ভাউচারের লাইন') }}</summary><table class="ret-table"><thead><tr><th>{{ t('Account','হিসাব') }}</th><th>{{ t('Debit','ডেবিট') }}</th><th>{{ t('Credit','ক্রেডিট') }}</th></tr></thead><tbody>@foreach(json_decode($record->draft_lines,true)??[] as $line)<tr><td>{{ $line['account_code'] }} · {{ $line['account_name'] }}</td><td>{{ $line['debit'] }}</td><td>{{ $line['credit'] }}</td></tr>@endforeach</tbody></table></details>
@endif
