<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Public\Business\Admin\Configurations\Warehouse\WarehouseController;
Route::get('warehouse',[WarehouseController::class,'index'])->name('warehouse.index');
Route::post('warehouse',[WarehouseController::class,'store'])->name('warehouse.store');
Route::put('warehouse/{record}',[WarehouseController::class,'update'])->whereNumber('record')->name('warehouse.update');
