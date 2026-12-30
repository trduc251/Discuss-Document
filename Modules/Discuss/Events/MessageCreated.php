<?php

namespace Modules\Discuss\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Signal-only broadcast payload: clients fetch message content via ACL-checked HTTP sync.
 */
final class MessageCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly int $channelId,
        public readonly int $messageId,
        public readonly ?int $replyToId = null,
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
        return 'message.created';
    }

    public function broadcastWith(): array
    {
        return [
            'channel_id' => $this->channelId,
            'message_id' => $this->messageId,
            'reply_to_id' => $this->replyToId,
        ];
    }
}
