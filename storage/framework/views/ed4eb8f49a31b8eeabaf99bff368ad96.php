<script>
(function(){
    const start=()=>{
        const sidebar=document.getElementById('ws-sidebar-navigation');
        if(!sidebar||sidebar.dataset.wsReady)return;
        sidebar.dataset.wsReady='1';
        const groups=[...sidebar.querySelectorAll('[data-ws-module]')];
        const search=sidebar.querySelector('#ws-sidebar-search');
        const empty=sidebar.querySelector('#ws-search-empty');
        let searching=false;
        const modulesState=new Map(), menusState=new Map();
        groups.forEach(group=>{
            group.addEventListener('toggle',()=>{
                if(searching || !group.open)return;
                groups.forEach(other=>{if(other!==group)other.open=false});
            });
            group.querySelectorAll('[data-ws-menu]').forEach(menu=>{
                menu.addEventListener('toggle',()=>{
                    if(searching||!menu.open)return;
                    group.querySelectorAll('[data-ws-menu]').forEach(other=>{if(other!==menu)other.open=false});
                });
            });
        });
        search?.addEventListener('input',()=>{
            const q=search.value.trim().toLocaleLowerCase();
            if(q&&!searching){
                searching=true;
                groups.forEach(g=>{modulesState.set(g,g.open);g.querySelectorAll('[data-ws-menu]').forEach(m=>menusState.set(m,m.open))});
            }
            if(!q){
                groups.forEach(g=>{
                    g.hidden=false;
                    g.open=searching?(modulesState.get(g)??false):g.open;
                    g.querySelectorAll('[data-ws-menu],.ws-menu-direct').forEach(m=>{m.hidden=false;if(m.matches('details'))m.open=searching?(menusState.get(m)??false):m.open});
                    g.querySelectorAll('.ws-children a').forEach(a=>a.hidden=false);
                });
                searching=false;modulesState.clear();menusState.clear();if(empty)empty.hidden=true;return;
            }
            let any=false;
            groups.forEach(g=>{
                const moduleMatch=(g.querySelector('.ws-module-name')?.textContent||'').toLocaleLowerCase().includes(q);
                let match=moduleMatch;
                g.querySelectorAll('[data-ws-menu],.ws-menu-direct').forEach(item=>{
                    const menuMatch=moduleMatch||(item.querySelector('.ws-menu-text')?.textContent||'').toLocaleLowerCase().includes(q);
                    let childMatch=false;
                    if(item.matches('details')){
                        item.querySelectorAll('.ws-children a').forEach(a=>{
                            const visible=menuMatch||a.textContent.toLocaleLowerCase().includes(q);
                            a.hidden=!visible;
                            if(visible)childMatch=true;
                        });
                        item.hidden=!(menuMatch||childMatch);
                        if(!item.hidden)item.open=true;
                    }else item.hidden=!menuMatch;
                    if(!item.hidden)match=true;
                });
                g.hidden=!match;if(match){g.open=true;any=true}
            });
            if(empty)empty.hidden=any;
        });
        const current=sidebar.querySelector('a[aria-current="page"]');
        if(current){requestAnimationFrame(()=>current.scrollIntoView({block:'nearest'}));}
    };
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start);else start();
})();
</script>
<script>
(()=>{const shell=document.querySelector('.aa-shell');const toggle=document.getElementById('aa-authority-menu-toggle');const backdrop=document.getElementById('aa-authority-sidebar-overlay');
  toggle?.addEventListener('click',()=>{const on=shell.classList.toggle('ws-sidebar-open');toggle.setAttribute('aria-expanded',String(on));});
  backdrop?.addEventListener('click',()=>{shell.classList.remove('ws-sidebar-open');toggle?.setAttribute('aria-expanded','false')});
  document.addEventListener('keydown',e=>{if(e.key==='Escape'){shell?.classList.remove('ws-sidebar-open');toggle?.setAttribute('aria-expanded','false')}});
})();
</script><?php /**PATH C:\laragon\www\saas-backend\resources\views/authority/admin/partials/sidebar-script.blade.php ENDPATH**/ ?>