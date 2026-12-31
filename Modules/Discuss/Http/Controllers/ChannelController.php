<?php

namespace Modules\Discuss\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Modules\Discuss\Enums\ChannelVisibility;
use Modules\Discuss\Http\Requests\ArchiveChannelRequest;
use Modules\Discuss\Http\Requests\ChangeVisibilityRequest;
use Modules\Discuss\Http\Requests\StoreChannelRequest;
use Modules\Discuss\Http\Requests\UpdateChannelRequest;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Services\ChannelAccessService;
use Modules\Discuss\Services\ChannelService;

final class ChannelController
{
    public function __construct(
        private readonly ChannelService $channels,
        private readonly ChannelAccessService $access,
    ) {}

    public function discover(Request $request): JsonResponse
    {
        $viewerId = (int) $request->user()->id;
        $rows = $this->access->discoverablePublicQuery($viewerId)
            ->withCount(['members as member_count' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('name')
            ->limit(100)
            ->get();

        return response()->json([
            'channels' => $rows->map(fn (Channel $c) => [
                'id' => (int) $c->id,
                'name' => (string) $c->name,
                'purpose' => $c->purpose,
                'visibility' => $c->visibility->value,
                'member_count' => (int) ($c->member_count ?? 0),
                'has_avatar' => $c->avatar_path !== null,
                'avatar_url' => $c->avatar_path ? route('modules.discuss.channels.avatar', ['id' => $c->id]) : null,
            ])->values()->all(),
        ]);
    }

    public function store(StoreChannelRequest $request): JsonResponse
    {
        $channel = $this->channels->create(
            $request->user(),
            $request->validated(),
            $request->file('avatar')
        );

        return response()->json(['channel' => $this->formatChannel($channel)], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }

        return response()->json(['channel' => $this->formatChannel($channel)]);
    }

    public function update(UpdateChannelRequest $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }
        Gate::authorize('update', $channel);

        $updated = $this->channels->update(
            $channel,
            $request->user(),
            $request->validated(),
            $request->file('avatar'),
            $request->boolean('remove_avatar')
        );

        return response()->json(['channel' => $this->formatChannel($updated)]);
    }

    public function changeVisibility(ChangeVisibilityRequest $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }
        Gate::authorize('changeVisibility', $channel);

        $data = $request->validated();
        $target = ChannelVisibility::from($data['visibility']);
        $updated = $this->channels->changeVisibility(
            $channel,
            $request->user(),
            $target,
            (int) $data['row_version'],
            $request->boolean('confirmed'),
            (string) $data['reason']
        );

        return response()->json(['channel' => $this->formatChannel($updated)]);
    }

    public function archive(ArchiveChannelRequest $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }
        Gate::authorize('archive', $channel);

        $data = $request->validated();
        $updated = $this->channels->archive(
            $channel,
            $request->user(),
            $request->boolean('archived'),
            isset($data['row_version']) ? (int) $data['row_version'] : null,
            $data['reason'] ?? null
        );

        return response()->json(['channel' => $this->formatChannel($updated)]);
    }

    public function deleted(Request $request): JsonResponse
    {
        $viewerId = (int) $request->user()->id;
        $unit = $this->access->unitKeyFor($viewerId);
        $rows = Channel::query()
            ->where('owner_id', $viewerId)
            ->whereNotNull('deleted_at')
            ->when(
                $unit === null,
                fn ($q) => $q->whereNull('unit_key'),
                fn ($q) => $q->where('unit_key', $unit)
            )
            ->orderByDesc('deleted_at')
            ->limit(50)
            ->get();

        return response()->json([
            'channels' => $rows->map(fn (Channel $c) => [
                'id' => (int) $c->id,
                'name' => (string) $c->name,
                'visibility' => $c->visibility->value,
                'deleted_at' => $c->deleted_at?->toIso8601String(),
                'delete_reason' => $c->delete_reason,
                'row_version' => (int) $c->row_version,
            ])->values()->all(),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'row_version' => ['required', 'integer', 'min:1'],
            'confirmed' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $channel = Channel::query()->findOrFail($id);
        $deleted = $this->channels->softDelete(
            $channel,
            $request->user(),
            (int) $data['row_version'],
            $request->boolean('confirmed'),
            (string) $data['reason']
        );

        return response()->json([
            'deleted' => true,
            'channel' => $this->formatChannel($deleted),
        ]);
    }

    public function restore(Request $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        $restored = $this->channels->restore($channel, $request->user());

        return response()->json([
            'restored' => true,
            'channel' => $this->formatChannel($restored),
        ]);
    }

    public function avatar(Request $request, int $id)
    {
        $channel = Channel::query()->findOrFail($id);
        abort_unless($this->access->canViewChannel($channel, (int) $request->user()->id), 404);
        abort_unless($channel->avatar_path && Storage::disk('local')->exists($channel->avatar_path), 404);

        return Storage::disk('local')->response($channel->avatar_path, null, [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function directoryUsers(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $viewerId = (int) $request->user()->id;
        $viewerUnit = $this->access->unitKeyFor($viewerId);
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($q)).'%';

        $users = User::query()
            ->where('id', '!=', $viewerId)
            ->when($q !== '', function ($query) use ($like) {
                $query->where(function ($sub) use ($like) {
                    $sub->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$like]);
                });
            })
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name', 'email']);

        $eligible = [];
        foreach ($users as $u) {
            if (! $u->can('access Discuss')) {
                continue;
            }
            if ($this->access->unitKeyFor((int) $u->id) !== $viewerUnit) {
                continue;
            }
            $eligible[] = [
                'id' => (int) $u->id,
                'name' => (string) $u->name,
                'email' => (string) $u->email,
            ];
        }

        return response()->json(['users' => $eligible]);
    }

    private function formatChannel(Channel $c): array
    {
        return [
            'id' => (int) $c->id,
            'name' => (string) $c->name,
            'purpose' => $c->purpose,
            'kind' => $c->kind->value,
            'visibility' => $c->visibility->value,
            'status' => $c->status->value,
            'owner_id' => (int) $c->owner_id,
            'row_version' => (int) $c->row_version,
            'archived' => $c->archived_at !== null,
            'archived_at' => $c->archived_at?->toIso8601String(),
            'has_avatar' => $c->avatar_path !== null,
            'avatar_url' => $c->avatar_path ? route('modules.discuss.channels.avatar', ['id' => $c->id]) : null,
        ];
    }
}
