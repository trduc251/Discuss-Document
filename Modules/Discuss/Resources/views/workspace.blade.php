<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Discuss · ERP.Core</title>
<style>
:root{--accent:#5145bd;--soft:#efedff;--line:#e1e5ec;--muted:#697387;--ink:#20293d}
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
blockquote{margin:6px 0;border-left:3px solid var(--accent);color:var(--muted);padding:5px 10px;font-size:14px;background:#f8f9fa;overflow-wrap:anywhere}
.notice{padding:12px 18px;color:#a12831;background:#fff1ef}
.split{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(270px,100%),1fr));gap:14px}
@media(max-width:800px){main{grid-template-columns:1fr;margin:14px auto;gap:14px}header{align-items:start;flex-wrap:wrap}nav{gap:10px}.pad{padding:16px}aside{padding:12px}.msg{gap:8px}.row input[type=date]{width:135px}.item{padding:8px}input,select,textarea{font-size:16px}}
</style>
</head>
<body>
<header><a class="brand" href="/modules/discuss"><span class="mark">#</span>Discuss</a>
<nav><a href="/">Ứng dụng</a><a href="/modules/discuss/examples">Bài mẫu</a><span>{{ auth()->user()->email }}</span>
<form method="post" action="/logout">@csrf<button class="quiet">Đăng xuất</button></form></nav></header>
@if ($errors->any())<div role="alert" class="notice">{{ $errors->first() }}</div>@endif
<main>
<aside>
<div class="spread"><h2>Kênh của tôi</h2><span class="tag">{{ count($channels) }}</span></div>
@if(app()->environment('local', 'testing'))
<a class="item" href="/modules/discuss/ai/demo"><span>✦</span>Thử AI với hội thoại mẫu</a>
@endif
<a class="item {{ ($scope ?? 'channel') === 'notifications' ? 'on' : '' }}" href="?scope=notifications"><span>!</span>Thông báo @if(($unreadTotal ?? 0) > 0)<span class="count" id="sidebar-unread-total">{{ $unreadTotal }}</span>@endif</a>
<hr>
@foreach($channels as $c)
<a class="item {{ ($scope ?? 'channel') !== 'notifications' && $channel?->id==$c->id ? 'on':'' }}" href="?channel={{ $c->id }}"><span>#</span>{{ $c->name }} @if($c->archived_at)<small>Lưu trữ</small>@endif @if(in_array($c->id, $mutedChannels ?? [], true))<small>Tắt nhắc</small>@endif @if(isset($unread[$c->id]))<span class="count">{{ $unread[$c->id] }}</span>@endif</a>
@endforeach
<details @if(!$channel) open @endif><summary>＋ Tạo kênh riêng</summary>
<form action="/modules/discuss/channels" method="post" class="stack">@csrf
<input name="name" required maxlength="160" placeholder="Tên kênh" aria-label="Tên kênh">
<textarea name="purpose" maxlength="500" placeholder="Mục đích (tùy chọn)" aria-label="Mục đích"></textarea>
<button class="primary">Tạo kênh</button>
</form></details>
@if($channel)
<hr>
@php($owner = !empty($isOwner))
<details open><summary>Thành viên · {{ count($members) }}</summary>
@foreach($members as $id=>$name)
@php($mRole = $memberRoles[$id] ?? 'member')
<div class="spread"><span>{{ $name }}</span>
<div class="row" style="gap:4px">
@if($mRole === 'owner')<small>Chủ kênh</small>
@elseif($mRole === 'moderator')<small>Điều phối</small>@endif
@if($owner && !$channel->archived_at && $mRole !== 'owner')
<form action="/modules/discuss/members/role" method="post">@csrf<input type="hidden" name="channel" value="{{ $channel->id }}"><input type="hidden" name="row_version" value="{{ $channel->row_version }}"><input type="hidden" name="user" value="{{ $id }}"><button class="quiet" name="role" value="{{ $mRole === 'moderator' ? 'member' : 'moderator' }}">{{ $mRole === 'moderator' ? 'Hạ thành viên' : 'Cấp điều phối' }}</button></form>
@endif
@if(!$channel->archived_at && in_array((int) $id, $removableMemberIds ?? [], true))
<form action="/modules/discuss/members" method="post">@csrf<input type="hidden" name="channel" value="{{ $channel->id }}"><input type="hidden" name="row_version" value="{{ $channel->row_version }}"><button class="quiet danger" name="remove" value="{{ $id }}">Gỡ</button></form>
@endif
</div></div>
@endforeach
@if(!empty($canInvite) && !$channel->archived_at)
<form action="/modules/discuss/members" method="post" class="stack">@csrf
<input type="hidden" name="channel" value="{{ $channel->id }}">
<input type="hidden" name="row_version" value="{{ $channel->row_version }}">
<input type="email" name="email" required placeholder="Email tài khoản Discuss" aria-label="Email thành viên">
<button>Mời vào kênh</button></form>
@endif
</details>
@if($owner && !$channel->archived_at)
<hr><details><summary>Sửa thông tin kênh</summary>
<form action="/modules/discuss/channels/update" method="post" class="stack">@csrf
<input type="hidden" name="channel" value="{{ $channel->id }}">
<input type="hidden" name="row_version" value="{{ $channel->row_version }}">
<input name="name" required maxlength="160" value="{{ $channel->name }}" aria-label="Tên kênh mới">
<textarea name="purpose" maxlength="500" placeholder="Mục đích (tùy chọn)" aria-label="Mục đích kênh">{{ $channel->purpose }}</textarea>
<button>Lưu thông tin</button></form></details>
@endif
<hr><form action="/modules/discuss/mute" method="post">@csrf<input type="hidden" name="channel" value="{{ $channel->id }}">
<button class="quiet" name="muted" value="{{ !empty($isMuted) ? 0 : 1 }}">{{ !empty($isMuted) ? 'Bật nhắc thông báo' : 'Tắt nhắc thông báo' }}</button></form>
@if($owner)
<form action="/modules/discuss/archive" method="post">@csrf<input type="hidden" name="channel" value="{{ $channel->id }}"><input type="hidden" name="row_version" value="{{ $channel->row_version }}">
<button class="quiet" name="archived" value="{{ $channel->archived_at?0:1 }}">{{ $channel->archived_at?'Mở lại kênh':'Lưu trữ kênh' }}</button></form>
@endif
@endif
</aside>
<section>
@if(($scope ?? 'channel') === 'notifications')
<div class="pad line">
<div class="spread"><h1>Thông báo</h1>
<div class="row">
<span class="tag">{{ $unreadTotal ?? 0 }} chưa đọc</span>
@if(count($notificationItems ?? []) > 0)
<form action="/modules/discuss/notifications/read" method="post">@csrf<button class="quiet" name="all" value="1">Đánh dấu tất cả đã đọc</button></form>
@endif
</div></div>
<p class="hint">Hiển thị tối đa 50 thông báo mới nhất. Thông báo từ kênh đã rời hoặc bị gỡ sẽ được che nội dung.</p>
</div>
<div class="pad">
@php($kindLabels = ['mention' => 'Đề cập', 'reply' => 'Trả lời', 'channel_invite' => 'Mời vào kênh', 'archive' => 'Lưu trữ kênh', 'ai_ready' => 'AI sẵn sàng'])
@forelse($notificationItems ?? [] as $item)
<div class="msg">
<div style="min-width:0;flex:1">
<div class="row">
<span class="tag">{{ $kindLabels[$item['kind']] ?? $item['kind'] }}</span>
<b>{{ $item['channel_label'] }}</b>
<time>{{ $item['created_at'] }}</time>
@if($item['muted'])<small>Tắt nhắc</small>@endif
@if($item['read_at'])<small>Đã đọc</small>@else<span class="tag">Chưa đọc</span>@endif
</div>
@if($item['has_access'] && $item['snippet'])
<p class="text">{{ $item['snippet'] }}</p>
@endif
<div class="row" style="margin-top:6px">
@if($item['has_access'] && $item['link'])
<a href="{{ $item['link'] }}">Mở kênh</a>
@endif
@if(!$item['read_at'])
<form action="/modules/discuss/notifications/read" method="post">@csrf<button class="quiet" name="notification" value="{{ $item['id'] }}">Đánh dấu đã đọc</button></form>
@endif
</div>
</div></div>
@empty
<div class="empty">Chưa có thông báo nào.</div>
@endforelse
</div>
@elseif(!$channel)
<div class="empty"><div class="mark">#</div><h2>Bắt đầu một cuộc thảo luận</h2><p>Tạo kênh riêng rồi mời thành viên bằng email của họ.</p></div>
@else
<div class="pad line">
<div class="spread"><h1># {{ $channel->name }}</h1><span class="tag">{{ $channel->archived_at?'Đã lưu trữ':'Riêng tư' }}</span></div>
<p class="hint">{{ $channel->purpose }}</p>
@if(app()->environment('local', 'testing') && !$channel->archived_at)
<a class="tag" href="/modules/discuss/ai/{{ $channel->id }}">✦ Tóm tắt kênh và tìm việc cần làm</a>
@endif
@if(!empty($archiveAlert))<div class="hint"><span class="tag">Thông báo lưu trữ kênh</span></div>@endif
@if(isset($unread[$channel->id]))
<form action="/modules/discuss/read" method="post">@csrf<button name="channel" value="{{ $channel->id }}" class="quiet">Đánh dấu đã đọc · {{ $unread[$channel->id] }} thông báo</button></form>
@endif
<form class="row" style="margin-top:14px" method="get"><input type="hidden" name="channel" value="{{ $channel->id }}">
<select name="scope" aria-label="Phạm vi tìm">
<option value="channel" @selected(($scope ?? 'channel') === 'channel')>Kênh này</option>
<option value="all" @selected(($scope ?? 'channel') === 'all')>Tất cả kênh</option>
</select>
<input class="grow" type="search" name="q" placeholder="Tìm tin nhắn" aria-label="Tìm tin" value="{{ request('q') }}">
<input type="date" name="from" value="{{ request('from') }}" aria-label="Từ ngày">
<input type="date" name="to" value="{{ request('to') }}" aria-label="Đến ngày">
<button>Tìm</button><a href="?channel={{ $channel->id }}" class="hint">Đặt lại</a></form>
</div>
<div class="pad">
<div class="spread"><small>{{ ($scope ?? 'channel') === 'all' ? 'Kết quả tìm trên tất cả kênh đang tham gia' : ($messages->onFirstPage()?'Tin nhắn gần nhất':'Lịch sử kênh') }}</small>
<div class="row">
@if(($scope ?? 'channel') === 'channel')
<button type="button" class="quiet" id="poll-refresh">Làm mới</button>
<label class="hint" style="display:flex;align-items:center;gap:4px"><input type="checkbox" id="poll-auto"> Tự làm mới (15s)</label>
<small class="hint" id="poll-status" aria-live="polite"></small>
@endif
@if($messages->hasMorePages())<a href="{{ $messages->nextPageUrl() }}">← Cũ hơn</a>@endif
@if($messages->previousPageUrl())<a href="{{ $messages->previousPageUrl() }}">Mới hơn →</a>@endif</div></div>
<div id="messages-list" data-channel-id="{{ $channel->id }}" data-row-version="{{ $channel->row_version }}" data-last-id="{{ $messages ? (int) ($messages->getCollection()->max('id') ?? 0) : 0 }}">
@forelse($messages->getCollection()->reverse() as $m)
@php($isAllScope = ($scope ?? 'channel') === 'all')
@php($who = $isAllScope ? (in_array($m->author_id, ($searchActiveByChannel[$m->channel_id] ?? []), true) ? ($searchNames[$m->author_id] ?? 'Cựu thành viên') : 'Cựu thành viên') : ($members[$m->author_id] ?? 'Cựu thành viên'))
@php($msgChannel = $isAllScope ? $m->channel : $channel)
<div class="msg" id="m{{ $m->id }}" data-message-id="{{ $m->id }}"><span class="avatar">{{ mb_strtoupper(mb_substr($who,0,1)) }}</span>
<div style="min-width:0;flex:1"><div class="row"><b>{{ $who }}</b><time>{{ $m->sent_at->format('H:i · d/m/Y') }}</time>
@if($isAllScope && $msgChannel)
<a class="tag" href="?channel={{ $msgChannel->id }}#m{{ $m->id }}"># {{ $msgChannel->name }}@if($msgChannel->archived_at) (Lưu trữ)@endif</a>
@endif
@if(!$isAllScope && $m->status->value!=='retracted' && isset($alerts[$m->id]))
<span class="tag">{{ $alerts[$m->id]==='mention'?'Đã nhắc đến bạn':'Trả lời bạn' }}</span>
@endif
@if($m->edit_version>1 && $m->body)<small>Đã sửa</small>@endif
@if($m->author_id==auth()->id())<span class="tag">Bạn</span>@endif</div>
@if($m->status->value==='retracted')<i class="hint">Tin nhắn đã được thu hồi</i>
@else
@if($m->replyTo)<blockquote>↳ {{ Str::limit($m->replyTo->body ?: 'Tin đã thu hồi',160) }}</blockquote>@endif
<p class="text">{{ $m->body }}</p>
@foreach($m->attachments as $file)
@php($canManageAtt = in_array((int) $file->id, $manageableAttachmentIds ?? [], true))
@php($attRevokedForMe = in_array($file->id, $myRevokedAttachments ?? [], true))
@php($attRevs = ($revocations[$file->id] ?? collect())->keyBy('user_id'))
<div>
@if($file->source_type->value === 'documents_ref')
@php($dv = $docViews[$file->id] ?? ['allowed' => false, 'label' => 'Tài liệu bị giới hạn', 'can_download' => false])
@if(!$dv['allowed'])<small class="danger">Tài liệu bị giới hạn</small>
@elseif($dv['can_download'])<a href="/modules/discuss/attachments/{{ $file->id }}">↓ {{ $dv['label'] }}</a>
@else<span>{{ $dv['label'] }}</span> <small class="hint">(chỉ xem)</small>@endif
@elseif($attRevokedForMe)<small class="danger">Tệp đã bị thu hồi quyền truy cập</small>
@else<a href="/modules/discuss/attachments/{{ $file->id }}">↓ {{ $file->original_name }}</a>@endif
@if(!$isAllScope && $canManageAtt && count($members) > 1)
<details><summary>Quyền tệp</summary>
<form method="post" action="/modules/discuss/attachments/revoke" class="row">@csrf
<input type="hidden" name="channel" value="{{ $channel->id }}">
<input type="hidden" name="attachment" value="{{ $file->id }}">
<select name="user" aria-label="Thành viên" required>
@foreach($members as $mid=>$mname)@if($mid!=auth()->id())<option value="{{ $mid }}">{{ $mname }}@if(isset($attRevs[$mid]) && !$attRevs[$mid]->reinstated_at) (đã thu hồi)@endif</option>@endif @endforeach
</select>
<input name="reason" maxlength="255" placeholder="Lý do" aria-label="Lý do">
<button class="quiet danger" name="reinstate" value="0">Thu hồi</button>
<button class="quiet" name="reinstate" value="1">Khôi phục</button>
</form>
@foreach($attRevs as $uid=>$revRow)
@if(!$revRow->reinstated_at)<small class="hint">Đã thu hồi: {{ $members[$uid] ?? ('#'.$uid) }}@if($revRow->reason) — {{ $revRow->reason }}@endif</small>@endif
@endforeach
</details>
@endif
</div>
@endforeach
@if(!$isAllScope && !$channel->archived_at)
<div class="row"><button class="quiet" type="button" data-reply="{{ $m->id }}" data-name="{{ $who }}">Trả lời</button>
@if($m->author_id==auth()->id())
<details class="grow"><summary>Chỉnh sửa</summary>
<form method="post" action="/modules/discuss/revise" class="stack">@csrf
<input type="hidden" name="channel" value="{{ $channel->id }}"><input type="hidden" name="message" value="{{ $m->id }}"><input type="hidden" name="revision" value="{{ $m->edit_version }}">
<textarea name="body" maxlength="6000">{{ $m->body }}</textarea>
<div class="row"><button>Lưu</button><button class="quiet danger" name="retract" value="1">Thu hồi</button></div></form></details>
@endif</div>
@endif
@endif</div></div>
@empty
<div class="empty">{{ request()->hasAny(['q','from','to']) || ($scope ?? 'channel') === 'all' ? 'Không tìm thấy tin phù hợp.' : 'Chưa có tin nhắn. Hãy gửi lời chào đầu tiên.' }}</div>
@endforelse
</div>
@if(($scope ?? 'channel') !== 'all' && !$channel->archived_at)
<form class="panel" method="post" enctype="multipart/form-data" action="/modules/discuss/messages">@csrf
<input type="hidden" name="channel" value="{{ $channel->id }}"><input type="hidden" name="request_id" value="{{ Str::uuid() }}">
<input type="hidden" name="reply" id="reply"><button id="cancel" class="quiet" hidden type="button"></button>
<textarea id="body" required name="body" rows="3" maxlength="6000" placeholder="Viết tin nhắn cho kênh…" aria-label="Tin nhắn">{{ old('body') }}</textarea>
<div class="row"><select name="mention" aria-label="Đề cập"><option value="">@ Đề cập</option>@foreach($members as $id=>$name)@if($id!=auth()->id())<option value="{{ $id }}">{{ $name }}</option>@endif @endforeach</select>
<input class="grow" aria-label="Tệp đính kèm" type="file" accept=".txt,.pdf,.png,.jpg,.jpeg" name="attachment">
<button class="primary">Gửi tin ↗</button></div>
<div class="row" style="margin-top:8px"><input class="grow" name="document_code" maxlength="64" placeholder="Mã tài liệu Documents (tùy chọn)" aria-label="Mã tài liệu" value="{{ old('document_code') }}">
<input type="number" min="1" name="document_version" placeholder="Phiên bản (tùy chọn)" aria-label="Phiên bản tài liệu" value="{{ old('document_version') }}"></div>
<small>PDF, TXT, PNG hoặc JPG · tối đa 10 MB · Đính kèm tài liệu Documents không tự cấp quyền cho thành viên kênh</small></form>
<script>
const reply=document.querySelector('#reply'),cancel=document.querySelector('#cancel');
document.querySelectorAll('[data-reply]').forEach(el=>el.onclick=()=>{
 reply.value=el.dataset.reply;cancel.hidden=false;cancel.textContent='Trả lời '+el.dataset.name+'  ×';document.querySelector('#body').focus();
});
cancel.onclick=()=>{reply.value='';cancel.hidden=true};
</script>
@elseif($channel->archived_at)<p class="hint">Kênh đang lưu trữ. Chỉ chủ kênh có thể mở lại.</p>@endif
@if(($scope ?? 'channel') === 'channel' && $channel)
<script>
(() => {
  const list = document.querySelector('#messages-list');
  const btn = document.querySelector('#poll-refresh');
  const auto = document.querySelector('#poll-auto');
  const status = document.querySelector('#poll-status');
  if (!list || !btn || !auto || !status) return;
  const channelId = Number(list.dataset.channelId || 0);
  let lastId = Number(list.dataset.lastId || 0);
  let rowVersion = Number(list.dataset.rowVersion || 0);
  let timer = null;
  let busy = false;

  const stopAuto = () => {
    auto.checked = false;
    if (timer !== null) {
      clearInterval(timer);
      timer = null;
    }
  };

  const renderMessage = (m) => {
    const existing = list.querySelector('[data-message-id="' + String(Number(m.id)) + '"]');
    if (existing) return;
    const empty = list.querySelector('.empty');
    if (empty) empty.remove();

    const wrap = document.createElement('div');
    wrap.className = 'msg';
    wrap.id = 'm' + String(Number(m.id));
    wrap.dataset.messageId = String(Number(m.id));

    const avatar = document.createElement('span');
    avatar.className = 'avatar';
    const who = typeof m.author_name === 'string' && m.author_name ? m.author_name : 'Cựu thành viên';
    avatar.textContent = who.slice(0, 1).toUpperCase();

    const bodyWrap = document.createElement('div');
    bodyWrap.style.minWidth = '0';
    bodyWrap.style.flex = '1';

    const meta = document.createElement('div');
    meta.className = 'row';
    const author = document.createElement('b');
    author.textContent = who;
    meta.appendChild(author);

    if (m.sent_at) {
      const t = document.createElement('time');
      t.textContent = String(m.sent_at);
      meta.appendChild(t);
    }
    if (m.edit_version > 1 && m.body) {
      const ed = document.createElement('small');
      ed.textContent = 'Đã sửa';
      meta.appendChild(ed);
    }
    bodyWrap.appendChild(meta);

    if (m.retracted) {
      const ret = document.createElement('i');
      ret.className = 'hint';
      ret.textContent = 'Tin nhắn đã được thu hồi';
      bodyWrap.appendChild(ret);
    } else {
      const p = document.createElement('p');
      p.className = 'text';
      p.textContent = typeof m.body === 'string' ? m.body : '';
      bodyWrap.appendChild(p);

      if (Array.isArray(m.attachments)) {
        m.attachments.forEach((att) => {
          const row = document.createElement('div');
          const attId = Number(att.id);
          const label = typeof att.label === 'string' ? att.label : 'Tài liệu bị giới hạn';
          if (!att.allowed || att.revoked) {
            const s = document.createElement('small');
            s.className = 'danger';
            s.textContent = label;
            row.appendChild(s);
          } else if (att.can_download && Number.isInteger(attId) && attId > 0) {
            const a = document.createElement('a');
            a.setAttribute('href', '/modules/discuss/attachments/' + String(attId));
            a.textContent = '↓ ' + label;
            row.appendChild(a);
          } else {
            const sp = document.createElement('span');
            sp.textContent = label;
            row.appendChild(sp);
          }
          bodyWrap.appendChild(row);
        });
      }
    }

    wrap.appendChild(avatar);
    wrap.appendChild(bodyWrap);
    list.appendChild(wrap);
  };

  const applyRetracted = (ids) => {
    if (!Array.isArray(ids)) return;
    ids.forEach((rawId) => {
      const id = Number(rawId);
      if (!Number.isInteger(id) || id <= 0) return;
      const el = list.querySelector('[data-message-id="' + String(id) + '"]');
      if (!el) return;
      const content = el.children[1];
      if (!content) return;
      if (content.querySelector('i.hint') && !content.querySelector('p.text')) return;
      const meta = content.querySelector('.row');
      const ret = document.createElement('i');
      ret.className = 'hint';
      ret.textContent = 'Tin nhắn đã được thu hồi';
      content.replaceChildren();
      if (meta) content.appendChild(meta);
      content.appendChild(ret);
    });
  };

  const pollOnce = async () => {
    if (busy || !Number.isInteger(channelId) || channelId <= 0) return;
    busy = true;
    try {
      const qs = new URLSearchParams({
        channel: String(channelId),
        after_id: String(lastId),
        since_version: String(rowVersion),
      });
      const res = await fetch('/modules/discuss/poll?' + qs.toString(), {
        headers: { 'Accept': 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store',
      });
      if (res.status === 404 || res.status === 403) {
        stopAuto();
        status.textContent = 'Không còn quyền truy cập kênh.';
        return;
      }
      if (!res.ok) {
        status.textContent = 'Không thể làm mới (' + String(res.status) + ').';
        return;
      }
      const data = await res.json();
      if (Array.isArray(data.messages)) {
        data.messages.forEach((m) => {
          renderMessage(m);
          const mid = Number(m.id);
          if (Number.isInteger(mid) && mid > lastId) {
            lastId = mid;
          }
        });
        list.dataset.lastId = String(lastId);
      }
      applyRetracted(data.retracted_ids);
      const badge = document.querySelector('#sidebar-unread-total');
      if (badge && typeof data.unread_total === 'number') {
        badge.textContent = String(data.unread_total);
      }
      if (data.channel_changed && data.channel && typeof data.channel.row_version === 'number') {
        rowVersion = data.channel.row_version;
        list.dataset.rowVersion = String(rowVersion);
        status.textContent = 'Kênh đã thay đổi (v' + String(rowVersion) + '), hãy tải lại trang.';
      } else {
        const unread = typeof data.unread_total === 'number' ? data.unread_total : 0;
        status.textContent = 'Đã làm mới · ' + String(unread) + ' chưa đọc';
      }
    } catch (_err) {
      status.textContent = 'Lỗi kết nối khi làm mới.';
    } finally {
      busy = false;
    }
  };

  btn.addEventListener('click', pollOnce);
  auto.addEventListener('change', () => {
    if (auto.checked) {
      if (timer === null) {
        timer = setInterval(pollOnce, 15000);
      }
      status.textContent = 'Đang bật tự làm mới mỗi 15 giây.';
    } else {
      stopAuto();
      status.textContent = 'Đã tắt tự làm mới.';
    }
  });
})();
</script>
@endif
@if(($scope ?? 'channel') === 'channel' && $channel && !empty($isOwner))
<hr><details class="panel"><summary>Nhật ký kênh (chỉ chủ kênh)</summary>
@forelse($auditLogs ?? [] as $log)
<div style="padding:8px 0;border-bottom:1px solid #edf0f4">
<div class="row"><span class="tag">{{ $log->action }}</span><b>{{ $auditActors[$log->actor_id] ?? ($log->actor_id ? '#'.$log->actor_id : 'Hệ thống') }}</b><small>{{ $log->entity_type }} #{{ $log->entity_id }}</small><time>{{ $log->created_at }}</time></div>
@if($log->reason)<div class="hint">Lý do: {{ $log->reason }}</div>@endif
@if($log->before_state)<div class="hint">Trước: {{ $log->before_state }}</div>@endif
@if($log->after_state)<div class="hint">Sau: {{ $log->after_state }}</div>@endif
</div>
@empty
<p class="hint">Chưa có nhật ký nào.</p>
@endforelse
</details>
@endif
</div>
@endif
</section>
</main>
</body></html>
