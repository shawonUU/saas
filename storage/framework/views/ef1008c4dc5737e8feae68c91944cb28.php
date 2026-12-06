<script>
(() => {
 'use strict';
 if (window.AdminInteractionV3 || window.AdminInteractionV2) return;
 window.AdminInteractionV3 = true;
 window.AdminInteractionV2 = true;
 const labels = {search:<?php echo json_encode(t('Search options…', 'অপশন খুঁজুন…'), 512) ?>,choose:<?php echo json_encode(t('Select an option', 'অপশন বাছুন'), 512) ?>,empty:<?php echo json_encode(t('No matching options', 'কোনো অপশন পাওয়া যায়নি'), 512) ?>,menu:<?php echo json_encode(t('Open navigation', 'নেভিগেশন খুলুন'), 512) ?>,action:<?php echo json_encode(t('Action', 'কার্যক্রম'), 512) ?>};
 const ns = 'http://www.w3.org/2000/svg';
 const paths = {
  edit:'M12 20h9 M16 4l4 4 M4 20l4-1L20 7a2.8 2.8 0 0 0-4-4L4 15z',
  delete:'M3 6h18 M8 6V3h8v3 M6 6l1 15h10l1-15 M10 10v7 M14 10v7',
  view:'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z',
  approve:'M20 6 9 17l-5-5', cancel:'M6 6l12 12M18 6 6 18',
  print:'M6 9V3h12v6 M6 17H3V9h18v8h-3 M6 14h12v7H6z M17 12h1',
  refresh:'M20 11a8 8 0 1 0-2 6 M20 4v7h-7',
  transfer:'M3 8h17l-4-4 M21 16H4l4 4',
  users:'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z M2 21v-3a7 7 0 0 1 14 0v3 M17 4a4 4 0 0 1 0 7 M22 21v-3a6 6 0 0 0-4-5',
  lock:'M5 11h14v10H5z M8 11V7a4 4 0 0 1 8 0v4 M12 15v2',
  unlock:'M5 11h14v10H5z M8 11V7a4 4 0 0 1 8 0 M12 15v2',
  money:'M3 5h18v14H3z M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z M6 12h1 M17 12h1',
  truck:'M3 5h12v12H3z M15 9h4l3 4v4h-7 M6 17v2 M18 17v2',
  add:'M12 5v14 M5 12h14',
  save:'M4 3h13l3 3v15H4z M8 3v6h8V3 M8 21v-8h8v8',
  return:'M9 7 4 12l5 5 M4 12h12a4 4 0 0 1 4 4v3',
  settings:'M4 6h16 M4 12h16 M4 18h16 M8 3v6 M16 9v6 M10 15v6',
  more:'M5 12h.01M12 12h.01M19 12h.01', chevron:'m6 9 6 6 6-6', menu:'M4 6h16M4 12h16M4 18h16'
 };
 function icon(kind){const svg=document.createElementNS(ns,'svg');svg.setAttribute('viewBox','0 0 24 24');svg.setAttribute('fill','none');svg.setAttribute('stroke','currentColor');svg.setAttribute('stroke-width',kind==='more'?'3.5':'1.8');svg.setAttribute('stroke-linecap','round');svg.setAttribute('stroke-linejoin','round');svg.setAttribute('aria-hidden','true');svg.setAttribute('focusable','false');const p=document.createElementNS(ns,'path');p.setAttribute('d',paths[kind]||paths.more);svg.append(p);return svg;}
 function kindFor(value){const v=value.toLocaleLowerCase();const checks=[
  ['delete',/delete|destroy|remove|মুছে|মোছ|অপসারণ/],['cancel',/cancel|reject|void|বাতিল|প্রত্যাখ্যান/],['print',/print|pdf|প্রিন্ট/],['refresh',/refresh|sync|retry|রিফ্রেশ|রিসেট|আবার/],['approve',/approve|confirm|enable|activate|অনুমোদন|নিশ্চিত|সক্রিয় করুন|চালু করুন/],['return',/refund|return|reverse|ফেরত|রিটার্ন|রিফান্ড/],['users',/assign|member|user|দায়িত্ব|বরাদ্দ|ইউজার/],['unlock',/unlock|unblock|disable|deactivate|নিষ্ক্রিয়|বন্ধ করুন/],['lock',/lock|permission|access|role|পারমিশন|অ্যাক্সেস|লক/],['transfer',/transfer|move|স্থানান্তর|ট্রান্সফার/],['money',/pay|settle|collect|payment|পেমেন্ট|আদায়|পরিশোধ|সেটেল/],['truck',/ship|courier|delivery|dispatch|কুরিয়ার|ডেলিভারি/],['edit',/edit|update|change|modify|সম্পাদনা|আপডেট|পরিবর্তন/],['add',/add|create|new|নতুন|যোগ/],['save',/save|submit|post|সংরক্ষণ|জমা|পোস্ট/],['view',/view|review|details|show|দেখুন|বিস্তারিত|যাচাই/],['settings',/settings|configure|manage|সেটিংস|পরিচালনা/]];
  // Match explicit change operations before nouns such as 'Edit User' or 'Update Delivery'.
  if(/^(edit|update|modify|সম্পাদনা|আপডেট)/i.test(v))return 'edit';
  if(/deactivate|disable|নিষ্ক্রিয়|বন্ধ করুন/i.test(v))return 'unlock';
  return checks.find(([,r])=>r.test(v))?.[0]||'more';
 }
 const actionHeads=new Set(['action','actions','অ্যাকশন','কার্যক্রম','কাজ']);
 const controlSelector='button, a[href], input[type="submit"], summary';
 function controlsIn(cell){return [...cell.querySelectorAll(controlSelector)].filter(el=>{
   if(el.closest('td')!==cell||el.closest('dialog,[role="dialog"],[data-listui-modal],.cfg-modal,.admin-search-shell,.admin-search-popup'))return false;
   if(el.closest('details') && el.tagName!=='SUMMARY')return false;
   if(el.matches('a') && !el.matches('.cfg-btn,.ret-btn,.aa-button,.ap-btn,.um-btn,.btn,[data-admin-icon], [role="button"]')){
    // A plain action-column link is an action; avoid links embedded in text or status content.
    if(el.parentElement!==cell && !el.parentElement.matches('.cfg-actions,.ret-actions,.aa-actions,.ui-row-actions'))return false;
   }
   return !el.matches('[data-admin-action-text]');
 });}
 function decorate(el){
  const raw=(el.tagName==='INPUT'?el.value:el.textContent||'').trim().replace(/\s+/g,' ');
  const previous=el.dataset.adminActionLabel||'';
  const authored=el.getAttribute('aria-label')||el.getAttribute('title')||'';
  const label=raw||authored||previous||labels.action;
  if(!el.hasAttribute('title')||el.getAttribute('title')===previous)el.title=label;
  if(!el.hasAttribute('aria-label')||el.getAttribute('aria-label')===previous)el.setAttribute('aria-label',label);
  el.dataset.adminActionLabel=label;
  const kind=el.dataset.adminIcon||kindFor((raw||authored).replace(/^\+\s*/,''));
  el.dataset.adminActionKind=kind;
  // input[type=submit] cannot contain SVG; leave the native control usable instead of replacing its node.
  if(el.tagName==='INPUT')return;
  const existing=el.querySelector('svg:not([data-admin-action-svg]), img');
  let own=el.querySelector('svg[data-admin-action-svg]');
  if(existing){if(own)own.remove();}
  else if(!own||own.dataset.adminActionSvg!==kind){if(own)own.remove();own=icon(kind);own.dataset.adminActionSvg=kind;el.prepend(own);}
  el.classList.add('admin-action-button');
 }
 function polishTable(table){
   const first=table.tHead?.rows[0];if(!first)return;
   const indexes=[];let col=0;
   for(const th of first.cells){if(th.hasAttribute('data-admin-actions')||actionHeads.has(th.textContent.trim().toLocaleLowerCase()))indexes.push(col);col+=th.colSpan;}
   if(!indexes.length)return;
   for(const body of table.tBodies)for(const row of body.rows){
     let n=0;for(const cell of row.cells){const at=n;n+=cell.colSpan;if(cell.colSpan!==1||!indexes.includes(at))continue;
       const controls=controlsIn(cell);if(!controls.length)continue;
       cell.classList.add('admin-action-cell');
       for(const el of controls){decorate(el);const form=el.closest('form');if(form&&cell.contains(form)&&!form.querySelector('input:not([type=hidden]):not([type=submit]),select,textarea'))form.classList.add('admin-inline-action-form');
        const parent=el.parentElement;if(parent!==cell&&parent.tagName==='DIV'&&!parent.closest('form')&&!parent.matches('.cfg-actions,.ret-actions,.aa-actions,.ui-row-actions')&&[...parent.children].every(c=>c.matches('a,button,form,span,small,details')))parent.classList.add('admin-actions-group');}
     }
   }
 }
 const records=new Map();let serial=0,active=null,queued=false,invalidTarget=null;
 const text=(node,value)=>{if(node.textContent!==value)node.textContent=value;};
 const searchable=s=>s instanceof HTMLSelectElement && !s.closest('template,[data-admin-native-select]') && s.dataset.searchSelect!=='off' && s.size<=1;
 function originalLabel(s){const label=s.labels?.[0];if(s.getAttribute('aria-label'))return s.getAttribute('aria-label');if(label){const copy=label.cloneNode(true);copy.querySelectorAll('select,.admin-search-shell,.admin-search-popup').forEach(n=>n.remove());return copy.textContent.trim().replace(/\s+/g,' ')||labels.choose;}return s.title||labels.choose;}
 function displayValue(rec){
   const s=rec.select,selected=[...s.selectedOptions];
   // Empty-value placeholder options display as a placeholder, not as editable data.
   const placeholder=!s.multiple&&selected.length===1&&selected[0].value===''?selected[0].label:null;
   rec.input.placeholder=placeholder||s.getAttribute('data-placeholder')||labels.choose;
   const value=placeholder!==null?'':selected.map(o=>o.label||o.textContent.trim()).join(', ');
   if(rec.input.value!==value)rec.input.value=value;
 }
 function sync(rec){const {select:s,shell,input,arrow}=rec;
   input.disabled=s.matches(':disabled');arrow.disabled=input.disabled;shell.hidden=s.hidden||s.style.display==='none';
   input.setAttribute('aria-required',String(s.required));
   if(s.validity.valid)input.removeAttribute('aria-invalid');
   if(active?.rec===rec && (!input.getClientRects().length||input.disabled||shell.hidden))close(false);
   if(active?.rec!==rec)displayValue(rec);
 }
 function enhance(s){if(!searchable(s))return;
  if(records.has(s)){const r=records.get(s);if(s.nextElementSibling!==r.shell)s.after(r.shell);sync(r);return;}
  // Generated controls copied by dynamic row templates must not reuse old listeners or IDs.
  if(s.nextElementSibling?.classList.contains('admin-search-shell'))s.nextElementSibling.remove();
  s.classList.remove('admin-search-native');
  const shell=document.createElement('span'),input=document.createElement('input'),arrow=document.createElement('button');
  shell.className='admin-search-shell';input.type='text';input.className='admin-search-trigger admin-search-input';input.autocomplete='off';input.spellcheck=false;
  input.setAttribute('role','combobox');input.setAttribute('aria-autocomplete','list');input.setAttribute('aria-haspopup','listbox');input.setAttribute('aria-expanded','false');input.setAttribute('aria-label',originalLabel(s));
  // The single visible field has no name. Only the real select contributes to FormData.
  arrow.type='button';arrow.className='admin-search-arrow';arrow.tabIndex=-1;arrow.setAttribute('aria-label',labels.choose);arrow.setAttribute('aria-expanded','false');arrow.append(icon('chevron'));shell.append(input,arrow);
  const originalWidth=s.getBoundingClientRect().width;
  if(s.style.width)shell.style.width=s.style.width;
  if(s.style.maxWidth)shell.style.maxWidth=s.style.maxWidth;
  if(s.style.minWidth)shell.style.minWidth=s.style.minWidth;
  if(s.matches('.cfg-small,.listui-perpage,.aa-list-per-page,.saas-topbar-control')||s.closest('.cfg-toolbar,.ret-toolbar,.aa-list-toolbar,.saas-header-actions,.ui-basic-toolbar,.aa-list-toolbar-actions')){shell.style.width=s.style.width||(originalWidth>40?`${originalWidth}px`:'135px');shell.style.flex='0 1 auto';}
  s.after(shell);s.classList.add('admin-search-native');
  const rec={select:s,shell,trigger:input,input,arrow,suppressFocus:false};records.set(s,rec);sync(rec);
  input.addEventListener('focus',()=>{if(!rec.suppressFocus&&active?.rec!==rec)open(rec);});
  input.addEventListener('click',()=>{if(active?.rec!==rec)open(rec);});
  arrow.addEventListener('mousedown',event=>event.preventDefault());
  arrow.addEventListener('click',event=>{event.preventDefault();if(active?.rec===rec)close(true);else open(rec);});
  input.addEventListener('input',()=>{if(active?.rec!==rec)open(rec,'',true);if(active?.rec===rec){active.query=input.value;renderOptions(true);}});
  input.addEventListener('keydown',event=>{
    if(event.isComposing||event.keyCode===229)return;
    const k=event.key;
    if(k==='Tab'){if(active?.rec===rec)close(false);return;}
    if(!['ArrowDown','ArrowUp','Enter','Escape'].includes(k))return;
    if(k==='Escape'&&active?.rec!==rec)return;
    event.preventDefault();event.stopPropagation();
    if(k==='Escape'){close(true);return;}
    if(active?.rec!==rec){open(rec);if(k==='ArrowUp')highlight(active?.choices.length-1);return;}
    if(k==='Enter'){choose(active.highlight);return;}
    highlight(active.highlight+(k==='ArrowDown'?1:-1));
  });
  input.addEventListener('blur',event=>{if(active?.rec===rec&&event.relatedTarget&&!shell.contains(event.relatedTarget)&&!active.popup.contains(event.relatedTarget))close(false);});
  s.addEventListener('change',()=>{sync(rec);if(active?.rec===rec)renderOptions();});
  s.addEventListener('invalid',event=>{event.preventDefault();input.setAttribute('aria-invalid','true');if(!invalidTarget){invalidTarget=rec;queueMicrotask(()=>{const target=invalidTarget;invalidTarget=null;if(target?.input.isConnected){open(target,target.select.validationMessage);}});}});
 }
 function optionsFor(s){return [...s.options].map((option,index)=>({option,index,group:option.parentElement instanceof HTMLOptGroupElement?option.parentElement:null})).filter(({option,group})=>!option.hidden&&option.style.display!=='none'&&!(group?.hidden)&&group?.style.display!=='none');}
 function focusField(rec){if(!rec.input.isConnected||rec.input.disabled)return;rec.suppressFocus=true;try{rec.input.focus({preventScroll:true});}finally{rec.suppressFocus=false;}}
 function close(focus){if(!active)return;const a=active;active=null;a.rec.input.setAttribute('aria-expanded','false');a.rec.arrow.setAttribute('aria-expanded','false');a.rec.input.removeAttribute('aria-controls');a.rec.input.removeAttribute('aria-activedescendant');a.rec.input.removeAttribute('aria-describedby');try{a.popup.hidePopover?.();}catch(_){}a.popup.remove();sync(a.rec);if(focus)focusField(a.rec);}
 function position(){if(!active)return;const {popup,rec}=active;const rect=rec.shell.getBoundingClientRect();if(!rec.input.getClientRects().length||rect.bottom<0||rect.top>innerHeight){close(false);return;}
  const w=Math.min(rect.width,innerWidth-16);popup.style.width=`${w}px`;popup.style.left=`${Math.max(8,Math.min(rect.left,innerWidth-w-8))}px`;
  const below=innerHeight-rect.bottom-10,above=rect.top-10;const up=below<180&&above>below;const room=Math.max(40,up?above:below);popup.style.maxHeight=`${Math.min(290,room)}px`;popup.style.top='0px';const h=popup.getBoundingClientRect().height;popup.style.top=`${Math.max(8,Math.min(up?rect.top-h-5:rect.bottom+5,innerHeight-h-8))}px`;
 }
 function open(rec,error='',preserveQuery=false){
  if(rec.input.disabled||rec.shell.hidden)return;
  if(active?.rec===rec){if(error){active.message.hidden=false;text(active.message,error);rec.input.setAttribute('aria-describedby',active.message.id);position();}focusField(rec);return;}
  if(active)close(false);
  const popup=document.createElement('div'),list=document.createElement('div'),message=document.createElement('div');popup.className='admin-search-popup';list.className='admin-search-options';list.id=`admin-select-list-${++serial}`;list.setAttribute('role','listbox');list.setAttribute('aria-label',originalLabel(rec.select));if(rec.select.multiple)list.setAttribute('aria-multiselectable','true');message.className='admin-search-error';message.id=`${list.id}-error`;message.setAttribute('role','alert');message.hidden=!error;text(message,error);popup.append(message,list);
  const host=rec.select.closest('dialog')||rec.select.closest('[role="dialog"],[data-listui-modal],.cfg-modal')||document.body;
  host.append(popup);
  if(typeof popup.showPopover==='function'){popup.setAttribute('popover','manual');try{popup.showPopover();}catch(_){popup.removeAttribute('popover');}}
  // The dropdown contains only options and optional validation/empty messages. Typing happens in the original-looking field above it.
  active={rec,popup,input:rec.input,list,message,choices:[],highlight:-1,query:preserveQuery?rec.input.value:''};
  rec.input.setAttribute('aria-expanded','true');rec.arrow.setAttribute('aria-expanded','true');rec.input.setAttribute('aria-controls',list.id);if(error)rec.input.setAttribute('aria-describedby',message.id);
  renderOptions(true);focusField(rec);if(!preserveQuery)rec.input.select();
 }
 function optionSignature(s){return JSON.stringify(optionsFor(s).map(({option,index,group})=>[index,option.label,option.value,option.disabled,option.selected,group?.label,group?.disabled]));}
 function renderOptions(reset=false){if(!active)return;const a=active,s=a.rec.select,q=a.query.trim().toLocaleLowerCase();a.signature=optionSignature(s);a.list.replaceChildren();a.choices=[];
   for(const {option,index,group} of optionsFor(s)){const label=option.label||option.textContent.trim(),groupLabel=group?.label||'';if(q&&!`${label} ${groupLabel}`.toLocaleLowerCase().includes(q))continue;
    const node=document.createElement('div');node.className='admin-search-option';node.setAttribute('role','option');node.setAttribute('aria-selected',String(option.selected));const disabled=option.disabled||!!group?.disabled;node.setAttribute('aria-disabled',String(disabled));const labelNode=document.createElement('span');labelNode.textContent=groupLabel?`${groupLabel} · ${label}`:label;node.append(labelNode);if(option.selected){const check=icon('approve');check.style.width='14px';check.style.height='14px';node.append(check);}a.list.append(node);
    if(!disabled){const i=a.choices.length;a.choices.push({index,node});node.id=`${a.list.id}-option-${index}`;node.addEventListener('mousedown',event=>event.preventDefault());node.addEventListener('click',()=>choose(i));node.addEventListener('pointermove',()=>highlight(i,false));}
   }
   if(!a.list.children.length){const empty=document.createElement('div');empty.className='admin-search-empty';text(empty,labels.empty);a.list.append(empty);}
   const selected=a.choices.findIndex(c=>s.options[c.index]?.selected);highlight(reset?(selected>=0?selected:0):a.highlight,false);position();
 }
 function highlight(i,scroll=true){if(!active)return;const a=active;const count=a.choices.length;a.choices.forEach(c=>c.node.classList.remove('is-active'));if(!count){a.highlight=-1;a.input.removeAttribute('aria-activedescendant');return;}a.highlight=Math.max(0,Math.min(count-1,i));const el=a.choices[a.highlight].node;el.classList.add('is-active');a.input.setAttribute('aria-activedescendant',el.id);if(scroll)el.scrollIntoView({block:'nearest'});}
 function choose(i){if(!active||!active.choices[i])return;const a=active,s=a.rec.select,o=s.options[a.choices[i].index];if(!o||o.disabled||o.hidden||o.parentElement?.disabled||s.matches(':disabled'))return;
  if(s.multiple)o.selected=!o.selected;else s.selectedIndex=a.choices[i].index;
  if(!s.multiple)close(true);else{a.query='';a.input.value='';a.input.placeholder=[...s.selectedOptions].map(o=>o.label||o.textContent.trim()).join(', ')||labels.choose;focusField(a.rec);}
  s.dispatchEvent(new Event('input',{bubbles:true}));s.dispatchEvent(new Event('change',{bubbles:true}));sync(a.rec);if(active?.rec===a.rec)renderOptions();
 }
 function refresh(root=document){
  // Accept DOM roots, including modal elements, to preserve the old NexaSearchSelect API.
  if(!root?.querySelectorAll)root=document;
  if(root instanceof HTMLSelectElement)enhance(root);root.querySelectorAll('select').forEach(enhance);
  if(root.matches?.('table'))polishTable(root);root.querySelectorAll('table').forEach(polishTable);
  for(const [s,r] of records){if(!s.isConnected){r.shell.remove();records.delete(s);if(active?.rec===r)close(false);}else sync(r);}
  if(active&&active.signature!==optionSignature(active.rec.select))renderOptions();
 }
 window.NexaSearchSelect={refresh};
 function schedule(){if(queued)return;queued=true;requestAnimationFrame(()=>{queued=false;refresh();});}
 function sidebar(){const side=document.getElementById('ws-sidebar-navigation');if(!side||!document.querySelector('.saas-admin-header'))return;document.body.classList.add('admin-has-sidebar');const header=document.querySelector('.saas-header-inner');if(!header)return;
   const toggle=document.createElement('button');toggle.type='button';toggle.className='admin-global-menu-toggle';toggle.setAttribute('aria-label',labels.menu);toggle.setAttribute('aria-controls',side.id);toggle.setAttribute('aria-expanded','false');toggle.append(icon('menu'));header.prepend(toggle);
   const setOpen=v=>{document.body.classList.toggle('ws-sidebar-open',v);toggle.setAttribute('aria-expanded',String(v));document.querySelectorAll('[data-ws-sidebar-toggle]').forEach(b=>b.setAttribute('aria-expanded',String(v)));};
   toggle.addEventListener('click',()=>setOpen(!document.body.classList.contains('ws-sidebar-open')));side.querySelector('[data-admin-sidebar-close]')?.addEventListener('click',()=>setOpen(false));document.querySelectorAll('[data-ws-sidebar-overlay]').forEach(o=>o.addEventListener('click',()=>setOpen(false)));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!active)setOpen(false);});window.addEventListener('resize',()=>{if(innerWidth>1050)setOpen(false);});
 }
 function start(){refresh();sidebar();
  new MutationObserver(mutations=>{if(mutations.some(m=>{const target=m.target.nodeType===1?m.target:m.target.parentElement;return target&&!target.closest('.admin-search-shell,.admin-search-popup,[data-admin-action-svg]')&&(m.type!=='childList'||[...m.addedNodes,...m.removedNodes].some(n=>n.nodeType!==1||!n.matches('.admin-search-shell,.admin-search-popup,[data-admin-action-svg]')));}))schedule();}).observe(document.body,{subtree:true,childList:true,characterData:true,attributes:true,attributeFilter:['disabled','hidden','selected','style','value','open','label']});
  document.addEventListener('pointerdown',e=>{if(active&&!active.popup.contains(e.target)&&!active.rec.shell.contains(e.target))close(false);},true);
  // Escape on a dropdown option or a popover must not also dismiss the parent dialog.
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!e.isComposing&&active&&(active.popup.contains(e.target)||active.rec.shell.contains(e.target))){e.preventDefault();e.stopImmediatePropagation();close(true);}},true);
  document.addEventListener('focusin',e=>{if(active&&!active.popup.contains(e.target)&&!active.rec.shell.contains(e.target))close(false);});
  document.addEventListener('reset',()=>setTimeout(()=>refresh(),0));document.addEventListener('change',schedule);window.addEventListener('resize',position);window.addEventListener('scroll',e=>{if(active&&!active.popup.contains(e.target instanceof Node?e.target:null))position();},true);
  // Existing scripts may set select.value without dispatching change (edit forms/checkout). Keep the display in sync, not the submitted value.
  setInterval(()=>{if(document.hidden)return;for(const r of records.values())sync(r);if(active&&active.signature!==optionSignature(active.rec.select))renderOptions();},400);
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();
})();
</script>
<?php /**PATH C:\laragon\www\saas-backend\resources\views/portals/partials/admin-interaction-script.blade.php ENDPATH**/ ?>