<?php

namespace Modules\Discuss\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Discuss\Enums\AiTaskCode;
use Modules\Discuss\Models\AiJob;
use Modules\Discuss\Services\AiAssistant;

final class AiController
{
    private const SAMPLE = <<<'TEXT'
An: Cả nhóm đã xem bản thiết kế chưa?
Bình: Màn hình điện thoại vẫn bị tràn chữ.
Chi: Mình sẽ sửa giao diện trước 16h ngày mai.
An: Chốt trình bày bản thử vào sáng thứ Sáu.
Bình: Nhờ nhóm kiểm tra lại chức năng đăng nhập.
Chi: Ai sẽ chuẩn bị máy chiếu?
TEXT;

    private const EXAMPLES = [
        'meeting' => ['Họp nhóm', self::SAMPLE],
        'progress' => ['Tiến độ', "Minh: Mình đã gửi báo cáo tuần.\nHà: Hủy in tài liệu họp.\nTú: Tôi nhận kiểm tra giao diện lúc 14:30 ngày mai.\nAn: Còn chờ xác nhận lịch trình bày."],
        'open' => ['Chưa thống nhất', "Linh: Chưa chốt lịch báo cáo.\nTú: Mình sẽ không nhận phần trình bày.\nHà: Ai có thể trình bày vào thứ Năm?"],
    ];

    public function __construct(private AiAssistant $assistant) {}

    public function demo(Request $request)
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $text = null;
        if ($request->isMethod('post')) {
            $text = $request->validate(['text' => 'required|string|max:16000'])['text'];
        }

        return view('discuss::ai', $this->sampleData($text, $request->query('sample')));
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

    private function thread(Request $request): ?int
    {
        $request->validate(['thread' => 'nullable|integer|min:1']);

        return $request->filled('thread') ? $request->integer('thread') : null;
    }

    public function show(Request $request, int $id)
    {
        $thread = $this->thread($request);
        $source = $this->assistant->snapshot($id, auth()->id(), false, $thread);
        abort_unless($source, 404);
        $jobs = AiJob::with('actionDrafts')->where('channel_id', $id)->where('requested_by', auth()->id())
            ->where('thread_root_id', $thread)->where('input_snapshot_hash', $source['hash'])->get()->keyBy(fn ($job) => $job->task_code->value);
        $results = $jobs->filter(fn ($job) => in_array($job->status->value, ['proposed', 'abstained'], true))->map(fn ($job) => $job->output_payload)->all();

        return view('discuss::ai', compact('id', 'source', 'jobs', 'results'));
    }

    public function run(Request $request, int $id)
    {
        $thread = $this->thread($request);
        $this->assistant->enqueue($id, auth()->id(), $thread);

        return redirect('/modules/discuss/ai/'.$id.($thread ? '?thread='.$thread : ''));
    }

    public function review(Request $request, int $id)
    {
        $data = $request->validate([
            'job' => 'required|integer|min:1', 'decision' => 'required|in:accepted,rejected',
            'reason' => 'nullable|string|max:255', 'draft' => 'nullable|integer|min:1',
        ]);
        $thread = $this->thread($request);
        $this->assistant->review($id, auth()->id(), $data + ['thread' => $thread]);

        return redirect('/modules/discuss/ai/'.$id.($thread ? '?thread='.$thread : ''));
    }
}
