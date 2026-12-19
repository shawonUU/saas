<?php echo $__env->make('public.business.admin.sales.orders.partials.print-dialog', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<script>
(()=>{document.querySelectorAll('form[data-order-submit]').forEach(form=>{form.addEventListener('submit',event=>{if(event.defaultPrevented)return;if(form.dataset.submitting==='1'){event.preventDefault();return;}if(!form.checkValidity())return;form.dataset.submitting='1';form.querySelectorAll('button[type="submit"]').forEach(button=>{button.disabled=true;button.setAttribute('aria-busy','true');});});});})();
(()=>{
 const dialog=document.getElementById('order-print-dialog');
 if(!dialog||typeof dialog.showModal!=='function')return;
 let trigger=null;
 document.addEventListener('click',event=>{
  const link=event.target.closest('[data-order-print]');
  if(!link||event.defaultPrevented||event.button!==0||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
  const choices=[...dialog.querySelectorAll('[data-print-document]')];
  const urls={invoice:link.dataset.printInvoice,challan:link.dataset.printChallan,bill:link.dataset.printBill};
  if(choices.some(choice=>!urls[choice.dataset.printDocument]))return;
  event.preventDefault();trigger=link;
  dialog.querySelector('[data-print-order-label]').textContent=link.dataset.printOrder||'';
  choices.forEach(choice=>{choice.href=urls[choice.dataset.printDocument];});
  dialog.showModal();choices[0]?.focus();
 });
 dialog.querySelector('[data-print-close]').addEventListener('click',()=>dialog.close());
 dialog.addEventListener('click',event=>{
  if(event.target.closest('[data-print-document]')){dialog.close();return;}
  if(event.target!==dialog)return;
  const bounds=dialog.getBoundingClientRect();
  if(event.clientX<bounds.left||event.clientX>bounds.right||event.clientY<bounds.top||event.clientY>bounds.bottom)dialog.close();
 });
 dialog.addEventListener('close',()=>{if(trigger?.isConnected)trigger.focus();});
})();
</script>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\partials\scripts.blade.php ENDPATH**/ ?>