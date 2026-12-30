<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Discuss\Enums\MessageStatus;
use Modules\Discuss\Models\Message;

final class SearchService
{
    public function __construct(private readonly ChannelAccessService $access) {}

    /**
     * Searches strictly within channels where the user is an active member.
     * Uses portable LOWER(body) LIKE ? ESCAPE '!' compatible across MySQL/PgSQL/SQL Server/SQLite.
     */
    public function search(int $viewerId, array $filters, int $perPage = 20): array
    {
        $joinedIds = $this->access->joinedChannelsQuery($viewerId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($joinedIds === []) {
            return [
                'results' => [],
                'current_page' => 1,
                'next_page_url' => null,
                'prev_page_url' => null,
                'has_more' => false,
            ];
        }

        $scope = ($filters['scope'] ?? 'all') === 'channel' ? 'channel' : 'all';
        $channelId = isset($filters['channel_id']) && $filters['channel_id'] !== '' ? (int) $filters['channel_id'] : null;

        if ($scope === 'channel' || $channelId !== null) {
            if ($channelId === null || ! in_array($channelId, $joinedIds, true)) {
                return [
                    'results' => [],
                    'current_page' => 1,
                    'next_page_url' => null,
                    'prev_page_url' => null,
                    'has_more' => false,
                ];
            }
            $allowedChannelIds = [$channelId];
        } else {
            $allowedChannelIds = $joinedIds;
        }

        $keyword = isset($filters['q']) ? trim((string) $filters['q']) : '';
        $authorId = isset($filters['author_id']) && $filters['author_id'] !== '' ? (int) $filters['author_id'] : null;
        $from = isset($filters['from']) && $filters['from'] !== '' ? (string) $filters['from'] : null;
        $to = isset($filters['to']) && $filters['to'] !== '' ? (string) $filters['to'] : null;
        $hasFile = array_key_exists('has_attachments', $filters) && $filters['has_attachments'] !== null && $filters['has_attachments'] !== '';
        $hasFileBool = $hasFile ? filter_var($filters['has_attachments'], FILTER_VALIDATE_BOOLEAN) : null;

        $query = Message::query()
            ->with(['channel', 'attachments'])
            ->whereIn('channel_id', $allowedChannelIds)
            ->where('status', '!=', MessageStatus::Retracted->value)
            ->when($keyword !== '', function ($q) use ($keyword) {
                $escaped = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($keyword)).'%';
                $q->whereRaw("LOWER(body) LIKE ? ESCAPE '!'", [$escaped]);
            })
            ->when($authorId !== null, fn ($q) => $q->where('author_id', $authorId))
            ->when($from !== null, fn ($q) => $q->whereDate('sent_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->whereDate('sent_at', '<=', $to))
            ->when($hasFileBool !== null, fn ($q) => $q->where('has_attachments', $hasFileBool))
            ->orderByDesc('id');

        $paginator = $query->simplePaginate(max(1, min(50, $perPage)))->withQueryString();
        $items = $paginator->getCollection();

        $activeByChannel = DB::table('dsc_channel_members')
            ->whereIn('channel_id', $allowedChannelIds)
            ->where('status', 'active')
            ->get(['channel_id', 'user_id'])
            ->groupBy('channel_id')
            ->map(fn ($group) => $group->pluck('user_id')->map(fn ($id) => (int) $id)->all());

        $authorIds = $items->pluck('author_id')->unique()->values()->all();
        $userNames = $authorIds !== []
            ? User::query()->whereIn('id', $authorIds)->pluck('name', 'id')->all()
            : [];

        $results = $items->map(function (Message $m) use ($activeByChannel, $userNames, $keyword) {
            $chId = (int) $m->channel_id;
            $activeList = $activeByChannel->get($chId, []);
            $authorName = in_array((int) $m->author_id, $activeList, true)
                ? (string) ($userNames[$m->author_id] ?? 'Cựu thành viên')
                : 'Cựu thành viên';
            $body = (string) $m->body;

            return [
                'id' => (int) $m->id,
                'channel_id' => $chId,
                'channel_name' => (string) ($m->channel?->name ?? ''),
                'channel_archived' => $m->channel?->archived_at !== null,
                'author_id' => (int) $m->author_id,
                'author_name' => $authorName,
                'body' => $body,
                'segments' => $this->highlightSegments($body, $keyword),
                'has_attachments' => (bool) $m->has_attachments,
                'attachment_count' => $m->attachments->count(),
                'sent_at' => $m->sent_at?->toIso8601String(),
                'jump_url' => "?channel={$chId}&around={$m->id}#m{$m->id}",
            ];
        })->values()->all();

        return [
            'results' => $results,
            'current_page' => $paginator->currentPage(),
            'next_page_url' => $paginator->nextPageUrl(),
            'prev_page_url' => $paginator->previousPageUrl(),
            'has_more' => $paginator->hasMorePages(),
        ];
    }

    /**
     * Splits text into safe {text, match} segments for XSS-free client highlighting.
     *
     * @return array<int, array{text: string, match: bool}>
     */
    public function highlightSegments(string $body, string $keyword): array
    {
        if ($keyword === '') {
            return [['text' => $body, 'match' => false]];
        }

        $pattern = '/('.preg_quote($keyword, '/').')/iu';
        $parts = preg_split($pattern, $body, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (! is_array($parts)) {
            return [['text' => $body, 'match' => false]];
        }

        $lowerKw = mb_strtolower($keyword);

        return array_map(
            fn (string $part) => ['text' => $part, 'match' => mb_strtolower($part) === $lowerKw],
            $parts
        );
    }
}
