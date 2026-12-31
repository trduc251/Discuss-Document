<?php

namespace Modules\Discuss\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Services\SyncService;

final class SyncController
{
    public function __construct(private readonly SyncService $sync) {}

    public function state(Request $request): JsonResponse
    {
        return response()->json($this->sync->state((int) $request->user()->id));
    }

    public function messages(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'before' => ['nullable', 'integer', 'min:1'],
            'after' => ['nullable', 'integer', 'min:1'],
            'around' => ['nullable', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $channel = Channel::query()->findOrFail($id);

        return response()->json($this->sync->messages(
            $channel,
            (int) $request->user()->id,
            isset($data['before']) ? (int) $data['before'] : null,
            isset($data['after']) ? (int) $data['after'] : null,
            isset($data['around']) ? (int) $data['around'] : null,
            isset($data['limit']) ? (int) $data['limit'] : 40
        ));
    }

    public function sync(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'after_id' => ['nullable', 'integer', 'min:0'],
            'since' => ['nullable', 'string', 'max:64', 'date'],
            'revision_cursor' => ['nullable', 'integer', 'min:0'],
            'since_version' => ['nullable', 'integer', 'min:0'],
        ]);
        $channel = Channel::query()->findOrFail($id);

        return response()->json($this->sync->sync(
            $channel,
            (int) $request->user()->id,
            isset($data['after_id']) ? (int) $data['after_id'] : 0,
            $data['since'] ?? null,
            isset($data['since_version']) ? (int) $data['since_version'] : null,
            isset($data['revision_cursor']) ? (int) $data['revision_cursor'] : null
        ));
    }

    public function typing(Request $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        $this->sync->markTyping($channel, $request->user());

        return response()->json(['ok' => true]);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'last_message_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $channel = Channel::query()->findOrFail($id);
        $ptr = $this->sync->markRead(
            $channel,
            (int) $request->user()->id,
            isset($data['last_message_id']) ? (int) $data['last_message_id'] : null
        );

        return response()->json(['ok' => true, 'last_read_message_id' => $ptr]);
    }
}
