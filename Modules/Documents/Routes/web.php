<?php

use App\Training\Routes as ExampleRoutes;
use Illuminate\Support\Facades\Route;
use Modules\Documents\Http\Controllers\AiController;
use Modules\Documents\Http\Controllers\DocumentsController as Workspace;

ExampleRoutes::register('Documents', 'documents');

Route::prefix('modules/documents/ai')->name('modules.documents.ai.')
    ->middleware(['auth', 'can:access Documents', 'cache.headers:no_store;private'])
    ->controller(AiController::class)->group(function () {
        Route::get('/demo', 'demo')->name('demo');
        Route::post('/demo', 'demo')->middleware('throttle:documents-ai')->name('sample');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::get('/{id}/status', 'status')->whereNumber('id')->name('status');
        Route::post('/{id}', 'run')->whereNumber('id')->middleware('throttle:documents-ai')->name('run');
        Route::post('/{id}/review', 'review')->whereNumber('id')->name('review');
    });

Route::prefix('modules/documents')->name('modules.documents.')
    ->middleware(['auth', 'can:access Documents', 'cache.headers:no_store;private'])
    ->controller(Workspace::class)->group(function () {
        // Core & ERP-Local backwards-compatible routes
        Route::get('/', 'index')->name('index');
        Route::post('/folders', 'folder')->name('folder');
        Route::post('/folders/access', 'folderAccess')->middleware('throttle:documents-share')->name('folderAccess');
        Route::post('/move', 'move')->middleware('throttle:documents-mutate')->name('move');
        Route::post('/copy', 'copy')->middleware('throttle:documents-mutate')->name('copy');
        Route::post('/bulk', 'bulk')->middleware('throttle:documents-mutate')->name('bulk');
        Route::post('/tags', 'attachTags')->middleware('throttle:documents-mutate')->name('tags.attach');
        Route::post('/tags/detach', 'detachTag')->middleware('throttle:documents-mutate')->name('tags.detach');
        Route::post('/favorite', 'favorite')->name('favorite');
        Route::post('/upload', 'upload')->middleware('throttle:documents-upload')->name('upload');
        Route::post('/current', 'selectVersion')->name('selectVersion');
        Route::post('/access', 'share')->middleware('throttle:documents-share')->name('share');
        Route::post('/archive', 'archive')->name('archive');
        Route::post('/trash', 'trash')->name('trash');
        Route::post('/restore', 'restore')->name('restore');
        Route::post('/purge-request', 'purgeRequest')->name('purgeRequest');
        Route::post('/retention', 'retention')->name('retention');
        Route::post('/share-links', 'createShareLink')->middleware('throttle:documents-share')->name('shareLinks.create');
        Route::post('/share-links/revoke', 'revokeShareLink')->middleware('throttle:documents-share')->name('shareLinks.revoke');
        Route::post('/metadata/schemas', 'saveMetadataSchema')->name('metadata.schemas');
        Route::post('/metadata/values', 'saveMetadataValues')->name('metadata.values');
        Route::get('/s/{token}', 'showShareLink')->middleware('throttle:documents-share')->name('shareLink.show');
        Route::post('/s/{token}/unlock', 'unlockShareLink')->middleware('throttle:documents-share')->name('shareLink.unlock');
        Route::get('/versions/{id}', 'download')->middleware('throttle:documents-download')->name('download');

        // Extended folder lifecycle & ACL routes (DOC-MF-01, DOC-MF-04)
        Route::post('/folders/{id}/update', 'updateFolder')->whereNumber('id')->name('folder.update');
        Route::post('/folders/{id}/trash', 'trashFolder')->whereNumber('id')->name('folder.trash');
        Route::post('/folders/{id}/restore', 'restoreFolder')->whereNumber('id')->name('folder.restore');
        Route::post('/folders/{id}/access', 'shareFolder')->whereNumber('id')->middleware('throttle:documents-share')->name('folder.share');

        // Extended document lifecycle routes (DOC-MF-05)
        Route::post('/update', 'updateDocument')->name('update');
        Route::post('/restore-trash', 'restoreTrash')->name('restoreTrash');
        Route::post('/purge', 'purge')->middleware('throttle:documents-mutate')->name('purge');

        // Extended share links (Agent 02 routes)
        Route::post('/share-links/{id}/revoke', 'revokeShareLinkById')->whereNumber('id')->middleware('throttle:documents-share')->name('shareLink.revoke');
        Route::get('/share/{token}', 'openShareLink')->middleware('throttle:documents-share')->name('shareLink.open');

        // Extended metadata & Offline AI workflows (DOC-MF-06, DOC-MF-07)
        Route::post('/metadata', 'saveMetadata')->name('metadata.save');
        Route::post('/ai/run', 'runAi')->middleware('throttle:documents-ai')->name('ai.run');
        Route::post('/ai/suggestions/{id}/decide', 'decideAiSuggestion')->whereNumber('id')->name('ai.decide');
    });
