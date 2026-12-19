<script>
(()=>{
 document.querySelectorAll('form[data-subscription-submit]').forEach(form=>{
  form.addEventListener('submit',event=>{
   if(event.defaultPrevented)return;
   if(form.dataset.submitting==='1'){event.preventDefault();return;}
   if(!form.checkValidity())return;
   if(form.dataset.subscriptionConfirm&&!window.confirm(form.dataset.subscriptionConfirm)){event.preventDefault();return;}
   form.dataset.submitting='1';
   form.querySelectorAll('button[type="submit"]').forEach(button=>{button.disabled=true;button.setAttribute('aria-busy','true');});
  });
 });
 document.querySelectorAll('input[data-subscription-proof]').forEach(input=>{
  let objectUrl=null;
  const preview=document.getElementById(input.dataset.subscriptionProof);
  if(!preview)return;
  input.addEventListener('change',()=>{
   if(objectUrl)URL.revokeObjectURL(objectUrl);objectUrl=null;
   preview.hidden=true;preview.removeAttribute('src');
   const file=input.files?.[0];
   if(file&&['image/jpeg','image/png','image/webp'].includes(file.type)){
    objectUrl=URL.createObjectURL(file);preview.src=objectUrl;preview.hidden=false;
   }
  });
 });
})();
</script>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\portals\partials\subscription-billing-script.blade.php ENDPATH**/ ?>