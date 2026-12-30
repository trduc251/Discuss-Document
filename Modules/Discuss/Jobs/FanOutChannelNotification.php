<?php

namespace Modules\Discuss\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Discuss\Services\NotificationService;

final class FanOutChannelNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 5;

    /**
     * @param  array<int, int>  $recipientIds
     */
    public function __construct(
        public readonly int $channelId,
        public readonly array $recipientIds,
        public readonly string $kind,
        public readonly string $eventKeyPrefix,
        public readonly ?int $messageId = null,
        public readonly ?int $actorId = null,
        public readonly ?string $title = null,
    ) {}

    public function handle(NotificationService $notifications): void
    {
        foreach (array_unique(array_map('intval', $this->recipientIds)) as $uid) {
            $notifications->notify(
                $this->channelId,
                $uid,
                $this->kind,
                $this->messageId,
                "{$this->eventKeyPrefix}:{$uid}",
                $this->actorId,
                $this->title
            );
        }
    }
}
