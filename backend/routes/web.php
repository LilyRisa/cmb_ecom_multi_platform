<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/{any?}', function () {
    $spaPath = public_path('app/index.html');

    if (! File::exists($spaPath)) {
        abort(404, 'SPA build not found. Run `npm run build` inside the frontend project.');
    }

    return response()->file($spaPath);
})->where('any', '^(?!api)(?!webhooks\/tiktok).*$');
