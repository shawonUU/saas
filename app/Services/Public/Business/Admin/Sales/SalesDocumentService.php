<?php
namespace App\Services\Public\Business\Admin\Sales;

use App\Services\Public\Business\Admin\Finance\FinanceDocumentService;
use Illuminate\Support\Facades\Schema;

/** Same atomic lifecycle as finance documents, with sales-specific schema checks. */
abstract class SalesDocumentService extends FinanceDocumentService
{
    protected function ready(): void
    {
        parent::ready();
        if (!Schema::hasColumn('orders','approval_input') || !Schema::hasColumn('returns','posting_status') || !Schema::hasTable('sales_action_requests')) $this->fail('Run the Phase 4 sales document approval migration first.');
    }
}
