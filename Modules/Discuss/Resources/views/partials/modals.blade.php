<!-- Create Channel Modal -->
<div class="dsc-backdrop" id="modal-create-channel" hidden>
  <div class="dsc-modal" role="dialog" aria-modal="true" aria-labelledby="title-create-ch">
    <div class="spread"><h2 id="title-create-ch">Tạo kênh trò chuyện mới</h2><button type="button" class="quiet" data-close="modal-create-channel">×</button></div>
    <form id="form-create-channel" class="stack">
      <label>Tên kênh<input name="name" required maxlength="160" placeholder="vd: du-an-erp"></label>
      <label>Loại kênh
        <select name="visibility">
          <option value="private">Kênh riêng tư (chỉ thành viên được mời)</option>
          <option value="public">Kênh công khai (mọi người trong đơn vị tham gia)</option>
        </select>
      </label>
      <label>Mô tả<textarea name="purpose" maxlength="500" placeholder="Mục đích sử dụng kênh…"></textarea></label>
      <label>Ảnh đại diện (tùy chọn)<input type="file" name="avatar" accept=".png,.jpg,.jpeg,.webp"></label>
      <div class="row" style="justify-content:flex-end">
        <button type="button" data-close="modal-create-channel">Hủy</button>
        <button type="submit" class="primary">Tạo kênh</button>
      </div>
    </form>
  </div>
</div>

<!-- Direct Message Modal -->
<div class="dsc-backdrop" id="modal-open-dm" hidden>
  <div class="dsc-modal" role="dialog" aria-modal="true" aria-labelledby="title-dm">
    <div class="spread"><h2 id="title-dm">Bắt đầu nhắn tin cá nhân</h2><button type="button" class="quiet" data-close="modal-open-dm">×</button></div>
    <div id="dm-user-list" class="stack" style="max-height:360px;overflow-y:auto"></div>
  </div>
</div>

<!-- Discover Public Channels Modal -->
<div class="dsc-backdrop" id="modal-discover" hidden>
  <div class="dsc-modal" role="dialog" aria-modal="true" aria-labelledby="title-discover">
    <div class="spread"><h2 id="title-discover">Khám phá kênh công khai</h2><button type="button" class="quiet" data-close="modal-discover">×</button></div>
    <div id="discover-list" class="stack" style="max-height:380px;overflow-y:auto"></div>
  </div>
</div>

@if($channel && !$channel->isDirect())
<!-- Change Visibility Confirmation Modal -->
<div class="dsc-backdrop" id="modal-visibility" hidden>
  <div class="dsc-modal" role="dialog" aria-modal="true" aria-labelledby="title-vis">
    <div class="spread"><h2 id="title-vis">Đổi quyền riêng tư kênh</h2><button type="button" class="quiet" data-close="modal-visibility">×</button></div>
    <form id="form-visibility" class="stack">
      <p class="hint">Thay đổi quyền riêng tư sẽ được ghi vào nhật ký kiểm toán kèm lý do.</p>
      <label>Chế độ mới
        <select name="visibility">
          <option value="public" @selected($channel->visibility->value === 'private')>Công khai (Public)</option>
          <option value="private" @selected($channel->visibility->value === 'public')>Riêng tư (Private)</option>
        </select>
      </label>
      <label>Lý do (bắt buộc)<input name="reason" required maxlength="255" placeholder="Nhập lý do thay đổi…"></label>
      <label class="row"><input type="checkbox" name="confirmed" required> Tôi xác nhận thay đổi quyền riêng tư của kênh này.</label>
      <div class="row" style="justify-content:flex-end">
        <button type="button" data-close="modal-visibility">Hủy</button>
        <button type="submit" class="primary">Xác nhận đổi</button>
      </div>
    </form>
  </div>
</div>

<!-- Transfer Ownership Modal -->
<div class="dsc-backdrop" id="modal-transfer" hidden>
  <div class="dsc-modal" role="dialog" aria-modal="true" aria-labelledby="title-transfer">
    <div class="spread"><h2 id="title-transfer">Chuyển quyền chủ kênh</h2><button type="button" class="quiet" data-close="modal-transfer">×</button></div>
    <form id="form-transfer" class="stack">
      <p class="hint">Sau khi chuyển quyền, bạn sẽ trở thành Điều phối viên của kênh.</p>
      <label>Chủ kênh mới
        <select name="user_id" required>
          @foreach($members as $id => $name)
            @if($id != auth()->id())
              <option value="{{ $id }}">{{ $name }}</option>
            @endif
          @endforeach
        </select>
      </label>
      <label>Lý do (tùy chọn)<input name="reason" maxlength="255" placeholder="Bàn giao công việc…"></label>
      <div class="row" style="justify-content:flex-end">
        <button type="button" data-close="modal-transfer">Hủy</button>
        <button type="submit" class="primary">Chuyển quyền</button>
      </div>
    </form>
  </div>
</div>
@endif

<!-- Edit Message Modal -->
<div class="dsc-backdrop" id="modal-edit" hidden>
  <div class="dsc-modal" role="dialog" aria-modal="true" aria-labelledby="title-edit">
    <div class="spread"><h2 id="title-edit">Chỉnh sửa tin nhắn</h2><button type="button" class="quiet" data-close="modal-edit">×</button></div>
    <form id="form-edit-msg" class="stack">
      <input type="hidden" id="edit-msg-id">
      <input type="hidden" id="edit-msg-ver">
      <textarea id="edit-msg-body" rows="4" required maxlength="6000"></textarea>
      <input id="edit-msg-reason" maxlength="255" placeholder="Lý do chỉnh sửa (tùy chọn)">
      <div class="row" style="justify-content:flex-end">
        <button type="button" data-close="modal-edit">Hủy</button>
        <button type="submit" class="primary">Lưu chỉnh sửa</button>
      </div>
    </form>
  </div>
</div>

<!-- Retract Message Modal -->
<div class="dsc-backdrop" id="modal-retract" hidden>
  <div class="dsc-modal" role="dialog" aria-modal="true" aria-labelledby="title-retract">
    <div class="spread"><h2 id="title-retract">Thu hồi tin nhắn</h2><button type="button" class="quiet" data-close="modal-retract">×</button></div>
    <form id="form-retract-msg" class="stack">
      <input type="hidden" id="retract-msg-id">
      <input type="hidden" id="retract-msg-ver">
      <p class="hint">Nội dung tin nhắn sẽ bị ẩn khỏi mọi thành viên thường. Bản lưu vết vẫn được kiểm soát theo chính sách.</p>
      <label>Lý do thu hồi (bắt buộc)<input id="retract-msg-reason" required maxlength="255" placeholder="Nhập lý do thu hồi…"></label>
      <div class="row" style="justify-content:flex-end">
        <button type="button" data-close="modal-retract">Hủy</button>
        <button type="submit" class="primary danger">Thu hồi</button>
      </div>
    </form>
  </div>
</div>

<!-- Preview Attachment Modal -->
<div class="dsc-backdrop" id="modal-preview" hidden>
  <div class="dsc-modal wide" role="dialog" aria-modal="true" aria-labelledby="preview-modal-title">
    <div class="spread"><h2 id="preview-modal-title">Xem trước tệp</h2><button type="button" class="quiet" data-close="modal-preview">×</button></div>
    <div id="preview-modal-body" style="margin-top:10px"></div>
  </div>
</div>

<!-- Revision History Drawer -->
<div class="dsc-drawer-backdrop" id="drawer-history" hidden>
  <div class="dsc-drawer" role="dialog" aria-modal="true" aria-labelledby="title-history">
    <div class="spread"><h2 id="title-history">Lịch sử chỉnh sửa tin nhắn</h2><button type="button" class="quiet" data-close="drawer-history">×</button></div>
    <div id="drawer-history-body" class="stack" style="margin-top:10px"></div>
  </div>
</div>

<!-- Advanced Search Results Modal -->
<div class="dsc-backdrop" id="modal-search-results" hidden>
  <div class="dsc-modal wide" role="dialog" aria-modal="true" aria-labelledby="title-search-results">
    <div class="spread">
      <h2 id="title-search-results">Kết quả tìm kiếm nâng cao</h2>
      <button type="button" class="quiet" data-close="modal-search-results">×</button>
    </div>
    <div id="search-results-body" class="stack" style="margin-top:10px;max-height:62vh;overflow-y:auto"></div>
    <div class="spread" style="margin-top:10px">
      <button type="button" id="search-prev-btn" hidden>← Trang trước</button>
      <small id="search-page-info" class="hint"></small>
      <button type="button" id="search-next-btn" hidden>Trang sau →</button>
    </div>
  </div>
</div>

<!-- Forward Message Modal -->
<div class="dsc-backdrop" id="modal-forward" hidden>
  <div class="dsc-modal" role="dialog" aria-modal="true" aria-labelledby="title-forward">
    <div class="spread"><h2 id="title-forward">Chuyển tiếp tin nhắn</h2><button type="button" class="quiet" data-close="modal-forward">×</button></div>
    <form id="form-forward-msg" class="stack">
      <input type="hidden" id="forward-msg-id">
      <label>Kênh đích
        <select id="forward-target-channel" required>
          @foreach(collect($publicChannels ?? [])->concat($privateChannels ?? [])->concat($directChannels ?? [])->whereNull('archived_at') as $tc)
            <option value="{{ $tc->id }}">{{ $tc->isDirect() ? '@ '.($dmDisplayNames[$tc->id] ?? $tc->name) : '# '.$tc->name }}</option>
          @endforeach
        </select>
      </label>
      <label>Ghi chú kèm theo (tùy chọn)<input id="forward-msg-note" maxlength="500" placeholder="Thêm lời nhắn…"></label>
      <label class="row"><input type="checkbox" id="forward-include-att" checked> Kèm tệp đính kèm (kiểm tra lại quyền tài liệu)</label>
      <div class="row" style="justify-content:flex-end">
        <button type="button" data-close="modal-forward">Hủy</button>
        <button type="submit" class="primary">Chuyển tiếp</button>
      </div>
    </form>
  </div>
</div>

<!-- Soft Delete Channel Modal -->
<div class="dsc-backdrop" id="modal-delete-channel" hidden>
  <div class="dsc-modal" role="dialog" aria-modal="true" aria-labelledby="title-del-ch">
    <div class="spread"><h2 id="title-del-ch">Xóa mềm kênh</h2><button type="button" class="quiet" data-close="modal-delete-channel">×</button></div>
    <form id="form-delete-channel" class="stack">
      <p class="hint">Kênh sẽ bị ẩn khỏi danh sách và tìm kiếm nhưng vẫn giữ lịch sử kiểm toán và có thể khôi phục bởi chủ kênh.</p>
      <label>Lý do xóa (bắt buộc)<input id="delete-channel-reason" required maxlength="255" placeholder="Nhập lý do xóa kênh…"></label>
      <label class="row"><input type="checkbox" id="delete-channel-confirm" required> Tôi xác nhận xóa mềm kênh này.</label>
      <div class="row" style="justify-content:flex-end">
        <button type="button" data-close="modal-delete-channel">Hủy</button>
        <button type="submit" class="primary danger">Xóa mềm kênh</button>
      </div>
    </form>
  </div>
</div>

<!-- Deleted Channels Restore Modal -->
<div class="dsc-backdrop" id="modal-deleted-channels" hidden>
  <div class="dsc-modal" role="dialog" aria-modal="true" aria-labelledby="title-deleted-ch">
    <div class="spread"><h2 id="title-deleted-ch">Kênh đã xóa của bạn</h2><button type="button" class="quiet" data-close="modal-deleted-channels">×</button></div>
    <div id="deleted-channels-list" class="stack" style="max-height:360px;overflow-y:auto;margin-top:10px"></div>
  </div>
</div>
