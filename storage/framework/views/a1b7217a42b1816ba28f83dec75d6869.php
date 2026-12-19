<style>
/* Consistent navigation on Dashboard, Configurations, Retail, E-commerce and Accounts. */
.workspace-layout,.ret-page{--ws-sidebar-width:284px;grid-template-columns:var(--ws-sidebar-width) minmax(0,1fr)}
.workspace-sidebar{--ws-side-surface:#fff;--ws-side-ink:#26334b;--ws-side-muted:#718098;--ws-side-border:#e9edf5;--ws-side-hover:#f1f4fb;--ws-side-accent:#5b50d9;--ws-side-accent-bg:#efedff;--ws-side-field:#f7f8fc;position:sticky;top:76px;height:calc(100vh - 76px);background:var(--ws-side-surface);color:var(--ws-side-ink);border-right:1px solid var(--ws-side-border);min-width:0;display:flex;flex-direction:column;z-index:30;box-shadow:4px 0 18px rgba(25,40,70,.018)}
html[data-theme="dark"] .workspace-sidebar{--ws-side-surface:#182234;--ws-side-ink:#f0f3fb;--ws-side-muted:#a9b6ca;--ws-side-border:#344257;--ws-side-hover:#26334a;--ws-side-accent:#c0b8ff;--ws-side-accent-bg:#332e5a;--ws-side-field:#222e43}
.workspace-sidebar .ws-sidebar-sprite{position:absolute;width:0;height:0;overflow:hidden;pointer-events:none}
.workspace-sidebar .ws-svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.85;stroke-linecap:round;stroke-linejoin:round;flex-shrink:0;overflow:visible}
.workspace-sidebar .ws-side-top{flex:0 0 auto;padding:0px 16px 15px;border-bottom:1px solid var(--ws-side-border)}
.workspace-sidebar .ws-side-brand{display:flex;align-items:center;gap:10px;min-width:0}
.workspace-sidebar .ws-brand-avatar{display:grid;place-items:center;width:40px;height:40px;flex:0 0 40px;border-radius:12px;background:var(--ws-side-accent-bg);color:var(--ws-side-accent);font-size:20px;font-weight:800;overflow:hidden}
.workspace-sidebar .ws-brand-avatar img{width:100%;height:100%;object-fit:contain;background:var(--ws-side-surface)}
.workspace-sidebar .ws-side-brand-text{display:flex;flex-direction:column;min-width:0;flex:1;gap:3px}
.workspace-sidebar .ws-side-brand-text strong{display:block;color:var(--ws-side-ink);font-size:13px;line-height:1.3;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.workspace-sidebar .ws-side-brand-text small{display:block;color:var(--ws-side-muted);font-size:10px;line-height:1.4;font-weight:600}
.workspace-sidebar .ws-close-sidebar{display:none;align-items:center;justify-content:center;width:32px;height:32px;flex:0 0 32px;border:1px solid var(--ws-side-border);border-radius:9px;background:var(--ws-side-field);color:var(--ws-side-muted)}
.workspace-sidebar .ws-close-sidebar:hover{background:var(--ws-side-hover);color:var(--ws-side-ink)}
.workspace-sidebar .ws-side-search{display:block;position:relative;margin:0px 0 0;min-width:0}
.workspace-sidebar .ws-side-search>.ws-svg{position:absolute;left:13px;top:12px;width:17px;height:17px;color:var(--ws-side-muted);pointer-events:none}
.workspace-sidebar .ws-side-search input{display:block;width:100%;height:41px;min-width:0;padding:0 12px 0 40px;border:1px solid var(--ws-side-border);border-radius:11px;background:var(--ws-side-field);color:var(--ws-side-ink);font-size:12px;font-weight:500;outline:0}
.workspace-sidebar .ws-side-search input::placeholder{color:var(--ws-side-muted);opacity:.9}
.workspace-sidebar .ws-side-search input:focus{border-color:var(--ws-side-accent);box-shadow:0 0 0 3px rgba(95,80,220,.11)}
.workspace-sidebar .ws-side-scroll{display:block;flex:1;min-height:0;padding:0px 11px 14px;overflow-x:hidden;overflow-y:auto;scrollbar-width:thin;scrollbar-color:var(--ws-side-border) transparent;overscroll-behavior:contain}
.workspace-sidebar .ws-nav-label{padding:0 12px;margin:0 0 11px;color:var(--ws-side-muted);font-size:10px;font-weight:800;letter-spacing:1.05px;line-height:1.5}
.workspace-sidebar .ws-nav-modules-label{margin:25px 0 11px;padding-top:0}
.workspace-sidebar .ws-nav-dashboard{display:flex;align-items:center;gap:12px;min-height:43px;padding:0 13px;border-radius:10px;color:var(--ws-side-ink);font-size:13px;font-weight:700;text-decoration:none;transition:background .15s,color .15s}
.workspace-sidebar .ws-nav-dashboard .ws-svg{width:18px;height:18px;color:var(--ws-side-muted)}
.workspace-sidebar .ws-nav-dashboard:hover{background:var(--ws-side-hover);color:var(--ws-side-ink)}
.workspace-sidebar .ws-nav-dashboard.active{background:var(--ws-side-accent-bg);color:var(--ws-side-accent)}
.workspace-sidebar .ws-nav-dashboard.active .ws-svg{color:var(--ws-side-accent)}
.workspace-sidebar .ws-module,.workspace-sidebar .ws-menu{margin:0 0 3px;min-width:0}
.workspace-sidebar .ws-module[hidden],.workspace-sidebar .ws-menu[hidden],.workspace-sidebar .ws-menu-direct[hidden],.workspace-sidebar .ws-children a[hidden]{display:none!important}
.workspace-sidebar .ws-module>summary,.workspace-sidebar .ws-menu>summary{list-style:none;user-select:none;outline-offset:1px;cursor:pointer}
.workspace-sidebar .ws-module>summary::-webkit-details-marker,.workspace-sidebar .ws-menu>summary::-webkit-details-marker{display:none}
.workspace-sidebar .ws-module>summary::marker,.workspace-sidebar .ws-menu>summary::marker{content:''}
.workspace-sidebar .ws-module>.ws-module-label{display:flex;align-items:center;gap:10px;width:100%;min-height:45px;padding:6px 11px;border-radius:11px;background:transparent;color:var(--ws-side-ink);font-size:13px;letter-spacing:0;text-transform:none;font-weight:750;transition:background .15s,color .15s}
.workspace-sidebar .ws-module>.ws-module-label:hover{background:var(--ws-side-hover);color:var(--ws-side-ink)}
.workspace-sidebar .ws-module>.ws-module-label.active{background:var(--ws-side-accent-bg);color:var(--ws-side-accent)}
.workspace-sidebar .ws-module-icon-wrap{width:29px;height:29px;display:grid;place-items:center;flex:0 0 29px;border-radius:9px;background:var(--ws-side-field);color:var(--ws-side-muted)}
.workspace-sidebar .ws-module>.ws-module-label.active .ws-module-icon-wrap{background:var(--ws-side-surface);color:var(--ws-side-accent)}
.workspace-sidebar .ws-module>.ws-module-label .ws-module-icon{width:17px;height:17px}
.workspace-sidebar .ws-module>.ws-module-label .ws-module-name{display:block;flex:1;min-width:0;color:inherit;font-size:12.5px;font-weight:750;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.workspace-sidebar .ws-module-count{display:grid;place-items:center;flex:0 0 auto;min-width:21px;height:21px;padding:0 5px;background:var(--ws-side-field);color:var(--ws-side-muted);border-radius:7px;font-size:10px;font-weight:800;letter-spacing:0}
.workspace-sidebar .ws-module>.ws-module-label.active .ws-module-count{background:var(--ws-side-surface);color:var(--ws-side-accent)}
.workspace-sidebar .ws-module>.ws-module-label .ws-module-chevron{width:14px;height:14px;transform:rotate(0deg);transition:transform .17s}
.workspace-sidebar .ws-module[open]>.ws-module-label .ws-module-chevron{transform:rotate(90deg)}
.workspace-sidebar .ws-module-content{padding:6px 0 8px 14px;border-left:1px solid var(--ws-side-border);margin:3px 0 9px 24px}
.workspace-sidebar .ws-menu>summary,.workspace-sidebar .ws-menu-direct{display:flex;align-items:center;gap:10px;width:100%;min-height:38px;padding:8px 10px;border-radius:9px;background:transparent;color:var(--ws-side-muted);font-size:12px;font-weight:600;text-decoration:none;transition:background .15s,color .15s}
.workspace-sidebar .ws-menu>summary:hover,.workspace-sidebar .ws-menu-direct:hover{background:var(--ws-side-hover);color:var(--ws-side-ink)}
.workspace-sidebar .ws-menu>summary.active,.workspace-sidebar .ws-menu-direct.active{background:var(--ws-side-accent-bg);color:var(--ws-side-accent);font-weight:750}
.workspace-sidebar .ws-menu>summary>.ws-svg:first-child,.workspace-sidebar .ws-menu-direct>.ws-svg:first-child{width:15px;height:15px;color:inherit;opacity:.8}
.workspace-sidebar .ws-menu-text{display:block;flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:12px;line-height:1.5}
.workspace-sidebar .ws-menu>summary .ws-chevron{width:13px;height:13px;color:inherit;transition:transform .17s}
.workspace-sidebar .ws-menu[open]>summary .ws-chevron{transform:rotate(90deg)}
.workspace-sidebar .ws-children{display:flex;flex-direction:column;gap:2px;padding:4px 0 5px 13px}
.workspace-sidebar .ws-children a{display:flex;align-items:center;gap:9px;min-height:34px;padding:7px 9px;border-radius:8px;background:transparent;color:var(--ws-side-muted);font-size:11.5px;font-weight:550;text-decoration:none;min-width:0;transition:background .15s,color .15s}
.workspace-sidebar .ws-children a::before{content:'';display:block;width:5px;height:5px;flex:0 0 5px;border-radius:50%;background:var(--ws-side-border)}
.workspace-sidebar .ws-children a>span{min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.workspace-sidebar .ws-children a:hover{background:var(--ws-side-hover);color:var(--ws-side-ink)}
.workspace-sidebar .ws-children a.active{background:var(--ws-side-accent-bg);color:var(--ws-side-accent);font-weight:750}
.workspace-sidebar .ws-children a.active::before{background:var(--ws-side-accent)}
.workspace-sidebar .ws-search-empty{margin:5px 3px;padding:14px 10px;color:var(--ws-side-muted);font-size:12px;text-align:center;line-height:1.6}
.workspace-sidebar .ws-side-bottom{flex:0 0 auto;border-top:1px solid var(--ws-side-border);padding:13px 14px;background:var(--ws-side-surface)}
.workspace-sidebar .ws-side-user{display:flex;align-items:center;gap:9px;min-width:0}
.workspace-sidebar .ws-user-avatar{width:36px;height:36px;display:grid;place-items:center;flex:0 0 36px;border-radius:11px;background:var(--ws-side-accent-bg);color:var(--ws-side-accent);font-size:14px;font-weight:800}
.workspace-sidebar .ws-user-text{flex:1;min-width:0;display:block}
.workspace-sidebar .ws-user-text strong{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--ws-side-ink);font-size:11.5px;font-weight:750}
.workspace-sidebar .ws-user-text small{display:block;color:var(--ws-side-muted);font-size:10px;margin-top:3px}
.workspace-sidebar .ws-signout{display:grid;place-items:center;width:35px;height:35px;border:1px solid var(--ws-side-border);border-radius:10px;color:var(--ws-side-muted);background:var(--ws-side-field);cursor:pointer}
.workspace-sidebar .ws-signout:hover{color:#db596c;border-color:#db596c;background:var(--ws-side-hover)}
.workspace-sidebar .ws-signout .ws-svg{width:17px;height:17px}
@media(max-width:1050px){
 .workspace-layout,.ret-page{display:block}
 .workspace-sidebar{position:fixed!important;top:0!important;left:0;width:min(320px,88vw)!important;height:100dvh!important;z-index:220!important;transform:translateX(-105%);transition:transform .23s ease}
 .ws-sidebar-open .workspace-sidebar{transform:translateX(0)}
 .workspace-sidebar .ws-close-sidebar{display:flex}
 .ws-sidebar-open{overflow:hidden}
 .ws-sidebar-open .ws-sidebar-overlay{display:block;position:fixed;inset:0;background:rgba(12,18,35,.6);z-index:210}
}
@media(min-width:1051px){.workspace-sidebar .ws-close-sidebar{display:none}}
@media(prefers-reduced-motion:reduce){.workspace-sidebar,.workspace-sidebar *{transition:none!important}}
</style>
<style>
.aa-shell{min-height:100vh;display:flex;flex-direction:column;background:var(--aa-bg)}
.aa-workspace{display:grid;grid-template-columns:284px minmax(0,1fr);min-height:calc(100vh - 76px)}
.aa-workspace>.workspace-sidebar{top:76px;height:calc(100dvh - 76px);width:284px}
.aa-workspace-main{min-width:0}
.aa-workspace-main .aa-content{max-width:none;padding:25px 25px 60px}
.aa-workspace>.ws-sidebar-overlay{display:none}
.aa-business-topbar{height:76px;display:flex;align-items:center;justify-content:space-between;gap:16px;padding:0 27px;position:sticky;top:0;z-index:110;background:var(--aa-panel);border-bottom:1px solid var(--aa-line);color:var(--aa-text)}
.aa-business-brand{display:flex;align-items:center;gap:11px;text-decoration:none;min-width:0}
.aa-business-logo{width:42px;height:42px;display:grid;place-items:center;background:#8279f2;color:#fff;border-radius:12px;font-size:22px;font-weight:800;flex-shrink:0}
.aa-business-brand-copy{display:flex;flex-direction:column;gap:0;min-width:0}.aa-business-brand-copy strong{font-size:16px;line-height:1.35;font-weight:800;color:var(--aa-text)}.aa-business-brand-copy small{font-size:10px;color:var(--aa-accent);font-weight:680}
.aa-business-actions{display:flex;align-items:center;gap:9px}.aa-business-actions form{margin:0}.aa-business-action{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:40px;padding:0 12px;background:var(--aa-field);border:1px solid var(--aa-line);border-radius:11px;color:var(--aa-text);font-size:12px;font-weight:740;cursor:pointer}.aa-business-action:hover{background:var(--aa-soft);border-color:var(--aa-accent)}.aa-business-action svg{width:17px;height:17px}.aa-business-profile{position:relative}.aa-business-profile>summary{list-style:none;display:grid;place-items:center;width:41px;height:41px;border-radius:11px;background:var(--aa-accent-soft);border:1px solid var(--aa-line);color:var(--aa-accent);font-size:16px;font-weight:850;cursor:pointer}.aa-business-profile>summary::-webkit-details-marker{display:none}.aa-business-profile-menu{position:absolute;right:0;top:50px;z-index:180;min-width:260px;padding:12px;border-radius:14px;border:1px solid var(--aa-line);box-shadow:0 18px 45px rgba(0,0,0,.15);background:var(--aa-panel)}.aa-business-profile-menu strong,.aa-business-profile-menu small{display:block;max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.aa-business-profile-menu small{color:var(--aa-muted);font-size:11px}.aa-business-profile-menu button{display:block;width:100%;margin-top:12px;padding:11px;border-radius:9px;border:1px solid var(--aa-line);color:#cf3c57;background:var(--aa-soft);font-weight:730}
.aa-business-nav-toggle{display:none;min-width:40px;padding:0}
@media(max-width:1050px){.aa-workspace{display:block}.aa-workspace>.workspace-sidebar{top:0!important;height:100dvh!important}.aa-business-nav-toggle{display:inline-flex}.aa-shell.ws-sidebar-open .workspace-sidebar{transform:translateX(0)}.aa-shell.ws-sidebar-open .ws-sidebar-overlay{display:block;position:fixed;inset:0;background:rgba(12,18,35,.6);z-index:210}.aa-shell.ws-sidebar-open{overflow:hidden}}
@media(max-width:650px){.aa-business-topbar{height:66px;padding:0 12px}.aa-business-brand-copy strong{font-size:13px}.aa-business-logo{width:35px;height:35px;font-size:18px}.aa-business-actions{gap:5px}.aa-business-action{padding:0 8px;min-height:36px;font-size:11px}.aa-business-action svg{width:15px;height:15px}.aa-business-profile>summary{width:37px;height:37px}.aa-workspace-main .aa-content{padding:16px 12px 34px}.aa-workspace{min-height:calc(100vh - 66px)}.aa-business-brand-copy small{font-size:9px}}
@media(max-width:450px){.aa-business-topbar{gap:8px}.aa-business-topbar>div:first-child,.aa-business-actions,.aa-business-brand,.aa-business-logo{flex-shrink:0}.aa-business-brand-copy,#aa-notification-inbox>span,#aa-theme>span:last-child{display:none}.aa-business-actions #aa-notification-inbox,.aa-business-actions #aa-theme{position:relative;width:36px;padding:0;flex:none}.aa-business-actions #aa-notification-inbox>small{position:absolute;top:-5px;right:-5px;min-width:16px;max-width:32px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;padding:2px 4px!important;font-size:9px!important;line-height:1.3}}
</style>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\authority\admin\partials\sidebar-styles.blade.php ENDPATH**/ ?>