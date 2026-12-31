<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $doc->title }} · Chia sẻ Documents</title>
<style>
:root{--accent:#087468;--soft:#e1f5ee;--line:#e1e5ec;--muted:#697387;--ink:#20293d}
*{box-sizing:border-box}
body{margin:0;background:#f6f7fa;color:var(--ink);font:15px/1.5 "Segoe UI",sans-serif}
header,.spread,.brand{display:flex;align-items:center;gap:10px}
header,.spread{justify-content:space-between;flex-wrap:wrap}
header{background:white;border-bottom:1px solid var(--line);padding:14px 4vw}
.brand{font-weight:720;font-size:20px;letter-spacing:-.5px;color:var(--ink);text-decoration:none}
.mark{display:flex;align-items:center;justify-content:center;color:white;background:var(--accent);width:36px;height:36px;border-radius:11px;flex-shrink:0}
main{width:92%;max-width:960px;margin:28px auto}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:24px;box-shadow:0 3px 9px #26325004}
h1,h2,p{margin:0;overflow-wrap:anywhere}
h1{font-size:22px}.hint,small{color:var(--muted);font-size:13px}
.tag{font-size:12px;padding:3px 9px;background:var(--soft);color:var(--accent);border-radius:7px;font-weight:600}
.btn{display:inline-block;font:inherit;font-size:14px;font-weight:600;border:1px solid var(--accent);background:var(--accent);color:#fff;border-radius:9px;padding:9px 14px;text-decoration:none}
.btn:hover{filter:brightness(1.08)}
pre{background:#f8f9fb;padding:16px;font:14px/1.6 Consolas,monospace;max-height:520px;overflow:auto;border-radius:9px;white-space:pre-wrap;overflow-wrap:anywhere}
.md-preview{background:#f8f9fb;padding:16px;border-radius:9px;max-height:520px;overflow:auto;overflow-wrap:anywhere}
.md-preview table{border-collapse:collapse;width:100%;margin:8px 0}.md-preview th,.md-preview td{border:1px solid var(--line);padding:6px 8px;text-align:left}
.md-preview code{background:#edf0f4;padding:1px 4px;border-radius:4px;font:13px Consolas,monospace}.md-preview pre code{background:transparent;padding:0}
.meta{margin:12px 0 18px;padding:12px 14px;background:#f8f9fb;border-radius:10px}
</style>
</head>
<body>
<header>
<a class="brand" href="/modules/documents"><span class="mark">▤</span>Documents</a>
<small>{{ auth()->user()->email }}</small>
</header>
<main>
<div class="card">
<div class="spread">
<h1>{{ $doc->title }}</h1>
<span class="tag">Liên kết chia sẻ · V{{ $version->version_no }}</span>
</div>
<div class="meta spread">
<div>
<p>{{ $version->original_filename }} · {{ number_format($version->size_bytes/1024,1) }} KB</p>
<p class="hint">Hết hạn: {{ $link->expires_at ? $link->expires_at->format('H:i d/m/Y') : 'Không giới hạn' }} · Quyền: {{ $canDownload ? 'Xem & tải xuống' : 'Chỉ xem' }} @if (isset($link->access_count)) · {{ (int) $link->access_count }} lượt xem @endif</p>
</div>
@if ($canDownload && empty($needsPassword))
<a class="btn" href="{{ url()->current() }}?download=1">↓ Tải bản gốc</a>
@endif
</div>
@if (! empty($needsPassword))
  @if ($errors->any())
    <div role="alert" style="margin-bottom:12px;padding:10px 12px;border-radius:9px;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;font-size:13px">{{ $errors->first() }}</div>
  @endif
  <form method="post" action="/modules/documents/s/{{ $token }}/unlock" style="display:grid;gap:10px;max-width:380px;padding:16px;background:#f8f9fb;border:1px solid var(--line);border-radius:10px">@csrf
    <h2 style="font-size:16px">Liên kết được bảo vệ bằng mật khẩu</h2>
    <p class="hint">Vui lòng nhập mật khẩu do chủ sở hữu tài liệu cung cấp để xem trước hoặc tải xuống.</p>
    <input type="password" name="password" required maxlength="64" placeholder="Nhập mật khẩu liên kết" autocomplete="current-password" style="padding:9px 12px;border:1px solid var(--line);border-radius:8px;font:inherit">
    <button class="btn" type="submit" style="cursor:pointer;width:fit-content">Mở khóa tài liệu</button>
  </form>
@elseif ($preview!==null)
@if($renderedPreview!==null)
<div class="md-preview">{!! $renderedPreview !!}</div>
@else
<pre>{{ $preview }}</pre>
@endif
<small>Xem trước an toàn ({{ $renderedPreview!==null ? 'Markdown đã lọc XSS & chặn ảnh ngoài' : 'văn bản gốc' }}), tối đa 16.000 ký tự.</small>
@else
<p class="hint">{{ $version->render_error ?: 'Không có bản xem trước cho tệp này.' }}</p>
@endif
</div>
</main>
</body>
</html>
