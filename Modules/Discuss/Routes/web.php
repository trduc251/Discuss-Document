<?php

use App\Training\Routes as ExampleRoutes;
use Illuminate\Support\Facades\Route;
use Modules\Discuss\Http\Controllers\DiscussController as Workspace;

ExampleRoutes::register('Discuss', 'discuss');

Route::prefix('modules/discuss')->name('modules.discuss.')
    ->middleware(['auth', 'can:access Discuss', 'cache.headers:no_store;private'])
    ->controller(Workspace::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/channels', 'create')->name('create');
        Route::post('/members', 'members')->name('members');
        Route::post('/archive', 'archive')->name('archive');
        Route::post('/messages', 'send')->name('send');
        Route::post('/revise', 'revise')->name('revise');
        Route::get('/attachments/{id}', 'download')->name('download');
        Route::post('/attachments/revoke', 'revokeAttachment')->name('attachments.revoke');
        Route::post('/mute', 'mute')->name('mute');
        Route::post('/read', 'read')->name('read');
    });
