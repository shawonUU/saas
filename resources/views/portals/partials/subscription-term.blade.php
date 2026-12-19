@php
    $termInterval = max(1, (int) ($interval ?? 1));
    $termYearly = strtolower((string) ($cycle ?? 'Monthly')) === 'yearly';
@endphp
@if($unlimited ?? false){{ t('No expiry date','মেয়াদ নির্ধারিত নেই') }}@else{{ $termInterval }} {{ $termYearly ? ($termInterval === 1 ? t('year','বছর') : t('years','বছর')) : ($termInterval === 1 ? t('month','মাস') : t('months','মাস')) }}@endif
