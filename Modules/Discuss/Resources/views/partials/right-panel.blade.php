<aside class="dsc-right" id="dsc-right" aria-label="Chi tiết kênh">
  <button type="button" class="quiet dsc-close-right" data-dismiss-pane="dsc-right">Đóng thông tin ×</button>
  <div class="dsc-tabs" role="tablist" aria-label="Chi tiết kênh">
    <button type="button" class="dsc-tab on" data-tab="info" role="tab">Thông tin</button>
    <button type="button" class="dsc-tab" data-tab="members" role="tab">Thành viên</button>
    <button type="button" class="dsc-tab" data-tab="pins" role="tab">Ghim</button>
    <button type="button" class="dsc-tab" data-tab="files" role="tab">Tệp</button>
    <button type="button" class="dsc-tab" data-tab="notif" role="tab">Thông báo</button>
    <button type="button" class="dsc-tab" data-tab="thread" role="tab">Luồng</button>
  </div>

  <!-- Tab: Info & Owner Audit -->
  <div class="dsc-tab-body on" data-tab-body="info">
    <div class="panel">
      <h3>Thông tin kênh</h3>
      <p class="hint">{{ $channel->purpose ?: 'Chưa có mô tả.' }}</p>
      <div class="row" style="margin-top:8px">
        <span class="tag">{{ $channel->isDirect() ? 'Tin nhắn cá nhân' : ($channel->isPublic() ? 'Công khai' : 'Riêng tư') }}</span>
        <span class="tag">v{{ $channel->row_version }}</span>
      </div>
    </div>

    @if(!empty($isOwner) && !$channel->archived_at && !$channel->isDirect())
      <details class="panel">
        <summary>Sửa thông tin kênh</summary>
        <form action="/modules/discuss/channels/update" method="post" class="stack">@csrf
          <input type="hidden" name="channel" value="{{ $channel->id }}">
          <input type="hidden" name="row_version" value="{{ $channel->row_version }}">
          <input name="name" required maxlength="160" value="{{ $channel->name }}" aria-label="Tên kênh mới">
          <textarea name="purpose" maxlength="500" placeholder="Mục đích (tùy chọn)" aria-label="Mục đích kênh">{{ $channel->purpose }}</textarea>
          <button type="submit">Lưu thông tin</button>
        </form>
      </details>

      <div class="panel stack">
        <h3>Quản trị kênh</h3>
        <button type="button" id="btn-open-visibility">Đổi quyền riêng tư</button>
        @if(count($members) > 1)
          <button type="button" id="btn-open-transfer">Chuyển quyền chủ kênh</button>
        @endif
      </div>
    @endif

    @if(!empty($isOwner) && !$channel->isDirect())
      <div class="panel stack">
        <form action="/modules/discuss/archive" method="post">@csrf
          <input type="hidden" name="channel" value="{{ $channel->id }}">
          <input type="hidden" name="row_version" value="{{ $channel->row_version }}">
          <button class="danger" name="archived" value="{{ $channel->archived_at ? 0 : 1 }}" style="width:100%">
            {{ $channel->archived_at ? 'Mở lại kênh' : 'Lưu trữ kênh' }}
          </button>
        </form>
        <button type="button" class="quiet danger" id="btn-open-delete-channel" style="width:100%">Xóa mềm kênh (có khôi phục)</button>
      </div>
    @endif

    @if(!empty($canLeaveChannel))
      <div class="panel">
        <button type="button" class="danger" id="btn-leave-channel" style="width:100%">Rời kênh</button>
      </div>
    @endif

    @if(($scope ?? 'channel') === 'channel' && !empty($isOwner))
      <details class="panel">
        <summary>Nhật ký kênh (chỉ chủ kênh)</summary>
        @forelse($auditLogs ?? [] as $log)
          <div style="padding:8px 0;border-bottom:1px solid var(--border)">
            <div class="row">
              <span class="tag">{{ $log->action }}</span>
              <b>{{ $auditActors[$log->actor_id] ?? ($log->actor_id ? '#'.$log->actor_id : 'Hệ thống') }}</b>
              <small>{{ $log->entity_type }} #{{ $log->entity_id }}</small>
            </div>
            <time>{{ $log->created_at }}</time>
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

  <!-- Tab: Members -->
  <div class="dsc-tab-body" data-tab-body="members">
    <h3>Thành viên · {{ count($members) }}</h3>
    <div class="stack">
      @foreach($members as $id => $name)
        @php($mRole = $memberRoles[$id] ?? 'member')
        <div class="panel spread" style="margin:0">
          <div class="row">
            <span class="avatar dsc-avatar-wrap" style="width:28px;height:28px;font-size:12px">
              {{ mb_strtoupper(mb_substr($name, 0, 1)) }}
              <span class="dsc-presence-dot {{ in_array((int) $id, $onlineUserIds ?? [], true) ? 'online' : '' }}" data-member-presence="{{ $id }}" title="{{ in_array((int) $id, $onlineUserIds ?? [], true) ? 'Trực tuyến' : 'Ngoại tuyến' }}"></span>
            </span>
            <div>
              <div><b>{{ $name }}</b></div>
              <small>{{ $mRole === 'owner' ? 'Chủ kênh' : ($mRole === 'moderator' ? 'Điều phối' : 'Thành viên') }} · <span data-member-status="{{ $id }}">{{ in_array((int) $id, $onlineUserIds ?? [], true) ? 'Trực tuyến' : 'Ngoại tuyến' }}</span></small>
            </div>
          </div>
          <div class="row" style="gap:4px">
            @if(!empty($isOwner) && !$channel->archived_at && !$channel->isDirect() && $mRole !== 'owner')
              <form action="/modules/discuss/members/role" method="post">@csrf
                <input type="hidden" name="channel" value="{{ $channel->id }}">
                <input type="hidden" name="row_version" value="{{ $channel->row_version }}">
                <input type="hidden" name="user" value="{{ $id }}">
                <button class="quiet" name="role" value="{{ $mRole === 'moderator' ? 'member' : 'moderator' }}">
                  {{ $mRole === 'moderator' ? 'Hạ thành viên' : 'Cấp điều phối' }}
                </button>
              </form>
            @endif
            @if(!$channel->archived_at && in_array((int) $id, $removableMemberIds ?? [], true))
              <form action="/modules/discuss/members" method="post">@csrf
                <input type="hidden" name="channel" value="{{ $channel->id }}">
                <input type="hidden" name="row_version" value="{{ $channel->row_version }}">
                <button class="quiet danger" name="remove" value="{{ $id }}">Gỡ</button>
              </form>
            @endif
          </div>
        </div>
      @endforeach
    </div>

    @if(!empty($canInvite) && !$channel->archived_at && !$channel->isDirect())
      <hr>
      <form action="/modules/discuss/members" method="post" class="stack">@csrf
        <input type="hidden" name="channel" value="{{ $channel->id }}">
        <input type="hidden" name="row_version" value="{{ $channel->row_version }}">
        <input type="email" name="email" required placeholder="Email tài khoản Discuss" aria-label="Email thành viên">
        <button class="primary">Mời vào kênh</button>
      </form>
    @endif
  </div>

  <!-- Tab: Pinned Messages -->
  <div class="dsc-tab-body" data-tab-body="pins">
    <h3>Tin nhắn đã ghim</h3>
    <div id="dsc-pins-list" class="stack">
      <p class="hint">Nhấn tab này để xem các tin nhắn đã ghim trong kênh.</p>
    </div>
  </div>

  <!-- Tab: Shared Files -->
  <div class="dsc-tab-body" data-tab-body="files">
    <h3>File đã chia sẻ</h3>
    <div id="dsc-files-list" class="stack">
      <p class="hint">Nhấn tab này để tải danh sách tệp trong kênh.</p>
    </div>
  </div>

  <!-- Tab: Notification settings -->
  <div class="dsc-tab-body" data-tab-body="notif">
    <div class="panel stack">
      <h3>Cài đặt thông báo kênh</h3>
      <small id="dsc-mute-state">{{ !empty($isMuted) ? 'Đang tắt nhắc thông báo' : 'Đang bật thông báo' }}</small>
      <form action="/modules/discuss/mute" method="post">@csrf
        <input type="hidden" name="channel" value="{{ $channel->id }}">
        <button class="quiet" name="muted" value="{{ !empty($isMuted) ? 0 : 1 }}" style="width:100%">
          {{ !empty($isMuted) ? 'Bật nhắc thông báo' : 'Tắt nhắc thông báo' }}
        </button>
      </form>
      <hr>
      <small>Tắt tạm thời:</small>
      <div class="row">
        <button type="button" data-mute-mode="1h">1 giờ</button>
        <button type="button" data-mute-mode="8h">8 giờ</button>
        <button type="button" data-mute-mode="24h">24 giờ</button>
        <button type="button" data-mute-mode="forever">Vĩnh viễn</button>
        <button type="button" class="primary" data-mute-mode="off">Bật lại</button>
      </div>
    </div>
  </div>

  <!-- Tab: Thread -->
  <div class="dsc-tab-body" data-tab-body="thread">
    <h3>Luồng trả lời</h3>
    <a class="tag" id="dsc-thread-analysis" hidden>✦ Tóm tắt luồng này</a>
    <div id="dsc-thread-body" class="stack">
      <p class="hint">Chọn “Mở luồng” trên một tin nhắn để xem và trả lời.</p>
    </div>
    <form id="form-thread-reply" class="stack" hidden>
      <textarea id="thread-reply-input" rows="2" maxlength="6000" placeholder="Trả lời trong luồng…" aria-label="Trả lời Thread"></textarea>
      <button type="submit" class="primary">Gửi trả lời</button>
    </form>
  </div>
</aside>
