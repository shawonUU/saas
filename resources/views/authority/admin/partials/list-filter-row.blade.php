<tr class="aa-list-filter-row" id="aa-list-filter-row">
@foreach($aaListColumns as $aaColumn)
    <th>
        <div class="aa-list-filter-cell">
        @if(($aaColumn['key']??null)!==null && (($aaColumn['key']??null)!=='approval_status' || request()->attributes->get('authority_list_approval_filter',false)))
            @php $fieldKey=$aaColumn['key']; $selected=(string)data_get(request()->query('f',[]),$fieldKey,''); @endphp
            @if(($aaColumn['type']??'text')==='bool')
                <select form="aa-filter-form" class="aa-list-filter-input" name="f[{{$fieldKey}}]" aria-label="{{t('Filter','ফিল্টার')}} {{$fieldKey}}">
                    <option value="">{{t('All','সব')}}</option><option value="1" @selected($selected==='1')>{{t('Active','সক্রিয়')}}</option><option value="0" @selected($selected==='0')>{{t('Inactive','নিষ্ক্রিয়')}}</option>
                </select>
            @elseif(($aaColumn['type']??'text')==='approval')
                <select form="aa-filter-form" class="aa-list-filter-input" name="f[{{$fieldKey}}]" aria-label="{{t('Filter','ফিল্টার')}} {{$fieldKey}}">
                    <option value="">{{t('All','সব')}}</option>
                    @foreach(['Approved','Pending','Rejected','Cancelled'] as $status)<option value="{{$status}}" @selected($selected===$status)>{{$status}}</option>@endforeach
                </select>
            @else
                <input class="aa-list-filter-input" type="{{($aaColumn['type']??'')==='date'?'date':'search'}}" name="f[{{$fieldKey}}]" form="aa-filter-form" value="{{$selected}}" placeholder="{{t('Filter...','ফিল্টার...')}}" aria-label="{{t('Filter','ফিল্টার')}} {{$fieldKey}}" autocomplete="off">
            @endif
        @endif
        @if($loop->last)
            <button type="submit" form="aa-filter-form" class="aa-button aa-list-go" title="{{t('Apply filters','ফিল্টার প্রয়োগ')}}">{{t('Go','যাও')}}</button>
        @endif
        </div>
    </th>
@endforeach
</tr>
