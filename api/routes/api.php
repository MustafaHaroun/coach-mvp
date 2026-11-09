<?php

use App\Http\Controllers\Api\AttentionController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Middleware\EnsureAccountWritable;
use App\Http\Controllers\Api\CheckInController;
use App\Http\Controllers\Api\CheckInFormController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\ClientPageController;
use App\Http\Controllers\Api\CoachingSettingsController;
use App\Http\Controllers\Api\DeletionRequestController;
use App\Http\Controllers\Api\IntakeController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\NutritionController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PublicLinkController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\TargetController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

/*
| Coach API. Everything here is served under /api and uses Sanctum
| cookie (SPA) authentication from the coach app.
*/

Route::middleware('throttle:auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('reset-password', [AuthController::class, 'resetPassword']);
});

Route::middleware(['auth:sanctum', EnsureAccountWritable::class])->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('me', [ProfileController::class, 'show']);
    Route::put('me', [ProfileController::class, 'update'])->name('me.update');
    Route::put('me/password', [ProfileController::class, 'updatePassword'])->name('me.password');

    Route::get('billing', [BillingController::class, 'show'])->name('billing.show');
    Route::post('billing/checkout', [BillingController::class, 'checkout'])->name('billing.checkout');
    Route::post('billing/portal', [BillingController::class, 'portal'])->name('billing.portal');

    Route::get('settings/coaching', [CoachingSettingsController::class, 'show']);
    Route::put('settings/coaching', [CoachingSettingsController::class, 'update']);
    Route::get('settings/check-in-form', [CheckInFormController::class, 'show']);
    Route::put('settings/check-in-form', [CheckInFormController::class, 'update']);

    Route::apiResource('clients', ClientController::class);
    Route::post('clients/{client}/archive', [ClientController::class, 'archive']);
    Route::post('clients/{client}/unarchive', [ClientController::class, 'unarchive']);

    Route::get('clients/{client}/page', [ClientPageController::class, 'show']);
    Route::post('clients/{client}/page-link', [ClientPageController::class, 'link']);
    Route::post('clients/{client}/revoke-links', [ClientPageController::class, 'revoke']);
    Route::post('clients/{client}/intake-link', [IntakeController::class, 'sendLink']);
    Route::get('clients/{client}/intake', [IntakeController::class, 'show']);
    Route::post('clients/{client}/intake/{intake}/approve', [IntakeController::class, 'approve']);
    Route::get('clients/{client}/check-ins', [CheckInController::class, 'forClient']);
    Route::post('clients/{client}/check-ins', [CheckInController::class, 'sendNow']);

    Route::get('clients/{client}/nutrition', [NutritionController::class, 'show']);
    Route::get('clients/{client}/targets', [TargetController::class, 'index']);
    Route::post('clients/{client}/targets', [TargetController::class, 'store']);
    Route::post('suggestions/{suggestion}/approve', [TargetController::class, 'approve']);
    Route::get('clients/{client}/reports', [ReportController::class, 'index']);
    Route::post('clients/{client}/reports', [ReportController::class, 'store']);
    Route::get('reports/{report}', [ReportController::class, 'show']);
    Route::get('reports/{report}/download', [ReportController::class, 'download']);
    Route::post('reports/{report}/share', [ReportController::class, 'share']);
    Route::post('reports/{report}/unshare', [ReportController::class, 'unshare']);
    Route::delete('reports/{report}', [ReportController::class, 'destroy']);
    Route::post('suggestions/{suggestion}/dismiss', [TargetController::class, 'dismiss']);

    Route::get('attention', [AttentionController::class, 'index']);
    Route::post('attention/{client}/handled', [AttentionController::class, 'handled']);

    Route::get('check-ins', [CheckInController::class, 'index']);
    Route::get('check-ins/{checkIn}', [CheckInController::class, 'show']);
    Route::post('check-ins/{checkIn}/review', [CheckInController::class, 'review']);
    Route::post('check-ins/{checkIn}/resend', [CheckInController::class, 'resend']);

    Route::get('message-templates', [MessageController::class, 'templates']);
    Route::post('message-templates', [MessageController::class, 'storeTemplate']);
    Route::put('message-templates/{template}', [MessageController::class, 'updateTemplate']);
    Route::delete('message-templates/{template}', [MessageController::class, 'destroyTemplate']);
    Route::get('scheduled-messages', [MessageController::class, 'scheduled']);
    Route::post('scheduled-messages', [MessageController::class, 'schedule']);
    Route::post('scheduled-messages/{message}/cancel', [MessageController::class, 'cancel']);

    Route::get('deletion-requests', [DeletionRequestController::class, 'index']);
    Route::post('deletion-requests/{deletionRequest}/dismiss', [DeletionRequestController::class, 'dismiss'])->name('deletion-requests.dismiss');
});

/*
| Client pages. No login: the token in the URL is the credential.
| Stateless on purpose (no session, cookies or CSRF), so a coach who is
| logged in in the same browser never changes how these behave.
*/
Route::prefix('public/links/{token}')
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->middleware('throttle:public')
    ->group(function () {
        Route::get('/', [PublicLinkController::class, 'show']);
        Route::get('nutrition', [PublicLinkController::class, 'nutritionWeek']);
        Route::get('report', [PublicLinkController::class, 'downloadReport']);

        Route::middleware('throttle:public-write')->group(function () {
            Route::post('intake', [PublicLinkController::class, 'submitIntake']);
            Route::post('check-in/photos', [PublicLinkController::class, 'uploadPhoto']);
            Route::post('check-in', [PublicLinkController::class, 'submitCheckIn']);
            Route::post('deletion-request', [PublicLinkController::class, 'requestDeletion'])->name('public.deletion-request');
            Route::post('nutrition', [PublicLinkController::class, 'saveNutrition']);
            Route::delete('nutrition', [PublicLinkController::class, 'deleteNutrition']);
            Route::post('device-code', [PublicLinkController::class, 'sendDeviceCode']);
            Route::post('verify-device', [PublicLinkController::class, 'verifyDevice']);
        });
    });
