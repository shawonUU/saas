<div class="op-brand">
    @if($printMeta['logoUrl'])<img class="op-brand-logo" src="{{ $printMeta['logoUrl'] }}" alt="{{ $business->name }}">@endif
    <h2 class="op-business-name">{{ $business->name }}</h2>
    @if($printMeta['branchName'])<p><strong>{{ $printMeta['branchName'] }}</strong></p>@endif
    @if($printMeta['branchAddress'] ?: $business->address)<p class="op-pre">{{ $printMeta['branchAddress'] ?: $business->address }}</p>@endif
    @if($printMeta['branchPhone'] ?: $business->phone)<p>{{ t('Phone', 'ফোন') }}: {{ $printMeta['branchPhone'] ?: $business->phone }}</p>@endif
    @if($business->email)<p>{{ $business->email }}</p>@endif
</div>
