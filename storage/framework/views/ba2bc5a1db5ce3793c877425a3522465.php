<style>
/* One navigation shell. Keep the bsn namespace isolated from feature-page styles. */
body{--business-sidebar-width:280px;--business-sidebar-top:76px}
body.bsn-collapsed{--business-sidebar-width:80px}
.workspace-layout:has(> [data-business-sidebar]),
.ret-page:has(> [data-business-sidebar]),
.business-admin-shell:has(> [data-business-sidebar]){
    display:grid;grid-template-columns:var(--business-sidebar-width) minmax(0,1fr);align-items:start;
    width:100%;max-width:none;min-height:calc(100dvh - var(--business-sidebar-top));
    margin:0;padding:0;gap:0;border:0;border-radius:0;
}
:is(.workspace-layout,.ret-page,.business-admin-shell):has(> [data-business-sidebar]) > .workspace-content{min-width:0}
#ws-sidebar-navigation.bsn-sidebar{
    --bsn-surface:#fff;--bsn-ink:#344054;--bsn-strong:#1d2939;--bsn-muted:#6b778b;
    --bsn-line:#e9edf3;--bsn-field:#f7f8fb;--bsn-hover:#f3f5f9;
    --bsn-accent:var(--primary,#6355d8);--bsn-selected:color-mix(in srgb,var(--bsn-accent) 9%,#fff);
    --bsn-icon-bg:color-mix(in srgb,var(--bsn-accent) 11%,#fff);
    position:sticky;inset:auto;top:var(--business-sidebar-top);align-self:start;isolation:isolate;
    display:flex;flex-direction:column;flex-wrap:nowrap;gap:0;overflow:hidden;
    width:var(--business-sidebar-width);min-width:0;max-width:none;
    height:var(--business-sidebar-height,calc(100dvh - var(--business-sidebar-top)));
    min-height:0;max-height:none;margin:0;padding:0;border:0;border-right:1px solid var(--bsn-line);
    border-radius:0;box-shadow:none;background:var(--bsn-surface);color:var(--bsn-ink);
    font-family:Inter,'Noto Sans Bengali',system-ui,-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;
    font-size:13px;font-weight:400;line-height:1.5;letter-spacing:normal;text-align:left;z-index:35;
    transform:none;transition:none;
}
html[data-theme="dark"] #ws-sidebar-navigation.bsn-sidebar{
    --bsn-surface:#172131;--bsn-ink:#d6deeb;--bsn-strong:#f3f5fa;--bsn-muted:#a1aec1;
    --bsn-line:#2b374a;--bsn-field:#202c3e;--bsn-hover:#233044;
    --bsn-selected:color-mix(in srgb,var(--bsn-accent) 20%,#172131);
    --bsn-icon-bg:color-mix(in srgb,var(--bsn-accent) 23%,#172131);
}
#ws-sidebar-navigation.bsn-sidebar *,#ws-sidebar-navigation.bsn-sidebar *::before,#ws-sidebar-navigation.bsn-sidebar *::after{box-sizing:border-box}
#ws-sidebar-navigation.bsn-sidebar :is(a,button,input,summary,form,p,label,strong,span){font-family:inherit;letter-spacing:normal;text-transform:none}
#ws-sidebar-navigation.bsn-sidebar :is(a,button,summary){-webkit-tap-highlight-color:transparent}
#ws-sidebar-navigation.bsn-sidebar :is(a,button,summary,input):focus-visible{outline:2px solid var(--bsn-accent);outline-offset:2px}
#ws-sidebar-navigation.bsn-sidebar [hidden]{display:none!important}
#ws-sidebar-navigation.bsn-sidebar .bsn-sprite{position:absolute;width:0;height:0;overflow:hidden;pointer-events:none}
#ws-sidebar-navigation.bsn-sidebar .bsn-icon{display:block;flex:0 0 auto;width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.75;stroke-linecap:round;stroke-linejoin:round;overflow:visible}
#ws-sidebar-navigation.bsn-sidebar .bsn-top{flex:0 0 auto;margin:0;padding:16px 16px 14px;border-bottom:1px solid var(--bsn-line)}
#ws-sidebar-navigation.bsn-sidebar .bsn-brand{display:flex;align-items:center;min-width:0;gap:10px;margin:0 0 17px;padding:0}
#ws-sidebar-navigation.bsn-sidebar .bsn-brand-avatar{display:grid;place-items:center;flex:0 0 36px;width:36px;height:36px;overflow:hidden;border:1px solid var(--bsn-line);border-radius:10px;background:var(--bsn-icon-bg);color:var(--bsn-strong);font-size:17px;font-weight:700;line-height:1}
#ws-sidebar-navigation.bsn-sidebar .bsn-brand-avatar img{display:block;width:100%;height:100%;object-fit:contain;background:var(--bsn-surface)}
#ws-sidebar-navigation.bsn-sidebar .bsn-brand-text{display:flex;flex-direction:column;flex:1;min-width:0;gap:3px}
#ws-sidebar-navigation.bsn-sidebar .bsn-brand-text strong{display:block;overflow:hidden;margin:0;color:var(--bsn-strong);font-size:13px;font-weight:650;line-height:1.4;text-overflow:ellipsis;white-space:nowrap}
#ws-sidebar-navigation.bsn-sidebar .bsn-brand-text > span{display:block;overflow:hidden;color:var(--bsn-muted);font-size:11px;font-weight:400;line-height:1.4;text-overflow:ellipsis;white-space:nowrap}
#ws-sidebar-navigation.bsn-sidebar .bsn-icon-button{display:inline-flex;align-items:center;justify-content:center;flex:0 0 32px;width:32px;height:34px;min-height:0;margin:0;padding:0;border:1px solid transparent;border-radius:8px;background:transparent;box-shadow:none;color:var(--bsn-muted);font-size:13px;line-height:1;cursor:pointer;transition:background .15s,color .15s}
#ws-sidebar-navigation.bsn-sidebar .bsn-icon-button:hover{background:var(--bsn-hover);color:var(--bsn-strong)}
#ws-sidebar-navigation.bsn-sidebar .bsn-collapse .bsn-icon{width:19px;height:19px}
#ws-sidebar-navigation.bsn-sidebar .bsn-close{display:none}
#ws-sidebar-navigation.bsn-sidebar .bsn-search-wrap{position:relative;display:block;min-width:0;margin:0;padding:0}
#ws-sidebar-navigation.bsn-sidebar .bsn-search{position:relative;display:block;margin:0;padding:0;font-weight:400}
#ws-sidebar-navigation.bsn-sidebar .bsn-search > .bsn-icon{position:absolute;top:12px;left:12px;width:16px;height:16px;color:var(--bsn-muted);pointer-events:none}
#ws-sidebar-navigation.bsn-sidebar .bsn-search input{display:block;width:100%;height:40px;min-width:0;min-height:0;max-width:none;margin:0;padding:0 34px 0 36px;border:1px solid var(--bsn-line);border-radius:9px;background:var(--bsn-field);box-shadow:none;color:var(--bsn-ink);font-size:12px;font-weight:400;line-height:normal;appearance:none;outline:none;transition:border-color .15s,box-shadow .15s}
#ws-sidebar-navigation.bsn-sidebar .bsn-search input::-webkit-search-cancel-button{appearance:none}
#ws-sidebar-navigation.bsn-sidebar .bsn-search input::placeholder{color:var(--bsn-muted);opacity:1}
#ws-sidebar-navigation.bsn-sidebar .bsn-search input:focus{border-color:var(--bsn-accent);box-shadow:0 0 0 3px color-mix(in srgb,var(--bsn-accent) 13%,transparent)}
#ws-sidebar-navigation.bsn-sidebar .bsn-search-clear{position:absolute;right:6px;top:6px;display:grid;place-items:center;width:28px;height:28px;min-height:0;margin:0;padding:0;border:0;border-radius:6px;background:transparent;box-shadow:none;color:var(--bsn-muted);cursor:pointer}
#ws-sidebar-navigation.bsn-sidebar .bsn-search-clear:hover{background:var(--bsn-line);color:var(--bsn-strong)}
#ws-sidebar-navigation.bsn-sidebar .bsn-search-clear .bsn-icon{width:14px;height:14px}
#ws-sidebar-navigation.bsn-sidebar .bsn-search-toggle{display:none}
#ws-sidebar-navigation.bsn-sidebar .bsn-scroll{display:block;flex:1 1 auto;min-height:0;min-width:0;margin:0;padding:12px 11px 18px;overflow:auto hidden;overflow-x:hidden;overflow-y:auto;scrollbar-width:thin;scrollbar-color:var(--bsn-line) transparent;overscroll-behavior:contain;scroll-behavior:auto}
#ws-sidebar-navigation.bsn-sidebar .bsn-scroll::-webkit-scrollbar{width:5px}
#ws-sidebar-navigation.bsn-sidebar .bsn-scroll::-webkit-scrollbar-thumb{border-radius:6px;background:var(--bsn-line)}
#ws-sidebar-navigation.bsn-sidebar .bsn-section-label{display:block;margin:17px 12px 7px;padding:0;color:var(--bsn-muted);font-size:10px;font-weight:600;line-height:1.5;user-select:none}
#ws-sidebar-navigation.bsn-sidebar .bsn-module{display:block;margin:0 0 3px;padding:0;border:0;border-radius:0;background:transparent;box-shadow:none}
#ws-sidebar-navigation.bsn-sidebar :is(.bsn-dashboard,.bsn-module-heading){position:relative;display:flex;align-items:center;gap:9px;min-width:0;min-height:45px;margin:0;padding:6px 9px;border:0;border-radius:9px;background:transparent;color:var(--bsn-ink);font-size:13px;font-weight:550;line-height:1.45;text-decoration:none;list-style:none;cursor:pointer;transition:background .15s,color .15s}
#ws-sidebar-navigation.bsn-sidebar summary::-webkit-details-marker{display:none}
#ws-sidebar-navigation.bsn-sidebar summary::marker{content:""}
#ws-sidebar-navigation.bsn-sidebar summary::after{content:none}
#ws-sidebar-navigation.bsn-sidebar :is(.bsn-dashboard,.bsn-module-heading):hover{background:var(--bsn-hover);color:var(--bsn-strong)}
#ws-sidebar-navigation.bsn-sidebar .bsn-module-icon{display:grid;place-items:center;flex:0 0 30px;width:30px;height:30px;border-radius:8px;background:transparent;color:var(--bsn-muted)}
#ws-sidebar-navigation.bsn-sidebar .bsn-label{display:block;flex:1;min-width:0;margin:0;color:inherit;overflow-wrap:anywhere;font-size:inherit;font-weight:inherit;line-height:inherit}
#ws-sidebar-navigation.bsn-sidebar .bsn-count{display:block;flex:0 0 auto;min-width:15px;margin:0;padding:0 2px;color:var(--bsn-muted);font-size:10px;font-weight:500;line-height:1.4;text-align:center;font-variant-numeric:tabular-nums}
#ws-sidebar-navigation.bsn-sidebar .bsn-chevron{width:13px;height:13px;margin:0 0 0 auto;color:var(--bsn-muted);transition:transform .16s}
#ws-sidebar-navigation.bsn-sidebar details[open] > summary > .bsn-chevron{transform:rotate(90deg)}
#ws-sidebar-navigation.bsn-sidebar .bsn-dashboard.bsn-is-current{background:var(--bsn-selected);color:var(--bsn-strong);font-weight:650}
#ws-sidebar-navigation.bsn-sidebar .bsn-module.bsn-is-current > .bsn-module-heading{color:var(--bsn-strong);font-weight:650}
#ws-sidebar-navigation.bsn-sidebar :is(.bsn-dashboard.bsn-is-current,.bsn-module.bsn-is-current > .bsn-module-heading) .bsn-module-icon{background:var(--bsn-icon-bg);color:var(--bsn-strong)}
#ws-sidebar-navigation.bsn-sidebar .bsn-module-content{display:block;margin:3px 0 7px 23px;padding:0 0 0 15px;border-left:1px solid var(--bsn-line)}
#ws-sidebar-navigation.bsn-sidebar .bsn-menu{display:block;margin:0;padding:0;border:0;border-radius:0;background:transparent;box-shadow:none}
#ws-sidebar-navigation.bsn-sidebar :is(.bsn-menu-heading,.bsn-menu-link,.bsn-child-link){position:relative;display:flex;align-items:center;gap:8px;min-width:0;min-height:36px;margin:2px 0;padding:8px 10px;border:0;border-radius:7px;background:transparent;color:var(--bsn-ink);font-size:12px;font-weight:450;line-height:1.5;text-decoration:none;list-style:none;cursor:pointer;transition:background .15s,color .15s}
#ws-sidebar-navigation.bsn-sidebar :is(.bsn-menu-heading,.bsn-menu-link,.bsn-child-link):hover{background:var(--bsn-hover);color:var(--bsn-strong)}
#ws-sidebar-navigation.bsn-sidebar .bsn-menu-text{display:block;flex:1;min-width:0;overflow-wrap:anywhere;font-size:inherit;font-weight:inherit;line-height:inherit}
#ws-sidebar-navigation.bsn-sidebar .bsn-menu.bsn-is-current > .bsn-menu-heading{color:var(--bsn-strong);font-weight:600}
#ws-sidebar-navigation.bsn-sidebar .bsn-children{display:block;margin:2px 0 5px 10px;padding:0 0 0 8px;border-left:1px solid var(--bsn-line)}
#ws-sidebar-navigation.bsn-sidebar .bsn-child-link{padding-left:11px;font-size:12px;line-height:1.5}
#ws-sidebar-navigation.bsn-sidebar .bsn-child-link > span{min-width:0;overflow-wrap:anywhere}
#ws-sidebar-navigation.bsn-sidebar :is(.bsn-menu-link,.bsn-child-link).bsn-is-current{background:var(--bsn-selected);color:var(--bsn-strong);font-weight:600}
#ws-sidebar-navigation.bsn-sidebar :is(.bsn-menu-link,.bsn-child-link).bsn-is-current::before{position:absolute;top:10px;bottom:10px;left:0;width:3px;border-radius:3px;background:var(--bsn-accent);content:""}
#ws-sidebar-navigation.bsn-sidebar .bsn-empty{margin:12px 10px;padding:12px 2px;color:var(--bsn-muted);font-size:12px;font-weight:400;line-height:1.75}
#ws-sidebar-navigation.bsn-sidebar .bsn-footer{display:flex;align-items:center;flex:0 0 auto;gap:10px;min-height:76px;margin:0;padding:15px 17px;border-top:1px solid var(--bsn-line);background:var(--bsn-surface)}
#ws-sidebar-navigation.bsn-sidebar .bsn-user-avatar{display:grid;place-items:center;flex:0 0 34px;width:34px;height:34px;border:1px solid var(--bsn-line);border-radius:50%;background:var(--bsn-field);color:var(--bsn-strong);font-size:13px;font-weight:600;line-height:1}
#ws-sidebar-navigation.bsn-sidebar .bsn-user-text{display:flex;flex-direction:column;flex:1;min-width:0;gap:3px}
#ws-sidebar-navigation.bsn-sidebar .bsn-user-text strong{display:block;overflow:hidden;margin:0;color:var(--bsn-strong);font-size:12px;font-weight:600;line-height:1.4;text-overflow:ellipsis;white-space:nowrap}
#ws-sidebar-navigation.bsn-sidebar .bsn-user-text > span{color:var(--bsn-muted);font-size:10px;font-weight:400;line-height:1.4}
#ws-sidebar-navigation.bsn-sidebar .bsn-logout-form{flex:0 0 auto;margin:0;padding:0;border:0}
#ws-sidebar-navigation.bsn-sidebar .bsn-logout:hover{background:color-mix(in srgb,#dc3545 9%,var(--bsn-surface));color:#c23949}
[data-ws-sidebar-toggle].bsn-header-toggle{display:inline-flex;align-items:center;justify-content:center;flex:0 0 38px;width:38px;height:38px;min-height:0;margin:0;padding:0;border:1px solid var(--border,#e5e9f0);border-radius:9px;background:var(--surface-alt,var(--surface,#fff));box-shadow:none;color:var(--muted,#667085);font:inherit;cursor:pointer}
[data-ws-sidebar-toggle].bsn-header-toggle:hover{background:var(--bg,#f5f7fb);color:var(--text,#263148)}
[data-ws-sidebar-toggle].bsn-header-toggle:focus-visible{outline:2px solid var(--primary,#6355d8);outline-offset:2px}
[data-ws-sidebar-toggle].bsn-header-toggle svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
body:has([data-business-sidebar]) .admin-main [data-ws-sidebar-toggle]{display:none!important}
[data-ws-sidebar-overlay]{display:none!important}
@media(min-width:1051px){
    body.bsn-collapsed #ws-sidebar-navigation.bsn-sidebar .bsn-top{padding:16px 14px 14px}
    body.bsn-collapsed #ws-sidebar-navigation.bsn-sidebar .bsn-brand{justify-content:center;margin-bottom:17px}
    body.bsn-collapsed #ws-sidebar-navigation.bsn-sidebar :is(.bsn-brand-avatar,.bsn-brand-text,.bsn-search,.bsn-search-clear,.bsn-label,.bsn-count,.bsn-chevron,.bsn-module-content,.bsn-section-label,.bsn-user-avatar,.bsn-user-text,.bsn-empty){display:none!important}
    body.bsn-collapsed #ws-sidebar-navigation.bsn-sidebar .bsn-collapse{flex-basis:40px;width:40px;height:36px}
    body.bsn-collapsed #ws-sidebar-navigation.bsn-sidebar .bsn-collapse .bsn-icon{transform:rotate(180deg)}
    body.bsn-collapsed #ws-sidebar-navigation.bsn-sidebar .bsn-search-toggle{display:flex;width:40px;height:40px;margin:0 auto;border-color:var(--bsn-line);background:var(--bsn-field)}
    body.bsn-collapsed #ws-sidebar-navigation.bsn-sidebar .bsn-scroll{padding:12px 11px 18px}
    body.bsn-collapsed #ws-sidebar-navigation.bsn-sidebar .bsn-dashboard{margin-bottom:14px}
    body.bsn-collapsed #ws-sidebar-navigation.bsn-sidebar :is(.bsn-dashboard,.bsn-module-heading){justify-content:center;min-height:44px;padding:6px;gap:0}
    body.bsn-collapsed #ws-sidebar-navigation.bsn-sidebar .bsn-module.bsn-is-current > .bsn-module-heading{background:var(--bsn-selected)}
    body.bsn-collapsed #ws-sidebar-navigation.bsn-sidebar .bsn-footer{justify-content:center;padding:15px 12px}
    body.bsn-collapsed #ws-sidebar-navigation.bsn-sidebar .bsn-logout{width:40px;height:40px}
}
@media(max-width:1050px){
    .workspace-layout:has(> [data-business-sidebar]),.ret-page:has(> [data-business-sidebar]),.business-admin-shell:has(> [data-business-sidebar]){display:block;width:100%;margin:0;padding:0;gap:0}
    #ws-sidebar-navigation.bsn-sidebar{position:fixed;inset:0 auto 0 0;top:0;display:flex;width:min(304px,calc(100vw - 24px));height:100dvh;min-height:0;max-height:100dvh;border-right:1px solid var(--bsn-line);border-radius:0;z-index:620;transform:translateX(-105%);visibility:hidden;transition:transform .2s ease,visibility .2s;box-shadow:12px 0 36px rgba(11,18,32,.16)}
    body.ws-sidebar-open #ws-sidebar-navigation.bsn-sidebar{transform:translateX(0);visibility:visible}
    #ws-sidebar-navigation.bsn-sidebar .bsn-top{padding-top:max(18px,env(safe-area-inset-top))}
    #ws-sidebar-navigation.bsn-sidebar .bsn-close{display:inline-flex;flex-basis:36px;width:36px;height:36px}
    #ws-sidebar-navigation.bsn-sidebar .bsn-collapse{display:none}
    #ws-sidebar-navigation.bsn-sidebar .bsn-search input{font-size:16px}
    #ws-sidebar-navigation.bsn-sidebar .bsn-module-heading{min-height:46px}
    #ws-sidebar-navigation.bsn-sidebar :is(.bsn-menu-heading,.bsn-menu-link,.bsn-child-link){min-height:40px}
    #ws-sidebar-navigation.bsn-sidebar .bsn-footer{padding-bottom:max(16px,env(safe-area-inset-bottom))}
    body.ws-sidebar-open{overflow:hidden;overscroll-behavior:none}
    body.ws-sidebar-open [data-business-sidebar-overlay]{position:fixed;inset:0;display:block!important;width:100%;height:100%;margin:0;border:0;padding:0;background:rgba(12,19,35,.48);backdrop-filter:blur(2px);z-index:610;cursor:pointer}
}
@media(prefers-reduced-motion:reduce){
    #ws-sidebar-navigation.bsn-sidebar,#ws-sidebar-navigation.bsn-sidebar *{transition:none!important;scroll-behavior:auto!important}
}
@media print{
    #ws-sidebar-navigation.bsn-sidebar,[data-ws-sidebar-overlay],[data-ws-sidebar-toggle]{display:none!important}
    .workspace-layout:has(> [data-business-sidebar]),.ret-page:has(> [data-business-sidebar]),.business-admin-shell:has(> [data-business-sidebar]){display:block!important}
}
</style>
<?php /**PATH C:\laragon\www\saas-backend\resources\views/public/business/admin/partials/sidebar-styles.blade.php ENDPATH**/ ?>