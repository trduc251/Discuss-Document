<?php

namespace Modules\Discuss\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\Discuss\Enums\ChannelMemberRole;
use Modules\Discuss\Http\Requests\InviteMemberRequest;
use Modules\Discuss\Http\Requests\TransferOwnershipRequest;
use Modules\Discuss\Http\Requests\UpdateMemberRoleRequest;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Services\ChannelAccessService;
use Modules\Discuss\Services\MembershipService;
use Modules\Discuss\Services\SyncService;

final class MemberController
{
    public function __construct(
        private readonly MembershipService $memberships,
        private readonly ChannelAccessService $access,
        private readonly SyncService $sync,
    ) {}

    public function index(Request $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        $viewerId = (int) $request->user()->id;
        if (! $this->access->isActiveMember($channel, $viewerId)) {
            abort(404);
        }

        $activeMembers = $channel->members()->where('status', 'active')->get();
        $users = User::query()
            ->whereIn('id', $activeMembers->pluck('user_id'))
            ->get(['id', 'name', 'email'])
            ->keyBy('id');

        $onlineIds = $this->sync->onlineUserIds($activeMembers->pluck('user_id')->map(fn ($i) => (int) $i)->all());

        $items = $activeMembers->map(function ($m) use ($channel, $users, $viewerId, $onlineIds) {
            $uid = (int) $m->user_id;
            $u = $users->get($uid);
            $role = $channel->isDirect()
                ? ChannelMemberRole::Member->value
                : ($this->access->isOwner($channel, $uid) ? ChannelMemberRole::Owner->value : $m->role->value);

            return [
                'user_id' => $uid,
                'name' => (string) ($u?->name ?? '#'.$uid),
                'email' => (string) ($u?->email ?? ''),
                'role' => $role,
                'is_online' => in_array($uid, $onlineIds, true),
                'last_seen_at' => $m->last_seen_at?->toIso8601String(),
                'joined_at' => $m->joined_at?->toIso8601String(),
                'can_remove' => $this->access->canRemoveMember($channel, $viewerId, $m),
                'can_change_role' => $this->access->canChangeMemberRole($channel, $viewerId, $m),
            ];
        })->sortBy('name')->values()->all();

        return response()->json([
            'channel_id' => (int) $channel->id,
            'row_version' => (int) $channel->row_version,
            'members' => $items,
        ]);
    }

    public function join(Request $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        $joined = $this->memberships->joinPublic($channel, $request->user());

        return response()->json([
            'joined' => true,
            'channel_id' => (int) $joined->id,
            'row_version' => (int) $joined->row_version,
        ]);
    }

    public function leave(Request $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }
        $reason = $request->filled('reason') ? trim((string) $request->input('reason')) : null;
        $this->memberships->leave($channel, $request->user(), $reason);

        return response()->json(['left' => true, 'channel_id' => (int) $channel->id]);
    }

    public function invite(InviteMemberRequest $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }
        Gate::authorize('invite', $channel);

        $data = $request->validated();
        $rowVersion = isset($data['row_version']) ? (int) $data['row_version'] : null;

        if (! empty($data['user_id'])) {
            $target = User::query()->find((int) $data['user_id']);
            if (! $target) {
                throw ValidationException::withMessages(['user_id' => 'Không tìm thấy người dùng.']);
            }
            $user = $this->memberships->invite($channel, $request->user(), $target, $rowVersion);
        } else {
            $user = $this->memberships->inviteByEmail($channel, $request->user(), (string) $data['email'], $rowVersion);
        }

        $channel->refresh();

        return response()->json([
            'invited' => true,
            'user_id' => (int) $user->id,
            'name' => (string) $user->name,
            'row_version' => (int) $channel->row_version,
        ]);
    }

    public function remove(Request $request, int $id, int $userId): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }
        $rowVersion = $request->filled('row_version') ? $request->integer('row_version') : null;
        $reason = $request->filled('reason') ? trim((string) $request->input('reason')) : null;
        $this->memberships->remove($channel, $request->user(), $userId, $rowVersion, $reason);
        $channel->refresh();

        return response()->json([
            'removed' => true,
            'user_id' => $userId,
            'row_version' => (int) $channel->row_version,
        ]);
    }

    public function setRole(UpdateMemberRoleRequest $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }
        Gate::authorize('manageRoles', $channel);

        $data = $request->validated();
        $this->memberships->setRole(
            $channel,
            $request->user(),
            (int) $data['user_id'],
            ChannelMemberRole::from($data['role']),
            (int) $data['row_version']
        );
        $channel->refresh();

        return response()->json([
            'updated' => true,
            'user_id' => (int) $data['user_id'],
            'role' => $data['role'],
            'row_version' => (int) $channel->row_version,
        ]);
    }

    public function transferOwnership(TransferOwnershipRequest $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }
        Gate::authorize('transferOwnership', $channel);

        $data = $request->validated();
        $updated = $this->memberships->transferOwnership(
            $channel,
            $request->user(),
            (int) $data['user_id'],
            (int) $data['row_version'],
            $data['reason'] ?? null
        );

        return response()->json([
            'transferred' => true,
            'channel_id' => (int) $updated->id,
            'owner_id' => (int) $updated->owner_id,
            'row_version' => (int) $updated->row_version,
        ]);
    }
}
