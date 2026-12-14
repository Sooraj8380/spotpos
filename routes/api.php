<?php

use App\Http\Controllers\Api\V1\QrOrderingController;
use App\Http\Controllers\Api\V1\RazorpayPaymentController;
use App\Http\Controllers\Api\V1\StallPrintAgentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('v1')->group(function (): void {
    Route::get('/menu', [QrOrderingController::class, 'menu']);
    Route::post('/orders', [QrOrderingController::class, 'createOrder'])->middleware('throttle:qr-orders');
    Route::get('/orders/{orderNumber}', [QrOrderingController::class, 'orderStatus'])->middleware('throttle:order-status');

    Route::post('/payments/razorpay/verify', [RazorpayPaymentController::class, 'verify'])->middleware('throttle:payment-verify');
    Route::post('/webhooks/razorpay', [RazorpayPaymentController::class, 'webhook']);

    Route::get('/stall-print/queue', [StallPrintAgentController::class, 'queue']);
    Route::post('/stall-print/jobs/{printerJob}/ack', [StallPrintAgentController::class, 'ack']);
    Route::post('/stall-print/test-ack', [StallPrintAgentController::class, 'testAck']);
});
