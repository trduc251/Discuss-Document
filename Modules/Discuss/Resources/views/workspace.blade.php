<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Discuss · ERP.Core</title>
<link rel="stylesheet" href="/modules/discuss/assets/css/discuss.css">
</head>
<body>
<header class="dsc-topbar">
  <div class="row">
    <button type="button" class="quiet dsc-only-mobile" id="dsc-toggle-sidebar" aria-label="Mở danh sách kênh">☰</button>
    <button type="button" class="quiet" id="dsc-collapse-sidebar" title="Thu gọn / mở rộng thanh bên" aria-label="Thu gọn thanh bên">◧</button>
    <a class="dsc-brand" href="/modules/discuss"><span class="dsc-mark">#</span>Discuss</a>
  </div>
  <nav class="dsc-topnav">
    <a href="/">Ứng dụng</a>
    @can('access Documents')<a href="/modules/documents">Documents</a>@endcan
    <a href="/modules/discuss/examples">Bài mẫu</a>
    <button type="button" class="quiet" id="dsc-theme-toggle">☾ Tối</button>
    <span>{{ auth()->user()->email }}</span>
    <form method="post" action="/logout" id="dsc-logout-form">@csrf<button class="quiet">Đăng xuất</button></form>
  </nav>
</header>

@if ($errors->any())
  <div role="alert" class="notice">{{ $errors->first() }}</div>
@endif

<div class="dsc-shell {{ (($scope ?? 'channel') === 'notifications' || !$channel) ? 'no-right' : '' }}">
  @include('discuss::partials.sidebar')

  <main class="dsc-main">
    @if(($scope ?? 'channel') === 'notifications')
      <div class="dsc-header">
        <div class="dsc-header-top">
          <h1>Thông báo</h1>
          <div class="row">
            <span class="tag">{{ $unreadTotal ?? 0 }} chưa đọc</span>
            @if(count($notificationItems ?? []) > 0)
              <form action="/modules/discuss/notifications/read" method="post">@csrf
                <button class="quiet" name="all" value="1">Đánh dấu tất cả đã đọc</button>
              </form>
            @endif
          </div>
        </div>
        <p class="hint">Hiển thị tối đa 50 thông báo mới nhất. Thông báo từ kênh đã rời hoặc bị gỡ sẽ được che nội dung.</p>
      </div>
      <div class="dsc-scroll">
        @php($kindLabels = ['mention' => 'Đề cập', 'reply' => 'Trả lời', 'thread_reply' => 'Trả lời luồng', 'channel_invite' => 'Mời vào kênh', 'ownership_transferred' => 'Chuyển chủ kênh', 'archive' => 'Lưu trữ kênh', 'external' => 'Hệ thống', 'ai_ready' => 'AI sẵn sàng'])
        @forelse($notificationItems ?? [] as $item)
          <div class="msg">
            <div style="min-width:0;flex:1">
              <div class="row">
                <span class="tag">{{ $kindLabels[$item['kind']] ?? $item['kind'] }}</span>
                <b>{{ $item['channel_label'] }}</b>
                <time>{{ $item['created_at'] }}</time>
                @if($item['muted'])<small>Tắt nhắc</small>@endif
                @if($item['read_at'])<small>Đã đọc</small>@else<span class="tag ok">Chưa đọc</span>@endif
              </div>
              @if($item['has_access'] && $item['snippet'])
                <p class="text">{{ $item['snippet'] }}</p>
              @endif
              <div class="dsc-msg-actions">
                @if($item['has_access'] && $item['link'])
                  <a href="{{ $item['link'] }}">Mở kênh</a>
                @endif
                @if(!$item['read_at'])
                  <form action="/modules/discuss/notifications/read" method="post">@csrf
                    <button class="quiet" name="notification" value="{{ $item['id'] }}">Đánh dấu đã đọc</button>
                  </form>
                @endif
              </div>
            </div>
          </div>
        @empty
          <div class="empty">Chưa có thông báo nào.</div>
        @endforelse
      </div>
    @elseif(!$channel)
      <div class="empty" style="margin:auto">
        <div class="dsc-mark">#</div>
        <h2>Bắt đầu một cuộc thảo luận</h2>
        <p>Tạo kênh công khai/riêng tư hoặc mở tin nhắn cá nhân với đồng nghiệp.</p>
      </div>
    @else
      @include('discuss::partials.channel-header')
      @include('discuss::partials.message-list')
      @include('discuss::partials.composer')
    @endif
  </main>

  @if(($scope ?? 'channel') !== 'notifications' && $channel)
    @include('discuss::partials.right-panel')
  @endif
</div>

@include('discuss::partials.modals')

@php($clientMembers = collect($members ?? [])->map(fn ($name, $id) => ['user_id' => (int) $id, 'name' => (string) $name, 'email' => ''])->values()->all())
<script type="application/json" id="dsc-config">{!! json_encode([
    'userId' => (int) auth()->id(),
    'unitKey' => $unitKey ?? 'default',
    'channelId' => $channel ? (int) $channel->id : 0,
    'rowVersion' => $channel ? (int) $channel->row_version : 0,
    'archived' => $channel ? ($channel->archived_at !== null) : false,
    'lastId' => ($messages ?? null) ? (int) ($messages->getCollection()->max('id') ?? 0) : 0,
    'oldestId' => ($messages ?? null) ? (int) ($messages->getCollection()->min('id') ?? 0) : 0,
    'aroundId' => $aroundId ?? null,
    'liveView' => $scope === 'channel' && !$hasSearch && $messages?->onFirstPage(),
    'revisionCursor' => $revisionCursor,
    'maxFiles' => (int) config('discuss.upload.max_files'),
    'maxFileKb' => (int) config('discuss.upload.max_kb'),
    'allowThreadAnalysis' => app()->environment('local', 'testing') && $channel && !$channel->isDirect() && !$channel->archived_at,
    'realtimeDriver' => config('discuss.realtime.driver', 'polling'),
    'pollMinMs' => (int) config('discuss.poll.min_ms', 2500),
    'pollMaxMs' => (int) config('discuss.poll.max_ms', 15000),
    'members' => $members ?? [],
    'membersList' => $clientMembers,
    'allowedReactions' => $allowedReactions ?? [],
    'onlineUserIds' => $onlineUserIds ?? [],
    'pinnedCount' => $pinnedCount ?? 0,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<script type="module" src="/modules/discuss/assets/js/discuss-app.js"></script>
</body>
</html>
