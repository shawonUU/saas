
@extends('authority.admin.layout')

@section('content')

    @php
        $aaDefaultPerPage = 20;

        $aaListColumns = [
            ['key' => 'id', 'type' => 'text'],
            ['key' => 'plan', 'type' => 'text'],
            ['key' => 'category', 'type' => 'text'],
            ['key' => 'price', 'type' => 'text'],
            ['key' => 'subscriptions', 'type' => 'text'],
            ['key' => 'status', 'type' => 'bool'],
            ['key'=>'approval_status','type'=>'approval'],['key' => null, 'type' => null],
        ];

        $aaAccess = app(\App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class);
        $aaActor = auth('authority')->user();
    @endphp

    <div class="aa-page-head">
        <div>
            <div class="aa-overline">
                {{ t('BUSINESS / SUBSCRIPTIONS', 'বিজনেস / সাবস্ক্রিপশন') }}
            </div>

            <h1>{{ t('Subscription Plans', 'সাবস্ক্রিপশন প্ল্যান') }}</h1>

            <p>
                {{ t('Configure category-based plans and their features.', 'ক্যাটাগরি অনুযায়ী প্ল্যান ও ফিচার পরিচালনা করুন।') }}
            </p>
        </div>

        @if($aaAccess->can($aaActor, 'businesses', 'subscriptions', 'plans', 'create'))
            <button type="button" class="aa-button" data-aa-open="plan-create">
                + {{ t('New Plan', 'নতুন প্ল্যান') }}
            </button>
        @endif
    </div>

    <div class="aa-card aa-list-card">

        @include('authority.admin.partials.list-toolbar')

        <div class="aa-scroll">
            <table class="aa-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ t('Plan', 'প্ল্যান') }}</th>
                        <th>{{ t('Category', 'ক্যাটাগরি') }}</th>
                        <th>{{ t('Price', 'মূল্য') }}</th>
                        <th>{{ t('Subscriptions', 'সাবস্ক্রিপশন') }}</th>
                        <th>{{ t('Status', 'স্ট্যাটাস') }}</th>
                        <th scope="col">{{ t('Approval Status','অনুমোদনের অবস্থা') }}</th><th data-admin-actions>{{ t('Actions', 'অ্যাকশন') }}</th>
                    </tr>

                    @include('authority.admin.partials.list-filter-row')
                </thead>

                <tbody>
                    @forelse($records as $plan)
                        <tr>
                            <td>{{ $plan->id }}</td>

                            <td>
                                <strong>{{ $plan->name }}</strong>
                                <small>{{ $plan->slug }}</small>
                            </td>

                            <td>
                                {{ $plan->category?->name ?? '—' }}
                            </td>

                            <td>
                                {{ $plan->currency }}
                                {{ number_format($plan->price, 2) }}
                                / {{ $plan->billing_cycle }}
                            </td>

                            <td>{{ $plan->subscriptions_count }}</td>

                            <td>
                                <span @class([
                                    'aa-status',
                                    'positive' => $plan->is_active,
                                    'danger' => !$plan->is_active,
                                ])>
                                    {{ $plan->is_active ? t('Active', 'সক্রিয়') : t('Inactive', 'নিষ্ক্রিয়') }}
                                </span>
                            </td>

                            <td>@include('portals.partials.approval-status',['approvalRecord'=>$plan])</td><td>
                                {{-- @if(str_ends_with($plan->slug, '-basic'))
                                    <span class="aa-status">
                                        {{ t('Category managed', 'ক্যাটাগরি পরিচালিত') }}
                                    </span>
                                @else
                                    @if($aaAccess->can($aaActor, 'businesses', 'subscriptions', 'plans', 'update'))
                                        <button
                                            type="button"
                                            class="aa-button secondary sm"
                                            data-aa-open="plan-edit-{{ $plan->id }}"
                                        >
                                            {{ t('Edit', 'সম্পাদনা') }}
                                        </button>
                                    @endif
                                @endif --}}

                                @if($aaAccess->can($aaActor, 'businesses', 'subscriptions', 'plans', 'update'))
                                    <button
                                        type="button"
                                        class="aa-button secondary sm"
                                        data-aa-open="plan-edit-{{ $plan->id }}"
                                    >
                                        {{ t('Edit', 'সম্পাদনা') }}
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                {{ t('No plans.', 'কোনো প্ল্যান নেই।') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('authority.admin.partials.list-pagination', ['paginator' => $records])

    </div>

    @if($aaAccess->can($aaActor, 'businesses', 'subscriptions', 'plans', 'create'))
        <dialog class="aa-modal aa-modal-wide" id="plan-create">

            <div class="aa-modal-head">
                <h2>{{ t('Create Subscription Plan', 'সাবস্ক্রিপশন প্ল্যান তৈরি') }}</h2>

                <button
                    type="button"
                    data-aa-close
                    class="aa-button secondary"
                    aria-label="{{ t('Close', 'বন্ধ') }}"
                >
                    ×
                </button>
            </div>

            <form
                data-aa-plan-editor
                method="post"
                action="{{ route('authority.admin.businesses.subscriptions.plans.store') }}"
            >
                @csrf

                <div class="aa-modal-body">
                    @include('authority.admin.businesses.subscriptions.plans.partials.form-fields', ['plan' => null])
                </div>

                <div class="aa-modal-footer">
                    <button type="button" data-aa-close class="aa-button secondary">
                        {{ t('Cancel', 'বাতিল') }}
                    </button>

                    <button class="aa-button" type="submit">
                        {{ t('Create Plan', 'প্ল্যান তৈরি') }}
                    </button>
                </div>
            </form>

        </dialog>
    @endif

    @foreach($records as $plan)
        {{-- @unless(str_ends_with($plan->slug, '-basic')) --}}

            @if($aaAccess->can($aaActor, 'businesses', 'subscriptions', 'plans', 'update'))
                <dialog class="aa-modal aa-modal-wide" id="plan-edit-{{ $plan->id }}">

                    <div class="aa-modal-head">
                        <h2>
                            {{ t('Edit Plan', 'প্ল্যান সম্পাদনা') }} · {{ $plan->name }}
                        </h2>

                        <button
                            type="button"
                            data-aa-close
                            class="aa-button secondary"
                            aria-label="{{ t('Close', 'বন্ধ') }}"
                        >
                            ×
                        </button>
                    </div>

                    <form
                        data-aa-plan-editor
                        method="post"
                        action="{{ route('authority.admin.businesses.subscriptions.plans.update', $plan->id) }}"
                    >
                        @csrf
                        @method('PUT')

                        <div class="aa-modal-body">
                            @include('authority.admin.businesses.subscriptions.plans.partials.form-fields', ['plan' => $plan])
                        </div>

                        <div class="aa-modal-footer">
                            <button type="button" data-aa-close class="aa-button secondary">
                                {{ t('Cancel', 'বাতিল') }}
                            </button>

                            <button class="aa-button" type="submit">
                                {{ t('Save Changes', 'সংরক্ষণ') }}
                            </button>
                        </div>
                    </form>

                </dialog>
            @endif

        {{-- @endunless --}}
    @endforeach

    @push('scripts')
        <script>
            (() => {
                const allowed = @js($allowed);

                document.querySelectorAll('[data-aa-plan-editor]').forEach(form => {
                    const category = form.querySelector('[data-plan-category]');

                    if (!category) return;

                    function sync() {
                        const id = category.value;

                        form.querySelectorAll('[data-plan-row]').forEach(row => {
                            const ok = (allowed[row.dataset.type]?.[id] || [])
                                .map(String)
                                .includes(row.dataset.id);

                            const cb = row.querySelector(':scope > label > input[type="checkbox"]');

                            row.hidden = !ok;

                            if (cb) {
                                cb.disabled = !ok;

                                if (!ok) {
                                    cb.checked = false;
                                }
                            }
                        });
                    }

                    category.addEventListener('change', sync);

                    sync();
                });
            })();
        </script>
    @endpush

@endsection
