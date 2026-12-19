<?php

namespace App\Http\Controllers\Authority\Admin\Businesses\Subscriptions\Payments;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\Business\Admin\Settings\Subscription\SubscriptionController;
use App\Models\{AuthorityUser, Business, SubscriptionPlan};
use App\Models\Authority\Admin\Businesses\Subscriptions\PaymentMethods\AuthorityPaymentMethod;
use App\Models\Authority\Admin\Businesses\Subscriptions\Payments\SubscriptionPayment;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;
use App\Services\Authority\Admin\Businesses\Subscriptions\Payments\{SubscriptionBillingService, SubscriptionSslCommerz};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PaymentController extends Controller
{
    private function actor(Request $request, string $action = 'view'): AuthorityUser
    {
        $actor = $request->user('authority');
        abort_unless($actor instanceof AuthorityUser && app(AuthorityAccess::class)->can($actor, 'businesses', 'subscriptions', 'payments', $action), 403);
        if ($action !== 'view') abort_unless(app(SubscriptionBillingService::class)->canReview($actor, $action), 403);
        return $actor;
    }

    public function index(Request $request, SubscriptionBillingService $billing)
    {
        $actor = $this->actor($request);
        $filters = $request->validate(['q' => 'nullable|string|max:150', 'business_id' => 'nullable|integer|min:1',
            'status' => ['nullable', Rule::in(SubscriptionPayment::STATUSES)]]);
        $query = SubscriptionPayment::with(['business', 'plan', 'method'])->latest('id');
        if (!empty($filters['business_id'])) $query->where('business_id', $filters['business_id']);
        if (!empty($filters['status'])) $query->where('status', $filters['status']);
        if (filled($filters['q'] ?? null)) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('reference', 'like', $term)->orWhere('plan_name', 'like', $term)
                ->orWhere('payment_reference', 'like', $term)->orWhereHas('business', fn ($business) => $business->where('name', 'like', $term)));
        }
        return view('authority.admin.businesses.subscriptions.payments.index', [
            'records' => $query->paginate(20)->withQueryString(), 'filters' => $filters,
            'businesses' => Business::where('is_active', true)->where('approval_status', 'Approved')->orderBy('name')->get(),
            'plans' => SubscriptionPlan::where('is_active', true)->where('approval_status', 'Approved')->where('price', '>', 0)->orderBy('name')->get(),
            'methods' => AuthorityPaymentMethod::where('type', 'manual')->where('is_active', true)->where('approval_status', 'Approved')->orderBy('name')->get(),
            'canCreate' => $billing->canReview($actor, 'create'), 'canReview' => $billing->canReview($actor),
        ]);
    }

    public function show(Request $request, int $payment, SubscriptionBillingService $billing)
    {
        $actor = $this->actor($request);
        $record = SubscriptionPayment::with(['business', 'plan', 'method', 'subscription'])->findOrFail($payment);
        $canReview = $billing->canReview($actor);
        return response()->view('authority.admin.businesses.subscriptions.payments.show', [
            'payment' => $record, 'canReview' => $canReview,
            'proofUrl' => $record->proof_path ? route('authority.admin.businesses.subscriptions.payments.proof', ['payment' => $record->id]) : null,
            'canApproveReviewed' => $canReview && $record->kind === 'sslcommerz' && $record->status === 'review' && $record->gateway_validated_at,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, SubscriptionBillingService $billing)
    {
        $actor = $this->actor($request, 'create');
        $data = $request->validate(['business_id' => ['required', 'integer', Rule::exists('businesses', 'id')->whereNull('deleted_at')],
            'review_note' => 'nullable|string|max:2000', 'received_confirmed' => 'required|accepted']);
        $record = $billing->record(Business::findOrFail($data['business_id']), $actor, $request->all());
        return redirect()->route('authority.admin.businesses.subscriptions.payments.show', ['payment' => $record->id])
            ->with('success', t('Payment recorded and subscription activated.', 'পেমেন্ট রেকর্ড ও সাবস্ক্রিপশন সক্রিয় হয়েছে।'));
    }

    public function approve(Request $request, int $payment, SubscriptionBillingService $billing)
    {
        $actor = $this->actor($request, 'update');
        $data = $request->validate(['review_note' => 'nullable|string|max:2000', 'accept_reviewed_payment' => 'nullable|accepted']);
        $billing->approve(SubscriptionPayment::findOrFail($payment), $actor, $data['review_note'] ?? '', $request->boolean('accept_reviewed_payment'));
        return back()->with('success', t('Payment confirmed and subscription activated.', 'পেমেন্ট নিশ্চিত ও সাবস্ক্রিপশন সক্রিয় হয়েছে।'));
    }

    public function reject(Request $request, int $payment, SubscriptionBillingService $billing)
    {
        $actor = $this->actor($request, 'update');
        $data = $request->validate(['review_note' => 'required|string|max:2000']);
        $billing->reject(SubscriptionPayment::findOrFail($payment), $actor, $data['review_note']);
        return back()->with('success', t('Payment request rejected.', 'পেমেন্টের আবেদন প্রত্যাখ্যাত হয়েছে।'));
    }

    public function verify(Request $request, int $payment, SubscriptionSslCommerz $gateway)
    {
        $this->actor($request, 'update');
        $verified = $gateway->verify(SubscriptionPayment::findOrFail($payment));
        return back()->with($verified ? 'success' : 'warning', $verified
            ? t('Gateway verification completed. Check the payment and activation status.', 'গেটওয়ে যাচাই সম্পন্ন। পেমেন্ট ও সক্রিয় হওয়ার অবস্থা দেখুন।')
            : t('The gateway has not confirmed a matching successful payment. No subscription was activated.', 'গেটওয়ে মিলে যাওয়া সফল পেমেন্ট নিশ্চিত করেনি। সাবস্ক্রিপশন সক্রিয় হয়নি।'));
    }

    public function proof(Request $request, int $payment)
    {
        $this->actor($request);
        return SubscriptionController::downloadProof(SubscriptionPayment::findOrFail($payment));
    }
}
