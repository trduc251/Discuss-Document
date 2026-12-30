<?php

namespace Modules\Discuss\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Discuss\Contracts\DiscussUnitResolver;
use Modules\Discuss\Enums\ChannelKind;
use Modules\Discuss\Enums\ChannelMemberRole;
use Modules\Discuss\Enums\ChannelMemberStatus;
use Modules\Discuss\Enums\ChannelVisibility;
use Modules\Discuss\Enums\MessageStatus;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\ChannelMember;
use Modules\Discuss\Models\Message;
use Modules\Discuss\Models\MessageAttachment;

final class ChannelAccessService
{
    public function __construct(private readonly ?DiscussUnitResolver $units = null) {}

    public function unitKeyFor(int $userId): ?string
    {
        return $this->units?->resolveUnitKey($userId);
    }

    public function sameUnit(Channel $channel, int $userId): bool
    {
        $channelUnit = $channel->unit_key;
        $userUnit = $this->unitKeyFor($userId);

        if ($channelUnit === null && $userUnit === null) {
            return true;
        }

        return $channelUnit !== null && $userUnit !== null && hash_equals($channelUnit, $userUnit);
    }

    public function joinedChannelsQuery(int $userId): Builder
    {
        return Channel::whereHas(
            'members',
            fn (Builder $q) => $q->where('user_id', $userId)->where('status', ChannelMemberStatus::Active->value)
        );
    }

    public function discoverablePublicQuery(int $userId): Builder
    {
        $unit = $this->unitKeyFor($userId);

        return Channel::query()
            ->where('kind', ChannelKind::Channel->value)
            ->where('visibility', ChannelVisibility::Public->value)
            ->whereNull('archived_at')
            ->when(
                $unit === null,
                fn (Builder $q) => $q->whereNull('unit_key'),
                fn (Builder $q) => $q->where('unit_key', $unit)
            )
            ->whereDoesntHave(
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
        return ! $channel->isDirect() && (int) $channel->owner_id === $userId;
    }

    public function roleOf(Channel $channel, int $userId): ?ChannelMemberRole
    {
        $member = $this->activeMember($channel, $userId);
        if (! $member) {
            return null;
        }

        if ($channel->isDirect()) {
            return ChannelMemberRole::Member;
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

    public function canViewChannel(Channel $channel, int $userId): bool
    {
        if (! $this->sameUnit($channel, $userId)) {
            return false;
        }

        if ($this->isActiveMember($channel, $userId)) {
            return true;
        }

        return $channel->isPublic() && $channel->archived_at === null;
    }

    public function canJoinPublic(Channel $channel, int $userId): bool
    {
        if ($channel->isDirect() || ! $channel->isPublic() || $channel->archived_at !== null) {
            return false;
        }

        if (! $this->sameUnit($channel, $userId)) {
            return false;
        }

        return ! $this->isActiveMember($channel, $userId);
    }

    public function canLeave(Channel $channel, int $userId): bool
    {
        if (! $this->isActiveMember($channel, $userId)) {
            return false;
        }

        if ($channel->isDirect()) {
            return false;
        }

        return ! $this->isOwner($channel, $userId);
    }

    public function canUpdateChannel(Channel $channel, int $userId): bool
    {
        return ! $channel->isDirect()
            && $this->isOwner($channel, $userId)
            && $this->isActiveMember($channel, $userId);
    }

    public function canChangeVisibility(Channel $channel, int $userId): bool
    {
        return ! $channel->isDirect()
            && $this->isOwner($channel, $userId)
            && $this->isActiveMember($channel, $userId);
    }

    public function canArchive(Channel $channel, int $userId): bool
    {
        return ! $channel->isDirect()
            && $this->isOwner($channel, $userId)
            && $this->isActiveMember($channel, $userId);
    }

    public function canManageRoles(Channel $channel, int $userId): bool
    {
        return ! $channel->isDirect()
            && $this->isOwner($channel, $userId)
            && $this->isActiveMember($channel, $userId);
    }

    public function canTransferOwnership(Channel $channel, int $userId): bool
    {
        return ! $channel->isDirect()
            && $this->isOwner($channel, $userId)
            && $this->isActiveMember($channel, $userId);
    }

    public function canViewAudit(Channel $channel, int $userId): bool
    {
        return ! $channel->isDirect()
            && $this->isOwner($channel, $userId)
            && $this->isActiveMember($channel, $userId);
    }

    public function canInviteMembers(Channel $channel, int $userId): bool
    {
        if ($channel->isDirect()) {
            return false;
        }
        $role = $this->roleOf($channel, $userId);

        return $role === ChannelMemberRole::Owner || $role === ChannelMemberRole::Moderator;
    }

    public function canRemoveMember(Channel $channel, int $actorId, ChannelMember $target): bool
    {
        if ($channel->isDirect()) {
            return false;
        }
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

    public function canPostMessage(Channel $channel, int $userId): bool
    {
        if ($channel->archived_at !== null) {
            return false;
        }

        return $this->isActiveMember($channel, $userId);
    }

    public function canEditMessage(Channel $channel, Message $message, int $userId): bool
    {
        if ((int) $message->channel_id !== (int) $channel->id) {
            return false;
        }
        if ($channel->archived_at !== null || $message->status === MessageStatus::Retracted) {
            return false;
        }
        if (! $this->isActiveMember($channel, $userId)) {
            return false;
        }

        return (int) $message->author_id === $userId;
    }

    public function canRetractMessage(Channel $channel, Message $message, int $userId): bool
    {
        if ((int) $message->channel_id !== (int) $channel->id) {
            return false;
        }
        if ($channel->archived_at !== null || $message->status === MessageStatus::Retracted) {
            return false;
        }
        $role = $this->roleOf($channel, $userId);
        if ($role === null) {
            return false;
        }
        if ((int) $message->author_id === $userId) {
            return true;
        }
        if ($channel->isDirect()) {
            return false;
        }
        if ($role === ChannelMemberRole::Owner) {
            return true;
        }
        if ($role === ChannelMemberRole::Moderator) {
            return ! $this->isOwner($channel, (int) $message->author_id);
        }

        return false;
    }

    public function canViewHistoryDiff(Channel $channel, Message $message, int $userId): bool
    {
        if ((int) $message->channel_id !== (int) $channel->id) {
            return false;
        }
        $role = $this->roleOf($channel, $userId);
        if ($role === null) {
            return false;
        }
        // Retracted message content is strictly restricted to owner/moderator.
        if ($message->status === MessageStatus::Retracted) {
            if ($channel->isDirect()) {
                return false;
            }

            return $role === ChannelMemberRole::Owner || $role === ChannelMemberRole::Moderator;
        }

        if ($role === ChannelMemberRole::Owner || $role === ChannelMemberRole::Moderator) {
            return true;
        }

        return (int) $message->author_id === $userId;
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

        if ($channel->isDirect()) {
            return (int) $attachment->uploaded_by === $userId;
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
