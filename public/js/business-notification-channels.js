(function () {
    'use strict';
    const root=document.getElementById('saas-header-actions');
    if(!root) return;
    const csrf=document.querySelector('meta[name="csrf-token"]')?.content || '';
    const refresh=()=>document.dispatchEvent(new Event('erp:notifications-changed'));
    let pusher;
    if(root.dataset.pusherKey&&root.dataset.pusherChannel&&typeof window.Pusher==='function') {
        try {
            pusher=new window.Pusher(root.dataset.pusherKey,{cluster:root.dataset.pusherCluster,forceTLS:true,channelAuthorization:{endpoint:root.dataset.pusherAuth,transport:'ajax',headers:{'X-CSRF-TOKEN':csrf,'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}}});
            const channel=pusher.subscribe(root.dataset.pusherChannel);
            channel.bind('notifications.changed',refresh);
            channel.bind('pusher:subscription_succeeded',refresh);
            window.addEventListener('pagehide',()=>pusher.disconnect(),{once:true});
        }catch(_){/* existing polling remains available */}
    }
    const status=document.getElementById('erp-push-status');
    const enable=document.getElementById('erp-push-enable');
    const disable=document.getElementById('erp-push-disable');
    const allowed=!!(root.dataset.vapidKey&&window.isSecureContext&&'serviceWorker' in navigator&&'PushManager' in window&&'Notification' in window);
    const setStatus=(key)=>{if(status)status.textContent=status.dataset[key]||key;};
    async function post(url,body){
        const r=await fetch(url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf,'X-Requested-With':'XMLHttpRequest'},body:JSON.stringify(body)});
        if(!r.ok){const err=new Error('HTTP '+r.status);err.status=r.status;throw err;}
        return r.json();
    }
    const scope='/notifications-sw/';
    const keyBytes=value=>Uint8Array.from(atob(value.replace(/-/g,'+').replace(/_/g,'/')+'='.repeat((4-value.length%4)%4)),c=>c.charCodeAt(0));
    async function registration(create=false){
        if(!allowed)return null;
        const reg=await navigator.serviceWorker.getRegistration(scope);
        if(reg&&new URL(reg.scope).pathname===scope)return reg;
        if(!create)return null;
        const fresh=await navigator.serviceWorker.register(scope+'worker.js',{scope});
        // This dedicated scope does not control the current admin page, so serviceWorker.ready is not used.
        for(let i=0;i<100&&!fresh.active;i++) await new Promise(resolve=>setTimeout(resolve,100));
        if(!fresh.active)throw new Error('Service worker activation failed');
        return fresh;
    }
    async function updateDevice(){
        if(!allowed){setStatus('unsupported');return;}
        if(Notification.permission==='denied'){setStatus('blocked');return;}
        try{
            const reg=await registration();const sub=await reg?.pushManager.getSubscription();
            if(!sub){setStatus('disabled');return;}
            const result=await post(root.dataset.pushRefresh,{endpoint:sub.endpoint});
            setStatus(result.ok?'enabled':'expired');
        }catch(_){setStatus('error');}
    }
    if(enable)enable.disabled=!allowed;
    if(disable)disable.disabled=!allowed;
    enable?.addEventListener('click',async()=>{
        enable.disabled=true;
        try{
            if(!allowed)return setStatus('unsupported');
            const permission=await Notification.requestPermission();if(permission!=='granted')return setStatus(permission==='denied'?'blocked':'disabled');
            const reg=await registration(true);let sub=await reg.pushManager.getSubscription();
            if(!sub)sub=await reg.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:keyBytes(root.dataset.vapidKey)});
            try{await post(root.dataset.pushSubscribe,sub.toJSON());}
            catch(err){if(err.status!==409)throw err;await sub.unsubscribe();sub=await reg.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:keyBytes(root.dataset.vapidKey)});await post(root.dataset.pushSubscribe,sub.toJSON());}
            setStatus('enabled');
        }catch(_){setStatus('error');}finally{enable.disabled=!allowed;}
    });
    disable?.addEventListener('click',async()=>{
        disable.disabled=true;
        try{const reg=await registration();const sub=await reg?.pushManager.getSubscription();if(sub){await post(root.dataset.pushUnsubscribe,{endpoint:sub.endpoint});await sub.unsubscribe();}setStatus('disabled');}
        catch(_){setStatus('error');}finally{disable.disabled=!allowed;}
    });
    if('serviceWorker' in navigator)navigator.serviceWorker.addEventListener('message',event=>{if(event.data?.type==='erp-notifications-changed')refresh();});
    if(allowed){updateDevice();setInterval(()=>{if(!document.hidden)updateDevice();},60000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)updateDevice();});}
    else setStatus('unsupported');
})();
