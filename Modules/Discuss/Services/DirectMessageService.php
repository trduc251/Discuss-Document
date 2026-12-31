<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Discuss\Enums\ChannelKind;
use Modules\Discuss\Enums\ChannelMemberRole;
use Modules\Discuss\Enums\ChannelMemberStatus;
use Modules\Discuss\Enums\ChannelStatus;
use Modules\Discuss\Enums\ChannelVisibility;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\DirectPair;

final class DirectMessageService
{
    public function __construct(
        private readonly ChannelAccessService $access,
        private readonly AuditLogger $audit,
    ) {}

    public function openOrCreate(User $actor, int $targetUserId): Channel
    {
        $actorId = (int) $actor->id;
        if ($targetUserId === $actorId) {
            throw ValidationException::withMessages(['user_id' => 'Không thể tạo cuộc trò chuyện cá nhân với chính mình.']);
        }

        $target = User::query()->find($targetUserId);
        if (! $target || ! $target->can('access Discuss')) {
            throw ValidationException::withMessages(['user_id' => 'Tài khoản được chọn không hợp lệ hoặc chưa có quyền Discuss.']);
        }

        $actorUnit = $this->access->unitKeyFor($actorId);
        $targetUnit = $this->access->unitKeyFor($targetUserId);
        if ($actorUnit !== $targetUnit) {
            throw ValidationException::withMessages(['user_id' => 'Không thể nhắn tin cho người dùng ngoài đơn vị được phép.']);
        }

        $low = min($actorId, $targetUserId);
        $high = max($actorId, $targetUserId);

        $existing = DirectPair::query()
            ->where('user_low_id', $low)
            ->where('user_high_id', $high)
            ->first();

        if ($existing) {
            $channel = Channel::query()->findOrFail($existing->channel_id);
            $this->ensureBothMembersActive($channel, $actorId, $targetUserId);

            return $channel;
        }

        try {
            return DB::transaction(function () use ($actor, $target, $actorId, $targetUserId, $low, $high, $actorUnit): Channel {
                $recheck = DirectPair::query()
                    ->where('user_low_id', $low)
                    ->where('user_high_id', $high)
                    ->lockForUpdate()
                    ->first();
                if ($recheck) {
                    $ch = Channel::query()->findOrFail($recheck->channel_id);
                    $this->ensureBothMembersActive($ch, $actorId, $targetUserId);

                    return $ch;
                }

                $channel = Channel::forceCreate([
                    'slug' => 'dm-'.$low.'-'.$high.'-'.Str::random(6),
                    'name' => Str::limit($actor->name.' · '.$target->name, 160, ''),
                    'purpose' => 'Tin nhắn cá nhân',
                    'kind' => ChannelKind::Direct->value,
                    'visibility' => ChannelVisibility::Private->value,
                    'status' => ChannelStatus::Active->value,
                    'owner_id' => $low,
                    'unit_key' => $actorUnit,
                    'row_version' => 1,
                ]);

                DirectPair::forceCreate([
                    'user_low_id' => $low,
                    'user_high_id' => $high,
                    'channel_id' => (int) $channel->id,
                    'created_at' => now(),
                ]);

                foreach ([$actorId, $targetUserId] as $uid) {
                    $channel->members()->forceCreate([
                        'user_id' => $uid,
                        'role' => ChannelMemberRole::Member->value,
                        'status' => ChannelMemberStatus::Active->value,
                        'joined_at' => now(),
                        'added_by' => $actorId,
                    ]);
                }

                $this->audit->log((int) $channel->id, 'create_direct', [
                    'user_low_id' => $low,
                    'user_high_id' => $high,
                ], actorId: $actorId);

                return $channel;
            });
        } catch (QueryException) {
            // Concurrent creation hit uq_dsc_dm_pair: return the winning channel.
            $winner = DirectPair::query()
                ->where('user_low_id', $low)
                ->where('user_high_id', $high)
                ->firstOrFail();

            return $this->access->requireActiveChannel((int) $winner->channel_id, $actorId);
        }
    }

    public function displayNameFor(Channel $channel, int $viewerId, array $userNames): string
    {
        if (! $channel->isDirect()) {
            return (string) $channel->name;
        }
        $pair = $channel->relationLoaded('directPair')
            ? $channel->directPair
            : DirectPair::query()->where('channel_id', $channel->id)->first();
        if (! $pair) {
            return (string) $channel->name;
        }
        $otherId = (int) $pair->user_low_id === $viewerId ? (int) $pair->user_high_id : (int) $pair->user_low_id;

        return (string) ($userNames[$otherId] ?? $channel->name);
    }

    private function ensureBothMembersActive(Channel $channel, int $userA, int $userB): void
    {
        abort_unless($channel->isDirect() && $this->access->sameUnit($channel, $userA)
            && $this->access->sameUnit($channel, $userB), 404);
        foreach ([$userA, $userB] as $uid) {
            $member = $channel->members()->firstOrNew(['user_id' => $uid]);
            if (! $member->exists || $member->status !== ChannelMemberStatus::Active) {
                $member->forceFill([
                    'role' => ChannelMemberRole::Member->value,
                    'status' => ChannelMemberStatus::Active->value,
                    'joined_at' => now(),
                    'removed_at' => null,
                ])->save();
            }
        }
    }
}
