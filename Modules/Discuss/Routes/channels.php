<?php

use Illuminate\Support\Facades\Broadcast;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Services\ChannelAccessService;

if (! class_exists(Broadcast::class)) {
    return;
}

Broadcast::channel('discuss.channel.{channelId}', function ($user, int $channelId): bool {
    if (! $user || ! $user->can('access Discuss')) {
        return false;
    }
    $channel = Channel::query()->whereNull('deleted_at')->find($channelId);
    if (! $channel) {
        return false;
    }

    return app(ChannelAccessService::class)->isActiveMember($channel, (int) $user->id);
});

Broadcast::channel('discuss.presence.{channelId}', function ($user, int $channelId): array|bool {
    if (! $user || ! $user->can('access Discuss')) {
        return false;
    }
    $channel = Channel::query()->whereNull('deleted_at')->find($channelId);
    if (! $channel) {
        return false;
    }
    if (! app(ChannelAccessService::class)->isActiveMember($channel, (int) $user->id)) {
        return false;
    }

    return [
        'id' => (int) $user->id,
        'name' => (string) $user->name,
    ];
});

Broadcast::channel('discuss.user.{userId}', function ($user, int $userId): bool {
    if (! $user || ! $user->can('access Discuss')) {
        return false;
    }

    return (int) $user->id === $userId;
});
