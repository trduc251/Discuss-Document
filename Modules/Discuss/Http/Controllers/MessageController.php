<?php

namespace Modules\Discuss\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Discuss\Http\Requests\SendMessageRequest;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;
use Modules\Discuss\Services\ChannelAccessService;
use Modules\Discuss\Services\MessageRevisionService;
use Modules\Discuss\Services\MessageService;
use Modules\Discuss\Services\ReplySuggestionService;

final class MessageController
{
    public function __construct(
        private readonly MessageService $messages,
        private readonly MessageRevisionService $revisions,
        private readonly ChannelAccessService $access,
    ) {}

    public function send(SendMessageRequest $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        $files = [];
        if ($request->hasFile('attachment')) {
            $files[] = $request->file('attachment');
        }
        if ($request->hasFile('attachments')) {
            $batch = $request->file('attachments');
            if (is_array($batch)) {
                $files = array_merge($files, $batch);
            }
        }

        $result = $this->messages->send($channel, $request->user(), $request->validated(), $files);
        $formatted = $this->messages->formatCollection($channel, collect([$result['message']]), (int) $request->user()->id);

        return response()->json([
            'message' => $formatted[0],
            'duplicate' => $result['duplicate'],
        ], $result['duplicate'] ? 200 : 201);
    }

    public function thread(Request $request, int $id, int $messageId): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);
        $payload = $this->messages->thread($channel, $messageId, (int) $request->user()->id);

        return response()->json($payload);
    }

    public function update(Request $request, int $messageId): JsonResponse
    {
        $maxLen = (int) config('discuss.message.max_length', 6000);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.$maxLen],
            'edit_version' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $message = Message::query()->findOrFail($messageId);
        $channel = Channel::query()->findOrFail($message->channel_id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }

        $updated = $this->revisions->edit(
            $channel,
            $message,
            $request->user(),
            (string) $data['body'],
            (int) $data['edit_version'],
            $data['reason'] ?? null
        );
        $formatted = $this->messages->formatCollection($channel, collect([$updated]), (int) $request->user()->id);

        return response()->json(['message' => $formatted[0]]);
    }

    public function retract(Request $request, int $messageId): JsonResponse
    {
        $data = $request->validate([
            'edit_version' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $message = Message::query()->findOrFail($messageId);
        $channel = Channel::query()->findOrFail($message->channel_id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }

        $updated = $this->revisions->retract(
            $channel,
            $message,
            $request->user(),
            (int) $data['edit_version'],
            $data['reason'] ?? null
        );
        $formatted = $this->messages->formatCollection($channel, collect([$updated]), (int) $request->user()->id);

        return response()->json(['message' => $formatted[0]]);
    }

    public function history(Request $request, int $messageId): JsonResponse
    {
        $message = Message::query()->findOrFail($messageId);
        $channel = Channel::query()->findOrFail($message->channel_id);

        return response()->json(
            $this->revisions->history($channel, $message, $request->user())
        );
    }

    public function toggleReaction(Request $request, int $messageId): JsonResponse
    {
        $data = $request->validate([
            'emoji' => ['required', 'string', 'max:16'],
        ]);
        $message = Message::query()->findOrFail($messageId);
        $channel = Channel::query()->findOrFail($message->channel_id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }

        return response()->json(
            $this->messages->toggleReaction($channel, $message, (int) $request->user()->id, (string) $data['emoji'])
        );
    }

    public function togglePin(Request $request, int $messageId): JsonResponse
    {
        $message = Message::query()->findOrFail($messageId);
        $channel = Channel::query()->findOrFail($message->channel_id);
        if (! $this->access->isActiveMember($channel, (int) $request->user()->id)) {
            abort(404);
        }

        return response()->json(
            $this->messages->togglePin($channel, $message, (int) $request->user()->id)
        );
    }

    public function pins(Request $request, int $id): JsonResponse
    {
        $channel = Channel::query()->findOrFail($id);

        return response()->json([
            'channel_id' => (int) $channel->id,
            'pins' => $this->messages->pinnedMessages($channel, (int) $request->user()->id),
        ]);
    }

    public function forward(Request $request, int $messageId): JsonResponse
    {
        $data = $request->validate([
            'target_channel_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
            'include_attachments' => ['nullable', 'boolean'],
            'client_req_id' => ['nullable', 'uuid'],
        ]);
        $sourceMessage = Message::query()->findOrFail($messageId);
        $sourceChannel = Channel::query()->whereNull('deleted_at')->findOrFail($sourceMessage->channel_id);
        $targetChannel = Channel::query()->whereNull('deleted_at')->findOrFail((int) $data['target_channel_id']);

        $forwarded = $this->messages->forward(
            $sourceChannel,
            $sourceMessage,
            $targetChannel,
            $request->user(),
            $data['note'] ?? null,
            $request->boolean('include_attachments', true),
            $data['client_req_id'] ?? null
        );
        $formatted = $this->messages->formatCollection($targetChannel, collect([$forwarded]), (int) $request->user()->id);

        return response()->json(['message' => $formatted[0], 'target_channel_id' => (int) $targetChannel->id], 201);
    }

    public function replySuggestions(Request $request, int $id, ReplySuggestionService $suggester): JsonResponse
    {
        $channel = Channel::query()->whereNull('deleted_at')->findOrFail($id);

        return response()->json([
            'channel_id' => (int) $channel->id,
            'suggestions' => $suggester->suggest($channel, (int) $request->user()->id),
        ]);
    }
}
