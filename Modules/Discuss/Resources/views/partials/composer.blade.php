@if(($scope ?? 'channel') !== 'all' && !$channel->archived_at)
  @if($hasSearch || !$messages->onFirstPage())
    <a href="?channel={{ $channel->id }}" class="dsc-return-live">Về tin mới nhất để tiếp tục trò chuyện ↓</a>
  @else
  <div class="dsc-composer-wrap">
    <div class="dsc-reply-chips" id="dsc-reply-suggestions" hidden aria-label="Gợi ý trả lời nhanh"></div>
    <div class="dsc-mention-pop" id="dsc-mention-pop" hidden role="listbox" aria-label="Gợi ý đề cập"></div>
    <form class="dsc-composer" id="dsc-composer-form" method="post" enctype="multipart/form-data" action="/modules/discuss/messages">@csrf
      <input type="hidden" name="channel" value="{{ $channel->id }}">
      <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
      <input type="hidden" name="reply" id="reply">
      <div class="row" style="justify-content:space-between">
        <button id="cancel" class="quiet" hidden type="button"></button>
      </div>
      <textarea id="body" required name="body" rows="2" maxlength="6000"
                placeholder="Viết tin nhắn… Gõ @ để đề cập nhiều người, kéo thả tệp vào đây…"
                aria-label="Tin nhắn">{{ old('body') }}</textarea>
      <div class="dsc-file-chips" id="dsc-file-chips"></div>
      <div class="dsc-upload-bar" id="dsc-upload-bar" hidden><div id="dsc-upload-fill"></div></div>
      <div class="dsc-composer-bar">
        <div class="dsc-composer-tools">
          <select class="dsc-tool-btn" name="mention" aria-label="Đề cập">
            <option value="">@ Đề cập</option>
            @foreach($members as $id => $name)
              @if($id != auth()->id())
                <option value="{{ $id }}">{{ $name }}</option>
              @endif
            @endforeach
          </select>
          <label class="dsc-tool-btn">
            📎 Đính kèm
            <input id="dsc-file-input" type="file" multiple name="attachment"
                   accept=".txt,.pdf,.png,.jpg,.jpeg,.webp,.gif,.csv,.docx,.xlsx,.zip" hidden>
          </label>
          <details style="display:inline-block">
            <summary class="dsc-tool-btn">📄 Tài liệu</summary>
            <div class="row" style="margin-top:6px">
              <input name="document_code" maxlength="64" placeholder="Mã tài liệu Documents" aria-label="Mã tài liệu" value="{{ old('document_code') }}">
              <input type="number" min="1" name="document_version" placeholder="Phiên bản" aria-label="Phiên bản tài liệu" value="{{ old('document_version') }}">
            </div>
          </details>
          <button type="button" class="dsc-tool-btn" id="btn-load-reply-suggestions" title="Gợi ý trả lời nhanh offline">✦ Gợi ý trả lời</button>
        </div>
        <button class="primary dsc-send-btn" type="submit">Gửi tin ↗</button>
      </div>
      <small>Hỗ trợ PDF, TXT, ảnh, CSV, DOCX, XLSX, ZIP · tối đa {{ config('discuss.upload.max_files') }} tệp ({{ config('discuss.upload.max_kb') / 1024 }} MB/tệp) · Shift+Enter xuống dòng</small>
    </form>
  </div>
  @endif
@elseif($channel->archived_at)
  <div class="dsc-composer-wrap"><p class="hint">Kênh đang lưu trữ. Chỉ chủ kênh có thể mở lại.</p></div>
@endif
