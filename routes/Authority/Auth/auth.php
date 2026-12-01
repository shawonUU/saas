<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Authority\Auth\AuthorityAuthController;
use App\Http\Controllers\Authority\FeatureAccessController;
use App\Http\Controllers\Authority\FeatureController;

$domain = config('saas.domain');
Route::domain('admin.'.$domain)->middleware('business.audit.context')->name('authority.')->group(function () {
    Route::get('/', fn () => redirect()->route('authority.login'))->name('home');
    Route::get('/forgot-password', [\App\Http\Controllers\Auth\PortalPasswordController::class, 'forgotForm'])->name('password.request');
    Route::post('/forgot-password', [\App\Http\Controllers\Auth\PortalPasswordController::class, 'sendLink'])->middleware('throttle:3,1')->name('password.email');
    Route::get('/reset-password/{token}', [\App\Http\Controllers\Auth\PortalPasswordController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [\App\Http\Controllers\Auth\PortalPasswordController::class, 'update'])->middleware('throttle:5,1')->name('password.update');
    Route::get('/login', [AuthorityAuthController::class, 'loginForm'])->name('login');
    Route::post('/login', [AuthorityAuthController::class, 'login'])->middleware('throttle:5,1')->name('login.post');
    Route::middleware(['portal.auth:authority', 'auth.session'])->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\Authority\Admin\Dashboard\Overview\DashboardController::class,'index'])->middleware('authority.access:dashboard,overview')->name('dashboard');
        Route::get('/no-access',fn()=>view('authority.admin.no-access'))->name('admin.no-access');
        Route::get('/features', [FeatureController::class, 'index'])->middleware('authority.access:business-navigation,features')->name('features.index');
        Route::get('/audit-logs', [\App\Http\Controllers\Authority\Settings\Audit\ActivityLogs\ActivityLogController::class, 'index'])->middleware('authority.access:audit,activity-logs')->name('audit.index');
        Route::post('/features/{type}', [FeatureController::class, 'store'])->middleware('authority.access:business-navigation,features,-,create')->name('features.store');
        Route::put('/features/{type}/{id}', [FeatureController::class, 'update'])->middleware('authority.access:business-navigation,features,-,update')->name('features.update');
        Route::delete('/features/{type}/{id}', [FeatureController::class, 'destroy'])->middleware('authority.access:business-navigation,features,-,delete')->name('features.destroy');
        Route::get('/access', [FeatureAccessController::class, 'categories'])->middleware('authority.access:businesses,business-access,category-access')->name('access.index');
        Route::get('/access/category/{category}', [FeatureAccessController::class, 'category'])->middleware('authority.access:businesses,business-access,category-access')->name('access.category');
        Route::put('/access/category/{category}', [FeatureAccessController::class, 'saveCategory'])->middleware('authority.access:businesses,business-access,category-access,update')->name('access.category.save');
        Route::get('/access/shop/{business}', [FeatureAccessController::class, 'shop'])->middleware('authority.access:businesses,business-access,business-overrides')->name('access.shop');
        Route::put('/access/shop/{business}', [FeatureAccessController::class, 'saveShop'])->middleware(['authority.access:businesses,business-access,business-overrides,update','authority.extra:business.access.override'])->name('access.shop.save');
        Route::post('/logout', [AuthorityAuthController::class, 'logout'])->name('logout');
    });
});
