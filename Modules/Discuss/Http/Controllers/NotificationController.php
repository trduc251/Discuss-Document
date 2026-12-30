<?php

namespace Modules\Discuss\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Services\ChannelAccessService;
use Modules\Discuss\Services\NotificationService;

final class NotificationController
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly ChannelAccessService $access,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $viewerId = (int) $request->user()->id;
        $joinedIds = $this->access->joinedChannelsQuery($viewerId)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return response()->json([
            'unread_total' => $this->notifications->unreadTotalForUser($viewerId, $joinedIds),
            'items' => $this->notifications->listForUser($viewerId, 50),
        ]);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $this->notifications->markRead((int) $request->user()->id, $id);

        return response()->json(['ok' => true]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $count = $this->notifications->markAllRead((int) $request->user()->id);

        return response()->json(['ok' => true, 'updated' => $count]);
    }

    public function mute(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:off,forever,1h,8h,24h,until,1,0,on'],
            'muted_until' => ['nullable', 'string', 'max:64'],
        ]);
        $channel = Channel::query()->findOrFail($id);
        $state = $this->notifications->setMute(
            $channel,
            $request->user(),
            (string) $data['mode'],
            $data['muted_until'] ?? null
        );

        return response()->json($state);
    }
}
