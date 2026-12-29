<?php

namespace Modules\Discuss\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Discuss\Enums\ChannelMemberRole;
use Modules\Discuss\Enums\ChannelMemberStatus;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\ChannelMember;
use Modules\Discuss\Models\MessageAttachment;

final class ChannelAccessService
{
    public function joinedChannelsQuery(int $userId): Builder
    {
        return Channel::whereHas(
            'members',
            fn (Builder $q) => $q->where('user_id', $userId)->where('status', ChannelMemberStatus::Active->value)
        );
    }

    public function activeMember(Channel $channel, int $userId, bool $lock = false): ?ChannelMember
    {
        $query = ChannelMember::where('channel_id', $channel->id)
            ->where('user_id', $userId)
            ->where('status', ChannelMemberStatus::Active->value);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function isActiveMember(Channel $channel, int $userId): bool
    {
        return $this->activeMember($channel, $userId) !== null;
    }

    public function isOwner(Channel $channel, int $userId): bool
    {
        return (int) $channel->owner_id === $userId;
    }

    public function roleOf(Channel $channel, int $userId): ?ChannelMemberRole
    {
        $member = $this->activeMember($channel, $userId);
        if (! $member) {
            return null;
        }

        if ($this->isOwner($channel, $userId)) {
            return ChannelMemberRole::Owner;
        }

        return $member->role;
    }

    public function isModerator(Channel $channel, int $userId): bool
    {
        return $this->roleOf($channel, $userId) === ChannelMemberRole::Moderator;
    }

    public function canUpdateChannel(Channel $channel, int $userId): bool
    {
        return $this->isOwner($channel, $userId) && $this->isActiveMember($channel, $userId);
    }

    public function canArchive(Channel $channel, int $userId): bool
    {
        return $this->isOwner($channel, $userId) && $this->isActiveMember($channel, $userId);
    }

    public function canManageRoles(Channel $channel, int $userId): bool
    {
        return $this->isOwner($channel, $userId) && $this->isActiveMember($channel, $userId);
    }

    public function canViewAudit(Channel $channel, int $userId): bool
    {
        return $this->isOwner($channel, $userId) && $this->isActiveMember($channel, $userId);
    }

    public function canInviteMembers(Channel $channel, int $userId): bool
    {
        $role = $this->roleOf($channel, $userId);

        return $role === ChannelMemberRole::Owner || $role === ChannelMemberRole::Moderator;
    }

    public function canRemoveMember(Channel $channel, int $actorId, ChannelMember $target): bool
    {
        $actorRole = $this->roleOf($channel, $actorId);
        if ($actorRole === null) {
            return false;
        }
        if ((int) $target->channel_id !== (int) $channel->id) {
            return false;
        }
        if ($target->status !== ChannelMemberStatus::Active) {
            return false;
        }
        if ($this->isOwner($channel, (int) $target->user_id)) {
            return false;
        }
        if ($actorRole === ChannelMemberRole::Owner) {
            return true;
        }
        if ($actorRole === ChannelMemberRole::Moderator) {
            return $target->role === ChannelMemberRole::Member;
        }

        return false;
    }

    public function canChangeMemberRole(Channel $channel, int $actorId, ChannelMember $target): bool
    {
        if (! $this->canManageRoles($channel, $actorId)) {
            return false;
        }
        if ((int) $target->channel_id !== (int) $channel->id) {
            return false;
        }
        if ($target->status !== ChannelMemberStatus::Active) {
            return false;
        }

        return ! $this->isOwner($channel, (int) $target->user_id)
            && $target->role !== ChannelMemberRole::Owner;
    }

    public function canManageAttachment(Channel $channel, MessageAttachment $attachment, int $userId): bool
    {
        if ((int) $attachment->channel_id !== (int) $channel->id) {
            return false;
        }
        $role = $this->roleOf($channel, $userId);
        if ($role === null) {
            return false;
        }

        return $role === ChannelMemberRole::Owner
            || $role === ChannelMemberRole::Moderator
            || (int) $attachment->uploaded_by === $userId;
    }

    public function requireActiveChannel(int $channelId, int $userId, bool $lock = false, bool $allowArchived = false): Channel
    {
        $query = $this->joinedChannelsQuery($userId);
        if ($lock) {
            $query->lockForUpdate();
        }
        $channel = $query->findOrFail($channelId);
        abort_if(! $allowArchived && $channel->archived_at !== null, 409, 'Kênh đã lưu trữ');

        return $channel;
    }
}
