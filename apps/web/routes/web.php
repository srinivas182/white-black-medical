<?php

declare(strict_types=1);

use App\Http\Controllers\DemoController;
use App\Http\Middleware\EnsureDemoIsOn;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/demo');

Route::middleware(EnsureDemoIsOn::class)->prefix('demo')->name('demo.')->group(function (): void {
    Route::get('/', [DemoController::class, 'start'])->name('start');
    Route::get('/{screen}', [DemoController::class, 'show'])->name('show');
});
