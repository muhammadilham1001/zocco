<?php

use App\Http\Controllers\TrackingWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/17track', TrackingWebhookController::class)
    ->name('tracking.17track.webhook');
