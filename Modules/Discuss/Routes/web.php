<?php

use App\Training\Routes as ExampleRoutes;
use Illuminate\Support\Facades\Route;
use Modules\Discuss\Http\Controllers\AiController;
use Modules\Discuss\Http\Controllers\ChannelController;
use Modules\Discuss\Http\Controllers\DirectMessageController;
use Modules\Discuss\Http\Controllers\DiscussController as Workspace;
use Modules\Discuss\Http\Controllers\MemberController;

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
    ->group(function () {
        // Legacy routes preserved for full backward compatibility
        Route::controller(Workspace::class)->group(function () {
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

        Route::get('/channels/{id}/avatar', [ChannelController::class, 'avatar'])
            ->whereNumber('id')
            ->name('channels.avatar');

        // JSON API v1 (DSC-MF-01 .. DSC-MF-05)
        Route::prefix('api')->name('api.')->group(function () {
            Route::get('/users', [ChannelController::class, 'directoryUsers'])->name('users');

            Route::get('/channels/discover', [ChannelController::class, 'discover'])->name('channels.discover');
            Route::post('/channels', [ChannelController::class, 'store'])->name('channels.store');
            Route::get('/channels/{id}', [ChannelController::class, 'show'])->whereNumber('id')->name('channels.show');
            Route::post('/channels/{id}', [ChannelController::class, 'update'])->whereNumber('id')->name('channels.update');
            Route::post('/channels/{id}/visibility', [ChannelController::class, 'changeVisibility'])->whereNumber('id')->name('channels.visibility');
            Route::post('/channels/{id}/archive', [ChannelController::class, 'archive'])->whereNumber('id')->name('channels.archive');

            Route::post('/direct', [DirectMessageController::class, 'open'])->name('direct.open');

            Route::get('/channels/{id}/members', [MemberController::class, 'index'])->whereNumber('id')->name('members.index');
            Route::post('/channels/{id}/join', [MemberController::class, 'join'])->whereNumber('id')->name('members.join');
            Route::post('/channels/{id}/leave', [MemberController::class, 'leave'])->whereNumber('id')->name('members.leave');
            Route::post('/channels/{id}/members', [MemberController::class, 'invite'])->whereNumber('id')->name('members.invite');
            Route::delete('/channels/{id}/members/{userId}', [MemberController::class, 'remove'])->whereNumber('id')->whereNumber('userId')->name('members.remove');
            Route::post('/channels/{id}/members/role', [MemberController::class, 'setRole'])->whereNumber('id')->name('members.role');
            Route::post('/channels/{id}/transfer-ownership', [MemberController::class, 'transferOwnership'])->whereNumber('id')->name('members.transfer');
        });
    });
