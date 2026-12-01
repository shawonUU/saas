<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\Businesses\Subscriptions\Plans\PlanController;
Route::get('plans',[PlanController::class,'index'])->middleware('authority.access:businesses,subscriptions,plans')->name('plans.index');
Route::get('plans/create',[PlanController::class,'create'])->middleware('authority.access:businesses,subscriptions,plans,create')->name('plans.create');
Route::post('plans',[PlanController::class,'store'])->middleware('authority.access:businesses,subscriptions,plans,create')->name('plans.store');
Route::get('plans/{record}/edit',[PlanController::class,'edit'])->middleware('authority.access:businesses,subscriptions,plans,update')->name('plans.edit');
Route::put('plans/{record}',[PlanController::class,'update'])->middleware('authority.access:businesses,subscriptions,plans,update')->name('plans.update');
