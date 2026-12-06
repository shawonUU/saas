<select class="cfg-input" form="{{ $filterForm }}" name="f[approval_status]" aria-label="{{ t('Approval Status','অনুমোদনের অবস্থা') }}">
 <option value="">{{ t('All','সব') }}</option>
 @foreach(['Pending'=>t('Pending','অপেক্ষমাণ'),'Approved'=>t('Approved','অনুমোদিত'),'Rejected'=>t('Rejected','প্রত্যাখ্যাত'),'Cancelled'=>t('Cancelled','বাতিল')] as $value=>$caption)<option value="{{ $value }}" @selected(request('f.approval_status')===$value)>{{ $caption }}</option>@endforeach
</select>
