<?php

use Illuminate\Support\Facades\Route;
use JoanFo\VscodeOpen\Http\Controllers\ExchangeController;

// Deliberately outside the "web" and "api" groups: the caller is VS Code, which has no
// session, CSRF token or API key yet. The one-time code is the credential.
Route::post('/vscode-open/exchange', ExchangeController::class)
    ->middleware('throttle:10,1,vscode-open')
    ->name('vscode-open.exchange');
