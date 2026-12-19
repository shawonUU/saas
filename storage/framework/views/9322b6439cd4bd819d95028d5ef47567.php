<?php if($canOrders??false): ?>
<style>
.order-print-dialog{--op-bg:#fff;--op-line:#e2e7ef;--op-ink:#172135;--op-muted:#626e82;--op-hover:#f5f6fb;width:min(440px,calc(100vw - 32px));max-height:calc(100dvh - 32px);margin:auto;padding:24px;border:1px solid var(--op-line);border-radius:18px;background:var(--op-bg);color:var(--op-ink);box-shadow:0 24px 80px #0003;overflow-y:auto;font:inherit}
.order-print-dialog::backdrop{background:#0b12277a}.order-print-dialog *{box-sizing:border-box}.order-print-dialog .order-print-heading{display:flex;align-items:start;justify-content:space-between;gap:12px}.order-print-dialog h2{font-size:19px;line-height:1.4;margin:0}.order-print-dialog p{font-size:13px;line-height:1.6;margin:6px 0 0;color:var(--op-muted);overflow-wrap:anywhere}.order-print-dialog [data-print-order-label]{font-weight:600;color:var(--op-ink)}
.order-print-close{flex:0 0 36px;width:36px;height:36px;border:1px solid var(--op-line);border-radius:9px;background:var(--op-bg);color:var(--op-ink);font-size:22px;cursor:pointer;display:grid;place-items:center}.order-print-choices{display:grid;gap:10px;margin:20px 0 14px}.order-print-choice{display:flex;align-items:center;gap:12px;min-height:78px;padding:14px;border:1px solid var(--op-line);border-radius:12px;color:var(--op-ink);text-decoration:none}.order-print-choice:hover{background:var(--op-hover);border-color:#8e8bcf}.order-print-choice:focus-visible,.order-print-close:focus-visible{outline:3px solid #7772d9;outline-offset:3px}.order-print-choice svg{flex:0 0 24px;width:24px;height:24px;stroke:currentColor;stroke-width:1.7;fill:none;stroke-linecap:round;stroke-linejoin:round}.order-print-choice span{min-width:0}.order-print-choice strong{display:block;font-size:14px;line-height:1.5}.order-print-choice small{display:block;margin-top:3px;color:var(--op-muted);font-size:12px;line-height:1.5}.order-print-choice .order-print-arrow{margin-left:auto;flex-basis:18px;width:18px;height:18px}
html[data-theme=dark] .order-print-dialog{--op-bg:#1d2738;--op-line:#344258;--op-ink:#f0f3fa;--op-muted:#abb6c9;--op-hover:#263349;color-scheme:dark}@media(max-width:380px){.order-print-dialog{padding:18px}.order-print-choice{padding:12px;gap:9px}}@media print{.order-print-dialog{display:none!important}}
</style>
<dialog class="order-print-dialog" id="order-print-dialog" aria-labelledby="order-print-title" aria-describedby="order-print-description">
 <div class="order-print-heading">
  <div><h2 id="order-print-title"><?php echo e(t('Print order','অর্ডার প্রিন্ট')); ?></h2><p data-print-order-label></p></div>
  <button class="order-print-close" type="button" data-print-close aria-label="<?php echo e(t('Close','বন্ধ করুন')); ?>">×</button>
 </div>
 <p id="order-print-description"><?php echo e(t('Choose the document you need.','প্রয়োজনীয় ডকুমেন্ট নির্বাচন করুন।')); ?></p>
 <div class="order-print-choices">
  <a class="order-print-choice" data-print-document="invoice" target="_blank" rel="noopener">
   <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 12h8M8 16h8"/></svg>
   <span><strong><?php echo e(t('Invoice','ইনভয়েস')); ?></strong><small><?php echo e(t('A4 · Items, totals and payment summary','A4 · পণ্য, মোট টাকা ও পেমেন্টের হিসাব')); ?></small></span>
   <svg class="order-print-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
  </a>
  <a class="order-print-choice" data-print-document="challan" target="_blank" rel="noopener">
   <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5zM3 8v9l9 5 9-5V8M12 13v9M7 5.8l9 5"/></svg>
   <span><strong><?php echo e(t('Delivery Challan','ডেলিভারি চালান')); ?></strong><small><?php echo e(t('A4 · Delivery details and quantities','A4 · ডেলিভারির তথ্য ও পণ্যের পরিমাণ')); ?></small></span>
   <svg class="order-print-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
  </a>
  <a class="order-print-choice" data-print-document="bill" target="_blank" rel="noopener">
   <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 3h16v18l-4-2-4 2-4-2-4 2V3zM8 7h8M8 11h8M8 15h4"/></svg>
   <span><strong><?php echo e(t('Bill Print','বিল প্রিন্ট')); ?></strong><small><?php echo e(t('80 / 58 mm · Compact thermal bill','৮০ / ৫৮ মিমি · ছোট থার্মাল বিল')); ?></small></span>
   <svg class="order-print-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
  </a>
 </div>
 <p><?php echo e(t('The preview opens in a new tab. Use Print to print or save as PDF.','প্রিভিউ নতুন ট্যাবে খুলবে। Print দিয়ে প্রিন্ট বা PDF হিসেবে সংরক্ষণ করুন।')); ?></p>
</dialog>
<?php endif; ?>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\partials\print-dialog.blade.php ENDPATH**/ ?>