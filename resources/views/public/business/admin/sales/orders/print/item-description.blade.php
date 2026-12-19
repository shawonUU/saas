<div class="op-item-name">{{ $item->name }}</div>
@if(is_array($item->modifier_snapshot) && $item->modifier_snapshot)
    <div class="op-item-detail">
        @foreach($item->modifier_snapshot as $modifier)
            @if(is_array($modifier) && filled($modifier['name'] ?? null))
                <p>{{ t((string) $modifier['name'], $modifier['name_bn'] ?? null) }}</p>
            @endif
        @endforeach
    </div>
@endif
@if($item->kitchen_note)<div class="op-item-detail op-pre">{{ $item->kitchen_note }}</div>@endif
