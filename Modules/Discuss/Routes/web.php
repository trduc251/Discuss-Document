<?php

use App\Training\Routes as ExampleRoutes;
use Illuminate\Support\Facades\Route;
use Modules\Discuss\Http\Controllers\AiController;
use Modules\Discuss\Http\Controllers\AssetController;
use Modules\Discuss\Http\Controllers\AttachmentController;
use Modules\Discuss\Http\Controllers\ChannelController;
use Modules\Discuss\Http\Controllers\DirectMessageController;
use Modules\Discuss\Http\Controllers\DiscussController as Workspace;
use Modules\Discuss\Http\Controllers\MemberController;
use Modules\Discuss\Http\Controllers\MessageController;
use Modules\Discuss\Http\Controllers\NotificationController;
use Modules\Discuss\Http\Controllers\SearchController;
use Modules\Discuss\Http\Controllers\SyncController;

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
            Route::post('/messages', 'send')->middleware('throttle:discuss-send')->name('send');
            Route::post('/revise', 'revise')->name('revise');
            Route::get('/attachments/{id}', 'download')->whereNumber('id')->name('download');
            Route::post('/attachments/revoke', 'revokeAttachment')->name('attachments.revoke');
            Route::post('/mute', 'mute')->name('mute');
            Route::post('/read', 'read')->name('read');
            Route::post('/notifications/read', 'readNotification')->name('notifications.read');
        });

        Route::get('/assets/{type}/{file}', [AssetController::class, 'serve'])
            ->whereIn('type', ['css', 'js'])
            ->where('file', '[a-zA-Z0-9._-]+')
            ->name('assets');

        Route::get('/channels/{id}/avatar', [ChannelController::class, 'avatar'])
            ->whereNumber('id')
            ->name('channels.avatar');

        // JSON API v1 (DSC-MF-01 .. DSC-MF-05)
        Route::prefix('api')->name('api.')->group(function () {
            Route::get('/state', [SyncController::class, 'state'])->name('state');
            Route::get('/users', [ChannelController::class, 'directoryUsers'])->name('users');

            // Channels & DM (MF-01)
            Route::get('/channels/discover', [ChannelController::class, 'discover'])->name('channels.discover');
            Route::get('/channels/deleted', [ChannelController::class, 'deleted'])->name('channels.deleted');
            Route::post('/channels', [ChannelController::class, 'store'])->name('channels.store');
            Route::get('/channels/{id}', [ChannelController::class, 'show'])->whereNumber('id')->name('channels.show');
            Route::post('/channels/{id}', [ChannelController::class, 'update'])->whereNumber('id')->name('channels.update');
            Route::delete('/channels/{id}', [ChannelController::class, 'destroy'])->whereNumber('id')->name('channels.destroy');
            Route::post('/channels/{id}/restore', [ChannelController::class, 'restore'])->whereNumber('id')->name('channels.restore');
            Route::post('/channels/{id}/visibility', [ChannelController::class, 'changeVisibility'])->whereNumber('id')->name('channels.visibility');
            Route::post('/channels/{id}/archive', [ChannelController::class, 'archive'])->whereNumber('id')->name('channels.archive');
            Route::post('/direct', [DirectMessageController::class, 'open'])->name('direct.open');

            // Members & Roles
            Route::get('/channels/{id}/members', [MemberController::class, 'index'])->whereNumber('id')->name('members.index');
            Route::post('/channels/{id}/join', [MemberController::class, 'join'])->whereNumber('id')->name('members.join');
            Route::post('/channels/{id}/leave', [MemberController::class, 'leave'])->whereNumber('id')->name('members.leave');
            Route::post('/channels/{id}/members', [MemberController::class, 'invite'])->whereNumber('id')->name('members.invite');
            Route::delete('/channels/{id}/members/{userId}', [MemberController::class, 'remove'])->whereNumber('id')->whereNumber('userId')->name('members.remove');
            Route::post('/channels/{id}/members/role', [MemberController::class, 'setRole'])->whereNumber('id')->name('members.role');
            Route::post('/channels/{id}/transfer-ownership', [MemberController::class, 'transferOwnership'])->whereNumber('id')->name('members.transfer');

            // Messaging, Sync & Thread (MF-02)
            Route::get('/channels/{id}/messages', [SyncController::class, 'messages'])->whereNumber('id')->name('messages.index');
            Route::post('/channels/{id}/messages', [MessageController::class, 'send'])
                ->whereNumber('id')
                ->middleware('throttle:discuss-send')
                ->name('messages.send');
            Route::get('/channels/{id}/messages/{messageId}/thread', [MessageController::class, 'thread'])
                ->whereNumber('id')
                ->whereNumber('messageId')
                ->name('messages.thread');
            Route::get('/channels/{id}/sync', [SyncController::class, 'sync'])->whereNumber('id')->name('channels.sync');
            Route::post('/channels/{id}/typing', [SyncController::class, 'typing'])->whereNumber('id')->name('channels.typing');
            Route::post('/channels/{id}/read', [SyncController::class, 'read'])->whereNumber('id')->name('channels.read');

            // Message Revisions, History, Reactions & Pins
            Route::patch('/messages/{messageId}', [MessageController::class, 'update'])->whereNumber('messageId')->name('messages.update');
            Route::post('/messages/{messageId}/retract', [MessageController::class, 'retract'])->whereNumber('messageId')->name('messages.retract');
            Route::get('/messages/{messageId}/history', [MessageController::class, 'history'])->whereNumber('messageId')->name('messages.history');
            Route::post('/messages/{messageId}/reactions', [MessageController::class, 'toggleReaction'])->whereNumber('messageId')->name('messages.reactions.toggle');
            Route::post('/messages/{messageId}/pin', [MessageController::class, 'togglePin'])->whereNumber('messageId')->name('messages.pin');
            Route::post('/messages/{messageId}/forward', [MessageController::class, 'forward'])
                ->whereNumber('messageId')
                ->middleware('throttle:discuss-send')
                ->name('messages.forward');
            Route::get('/channels/{id}/pins', [MessageController::class, 'pins'])->whereNumber('id')->name('channels.pins');
            Route::get('/channels/{id}/reply-suggestions', [MessageController::class, 'replySuggestions'])->whereNumber('id')->name('channels.replySuggestions');

            // Attachments (MF-03)
            Route::get('/channels/{id}/files', [AttachmentController::class, 'index'])->whereNumber('id')->name('files.index');
            Route::get('/attachments/{id}', [AttachmentController::class, 'download'])
                ->whereNumber('id')
                ->middleware('throttle:discuss-upload')
                ->name('attachments.download');
            Route::post('/attachments/{id}/revoke', [AttachmentController::class, 'revoke'])->whereNumber('id')->name('attachments.revoke');

            // Notifications & Mute (MF-04)
            Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->whereNumber('id')->name('notifications.read');
            Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.readAll');
            Route::post('/channels/{id}/mute', [NotificationController::class, 'mute'])->whereNumber('id')->name('channels.mute');

            // Search (MF-05)
            Route::get('/search', [SearchController::class, 'index'])
                ->middleware('throttle:discuss-search')
                ->name('search');
        });
    });
