<?php
use App\Http\Controllers\Public\Business\Admin\Hr\Attendance\DailyAttendance\AttendanceController;
use Illuminate\Support\Facades\Route;
Route::get('attendance/daily-attendance',[AttendanceController::class,'index'])->name('attendance.daily-attendance.index');
Route::post('attendance/daily-attendance',[AttendanceController::class,'store'])->name('attendance.daily-attendance.store');
