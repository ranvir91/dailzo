<?php

use App\Http\Controllers\LogViewerController;
use App\Http\Middleware\LogViewerAuth;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// API docs (OpenAPI/Swagger, via Scramble) at /docs. The package's own
// default route (/docs/api) is suppressed in AppServiceProvider::register().
Scramble::registerUiRoute(path: 'docs')->name('scramble.docs.ui');
Scramble::registerJsonSpecificationRoute(path: 'docs/openapi.json')->name('scramble.docs.document');

// Error log viewer — deliberately outside the Atlas/Octa Filament panels
// (and their session login) so an admin can still debug the site if the
// portal login itself is broken. Protected instead by HTTP Basic Auth
// (LogViewerAuth), gated on LOG_VIEWER_USERNAME/LOG_VIEWER_PASSWORD.
Route::get('/logs', [LogViewerController::class, 'index'])
    ->middleware(LogViewerAuth::class)
    ->name('logs.index');

Route::post('/logs/clear', [LogViewerController::class, 'clear'])
    ->middleware(LogViewerAuth::class)
    ->name('logs.clear');
