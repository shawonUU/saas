<?php
use Illuminate\Support\Facades\Route;

Route::get('purchase-orders',[\App\Http\Controllers\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderController::class,'index'])->name('purchase-orders.index');
Route::get('purchase-orders/{record}',[\App\Http\Controllers\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderController::class,'show'])->whereNumber('record')->name('purchase-orders.show');
Route::post('purchase-orders/{record}/approve',[\App\Http\Controllers\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderController::class,'approve'])->whereNumber('record')->name('purchase-orders.approve');
Route::post('purchase-orders/{record}/receive',[\App\Http\Controllers\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderController::class,'receive'])->whereNumber('record')->name('purchase-orders.receive');
Route::get('purchase-orders/create',[\App\Http\Controllers\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderController::class,'create'])->name('purchase-orders.create');
Route::post('purchase-orders',[\App\Http\Controllers\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderController::class,'store'])->name('purchase-orders.store');
