<?php

namespace App\Http\Controllers\Public\Business\Admin\Sales\Orders;

use App\Http\Controllers\Controller;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Sales\Orders\OrderPrintDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class OrderPrintController extends Controller
{
    public function show(Request $request, string $business, int $order, string $document,
        Access $access, OrderPrintDocument $documents): Response
    {
        $context = $access->check($request, 'sales', 'orders');
        abort_unless(in_array($document, OrderPrintDocument::DOCUMENTS, true), 404);
        $context += $documents->prepare($context['business'], $context['user'], $order);
        $paper = $document === 'bill' ? $request->validate([
            'paper' => ['nullable', 'integer', Rule::in([58, 80])],
        ], [
            'paper.integer' => t('Select 58 mm or 80 mm paper.', '৫৮ মিমি বা ৮০ মিমি কাগজ নির্বাচন করুন।'),
            'paper.in' => t('Select 58 mm or 80 mm paper.', '৫৮ মিমি বা ৮০ মিমি কাগজ নির্বাচন করুন।'),
        ]) : [];
        $context['document'] = $document;
        $context['paperWidth'] = (int) ($paper['paper'] ?? 80);
        $parameters = ['business' => $business, 'order' => $order];
        $context['backUrl'] = route('business.admin.sales.orders.show', $parameters);
        $context['printUrls'] = [];
        foreach (OrderPrintDocument::DOCUMENTS as $type) {
            $context['printUrls'][$type] = route('business.admin.sales.orders.print', $parameters + ['document' => $type]);
        }

        return response()->view('public.business.admin.sales.orders.print.'.$document, $context)
            ->header('Cache-Control', 'private, no-store, max-age=0, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
