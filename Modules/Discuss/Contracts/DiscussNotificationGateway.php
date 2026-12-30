<?php

namespace Modules\Discuss\Contracts;

/**
 * Receives cross-module notification events in an idempotent, ACL-aware manner.
 */
interface DiscussNotificationGateway
{
    /**
     * @param  array<int, int>  $userIds
     */
    public function publish(
        string $sourceModule,
        string $eventKey,
        array $userIds,
        ?int $channelId,
        string $title,
        ?string $link = null,
        ?int $actorId = null
    ): int;
}
