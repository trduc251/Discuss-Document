<?php

use App\Training\Routes as ExampleRoutes;
use Illuminate\Support\Facades\Route;
use Modules\Documents\Http\Controllers\DocumentsController as Workspace;

ExampleRoutes::register('Documents', 'documents');

Route::prefix('modules/documents')->name('modules.documents.')
    ->middleware(['auth', 'can:access Documents', 'cache.headers:no_store;private'])
    ->controller(Workspace::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/folders', 'folder')->name('folder');
        Route::post('/folders/access', 'folderAccess')->name('folderAccess');
        Route::post('/move', 'move')->name('move');
        Route::post('/upload', 'upload')->name('upload');
        Route::post('/current', 'selectVersion')->name('selectVersion');
        Route::post('/access', 'share')->name('share');
        Route::post('/archive', 'archive')->name('archive');
        Route::post('/trash', 'trash')->name('trash');
        Route::post('/restore', 'restore')->name('restore');
        Route::post('/purge-request', 'purgeRequest')->name('purgeRequest');
        Route::post('/retention', 'retention')->name('retention');
        Route::get('/versions/{id}', 'download')->name('download');
    });
