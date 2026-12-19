<?php

use App\Http\Controllers\Public\Business\Admin\Inventory\PoReceive\PoReceiveController;
use Illuminate\Support\Facades\Route;

Route::get('po-receive', [PoReceiveController::class, 'index'])->name('po-receive.index');
Route::get('po-receive/{record}', [PoReceiveController::class, 'show'])->whereNumber('record')->name('po-receive.show');
Route::post('po-receive/{record}', [PoReceiveController::class, 'store'])->whereNumber('record')->name('po-receive.store');
