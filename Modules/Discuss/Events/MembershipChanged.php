<?php

namespace Modules\Discuss\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Signal-only broadcast payload: notifies clients of membership or role changes.
 */
final class MembershipChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly int $channelId,
        public readonly int $userId,
        public readonly int $rowVersion,
        public readonly string $eventType,
    ) {}

    public function broadcastWhen(): bool
    {
        return config('discuss.realtime.driver') === 'reverb';
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('discuss.channel.'.$this->channelId),
            new PrivateChannel('discuss.user.'.$this->userId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'membership.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'channel_id' => $this->channelId,
            'user_id' => $this->userId,
            'row_version' => $this->rowVersion,
            'event_type' => $this->eventType,
        ];
    }
}
