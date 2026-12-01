<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\Businesses\Subscriptions\Assignments\AssignmentController;
Route::get('assignments',[AssignmentController::class,'index'])->middleware('authority.access:businesses,subscriptions,assignments')->name('assignments.index');
Route::post('assignments',[AssignmentController::class,'store'])->middleware(['authority.access:businesses,subscriptions,assignments,create','authority.extra:subscription.assign'])->name('assignments.store');
