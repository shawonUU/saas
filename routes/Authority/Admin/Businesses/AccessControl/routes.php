<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authority\Admin\Businesses\AccessControl\BusinessAccessController;
Route::get('business-overrides',[BusinessAccessController::class,'index'])->middleware('authority.access:businesses,business-access,business-overrides')->name('index');
