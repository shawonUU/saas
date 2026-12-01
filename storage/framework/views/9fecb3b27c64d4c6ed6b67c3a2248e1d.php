<?php $aaShowLabel=t('Show Column Filters','কলাম ফিল্টার দেখান'); $aaHideLabel=t('Hide Column Filters','কলাম ফিল্টার লুকান'); ?>
<script>
(()=>{const showLabel=<?php echo \Illuminate\Support\Js::from($aaShowLabel)->toHtml() ?>,hideLabel=<?php echo \Illuminate\Support\Js::from($aaHideLabel)->toHtml() ?>;const init=()=>{const toggle=document.querySelector('[data-aa-list-toggle]'),row=document.getElementById('aa-list-filter-row');if(!toggle||!row)return;
 toggle.addEventListener('click',()=>{const hidden=row.hidden=!row.hidden;toggle.setAttribute('aria-expanded',String(!hidden));const label=toggle.querySelector('span');if(label)label.textContent=hidden?showLabel:hideLabel;});
 const f=document.getElementById('aa-filter-form');f?.querySelector('select[name=per_page]')?.addEventListener('change',()=>f.requestSubmit());
};if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();})();
</script>
<?php /**PATH C:\laragon\www\saas-backend\resources\views/authority/admin/partials/list-script.blade.php ENDPATH**/ ?>