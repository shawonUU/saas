<?php
use App\Http\Controllers\Public\Business\Admin\Hr\Employees\EmployeeList\EmployeeController;
use Illuminate\Support\Facades\Route;
Route::get('employees/employee-list',[EmployeeController::class,'index'])->name('employees.employee-list.index');
Route::post('employees/employee-list',[EmployeeController::class,'store'])->name('employees.employee-list.store');
Route::put('employees/employee-list/{record}',[EmployeeController::class,'update'])->whereNumber('record')->name('employees.employee-list.update');
