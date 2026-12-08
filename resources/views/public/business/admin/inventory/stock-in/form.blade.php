@php
    $oldText = static fn ($key, $default = '') => is_scalar($value = old($key, $default)) ? (string) $value : '';
    $lineInput = old('items');
    $oldLines = is_array($lineInput) ? array_values(array_slice(array_filter($lineInput, 'is_array'), 0, 50)) : [];
@endphp
<div class="cfg-modal listui-overlay" id="stock-in-create" data-listui-modal @if($errors->any()) data-listui-reopen="1" @endif hidden>
    <section class="cfg-dialog listui-dialog" role="dialog" aria-modal="true" aria-labelledby="stock-in-form-title">
        <div class="cfg-dialog-header listui-dialog-head">
            <h2 id="stock-in-form-title">{{ t('New direct receipt', 'সরাসরি স্টক গ্রহণ') }}</h2>
            <button type="button" class="cfg-dialog-close listui-dialog-close" data-listui-close aria-label="{{ t('Close', 'বন্ধ') }}">×</button>
        </div>
        <div class="listui-dialog-body">
            @if($errors->any())
                <ul class="ret-error" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            @endif
            <p>{{ t('For purchased goods, use Purchase Receiving. For stock from another warehouse, use Stock Transfer.', 'কেনা পণ্যের জন্য Purchase Receiving এবং অন্য গুদাম থেকে আনা পণ্যের জন্য Stock Transfer ব্যবহার করুন।') }}</p>
            <form id="direct-receipt-form" method="POST" action="{{ route('business.admin.inventory.stock-in.store', ['business' => $businessKey]) }}">
                @csrf
                <input type="hidden" name="request_key" value="{{ $oldText('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                <input type="hidden" name="branch_context_id" value="{{ request()->attributes->get('current_branch')?->id }}">
                <div class="ret-grid">
                    <div class="ret-field">
                        <label for="stock-in-type">{{ t('Receipt type', 'গ্রহণের ধরন') }}</label>
                        <select id="stock-in-type" name="type" class="ret-input" required>
                            <option value="">{{ t('Select type', 'ধরন নির্বাচন করুন') }}</option>
                            @foreach($typeLabels as $value => $label)<option value="{{ $value }}" @selected($oldText('type') === $value)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="ret-field">
                        <label for="stock-in-warehouse">{{ t('Receiving warehouse', 'গ্রহণের গুদাম') }}</label>
                        <select id="stock-in-warehouse" name="warehouse_id" class="ret-input" required>
                            @unless($warehouses->count() === 1)<option value="">{{ t('Select warehouse', 'গুদাম নির্বাচন করুন') }}</option>@endunless
                            @foreach($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected($oldText('warehouse_id') === (string) $warehouse->id || $warehouses->count() === 1)>{{ t($warehouse->name, $warehouse->name_bn) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ret-field">
                        <label for="stock-in-reference">{{ t('Reference number', 'রেফারেন্স নম্বর') }}</label>
                        <input id="stock-in-reference" name="reference" class="ret-input" maxlength="80" required value="{{ $oldText('reference') }}">
                    </div>
                </div>
                <p class="ret-help" id="stock-in-type-help" aria-live="polite"></p>
                <div id="stock-in-lines"></div>
                <button type="button" class="ret-btn alt" id="stock-in-add">+ {{ t('Add item', 'পণ্য যোগ করুন') }}</button>
                <div class="ret-field" style="margin:14px 0">
                    <label for="stock-in-note">{{ t('Note (optional)', 'নোট (ঐচ্ছিক)') }}</label>
                    <textarea name="note" id="stock-in-note" class="ret-input" rows="2" maxlength="255">{{ $oldText('note') }}</textarea>
                </div>
                @if($variants->isEmpty() || $warehouses->isEmpty())
                    <p class="ret-error">{{ t('An active warehouse in this branch and an approved stock-tracked item are required.', 'এই শাখায় সক্রিয় গুদাম ও অনুমোদিত স্টক-ট্র্যাক করা পণ্য প্রয়োজন।') }}</p>
                @endif
                <button type="submit" class="ret-btn" @disabled($variants->isEmpty() || $warehouses->isEmpty())>{{ t('Submit receipt', 'রসিদ জমা দিন') }}</button>
            </form>
        </div>
    </section>
</div>
<template id="stock-in-line-template">
    <div class="stock-in-line">
        <div class="ret-field"><label>{{ t('Stock item / SKU', 'পণ্য / SKU') }}</label>
            <select class="ret-input" data-field="variant_id" required>
                <option value="">{{ t('Select stock item', 'পণ্য নির্বাচন করুন') }}</option>
                @foreach($variants as $variant)
                    <option value="{{ $variant->id }}" data-cost="{{ $variant->cost }}">{{ t($variant->product->name, $variant->product->name_bn) }} · {{ $variant->sku }}</option>
                @endforeach
            </select>
        </div>
        <div class="ret-field"><label>{{ t('Quantity', 'পরিমাণ') }}</label>
            <input type="number" class="ret-input" data-field="quantity" min="0.001" max="999999" step="0.001" required>
        </div>
        <div class="ret-field"><label>{{ t('Unit cost', 'একক মূল্য') }}</label>
            <input type="number" class="ret-input" data-field="unit_cost" min="0.01" max="99999999" step="0.01" required>
        </div>
        <button type="button" class="ret-btn alt" data-remove aria-label="{{ t('Remove item','পণ্য সরান') }}">×</button>
    </div>
</template>
<style>
.stock-in-line {display:grid;grid-template-columns:minmax(0,2fr) minmax(5rem,1fr) minmax(5rem,1fr) auto;gap:.6rem;align-items:end;margin:.8rem 0}
@media(max-width:650px){.stock-in-line{grid-template-columns:1fr 1fr auto}.stock-in-line .ret-field:first-child{grid-column:1/-1}}
</style>
<script>
(() => {
    const form = document.getElementById('direct-receipt-form');
    const type = form.elements.type;
    const holder = document.getElementById('stock-in-lines');
    const add = document.getElementById('stock-in-add');
    const template = document.getElementById('stock-in-line-template');
    const descriptions = {{ \Illuminate\Support\Js::from([
        'opening_balance' => t('Opening inventory for an item with no earlier movements in this warehouse.', 'এই গুদামে যে পণ্যের আগে কোনো স্টক মুভমেন্ট হয়নি তার প্রারম্ভিক মজুত।'),
        'owner_contribution' => t('Inventory supplied by the owner as capital. Enter the contributed unit value.', 'মালিক মূলধন হিসেবে যে পণ্য দিয়েছেন তার একক মূল্য লিখুন।'),
        'free_receipt' => t('Free samples or bonus goods are received at zero cost.', 'বিনামূল্যের নমুনা বা বোনাস পণ্য শূন্য মূল্যে গ্রহণ করা হবে।'),
    ]) }};
    let nextIndex = 0;
    function syncCost(row) {
        const cost = row.querySelector('[data-field="unit_cost"]');
        const free = type.value === 'free_receipt';
        if (free && !cost.readOnly) {
            cost.dataset.enteredCost = cost.value;
            cost.value = '0';
        } else if (!free && cost.readOnly) {
            cost.value = cost.dataset.enteredCost || '';
        }
        cost.min = free ? '0' : '0.01';
        cost.readOnly = free;
    }
    function syncButtons() {
        const rows = Array.from(holder.children);
        add.disabled = rows.length >= 50;
        rows.forEach(row => row.querySelector('[data-remove]').disabled = rows.length === 1);
    }
    function addLine(values = {}) {
        if (holder.children.length >= 50) return;
        const row = template.content.firstElementChild.cloneNode(true);
        const index = nextIndex++;
        row.querySelectorAll('[data-field]').forEach(field => {
            const key = field.dataset.field;
            field.id = 'stock-in-line-' + index + '-' + key;
            field.previousElementSibling.htmlFor = field.id;
            field.name = 'items[' + index + '][' + key + ']';
            field.value = values[key] ?? (key === 'quantity' ? '1' : '');
        });
        const select = row.querySelector('select');
        const cost = row.querySelector('[data-field="unit_cost"]');
        select.addEventListener('change', () => {
            const catalogCost = select.selectedOptions[0]?.dataset.cost || '';
            if (cost.readOnly) cost.dataset.enteredCost = catalogCost;
            else cost.value = catalogCost;
        });
        row.querySelector('[data-remove]').addEventListener('click', () => {
            row.remove();
            syncButtons();
        });
        holder.appendChild(row);
        syncCost(row);
        syncButtons();
    }
    function updateType() {
        document.getElementById('stock-in-type-help').textContent = descriptions[type.value] || '';
        Array.from(holder.children).forEach(syncCost);
    }
    const previous = {{ \Illuminate\Support\Js::from($oldLines) }};
    if (previous.length) previous.forEach(addLine);
    else addLine();
    add.addEventListener('click', () => addLine());
    type.addEventListener('change', updateType);
    updateType();
})();
</script>
