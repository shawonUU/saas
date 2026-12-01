@php
    $formScope = $entry ? 'edit-'.$entry->id : 'create';
    $chosenUsers = $entry ? $entry->steps->pluck('approver_user_id')->all() : [null];
    if (old('_form_scope') === $formScope && is_array(old('step_users'))) $chosenUsers = old('step_users');
    if (!$chosenUsers) $chosenUsers = [null];
    $legacySteps = $entry && $entry->steps->contains(fn($step) => $step->approver_user_id === null);
@endphp
<dialog class="ap-dialog ap-workflow-dialog" id="{{ $dialogId }}">
<form method="POST" action="{{ $postUrl }}">
    @csrf
    <input type="hidden" name="_form_scope" value="{{ $formScope }}">
    @if($entry) @method('PUT') @endif
    <div class="ap-dialog-head">
        <h2>{{ $entry ? t('Edit Approval Workflow','ওয়ার্কফ্লো পরিবর্তন') : t('Create Approval Workflow','ওয়ার্কফ্লো তৈরি') }}</h2>
        <button type="button" class="ap-btn" data-ap-close aria-label="{{ t('Close','বন্ধ') }}">✕</button>
    </div>
    <div class="ap-dialog-body">
        <label class="ap-field">{{ t('Workflow name','ওয়ার্কফ্লো নাম') }}
            <input name="name" required maxlength="160" value="{{ old('_form_scope') === $formScope ? old('name') : ($entry?->name ?? '') }}" placeholder="{{ t('e.g. Purchase Approval','যেমন: ক্রয় অনুমোদন') }}">
        </label>
        <label class="ap-field">{{ t('Module / Menu / Child Menu','মডিউল / মেনু / চাইল্ড মেনু') }}
            <select name="scope_key" required @disabled((bool)$entry)>
                <option value="">{{ t('Select scope','স্কোপ নির্বাচন') }}</option>
                @foreach($scopeOptions as $scope)
                    <option value="{{ $scope['key'] }}" @selected(($entry?->scope_key ?? old('scope_key')) === $scope['key']) @disabled(!$scope['supported'])>
                        {{ $scope['name'] }} @unless($scope['supported']) — {{ t('Integration required','ইন্টিগ্রেশন প্রয়োজন') }} @endunless
                    </option>
                @endforeach
            </select>
            @if($entry)<input type="hidden" name="scope_key" value="{{ $entry->scope_key }}">@endif
        </label>
        <label class="ap-field">{{ t('Approval rule','অনুমোদনের নিয়ম') }}
            <select name="is_enabled">
                @php $enabledValue = old('_form_scope') === $formScope ? old('is_enabled') : ($entry?->is_enabled ? '1' : '0'); @endphp
                <option value="1" @selected((string)$enabledValue === '1')>{{ t('Enabled → New record Pending','চালু → নতুন রেকর্ড Pending') }}</option>
                <option value="0" @selected((string)$enabledValue === '0')>{{ t('Disabled → New record Approved','বন্ধ → নতুন রেকর্ড Approved') }}</option>
            </select>
        </label>
        <section class="ap-steps" aria-label="{{ t('Approval steps','অনুমোদনের ধাপ') }}">
            <div class="ap-step-heading">
                <div>
                    <strong>{{ t('Approval chain','অনুমোদনের ধাপসমূহ') }}</strong>
                    <small>{{ t('Select a named Business User for every step. No fixed step limit.','প্রতিটি ধাপে নির্দিষ্ট বিজনেস ইউজার নির্বাচন করুন। ধাপের কোনো নির্দিষ্ট সীমা নেই।') }}</small>
                </div>
                <button type="button" class="ap-btn primary" data-ap-add-step>+ {{ t('Add Step','ধাপ যোগ করুন') }}</button>
            </div>
            @if($legacySteps)
                <div class="ap-notice ap-warning" role="status">
                    {{ t('This is an old role-based workflow. Select users for every step. If requests are pending, finish/cancel those requests before changing the chain.','এটি পুরোনো Role-ভিত্তিক ওয়ার্কফ্লো। প্রতিটি ধাপে ইউজার দিন। Pending আবেদন থাকলে আগে সেগুলো নিষ্পত্তি/বাতিল করুন।') }}
                </div>
            @endif
            <div class="ap-step-list" data-ap-step-list>
                @foreach($chosenUsers as $selectedId)
                    <div class="ap-step-row" data-ap-step-row>
                        <div class="ap-step-count" data-ap-step-number>{{ $loop->iteration }}</div>
                        <label class="ap-field ap-step-select">{{ t('Approver User','অনুমোদনকারী ইউজার') }}
                            <select name="step_users[]" required>
                                <option value="">{{ t('Select a user','ইউজার নির্বাচন করুন') }}</option>
                                @foreach($userOptions as $person)
                                    <option value="{{ $person->id }}" @selected((string)$selectedId === (string)$person->id)>{{ $person->name }} · {{ $person->email }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="ap-step-controls">
                            <button class="ap-btn" type="button" data-ap-step-up title="{{ t('Move up','উপরে নিন') }}" aria-label="{{ t('Move step up','ধাপ উপরে নিন') }}">↑</button>
                            <button class="ap-btn" type="button" data-ap-step-down title="{{ t('Move down','নিচে নিন') }}" aria-label="{{ t('Move step down','ধাপ নিচে নিন') }}">↓</button>
                            <button class="ap-btn danger" type="button" data-ap-step-remove title="{{ t('Remove step','ধাপ বাদ দিন') }}" aria-label="{{ t('Remove step','ধাপ বাদ দিন') }}">✕</button>
                        </div>
                    </div>
                @endforeach
            </div>
            <template data-ap-step-template>
                <div class="ap-step-row" data-ap-step-row>
                    <div class="ap-step-count" data-ap-step-number></div>
                    <label class="ap-field ap-step-select">{{ t('Approver User','অনুমোদনকারী ইউজার') }}
                        <select name="step_users[]" required>
                            <option value="">{{ t('Select a user','ইউজার নির্বাচন করুন') }}</option>
                            @foreach($userOptions as $person)<option value="{{ $person->id }}">{{ $person->name }} · {{ $person->email }}</option>@endforeach
                        </select>
                    </label>
                    <div class="ap-step-controls">
                        <button class="ap-btn" type="button" data-ap-step-up title="{{ t('Move up','উপরে নিন') }}">↑</button>
                        <button class="ap-btn" type="button" data-ap-step-down title="{{ t('Move down','নিচে নিন') }}">↓</button>
                        <button class="ap-btn danger" type="button" data-ap-step-remove title="{{ t('Remove step','ধাপ বাদ দিন') }}">✕</button>
                    </div>
                </div>
            </template>
            <div class="ap-note">{{ t('Each step goes to the selected person in order. The owner cannot skip another user’s step. Approvers also need Pending Approvals access.','ধাপগুলো নির্ধারিত ইউজারের কাছে ক্রমানুসারে যাবে। Owner অন্যের ধাপ skip করতে পারবেন না। অনুমোদনকারীর Pending Approvals access-ও থাকতে হবে।') }}</div>
        </section>
        <label class="ap-field">{{ t('Notes','নোট') }}
            <textarea name="description" maxlength="1000">{{ old('_form_scope') === $formScope ? old('description') : $entry?->description }}</textarea>
        </label>
        <div class="ap-note">{{ t('Every selected user must approve before the record becomes Approved. A user cannot approve their own request.','সব নির্বাচিত ইউজার অনুমোদন করলে রেকর্ড Approved হবে। নিজের আবেদন নিজে অনুমোদন করা যাবে না।') }}</div>
    </div>
    <div class="ap-dialog-footer">
        <button type="button" class="ap-btn" data-ap-close>{{ t('Cancel','বাতিল') }}</button>
        <button class="ap-btn primary" type="submit">{{ t('Save Workflow','সংরক্ষণ') }}</button>
    </div>
</form>
</dialog>
