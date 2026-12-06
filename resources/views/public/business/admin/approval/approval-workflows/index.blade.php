@extends('public.business.admin.layout')
@push('styles')
@include('public.business.admin.configurations._workspace_styles')
@include('public.business.admin.approval._styles')
@include('public.business.admin.approval._workflow_styles')
@endpush
@section('content')
@php
$key=request()->route('business');
$prefix='business.admin.approval.approval-workflows.';
$scopeLabels=['module'=>t('Choose module','মডিউল নির্বাচন'), 'menu'=>t('Entire module','সম্পূর্ণ মডিউল'),
    'child'=>t('Entire menu','সম্পূর্ণ মেনু'), 'select'=>t('Choose a module to preview the rule scope.','স্কোপ দেখতে একটি মডিউল নির্বাচন করুন।'),
    'allModule'=>t('Approval applies to all actions under this module.','এই মডিউলের সব কাজ অনুমোদনের আওতায়।'),
    'allMenu'=>t('Approval applies to all actions under this menu.','এই মেনুর সব কাজ অনুমোদনের আওতায়।'),
    'oneChild'=>t('Approval applies to the selected child menu.','নির্বাচিত চাইল্ড মেনুতে অনুমোদন লাগবে।')];
@endphp
<div class="workspace-layout approval-page">
@include('public.business.admin.sidebar')
<div class="ws-sidebar-overlay" data-ws-sidebar-overlay></div>
<main class="workspace-content">
    <div class="ap-head">
        <div><small>{{ t('Approval / Configuration','অনুমোদন / কনফিগারেশন') }}</small><h1>{{ t('Approval Workflows','অনুমোদন ওয়ার্কফ্লো') }}</h1><p>{{ t('Set approval rules for any Module, Menu or Child Menu, with named approvers.','যেকোনো মডিউল, মেনু বা চাইল্ড মেনুর জন্য ইউজারভিত্তিক অনুমোদন নির্ধারণ করুন।') }}</p></div>
        @if($permissions['create'])<button type="button" class="ap-btn primary" data-ap-open="ap-create">＋ {{ t('New Workflow','নতুন ওয়ার্কফ্লো') }}</button>@endif
    </div>
    @if($errors->any())<div class="ap-notice ap-warning" role="alert"><strong>{{ t('Please correct the form errors.','ফর্মের ভুলগুলো ঠিক করুন।') }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="ap-notice"><strong>{{ t('Rule priority: Action → Child → Menu → Module.','নিয়মের অগ্রাধিকার: চাইল্ড → মেনু → মডিউল।') }}</strong> {{ t('A matching active rule queues a change. Business effects run only when the final assigned user approves. For legacy master-data requests, the source row stays inactive until approval.','সক্রিয় নিয়ম থাকলে পরিবর্তন অপেক্ষায় থাকবে। শেষ ইউজার অনুমোদন দেওয়ার পরেই হিসাব/স্টক বা অন্যান্য প্রভাব কার্যকর হবে। পুরোনো master-data approval-এ রেকর্ড অনুমোদন না হওয়া পর্যন্ত inactive থাকবে।') }}</div>
    <div class="ap-card">
        <div class="ap-toolbar"><strong style="margin-right:auto">{{ t('Configured workflows','কনফিগার করা নিয়ম') }}</strong><span class="ap-badge">{{ $records->total() }} {{ t('workflows','ওয়ার্কফ্লো') }}</span></div>
        <div class="ap-table-scroll"><table class="ap-table"><thead><tr><th>#</th><th>{{ t('Workflow / Scope','ওয়ার্কফ্লো / স্কোপ') }}</th><th>{{ t('Approval chain','অনুমোদনকারী') }}</th><th>{{ t('Status','অবস্থা') }}</th><th scope="col">{{ t('Approval Status','অনুমোদনের অবস্থা') }}</th><th data-admin-actions>{{ t('Action','অ্যাকশন') }}</th></tr></thead><tbody>
            @forelse($records as $entry)
                <tr data-audit-table="approval_workflows" data-audit-id="{{ $entry->id }}">
                    <td>{{ $entry->id }}</td>
                    <td><strong>{{ $entry->name }}</strong><small>{{ $entry->action_key ?: $entry->scope_key }} · v{{ $entry->version_no }}</small><small>{{ t('Priority','অগ্রাধিকার') }}: {{ $entry->priority }} · {{ t('SLA hours','সময়সীমা ঘণ্টা') }}: {{ $entry->sla_hours }}</small>
                    @php $ruleValues=json_decode($entry->conditions??'[]',true)?:[]; @endphp
                    @foreach($ruleValues as $field=>$value)<small>{{ $field }}: {{ in_array($field,['min_total','max_total'],true)?number_format($value/100,2):$value }}</small>@endforeach
                    <details><summary>{{ t('Version history','সংস্করণ ইতিহাস') }}</summary>@foreach($versions->get($entry->id,collect()) as $version)@php $v=json_decode($version->snapshot,true)?:[]; @endphp<small>v{{ $version->version_no }} · {{ $version->created_at }} · {{ $v['workflow']['name']??'' }} · {{ implode(' → ',array_map(fn($x)=>$x['user_id']??'Role',$v['steps']??[])) }}</small>@endforeach</details></td>
                    <td><span class="ap-badge">{{ $entry->steps->count() }} {{ t('steps','ধাপ') }}</span><small class="ap-chain-summary">@foreach($entry->steps as $step){{ $step->approverUser?->name ?? t('Legacy step','পুরোনো ধাপ') }}@unless($loop->last) → @endunless @endforeach</small>@if($entry->pending_requests_count)<small>{{ $entry->pending_requests_count }} {{ t('pending','পেন্ডিং') }}</small>@endif</td>
                    <td><span class="ap-badge {{ $entry->is_enabled ? 'approved' : 'cancelled' }}">{{ $entry->is_enabled ? t('Enabled','চালু') : t('Disabled','বন্ধ') }}</span></td>
                    <td>@include('portals.partials.approval-status',['approvalRecord'=>$entry])</td><td>@if($permissions['update'])<button class="ap-btn" type="button" data-ap-open="ap-edit-{{ $entry->id }}">{{ t('Edit','পরিবর্তন') }}</button>@else — @endif</td>
                </tr>
            @empty
                <tr><td colspan="6">{{ t('No workflow yet. Without an enabled rule, changes work as before and new data is Approved by default.','কোনো ওয়ার্কফ্লো নেই। নিয়ম চালু না থাকলে আগের মতো কাজ হবে এবং নতুন তথ্য Approved হবে।') }}</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="ap-pagination"><span>{{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} / {{ $records->total() }}</span>{{ $records->onEachSide(1)->links() }}</div>
    </div>
    @include('public.business.admin.approval.approval-workflows.partials.form-modal',['dialogId'=>'ap-create','entry'=>null,'scopeTree'=>$scopeTree,'userOptions'=>$users,'postUrl'=>route($prefix.'store',['business'=>$key])])
    @foreach($records as $editing)
        @include('public.business.admin.approval.approval-workflows.partials.form-modal',['dialogId'=>'ap-edit-'.$editing->id,'entry'=>$editing,'scopeTree'=>$scopeTree,'userOptions'=>$users,'postUrl'=>route($prefix.'update',['business'=>$key,'record'=>$editing->id])])
    @endforeach
</main></div>
@push('scripts')
@php $reopenScope=old('_form_scope'); @endphp
<script>
(()=>{
    const tree=@js($scopeTree), words=@js($scopeLabels), reopen=@js($reopenScope), actionOptions=@js($actionOptions);
    const option=(value,text)=>{const o=document.createElement('option');o.value=String(value);o.textContent=text;return o;};
    const reset=(field,placeholder)=>field.replaceChildren(option('',placeholder));
    const refresh=(dialog)=>window.NexaSearchSelect?.refresh?.(dialog);
    const renumber=dialog=>{
        const rows=[...dialog.querySelectorAll('[data-ap-step-list] > [data-ap-step-row]')];
        rows.forEach((row,i)=>{
            row.querySelector('[data-ap-step-number]').textContent=i+1;
            row.querySelector('[data-ap-step-up]').disabled=i===0;
            row.querySelector('[data-ap-step-down]').disabled=i===rows.length-1;
            row.querySelector('[data-ap-step-remove]').disabled=rows.length===1;
        });
    };
    document.querySelectorAll('.ap-workflow-dialog').forEach(dialog=>{
        const form=dialog.querySelector('[data-ap-workflow-form]');
        const moduleField=form.querySelector('[data-ap-module]'), menuField=form.querySelector('[data-ap-menu]'), childField=form.querySelector('[data-ap-child]');
        const preview=form.querySelector('[data-ap-scope-summary]');
        const actionField=form.querySelector('[data-ap-action]');
        const updateConditions=()=>{
            const fields=actionOptions.find(x=>x.key===actionField.value)?.fields??[];
            form.querySelectorAll('[data-ap-condition]').forEach(box=>{const enabled=fields.includes(box.dataset.apCondition);box.style.display=enabled?'':'none';box.querySelector('input,select').disabled=!enabled;});
        };
        const populateActions=(keep='')=>{
            reset(actionField,@js(t('All actions in this scope (fallback)','এই স্কোপের সব কাজ (ফলব্যাক)')));
            for(const a of actionOptions.filter(a=>String(a.module_id)===moduleField.value&&String(a.menu_id)===menuField.value&&String(a.child_menu_id??'')===childField.value))actionField.append(option(a.key,a.key));
            if(keep&&[...actionField.options].some(o=>o.value===keep))actionField.value=keep;
            updateConditions();
        };
        actionField.addEventListener('change',()=>{updateConditions();refresh(dialog);});
        const findModule=()=>tree.find(m=>String(m.id)===moduleField.value);
        const findMenu=()=>findModule()?.menus.find(m=>String(m.id)===menuField.value);
        const updatePreview=()=>{
            const m=findModule(),n=findMenu(),c=n?.children.find(x=>String(x.id)===childField.value);
            preview.textContent=!m?words.select:(m.label+(n?' / '+n.label:'')+(c?' / '+c.label:'')+' — '+(c?words.oneChild:n?words.allMenu:words.allModule));
        };
        const populateChildren=(keep='')=>{
            reset(childField,words.child);
            for(const child of findMenu()?.children??[])childField.append(option(child.id,child.label));
            if(keep&&[...childField.options].some(o=>o.value===String(keep)))childField.value=String(keep);
            childField.disabled=moduleField.disabled||!findMenu()||!(findMenu()?.children.length);
            updatePreview();populateActions();refresh(dialog);
        };
        const populateMenus=(keep='',child='')=>{
            reset(menuField,words.menu);
            for(const menu of findModule()?.menus??[])menuField.append(option(menu.id,menu.label));
            if(keep&&[...menuField.options].some(o=>o.value===String(keep)))menuField.value=String(keep);
            menuField.disabled=moduleField.disabled||!findModule()||!(findModule()?.menus.length);
            populateChildren(child);
        };
        populateMenus(form.dataset.initialMenu,form.dataset.initialChild);populateActions(form.dataset.initialAction);refresh(dialog);
        moduleField.addEventListener('change',()=>populateMenus());
        menuField.addEventListener('change',()=>populateChildren());
        childField.addEventListener('change',()=>{updatePreview();populateActions();refresh(dialog);});
        const list=dialog.querySelector('[data-ap-step-list]');renumber(dialog);
        dialog.querySelector('[data-ap-add-step]').addEventListener('click',()=>{
            list.appendChild(dialog.querySelector('[data-ap-step-template]').content.cloneNode(true));
            renumber(dialog);refresh(dialog);list.lastElementChild?.querySelector('select')?.focus();
        });
        list.addEventListener('click',e=>{
            const button=e.target.closest('[data-ap-step-remove],[data-ap-step-up],[data-ap-step-down]');if(!button)return;
            const row=button.closest('[data-ap-step-row]');
            if(button.hasAttribute('data-ap-step-remove')&&list.children.length>1)row.remove();
            else if(button.hasAttribute('data-ap-step-up')&&row.previousElementSibling)list.insertBefore(row,row.previousElementSibling);
            else if(button.hasAttribute('data-ap-step-down')&&row.nextElementSibling)list.insertBefore(row.nextElementSibling,row);
            renumber(dialog);
        });
    });
    document.querySelectorAll('[data-ap-open]').forEach(button=>button.addEventListener('click',()=>{
        const dialog=document.getElementById(button.dataset.apOpen);
        if(dialog){dialog.showModal();refresh(dialog);}
    }));
    document.querySelectorAll('[data-ap-close]').forEach(button=>button.addEventListener('click',()=>button.closest('dialog')?.close()));
    if(reopen){const dialog=document.getElementById('ap-'+reopen);if(dialog){dialog.showModal();refresh(dialog);}}
})();
</script>
@endpush
@endsection
