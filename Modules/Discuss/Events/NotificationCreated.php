<?php

namespace Modules\Discuss\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Signal-only broadcast payload: notifies a user to refresh unread badges.
 */
final class NotificationCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly int $userId,
        public readonly int $channelId,
        public readonly string $kind,
    ) {}

    public function broadcastWhen(): bool
    {
        return config('discuss.realtime.driver') === 'reverb';
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('discuss.user.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    public function broadcastWith(): array
    {
        return [
            'channel_id' => $this->channelId,
            'kind' => $this->kind,
        ];
    }
}
