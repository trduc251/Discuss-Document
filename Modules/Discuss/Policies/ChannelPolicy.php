<?php

namespace Modules\Discuss\Policies;

use App\Models\User;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\ChannelMember;
use Modules\Discuss\Services\ChannelAccessService;

final class ChannelPolicy
{
    public function __construct(private readonly ChannelAccessService $access) {}

    public function view(User $user, Channel $channel): bool
    {
        return $this->access->isActiveMember($channel, (int) $user->id);
    }

    public function discover(User $user, Channel $channel): bool
    {
        return $this->access->canViewChannel($channel, (int) $user->id);
    }

    public function join(User $user, Channel $channel): bool
    {
        return $this->access->canJoinPublic($channel, (int) $user->id);
    }

    public function leave(User $user, Channel $channel): bool
    {
        return $this->access->canLeave($channel, (int) $user->id);
    }

    public function post(User $user, Channel $channel): bool
    {
        return $this->access->canPostMessage($channel, (int) $user->id);
    }

    public function update(User $user, Channel $channel): bool
    {
        return $this->access->canUpdateChannel($channel, (int) $user->id);
    }

    public function changeVisibility(User $user, Channel $channel): bool
    {
        return $this->access->canChangeVisibility($channel, (int) $user->id);
    }

    public function archive(User $user, Channel $channel): bool
    {
        return $this->access->canArchive($channel, (int) $user->id);
    }

    public function manageRoles(User $user, Channel $channel): bool
    {
        return $this->access->canManageRoles($channel, (int) $user->id);
    }

    public function transferOwnership(User $user, Channel $channel): bool
    {
        return $this->access->canTransferOwnership($channel, (int) $user->id);
    }

    public function viewAudit(User $user, Channel $channel): bool
    {
        return $this->access->canViewAudit($channel, (int) $user->id);
    }

    public function invite(User $user, Channel $channel): bool
    {
        return $this->access->canInviteMembers($channel, (int) $user->id);
    }

    public function removeMember(User $user, Channel $channel, ChannelMember $target): bool
    {
        return $this->access->canRemoveMember($channel, (int) $user->id, $target);
    }

    public function changeMemberRole(User $user, Channel $channel, ChannelMember $target): bool
    {
        return $this->access->canChangeMemberRole($channel, (int) $user->id, $target);
    }
}
