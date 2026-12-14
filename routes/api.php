<?php

use App\Http\Controllers\AllegatoController;
use App\Http\Controllers\GrowthStatsController;
use App\Http\Controllers\PraticaNotaController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\WhatsappWebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Webhook ufficiale WhatsApp Cloud API: GET per la verifica hub_challenge di Meta,
// POST per gli eventi (autenticati via firma X-Hub-Signature-256, non da un utente).
Route::match(['get', 'post'], '/whatsapp/webhook', [WhatsappWebhookController::class, 'handle'])
    ->name('api.whatsapp.webhook');

// Webhook Stripe (abbonamenti SinistroPro), autenticato dalla firma Stripe-Signature.
Route::post('/stripe/webhook', StripeWebhookController::class)->name('api.stripe.webhook');

// Numeri aggregati della crescita per gli agenti (sola lettura, token in GROWTH_STATS_TOKEN).
Route::get('/growth/stats', GrowthStatsController::class)->middleware('throttle:30,1')->name('api.growth.stats');

Route::middleware('auth:sanctum')->group(function () {
    // Allegati: upload (legato alla pratica)
    Route::post('/pratiche/{pratica}/allegati', [AllegatoController::class, 'store'])
        ->name('api.allegati.store');

    // Allegati: pre-signed URL download ed eliminazione
    Route::get('/allegati/{allegato}/download', [AllegatoController::class, 'download'])
        ->name('api.allegati.download');

    Route::delete('/allegati/{allegato}', [AllegatoController::class, 'destroy'])
        ->name('api.allegati.destroy');

    // Note pratiche
    Route::post('/pratiche/{pratica}/note', [PraticaNotaController::class, 'store'])
        ->name('api.pratiche.note.store');
    Route::delete('/pratiche/{pratica}/note/{nota}', [PraticaNotaController::class, 'destroy'])
        ->name('api.pratiche.note.destroy');
});
