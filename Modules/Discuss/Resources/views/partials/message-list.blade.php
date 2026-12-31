<div class="dsc-scroll" id="dsc-scroll">
  <div class="spread" style="margin-bottom:8px">
    <small>{{ ($scope ?? 'channel') === 'all' ? 'Kết quả tìm trên tất cả kênh đang tham gia' : ($messages->onFirstPage() ? 'Tin nhắn gần nhất' : 'Lịch sử kênh') }}</small>
    <div class="row">
      @if($scope === 'channel' && !$hasSearch && $messages->hasMorePages())
        <button type="button" class="quiet" id="btn-load-older">↑ Tải thêm lịch sử</button>
        <a href="{{ $messages->nextPageUrl() }}">← Cũ hơn</a>
      @elseif($messages->hasMorePages())
        <a href="{{ $messages->nextPageUrl() }}">← Cũ hơn</a>
      @endif
      @if($messages->previousPageUrl())
        <a href="{{ $messages->previousPageUrl() }}">Mới hơn →</a>
      @endif
    </div>
  </div>

  <div id="messages-list"
       data-channel-id="{{ $channel->id }}"
       data-row-version="{{ $channel->row_version }}"
       data-last-id="{{ $messages ? (int) ($messages->getCollection()->max('id') ?? 0) : 0 }}">
    @forelse($messages->getCollection()->reverse() as $m)
      @php($isAllScope = ($scope ?? 'channel') === 'all')
      @php($who = $isAllScope ? (in_array($m->author_id, ($searchActiveByChannel[$m->channel_id] ?? []), true) ? ($searchNames[$m->author_id] ?? 'Cựu thành viên') : 'Cựu thành viên') : ($members[$m->author_id] ?? 'Cựu thành viên'))
      @php($msgChannel = $isAllScope ? $m->channel : $channel)
      <div class="msg" id="m{{ $m->id }}" data-message-id="{{ $m->id }}" data-edit-version="{{ $m->edit_version }}">
        <span class="avatar">{{ mb_strtoupper(mb_substr($who, 0, 1)) }}</span>
        <div style="min-width:0;flex:1">
          <div class="row">
            <b>{{ $who }}</b>
            <time>{{ $m->sent_at->format('H:i · d/m/Y') }}</time>
            @if($isAllScope && $msgChannel)
              <a class="tag" href="?channel={{ $msgChannel->id }}#m{{ $m->id }}"># {{ $msgChannel->name }}@if($msgChannel->archived_at) (Lưu trữ)@endif</a>
            @endif
            @if(!$isAllScope && $m->status->value !== 'retracted' && isset($alerts[$m->id]))
              <span class="tag">{{ $alerts[$m->id] === 'mention' ? 'Đã nhắc đến bạn' : 'Trả lời bạn' }}</span>
            @endif
            @if($m->edit_version > 1 && $m->body && $m->status->value !== 'retracted')
              <button type="button" class="quiet" data-open-history="{{ $m->id }}">Đã chỉnh sửa</button>
            @endif
            @if($m->author_id == auth()->id())
              <span class="tag">Bạn</span>
            @endif
            @if(!$isAllScope && $m->pinned_at && $m->status->value !== 'retracted')
              <span class="tag dsc-pin-badge">📌 Đã ghim</span>
            @endif
          </div>

          @if($m->status->value === 'retracted')
            <i class="hint">Tin nhắn đã được thu hồi</i>
            @if(!$isAllScope)
              <div class="dsc-msg-actions">
                <button type="button" class="quiet" data-open-history="{{ $m->id }}">Lịch sử</button>
              </div>
            @endif
          @else
            @if($m->forwarded_from_message_id)
              <div class="hint dsc-forward-badge">↷ Chuyển tiếp từ {{ $m->forwarded_from_author_name ?: 'Thành viên' }}</div>
            @endif
            @if($m->replyTo && $m->replyTo->channel_id == $m->channel_id)
              <blockquote data-parent-id="{{ $m->replyTo->id }}">↳ {{ $m->replyTo->status->value === 'retracted' ? 'Tin đã thu hồi' : Str::limit($m->replyTo->body, 160) }}</blockquote>
            @endif
            <p class="text">{{ $m->body }}</p>

            @foreach($m->attachments as $file)
              @php($canManageAtt = in_array((int) $file->id, $manageableAttachmentIds ?? [], true))
              @php($attRevokedForMe = in_array($file->id, $myRevokedAttachments ?? [], true))
              @php($attRevs = ($revocations[$file->id] ?? collect())->keyBy('user_id'))
              @php($isInlineImg = $file->source_type->value === 'local_upload' && !$attRevokedForMe && str_starts_with((string) $file->mime_type, 'image/'))
              @php($isInlinePdf = $file->source_type->value === 'local_upload' && !$attRevokedForMe && $file->mime_type === 'application/pdf')
              <div>
                @if($file->source_type->value === 'documents_ref')
                  @php($dv = $docViews[$file->id] ?? ['allowed' => false, 'label' => 'Tài liệu bị giới hạn', 'can_download' => false])
                  @if(!$dv['allowed'])
                    <small class="danger">Tài liệu bị giới hạn</small>
                  @elseif($dv['can_download'])
                    <div class="dsc-att-card">📄 <a href="/modules/discuss/attachments/{{ $file->id }}">↓ {{ $dv['label'] }}</a></div>
                  @else
                    <div class="dsc-att-card">📄 <span>{{ $dv['label'] }}</span> <small class="hint">(chỉ xem)</small></div>
                  @endif
                @elseif($attRevokedForMe)
                  <small class="danger">Tệp đã bị thu hồi quyền truy cập</small>
                @else
                  @if($isInlineImg)
                    <img class="dsc-att-thumb" src="/modules/discuss/attachments/{{ $file->id }}?inline=1" alt="{{ $file->original_name }}" loading="lazy"
                         data-preview-url="/modules/discuss/attachments/{{ $file->id }}?inline=1"
                         data-preview-label="{{ $file->original_name }}"
                         data-preview-mime="{{ $file->mime_type }}">
                  @endif
                  <div class="dsc-att-card">
                    <span>📎</span>
                    <a href="/modules/discuss/attachments/{{ $file->id }}">↓ {{ $file->original_name }}</a>
                    @if($file->size_bytes)<small>{{ number_format($file->size_bytes / 1024, 1) }} KB</small>@endif
                    @if($isInlineImg || $isInlinePdf)
                      <button type="button" class="quiet"
                              data-preview-url="/modules/discuss/attachments/{{ $file->id }}?inline=1"
                              data-preview-label="{{ $file->original_name }}"
                              data-preview-mime="{{ $file->mime_type }}">Xem trước</button>
                    @endif
                  </div>
                @endif

                @if(!$isAllScope && $canManageAtt && count($members) > 1)
                  <details>
                    <summary>Quyền tệp</summary>
                    <form method="post" action="/modules/discuss/attachments/revoke" class="row">@csrf
                      <input type="hidden" name="channel" value="{{ $channel->id }}">
                      <input type="hidden" name="attachment" value="{{ $file->id }}">
                      <select name="user" aria-label="Thành viên" required>
                        @foreach($members as $mid => $mname)
                          @if($mid != auth()->id())
                            <option value="{{ $mid }}">{{ $mname }}@if(isset($attRevs[$mid]) && !$attRevs[$mid]->reinstated_at) (đã thu hồi)@endif</option>
                          @endif
                        @endforeach
                      </select>
                      <input name="reason" maxlength="255" placeholder="Lý do" aria-label="Lý do">
                      <button class="quiet danger" name="reinstate" value="0">Thu hồi</button>
                      <button class="quiet" name="reinstate" value="1">Khôi phục</button>
                    </form>
                    @foreach($attRevs as $uid => $revRow)
                      @if(!$revRow->reinstated_at)
                        <small class="hint">Đã thu hồi: {{ $members[$uid] ?? ('#'.$uid) }}@if($revRow->reason) — {{ $revRow->reason }}@endif</small>
                      @endif
                    @endforeach
                  </details>
                @endif
              </div>
            @endforeach

            @if(!$isAllScope && !$channel->archived_at)
              @php($msgReacts = $reactionsByMessage[$m->id] ?? [])
              @if(count($msgReacts) > 0)
                <div class="dsc-reactions" data-reactions-for="{{ $m->id }}">
                  @foreach($msgReacts as $rx)
                    <button type="button" class="dsc-react-chip {{ $rx['reacted_by_me'] ? 'mine' : '' }}"
                            data-react-msg="{{ $m->id }}" data-react-emoji="{{ $rx['emoji'] }}"
                            aria-pressed="{{ $rx['reacted_by_me'] ? 'true' : 'false' }}">
                      <span>{{ $rx['emoji'] }}</span><span class="dsc-react-count">{{ $rx['count'] }}</span>
                    </button>
                  @endforeach
                </div>
              @endif
              <div class="dsc-msg-actions">
                <button class="quiet" type="button" data-open-react="{{ $m->id }}" title="Thả cảm xúc">☺+</button>
                @if($isOwner || $isModerator || $channel->isDirect())
                  <button class="quiet" type="button" data-toggle-pin="{{ $m->id }}">{{ $m->pinned_at ? 'Bỏ ghim' : 'Ghim' }}</button>
                @endif
                <button class="quiet" type="button" data-reply="{{ $m->id }}" data-name="{{ $who }}">Trả lời</button>
                <button class="quiet" type="button" data-forward-msg="{{ $m->id }}">Chuyển tiếp</button>
                <button class="quiet" type="button" data-open-thread="{{ $m->id }}">
                  {{ ($m->reply_count ?? 0) > 0 ? 'Luồng ('.$m->reply_count.')' : 'Mở luồng' }}
                </button>
                @if($m->author_id == auth()->id())
                  <button type="button" class="quiet" data-edit-own="{{ $m->id }}" hidden>Sửa</button>
                  <button type="button" class="quiet danger" data-open-retract="{{ $m->id }}" data-edit-version="{{ $m->edit_version }}" hidden>Thu hồi</button>
                  <details style="display:inline-block" data-fallback-edit>
                    <summary style="display:inline;font-size:12.5px;padding:4px 6px">Chỉnh sửa</summary>
                    <form method="post" action="/modules/discuss/revise" class="stack">@csrf
                      <input type="hidden" name="channel" value="{{ $channel->id }}">
                      <input type="hidden" name="message" value="{{ $m->id }}">
                      <input type="hidden" name="revision" value="{{ $m->edit_version }}">
                      <textarea name="body" maxlength="6000">{{ $m->body }}</textarea>
                      <div class="row">
                        <button>Lưu</button>
                        <button class="quiet danger" name="retract" value="1">Thu hồi</button>
                      </div>
                    </form>
                  </details>
                @elseif($isOwner || ($isModerator && $m->author_id != $channel->owner_id))
                  <button class="quiet danger" type="button" data-open-retract="{{ $m->id }}" data-edit-version="{{ $m->edit_version }}">Thu hồi</button>
                @endif
                @if($m->edit_version > 1)
                  <button class="quiet" type="button" data-open-history="{{ $m->id }}">Lịch sử</button>
                @endif
              </div>
            @endif
          @endif
        </div>
      </div>
    @empty
      <div class="empty">
        <div class="dsc-mark">#</div>
        <h2>{{ request()->hasAny(['q', 'from', 'to']) || ($scope ?? 'channel') === 'all' ? 'Không tìm thấy tin phù hợp.' : 'Chưa có tin nhắn.' }}</h2>
        <p>{{ request()->hasAny(['q', 'from', 'to']) ? 'Thử thay đổi từ khóa hoặc bộ lọc.' : 'Hãy gửi lời chào đầu tiên!' }}</p>
      </div>
    @endforelse
  </div>
</div>
<button type="button" class="dsc-jump" id="dsc-jump" hidden>↓ Tin mới</button>
<div class="dsc-typing" id="dsc-typing" aria-live="polite"></div>
<div class="dsc-outbox" id="dsc-outbox" aria-live="polite"></div>
