<style>
/* Same density, spacing and toolbar placement as public/business/admin/configurations/customers. */
.aa-card.aa-list-card{padding:0;overflow:hidden;border:1px solid var(--aa-line);background:var(--aa-panel);border-radius:16px;box-shadow:none}
.aa-list-toolbar{display:flex;justify-content:flex-end;align-items:center;gap:8px;min-height:60px;padding:10px 15px;margin:0;border-bottom:1px solid var(--aa-line);background:var(--aa-panel)}
.aa-list-toolbar-actions{display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:nowrap;max-width:100%;margin-left:auto}
.aa-list-toolbar .aa-list-per-page{flex:0 0 136px!important;min-width:136px!important;max-width:136px!important;width:136px!important;height:38px!important;padding:6px 11px!important;font-size:12px!important}
.aa-list-toolbar .aa-button{flex:0 0 auto;height:38px;min-height:38px;padding:0 12px!important;box-shadow:none!important;background:var(--aa-field);color:var(--aa-text)!important;border:1px solid var(--aa-line)!important;font-size:11.5px}
.aa-list-toolbar .aa-button:hover{color:var(--aa-accent)!important;background:var(--aa-soft)!important}
.aa-list-toolbar .aa-list-excel{color:#168459!important;border-color:rgba(22,132,89,.28)!important;background:rgba(22,132,89,.05)!important}
.aa-list-toolbar .aa-list-pdf{color:#c1485d!important;border-color:rgba(193,72,93,.28)!important;background:rgba(193,72,93,.05)!important}
.aa-list-separator{height:23px;width:1px;background:var(--aa-line);margin:0 2px}
.aa-list-card .aa-scroll{margin:0!important;max-width:100%;overflow-x:auto;scrollbar-width:thin}
.aa-list-card .aa-table{margin:0;min-width:680px;width:100%;border-collapse:collapse}
.aa-list-card .aa-table thead tr:first-child th{color:var(--aa-text);background:var(--aa-soft);font-size:11px;font-weight:800;text-transform:none;letter-spacing:0;padding:12px 13px;border-bottom:1px solid var(--aa-line);white-space:nowrap}
.aa-list-card .aa-table tbody td{padding:11px 13px;border-bottom:1px solid var(--aa-line);font-size:12px;vertical-align:middle}
.aa-list-card .aa-table tbody tr:last-child td{border-bottom:0}
.aa-list-card .aa-table tbody tr:hover{background:color-mix(in srgb,var(--aa-accent) 4%,var(--aa-panel))}
.aa-list-card .aa-table .aa-list-filter-row th{background:var(--aa-panel);border-bottom:1px solid var(--aa-line);padding:8px 7px;font-weight:400;letter-spacing:0}
.aa-list-filter-cell{display:flex;align-items:center;gap:5px;min-width:96px}
.aa-list-filter-input{width:100%;min-width:70px;max-width:100%;height:34px;min-height:34px;padding:5px 9px;color:var(--aa-text);background:var(--aa-field);border:1px solid var(--aa-line);border-radius:8px;outline:none;font-size:11px}
.aa-list-filter-input:focus{border-color:var(--aa-accent);box-shadow:0 0 0 2px var(--aa-accent-soft)}
.aa-list-go{padding:0 12px!important;min-height:34px!important;height:34px!important;border-radius:8px!important;box-shadow:none!important;font-size:11px!important}
.aa-list-card .aa-list-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 15px;margin:0;min-height:56px;border-top:1px solid var(--aa-line);background:var(--aa-soft);flex-wrap:wrap}
.aa-list-count{font-size:11px;color:var(--aa-muted)}.aa-list-pages{display:flex;align-items:center;gap:5px}.aa-list-pages a,.aa-list-pages span{display:flex;align-items:center;justify-content:center;min-height:32px;padding:0 10px;border:1px solid var(--aa-line);border-radius:8px;background:var(--aa-panel);font-size:11px;color:var(--aa-text)}.aa-list-pages a:hover{border-color:var(--aa-accent);color:var(--aa-accent)}.aa-list-pages .aa-list-page-disabled{opacity:.48}
.aa-list-card .aa-actions{gap:6px;display:flex;align-items:center;flex-wrap:wrap}.aa-list-card .aa-button.sm{padding:6px 9px;min-height:31px;font-size:11px;box-shadow:none}
.aa-page-head{margin:0 0 17px}.aa-page-head h1{font-size:24px}.aa-page-head p{font-size:12px}.aa-card.aa-list-card .aa-scroll{border-radius:0}
@media(max-width:950px){.aa-list-toolbar{flex-wrap:wrap}.aa-list-toolbar-actions{flex-wrap:wrap}.aa-list-toolbar .aa-list-per-page{flex-basis:125px!important;min-width:125px!important;max-width:125px!important}}
@media(max-width:510px){.aa-list-toolbar{padding:10px}.aa-list-toolbar-actions{justify-content:flex-end;width:100%;gap:6px}.aa-list-toolbar .aa-button{padding:0 9px!important;font-size:10px}.aa-list-separator{display:none}.aa-list-card .aa-list-footer{padding:10px}.aa-list-count{width:100%}}
</style>
<?php /**PATH C:\laragon\www\saas-backend\resources\views/authority/admin/partials/list-styles.blade.php ENDPATH**/ ?>