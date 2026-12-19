<?php
    $oldText = static fn ($key, $default = '') => is_scalar($value = old($key, $default)) ? (string) $value : '';
    $lineInput = old('items');
    $oldLines = is_array($lineInput) ? array_values(array_slice(array_filter($lineInput, 'is_array'), 0, 50)) : [];
?>
<div class="cfg-modal listui-overlay" id="stock-in-create" data-listui-modal <?php if($errors->any()): ?> data-listui-reopen="1" <?php endif; ?> hidden>
    <section class="cfg-dialog listui-dialog" role="dialog" aria-modal="true" aria-labelledby="stock-in-form-title">
        <div class="cfg-dialog-header listui-dialog-head">
            <h2 id="stock-in-form-title"><?php echo e(t('New direct receipt', 'সরাসরি স্টক গ্রহণ')); ?></h2>
            <button type="button" class="cfg-dialog-close listui-dialog-close" data-listui-close aria-label="<?php echo e(t('Close', 'বন্ধ')); ?>">×</button>
        </div>
        <div class="listui-dialog-body">
            <?php if($errors->any()): ?>
                <ul class="ret-error" role="alert"><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($error); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul>
            <?php endif; ?>
            <p class="ret-help"><?php echo e(t('Select the source of this stock. Required approvals finish before stock and accounts are posted.', 'এই মজুতের উৎস নির্বাচন করুন। প্রয়োজনীয় অনুমোদন শেষ হলে মজুত ও হিসাব পোস্ট হবে।')); ?></p>
            <?php if($canReceivePurchase): ?><p class="ret-help"><?php echo e(t('Purchased from a supplier without a PO?', 'ক্রয় আদেশ ছাড়া সরবরাহকারীর কাছ থেকে কেনা হয়েছে?')); ?> <a href="<?php echo e(route('business.admin.purchase.receiving.create',['business'=>$businessKey])); ?>"><?php echo e(t('Use Purchase Receiving','Purchase Receiving ব্যবহার করুন')); ?></a></p><?php endif; ?>
            <form id="direct-receipt-form" method="POST" action="<?php echo e(route('business.admin.inventory.stock-in.store', ['business' => $businessKey])); ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="request_key" value="<?php echo e($oldText('request_key', (string) \Illuminate\Support\Str::uuid())); ?>">
                <input type="hidden" name="branch_context_id" value="<?php echo e(request()->attributes->get('current_branch')?->id); ?>">
                <div class="ret-grid">
                    <div class="ret-field">
                        <label for="stock-in-type"><?php echo e(t('Stock source / accounting', 'মজুতের উৎস / হিসাব')); ?></label>
                        <select id="stock-in-type" name="type" class="ret-input" required>
                            <option value=""><?php echo e(t('Select type', 'ধরন নির্বাচন করুন')); ?></option>
                            <?php $__currentLoopData = $typeLabels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($value); ?>" <?php if($oldText('type') === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div class="ret-field">
                        <label for="stock-in-warehouse"><?php echo e(t('Receiving warehouse', 'গ্রহণের গুদাম')); ?></label>
                        <select id="stock-in-warehouse" name="warehouse_id" class="ret-input" required>
                            <?php if (! ($warehouses->count() === 1)): ?><option value=""><?php echo e(t('Select warehouse', 'গুদাম নির্বাচন করুন')); ?></option><?php endif; ?>
                            <?php $__currentLoopData = $warehouses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $warehouse): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($warehouse->id); ?>" <?php if($oldText('warehouse_id') === (string) $warehouse->id || $warehouses->count() === 1): echo 'selected'; endif; ?>><?php echo e(t($warehouse->name, $warehouse->name_bn)); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div class="ret-field">
                        <label for="stock-in-reference"><?php echo e(t('Reference number', 'রেফারেন্স নম্বর')); ?></label>
                        <input id="stock-in-reference" name="reference" class="ret-input" maxlength="80" required value="<?php echo e($oldText('reference')); ?>">
                    </div>
                </div>
                <p class="ret-help" id="stock-in-type-help" aria-live="polite"></p>
                <div id="stock-in-lines"></div>
                <button type="button" class="ret-btn alt" id="stock-in-add">+ <?php echo e(t('Add item', 'পণ্য যোগ করুন')); ?></button>
                <div class="stock-in-value"><span><?php echo e(t('Receipt value','রসিদের মূল্য')); ?></span><strong><output id="stock-in-total" aria-live="polite">0.00</output></strong></div>
                <div class="ret-field" style="margin:14px 0">
                    <label for="stock-in-note"><?php echo e(t('Note (optional)', 'নোট (ঐচ্ছিক)')); ?></label>
                    <textarea name="note" id="stock-in-note" class="ret-input" rows="2" maxlength="255"><?php echo e($oldText('note')); ?></textarea>
                </div>
                <?php if($variants->isEmpty() || $warehouses->isEmpty()): ?>
                    <p class="ret-error"><?php echo e(t('An active warehouse in this branch and an approved stock-tracked item are required.', 'এই শাখায় সক্রিয় গুদাম ও অনুমোদিত স্টক-ট্র্যাক করা পণ্য প্রয়োজন।')); ?></p>
                <?php endif; ?>
                <button type="submit" class="ret-btn" <?php if($variants->isEmpty() || $warehouses->isEmpty()): echo 'disabled'; endif; ?>><?php echo e(t('Submit receipt', 'রসিদ জমা দিন')); ?></button>
            </form>
        </div>
    </section>
</div>
<template id="stock-in-line-template">
    <div class="stock-in-line">
        <div class="ret-field"><label><?php echo e(t('Stock item / SKU', 'পণ্য / SKU')); ?></label>
            <select class="ret-input" data-field="variant_id" required>
                <option value=""><?php echo e(t('Select stock item', 'পণ্য নির্বাচন করুন')); ?></option>
                <?php $__currentLoopData = $variants; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $variant): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($variant->id); ?>" data-cost="<?php echo e($variant->cost); ?>"><?php echo e(t($variant->product->name, $variant->product->name_bn)); ?> · <?php echo e($variant->sku); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        </div>
        <div class="ret-field"><label><?php echo e(t('Quantity', 'পরিমাণ')); ?></label>
            <input type="number" class="ret-input" data-field="quantity" min="0.001" max="999999" step="0.001" required>
        </div>
        <div class="ret-field"><label><?php echo e(t('Unit rate', 'একক দর')); ?></label>
            <input type="number" class="ret-input" data-field="unit_cost" min="0.01" max="99999999" step="0.01" required>
        </div>
        <div class="ret-field stock-in-line-total"><label><?php echo e(t('Line value','লাইনের মূল্য')); ?></label><output data-line-value>0.00</output></div>
        <button type="button" class="ret-btn alt" data-remove aria-label="<?php echo e(t('Remove item','পণ্য সরান')); ?>">×</button>
    </div>
</template>
<style>
.stock-in-line {display:grid;grid-template-columns:minmax(0,2fr) minmax(5rem,1fr) minmax(5rem,1fr) minmax(5rem,1fr) auto;gap:.6rem;align-items:end;margin:.8rem 0}.stock-in-line-total{padding:0 4px 10px;text-align:right}.stock-in-line-total output{font-size:13px;font-weight:650}.stock-in-value{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:14px 0;margin-top:12px;border-top:1px solid var(--rp-border);font-size:13px}.stock-in-value strong{font-size:22px}.stock-in-value output{overflow-wrap:anywhere}#stock-in-type-help{padding:11px 12px;border:1px solid var(--rp-border);border-radius:8px;line-height:1.7}#stock-in-type-help:empty{display:none}
@media(max-width:650px){.stock-in-line{grid-template-columns:1fr 1fr auto}.stock-in-line .ret-field:first-child{grid-column:1/-1}.stock-in-line .stock-in-line-total{grid-column:1/3;grid-row:3;display:flex;justify-content:space-between;align-items:center;text-align:left;padding:0}.stock-in-line [data-remove]{grid-column:3;grid-row:2}}
</style>
<script>
(() => {
    const form = document.getElementById('direct-receipt-form');
    const type = form.elements.type;
    const holder = document.getElementById('stock-in-lines');
    const add = document.getElementById('stock-in-add');
    const template = document.getElementById('stock-in-line-template');
    const descriptions = <?php echo e(\Illuminate\Support\Js::from([
        'opening_balance' => t('Opening inventory before the first movement in this warehouse. Debit: Inventory · Credit: Opening Equity.', 'এই গুদামে প্রথম মুভমেন্টের আগের প্রারম্ভিক মজুত। ডেবিট: মজুত · ক্রেডিট: প্রারম্ভিক মূলধন।'),
        'owner_contribution' => t('Stock contributed by the owner at the entered rate. Debit: Inventory · Credit: Owner Capital.', 'দেওয়া একক দরে মালিকের দেওয়া পণ্য। ডেবিট: মজুত · ক্রেডিট: মালিকের মূলধন।'),
        'free_receipt' => t('Free samples or bonus goods at zero cost. Quantity increases without a monetary journal.', 'বিনামূল্যের নমুনা বা বোনাস শূন্য দরে গ্রহণ হবে। পরিমাণ বাড়বে; টাকার জার্নাল হবে না।'),
    ])); ?>;
    let nextIndex = 0;
    const format = value => Number(value).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
    function calculate() {
        let cents = 0;
        Array.from(holder.children).forEach(row => {
            const units = Math.max(0,Math.round((Number(row.querySelector('[data-field="quantity"]').value)||0)*1000));
            const rate = Math.max(0,Math.round((Number(row.querySelector('[data-field="unit_cost"]').value)||0)*100));
            const line = Math.trunc(units/1000)*rate + Math.floor(((units%1000)*rate+500)/1000);
            cents += line;
            row.querySelector('[data-line-value]').textContent = format(line/100);
        });
        document.getElementById('stock-in-total').textContent = format(cents/100);
    }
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
            calculate();
        });
        row.querySelector('[data-remove]').addEventListener('click', () => {
            row.remove();
            syncButtons();
            calculate();
        });
        holder.appendChild(row);
        syncCost(row);
        syncButtons();
        calculate();
    }
    function updateType() {
        document.getElementById('stock-in-type-help').textContent = descriptions[type.value] || '';
        Array.from(holder.children).forEach(syncCost);
        calculate();
    }
    const previous = <?php echo e(\Illuminate\Support\Js::from($oldLines)); ?>;
    if (previous.length) previous.forEach(addLine);
    else addLine();
    add.addEventListener('click', () => addLine());
    type.addEventListener('change', updateType);
    form.addEventListener('input', calculate);
    form.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        if (form.dataset.submitting) { event.preventDefault(); return; }
        if (!form.checkValidity()) return;
        form.dataset.submitting = '1';
        form.querySelectorAll('button[type="submit"]').forEach(button => { button.disabled = true; button.setAttribute('aria-busy','true'); });
    });
    updateType();
})();
</script>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\inventory\stock-in\form.blade.php ENDPATH**/ ?>