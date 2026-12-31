<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Documents · ERP.Core</title>
<style>
:root{
  --accent:#087468;--accent-hover:#065f55;--soft:#e1f5ee;--soft-2:#eef8f5;
  --line:#dce3ed;--line-soft:#edf1f6;--bg:#f3f6fa;--card:#ffffff;
  --ink:#182233;--muted:#5c697d;--danger:#b4232c;--danger-soft:#fff1f2;
  --warn:#9a5b08;--warn-soft:#fff8e8;--info:#1d4ed8;--info-soft:#eff6ff;
  --radius:14px;--shadow:0 2px 12px rgba(24,35,56,.05);
}
*{box-sizing:border-box}
html,body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.52 "Segoe UI",system-ui,-apple-system,sans-serif}
a{color:var(--accent);text-decoration:none}
a:hover{text-decoration:underline}
a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
h1,h2,h3,h4,p{margin:0;overflow-wrap:anywhere}
h1{font-size:21px;letter-spacing:-.3px;font-weight:720}
h2{font-size:15px;font-weight:700}
h3{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted);font-weight:700}
small,.hint,time{color:var(--muted);font-size:12.5px}
hr{border:0;border-top:1px solid var(--line-soft);margin:14px 0}
form{margin:0}

/* Topbar */
.topbar{background:#fff;border-bottom:1px solid var(--line);padding:10px 20px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;position:sticky;top:0;z-index:25;box-shadow:0 1px 4px rgba(15,23,42,.03)}
.brand{display:flex;align-items:center;gap:10px;font-weight:760;font-size:17.5px;color:var(--ink);letter-spacing:-.35px}
.mark{width:34px;height:34px;border-radius:10px;background:linear-gradient(135deg,#087468,#0d9488);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0}
.badge-top{font-size:11px;font-weight:650;padding:2px 8px;border-radius:99px;background:var(--soft);color:var(--accent)}
.nav{display:flex;align-items:center;gap:6px;flex-wrap:wrap;font-size:13px;color:var(--muted)}
.nav-link{padding:6px 10px;border-radius:8px;color:var(--muted);font-weight:600;transition:background .15s,color .15s}
.nav-link:hover{background:var(--soft-2);color:var(--accent);text-decoration:none}
.nav-link.current{background:var(--soft);color:var(--accent)}
.nav-user{padding:4px 10px;border-left:1px solid var(--line);color:var(--muted);font-size:12.5px}

/* Layout */
.layout{max-width:1620px;margin:16px auto;padding:0 16px;display:grid;grid-template-columns:272px minmax(0,1fr);gap:16px;align-items:start}
.layout.has-doc{grid-template-columns:252px minmax(0,1fr) 368px}
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);box-shadow:var(--shadow);min-width:0}
.sidebar{padding:14px;position:sticky;top:68px;max-height:calc(100vh - 84px);overflow-y:auto}
.workspace{overflow:hidden;padding:18px 22px}
.inspector{padding:14px;position:sticky;top:68px;max-height:calc(100vh - 84px);overflow-y:auto}

/* Controls */
.row{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.spread{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.stack{display:grid;gap:8px;margin:8px 0}
.grow{flex:1;min-width:120px}
input,button,textarea,select,.btn{font:inherit;font-size:13px;border:1px solid #cbd5e1;background:#fff;border-radius:9px;padding:7px 11px;color:inherit;max-width:100%;min-width:0;transition:border-color .15s,background .15s,color .15s}
input:focus,textarea:focus,select:focus{border-color:var(--accent)}
button,.btn{cursor:pointer;font-weight:600;display:inline-flex;align-items:center;justify-content:center;gap:5px;white-space:nowrap}
button:hover,.btn:hover{background:var(--soft-2);color:var(--accent);text-decoration:none}
button:disabled{opacity:.55;cursor:not-allowed}
.btn-primary{background:var(--accent);color:#fff;border-color:var(--accent)}
.btn-primary:hover{background:var(--accent-hover);color:#fff}
.btn-danger{color:var(--danger);border-color:#f2c6c9;background:#fff}
.btn-danger:hover{background:var(--danger-soft);color:var(--danger)}
.btn-quiet{border:0;background:transparent;color:var(--accent);padding:4px 6px;font-size:12.5px}
.btn-sm{padding:5px 9px;font-size:12px;border-radius:7px}
summary{cursor:pointer;font-size:13px;font-weight:650;color:var(--accent);padding:5px 0}

/* Navigation items & tags */
.nav-item{display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:9px;color:var(--ink);font-size:13.5px;margin:2px 0;overflow-wrap:anywhere;transition:background .12s}
.nav-item:hover,.nav-item.on{background:var(--soft);color:var(--accent);text-decoration:none}
.nav-item.on{font-weight:650}
.count{margin-left:auto;font-size:11px;font-weight:700;padding:1px 7px;border-radius:99px;background:#edf1f6;color:var(--muted)}
.nav-item.on .count{background:var(--accent);color:#fff}
.tag{display:inline-flex;align-items:center;gap:4px;font-size:11.5px;font-weight:650;padding:2px 8px;border-radius:7px;background:var(--soft);color:var(--accent)}
.tag-warn{background:var(--warn-soft);color:var(--warn)}
.tag-danger{background:var(--danger-soft);color:var(--danger)}
.tag-info{background:var(--info-soft);color:var(--info)}
.tag-muted{background:#eef1f6;color:var(--muted)}

/* Banners */
.notice{padding:10px 20px;font-size:13px;border-bottom:1px solid var(--line)}
.notice-error{background:var(--danger-soft);color:var(--danger);font-weight:600}
.notice-ok{background:var(--soft);color:var(--accent);font-weight:600}
.notice-warn{background:var(--warn-soft);color:var(--warn);border:1px solid #f3d79d;border-radius:10px;margin:10px 0}
.notice-link{background:var(--info-soft);color:var(--info);border:1px solid #bfdbfe;border-radius:10px;margin:10px 0;word-break:break-all}

/* Panels & lists */
.panel{border:1px solid var(--line);border-radius:12px;padding:13px;margin:10px 0;background:#fff}
.panel-soft{background:#f8fafc}
.doc-row{display:flex;align-items:center;gap:12px;padding:12px 10px;border-bottom:1px solid var(--line-soft);border-radius:9px;transition:background .12s}
.doc-row:hover{background:#f8fafc}
.doc-row:last-child{border-bottom:0}
.doc-icon{width:38px;height:38px;border-radius:10px;background:var(--soft);color:var(--accent);display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0}
.breadcrumb{display:flex;align-items:center;gap:6px;flex-wrap:wrap;font-size:12.5px;color:var(--muted);margin-bottom:8px}
.empty{text-align:center;padding:56px 18px;color:var(--muted)}
.empty .mark{width:50px;height:50px;font-size:22px;margin:0 auto 12px}

/* Markdown & source viewer */
.viewer-tabs{display:flex;gap:6px;border-bottom:1px solid var(--line);margin:12px 0 10px;padding-bottom:8px;flex-wrap:wrap}
.md-body,.md-preview{padding:16px 18px;background:#fcfdfe;border:1px solid var(--line-soft);border-radius:10px;overflow:auto;max-height:620px;line-height:1.65;overflow-wrap:anywhere}
.md-body h1,.md-body h2,.md-body h3,.md-preview h1,.md-preview h2,.md-preview h3{margin:12px 0 6px;text-transform:none;letter-spacing:0;color:var(--ink)}
.md-body p,.md-preview p{margin:6px 0}
.md-body blockquote,.md-preview blockquote{margin:8px 0;padding:6px 12px;border-left:3px solid var(--accent);background:#f3f7f6;color:#3d4b5f}
.md-preview pre,.md-code{background:#18212f;color:#e5edf7;padding:12px;border-radius:8px;overflow:auto;font:12.5px/1.55 Consolas,monospace}
.md-preview code{background:#eef1f6;padding:1px 5px;border-radius:5px;font:12.5px Consolas,monospace}
.md-preview pre code{background:transparent;padding:0;color:inherit}
.md-preview table,.md-table{border-collapse:collapse;width:100%;font-size:12.5px;margin:8px 0}
.md-preview th,.md-preview td,.md-table th,.md-table td{border:1px solid var(--line);padding:6px 8px;text-align:left}
.md-preview th,.md-table th{background:#f3f6fa}
.src-view{background:#f8fafc;border:1px solid var(--line-soft);border-radius:10px;max-height:620px;overflow:auto;font:12.5px/1.6 Consolas,monospace}
.src-line{display:grid;grid-template-columns:46px minmax(0,1fr);padding:1px 8px;scroll-margin-top:90px}
.src-line:target{background:#fff3c4}
.src-no{color:#8a96a8;text-align:right;padding-right:10px;user-select:none}
.src-txt{white-space:pre-wrap;overflow-wrap:anywhere}
.diff-table{width:100%;border-collapse:collapse;font:12px/1.5 Consolas,monospace}
.diff-table td{padding:2px 8px;border-bottom:1px solid #f1f4f8;vertical-align:top;white-space:pre-wrap;overflow-wrap:anywhere}
.diff-added{background:#ecfdf3;color:#14532d}
.diff-removed{background:#fef2f2;color:#7f1d1d}
.split{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:12px}
.workspace > pre{background:#f8fafc;border:1px solid var(--line-soft);padding:12px;border-radius:9px;max-height:420px;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere;font:12.5px/1.55 Consolas,monospace;margin:6px 0}

/* Inspector tabs */
  .tab-bar{display:grid;grid-template-columns:repeat(3,1fr);gap:4px;margin-bottom:10px}
  .tab-radio{position:absolute;opacity:0;pointer-events:none}
  .tab-btn{padding:6px 4px;font-size:11.5px;border-radius:8px;border:1px solid var(--line);background:#f8fafc;color:var(--muted);cursor:pointer;text-align:center;font-weight:650;user-select:none}
  .tab-btn:hover{background:var(--soft-2);color:var(--accent)}
  .tab-pane{display:none}
  #t-classify:checked ~ .tab-bar label[for="t-classify"],
  #t-metadata:checked ~ .tab-bar label[for="t-metadata"],
  #t-share:checked ~ .tab-bar label[for="t-share"],
  #t-versions:checked ~ .tab-bar label[for="t-versions"],
  #t-manage:checked ~ .tab-bar label[for="t-manage"],
  #t-audit:checked ~ .tab-bar label[for="t-audit"]{background:var(--accent);color:#fff;border-color:var(--accent)}
  #t-classify:checked ~ #tab-classify,
  #t-metadata:checked ~ #tab-metadata,
  #t-share:checked ~ #tab-share,
  #t-versions:checked ~ #tab-versions,
  #t-manage:checked ~ #tab-manage,
  #t-audit:checked ~ #tab-audit{display:block}
.meta-row{display:grid;gap:4px;padding:8px 0;border-bottom:1px solid var(--line-soft)}
.meta-row:last-child{border-bottom:0}

@media(max-width:1180px){
  .layout,.layout.has-doc{grid-template-columns:236px minmax(0,1fr)}
  .sidebar{position:static;max-height:none}
  .inspector{grid-column:1 / -1;position:static;max-height:none}
}
@media(max-width:820px){
  .layout,.layout.has-doc{grid-template-columns:1fr;padding:0 10px;margin:10px auto}
  .topbar{padding:10px 12px}
  .nav-user{border-left:0;padding-left:0}
  .workspace{padding:14px}
  input,select,textarea{font-size:15px}
}
</style>
</head>
<body>
<header class="topbar">
  <a class="brand" href="/modules/documents">
    <span class="mark" aria-hidden="true">▤</span>
    <span>Documents</span>
    <span class="badge-top">7 luồng + 2 AI</span>
  </a>
  <nav class="nav" aria-label="Điều hướng ERP">
    <a class="nav-link" href="/">Ứng dụng</a>
    <a class="nav-link" href="/modules/discuss">Discuss</a>
    <a class="nav-link current" href="/modules/documents">Documents</a>
    <a class="nav-link" href="/modules/documents/ai/demo">AI Demo</a>
    <a class="nav-link" href="/modules/documents/examples">Bài mẫu</a>
    <span class="nav-user">{{ auth()->user()->email }}</span>
    <form method="post" action="/logout">@csrf<button class="btn-quiet">Đăng xuất</button></form>
  </nav>
</header>

@if ($errors->any())
  <div role="alert" class="notice notice-error">{{ $errors->first() }}</div>
@endif
@if (session('status'))
  <div role="status" class="notice notice-ok">{{ session('status') }}</div>
@endif
@php $freshShareUrl = session('new_share_link') ?? session('share_link_url'); @endphp
@if ($freshShareUrl)
  <div class="layout" style="margin-bottom:0">
    <div class="notice notice-link spread" style="grid-column:1/-1;padding:12px 16px">
      <div class="grow">
        <strong>Liên kết chia sẻ mới (chỉ hiển thị một lần):</strong>
        <input type="text" readonly value="{{ $freshShareUrl }}" aria-label="Liên kết chia sẻ mới" style="width:100%;margin-top:6px;background:#fff;color:var(--ink)">
      </div>
    </div>
  </div>
@endif

<main class="layout {{ $document ? 'has-doc' : '' }}">
  @include('documents::partials.sidebar')

  <section class="card workspace">
    @if ($document)
      <div class="breadcrumb">
        <a href="/modules/documents">← Thư viện</a>
        @foreach ($breadcrumb as $bc)
          <span>›</span>
          <a href="?folder={{ $bc->id }}">{{ $bc->name }}</a>
        @endforeach
      </div>

      <div class="spread" style="margin-bottom:10px">
        <div>
          <h1>{{ $document->title }}</h1>
          <p class="hint">
            Mã: <code>{{ substr($document->code, 0, 12) }}</code>
            · {{ $owner ? ($folders->get($document->folder_id)?->name ?? '—') : 'Quyền đọc và tải các phiên bản' }}
            · Bản ghi #v{{ $document->row_version }}
          </p>
        </div>
        <div class="row">
          @if ($document->doc_type_code)<span class="tag tag-info">{{ $document->doc_type_code }}</span>@endif
          @if ($document->retention_hold)<span class="tag tag-warn">Retention Hold</span>@endif
          <span class="tag">{{ $owner ? 'Của tôi' : 'Được chia sẻ' }}</span>
        </div>
      </div>

      <div class="panel panel-soft">
        <div class="spread">
          <div>
            <h2>
              Phiên bản {{ $selected->version_no }}
              @if ($document->current_version_id == $selected->id)
                <span class="tag">Hiện hành</span>
              @else
                <span class="tag tag-muted">Lịch sử</span>
              @endif
            </h2>
            <p class="hint">
              {{ $selected->original_filename }}
              · {{ number_format($selected->size_bytes / 1024, 1) }} KB
              · {{ $selected->created_at?->format('H:i d/m/Y') }}
              @if ($selected->change_note) · {{ $selected->change_note }} @endif
            </p>
          </div>
          <a class="btn btn-primary btn-sm" href="/modules/documents/versions/{{ $selected->id }}">↓ Tải bản gốc</a>
        </div>

        <details style="margin-top:6px">
          <summary>Thông tin toàn vẹn tệp & Parser</summary>
          <p class="hint">SHA-256: <code>{{ $selected->sha256 }}</code></p>
          <p class="hint">MIME: {{ $selected->mime_type }} · Storage: {{ $selected->storage_status->value }} · Render: {{ $selected->render_status->value }} · Parser: {{ $selected->parser_version ?? '—' }}</p>
        </details>
      </div>

      @if (! empty($selected->warning_flags_json))
        <div class="notice notice-warn" style="padding:10px 14px">
          <strong>Cảnh báo xử lý nội dung:</strong>
          @foreach ($selected->warning_flags_json as $flag)
            <span class="tag tag-warn">
              @switch($flag)
                @case('sanitized_html') Đã vô hiệu HTML/script nguy hiểm @break
                @case('needs_ocr') Cần OCR / đối chiếu file gốc @break
                @case('short_text') Văn bản rất ngắn @break
                @case('encoding_symbols') Phát hiện ký tự lỗi bảng mã @break
                @default {{ $flag }}
              @endswitch
            </span>
          @endforeach
        </div>
      @endif

      @if ($preview !== null)
        <div class="viewer-tabs">
          <a class="btn btn-sm {{ $viewMode === 'preview' ? 'btn-primary' : '' }}" href="?document={{ $document->id }}&version={{ $selected->id }}&view=preview">Bản xem an toàn</a>
          <a class="btn btn-sm {{ $viewMode === 'source' ? 'btn-primary' : '' }}" href="?document={{ $document->id }}&version={{ $selected->id }}&view=source">Văn bản đánh số dòng</a>
          @if ($compare !== null)
            <a class="btn btn-sm {{ $viewMode === 'diff' ? 'btn-primary' : '' }}" href="?document={{ $document->id }}&version={{ $selected->id }}&view=diff">So sánh Diff (V{{ $selected->version_no }} ↔ Hiện hành)</a>
          @endif
        </div>

        @if ($viewMode === 'source')
          <div class="src-view">
            @foreach ($numberedLines as $row)
              <div class="src-line" id="src-line-{{ $row['line'] }}">
                <span class="src-no">{{ $row['line'] }}</span>
                <span class="src-txt">{{ $row['text'] }}</span>
              </div>
            @endforeach
          </div>
        @elseif ($viewMode === 'diff' && $compare !== null)
          <div class="panel" style="padding:0;overflow:auto;max-height:580px">
            <table class="diff-table">
              @foreach ($diffRows as $dr)
                <tr class="{{ $dr['type'] === 'added' ? 'diff-added' : ($dr['type'] === 'removed' ? 'diff-removed' : '') }}">
                  <td style="width:42px;color:#8a96a8">{{ $dr['old_line'] ?? '' }}</td>
                  <td style="width:42px;color:#8a96a8">{{ $dr['new_line'] ?? '' }}</td>
                  <td style="width:18px">{{ $dr['type'] === 'added' ? '+' : ($dr['type'] === 'removed' ? '−' : ' ') }}</td>
                  <td>{{ $dr['content'] }}</td>
                </tr>
              @endforeach
            </table>
          </div>
        @else
          @if ($renderedPreview !== null)
            <div class="md-preview">{!! $renderedPreview !!}</div>
          @else
            <pre>{{ $preview }}</pre>
          @endif
          <small class="hint" style="display:block;margin-top:6px">
            {{ $renderedPreview !== null ? 'Markdown GFM đã lọc XSS và chặn ảnh ngoài.' : 'Bản xem văn bản thuần an toàn.' }} Tối đa 16.000 ký tự.
          </small>
        @endif

        @if ($compare !== null && $viewMode !== 'diff')
          <hr>
          <h3 style="margin-bottom:6px">So sánh nhanh với phiên bản hiện hành</h3>
          @if ($renderedCompare !== null)
            <div class="md-preview">{!! $renderedCompare !!}</div>
          @else
            <pre>{{ $compare }}</pre>
          @endif
        @endif
      @else
        <div class="panel panel-soft">
          <p class="hint">{{ $selected->render_error ?: 'Tệp đang chờ xử lý nền hoặc không hỗ trợ xem trước trực tiếp. Bạn vẫn có thể tải bản gốc ở trên.' }}</p>
        </div>
      @endif
    @else
      <div class="breadcrumb">
        <a href="/modules/documents">Thư viện</a>
        @foreach ($breadcrumb as $bc)
          <span>›</span>
          <a href="?folder={{ $bc->id }}">{{ $bc->name }}</a>
        @endforeach
      </div>

      <div class="spread" style="margin-bottom:12px">
        <div class="row">
          <h1>
            @if ($folder)
              {{ $folder->name }}
            @elseif ($trashed)
              Thùng rác
            @elseif ($archived)
              Đã lưu trữ
            @elseif ($scope === 'shared')
              Được chia sẻ với tôi
            @else
              Tất cả tài liệu
            @endif
          </h1>
          @if ($folder)
            <span class="tag {{ $folder->visibility->value === 'public' ? 'tag-info' : 'tag-muted' }}">
              {{ $folder->visibility->value === 'public' ? 'Công khai' : 'Giới hạn' }}
            </span>
            @if ($folder->inherit_acl)
              <span class="tag">Kế thừa ACL</span>
            @endif
          @endif
        </div>

        <form method="get" class="row">
          @if ($folder)<input type="hidden" name="folder" value="{{ $folder->id }}">@endif
          @if ($scope)<input type="hidden" name="scope" value="{{ $scope }}">@endif
          <input type="search" name="q" placeholder="Tìm theo tên, mã, tên tệp..." value="{{ request('q') }}">
          <select name="doc_type" aria-label="Loại tài liệu">
            <option value="">Mọi loại</option>
            @foreach (['invoice' => 'Hóa đơn', 'purchase_order' => 'Đơn mua', 'contract' => 'Hợp đồng', 'meeting_minutes' => 'Biên bản', 'hr_policy' => 'Nhân sự', 'technical_spec' => 'Kỹ thuật'] as $k => $lbl)
              <option value="{{ $k }}" @selected(request('doc_type') === $k)>{{ $lbl }}</option>
            @endforeach
          </select>
          <button>Lọc</button>
        </form>
      </div>

      @php
        $tree = $folders->groupBy(fn ($f) => (string) ($f->parent_id ?? ''));
        $folderOptions = collect();
        $walkOpts = function ($id) use (&$walkOpts, $tree, $folderOptions) {
            foreach ($tree->get((string) $id, []) as $node) {
                $folderOptions->push($node);
                $walkOpts($node->id);
            }
        };
        $walkOpts('');
      @endphp

      @if (count($ownedFolders) && ! $scope && (! $folder || $folderOwner))
        <details class="panel panel-soft" @if (! $documents->count() && ! request('q')) open @endif>
          <summary>＋ Tải tài liệu mới (DOC-MF-02)</summary>
          <form method="post" class="stack" enctype="multipart/form-data" action="/modules/documents/upload">@csrf
            <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
            <div class="row">
              <input class="grow" name="title" placeholder="Tiêu đề tài liệu" maxlength="255" required>
              <select class="grow" name="folder" aria-label="Thư mục" required>
                @foreach ($folderOptions->where('owner_id', auth()->id()) as $f)
                  <option value="{{ $f->id }}" @selected($folder?->id == $f->id)>{{ str_repeat('· ', $f->depth).$f->name }}</option>
                @endforeach
              </select>
              <select name="visibility" aria-label="Phạm vi quyền">
                <option value="inherit">Theo thư mục</option>
                <option value="restricted">Riêng tư</option>
                <option value="public">Công khai</option>
              </select>
            </div>
            <div class="row">
              <input class="grow" type="file" aria-label="Tệp" name="file" accept=".md,.txt,.csv,.json,.docx,.pdf,.png,.jpg,.jpeg" required>
              <button class="btn-primary">Tải lên</button>
            </div>
            <small>Hỗ trợ TXT, MD, CSV, JSON, DOCX, PDF, PNG, JPG · tối đa 10 MB · Parse chạy nền an toàn.</small>
          </form>
        </details>
      @endif

      @if ($trashed && $trashedFolders->count())
        <div class="panel panel-soft">
          <h3>Thư mục trong thùng rác</h3>
          @foreach ($trashedFolders as $tf)
            <div class="doc-row">
              <div class="doc-icon">▱</div>
              <div class="grow">
                <b>{{ $tf->name }}</b>
                <p class="hint">Đã đưa vào thùng rác {{ $tf->trashed_at?->format('d/m/Y H:i') }}</p>
              </div>
              <form method="post" action="/modules/documents/folders/{{ $tf->id }}/restore">@csrf
                <button class="btn-sm">Khôi phục</button>
              </form>
            </div>
          @endforeach
        </div>
      @endif

      @forelse ($documents as $doc)
        <div class="doc-row">
          <div class="doc-icon" aria-hidden="true">▤</div>
          <div class="grow">
            @if ($archived || $trashed)
              <b>{{ $doc->title }}</b>
            @else
              <a href="?document={{ $doc->id }}"><b>{{ $doc->title }}</b></a>
            @endif
            <p class="hint">
              {{ $doc->currentVersion?->original_filename }}
              · {{ $doc->folder?->name ?? '—' }}
              · {{ $doc->updated_at->format('d/m/Y H:i') }}
              @if ($doc->trash_reason) · Lý do: {{ $doc->trash_reason }} @endif
            </p>
          </div>
          <div class="row">
            @if ($doc->doc_type_code)<span class="tag tag-info">{{ $doc->doc_type_code }}</span>@endif
            @if ($doc->retention_hold)<span class="tag tag-warn">Retention Hold</span>@endif
            @if ($doc->status->value === 'pending_purge')<span class="tag tag-danger">Chờ xóa</span>@endif
            <span class="tag">V{{ $doc->currentVersion?->version_no }}</span>
            @if ($archived)
              <form method="post" action="/modules/documents/archive">@csrf
                <input type="hidden" name="document" value="{{ $doc->id }}">
                <button class="btn-sm" name="archived" value="0">Khôi phục</button>
              </form>
            @elseif ($trashed && $doc->status->value === 'trashed')
              <form method="post" action="/modules/documents/restore">@csrf
                <input type="hidden" name="document" value="{{ $doc->id }}">
                <button class="btn-sm">Khôi phục</button>
              </form>
              <details style="display:inline">
                <summary class="btn btn-sm btn-danger" style="padding:4px 8px">Xóa vĩnh viễn</summary>
                <form method="post" action="/modules/documents/purge" class="row" style="margin-top:6px">@csrf
                  <input type="hidden" name="document" value="{{ $doc->id }}">
                  <input type="hidden" name="reason" value="Xóa vĩnh viễn từ thùng rác">
                  <button class="btn-sm btn-danger" @disabled($doc->retention_hold)>Xác nhận xóa</button>
                </form>
              </details>
            @elseif (! $trashed)
              <small>{{ $doc->owner_id == auth()->id() ? 'Của tôi' : 'Được chia sẻ' }}</small>
            @endif
          </div>
        </div>
      @empty
        <div class="empty">
          <div class="mark">▤</div>
          <h2>{{ request('q') ? 'Không tìm thấy tài liệu phù hợp' : 'Chưa có tài liệu' }}</h2>
          @if (! $scope && ! request('q'))
            <p>{{ count($folders) ? 'Tải tệp đầu tiên để bắt đầu quản lý phiên bản và AI.' : 'Tạo một thư mục ở cột bên trái để bắt đầu.' }}</p>
          @endif
        </div>
      @endforelse

      <div class="spread" style="margin-top:12px">
        @if ($documents->previousPageUrl())<a href="{{ $documents->previousPageUrl() }}">← Trước</a>@else<span></span>@endif
        @if ($documents->hasMorePages())<a href="{{ $documents->nextPageUrl() }}">Sau →</a>@endif
      </div>
    @endif
  </section>

  @if ($document)
    @include('documents::partials.inspector_panel')
  @endif
</main>

</body>
</html>
