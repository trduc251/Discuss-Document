<?php

namespace Modules\Discuss\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Signal-only broadcast payload for edits and retractions.
 */
final class MessageUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly int $channelId,
        public readonly int $messageId,
        public readonly int $editVersion,
        public readonly string $status,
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
        return 'message.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'channel_id' => $this->channelId,
            'message_id' => $this->messageId,
            'edit_version' => $this->editVersion,
            'status' => $this->status,
        ];
    }
}
