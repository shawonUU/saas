<?php

use App\Http\Controllers\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryController;
use Illuminate\Support\Facades\Route;

Route::get('delivery/delivery-list', [DeliveryController::class, 'index'])->name('delivery.delivery-list.index');
Route::get('delivery/delivery-list/{record}', [DeliveryController::class, 'show'])->whereNumber('record')->name('delivery.delivery-list.show');
Route::get('delivery/delivery-list/{record}/print', [DeliveryController::class, 'print'])->whereNumber('record')->name('delivery.delivery-list.print');
Route::put('delivery/delivery-list/{record}', [DeliveryController::class, 'update'])->whereNumber('record')->name('delivery.delivery-list.update');
