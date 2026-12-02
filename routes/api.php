<?php

use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\IdeaController;
use App\Http\Controllers\PromptController;
use App\Http\Controllers\PromptHistoryController;
use App\Http\Controllers\QuestionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Prompt generation endpoint
// Runs with the web session so results can be saved for signed-in users
Route::post('/generate-prompts', [PromptController::class, 'generatePrompts'])->middleware('web');

// Follow-up questions generation
Route::post('/generate-questions', [QuestionController::class, 'generateQuestions']);

// Fun extras: roast an idea, or get a random one (AI calls, so throttled)
Route::middleware('throttle:20,1')->group(function () {
    Route::post('/roast-idea', [IdeaController::class, 'roast']);
    Route::post('/surprise-idea', [IdeaController::class, 'surprise']);
});

// Mistral AI service status
Route::get('/mistral/status', [PromptController::class, 'status']);

// Saved prompt generations of the signed-in user (session auth)
Route::middleware(['web', 'auth'])->prefix('prompts')->name('prompts.')->group(function () {
    Route::get('/', [PromptHistoryController::class, 'index'])->name('index');
    Route::get('/{id}', [PromptHistoryController::class, 'show'])->whereNumber('id')->name('show');
    Route::delete('/{id}', [PromptHistoryController::class, 'destroy'])->whereNumber('id')->name('destroy');
});

// Access tokens for the MCP server (session auth). A new token is only shown once.
Route::middleware(['web', 'auth'])->prefix('account/tokens')->name('tokens.')->group(function () {
    Route::get('/', [ApiTokenController::class, 'index'])->name('index');
    Route::post('/', [ApiTokenController::class, 'store'])->middleware('throttle:10,1')->name('store');
    Route::delete('/{id}', [ApiTokenController::class, 'destroy'])->whereNumber('id')->name('destroy');
});
