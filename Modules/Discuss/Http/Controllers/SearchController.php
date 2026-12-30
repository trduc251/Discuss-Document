<?php

namespace Modules\Discuss\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Discuss\Http\Requests\SearchRequest;
use Modules\Discuss\Services\SearchService;

final class SearchController
{
    public function __construct(private readonly SearchService $search) {}

    public function index(SearchRequest $request): JsonResponse
    {
        $data = $request->validated();
        $filters = [
            'scope' => $data['scope'] ?? 'all',
            'channel_id' => $data['channel_id'] ?? $data['channel'] ?? null,
            'q' => $data['q'] ?? null,
            'author_id' => $data['author_id'] ?? null,
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'has_attachments' => $data['has_attachments'] ?? null,
        ];
        $perPage = isset($data['per_page']) ? (int) $data['per_page'] : 20;

        return response()->json(
            $this->search->search((int) $request->user()->id, $filters, $perPage)
        );
    }
}
