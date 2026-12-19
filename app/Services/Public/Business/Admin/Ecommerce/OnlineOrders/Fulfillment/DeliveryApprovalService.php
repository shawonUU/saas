<?php

namespace App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryChangeRequest;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Services\Public\Business\Admin\Finance\FinanceDocumentService;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Shared by the retained ecommerce alias and the Logistics workspace; neither can bypass approval. */
class DeliveryApprovalService extends FinanceDocumentService
{
    protected function action(): string { return Actions::FULFILLMENT; }
    protected function permission(): string { return 'update'; }
    protected function model(): string { return DeliveryChangeRequest::class; }

    protected function ready(): void
    {
        parent::ready();
        if (!Schema::hasColumn('orders', 'delivery_version') || !Schema::hasColumn('delivery_change_requests', 'details')) {
            $this->fail(t('Install the delivery workflow migration first.', 'আগে ডেলিভারি ওয়ার্কফ্লোর মাইগ্রেশন চালান।'));
        }
    }

    protected function rules(): array
    {
        return [
            'order_id' => 'required|integer|min:1',
            'delivery_status' => 'required|in:ready,packed,shipped,delivered,failed,returned',
            'expected_version' => 'nullable|integer|min:1',
            'delivery_method' => 'sometimes|required|in:courier,own_rider',
            'courier_name' => 'nullable|string|max:120',
            'rider_name' => 'nullable|string|max:120',
            'rider_phone' => 'nullable|string|max:40',
            'tracking_number' => 'nullable|string|max:120',
            'delivery_instructions' => 'nullable|string|max:2000',
            'customer_name' => 'sometimes|required|string|max:255',
            'customer_phone' => 'sometimes|required|string|max:40',
            'customer_address' => 'sometimes|required|string|max:2000',
            'reason' => 'nullable|string|max:500',
        ];
    }

    protected function submissionLocation(Business $business, BusinessUser $actor, array $data): array
    {
        return app(SalesLocation::class)->target($business, $actor, 'orders', (int) $data['order_id']);
    }

    private function order(Business $business, int $id): Order
    {
        $order = Order::where('business_id', $business->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($id);
        // The retained Ecommerce permission may only control online orders. Logistics owns all delivery sources.
        if ($this->action() === Actions::FULFILLMENT) abort_unless($order->channel === 'online', 404);
        app(DeliveryWorkflow::class)->assertOrder($order);
        return $order;
    }

    protected function createDocument(Business $business, array $data, array $identity): Model
    {
        $order = $this->order($business, (int) $data['order_id']);
        if (isset($data['expected_version']) && (int) $data['expected_version'] !== (int) $order->delivery_version) {
            $this->fail(t('The delivery has changed. Refresh the page before saving.', 'ডেলিভারির তথ্য পরিবর্তিত হয়েছে। সংরক্ষণের আগে পৃষ্ঠা রিফ্রেশ করুন।'), 'expected_version');
        }
        $workflow = app(DeliveryWorkflow::class);
        $details = $workflow->details($order, $data);
        $reason = trim((string) ($data['reason'] ?? '')) ?: null;
        $workflow->validateChange($business, $order, $data['delivery_status'], $details, $reason);
        return DeliveryChangeRequest::create($identity + [
            'order_id' => $order->id,
            'previous_status' => $order->delivery_status,
            'previous_tracking' => $order->tracking_number,
            'delivery_status' => $data['delivery_status'],
            'tracking_number' => $details['tracking_number'],
            'expected_version' => (int) $order->delivery_version,
            'details' => $details,
            'reason' => $reason,
        ]);
    }

    public function snapshot(Business $business, int $id): array
    {
        $doc = $this->document($business, $id);
        $order = $this->order($business, (int) $doc->order_id);
        // Keep pre-upgrade review fingerprints stable so an existing request can be rejected/cancelled safely.
        if ($doc->expected_version === null) {
            return $this->review($business, $doc, 'Delivery '.$order->order_no, 'Manual delivery status change', 0, [
                'order' => $order->order_no, 'previous_status' => $doc->previous_status,
                'previous_tracking' => $doc->previous_tracking, 'new_status' => $doc->delivery_status,
                'new_tracking' => $doc->tracking_number,
            ]) + ['order_id' => (int) $order->id, 'current_status' => $order->delivery_status,
                'current_tracking' => $order->tracking_number] + app(SalesLocation::class)->snapshot($doc);
        }
        return $this->review($business, $doc, 'Delivery '.$order->order_no,
            'Delivery instruction; no automatic payment or stock return.', 0, [
                'order' => $order->order_no, 'previous_status' => $doc->previous_status,
                'previous_tracking' => $doc->previous_tracking, 'new_status' => $doc->delivery_status,
                'new_tracking' => $doc->tracking_number, 'reason' => $doc->reason,
                'delivery_details' => $doc->details, 'expected_version' => $doc->expected_version,
            ]) + ['order_id' => (int) $order->id, 'current_status' => $order->delivery_status,
                'current_tracking' => $order->tracking_number, 'current_version' => (int) $order->delivery_version]
            + app(SalesLocation::class)->snapshot($doc);
    }

    protected function validateDocument(Business $business, Model $doc): void
    {
        $order = $this->order($business, (int) $doc->order_id);
        if ($doc->expected_version === null) $this->fail(t('This delivery request predates the workflow update. Reject it, then submit a new delivery action.', 'এই ডেলিভারি অনুরোধটি ওয়ার্কফ্লো আপডেটের আগের। এটি প্রত্যাখ্যান করে নতুন ডেলিভারির কাজ সাবমিট করুন।'));
        app(SalesLocation::class)->same($business, $doc, $order);
        if ($order->delivery_status !== $doc->previous_status
            || (string) $order->tracking_number !== (string) $doc->previous_tracking
            || ($doc->expected_version !== null && (int) $order->delivery_version !== (int) $doc->expected_version)) {
            $this->fail(t('Delivery changed after submission. Cancel this request and submit again.', 'সাবমিটের পর ডেলিভারি পরিবর্তিত হয়েছে। অনুরোধটি বাতিল করে আবার সাবমিট করুন।'));
        }
        $details = app(DeliveryWorkflow::class)->details($order, $doc->details ?? ['tracking_number' => $doc->tracking_number]);
        app(DeliveryWorkflow::class)->validateChange($business, $order, $doc->delivery_status, $details, $doc->reason, (int) $doc->id);
    }

    protected function postDocument(Business $business, Model $doc): void
    {
        $order = $this->order($business, (int) $doc->order_id);
        $workflow = app(DeliveryWorkflow::class);
        $workflow->apply($order, $doc->delivery_status,
            $workflow->details($order, $doc->details ?? ['tracking_number' => $doc->tracking_number]), $doc->reason);
    }
}
