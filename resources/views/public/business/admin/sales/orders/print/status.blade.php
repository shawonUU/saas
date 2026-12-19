<div class="op-status {{ $printMeta['cancelled'] ? 'op-status-cancelled' : ($printMeta['provisional'] ? 'op-status-warning' : '') }}">
    <strong>{{ $printMeta['statusLabel'] }}</strong>
    @if($printMeta['statusMessage'])<span>{{ $printMeta['statusMessage'] }}</span>@endif
</div>
