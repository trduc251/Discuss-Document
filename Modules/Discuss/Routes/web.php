<?php

use App\Training\Routes as ExampleRoutes;
use Illuminate\Support\Facades\Route;
use Modules\Discuss\Http\Controllers\AiController;
use Modules\Discuss\Http\Controllers\DiscussController as Workspace;

ExampleRoutes::register('Discuss', 'discuss');

Route::prefix('modules/discuss/ai')->name('modules.discuss.ai.')
    ->middleware(['auth', 'can:access Discuss', 'cache.headers:no_store;private'])
    ->controller(AiController::class)->group(function () {
        Route::get('/demo', 'demo')->name('demo');
        Route::post('/demo', 'demo')->name('sample');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/{id}', 'run')->whereNumber('id')->name('run');
        Route::post('/{id}/review', 'review')->whereNumber('id')->name('review');
    });

Route::prefix('modules/discuss')->name('modules.discuss.')
    ->middleware(['auth', 'can:access Discuss', 'cache.headers:no_store;private'])
    ->controller(Workspace::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/poll', 'poll')->name('poll');
        Route::post('/channels', 'create')->name('create');
        Route::post('/channels/update', 'updateChannel')->name('channels.update');
        Route::post('/members', 'members')->name('members');
        Route::post('/members/role', 'updateMemberRole')->name('members.role');
        Route::post('/archive', 'archive')->name('archive');
        Route::post('/messages', 'send')->name('send');
        Route::post('/revise', 'revise')->name('revise');
        Route::get('/attachments/{id}', 'download')->name('download');
        Route::post('/attachments/revoke', 'revokeAttachment')->name('attachments.revoke');
        Route::post('/mute', 'mute')->name('mute');
        Route::post('/read', 'read')->name('read');
        Route::post('/notifications/read', 'readNotification')->name('notifications.read');
    });
