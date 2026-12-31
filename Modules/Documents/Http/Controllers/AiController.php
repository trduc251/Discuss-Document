<?php

namespace Modules\Documents\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Documents\Enums\AiTaskCode;
use Modules\Documents\Models\AiJob;
use Modules\Documents\Services\AiAssistant;

final class AiController
{
    private const SAMPLE = <<<'TEXT'
HÓA ĐƠN GIÁ TRỊ GIA TĂNG
Số hóa đơn: HD-2026-042
Ngày lập: 28/12/2026
Người bán: Xưởng giấy Mây
Mặt hàng: Sổ tay
Mặt hàng: Bút mực
Tổng thanh toán: 1.250.000 VND
TEXT;

    private const EXAMPLES = [
        'invoice' => ['Hóa đơn', self::SAMPLE],
        'contract' => ['Hợp đồng', "HỢP ĐỒNG DỊCH VỤ\nSố hợp đồng: DV-18\nNgày ký: 10/08/2026\nBên A: Xưởng giấy Mây\nBên B: In Ấn Xanh\nGiá trị hợp đồng: 8.400.000 VND\nNgười ký: Linh\nNgười ký: An"],
        'minutes' => ['Biên bản', "BIÊN BẢN HỌP\nSố biên bản: BB-08\nNgày họp: 02/12/2026\nChủ trì: Tú\nTham dự: An\nTham dự: Chi\nKết luận: Thử nghiệm giao diện trên điện thoại."],
        'purchase' => ['Đơn mua hàng', "ĐƠN ĐẶT HÀNG\nMã đơn: PO-07\nNgày đặt: 14/12/2026\nNhà cung cấp: In Ấn Xanh\nMặt hàng: Giấy A4\nMặt hàng: Mực in\nTổng tiền: 650.000 đ"],
    ];

    public function __construct(private AiAssistant $assistant) {}

    public function demo(Request $request)
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $text = null;
        if ($request->isMethod('post')) {
            $text = $request->validate(['text' => 'required|string|max:16000'])['text'];
        }

        return view('documents::ai', $this->sampleData($text, $request->query('sample')));
    }

    public function sampleData(?string $text, mixed $sample = null): array
    {
        $sample = is_string($sample) && isset(self::EXAMPLES[$sample]) ? $sample : array_key_first(self::EXAMPLES);
        $examples = array_map(fn ($entry) => $entry[0], self::EXAMPLES);
        $text = str_replace(["\r\n", "\r"], "\n", $text ?? self::EXAMPLES[$sample][1]);
        $source = $this->assistant->sample($text);
        $results = [];
        foreach (AiTaskCode::cases() as $task) {
            $results[$task->value] = $this->assistant->analyze($source, $task);
        }

        return compact('text', 'source', 'results', 'examples', 'sample') + ['id' => null];
    }

    public function show(int $id)
    {
        $source = $this->assistant->snapshot($id, auth()->id());
        abort_unless($source, 404);
        $jobs = AiJob::with('suggestions')->where('document_id', $id)->where('requested_by', auth()->id())
            ->where('input_snapshot_hash', $source['hash'])->get()->keyBy(fn ($job) => $job->task_code->value);
        $results = $jobs->map(fn ($job) => $job->output_payload)->all();

        return view('documents::ai', compact('id', 'source', 'jobs', 'results'));
    }

    public function status(int $id): JsonResponse
    {
        $source = $this->assistant->snapshot($id, auth()->id());
        abort_unless($source, 404);
        $jobs = AiJob::where('document_id', $id)->where('requested_by', auth()->id())
            ->where('input_snapshot_hash', $source['hash'])->get(['task_code', 'status']);
        $statuses = [];
        $running = false;
        foreach ($jobs as $job) {
            $st = $job->status->value;
            $statuses[$job->task_code->value] = $st;
            if (in_array($st, ['queued', 'running'], true)) {
                $running = true;
            }
        }

        return response()->json([
            'document_id' => $id,
            'running' => $running,
            'statuses' => $statuses,
            'updated_at' => now()->toIso8601String(),
        ]);
    }

    public function run(int $id)
    {
        $this->assistant->enqueue($id, auth()->id());

        return redirect('/modules/documents/ai/'.$id);
    }

    public function review(Request $request, int $id)
    {
        $data = $request->validate([
            'job' => 'required|integer|min:1', 'decision' => 'required|in:accepted,rejected',
            'reason' => 'nullable|string|max:255',
        ]);
        $this->assistant->review($id, auth()->id(), $data);

        return redirect('/modules/documents/ai/'.$id);
    }
}
