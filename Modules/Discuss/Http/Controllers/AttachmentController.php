<?php

namespace Modules\Discuss\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\MessageAttachment;
use Modules\Discuss\Services\AttachmentService;

final class AttachmentController
{
    public function __construct(private readonly AttachmentService $attachments) {}

    public function index(Request $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);

        return response()->json([
            'channel_id' => (int) $channel->id,
            'files' => $this->attachments->listChannelFiles($channel, $request->user()),
        ]);
    }

    public function download(Request $request, int $id)
    {
        return $this->attachments->serve($id, $request->user(), $request->boolean('inline'));
    }

    public function revoke(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
            'reinstate' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $attachment = MessageAttachment::query()->findOrFail($id);
        $this->attachments->revokeOrReinstate(
            $attachment,
            $request->user(),
            (int) $data['user_id'],
            $request->boolean('reinstate'),
            $data['reason'] ?? null
        );

        return response()->json([
            'ok' => true,
            'attachment_id' => $id,
            'user_id' => (int) $data['user_id'],
            'reinstated' => $request->boolean('reinstate'),
        ]);
    }
}
