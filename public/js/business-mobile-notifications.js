(function(){
    'use strict';
    if(!document.getElementById('saas-header-actions'))return;
    const send=async(action,payload)=>{
        if(!window.isSecureContext||location.protocol!=='https:')throw new Error('HTTPS required');
        const csrf=document.querySelector('meta[name="csrf-token"]')?.content;
        if(!csrf)throw new Error('Authenticated portal required');
        const root=document.getElementById('saas-header-actions');
        const base=new URL(root.dataset.notificationUrl,location.origin);
        if(base.origin!==location.origin||!base.pathname.endsWith('/latest'))throw new Error('Invalid portal route');
        const path=base.pathname.replace(/\/latest$/,'/mobile/'+action);
        const response=await fetch(path,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf,'X-Requested-With':'XMLHttpRequest'},body:JSON.stringify(payload)});
        if(!response.ok){const error=new Error('Mobile push registration HTTP '+response.status);error.status=response.status;throw error;}
        return response.json();
    };
    // No token or consent is persisted by this web bridge. The native application must obtain OS permission and explicit opt-in.
    window.erpMobileNotifications=Object.freeze({
        enable:(token,platform)=>send('register',{token,platform,consent:true}),
        refresh:token=>send('refresh',{token}),
        disable:token=>send('revoke',{token}),
        notificationReceived:()=>document.dispatchEvent(new Event('erp:notifications-changed')),
    });
})();
