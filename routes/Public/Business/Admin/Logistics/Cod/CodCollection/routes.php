<?php

use App\Http\Controllers\Public\Business\Admin\Logistics\Cod\CodCollection\CodCollectionController;
use Illuminate\Support\Facades\Route;

Route::get('cod/cod-collection', [CodCollectionController::class, 'index'])->name('cod.cod-collection.index');
Route::post('cod/cod-collection', [CodCollectionController::class, 'store'])->name('cod.cod-collection.store');
