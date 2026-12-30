<?php

namespace Modules\Discuss\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Signal-only broadcast payload: never includes message body or file names.
 */
final class ChannelUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly int $channelId,
        public readonly int $rowVersion,
        public readonly string $eventType = 'updated',
    ) {}

    public function broadcastWhen(): bool
    {
        return config('discuss.realtime.driver') === 'reverb';
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('discuss.channel.'.$this->channelId)];
    }

    public function broadcastAs(): string
    {
        return 'channel.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'channel_id' => $this->channelId,
            'row_version' => $this->rowVersion,
            'event_type' => $this->eventType,
        ];
    }
}
