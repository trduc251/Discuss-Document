<aside class="dsc-sidebar" id="dsc-sidebar" aria-label="Điều hướng kênh">
  <button type="button" class="quiet dsc-only-mobile" data-dismiss-pane="dsc-sidebar">Đóng danh sách kênh ×</button>
  <div class="row">
    <input type="search" id="dsc-quick-filter" class="grow" placeholder="Tìm nhanh kênh (Ctrl+K)" aria-label="Tìm nhanh kênh">
    <button type="button" class="primary" id="btn-open-create-channel" title="Tạo kênh mới">＋</button>
  </div>

  @if(app()->environment('local', 'testing'))
    <a class="dsc-item" href="/modules/discuss/ai/demo"><span class="dsc-icon">✦</span><span class="dsc-label">Thử AI với hội thoại mẫu</span></a>
  @endif

  <a class="dsc-item {{ ($scope ?? 'channel') === 'notifications' ? 'on' : '' }}" href="?scope=notifications">
    <span class="dsc-icon">!</span>
    <span class="dsc-label">Thông báo</span>
    <span class="count" id="sidebar-unread-total" @if(!$unreadTotal) hidden @endif>{{ $unreadTotal }}</span>
  </a>

  <div class="dsc-sec-head">
    <span>Kênh công khai</span>
    <button type="button" class="quiet" id="btn-open-discover">Khám phá</button>
  </div>
  @forelse($publicChannels ?? [] as $c)
    <a class="dsc-item {{ ($scope ?? 'channel') !== 'notifications' && $channel?->id == $c->id ? 'on' : '' }}"
       href="?channel={{ $c->id }}" data-channel-item data-channel-name="{{ $c->name }}">
      <span class="dsc-icon">🌐</span>
      <span class="dsc-label">{{ $c->name }}</span>
      @if($c->archived_at)<small>Lưu trữ</small>@endif
      @if(in_array($c->id, $mutedChannels ?? [], true))<small>Tắt nhắc</small>@endif
      @if(isset($unread[$c->id]))<span class="count">{{ $unread[$c->id] }}</span>@endif
    </a>
  @empty
    <small style="padding:2px 10px">Chưa có kênh công khai.</small>
  @endforelse

  <div class="dsc-sec-head">
    <span>Kênh riêng tư</span>
    <span class="tag">{{ count($privateChannels ?? []) }}</span>
  </div>
  @forelse($privateChannels ?? [] as $c)
    <a class="dsc-item {{ ($scope ?? 'channel') !== 'notifications' && $channel?->id == $c->id ? 'on' : '' }}"
       href="?channel={{ $c->id }}" data-channel-item data-channel-name="{{ $c->name }}">
      <span class="dsc-icon">🔒</span>
      <span class="dsc-label">{{ $c->name }}</span>
      @if($c->archived_at)<small>Lưu trữ</small>@endif
      @if(in_array($c->id, $mutedChannels ?? [], true))<small>Tắt nhắc</small>@endif
      @if(isset($unread[$c->id]))<span class="count">{{ $unread[$c->id] }}</span>@endif
    </a>
  @empty
    <small style="padding:2px 10px">Chưa có kênh riêng.</small>
  @endforelse

  <div class="dsc-sec-head">
    <span>Tin nhắn cá nhân</span>
    <button type="button" class="quiet" id="btn-open-dm">＋ DM</button>
  </div>
  @forelse($directChannels ?? [] as $c)
    @php($dmName = $dmDisplayNames[$c->id] ?? $c->name)
    @php($peerIsOnline = !empty($dmPeerOnline[$c->id]))
    <a class="dsc-item {{ ($scope ?? 'channel') !== 'notifications' && $channel?->id == $c->id ? 'on' : '' }}"
       href="?channel={{ $c->id }}" data-channel-item data-channel-name="{{ $dmName }}" data-dm-channel-id="{{ $c->id }}">
      <span class="dsc-icon dsc-dm-avatar">
        @<span class="dsc-presence-dot {{ $peerIsOnline ? 'online' : '' }}" title="{{ $peerIsOnline ? 'Trực tuyến' : 'Ngoại tuyến' }}"></span>
      </span>
      <span class="dsc-label">{{ $dmName }}</span>
      @if(in_array($c->id, $mutedChannels ?? [], true))<small>Tắt nhắc</small>@endif
      @if(isset($unread[$c->id]))<span class="count">{{ $unread[$c->id] }}</span>@endif
    </a>
  @empty
    <small style="padding:2px 10px">Chưa có tin nhắn cá nhân.</small>
  @endforelse

  <hr>
  <button type="button" class="dsc-item quiet" id="btn-open-deleted-channels" style="width:100%;justify-content:flex-start"><span class="dsc-icon">↺</span><span class="dsc-label">Kênh đã xóa / Khôi phục</span></button>
  <details @if(!$channel) open @endif>
    <summary>Tạo kênh nhanh</summary>
    <form action="/modules/discuss/channels" method="post" class="stack">@csrf
      <input name="name" required maxlength="160" placeholder="Tên kênh" aria-label="Tên kênh">
      <textarea name="purpose" maxlength="500" placeholder="Mục đích (tùy chọn)" aria-label="Mục đích"></textarea>
      <button class="primary">Tạo kênh</button>
    </form>
  </details>
</aside>
