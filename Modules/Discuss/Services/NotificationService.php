<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Discuss\Contracts\DiscussNotificationGateway;
use Modules\Discuss\Enums\NotificationKind;
use Modules\Discuss\Events\NotificationCreated;
use Modules\Discuss\Jobs\FanOutChannelNotification;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;

final class NotificationService implements DiscussNotificationGateway
{
    public function __construct(private readonly ChannelAccessService $access) {}

    public function isMutedForUser(int $channelId, int $userId): bool
    {
        $row = DB::table('dsc_channel_members')
            ->where('channel_id', $channelId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->first(['muted_at', 'muted_until']);

        if (! $row) {
            return false;
        }
        if ($row->muted_at !== null) {
            return true;
        }
        if ($row->muted_until !== null) {
            return CarbonImmutable::parse($row->muted_until)->isFuture();
        }

        return false;
    }

    public function notify(
        int $channelId,
        int $userId,
        string $kind,
        ?int $messageId = null,
        ?string $eventKey = null,
        ?int $actorId = null,
        ?string $title = null,
        ?string $sourceModule = null,
        ?string $externalLink = null
    ): bool {
        $resolvedActor = $actorId ?? (auth()->id() !== null ? (int) auth()->id() : null);
        if ($resolvedActor !== null && $userId === $resolvedActor && $sourceModule === null) {
            return false;
        }

        $key = $eventKey ?? ($messageId !== null ? "$kind:$messageId:$userId" : (string) Str::uuid());
        $key = Str::limit($key, 100, '');
        $muted = $this->isMutedForUser($channelId, $userId);

        $inserted = DB::table('dsc_notifications')->insertOrIgnore([
            'event_key' => $key,
            'user_id' => $userId,
            'channel_id' => $channelId,
            'message_id' => $messageId,
            'kind' => $kind,
            'actor_id' => $resolvedActor,
            'title' => $title !== null ? Str::limit($title, 160, '') : null,
            'source_module' => $sourceModule !== null ? Str::limit($sourceModule, 40, '') : null,
            'external_link' => $externalLink !== null ? Str::limit($externalLink, 255, '') : null,
            'muted' => $muted,
            'read_at' => null,
            'created_at' => now(),
        ]);

        if ($inserted > 0 && ! $muted) {
            DB::afterCommit(static function () use ($userId, $channelId, $kind): void {
                event(new NotificationCreated($userId, $channelId, $kind));
            });
        }

        return $inserted > 0;
    }

    /**
     * @param  array<int, int>  $recipientIds
     */
    public function notifyMany(
        int $channelId,
        array $recipientIds,
        string $kind,
        string $eventKeyPrefix,
        ?int $messageId = null,
        ?int $actorId = null,
        ?string $title = null
    ): void {
        $unique = array_values(array_unique(array_map('intval', $recipientIds)));
        $threshold = max(1, (int) config('discuss.notifications.fanout_sync_threshold', 25));

        if (count($unique) > $threshold) {
            $resolvedActor = $actorId ?? (auth()->id() !== null ? (int) auth()->id() : null);
            DB::afterCommit(static function () use ($channelId, $unique, $kind, $eventKeyPrefix, $messageId, $resolvedActor, $title): void {
                FanOutChannelNotification::dispatch(
                    $channelId,
                    $unique,
                    $kind,
                    $eventKeyPrefix,
                    $messageId,
                    $resolvedActor,
                    $title
                );
            });

            return;
        }

        foreach ($unique as $uid) {
            $this->notify($channelId, $uid, $kind, $messageId, "$eventKeyPrefix:$uid", $actorId, $title);
        }
    }

    /**
     * Sends deduplicated notifications for mentions, direct reply, and thread participants.
     *
     * @param  array<int, int>  $mentionedUserIds
     */
    public function notifyForMessage(
        Channel $channel,
        Message $message,
        array $mentionedUserIds,
        ?Message $replyTo = null,
        int $actorId = 0
    ): void {
        $notified = [];
        $mentionSet = array_values(array_unique(array_map('intval', $mentionedUserIds)));

        foreach ($mentionSet as $uid) {
            if ($uid === $actorId) {
                continue;
            }
            $this->notify(
                (int) $channel->id,
                $uid,
                NotificationKind::Mention->value,
                (int) $message->id,
                "mention:{$message->id}:{$uid}",
                $actorId
            );
            $notified[$uid] = true;
        }

        if ($replyTo !== null) {
            $parentAuthorId = (int) $replyTo->author_id;
            if ($parentAuthorId !== $actorId
                && ! isset($notified[$parentAuthorId])
                && $this->access->isActiveMember($channel, $parentAuthorId)) {
                $this->notify(
                    (int) $channel->id,
                    $parentAuthorId,
                    NotificationKind::Reply->value,
                    (int) $message->id,
                    "reply:{$message->id}:{$parentAuthorId}",
                    $actorId
                );
                $notified[$parentAuthorId] = true;
            }

            // Other active participants who previously replied in the same thread.
            $threadParticipantIds = DB::table('dsc_messages')
                ->where('channel_id', $channel->id)
                ->where('reply_to_id', $replyTo->id)
                ->where('id', '!=', $message->id)
                ->whereNull('deleted_at')
                ->where('status', '!=', 'retracted')
                ->distinct()
                ->pluck('author_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            foreach ($threadParticipantIds as $pid) {
                if ($pid === $actorId || isset($notified[$pid])) {
                    continue;
                }
                if ($this->access->isActiveMember($channel, $pid)) {
                    $this->notify(
                        (int) $channel->id,
                        $pid,
                        NotificationKind::ThreadReply->value,
                        (int) $message->id,
                        "thread_reply:{$message->id}:{$pid}",
                        $actorId
                    );
                    $notified[$pid] = true;
                }
            }
        }
    }

    /**
     * External module event receiver (idempotent via event_key).
     *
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
    ): int {
        if ($channelId === null) {
            return 0;
        }
        $channel = Channel::query()->find($channelId);
        if (! $channel) {
            return 0;
        }
        $safeLink = $this->sanitizeExternalLink($link);
        $count = 0;
        foreach (array_unique(array_map('intval', $userIds)) as $uid) {
            if (! $this->access->isActiveMember($channel, $uid)) {
                continue;
            }
            $userKey = "ext:{$sourceModule}:{$eventKey}:{$uid}";
            $created = $this->notify(
                $channelId,
                $uid,
                NotificationKind::External->value,
                null,
                $userKey,
                $actorId,
                $title,
                $sourceModule,
                $safeLink
            );
            if ($created) {
                $count++;
            }
        }

        return $count;
    }

    public function setMute(Channel $channel, User $actor, string $mode, ?string $mutedUntil = null): array
    {
        $member = $this->access->activeMember($channel, (int) $actor->id, true);
        abort_if(! $member, 404);

        $newMutedAt = null;
        $newMutedUntil = null;

        switch ($mode) {
            case 'forever':
            case '1':
            case 'on':
                $newMutedAt = now();
                break;
            case '1h':
                $newMutedUntil = now()->addHour();
                break;
            case '8h':
                $newMutedUntil = now()->addHours(8);
                break;
            case '24h':
                $newMutedUntil = now()->addDay();
                break;
            case 'until':
                if ($mutedUntil !== null && trim($mutedUntil) !== '') {
                    $parsed = CarbonImmutable::parse($mutedUntil);
                    if ($parsed->isFuture()) {
                        $newMutedUntil = $parsed;
                    }
                }
                break;
            case 'off':
            case '0':
            default:
                break;
        }

        $member->forceFill([
            'muted_at' => $newMutedAt,
            'muted_until' => $newMutedUntil,
        ])->save();

        return [
            'muted' => $member->isMutedNow(),
            'muted_at' => $newMutedAt?->toIso8601String(),
            'muted_until' => $newMutedUntil?->toIso8601String(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForUser(int $userId, int $limit = 50): array
    {
        $activeChannels = $this->access->joinedChannelsQuery($userId)->get()->keyBy('id');
        $activeChannelIds = $activeChannels->keys()->map(fn ($id) => (int) $id)->all();

        $raw = DB::table('dsc_notifications')
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->limit(max(1, min(100, $limit)))
            ->get();

        $msgIds = $raw
            ->filter(fn ($n) => $n->message_id !== null && in_array((int) $n->channel_id, $activeChannelIds, true))
            ->pluck('message_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $accessibleMessages = ($msgIds && $activeChannelIds)
            ? DB::table('dsc_messages')
                ->whereIn('id', $msgIds)
                ->whereIn('channel_id', $activeChannelIds)
                ->whereNull('deleted_at')
                ->get(['id', 'channel_id', 'body', 'status', 'reply_to_id'])
                ->keyBy('id')
            : collect();

        $actorIds = $raw->pluck('actor_id')->filter()->unique()->values()->all();
        $actorNames = $actorIds
            ? User::whereIn('id', $actorIds)->pluck('name', 'id')
            : collect();

        return $raw->map(function ($ntf) use ($activeChannels, $accessibleMessages, $actorNames) {
            $chId = (int) $ntf->channel_id;
            $ch = $activeChannels->get($chId);
            if (! $ch) {
                return [
                    'id' => (int) $ntf->id,
                    'kind' => (string) $ntf->kind,
                    'actor_name' => null,
                    'title' => null,
                    'source_module' => $ntf->source_module,
                    'created_at' => (string) $ntf->created_at,
                    'muted' => (bool) $ntf->muted,
                    'read_at' => $ntf->read_at,
                    'has_access' => false,
                    'channel_label' => 'Kênh không còn quyền truy cập',
                    'snippet' => null,
                    'link' => null,
                ];
            }

            $snippet = null;
            $link = '?channel='.$chId;
            if ($ntf->message_id !== null) {
                $msg = $accessibleMessages->get((int) $ntf->message_id);
                if ($msg && (int) $msg->channel_id === $chId) {
                    $snippet = $msg->status === 'retracted'
                        ? 'Tin nhắn đã được thu hồi'
                        : Str::limit((string) $msg->body, 140);
                    $link .= '&around='.(int) $msg->id.'#m'.(int) $msg->id;
                }
            } elseif ($ntf->external_link) {
                $link = (string) $ntf->external_link;
            }

            return [
                'id' => (int) $ntf->id,
                'kind' => (string) $ntf->kind,
                'actor_name' => $ntf->actor_id ? ($actorNames[(int) $ntf->actor_id] ?? null) : null,
                'title' => $ntf->title,
                'source_module' => $ntf->source_module,
                'created_at' => (string) $ntf->created_at,
                'muted' => (bool) $ntf->muted,
                'read_at' => $ntf->read_at,
                'has_access' => true,
                'channel_label' => ($ch->isDirect() ? '@ ' : '# ').$ch->name,
                'snippet' => $snippet ?? $ntf->title,
                'link' => $link,
            ];
        })->all();
    }

    public function markRead(int $userId, int $notificationId): void
    {
        $row = DB::table('dsc_notifications')
            ->where('id', $notificationId)
            ->where('user_id', $userId)
            ->first(['id', 'read_at']);
        abort_if(! $row, 404);

        if ($row->read_at === null) {
            DB::table('dsc_notifications')
                ->where('id', $notificationId)
                ->where('user_id', $userId)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }
    }

    public function markAllRead(int $userId): int
    {
        return DB::table('dsc_notifications')
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function unreadTotalForUser(int $userId, array $joinedChannelIds): int
    {
        if ($joinedChannelIds === []) {
            return 0;
        }

        return (int) DB::table('dsc_notifications')
            ->where('user_id', $userId)
            ->whereIn('channel_id', $joinedChannelIds)
            ->whereNull('read_at')
            ->where('muted', false)
            ->count();
    }

    private function sanitizeExternalLink(?string $link): ?string
    {
        if ($link === null || trim($link) === '') {
            return null;
        }
        $trimmed = trim($link);
        // Only allow internal relative paths starting with a single slash.
        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return Str::limit($trimmed, 255, '');
        }

        return null;
    }
}
