<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Discuss\Enums\MessageStatus;
use Modules\Discuss\Models\Message;

final class SearchService
{
    public function __construct(private readonly ChannelAccessService $access) {}

    public function applyFilters(Builder $query, array $filters): Builder
    {
        $keyword = trim((string) ($filters['q'] ?? ''));
        if ($keyword !== '') {
            $escaped = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($keyword)).'%';
            // SQLite's built-in LOWER only folds ASCII.
            $lower = 'LOWER';
            if ($query->getConnection()->getDriverName() === 'sqlite') {
                $query->getConnection()->getReadPdo()->sqliteCreateFunction('dsc_lower', fn ($s) => mb_strtolower((string) $s), 1);
                $lower = 'dsc_lower';
            }
            $query->whereRaw("{$lower}(body) LIKE ? ESCAPE '!'", [$escaped]);
        }
        if (! empty($filters['author_id'])) {
            $query->where('author_id', (int) $filters['author_id']);
        }
        if (! empty($filters['from'])) {
            $query->where('sent_at', '>=', $filters['from'].' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $query->where('sent_at', '<', \Carbon\CarbonImmutable::parse($filters['to'])->addDay()->startOfDay());
        }
        if (isset($filters['has_attachments']) && $filters['has_attachments'] !== '') {
            $query->where('has_attachments', filter_var($filters['has_attachments'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query;
    }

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
        $query = $this->applyFilters(Message::query(), $filters)
            ->with(['channel', 'attachments'])
            ->whereIn('channel_id', $allowedChannelIds)
            ->where('status', '!=', MessageStatus::Retracted->value)
            ->orderByDesc('id');

        $paginator = $query->simplePaginate(max(1, min(50, $perPage)))->withQueryString();
        $items = $paginator->getCollection();

        $activeByChannel = DB::table('dsc_channel_members')
            ->whereIn('channel_id', $items->pluck('channel_id')->unique())
            ->whereIn('user_id', $items->pluck('author_id')->unique())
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
