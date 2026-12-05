@php
$formScope = $entry ? 'edit-'.$entry->id : 'create';
$useOld = old('_form_scope') === $formScope;
$initialModule = $useOld ? old('module_id') : ($entry?->module_id);
$initialMenu = $useOld ? old('menu_id') : ($entry?->menu_id);
$initialChild = $useOld ? old('child_menu_id') : ($entry?->child_menu_id);
$chosenUsers = $useOld && is_array(old('step_users')) ? old('step_users') : ($entry ? $entry->steps->pluck('approver_user_id')->all() : [null]);
if (!$chosenUsers) $chosenUsers = [null];
$legacySteps = $entry && $entry->steps->contains(fn($step) => $step->approver_user_id === null);
$conditionValues=json_decode($entry?->conditions??'[]',true)?:[];
foreach(['min_total','max_total'] as $field)if(isset($conditionValues[$field]))$conditionValues[$field]=number_format($conditionValues[$field]/100,2,'.','');
if($useOld)$conditionValues=old('conditions',[]);
$initialAction=$useOld?old('action_key'):($entry?->action_key);
$enabledValue = $useOld ? old('is_enabled') : ($entry?->is_enabled ? '1' : '0');
@endphp
<dialog class="ap-dialog ap-workflow-dialog" id="{{ $dialogId }}" aria-labelledby="{{ $dialogId }}-title">
<form method="POST" action="{{ $postUrl }}" data-ap-workflow-form data-initial-module="{{ $initialModule }}" data-initial-menu="{{ $initialMenu }}" data-initial-child="{{ $initialChild }}" data-initial-action="{{ $initialAction }}">
    @csrf
    <input type="hidden" name="_form_scope" value="{{ $formScope }}">
    @if($entry) @method('PUT') <input type="hidden" name="expected_version" value="{{ $entry->version_no }}"> @endif
    <div class="ap-dialog-head ap-modal-top">
        <div class="ap-modal-identity">
            <span class="ap-modal-icon" aria-hidden="true">✦</span>
            <div>
                <small>{{ t('APPROVAL MANAGEMENT','অনুমোদন ব্যবস্থাপনা') }}</small>
                <h2 id="{{ $dialogId }}-title">{{ $entry ? t('Edit Workflow','ওয়ার্কফ্লো পরিবর্তন') : t('New Approval Workflow','নতুন অনুমোদন ওয়ার্কফ্লো') }}</h2>
                <p>{{ t('Choose the scope and add named approvers in order.','কোন অংশে অনুমোদন লাগবে এবং কারা ধাপে ধাপে অনুমোদন করবেন তা নির্ধারণ করুন।') }}</p>
            </div>
        </div>
        <button type="button" class="ap-btn ap-icon-btn" data-ap-close aria-label="{{ t('Close','বন্ধ') }}">✕</button>
    </div>
    <div class="ap-dialog-body ap-workflow-body">
        <section class="ap-section">
            <div class="ap-section-title"><span class="ap-section-num">01</span><div><strong>{{ t('Workflow details','ওয়ার্কফ্লো বিবরণ') }}</strong><small>{{ t('A short name makes approvals easy to find.','সহজ নাম দিলে পরে খুঁজে পাওয়া সুবিধা হবে।') }}</small></div></div>
            <div class="ap-settings-grid">
                <label class="ap-field">{{ t('Workflow name','ওয়ার্কফ্লোর নাম') }}<input name="name" required maxlength="160" value="{{ $useOld ? old('name') : ($entry?->name ?? '') }}" placeholder="{{ t('e.g. Purchase Order Approval','যেমন: ক্রয় অর্ডার অনুমোদন') }}"></label>
                <label class="ap-field">{{ t('Workflow status','ওয়ার্কফ্লোর অবস্থা') }}<select name="is_enabled"><option value="1" @selected((string)$enabledValue === '1')>{{ t('Active — approval required','চালু — অনুমোদন প্রয়োজন') }}</option><option value="0" @selected((string)$enabledValue === '0')>{{ t('Inactive — direct approval','বন্ধ — সরাসরি অনুমোদিত') }}</option></select></label>
            </div>
        </section>
        <section class="ap-section ap-scope-section">
            <div class="ap-section-title"><span class="ap-section-num">02</span><div><strong>{{ t('Where should approval apply?','কোথায় অনুমোদন লাগবে?') }}</strong><small>{{ t('Select Module, then optional Menu, then optional Child Menu.','মডিউল বেছে প্রয়োজনমতো মেনু ও চাইল্ড মেনু নির্বাচন করুন।') }}</small></div></div>
            <div class="ap-scope-selects">
                <label class="ap-field">{{ t('Module','মডিউল') }} <span class="ap-required">*</span>
                    <select name="module_id" data-ap-module required @disabled((bool)$entry)><option value="">{{ t('Choose module','মডিউল নির্বাচন') }}</option>
                        @foreach($scopeTree as $m)<option value="{{ $m['id'] }}" @selected((string)$initialModule === (string)$m['id'])>{{ $m['label'] }}</option>@endforeach
                    </select>
                    @if($entry)<input type="hidden" name="module_id" value="{{ $entry->module_id }}">@endif
                </label>
                <label class="ap-field">{{ t('Menu','মেনু') }} <span class="ap-optional">{{ t('optional','ঐচ্ছিক') }}</span>
                    <select name="menu_id" data-ap-menu @disabled((bool)$entry)><option value="">{{ t('Entire module','সম্পূর্ণ মডিউল') }}</option></select>
                    @if($entry)<input type="hidden" name="menu_id" value="{{ $entry->menu_id }}">@endif
                </label>
                <label class="ap-field">{{ t('Child Menu','চাইল্ড মেনু') }} <span class="ap-optional">{{ t('optional','ঐচ্ছিক') }}</span>
                    <select name="child_menu_id" data-ap-child @disabled((bool)$entry)><option value="">{{ t('Entire menu','সম্পূর্ণ মেনু') }}</option></select>
                    @if($entry)<input type="hidden" name="child_menu_id" value="{{ $entry->child_menu_id }}">@endif
                </label>
            </div>
            <div class="ap-settings-grid" style="margin-top:12px">
                <label class="ap-field">{{ t('Approval action','অনুমোদনের কাজ') }}<select name="action_key" data-ap-action @disabled((bool)$entry)><option value="">{{ t('All actions in this scope (fallback)','এই স্কোপের সব কাজ (ফলব্যাক)') }}</option></select>@if($entry)<input type="hidden" name="action_key" value="{{ $entry->action_key }}">@endif</label>
                <label class="ap-field">{{ t('Priority (higher wins)','অগ্রাধিকার (বেশি নম্বর আগে)') }}<input type="number" name="priority" min="1" max="1000000" value="{{ $useOld ? old('priority',100) : ($entry?->priority??100) }}"></label>
                <label class="ap-field">{{ t('Deadline per step (hours; 0 = none)','প্রতি ধাপের সময়সীমা (ঘণ্টা; ০ = নেই)') }}<input type="number" name="sla_hours" min="0" max="8760" value="{{ $useOld ? old('sla_hours',0) : ($entry?->sla_hours??0) }}"></label>
            </div>
            <div data-ap-conditions class="ap-settings-grid" style="margin-top:12px">
                <label class="ap-field" data-ap-condition="min_total">{{ t('Minimum amount (inclusive)','সর্বনিম্ন মূল্য (সহ)') }}<input type="number" step="0.01" min="0" max="999999999999.99" name="conditions[min_total]" value="{{ $conditionValues['min_total']??'' }}"></label>
                <label class="ap-field" data-ap-condition="max_total">{{ t('Maximum amount (exclusive)','সর্বোচ্চ মূল্য (বাদে)') }}<input type="number" step="0.01" min="0" max="999999999999.99" name="conditions[max_total]" value="{{ $conditionValues['max_total']??'' }}"></label>
                @foreach(['warehouse_id'=>t('Warehouse','গুদাম'),'from_warehouse_id'=>t('Source warehouse','উৎস গুদাম'),'to_warehouse_id'=>t('Destination warehouse','গন্তব্য গুদাম')] as $field=>$label)
                <label class="ap-field" data-ap-condition="{{ $field }}">{{ $label }}<select name="conditions[{{ $field }}]"><option value="">{{ t('Any','যেকোনো') }}</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected((string)($conditionValues[$field]??'')===(string)$warehouse->id)>{{ $warehouse->name }}</option>@endforeach</select></label>
                @endforeach
                @foreach(['branch_id'=>t('Branch','শাখা'),'from_branch_id'=>t('Source branch','উৎস শাখা'),'to_branch_id'=>t('Destination branch','গন্তব্য শাখা')] as $field=>$label)
                <label class="ap-field" data-ap-condition="{{ $field }}">{{ $label }}<select name="conditions[{{ $field }}]"><option value="">{{ t('Any','যেকোনো') }}</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string)($conditionValues[$field]??'')===(string)$branch->id)>{{ navName($branch) }}</option>@endforeach</select></label>
                @endforeach
                <label class="ap-field" data-ap-condition="operation">{{ t('Change type','পরিবর্তনের ধরন') }}<select name="conditions[operation]"><option value="">{{ t('Any','যেকোনো') }}</option>@foreach(['create','update','delete'] as $op)<option value="{{ $op }}" @selected(($conditionValues['operation']??'')===$op)>{{ ucfirst($op) }}</option>@endforeach</select></label>
            </div>
            <div class="ap-note">{{ t('All supplied conditions must match. A matching action rule wins by priority. If no action rule matches, the ordinary scope rule applies; if none exists, normal auto-approval applies. Equal-priority matches are blocked.','সব শর্ত মিলতে হবে। Action rule অগ্রাধিকার অনুযায়ী কার্যকর হবে। কোনোটি না মিললে সাধারণ স্কোপের নিয়ম; সেটিও না থাকলে স্বাভাবিক স্বয়ংক্রিয় অনুমোদন। সমান অগ্রাধিকার মিললে বন্ধ থাকবে।') }}</div>
            <div class="ap-scope-preview"><span class="ap-scope-icon">◎</span><span data-ap-scope-summary>{{ t('Choose a module to preview the rule scope.','স্কোপ দেখতে একটি মডিউল নির্বাচন করুন।') }}</span></div>
            <div class="ap-note">{{ t('A matching action policy wins; otherwise Child Menu → Menu → Module. An enabled rule queues changes BEFORE stock, accounts or other posting.', 'সবচেয়ে নির্দিষ্ট নিয়ম আগে প্রযোজ্য: চাইল্ড মেনু → মেনু → মডিউল। চালু থাকলে স্টক, হিসাব বা অন্য কোনো পোস্টিংয়ের আগে আবেদন পেন্ডিং থাকবে।') }}</div>
        </section>
        <section class="ap-section ap-steps" aria-label="{{ t('Approval steps','অনুমোদনের ধাপ') }}">
            <div class="ap-step-heading">
                <div class="ap-section-title"><span class="ap-section-num">03</span><div><strong>{{ t('Approval chain','অনুমোদনের ধাপ') }}</strong><small>{{ t('One named user per step. Add as many steps as needed.','প্রতিটি ধাপে একজন নির্দিষ্ট ইউজার। যত প্রয়োজন ধাপ যোগ করুন।') }}</small></div></div>
                <button type="button" class="ap-btn primary ap-add-step" data-ap-add-step><span aria-hidden="true">＋</span> {{ t('Add Step','ধাপ যোগ') }}</button>
            </div>
            @if($legacySteps)<div class="ap-notice ap-warning" role="status">{{ t('This is a legacy role-based chain. Select a user in every step before enabling.', 'এটি পুরোনো Role-ভিত্তিক নিয়ম। চালুর আগে প্রতিটি ধাপে ইউজার নির্বাচন করুন।') }}</div>@endif
            <div class="ap-step-list" data-ap-step-list>
                @foreach($chosenUsers as $selectedId)
                    <div class="ap-step-row" data-ap-step-row>
                        <span class="ap-step-count" data-ap-step-number>{{ $loop->iteration }}</span>
                        <label class="ap-field ap-step-select">{{ t('Approver User','অনুমোদনকারী') }}
                            <select name="step_users[]" required><option value="">{{ t('Choose a user','ইউজার নির্বাচন') }}</option>@foreach($userOptions as $person)<option value="{{ $person->id }}" @selected((string)$selectedId === (string)$person->id)>{{ $person->name }} · {{ $person->email }}</option>@endforeach</select>
                        </label>
                        <div class="ap-step-controls"><button class="ap-btn ap-icon-btn" type="button" data-ap-step-up title="{{ t('Move up','উপরে') }}">↑</button><button class="ap-btn ap-icon-btn" type="button" data-ap-step-down title="{{ t('Move down','নিচে') }}">↓</button><button class="ap-btn ap-icon-btn danger" type="button" data-ap-step-remove title="{{ t('Remove','বাদ দিন') }}">✕</button></div>
                    </div>
                @endforeach
            </div>
            <template data-ap-step-template><div class="ap-step-row" data-ap-step-row>
                <span class="ap-step-count" data-ap-step-number></span>
                <label class="ap-field ap-step-select">{{ t('Approver User','অনুমোদনকারী') }}<select name="step_users[]" required><option value="">{{ t('Choose a user','ইউজার নির্বাচন') }}</option>@foreach($userOptions as $person)<option value="{{ $person->id }}">{{ $person->name }} · {{ $person->email }}</option>@endforeach</select></label>
                <div class="ap-step-controls"><button class="ap-btn ap-icon-btn" type="button" data-ap-step-up>↑</button><button class="ap-btn ap-icon-btn" type="button" data-ap-step-down>↓</button><button class="ap-btn ap-icon-btn danger" type="button" data-ap-step-remove>✕</button></div>
            </div></template>
        </section>
        <section class="ap-section"><label class="ap-field">{{ t('Notes (optional)','নোট (ঐচ্ছিক)') }}<textarea name="description" maxlength="1000" placeholder="{{ t('When does this workflow need approval?','কখন এই অনুমোদন প্রয়োজন?') }}">{{ $useOld ? old('description') : ($entry?->description ?? '') }}</textarea></label></section>
    </div>
    <div class="ap-dialog-footer ap-modal-footer">
        <span class="ap-footer-hint">{{ t('Changes take effect for new submissions.','নতুন আবেদন থেকে নিয়ম কার্যকর হবে।') }}</span>
        <button type="button" class="ap-btn" data-ap-close>{{ t('Cancel','বাতিল') }}</button>
        <button class="ap-btn primary ap-save" type="submit">{{ $entry ? t('Update Workflow','আপডেট করুন') : t('Create Workflow','তৈরি করুন') }}</button>
    </div>
</form>
</dialog>
