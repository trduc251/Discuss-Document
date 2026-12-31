<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Discuss\Enums\ChannelMemberRole;
use Modules\Discuss\Enums\ChannelMemberStatus;
use Modules\Discuss\Enums\NotificationKind;
use Modules\Discuss\Events\ChannelUpdated;
use Modules\Discuss\Events\MembershipChanged;
use Modules\Discuss\Models\Channel;

final class MembershipService
{
    public function __construct(
        private readonly ChannelAccessService $access,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function joinPublic(Channel $channel, User $actor): Channel
    {
        $actorId = (int) $actor->id;

        return DB::transaction(function () use ($channel, $actorId): Channel {
            $locked = Channel::query()->lockForUpdate()->findOrFail($channel->id);
            abort_unless($this->access->sameUnit($locked, $actorId), 404);
            abort_if($locked->isDirect() || ! $locked->isPublic(), 403, 'Chỉ có thể tự tham gia kênh công khai.');
            abort_if($locked->archived_at !== null, 409, 'Kênh đã lưu trữ.');

            $entry = $locked->members()->firstOrNew(['user_id' => $actorId]);
            if ($entry->exists && $entry->status === ChannelMemberStatus::Active) {
                return $locked;
            }

            $entry->forceFill([
                'role' => ChannelMemberRole::Member->value,
                'status' => ChannelMemberStatus::Active->value,
                'joined_at' => now(),
                'removed_at' => null,
                'added_by' => $actorId,
            ])->save();

            $nextVersion = $locked->row_version + 1;
            $locked->forceFill(['row_version' => $nextVersion])->save();

            $this->audit->log((int) $locked->id, 'join_public', [
                'user' => $actorId,
                'role' => ChannelMemberRole::Member->value,
                'row_version' => $nextVersion,
            ], actorId: $actorId);

            DB::afterCommit(static function () use ($locked, $actorId, $nextVersion): void {
                event(new MembershipChanged((int) $locked->id, $actorId, $nextVersion, 'joined'));
            });

            return $locked;
        });
    }

    public function leave(Channel $channel, User $actor, ?string $reason = null): void
    {
        $actorId = (int) $actor->id;

        DB::transaction(function () use ($channel, $actorId, $reason): void {
            $locked = $this->access->requireActiveChannel((int) $channel->id, $actorId, true, true);
            abort_if($locked->isDirect(), 403, 'Không thể rời cuộc trò chuyện cá nhân.');

            if ($this->access->isOwner($locked, $actorId)) {
                $activeCount = $locked->members()->where('status', ChannelMemberStatus::Active->value)->count();
                if ($activeCount > 1) {
                    abort(409, 'Chủ kênh phải chuyển quyền sở hữu trước khi rời kênh.');
                }
                abort(409, 'Bạn là thành viên duy nhất. Hãy lưu trữ kênh thay vì rời kênh.');
            }

            $member = $locked->members()
                ->where('user_id', $actorId)
                ->where('status', ChannelMemberStatus::Active->value)
                ->lockForUpdate()
                ->firstOrFail();

            $before = [
                'user' => $actorId,
                'role' => $member->role->value,
                'status' => $member->status->value,
                'row_version' => $locked->row_version,
            ];
            $nextVersion = $locked->row_version + 1;
            $member->forceFill([
                'status' => ChannelMemberStatus::Removed->value,
                'removed_at' => now(),
            ])->save();
            $locked->forceFill(['row_version' => $nextVersion])->save();

            DB::table('dsc_notifications')
                ->where(['channel_id' => $locked->id, 'user_id' => $actorId])
                ->whereNull('read_at')
                ->update(['read_at' => now()]);

            $this->audit->log((int) $locked->id, 'leave', [
                'user' => $actorId,
                'status' => ChannelMemberStatus::Removed->value,
                'row_version' => $nextVersion,
            ], $reason, $before, actorId: $actorId);

            DB::afterCommit(static function () use ($locked, $actorId, $nextVersion): void {
                event(new MembershipChanged((int) $locked->id, $actorId, $nextVersion, 'left'));
            });
        });
    }

    public function inviteByEmail(Channel $channel, User $actor, string $email, ?int $rowVersion = null): User
    {
        $target = User::query()->where('email', trim($email))->first();
        if (! $target || ! $target->can('access Discuss') || (int) $target->id === (int) $channel->owner_id) {
            throw ValidationException::withMessages(['email' => 'Chọn tài khoản khác có quyền Discuss.']);
        }

        return $this->invite($channel, $actor, $target, $rowVersion);
    }

    public function invite(Channel $channel, User $actor, User $target, ?int $rowVersion = null): User
    {
        $actorId = (int) $actor->id;
        $targetId = (int) $target->id;

        if (! $target->can('access Discuss') || $targetId === (int) $channel->owner_id) {
            throw ValidationException::withMessages(['email' => 'Chọn tài khoản khác có quyền Discuss.']);
        }

        return DB::transaction(function () use ($channel, $actorId, $target, $targetId, $rowVersion): User {
            $locked = $this->access->requireActiveChannel((int) $channel->id, $actorId, true, true);
            abort_unless($this->access->canInviteMembers($locked, $actorId), 403);
            abort_if($locked->archived_at !== null, 409, 'Kênh đã lưu trữ');
            abort_if($rowVersion !== null && $locked->row_version !== $rowVersion, 409, 'Kênh đã thay đổi, hãy tải lại trang.');

            if (! $this->access->sameUnit($locked, $targetId)) {
                throw ValidationException::withMessages(['email' => 'Không thể mời tài khoản ngoài đơn vị của kênh.']);
            }

            $entry = $locked->members()->firstOrNew(['user_id' => $targetId]);
            if (! $entry->exists || $entry->removed_at !== null || $entry->status !== ChannelMemberStatus::Active) {
                $entry->forceFill([
                    'added_by' => $actorId,
                    'joined_at' => now(),
                    'removed_at' => null,
                    'status' => ChannelMemberStatus::Active->value,
                    'role' => ChannelMemberRole::Member->value,
                ])->save();
                $nextVersion = $locked->row_version + 1;
                $locked->forceFill(['row_version' => $nextVersion])->save();

                $this->notifications->notify(
                    (int) $locked->id,
                    $targetId,
                    NotificationKind::ChannelInvite->value,
                    null,
                    "invite:{$locked->id}:{$nextVersion}:{$targetId}",
                    $actorId,
                    $locked->name
                );

                $this->audit->log((int) $locked->id, 'invite', [
                    'user' => $targetId,
                    'role' => ChannelMemberRole::Member->value,
                    'row_version' => $nextVersion,
                ], actorId: $actorId);

                DB::afterCommit(static function () use ($locked, $targetId, $nextVersion): void {
                    event(new MembershipChanged((int) $locked->id, $targetId, $nextVersion, 'invited'));
                });
            }

            return $target;
        });
    }

    public function remove(Channel $channel, User $actor, int $targetUserId, ?int $rowVersion = null, ?string $reason = null): void
    {
        $actorId = (int) $actor->id;

        DB::transaction(function () use ($channel, $actorId, $targetUserId, $rowVersion, $reason): void {
            $locked = $this->access->requireActiveChannel((int) $channel->id, $actorId, true, true);
            abort_unless($this->access->canInviteMembers($locked, $actorId), 403);
            abort_if($locked->archived_at !== null, 409, 'Kênh đã lưu trữ');
            abort_if($rowVersion !== null && $locked->row_version !== $rowVersion, 409, 'Kênh đã thay đổi, hãy tải lại trang.');
            abort_if($this->access->isOwner($locked, $targetUserId), 403);

            $target = $locked->members()
                ->where('user_id', $targetUserId)
                ->where('status', ChannelMemberStatus::Active->value)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($this->access->canRemoveMember($locked, $actorId, $target), 403, 'Điều phối viên không được gỡ chủ kênh hoặc điều phối viên khác.');

            $before = [
                'user' => $targetUserId,
                'role' => $target->role->value,
                'status' => $target->status->value,
                'row_version' => $locked->row_version,
            ];
            $nextVersion = $locked->row_version + 1;
            $target->forceFill([
                'status' => ChannelMemberStatus::Removed->value,
                'removed_at' => now(),
            ])->save();
            $locked->forceFill(['row_version' => $nextVersion])->save();

            DB::table('dsc_notifications')
                ->where(['channel_id' => $locked->id, 'user_id' => $targetUserId])
                ->update(['read_at' => now()]);

            $this->audit->log((int) $locked->id, 'remove', [
                'user' => $targetUserId,
                'status' => ChannelMemberStatus::Removed->value,
                'row_version' => $nextVersion,
            ], $reason, $before, actorId: $actorId);

            DB::afterCommit(static function () use ($locked, $targetUserId, $nextVersion): void {
                event(new MembershipChanged((int) $locked->id, $targetUserId, $nextVersion, 'removed'));
            });
        });
    }

    public function setRole(Channel $channel, User $actor, int $targetUserId, ChannelMemberRole $role, int $rowVersion): void
    {
        if (! in_array($role, [ChannelMemberRole::Member, ChannelMemberRole::Moderator], true)) {
            throw ValidationException::withMessages(['role' => 'Vai trò không hợp lệ.']);
        }
        $actorId = (int) $actor->id;

        DB::transaction(function () use ($channel, $actorId, $targetUserId, $role, $rowVersion): void {
            $locked = $this->access->requireActiveChannel((int) $channel->id, $actorId, true, true);
            abort_unless($this->access->canManageRoles($locked, $actorId), 403);
            abort_if($locked->archived_at !== null, 409, 'Kênh đã lưu trữ');
            abort_if($locked->row_version !== $rowVersion, 409, 'Kênh đã thay đổi, hãy tải lại trang.');
            abort_if($this->access->isOwner($locked, $targetUserId), 403, 'Không thể đổi vai trò chủ kênh.');

            $member = $locked->members()
                ->where('user_id', $targetUserId)
                ->where('status', ChannelMemberStatus::Active->value)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($this->access->canChangeMemberRole($locked, $actorId, $member), 403);

            $before = [
                'user' => $targetUserId,
                'role' => $member->role->value,
                'row_version' => $locked->row_version,
            ];
            $nextVersion = $locked->row_version + 1;
            $member->forceFill(['role' => $role->value])->save();
            $locked->forceFill(['row_version' => $nextVersion])->save();

            $this->audit->log((int) $locked->id, 'member_role', [
                'user' => $targetUserId,
                'role' => $role->value,
                'row_version' => $nextVersion,
            ], beforeState: $before, actorId: $actorId);

            DB::afterCommit(static function () use ($locked, $targetUserId, $nextVersion): void {
                event(new MembershipChanged((int) $locked->id, $targetUserId, $nextVersion, 'role_changed'));
            });
        });
    }

    public function transferOwnership(Channel $channel, User $actor, int $newOwnerId, int $rowVersion, ?string $reason = null): Channel
    {
        $actorId = (int) $actor->id;

        return DB::transaction(function () use ($channel, $actorId, $newOwnerId, $rowVersion, $reason): Channel {
            $locked = $this->access->requireActiveChannel((int) $channel->id, $actorId, true, true);
            abort_unless($this->access->canTransferOwnership($locked, $actorId), 403);
            abort_if($locked->archived_at !== null, 409, 'Kênh đã lưu trữ');
            abort_if($locked->row_version !== $rowVersion, 409, 'Kênh đã thay đổi, hãy tải lại trang.');
            if ($newOwnerId === $actorId) {
                throw ValidationException::withMessages(['user_id' => 'Người nhận quyền sở hữu phải là thành viên khác.']);
            }

            $newOwnerMember = $locked->members()
                ->where('user_id', $newOwnerId)
                ->where('status', ChannelMemberStatus::Active->value)
                ->lockForUpdate()
                ->first();
            if (! $this->access->sameUnit($locked, $newOwnerId) || ! $newOwnerMember) {
                throw ValidationException::withMessages(['user_id' => 'Người nhận quyền sở hữu phải là thành viên đang hoạt động của kênh.']);
            }

            $oldOwnerMember = $locked->members()
                ->where('user_id', $actorId)
                ->where('status', ChannelMemberStatus::Active->value)
                ->lockForUpdate()
                ->firstOrFail();

            $before = [
                'owner_id' => (int) $locked->owner_id,
                'new_owner_prev_role' => $newOwnerMember->role->value,
                'row_version' => $locked->row_version,
            ];
            $nextVersion = $locked->row_version + 1;

            $locked->forceFill([
                'owner_id' => $newOwnerId,
                'row_version' => $nextVersion,
            ])->save();
            $newOwnerMember->forceFill(['role' => ChannelMemberRole::Owner->value])->save();
            $oldOwnerMember->forceFill(['role' => ChannelMemberRole::Moderator->value])->save();

            $this->notifications->notify(
                (int) $locked->id,
                $newOwnerId,
                NotificationKind::OwnershipTransferred->value,
                null,
                "ownership:{$locked->id}:{$nextVersion}:{$newOwnerId}",
                $actorId,
                $locked->name
            );

            $this->audit->log((int) $locked->id, 'transfer_ownership', [
                'owner_id' => $newOwnerId,
                'old_owner_new_role' => ChannelMemberRole::Moderator->value,
                'row_version' => $nextVersion,
            ], $reason, $before, actorId: $actorId);

            DB::afterCommit(static function () use ($locked, $newOwnerId, $nextVersion): void {
                event(new MembershipChanged((int) $locked->id, $newOwnerId, $nextVersion, 'ownership_transferred'));
                event(new ChannelUpdated((int) $locked->id, $nextVersion, 'ownership_transferred'));
            });

            return $locked;
        });
    }
}
