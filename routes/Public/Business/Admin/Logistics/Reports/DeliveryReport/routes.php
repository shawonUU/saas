<?php

use App\Http\Controllers\Public\Business\Admin\Logistics\Reports\DeliveryReport\DeliveryReportController;
use Illuminate\Support\Facades\Route;

Route::get('reports/delivery-report', [DeliveryReportController::class, 'index'])->name('reports.delivery-report.index');
