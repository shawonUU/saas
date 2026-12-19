<?php

use App\Http\Controllers\Authority\Payments\Subscription\SubscriptionGatewayController;
use Illuminate\Support\Facades\Route;

Route::domain('admin.'.config('saas.domain'))->match(['GET', 'POST'], 'subscription/payments/sslcommerz/callback', [SubscriptionGatewayController::class, 'callback'])
    ->middleware('throttle:120,1')->name('authority.subscription.gateway.callback');
