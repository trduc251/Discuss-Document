<?php

namespace Modules\Discuss\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\Discuss\Http\Requests\OpenDirectRequest;
use Modules\Discuss\Services\DirectMessageService;

final class DirectMessageController
{
    public function __construct(private readonly DirectMessageService $directs) {}

    public function open(OpenDirectRequest $request): JsonResponse
    {
        $data = $request->validated();
        $targetId = ! empty($data['user_id'])
            ? (int) $data['user_id']
            : (int) (User::query()->where('email', trim((string) ($data['email'] ?? '')))->value('id') ?? 0);

        if ($targetId <= 0) {
            throw ValidationException::withMessages(['email' => 'Không tìm thấy tài khoản người dùng.']);
        }

        $channel = $this->directs->openOrCreate($request->user(), $targetId);

        return response()->json([
            'channel' => [
                'id' => (int) $channel->id,
                'name' => (string) $channel->name,
                'kind' => $channel->kind->value,
                'visibility' => $channel->visibility->value,
                'row_version' => (int) $channel->row_version,
            ],
        ]);
    }
}
