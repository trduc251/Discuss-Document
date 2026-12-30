<?php

namespace Modules\Discuss\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Discuss\Enums\ChannelMemberStatus;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;

final class MentionService
{
    /**
     * Parses canonical <@userId> tokens from message body, ignoring duplicates.
     *
     * @return array<int, int>
     */
    public function parseUserIdsFromBody(string $body): array
    {
        if (! preg_match_all('/<@(\d+)>/', $body, $matches)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $matches[1])));
    }

    /**
     * Validates that every mentioned user is an active member of the channel.
     *
     * @param  array<int, int>  $extraMentionIds
     * @return array<int, int>
     */
    public function resolveAndValidate(Channel $channel, string $body, array $extraMentionIds = []): array
    {
        $parsed = $this->parseUserIdsFromBody($body);
        $extra = array_map('intval', array_filter($extraMentionIds, fn ($id) => (int) $id > 0));
        $ids = array_values(array_unique(array_merge($parsed, $extra)));

        if ($ids === []) {
            return [];
        }

        $activeIds = DB::table('dsc_channel_members')
            ->where('channel_id', $channel->id)
            ->where('status', ChannelMemberStatus::Active->value)
            ->whereIn('user_id', $ids)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $invalid = array_values(array_diff($ids, $activeIds));
        if ($invalid !== []) {
            throw ValidationException::withMessages([
                'mentions' => 'Không thể đề cập người không phải là thành viên đang hoạt động của kênh.',
            ]);
        }

        return $ids;
    }

    /**
     * Inserts mentions for a newly created message.
     *
     * @param  array<int, int>  $userIds
     */
    public function storeForMessage(Message $message, array $userIds): void
    {
        $now = now();
        foreach (array_unique(array_map('intval', $userIds)) as $uid) {
            DB::table('dsc_message_mentions')->insertOrIgnore([
                'message_id' => (int) $message->id,
                'user_id' => $uid,
                'created_at' => $now,
            ]);
        }
    }

    /**
     * Syncs mentions on message edit and returns newly added user IDs.
     *
     * @param  array<int, int>  $newUserIds
     * @return array<int, int>
     */
    public function syncOnEdit(Message $message, array $newUserIds): array
    {
        $existing = DB::table('dsc_message_mentions')
            ->where('message_id', $message->id)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $normalized = array_values(array_unique(array_map('intval', $newUserIds)));
        $toAdd = array_values(array_diff($normalized, $existing));
        $toRemove = array_values(array_diff($existing, $normalized));

        if ($toRemove !== []) {
            DB::table('dsc_message_mentions')
                ->where('message_id', $message->id)
                ->whereIn('user_id', $toRemove)
                ->delete();
        }

        if ($toAdd !== []) {
            $this->storeForMessage($message, $toAdd);
        }

        return $toAdd;
    }

    public function clearForMessage(Message $message): void
    {
        DB::table('dsc_message_mentions')
            ->where('message_id', $message->id)
            ->delete();
    }
}
