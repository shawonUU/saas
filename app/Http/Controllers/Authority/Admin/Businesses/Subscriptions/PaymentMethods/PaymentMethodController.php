<?php

namespace App\Http\Controllers\Authority\Admin\Businesses\Subscriptions\PaymentMethods;

use App\Http\Controllers\Controller;
use App\Models\AuthorityUser;
use App\Models\Authority\Admin\Businesses\Subscriptions\PaymentMethods\AuthorityPaymentMethod;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PaymentMethodController extends Controller
{
    private function authorizeMethod(Request $request, string $action = 'view'): AuthorityUser
    {
        $actor = $request->user('authority');
        $access = app(AuthorityAccess::class);
        abort_unless($actor instanceof AuthorityUser && $access->can($actor, 'businesses', 'subscriptions', 'payment-methods', $action)
            && $access->extra($actor, 'subscription.payment-method.manage'), 403);
        return $actor;
    }

    public function index(Request $request)
    {
        $actor = $this->authorizeMethod($request);
        $access = app(AuthorityAccess::class);
        return view('authority.admin.businesses.subscriptions.payment-methods.index', [
            'records' => AuthorityPaymentMethod::latest('id')->paginate(20),
            'canCreate' => $access->can($actor, 'businesses', 'subscriptions', 'payment-methods', 'create'),
            'canUpdate' => $access->can($actor, 'businesses', 'subscriptions', 'payment-methods', 'update'),
        ]);
    }

    public function create(Request $request)
    {
        $this->authorizeMethod($request, 'create');
        return view('authority.admin.businesses.subscriptions.payment-methods.form', ['record' => null, 'hasCredentials' => false, 'sandbox' => true]);
    }

    public function edit(Request $request, int $record)
    {
        $this->authorizeMethod($request, 'update');
        $method = AuthorityPaymentMethod::findOrFail($record);
        return view('authority.admin.businesses.subscriptions.payment-methods.form', ['record' => $method,
            'hasCredentials' => !empty($method->credentials['store_id']) && !empty($method->credentials['store_password']),
            'sandbox' => (bool) ($method->credentials['sandbox'] ?? true)]);
    }

    public function store(Request $request)
    {
        $this->authorizeMethod($request, 'create');
        AuthorityPaymentMethod::create($this->input($request) + ['approval_status' => 'Approved']);
        return redirect()->route('authority.admin.businesses.subscriptions.payment-methods.index')->with('success', t('Payment method added.', 'পেমেন্ট পদ্ধতি যোগ হয়েছে।'));
    }

    public function update(Request $request, int $record)
    {
        $this->authorizeMethod($request, 'update');
        $method = AuthorityPaymentMethod::findOrFail($record);
        $method->update($this->input($request, $method));
        return redirect()->route('authority.admin.businesses.subscriptions.payment-methods.index')->with('success', t('Payment method updated.', 'পেমেন্ট পদ্ধতি আপডেট হয়েছে।'));
    }

    private function input(Request $request, ?AuthorityPaymentMethod $method = null): array
    {
        $data = $request->validate(['name' => 'required|string|max:150', 'name_bn' => 'nullable|string|max:150',
            'type' => ['required', Rule::in(['manual', 'sslcommerz'])], 'currency' => ['required', 'regex:/^[A-Za-z]{3}$/D'],
            'account_name' => 'nullable|string|max:255', 'account_number' => 'nullable|string|max:255',
            'instructions' => 'nullable|string|max:4000', 'is_active' => 'required|boolean',
            'store_id' => 'nullable|string|max:255', 'store_password' => 'nullable|string|max:255', 'sandbox' => 'nullable|boolean']);
        $data['currency'] = strtoupper($data['currency']);
        $credentials = null;
        if ($data['type'] === 'sslcommerz') {
            $credentials = $method?->type === 'sslcommerz' ? ($method->credentials ?? []) : [];
            foreach (['store_id', 'store_password'] as $key) if (filled($data[$key] ?? null)) $credentials[$key] = trim($data[$key]);
            $credentials['sandbox'] = $request->boolean('sandbox');
            if (empty($credentials['store_id']) || empty($credentials['store_password'])) throw ValidationException::withMessages(['payment' => t('Enter the authority SSLCommerz Store ID and password.', 'অথরিটির SSLCommerz Store ID ও পাসওয়ার্ড দিন।')]);
            if ($data['currency'] !== 'BDT') throw ValidationException::withMessages(['currency' => t('Use BDT for SSLCommerz.', 'SSLCommerz-এর জন্য BDT নির্বাচন করুন।')]);
            $data['account_name'] = $data['account_number'] = null;
        }
        unset($data['store_id'], $data['store_password'], $data['sandbox']);
        $data['credentials'] = $credentials;
        return $data;
    }
}
