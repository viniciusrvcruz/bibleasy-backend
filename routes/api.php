<?php

declare(strict_types=1);

use App\Http\Controllers\BookController;
use App\Http\Controllers\ChapterController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\VerseImageController;
use App\Http\Controllers\VersionController;
use App\Support\ChapterRateLimit;
use App\Support\VerseImageRateLimit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/versions', [VersionController::class, 'index']);

Route::prefix('versions/{version}')->group(function () {
    Route::get('/books', [BookController::class, 'index']);

    Route::get('/books/{abbreviation}/chapters/{number}', [ChapterController::class, 'show'])
        ->middleware(['chapter.rate_limit', 'throttle:'.ChapterRateLimit::NAME]);
});

Route::get('/verse-images', [VerseImageController::class, 'index'])
    ->middleware('throttle:'.VerseImageRateLimit::NAME);

Route::prefix('admin')->middleware('auth:admins')->group(function () {
    Route::get('/me', fn (Request $request) => $request->user());
    Route::apiResource('versions', VersionController::class)->except(['index', 'show']);
});

Route::get('/user', fn (Request $request) => $request->user())
    ->middleware('auth:users');

Route::post('/support', [SupportController::class, 'send']);
