<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Trợ lý Documents · ERP.Core</title>
<style>
:root{--accent:#087468;--tint:#e1f5ef;--line:#e0e5ed;--muted:#586479}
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
        <div><a href="/modules/discuss/ai/demo">Discuss</a>　<a class="badge" aria-current="page" href="/modules/documents/ai/demo">Documents</a></div>
    @else
        <a href="/modules/documents{{ $id ? '?document='.$id : '' }}">← Documents</a>
    @endif
    <span class="badge">AI thử nghiệm · Chạy cục bộ</span>
</nav>
<header>
    <h1>Phân tích tài liệu</h1>
    <p>{{ $source['title'] ?? 'Chọn một mẫu hoặc dán nội dung tài liệu của bạn.' }}</p>
    <small>Nhận diện bằng từ khóa và mẫu trường tiếng Việt. Chưa huấn luyện trên dữ liệu của nhóm.</small>
</header>
<div class="grid">
<div>
    @if(!$id)
    <section>
        <form method="post" action="/modules/documents/ai/demo?sample={{ $sample }}">
            @unless($standalone ?? false)
                @csrf
            @endunless
            <h2><label for="text">Văn bản mẫu</label></h2>
            <div class="samples">
                @foreach($examples as $key => $name)
                    <a href="/modules/documents/ai/demo?sample={{ $key }}" @if($sample === $key) aria-current="true" @endif>{{ $name }}</a>
                @endforeach
            </div>
            <small>Mỗi dòng một trường, ví dụ “Ngày lập: 28/12/2026”. Hỗ trợ hóa đơn, hợp đồng, biên bản và đơn mua hàng.</small>
            @if(($invalid ?? false) || (!($standalone ?? false) && $errors->has('text')))
                <p class="warning">Nhập nội dung từ 1 đến 16.000 ký tự.</p>
            @endif
            <textarea name="text" id="text" rows="9" required maxlength="16000">{{ $text }}</textarea>
            <div class="row"><button>Phân tích lại</button><a href="/modules/documents/ai/demo?sample={{ $sample }}">Khôi phục mẫu</a></div>
        </form>
        <p><small>Chế độ mẫu không tạo bản ghi trong ERP.</small></p>
    </section>
    @else
    <section>
        <h2>Phân tích riêng của bạn</h2>
        <p>Chỉ đọc tối đa 16.000 ký tự đầu của bản xem trước hiện hành.</p>
        <p><small>Chấp nhận chỉ lưu đánh giá. Tệp, thư mục và thông tin gốc vẫn giữ nguyên.</small></p>
        @if($jobs->isEmpty() || $jobs->contains(fn ($j) => in_array($j->status->value, ['failed', 'expired'])))
            <form method="post" action="/modules/documents/ai/{{ $id }}">@csrf<button>Phân tích ngay</button></form>
        @endif
        @if($jobs->contains(fn ($j) => in_array($j->status->value, ['queued', 'running'])))
            <p role="status" id="doc-ai-poll-status">Đang xử lý… <a href="/modules/documents/ai/{{ $id }}">Làm mới</a></p>
            <noscript><meta http-equiv="refresh" content="3;url=/modules/documents/ai/{{ $id }}"></noscript>
            <script>
            (() => {
              const statusEl = document.getElementById('doc-ai-poll-status');
              const url = '/modules/documents/ai/{{ $id }}/status';
              const delays = [2000, 3000, 5000];
              let tries = 0;
              const maxTries = 20;
              async function poll() {
                if (tries >= maxTries) {
                  if (statusEl) statusEl.textContent = 'Tác vụ đang chạy lâu hơn dự kiến. Vui lòng nhấn Làm mới để kiểm tra.';
                  return;
                }
                const delay = delays[Math.min(tries, delays.length - 1)];
                tries += 1;
                try {
                  const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                  if (res.ok) {
                    const data = await res.json();
                    if (!data.running) {
                      location.replace('/modules/documents/ai/{{ $id }}');
                      return;
                    }
                    if (statusEl && data.statuses) {
                      const summary = Object.entries(data.statuses).map(([k, v]) => `${k}: ${v}`).join(' · ');
                      statusEl.textContent = `Đang xử lý (${tries}/${maxTries})${summary ? ' — ' + summary : ''}…`;
                    }
                  }
                } catch (_) {}
                setTimeout(poll, delay);
              }
              setTimeout(poll, delays[0]);
            })();
            </script>
        @endif
        @if($jobs->contains(fn ($j) => $j->status->value === 'failed'))
            <p class="warning">Chưa thể xử lý. Hãy thử lại.</p>
        @endif
    </section>
    @endif
    <section class="sources">
        <h2>Nguồn đối chiếu</h2>
        <small>Chọn số dòng ở kết quả để xem nội dung gốc.</small>
        <div class="source">
            @foreach(explode("\n", $source['text']) as $line)
                <div class="line" id="s{{ $loop->iteration }}"><small>{{ $loop->iteration }}</small>{{ $line }}</div>
            @endforeach
        </div>
    </section>
</div>
<div aria-live="polite">
@if($id && $jobs->isEmpty())
<section><h2>Chưa có kết quả cho nội dung này</h2><p>Bấm “Phân tích ngay” để tạo đề xuất mới. Khi nội dung hoặc quyền thay đổi, kết quả cũ sẽ được ẩn.</p></section>
@endif
@if($kind = $results['DOC-AI-01'] ?? null)
<section>
    <div class="row"><h2>Phân loại và thư mục</h2><small>DOC-AI-01</small></div>
    @if(isset($kind['reason']))
        <p>{{ $kind['reason'] }}</p>
    @else
        <article>
            <span class="badge">{{ $kind['label'] }}</span>
            @foreach($kind['evidence'] as $line => $quote)
                <a class="ref" href="#s{{ $line }}" title="{{ $quote }}">Dòng {{ $line }}</a>
            @endforeach
            @if($kind['folder_id'])
                <p>Thư mục đề xuất <b>{{ $kind['candidates'][$kind['folder_id']] }}</b></p>
            @elseif($kind['candidates'])
                <p>Nhiều thư mục phù hợp. Bạn cần tự chọn nơi lưu.</p>
            @else
                <p>Chưa có thư mục phù hợp trong phạm vi của bạn.</p>
            @endif
        </article>
        @if($id)
            @include('documents::ai-review', ['job' => $jobs['DOC-AI-01']])
        @endif
    @endif
</section>
@endif
@if($metadata = $results['DOC-AI-02'] ?? null)
<section>
    <div class="row"><h2>Thông tin trích xuất</h2><small>DOC-AI-02</small></div>
    @if(isset($metadata['reason']))
        <p>{{ $metadata['reason'] }}</p>
    @else
        @foreach($metadata['fields'] as $field)
            <article class="row">
                <div>
                    <small>{{ $field['label'] }}</small><br>
                    <b>{{ is_array($field['value']) ? implode(' · ', $field['value']) : $field['value'] }}</b>
                </div>
                <div>
                    @foreach($field['sources'] as $span)
                        <a class="ref" href="#s{{ $span['line'] }}" title="{{ $span['quote'] }}">Dòng {{ $span['line'] }}</a>
                    @endforeach
                </div>
            </article>
        @endforeach
        @if($metadata['missing'])
            <p>Chưa xác định được {{ implode(', ', $metadata['missing']) }}.</p>
        @endif
        @foreach($metadata['warnings'] as $warning)<p class="warning">{{ $warning }}</p>@endforeach
        @if($id)
            @include('documents::ai-review', ['job' => $jobs['DOC-AI-02']])
        @endif
    @endif
</section>
@endif
</div>
</div>
</main>
</body>
</html>
