<?php
use App\Http\Controllers\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflowController;
use Illuminate\Support\Facades\Route;
Route::get('approval-workflows',[ApprovalWorkflowController::class,'index'])->name('approval-workflows.index');
Route::post('approval-workflows',[ApprovalWorkflowController::class,'store'])->name('approval-workflows.store');
Route::put('approval-workflows/{record}',[ApprovalWorkflowController::class,'update'])->whereNumber('record')->name('approval-workflows.update');
