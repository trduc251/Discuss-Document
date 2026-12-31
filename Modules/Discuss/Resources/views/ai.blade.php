<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Trợ lý Discuss · ERP.Core</title>
<style>
:root{--accent:#5145bd;--tint:#eeecff;--line:#e0e5ed;--muted:#586479}
*{box-sizing:border-box}body{margin:0;background:#f6f8fb;color:#17263b;font:15px/1.55 "Segoe UI",Arial,sans-serif}
main{max-width:1180px;margin:auto;padding:24px}nav,.row,.review{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px}
nav{border-bottom:1px solid var(--line);padding-bottom:18px}a{color:var(--accent);text-decoration:none;font-weight:600}a:hover{text-decoration:underline}
header{margin:24px 0}h1,h2,p{margin:0}h1{font-size:clamp(24px,3vw,32px);letter-spacing:-.6px}h2{font-size:18px}
p{margin:6px 0}header p,small{color:var(--muted)}small,.badge,.ref{font-size:13px}.badge{display:inline-block;background:var(--tint);color:var(--accent);padding:3px 10px;border-radius:7px;font-weight:600;margin-right:6px}
.grid{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,6fr);gap:20px;align-items:start}
section{background:white;border:1px solid var(--line);padding:22px;border-radius:16px;margin-bottom:18px;box-shadow:0 4px 12px #17263b04}
main,article,section{overflow-wrap:anywhere}article{border-top:1px solid var(--line);padding:14px 0}article:last-child{padding-bottom:0}h2,.row:has(h2){margin-bottom:10px}.row h2{margin-bottom:0}
textarea,input,button{font:inherit;border-radius:9px}textarea,input{border:1px solid #cbd4e0;padding:10px;color:inherit;background:#fbfcff}
textarea{width:100%;display:block;margin:16px 0;resize:vertical;min-height:200px}button{cursor:pointer;background:var(--accent);color:white;font-weight:600;padding:9px 14px;border:0}
:focus-visible{outline:3px solid var(--accent);outline-offset:2px}button:hover{filter:brightness(.92)}button.quiet{background:var(--tint);color:var(--accent)}
.ref{display:inline-block;margin:0 4px;text-decoration:underline;text-underline-offset:3px}.line{padding:8px 5px;border-radius:6px;white-space:pre-wrap}
.line:target{background:var(--tint);box-shadow:inset 3px 0 var(--accent)}.line small{display:inline-block;min-width:28px;margin-right:7px}.review{margin-top:12px;font-size:14px}
.review input{flex:1;min-width:120px}.warning{color:#964700}.source{max-height:52vh;overflow:auto;margin-top:10px}
.samples{display:flex;gap:6px;flex-wrap:wrap;margin:10px 0}.samples a{font-size:13px;border:1px solid var(--line);padding:5px 9px;border-radius:8px}
.samples [aria-current]{background:var(--tint);border-color:var(--accent)}
@media(max-width:820px){.grid{grid-template-columns:minmax(0,1fr);gap:0}.grid>div:first-child{display:contents}.sources{order:1}main{padding:14px}section{padding:16px}}
</style>
</head>
<body>
<main>
<nav>
    @if($standalone ?? false)
        <div><a class="badge" aria-current="page" href="/modules/discuss/ai/demo">Discuss</a>　<a href="/modules/documents/ai/demo">Documents</a></div>
    @else
        <a href="/modules/discuss{{ $id ? '?channel='.$id : '' }}">← Discuss</a>
    @endif
    <span class="badge">{{ config('discuss.ai.engine') === 'model' ? 'AI tự huấn luyện · Offline' : 'AI baseline · Chạy cục bộ' }}</span>
</nav>
<header>
    <h1>Tóm tắt và tìm việc cần làm</h1>
    <p>{{ $source['title'] ?? 'Chọn một mẫu hoặc nhập hội thoại của bạn.' }}</p>
    <small>{{ config('discuss.ai.engine') === 'model' ? 'Suy luận offline bằng mô hình Python tự huấn luyện có checkpoint SHA-256, hiệu chỉnh nhiệt độ và cơ chế abstain.' : 'Chọn tin nổi bật bằng LexRank và nhận diện cam kết bằng quy tắc tiếng Việt.' }}</small>
</header>
<div class="grid">
<div>
    @if(!$id)
    <section>
        <form method="post" action="/modules/discuss/ai/demo?sample={{ $sample }}">
            @unless($standalone ?? false)
                @csrf
            @endunless
            <h2><label for="text">Hội thoại mẫu</label></h2>
            <div class="samples">
                @foreach($examples as $key => $name)
                    <a href="/modules/discuss/ai/demo?sample={{ $key }}" @if($sample === $key) aria-current="true" @endif>{{ $name }}</a>
                @endforeach
            </div>
            <small>Mỗi dòng một tin, ví dụ “An: Mình sẽ gửi báo cáo trước 16h ngày mai.” Đọc tối đa 40 tin đầu tiên.</small>
            @if(($invalid ?? false) || (!($standalone ?? false) && $errors->has('text')))
                <p class="warning">Nhập nội dung từ 1 đến 16.000 ký tự.</p>
            @endif
            <textarea name="text" id="text" rows="9" required maxlength="16000">{{ $text }}</textarea>
            <div class="row"><button>Phân tích lại</button><a href="/modules/discuss/ai/demo?sample={{ $sample }}">Khôi phục mẫu</a></div>
        </form>
        <p><small>Chế độ mẫu không tạo bản ghi trong ERP.</small></p>
    </section>
    @else
    <section>
        <h2>Phân tích riêng của bạn</h2>
        @php($thread = $source['thread'] ?? null)
        @php($aiUrl = '/modules/discuss/ai/'.$id.($thread ? '?thread='.$thread : ''))
        @if($thread)
            <p>Luồng #{{ $thread }} gồm tin gốc và tối đa 39 câu trả lời trực tiếp gần nhất.</p>
            <a href="/modules/discuss?channel={{ $id }}&amp;around={{ $thread }}#m{{ $thread }}">Xem trong kênh</a>
        @else
            <p>Chỉ đọc tối đa 40 tin nhắn văn bản gần nhất trong kênh.</p>
        @endif
        <small>Giờ Việt Nam (UTC+7). {{ config('discuss.ai.engine') === 'model' ? 'Hiển thị độ tin cậy đã hiệu chỉnh nhiệt độ khi có từ mô hình.' : 'Đề xuất chưa có điểm tin cậy đã hiệu chuẩn.' }}</small>
        <p><small>Chấp nhận chỉ lưu đánh giá. Hệ thống không giao việc hoặc gửi tin nhắn.</small></p>
        @if($jobs->isEmpty() || $jobs->contains(fn ($j) => in_array($j->status->value, ['failed', 'expired'])))
            <form method="post" action="{{ $aiUrl }}">@csrf<button>Phân tích ngay</button></form>
        @endif
        @if($jobs->contains(fn ($j) => in_array($j->status->value, ['queued', 'running'])))
            <p role="status">Đang xử lý… <a href="{{ $aiUrl }}">Làm mới</a></p>
            @if(request()->integer('wait') < 15)
            <script>
              const next = new URL(location.href);
              next.searchParams.set('wait', '{{ max(0, request()->integer('wait')) + 1 }}');
              setTimeout(() => location.replace(next.href), 2000);
            </script>
            @endif
        @endif
        @if($jobs->contains(fn ($j) => $j->status->value === 'failed'))
            <p class="warning">Chưa thể xử lý. Hãy thử lại.</p>
        @endif
    </section>
    @endif
    <section class="sources">
        <h2>Nguồn đối chiếu</h2>
        <small>Chọn mã tin nhắn ở kết quả để xem nội dung gốc.</small>
        <div class="source">
            @forelse($source['messages'] as $message)
                <div class="line" id="s{{ $message->id }}"><small>#{{ $message->id }}</small><b>{{ $source['names'][$message->author_id] ?? 'Thành viên cũ' }}</b>　{{ $message->body }}</div>
            @empty
                <p>Kênh chưa có tin nhắn.</p>
            @endforelse
        </div>
    </section>
</div>
<div aria-live="polite">
@if($id && $jobs->isEmpty())
<section><h2>Chưa có kết quả cho nội dung này</h2><p>Bấm “Phân tích ngay” để tạo đề xuất mới. Khi nội dung hoặc quyền thay đổi, kết quả cũ sẽ được ẩn.</p></section>
@endif
@if($summary = $results['DSC-AI-01'] ?? null)
<section>
    <div class="row"><h2>Tóm tắt thảo luận</h2><small>DSC-AI-01</small></div>
    @if(isset($summary['reason']))
        <p class="warning">{{ $summary['reason'] }}</p>
    @else
        @foreach($summary['items'] as $note)
            <article>
                <span class="badge">{{ $note['kind'] }}</span>
                @if(isset($note['confidence']))<span class="badge" title="Độ tin cậy dự đoán">{{ number_format((float) $note['confidence'] * 100, 1) }}%</span>@endif
                <b>{{ $source['names'][$note['author_id']] ?? 'Thành viên cũ' }}</b>
                @foreach($note['message_ids'] as $ref)<a class="ref" href="#s{{ $ref }}">#{{ $ref }}</a>@endforeach
                <p>{{ $note['quote'] }}</p>
            </article>
        @endforeach
        @if($id)
            <small>Đến {{ $jobs['DSC-AI-01']->cutoff_at->setTimezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') }}@if($jobs['DSC-AI-01']->model_version) · {{ $jobs['DSC-AI-01']->model_version }}@endif</small>
            @include('discuss::ai-review', ['job' => $jobs['DSC-AI-01'], 'status' => $summary['decision_status'] ?? 'pending', 'draft' => null])
        @endif
    @endif
</section>
@endif
@if($actions = $results['DSC-AI-02'] ?? null)
<section>
    <div class="row"><h2>Việc cần làm</h2><small>DSC-AI-02</small></div>
    @php($labels = ['proposed'=>'Đề nghị','agreed'=>'Đã nhận','updated'=>'Đã đổi','cancelled'=>'Đã hủy','done'=>'Đã xong'])
    @if(isset($actions['reason']))
        <p class="warning">{{ $actions['reason'] }}</p>
    @else
        @php($items = $id ? $jobs['DSC-AI-02']->actionDrafts->sortBy('id')->values() : $actions['items'])
        @foreach($items as $item)
            @php($state = $id ? $item->detected_status->value : $item['detected_status'])
            @php($itemConf = $id ? $item->confidence : ($item['confidence'] ?? null))
            <article>
                <span class="badge">{{ $labels[$state] }}</span>
                @if($itemConf !== null)<span class="badge" title="Độ tin cậy dự đoán">{{ number_format((float) $itemConf * 100, 1) }}%</span>@endif
                @foreach($item['source_message_ids'] as $ref)<a class="ref" href="#s{{ $ref }}">#{{ $ref }}</a>@endforeach
                <p><b>{{ $item['title'] }}</b></p>
                <small>{{ $source['names'][$item['owner_id']] ?? 'Chưa rõ người nhận' }} ·
                    {{ $item['due_at'] ? 'Hạn '.\Carbon\Carbon::parse($item['due_at'])->format('H:i d/m/Y') : 'Chưa xác định hạn' }}</small>
                @if($id)
                    @include('discuss::ai-review', ['job' => $jobs['DSC-AI-02'], 'status' => $item->decision_status->value, 'draft' => $item->id])
                @endif
            </article>
        @endforeach
    @endif
</section>
@endif
</div>
</div>
</main>
</body>
</html>
