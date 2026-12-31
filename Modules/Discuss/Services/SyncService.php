<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Discuss\Enums\ChannelKind;
use Modules\Discuss\Enums\ChannelMemberStatus;
use Modules\Discuss\Enums\MessageStatus;
use Modules\Discuss\Models\Channel;

final class SyncService
{
    public function __construct(
        private readonly ChannelAccessService $access,
        private readonly MessageService $messages,
        private readonly DirectMessageService $directs,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Sidebar state: grouped channels + unread counts in constant queries (no N+1).
     */
    public function state(int $userId): array
    {
        $this->touchPresence($userId);
        $channels = $this->access->joinedChannelsQuery($userId)
            ->with('directPair')
            ->orderByDesc('updated_at')
            ->get();

        $channelIds = $channels->pluck('id')->map(fn ($id) => (int) $id)->all();

        $memberships = $channelIds !== []
            ? DB::table('dsc_channel_members')
                ->where('user_id', $userId)
                ->where('status', ChannelMemberStatus::Active->value)
                ->whereIn('channel_id', $channelIds)
                ->get(['channel_id', 'last_read_message_id', 'muted_at', 'muted_until'])
                ->keyBy('channel_id')
            : collect();

        $unreadNotifications = $channelIds !== []
            ? DB::table('dsc_notifications')
                ->where('user_id', $userId)
                ->whereIn('channel_id', $channelIds)
                ->whereNull('read_at')
                ->where('muted', false)
                ->groupBy('channel_id')
                ->selectRaw('channel_id, COUNT(*) as total')
                ->pluck('total', 'channel_id')
            : collect();

        // Compute unread message counts per channel using last_read_message_id (single query).
        $unreadMessages = [];
        if ($channelIds !== []) {
            $rows = DB::table('dsc_messages as m')
                ->join('dsc_channel_members as cm', function ($join) use ($userId) {
                    $join->on('cm.channel_id', '=', 'm.channel_id')
                        ->where('cm.user_id', '=', $userId)
                        ->where('cm.status', '=', ChannelMemberStatus::Active->value);
                })
                ->whereIn('m.channel_id', $channelIds)
                ->whereNull('m.deleted_at')
                ->where('m.author_id', '!=', $userId)
                ->where('m.status', '!=', MessageStatus::Retracted->value)
                ->whereRaw('(cm.last_read_message_id IS NULL OR m.id > cm.last_read_message_id)')
                ->groupBy('m.channel_id')
                ->selectRaw('m.channel_id, COUNT(*) as total')
                ->pluck('total', 'm.channel_id');
            foreach ($rows as $cid => $cnt) {
                $unreadMessages[(int) $cid] = (int) $cnt;
            }
        }

        // Resolve peer names for DM channels in one query.
        $dmPeerIds = [];
        $dmPeerMap = [];
        foreach ($channels as $c) {
            if ($c->isDirect() && $c->directPair) {
                $pid = (int) ($c->directPair->user_low_id === $userId ? $c->directPair->user_high_id : $c->directPair->user_low_id);
                $dmPeerIds[] = $pid;
                $dmPeerMap[(int) $c->id] = $pid;
            }
        }
        $peerNames = $dmPeerIds !== []
            ? User::query()->whereIn('id', array_unique($dmPeerIds))->pluck('name', 'id')->all()
            : [];
        $onlinePeers = $this->onlineUserIds(array_values(array_unique($dmPeerIds)));

        $grouped = ['public' => [], 'private' => [], 'direct' => []];
        foreach ($channels as $c) {
            $cid = (int) $c->id;
            $mem = $memberships->get($cid);
            $muted = $mem && ($mem->muted_at !== null || ($mem->muted_until !== null && CarbonImmutable::parse($mem->muted_until)->isFuture()));

            $entry = [
                'id' => $cid,
                'name' => $this->directs->displayNameFor($c, $userId, $peerNames),
                'kind' => $c->kind->value,
                'visibility' => $c->visibility->value,
                'archived' => $c->archived_at !== null,
                'muted' => $muted,
                'row_version' => (int) $c->row_version,
                'unread_notifications' => (int) ($unreadNotifications[$cid] ?? 0),
                'unread_messages' => (int) ($unreadMessages[$cid] ?? 0),
                'has_avatar' => $c->avatar_path !== null,
                'avatar_url' => $c->avatar_path ? route('modules.discuss.channels.avatar', ['id' => $cid]) : null,
                'peer_user_id' => $dmPeerMap[$cid] ?? null,
                'peer_online' => isset($dmPeerMap[$cid]) ? in_array($dmPeerMap[$cid], $onlinePeers, true) : null,
            ];

            if ($c->kind === ChannelKind::Direct) {
                $grouped['direct'][] = $entry;
            } elseif ($c->isPublic()) {
                $grouped['public'][] = $entry;
            } else {
                $grouped['private'][] = $entry;
            }
        }

        return [
            'channels' => $grouped,
            'unread_notifications_total' => (int) $unreadNotifications->sum(),
            'server_time' => now()->toIso8601String(),
        ];
    }

    /**
     * Paginated message history with before / after / around cursor support.
     */
    public function messages(
        Channel $channel,
        int $viewerId,
        ?int $before = null,
        ?int $after = null,
        ?int $around = null,
        int $limit = 40
    ): array {
        $locked = $this->access->requireActiveChannel((int) $channel->id, $viewerId, false, true);
        $this->touchPresence($viewerId, (int) $locked->id);
        $size = max(1, min(100, $limit));
        $hasMoreBefore = false;
        $hasMoreAfter = false;

        if ($around !== null && $around > 0) {
            $locked->messages()->findOrFail($around);
            $half = intdiv($size + 1, 2);
            $remaining = $size - $half;
            $older = $locked->messages()->with(['attachments', 'replyTo'])
                ->where('id', '<=', $around)->orderByDesc('id')->limit($half + 1)->get();
            $hasMoreBefore = $older->count() > $half;
            $older = $older->take($half)->reverse()->values();

            $newer = $locked->messages()->with(['attachments', 'replyTo'])
                ->where('id', '>', $around)->orderBy('id')->limit($remaining + 1)->get();
            $hasMoreAfter = $newer->count() > $remaining;
            $newer = $newer->take($remaining)->values();

            $rows = $older->concat($newer)->values();
        } elseif ($before !== null && $before > 0) {
            $fetched = $locked->messages()->with(['attachments', 'replyTo'])
                ->where('id', '<', $before)->orderByDesc('id')->limit($size + 1)->get();
            $hasMoreBefore = $fetched->count() > $size;
            $rows = $fetched->take($size)->reverse()->values();
            $hasMoreAfter = true;
        } elseif ($after !== null && $after > 0) {
            $fetched = $locked->messages()->with(['attachments', 'replyTo'])
                ->where('id', '>', $after)->orderBy('id')->limit($size + 1)->get();
            $hasMoreAfter = $fetched->count() > $size;
            $rows = $fetched->take($size)->values();
            $hasMoreBefore = true;
        } else {
            $fetched = $locked->messages()->with(['attachments', 'replyTo'])
                ->orderByDesc('id')->limit($size + 1)->get();
            $hasMoreBefore = $fetched->count() > $size;
            $rows = $fetched->take($size)->reverse()->values();
        }

        return [
            'channel_id' => (int) $locked->id,
            'messages' => $this->messages->formatCollection($locked, $rows, $viewerId),
            'has_more_before' => $hasMoreBefore,
            'has_more_after' => $hasMoreAfter,
        ];
    }

    private function revisions(int $channelId)
    {
        return DB::table('dsc_message_revisions as r')
            ->join('dsc_messages as m', 'm.id', '=', 'r.message_id')
            ->where('m.channel_id', $channelId)
            ->whereNull('m.deleted_at');
    }

    public function revisionCursor(int $channelId): int
    {
        return (int) $this->revisions($channelId)->max('r.id');
    }

    /**
     * Incremental real-time sync payload (signal-then-fetch safe, returns 404 if removed).
     */
    public function sync(
        Channel $channel,
        int $viewerId,
        int $afterId = 0,
        ?string $sinceIso = null,
        ?int $sinceVersion = null,
        ?int $revisionCursor = null
    ): array {
        $locked = $this->access->requireActiveChannel((int) $channel->id, $viewerId, false, true);
        $this->touchPresence($viewerId, (int) $locked->id);

        $started = now()->toIso8601String();
        $newRows = $locked->messages()->with(['attachments', 'replyTo'])
            ->where('id', '>', $afterId)
            ->orderBy('id', $afterId > 0 || $revisionCursor !== null ? 'asc' : 'desc')
            ->limit(51)->get();
        $moreMessages = $newRows->count() > 50 && ($afterId > 0 || $revisionCursor !== null);
        $newRows = $newRows->take(50)->sortBy('id')->values();

        $moreRevisions = false;
        $updatedRows = collect();
        if ($revisionCursor !== null) {
            // Second-precision timestamps cannot paginate multiple edits in the same second.
            $changes = $this->revisions((int) $locked->id)->where('r.id', '>', $revisionCursor)
                ->orderBy('r.id')->limit(51)->get(['r.id', 'r.message_id']);
            $moreRevisions = $changes->count() > 50;
            $changes = $changes->take(50);
            $revisionCursor = (int) ($changes->last()->id ?? $revisionCursor);
            $changedIds = $changes->pluck('message_id')->merge($newRows->pluck('reply_to_id'))->filter()->unique();
            if ($changedIds->isNotEmpty()) {
                $updatedRows = $locked->messages()->with(['attachments', 'replyTo'])
                    ->where('id', '<=', $afterId)->whereIn('id', $changedIds)->orderBy('id')->get();
            }
        } elseif ($sinceIso !== null && trim($sinceIso) !== '') {
            $sinceDt = CarbonImmutable::parse($sinceIso)->setTimezone(config('app.timezone'));
            $updatedRows = $locked->messages()->with(['attachments', 'replyTo'])
                ->where('id', '<=', $afterId > 0 ? $afterId : PHP_INT_MAX)
                ->where('updated_at', '>=', $sinceDt)->orderBy('updated_at')->orderBy('id')->limit(50)->get();
        }
        // Also pick up reaction/pin metadata updates even when revision_cursor mode is active.
        if ($revisionCursor !== null && $sinceIso !== null && trim($sinceIso) !== '') {
            $sinceDt = CarbonImmutable::parse($sinceIso)->setTimezone(config('app.timezone'))->subSecond();
            $metaUpdated = $locked->messages()->with(['attachments', 'replyTo'])
                ->where('id', '<=', $afterId > 0 ? $afterId : PHP_INT_MAX)
                ->where('updated_at', '>=', $sinceDt)
                ->orderBy('updated_at')->orderBy('id')->limit(50)->get();
            if ($metaUpdated->isNotEmpty()) {
                $updatedRows = $updatedRows->concat($metaUpdated)->unique('id')->sortBy('id')->values();
            }
        }

        $retractedIds = $revisionCursor === null ? $locked->messages()
            ->where('status', MessageStatus::Retracted->value)
            ->orderByDesc('id')
            ->limit(50)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all() : $updatedRows->concat($newRows)
                ->filter(fn ($m) => $m->status === MessageStatus::Retracted)->pluck('id')->values()->all();

        $joinedIds = $this->access->joinedChannelsQuery($viewerId)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $unreadTotal = $this->notifications->unreadTotalForUser($viewerId, $joinedIds);
        $channelUnread = $this->notifications->unreadTotalForUser($viewerId, [(int) $locked->id]);
        $memberIds = DB::table('dsc_channel_members')
            ->where('channel_id', $locked->id)
            ->where('status', ChannelMemberStatus::Active->value)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $pinnedCount = (int) $locked->messages()
            ->whereNotNull('pinned_at')
            ->where('status', '!=', MessageStatus::Retracted->value)
            ->count();

        return [
            'channel' => [
                'id' => (int) $locked->id,
                'name' => (string) $locked->name,
                'visibility' => $locked->visibility->value,
                'row_version' => (int) $locked->row_version,
                'archived' => $locked->archived_at !== null,
                'pinned_count' => $pinnedCount,
            ],
            'channel_changed' => $sinceVersion !== null && (int) $locked->row_version !== $sinceVersion,
            'unread_total' => $unreadTotal,
            'channel_unread' => $channelUnread,
            'online_user_ids' => $this->onlineUserIds($memberIds),
            'messages' => $this->messages->formatCollection($locked, $newRows, $viewerId),
            'updated_messages' => $this->messages->formatCollection($locked, $updatedRows, $viewerId),
            'retracted_ids' => $retractedIds,
            'typing_users' => $this->getTypingUsers((int) $locked->id, $viewerId),
            'server_time' => $started,
            'revision_cursor' => $revisionCursor,
            'has_more' => $moreMessages || $moreRevisions,
        ];
    }

    public function touchPresence(int $userId, ?int $channelId = null): void
    {
        if ($userId <= 0) {
            return;
        }
        $now = now();
        Cache::put("discuss:presence:{$userId}", $now->timestamp, 45);
        // Throttle DB heartbeat writes (once per 15s per user) to avoid SQLite write contention.
        if (Cache::add("discuss:presence_db:{$userId}", 1, 15)) {
            $query = DB::table('dsc_channel_members')
                ->where('user_id', $userId)
                ->where('status', ChannelMemberStatus::Active->value);
            if ($channelId !== null) {
                $query->where('channel_id', $channelId);
            }
            $query->update(['last_seen_at' => $now]);
        }
    }

    public function isUserOnline(int $userId): bool
    {
        $ts = Cache::get("discuss:presence:{$userId}");

        return is_numeric($ts) && (time() - (int) $ts) <= 45;
    }

    /**
     * @param  array<int, int>  $userIds
     * @return array<int, int>
     */
    public function onlineUserIds(array $userIds): array
    {
        $online = [];
        foreach (array_unique($userIds) as $uid) {
            $id = (int) $uid;
            if ($id > 0 && $this->isUserOnline($id)) {
                $online[] = $id;
            }
        }

        return $online;
    }

    public function markTyping(Channel $channel, User $actor): void
    {
        $actorId = (int) $actor->id;
        $this->touchPresence($actorId, (int) $channel->id);
        $locked = $this->access->requireActiveChannel((int) $channel->id, $actorId, false, false);
        $ttl = max(3, (int) config('discuss.typing.ttl_seconds', 6));
        $key = $this->typingCacheKey((int) $locked->id);
        $current = Cache::get($key, []);
        if (! is_array($current)) {
            $current = [];
        }
        $nowTs = time();
        $fresh = [];
        foreach ($current as $uid => $info) {
            if (is_array($info) && ($info['expires_at'] ?? 0) > $nowTs) {
                $fresh[(int) $uid] = $info;
            }
        }
        $fresh[$actorId] = [
            'user_id' => $actorId,
            'name' => (string) $actor->name,
            'expires_at' => $nowTs + $ttl,
        ];
        Cache::put($key, $fresh, now()->addSeconds($ttl + 2));
    }

    /**
     * @return array<int, array{user_id: int, name: string}>
     */
    public function getTypingUsers(int $channelId, int $excludeUserId): array
    {
        $current = Cache::get($this->typingCacheKey($channelId), []);
        if (! is_array($current)) {
            return [];
        }
        $nowTs = time();
        $active = [];
        foreach ($current as $uid => $info) {
            $id = (int) $uid;
            if ($id !== $excludeUserId && is_array($info) && ($info['expires_at'] ?? 0) > $nowTs) {
                $active[] = [
                    'user_id' => $id,
                    'name' => (string) ($info['name'] ?? '#'.$id),
                ];
            }
        }

        return $active;
    }

    public function markRead(Channel $channel, int $userId, ?int $lastMessageId = null): int
    {
        return DB::transaction(function () use ($channel, $userId, $lastMessageId): int {
            $locked = $this->access->requireActiveChannel((int) $channel->id, $userId, true, true);
            $member = $this->access->activeMember($locked, $userId, true);
            abort_unless($member, 404);
            $target = $lastMessageId !== null
                ? (int) $locked->messages()->findOrFail($lastMessageId)->id
                : (int) $locked->messages()->max('id');
            $current = (int) $member->last_read_message_id;
            if ($target > $current) {
                $member->forceFill(['last_read_message_id' => $target])->save();
            }
            DB::table('dsc_notifications')
                ->where(['channel_id' => $locked->id, 'user_id' => $userId])
                ->when($lastMessageId !== null, fn ($q) => $q->where('message_id', '<=', $target))
                ->whereNull('read_at')->update(['read_at' => now()]);

            return max($current, $target);
        });
    }

    private function typingCacheKey(int $channelId): string
    {
        return "discuss:typing:{$channelId}";
    }
}
