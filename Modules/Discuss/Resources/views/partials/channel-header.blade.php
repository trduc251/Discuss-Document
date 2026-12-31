<div class="dsc-header">
  <div class="dsc-header-top">
    <div class="dsc-title-wrap">
      @if($channel->avatar_path)
        <img class="dsc-ch-avatar" src="/modules/discuss/channels/{{ $channel->id }}/avatar" alt="Ảnh kênh">
      @else
        <span class="dsc-mark">{{ $channel->isDirect() ? '@' : ($channel->isPublic() ? '🌐' : '#') }}</span>
      @endif
      <div style="min-width:0">
        <h1>{{ $channel->isDirect() ? ($dmDisplayNames[$channel->id] ?? $channel->name) : '# '.$channel->name }}</h1>
        <div class="row" style="gap:6px">
          @if($channel->archived_at)
            <span class="tag warn">Đã lưu trữ</span>
          @elseif($channel->isDirect())
            <span class="tag"><span class="dsc-presence-dot {{ !empty($dmPeerOnline[$channel->id]) ? 'online' : '' }}" id="dsc-header-presence"></span> {{ !empty($dmPeerOnline[$channel->id]) ? 'Trực tuyến' : 'Ngoại tuyến' }}</span>
          @elseif($channel->isPublic())
            <span class="tag ok">Công khai</span>
          @else
            <span class="tag">Riêng tư</span>
          @endif
          <small>{{ count($members) }} thành viên</small>
          <span class="dsc-conn"><span class="dsc-dot" id="dsc-conn-dot"></span><span id="dsc-conn-text">Sẵn sàng</span></span>
        </div>
      </div>
    </div>

    <div class="row">
      @if($scope === 'channel' && !$hasSearch && $messages->onFirstPage())
        <button type="button" class="quiet" id="poll-refresh">Làm mới</button>
        <label class="dsc-auto-poll">
          <input type="checkbox" id="poll-auto"> Tự làm mới
        </label>
        <small class="hint" id="poll-status" aria-live="polite"></small>
      @endif
      <button type="button" class="quiet" id="dsc-toggle-pins" title="Xem tin nhắn đã ghim" @if(($pinnedCount ?? 0) === 0) hidden @endif>📌 <span id="dsc-pinned-count">{{ $pinnedCount ?? 0 }}</span> đã ghim</button>
      <button type="button" class="quiet" id="dsc-toggle-search" aria-controls="dsc-search-form" aria-expanded="false">Tìm kiếm</button>
      <button type="button" class="quiet" id="dsc-toggle-right" aria-controls="dsc-right">Thông tin</button>
    </div>
  </div>

  @if($channel->purpose && !$channel->isDirect())
    <p class="hint">{{ $channel->purpose }}</p>
  @endif

  @if(app()->environment('local', 'testing') && !$channel->archived_at && !$channel->isDirect())
    <div class="row">
      <a class="tag" href="/modules/discuss/ai/{{ $channel->id }}">✦ Tóm tắt kênh và tìm việc cần làm</a>
    </div>
  @endif

  @if(!empty($archiveAlert))
    <div class="hint"><span class="tag warn">Thông báo lưu trữ kênh</span></div>
  @endif

  @if(isset($unread[$channel->id]))
    <form action="/modules/discuss/read" method="post">@csrf
      <button name="channel" value="{{ $channel->id }}" class="quiet">Đánh dấu đã đọc · {{ $unread[$channel->id] }} thông báo</button>
    </form>
  @endif

  <div id="dsc-channel-change" class="notice" role="status" hidden>
    Thông tin hoặc quyền trong kênh đã thay đổi. <a href="?channel={{ $channel->id }}">Tải lại kênh</a>
  </div>
  <form class="row" method="get" id="dsc-search-form"  @if(!$hasSearch && $scope !== 'all') hidden @endif>
    <input type="hidden" name="channel" value="{{ $channel->id }}">
    <select name="scope" id="dsc-search-scope" aria-label="Phạm vi tìm">
      <option value="channel" @selected(($scope ?? 'channel') === 'channel')>Kênh này</option>
      <option value="all" @selected(($scope ?? 'channel') === 'all')>Tất cả kênh</option>
    </select>
    <input class="grow" type="search" name="q" id="dsc-search-q" placeholder="Tìm tin nhắn…" aria-label="Tìm tin" value="{{ request('q') }}">
    <select name="author_id" id="dsc-search-author" aria-label="Người gửi">
      <option value="">Mọi người gửi</option>
      @foreach($members as $mid => $mname)
        <option value="{{ $mid }}" @selected((string) request('author_id') === (string) $mid)>{{ $mname }}</option>
      @endforeach
    </select>
    <input type="date" name="from" id="dsc-search-from" value="{{ request('from') }}" aria-label="Từ ngày">
    <input type="date" name="to" id="dsc-search-to" value="{{ request('to') }}" aria-label="Đến ngày">
    <label class="hint" style="display:flex;align-items:center;gap:4px">
      <input type="checkbox" name="has_attachments" id="dsc-search-has-file" value="1" @checked(request()->boolean('has_attachments'))> Có tệp
    </label>
    <button type="submit">Tìm</button>
    <button type="button" class="quiet" id="btn-search-api">Tìm nâng cao</button>
    <a href="?channel={{ $channel->id }}" class="hint">Đặt lại</a>
  </form>
</div>
<div class="dsc-banner" id="dsc-offline-banner" role="status" hidden>
  <span>Bạn đang mất kết nối mạng. Tin nhắn văn bản sẽ được lưu tạm và tự động gửi lại khi có mạng.</span>
</div>
