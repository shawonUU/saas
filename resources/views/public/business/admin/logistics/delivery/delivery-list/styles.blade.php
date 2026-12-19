@include('public.business.admin.retail._styles')
@include('public.business.admin.shared.list-ui.styles')
<style>
body.admin-has-sidebar .dlv-page .ret-title .ret-mobile-nav{display:none}
.dlv-grid{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(300px,1fr);gap:18px;align-items:start}.dlv-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:18px}.dlv-stat{display:block;padding:17px;border:1px solid var(--rp-border);border-radius:12px;background:var(--rp-panel);color:var(--rp-ink);text-decoration:none}.dlv-stat strong{display:block;font-size:25px;margin:5px 0}.dlv-stat small,.dlv-muted{color:var(--rp-muted);font-size:12px}.dlv-stat[aria-current=true]{border-color:var(--rp-primary);box-shadow:inset 0 0 0 1px var(--rp-primary)}.dlv-badge{display:inline-flex;border-radius:7px;padding:6px 9px;font-size:11px;font-weight:700;background:#6e758718;color:var(--rp-ink);white-space:nowrap}.dlv-badge[data-state=ready],.dlv-badge[data-state=packed]{background:#6e68ec19;color:#5b45b8}.dlv-badge[data-state=shipped]{background:#1682c019;color:#176b91}.dlv-badge[data-state=delivered]{background:#19a56d19;color:#16774f}.dlv-badge[data-state=failed],.dlv-badge[data-state=returned]{background:#dc674f19;color:#a44531}.dlv-filters{display:grid;grid-template-columns:2fr 1fr 1fr 1fr 1fr auto;gap:10px;align-items:end}.dlv-filters label{font-size:11px;font-weight:700;display:grid;gap:6px}.dlv-card-title{font-size:15px;margin:0 0 15px}.dlv-person{display:block;font-weight:700}.dlv-meta{display:block;font-size:11px;color:var(--rp-muted);margin-top:4px}.dlv-data{display:grid;grid-template-columns:1fr 1fr;gap:15px}.dlv-data dt{font-size:11px;color:var(--rp-muted);margin-bottom:5px}.dlv-data dd{font-size:13px;margin:0;overflow-wrap:anywhere}.dlv-wide{grid-column:1/-1}.dlv-form{display:grid;gap:16px}.dlv-form .ret-grid{grid-template-columns:1fr 1fr}.dlv-form label{display:block;font-size:12px;font-weight:700;margin-bottom:6px}.dlv-form textarea{min-height:78px;resize:vertical}.dlv-form button:disabled{opacity:.55;cursor:wait}.dlv-table td{white-space:normal;vertical-align:top;min-width:110px}.dlv-table th:first-child,.dlv-table td:first-child{min-width:145px}.dlv-empty{padding:42px 18px;text-align:center;max-width:620px;margin:auto;color:var(--rp-muted);line-height:1.7}.dlv-note{padding:12px 14px;border:1px solid var(--rp-border);border-radius:9px;background:var(--rp-bg);font-size:12px;line-height:1.7}.dlv-history{margin:0;padding:0;list-style:none}.dlv-history li{padding:14px 0;border-bottom:1px solid var(--rp-border);font-size:12px;line-height:1.7}.dlv-history li:last-child{border-bottom:0}.dlv-progress{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 18px}.dlv-progress span{padding:7px 10px;border-radius:8px;background:var(--rp-bg);font-size:11px;color:var(--rp-muted)}.dlv-progress [aria-current=step]{background:var(--rp-primary);color:white}.dlv-amount{font-variant-numeric:tabular-nums;white-space:nowrap}.dlv-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.dlv-error-text{color:#a2323b;font-size:11px;margin-top:4px}.dlv-form [hidden]{display:none!important}html[data-theme=dark] .dlv-badge[data-state=ready],html[data-theme=dark] .dlv-badge[data-state=packed]{color:#c6baff}html[data-theme=dark] .dlv-badge[data-state=shipped]{color:#91d9fb}html[data-theme=dark] .dlv-badge[data-state=delivered]{color:#8de0b7}html[data-theme=dark] .dlv-badge[data-state=failed],html[data-theme=dark] .dlv-badge[data-state=returned],html[data-theme=dark] .dlv-error-text{color:#ffbaa6}@media(max-width:1250px){.dlv-filters{grid-template-columns:repeat(3,1fr)}}@media(max-width:900px){.dlv-grid{grid-template-columns:1fr}.dlv-filters{grid-template-columns:1fr 1fr}}@media(max-width:600px){.dlv-stats{grid-template-columns:1fr 1fr}.dlv-filters{grid-template-columns:1fr 1fr}.dlv-filters label:first-child{grid-column:1/-1}.dlv-form .ret-grid,.dlv-data{grid-template-columns:1fr}.dlv-wide{grid-column:auto}}
/* These lists use the shared advanced-filter modal; there is no column-filter row. */
.dlv-page .dlv-list-toolbar .listui-toolbar [data-listui-toggle]{display:none!important}
.dlv-mobile-summary{display:none}
.dlv-mobile-totals{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 12px;margin:2px 0 0}
.dlv-mobile-totals dt{font-size:10px;color:var(--rp-muted);margin-bottom:3px}
.dlv-mobile-totals dd{margin:0;font-size:12px;font-weight:750;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}
.dlv-page .dlv-table a:not(.ret-btn){color:var(--rp-primary);font-weight:700}
.dlv-page .ret-btn:disabled{opacity:.55;cursor:not-allowed}
html[data-theme=dark] .dlv-page{--rp-primary:#a69eff}
html[data-theme=dark] .dlv-page .ret-btn:not(.alt):not(.danger),html[data-theme=dark] .dlv-form .ret-btn:not(.alt):not(.danger){background:#6054cf}
html[data-theme=dark] .dlv-page .dlv-progress [aria-current=step]{background:#6054cf}
html[data-theme=dark] .dlv-list-toolbar .cfg-export-excel{color:#92e2b8!important;border-color:#427458!important;background:#1a3d30!important}
html[data-theme=dark] .dlv-list-toolbar .cfg-export-pdf{color:#ffb2c1!important;border-color:#865160!important;background:#432832!important}
@media(max-width:700px){
 .dlv-page .dlv-mobile-table{table-layout:fixed;white-space:normal}
 .dlv-page .dlv-mobile-table th,.dlv-page .dlv-mobile-table td{min-width:0;overflow-wrap:anywhere;white-space:normal;vertical-align:top}
 .dlv-page .dlv-mobile-table th:first-child,.dlv-page .dlv-mobile-table td:first-child{width:auto;min-width:0}
 .dlv-page .dlv-mobile-table th:last-child,.dlv-page .dlv-mobile-table td:last-child{width:88px;min-width:0}
 .dlv-page .dlv-mobile-table tr>:not(:first-child):not(:last-child){display:none}
 .dlv-page .dlv-mobile-table.dlv-mobile-report th:last-child,.dlv-page .dlv-mobile-table.dlv-mobile-report td:last-child{width:110px}
 .dlv-page .dlv-mobile-summary{display:grid;gap:6px;margin-top:9px;white-space:normal}
 .dlv-mobile-summary .dlv-meta{margin-top:0}
 .dlv-mobile-summary .dlv-badge{max-width:100%;white-space:normal}
 .dlv-page .dlv-mobile-table .admin-action-cell{white-space:normal!important}
 .dlv-page .dlv-mobile-table .admin-action-cell>.dlv-meta{font-size:10px}
 .dlv-page .dlv-mobile-table .admin-action-cell form:has(input[type=checkbox]){width:100%;white-space:normal}
 .dlv-page .dlv-mobile-table .admin-action-cell form:has(input[type=checkbox]) label{display:block;overflow-wrap:anywhere;font-size:10px;margin-bottom:6px}
}
</style>
