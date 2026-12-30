<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Documents · ERP.Core</title>
<style>
:root{--accent:#087468;--soft:#e1f5ee;--line:#e1e5ec;--muted:#697387;--ink:#20293d}
*{box-sizing:border-box}
body{margin:0;background:#f6f7fa;color:var(--ink);font:15px/1.5 "Segoe UI",sans-serif}
header,nav,.row,.spread,.brand,.avatar,.mark{display:flex;align-items:center;gap:10px}
header,.spread{justify-content:space-between}
header{background:white;border-bottom:1px solid var(--line);padding:14px 4vw}
.brand{font-weight:720;font-size:20px;letter-spacing:-.5px;color:var(--ink)}
.mark,.avatar{justify-content:center;color:white;background:var(--accent);width:36px;height:36px;border-radius:11px;flex-shrink:0}
.avatar{background:var(--soft);color:var(--accent);font-weight:650;border-radius:50%}
.row,.spread,nav{flex-wrap:wrap}
nav,small,.hint,time{color:var(--muted);font-size:13px}
nav{gap:18px}
main{width:92%;max-width:1450px;margin:28px auto;display:grid;grid-template-columns:274px minmax(0,1fr);align-items:start;gap:22px}
aside,section,.panel{min-width:0;background:#fff;border:1px solid var(--line);border-radius:16px;box-shadow:0 3px 9px #26325004}
aside{padding:16px;overflow-wrap:anywhere}
section{overflow:hidden}
.panel{padding:16px;margin:12px 0}
h1,h2,h3,p{margin:0;overflow-wrap:anywhere}
h1{font-size:23px;letter-spacing:-.5px}h2{font-size:17px}h3{font-size:14px}
a{color:var(--accent);text-decoration:none}a:hover{text-decoration:underline}
input,button,textarea,select,.btn{font:inherit;font-size:14px;border:1px solid #d8dde6;background:#fff;border-radius:9px;padding:9px 12px;color:inherit;max-width:100%;min-width:0}
input:focus,textarea:focus,select:focus{outline:2px solid var(--accent)}
button,summary,.btn{cursor:pointer;font-weight:600}
summary{font-size:14px;color:var(--accent);padding:7px 0}
button:hover,.btn:hover{background:var(--soft);color:var(--accent);text-decoration:none}
.primary{background:var(--accent);color:white;border-color:var(--accent)}
.primary:hover{background:var(--accent);color:white;filter:brightness(1.1)}
.quiet{border:0;padding:4px 6px;color:var(--accent);background:transparent;font-size:13px}
.danger{color:#b1363d}
form{margin:0}.stack{display:grid;gap:10px;margin:10px 0}.grow{flex:1;min-width:120px}
textarea{width:100%;resize:vertical}
hr{border:0;border-top:1px solid var(--line);margin:16px 0}
.item{display:flex;gap:9px;align-items:center;color:var(--ink);padding:10px;border-radius:9px;margin:3px 0;font-size:14px;overflow-wrap:anywhere}
.item:hover,.on{background:var(--soft);color:var(--accent);text-decoration:none}
.on{font-weight:650}
.count{margin-left:auto;color:white;background:var(--accent);font-size:12px;padding:1px 7px;border-radius:20px}
.tag{font-size:12px;padding:3px 9px;background:var(--soft);color:var(--accent);border-radius:7px;font-weight:600}
.pad{padding:22px 26px}.line{border-bottom:1px solid var(--line)}
.empty{text-align:center;padding:64px 18px;color:var(--muted)}
.empty h2{color:var(--ink);margin:14px 0 6px}
.empty .mark{margin:auto;width:52px;height:52px;font-size:26px;border-radius:16px}
.msg{display:flex;gap:14px;padding:18px 0;border-bottom:1px solid #edf0f4}
.msg:last-child{border:0}
.text,pre{white-space:pre-wrap;overflow-wrap:anywhere;margin:5px 0;font:inherit}
pre{background:#f8f9fb;padding:16px;font:14px/1.6 Consolas,monospace;max-height:420px;overflow:auto;border-radius:9px}
.md-preview{background:#f8f9fb;padding:16px;border-radius:9px;max-height:420px;overflow:auto;overflow-wrap:anywhere}
.md-preview h1,.md-preview h2,.md-preview h3{margin:12px 0 6px}.md-preview p,.md-preview ul,.md-preview ol{margin:6px 0}
.md-preview table{border-collapse:collapse;width:100%;margin:8px 0}.md-preview th,.md-preview td{border:1px solid var(--line);padding:6px 8px;text-align:left}
.md-preview code{background:#edf0f4;padding:1px 4px;border-radius:4px;font:13px Consolas,monospace}.md-preview pre code{background:transparent;padding:0}
blockquote{margin:6px 0;border-left:3px solid var(--accent);color:var(--muted);padding:5px 10px;font-size:14px;background:#f8f9fa;overflow-wrap:anywhere}
.notice{padding:12px 18px;color:#a12831;background:#fff1ef}
.split{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(270px,100%),1fr));gap:14px}
@media(max-width:800px){main{grid-template-columns:1fr;margin:14px auto;gap:14px}header{align-items:start;flex-wrap:wrap}nav{gap:10px}.pad{padding:16px}aside{padding:12px}.msg{gap:8px}.row input[type=date]{width:135px}.item{padding:8px}input,select,textarea{font-size:16px}}
</style>
</head>
<body>
<header><a class="brand" href="/modules/documents"><span class="mark">▤</span>Documents</a>
<nav><a href="/">Ứng dụng</a><a href="/modules/documents/examples">Bài mẫu</a><span>{{ auth()->user()->email }}</span>
<form method="post" action="/logout">@csrf<button class="quiet">Đăng xuất</button></form></nav></header>
@if ($errors->any())<div role="alert" class="notice">{{ $errors->first() }}</div>@endif
@if (session('share_link_url'))<div role="status" class="panel" style="width:92%;max-width:1450px;margin:14px auto 0;background:var(--soft);border-color:var(--accent)"><b>Liên kết chia sẻ (chỉ hiển thị một lần, hãy sao chép ngay):</b><br><code>{{ session('share_link_url') }}</code></div>@endif
<main>
<aside>
<h2>Thư viện</h2>
@if(app()->environment('local', 'testing'))
<a class="item" href="/modules/documents/ai/demo">✦　Thử AI với tài liệu mẫu</a>
@endif
<a class="item {{ !request('scope')&&!$folder?'on':'' }}" href="/modules/documents">▤　Tất cả tài liệu</a>
<a class="item {{ request('scope')==='shared'?'on':'' }}" href="?scope=shared">↗　Được chia sẻ với tôi</a>
<a class="item {{ $archived?'on':'' }}" href="?scope=archived">◫　Đã lưu trữ</a>
<a class="item {{ $trashed?'on':'' }}" href="?scope=trash">⌫　Thùng rác</a>
<hr><h3>Thư mục của tôi</h3>
@php
$tree=$folders->groupBy('parent_id');
$list=collect();
$walk=function($id) use (&$walk,$tree,$list) {
    foreach($tree->get($id,[]) as $node){
        $list->push($node);
        $walk($node->id);
    }
};
$walk('');
@endphp
@foreach($list as $f)
<a style="padding-left:{{ 9+min($f->depth,8)*13 }}px" class="item {{ $folder?->id==$f->id?'on':'' }}" href="?folder={{ $f->id }}">▱ {{ $f->name }}</a>
@endforeach
<details @if(!$folders->count()) open @endif><summary>＋ Tạo thư mục</summary>
<form class="stack" action="/modules/documents/folders" method="post">@csrf
<input name="name" placeholder="Tên thư mục" aria-label="Tên thư mục" required maxlength="180">
<select name="parent" aria-label="Thư mục cha"><option value="">Cấp cao nhất</option>
@foreach($list as $f)<option value="{{ $f->id }}" @selected($folder?->id==$f->id)>{{ str_repeat('· ',$f->depth).$f->name }}</option>@endforeach</select>
<button class="primary">Tạo thư mục</button></form></details>
@if($folder && $folderOwner)
<details><summary>Di chuyển thư mục này</summary>
<form class="stack" method="post" action="/modules/documents/move">@csrf
<input type="hidden" name="folder" value="{{ $folder->id }}">
<input type="hidden" name="row_version" value="{{ $folder->row_version }}">
<select name="target" aria-label="Chuyển đến"><option value="">Cấp cao nhất</option>
@foreach($list as $f)@if($folder->id!=$f->id)<option value="{{ $f->id }}">{{ str_repeat('· ',$f->depth).$f->name }}</option>@endif @endforeach</select>
<label class="hint"><input type="checkbox" name="confirm_acl" value="1"> Xác nhận mở rộng quyền nếu có</label>
<button>Chuyển thư mục</button></form></details>
<details><summary>Chia sẻ thư mục</summary>
<form class="stack" method="post" action="/modules/documents/folders/access">@csrf
<input type="hidden" name="folder" value="{{ $folder->id }}">
<input type="hidden" name="row_version" value="{{ $folder->row_version }}">
<input type="hidden" name="subject_type" value="user">
<input type="email" required placeholder="Email tài khoản Documents" name="email">
<div class="row hint">
<label><input type="checkbox" name="actions[]" value="view" checked> Xem</label>
<label><input type="checkbox" name="actions[]" value="download" checked> Tải</label>
<label><input type="checkbox" name="actions[]" value="upload"> Đóng góp</label>
</div>
<button>Cấp quyền tài khoản</button></form>
@if($availableRoles->count())
<form class="stack" method="post" action="/modules/documents/folders/access">@csrf
<input type="hidden" name="folder" value="{{ $folder->id }}">
<input type="hidden" name="row_version" value="{{ $folder->row_version }}">
<input type="hidden" name="subject_type" value="role">
<select name="role" aria-label="Vai trò">@foreach($availableRoles as $rName)<option value="{{ $rName }}">{{ $rName }}</option>@endforeach</select>
<div class="row hint">
<label><input type="checkbox" name="actions[]" value="view" checked> Xem</label>
<label><input type="checkbox" name="actions[]" value="download" checked> Tải</label>
<label><input type="checkbox" name="actions[]" value="upload"> Đóng góp</label>
</div>
<button>Cấp quyền vai trò</button></form>
@endif
@foreach($folderGrantRows as $gr)
<form class="spread" method="post" action="/modules/documents/folders/access">@csrf<input type="hidden" name="folder" value="{{ $folder->id }}"><input type="hidden" name="row_version" value="{{ $folder->row_version }}"><input type="hidden" name="revoke_subject_type" value="{{ $gr['subject_type'] }}"><input type="hidden" name="revoke_subject_id" value="{{ $gr['subject_id'] }}"><small>{{ $gr['label'] }} ({{ implode(', ', $gr['actions']) }})</small><button class="quiet danger">Thu hồi</button></form>
@endforeach
</details>
@endif
@if(isset($sharedFolders) && $sharedFolders->count())
<hr><h3>Được chia sẻ với tôi</h3>
@foreach($sharedFolders as $sf)
<a class="item {{ $folder?->id==$sf->id?'on':'' }}" href="?folder={{ $sf->id }}">▱ {{ $sf->name }}</a>
@endforeach
@endif
</aside>
<section class="pad">
@if($document)
<a href="/modules/documents">← Thư viện</a>
<div class="spread" style="margin-top:18px"><h1>{{ $document->title }}</h1><span class="tag">{{ $owner?'Của tôi':'Được chia sẻ' }}</span></div>
<p class="hint">{{ $owner ? $folders->get($document->folder_id)?->name : 'Quyền đọc và tải các phiên bản' }}</p>
<div class="panel">
<div class="spread"><h2>Phiên bản {{ $selected->version_no }} {{ $document->current_version_id==$selected->id?'· Hiện hành':'' }}</h2>
<a class="btn primary" href="/modules/documents/versions/{{ $selected->id }}">↓ Tải bản gốc</a></div>
<p>{{ $selected->original_filename }} · {{ number_format($selected->size_bytes/1024,1) }} KB</p>
<p class="hint">{{ $selected->created_at->format('H:i d/m/Y') }} · {{ $selected->change_note }}</p>
<details><summary>Thông tin kiểm tra tệp</summary><p class="hint">SHA-256 · {{ $selected->sha256 }}</p><p class="hint">{{ $selected->mime_type }}</p></details>
@if($preview!==null)
<div class="split"><div><h3>Nội dung bản {{ $selected->version_no }}</h3>
@if($renderedPreview!==null)<div class="md-preview">{!! $renderedPreview !!}</div>@else<pre>{{ $preview }}</pre>@endif</div>
@if($compare!==null)<div><h3>Bản hiện hành</h3>
@if($renderedCompare!==null)<div class="md-preview">{!! $renderedCompare !!}</div>@else<pre>{{ $compare }}</pre>@endif</div>@endif</div>
<small>Xem trước an toàn ({{ $renderedPreview!==null ? 'Markdown đã lọc XSS & chặn ảnh ngoài' : 'văn bản gốc' }}), tối đa 16.000 ký tự mỗi bản.</small>
@else<p class="hint">{{ $selected->render_error ?: 'Đang xử lý văn bản. Tải lại trang sau vài giây.' }}</p>@endif
</div>
@if(app()->environment('local', 'testing') && $owner && $preview !== null && $document->status->value === 'active' && $document->current_version_id == $selected->id)
<a class="btn primary" href="/modules/documents/ai/{{ $document->id }}">✦ Phân loại và trích thông tin</a>
@endif
<h2>Lịch sử phiên bản</h2>
@foreach($versions as $v)
<div class="spread line" style="padding:12px 0">
<div class="grow"><a href="?document={{ $document->id }}&version={{ $v->id }}">V{{ $v->version_no }} · {{ $v->original_filename }}</a><p class="hint">{{ $v->change_note }}</p></div>
@if($v->id==$document->current_version_id)<span class="tag">Hiện hành</span>
@elseif($owner)<form method="post" action="/modules/documents/current">@csrf<input type="hidden" name="document" value="{{ $document->id }}"><input type="hidden" name="row_version" value="{{ $document->row_version }}"><button name="version" value="{{ $v->id }}">Chọn làm hiện hành</button></form>@endif</div>
@endforeach
@if($owner)
<div class="panel"><h2>Metadata phiên bản V{{ $selected->version_no }}</h2>
@if($metadataValues->count())
<div class="stack">
@foreach($metadataValues as $mv)
@php
$mvRaw = is_array($mv->value_json) ? ($mv->value_json['value'] ?? null) : null;
$mvDisplay = is_bool($mvRaw) ? ($mvRaw ? 'Có' : 'Không') : (is_array($mvRaw) ? implode(', ', $mvRaw) : (string) $mvRaw);
@endphp
<div class="spread line" style="padding:6px 0"><span><b>{{ $mv->schema?->name ?? 'Schema #'.$mv->schema_id }}</b> · {{ $mv->field_key }}</span><span>{{ $mvDisplay }}</span></div>
@endforeach
</div>
@else
<p class="hint">Chưa có metadata đã xác nhận cho phiên bản này.</p>
@endif
@foreach($activeSchemas as $sch)
<details><summary>Cập nhật theo schema: {{ $sch->name }} ({{ $sch->code }})</summary>
<form class="stack" method="post" action="/modules/documents/metadata/values">@csrf
<input type="hidden" name="document" value="{{ $document->id }}">
<input type="hidden" name="version_id" value="{{ $selected->id }}">
<input type="hidden" name="schema_id" value="{{ $sch->id }}">
<input type="hidden" name="row_version" value="{{ $document->row_version }}">
@foreach(($sch->fields_json ?? []) as $fld)
@php
$fKey = $fld['key'] ?? '';
$fLabel = $fld['label'] ?? $fKey;
$fType = $fld['type'] ?? 'string';
$fReq = ! empty($fld['required']);
$existingMv = $metadataValues->first(fn ($m) => (int) $m->schema_id === (int) $sch->id && $m->field_key === $fKey);
$existingVal = $existingMv && is_array($existingMv->value_json) ? ($existingMv->value_json['value'] ?? '') : '';
$existingText = is_bool($existingVal) ? ($existingVal ? 'true' : 'false') : (is_array($existingVal) ? implode(', ', $existingVal) : (string) $existingVal);
@endphp
<label class="stack" style="gap:4px"><small>{{ $fLabel }} ({{ $fType }}){{ $fReq ? ' *' : '' }}</small>
@if($fType==='boolean')
<select name="values[{{ $fKey }}]" @if($fReq) required @endif><option value="">-- Chọn --</option><option value="true" @selected($existingText==='true')>Có (true)</option><option value="false" @selected($existingText==='false')>Không (false)</option></select>
@elseif($fType==='date')
<input type="date" name="values[{{ $fKey }}]" value="{{ $existingText }}" @if($fReq) required @endif>
@elseif($fType==='number')
<input type="number" step="any" name="values[{{ $fKey }}]" value="{{ $existingText }}" @if($fReq) required @endif>
@else
<input type="text" name="values[{{ $fKey }}]" value="{{ $existingText }}" placeholder="{{ $fType==='list' ? 'Ngăn cách bằng dấu phẩy' : '' }}" @if($fReq) required @endif>
@endif
</label>
@endforeach
<button class="primary">Lưu metadata</button>
</form></details>
@endforeach
<details><summary>Quản lý schema metadata (chờ chốt G0 về quyền duyệt)</summary>
<form class="stack" method="post" action="/modules/documents/metadata/schemas">@csrf
<input type="hidden" name="document" value="{{ $document->id }}">
<div class="row"><input class="grow" name="code" placeholder="Mã schema (vd: invoice)" required maxlength="64"><input class="grow" name="name" placeholder="Tên schema" required maxlength="160"></div>
<textarea name="fields_json" rows="3" required placeholder='[{"key":"invoice_no","label":"Số hóa đơn","type":"string","required":true}]'></textarea>
<button>Tạo schema</button>
</form>
@foreach($allSchemas as $sch)
<form class="spread line" style="padding:6px 0" method="post" action="/modules/documents/metadata/schemas">@csrf
<input type="hidden" name="document" value="{{ $document->id }}"><input type="hidden" name="schema_id" value="{{ $sch->id }}">
<small>{{ $sch->code }} · {{ $sch->name }} · {{ $sch->is_active ? 'Đang bật' : 'Đang tắt' }}</small>
<button class="quiet" name="is_active" value="{{ $sch->is_active ? 0 : 1 }}">{{ $sch->is_active ? 'Tắt' : 'Bật' }}</button>
</form>
@endforeach
</details>
</div>
@elseif($metadataValues->count())
<div class="panel"><h2>Metadata phiên bản V{{ $selected->version_no }}</h2>
@foreach($metadataValues as $mv)
@php
$mvRaw = is_array($mv->value_json) ? ($mv->value_json['value'] ?? null) : null;
$mvDisplay = is_bool($mvRaw) ? ($mvRaw ? 'Có' : 'Không') : (is_array($mvRaw) ? implode(', ', $mvRaw) : (string) $mvRaw);
@endphp
<div class="spread line" style="padding:6px 0"><span><b>{{ $mv->schema?->name ?? 'Schema #'.$mv->schema_id }}</b> · {{ $mv->field_key }}</span><span>{{ $mvDisplay }}</span></div>
@endforeach
</div>
@endif
@if($owner || $canUpload)
<div class="split">
<div class="panel"><h2>Thêm phiên bản</h2>
<form class="stack" method="post" enctype="multipart/form-data" action="/modules/documents/upload">@csrf
<input type="hidden" name="document" value="{{ $document->id }}"><input type="hidden" name="row_version" value="{{ $document->row_version }}"><input type="hidden" name="request_id" value="{{ Str::uuid() }}">
<input type="file" name="file" aria-label="Phiên bản mới" accept=".md,.txt,.docx,.pdf,.png,.jpg,.jpeg" required>
<input name="note" placeholder="Lý do thay đổi" required maxlength="500"><button class="primary">Tải phiên bản mới</button></form></div>
@if($owner)
<div class="panel"><h2>Chia sẻ với tài khoản / vai trò</h2>
<small>Quyền Đóng góp (upload) chỉ cho tải bản mới lên tài liệu active.</small>
<form class="stack" method="post" action="/modules/documents/access">@csrf<input type="hidden" name="document" value="{{ $document->id }}"><input type="hidden" name="row_version" value="{{ $document->row_version }}"><input type="hidden" name="subject_type" value="user">
<input type="email" required placeholder="Email tài khoản Documents" name="email">
<div class="row hint">
<label><input type="checkbox" name="actions[]" value="view" checked> Xem</label>
<label><input type="checkbox" name="actions[]" value="download" checked> Tải</label>
<label><input type="checkbox" name="actions[]" value="upload"> Đóng góp</label>
</div>
<button>Cấp quyền tài khoản</button></form>
@if($availableRoles->count())
<form class="stack" method="post" action="/modules/documents/access">@csrf<input type="hidden" name="document" value="{{ $document->id }}"><input type="hidden" name="row_version" value="{{ $document->row_version }}"><input type="hidden" name="subject_type" value="role">
<select name="role" aria-label="Vai trò">@foreach($availableRoles as $rName)<option value="{{ $rName }}">{{ $rName }}</option>@endforeach</select>
<div class="row hint">
<label><input type="checkbox" name="actions[]" value="view" checked> Xem</label>
<label><input type="checkbox" name="actions[]" value="download" checked> Tải</label>
<label><input type="checkbox" name="actions[]" value="upload"> Đóng góp</label>
</div>
<button>Cấp quyền vai trò</button></form>
@endif
@foreach($docGrantRows as $gr)
<form class="spread" method="post" action="/modules/documents/access">@csrf<input type="hidden" name="document" value="{{ $document->id }}"><input type="hidden" name="row_version" value="{{ $document->row_version }}"><input type="hidden" name="revoke_subject_type" value="{{ $gr['subject_type'] }}"><input type="hidden" name="revoke_subject_id" value="{{ $gr['subject_id'] }}"><small>{{ $gr['label'] }} ({{ implode(', ', $gr['actions']) }})</small><button class="quiet danger">Thu hồi</button></form>
@endforeach</div>
@endif
</div>
@endif
@if($owner)
<div class="panel"><h2>Liên kết chia sẻ</h2>
<small>Chỉ người đã đăng nhập và có quyền Documents truy cập (chờ chốt G0). Token gốc chỉ hiện một lần sau khi tạo.</small>
<form class="stack" method="post" action="/modules/documents/share-links">@csrf
<input type="hidden" name="document" value="{{ $document->id }}"><input type="hidden" name="row_version" value="{{ $document->row_version }}">
<div class="row">
<select class="grow" name="version_id" aria-label="Phiên bản chia sẻ"><option value="">Bản hiện hành</option>@foreach($versions as $v)<option value="{{ $v->id }}">V{{ $v->version_no }} · {{ $v->original_filename }}</option>@endforeach</select>
<select name="allowed_actions" aria-label="Quyền liên kết"><option value="view">Chỉ xem</option><option value="view,download">Xem &amp; tải xuống</option></select>
</div>
<div class="row">
<input class="grow" type="datetime-local" name="expires_at" aria-label="Hết hạn" required value="{{ now()->addDays(7)->format('Y-m-d\TH:i') }}">
<button class="primary">Tạo liên kết</button>
</div>
</form>
@foreach($shareLinks as $sl)
@php
$slRevoked = $sl->revoked_at !== null;
$slExpired = ! $slRevoked && $sl->expires_at !== null && $sl->expires_at->lte(now());
$slVer = $sl->version_id ? $versions->get($sl->version_id)?->version_no : null;
$slActions = is_array($sl->allowed_actions) ? implode(', ', $sl->allowed_actions) : '';
@endphp
<div class="spread line" style="padding:8px 0">
<small>#{{ $sl->id }} · {{ $slVer ? 'V'.$slVer : 'Hiện hành' }} · {{ $slActions }} · {{ $sl->expires_at ? $sl->expires_at->format('H:i d/m/Y') : '∞' }} · {{ $slRevoked ? 'Đã thu hồi' : ($slExpired ? 'Hết hạn' : 'Hoạt động') }}</small>
@if(!$slRevoked)
<form class="row" method="post" action="/modules/documents/share-links/revoke">@csrf<input type="hidden" name="document" value="{{ $document->id }}"><input type="hidden" name="row_version" value="{{ $document->row_version }}"><input type="hidden" name="share_link" value="{{ $sl->id }}"><input name="reason" placeholder="Lý do thu hồi" maxlength="255"><button class="quiet danger">Thu hồi</button></form>
@endif
</div>
@endforeach
</div>
<details><summary>Di chuyển hoặc lưu trữ</summary>
<form class="row" method="post" action="/modules/documents/move">@csrf<input type="hidden" name="document" value="{{ $document->id }}"><input type="hidden" name="row_version" value="{{ $document->row_version }}">
<select name="target" aria-label="Thư mục đích">@foreach($list as $f)<option value="{{ $f->id }}" @selected($document->folder_id==$f->id)>{{ str_repeat('· ',$f->depth).$f->name }}</option>@endforeach</select><label class="hint"><input type="checkbox" name="confirm_acl" value="1"> Xác nhận mở rộng quyền nếu có</label><button>Di chuyển</button></form>
<hr><form class="row" method="post" action="/modules/documents/archive">@csrf<input type="hidden" name="document" value="{{ $document->id }}"><input type="hidden" name="row_version" value="{{ $document->row_version }}"><button name="archived" value="1" class="danger">Lưu trữ và thu hồi mọi chia sẻ</button><small>Khôi phục sẽ không tự cấp lại quyền.</small></form>
<hr><form class="row" method="post" action="/modules/documents/trash">@csrf<input type="hidden" name="document" value="{{ $document->id }}"><input type="hidden" name="row_version" value="{{ $document->row_version }}"><input class="grow" name="reason" placeholder="Lý do chuyển thùng rác" maxlength="255"><button class="danger">Chuyển vào thùng rác</button></form>
<hr><form class="row" method="post" action="/modules/documents/retention">@csrf<input type="hidden" name="document" value="{{ $document->id }}"><input type="hidden" name="row_version" value="{{ $document->row_version }}"><input type="hidden" name="retention_hold" value="{{ $document->retention_hold ? 0 : 1 }}"><input class="grow" name="reason" placeholder="Lý do thay đổi giữ lưu trữ" required maxlength="255"><button>{{ $document->retention_hold ? 'Tắt giữ lưu trữ' : 'Bật giữ lưu trữ' }}</button></form>
</details>
<details class="panel"><summary>Nhật ký kiểm toán (chỉ chủ sở hữu)</summary>
@forelse($auditLogs as $log)
<div class="spread line" style="padding:6px 0">
<small>{{ $log->created_at }} · {{ $auditActors->get($log->actor_id) ?? ('#'.$log->actor_id) }} · <b>{{ $log->action }}</b>@if($log->reason) · {{ $log->reason }}@endif</small>
<small class="hint">{{ $log->after_state }}</small>
</div>
@empty
<p class="hint">Chưa có bản ghi kiểm toán.</p>
@endforelse
</details>
@endif
@else
<div class="spread"><h1>{{ $folder?->name ?? ($archived?'Đã lưu trữ':($trashed?'Thùng rác':(request('scope')==='shared'?'Được chia sẻ với tôi':'Tất cả tài liệu'))) }}</h1>
<form method="get" class="row">@if($folder)<input type="hidden" name="folder" value="{{ $folder->id }}">@endif
@if(request('scope'))<input type="hidden" name="scope" value="{{ request('scope') }}">@endif
<input type="search" name="q" placeholder="Tìm theo tên tài liệu" value="{{ request('q') }}"><button>Tìm</button></form></div>
@if(count($folders)&&!request('scope')&&(!$folder||$folderOwner))
<details class="panel" @if(!$documents->count()&&!request('q')) open @endif><summary>＋ Tải tài liệu mới</summary>
<form method="post" class="stack" enctype="multipart/form-data" action="/modules/documents/upload">@csrf
<input type="hidden" name="request_id" value="{{ Str::uuid() }}">
<div class="row"><input class="grow" name="title" placeholder="Tên tài liệu" maxlength="255" required>
<select class="grow" name="folder" aria-label="Thư mục" required>@foreach($list as $f)<option value="{{ $f->id }}" @selected($folder?->id==$f->id)>{{ str_repeat('· ',$f->depth).$f->name }}</option>@endforeach</select></div>
<div class="row"><input class="grow" type="file" aria-label="Tệp" name="file" accept=".md,.txt,.docx,.pdf,.png,.jpg,.jpeg" required><button class="primary">Tải lên</button></div>
<small>TXT, MD, DOCX, PDF, PNG, JPG · tối đa 10 MB · Xem trước TXT, MD và DOCX</small></form></details>
@endif
@forelse($documents as $doc)
<div class="spread line" style="padding:18px 0">
<div class="avatar">▤</div><div class="grow">
@if($archived||$trashed)<b>{{ $doc->title }}</b>@else<a href="?document={{ $doc->id }}"><b>{{ $doc->title }}</b></a>@endif
<p class="hint">{{ $doc->currentVersion?->original_filename }} · {{ $doc->updated_at->format('d/m/Y H:i') }}@if($doc->retention_hold) · Đang giữ lưu trữ@endif</p></div>
<span class="tag">{{ $trashed ? ($doc->status->value==='pending_purge'?'Chờ xóa':'Thùng rác') : 'V'.$doc->currentVersion?->version_no }}</span>
@if($archived)<form method="post" action="/modules/documents/archive">@csrf<input type="hidden" name="document" value="{{ $doc->id }}"><input type="hidden" name="row_version" value="{{ $doc->row_version }}"><button name="archived" value="0">Khôi phục</button></form>
@elseif($trashed)
@if($doc->status->value==='trashed')
<form method="post" action="/modules/documents/restore">@csrf<input type="hidden" name="document" value="{{ $doc->id }}"><input type="hidden" name="row_version" value="{{ $doc->row_version }}"><button>Khôi phục</button></form>
<form method="post" action="/modules/documents/purge-request">@csrf<input type="hidden" name="document" value="{{ $doc->id }}"><input type="hidden" name="row_version" value="{{ $doc->row_version }}"><input name="reason" placeholder="Lý do" maxlength="255"><button class="danger">Đề nghị xóa</button></form>
@endif
<form method="post" action="/modules/documents/retention">@csrf<input type="hidden" name="document" value="{{ $doc->id }}"><input type="hidden" name="row_version" value="{{ $doc->row_version }}"><input type="hidden" name="retention_hold" value="{{ $doc->retention_hold ? 0 : 1 }}"><input name="reason" placeholder="Lý do giữ lưu trữ" required maxlength="255"><button>{{ $doc->retention_hold ? 'Tắt giữ' : 'Giữ lưu trữ' }}</button></form>
@else<small>{{ $doc->owner_id==auth()->id()?'Của tôi':'Được chia sẻ' }}</small>@endif</div>
@empty
<div class="empty"><div class="mark">▤</div><h2>{{ request('q')?'Không tìm thấy tài liệu':'Chưa có tài liệu' }}</h2>
@if(!request('scope')&&!request('q'))<p>{{ count($folders)?'Tải tệp đầu tiên để bắt đầu theo dõi phiên bản.':'Tạo một thư mục để lưu các tệp của bạn.' }}</p>@endif</div>
@endforelse
<div class="spread">@if($documents->previousPageUrl())<a href="{{ $documents->previousPageUrl() }}">← Trước</a>@endif @if($documents->hasMorePages())<a href="{{ $documents->nextPageUrl() }}">Sau →</a>@endif</div>
@endif
</section>
</main>
</body></html>
