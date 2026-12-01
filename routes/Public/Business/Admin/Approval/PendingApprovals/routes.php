<?php
use App\Http\Controllers\Public\Business\Admin\Approval\PendingApprovals\PendingApprovalController;
use Illuminate\Support\Facades\Route;
Route::get('pending-approvals',[PendingApprovalController::class,'index'])->name('pending-approvals.index');
Route::post('pending-approvals/{record}/decision',[PendingApprovalController::class,'decision'])->whereNumber('record')->name('pending-approvals.decision');
