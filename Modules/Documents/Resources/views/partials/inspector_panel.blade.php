<aside class="card inspector">
  <input class="tab-radio" type="radio" name="doc-insp-tab" id="t-classify" checked>
  <input class="tab-radio" type="radio" name="doc-insp-tab" id="t-metadata">
  <input class="tab-radio" type="radio" name="doc-insp-tab" id="t-share">
  <input class="tab-radio" type="radio" name="doc-insp-tab" id="t-versions">
  <input class="tab-radio" type="radio" name="doc-insp-tab" id="t-manage">
  <input class="tab-radio" type="radio" name="doc-insp-tab" id="t-audit">
  <div class="tab-bar">
    <label class="tab-btn" for="t-classify">AI Phân loại</label>
    <label class="tab-btn" for="t-metadata">AI Metadata</label>
    <label class="tab-btn" for="t-share">Chia sẻ</label>
    <label class="tab-btn" for="t-versions">Phiên bản</label>
    <label class="tab-btn" for="t-manage">Quản lý</label>
    <label class="tab-btn" for="t-audit">Nhật ký</label>
  </div>

  {{-- TAB 1: AI CLASSIFY (DOC-MF-06) --}}
  <div id="tab-classify" class="tab-pane">
    <h2 style="margin-bottom:4px">Phân loại & Đề xuất thư mục</h2>
    <p class="hint">DOC-AI-01 · Mô hình nội bộ tự huấn luyện (offline)</p>
    @if ($owner)
      <p style="margin-top:6px"><a class="btn btn-sm" href="/modules/documents/ai/{{ $document->id }}">Mở trang duyệt AI chi tiết →</a></p>
    @endif

    <form class="stack" method="post" action="/modules/documents/ai/run">@csrf
      <input type="hidden" name="document" value="{{ $document->id }}">
      <input type="hidden" name="version" value="{{ $selected->id }}">
      <input type="hidden" name="task_code" value="DOC-AI-01">
      <button class="btn-primary btn-sm">Chạy AI Phân loại</button>
    </form>

    @php $classifySuggestions = $aiSuggestions->filter(fn ($s) => $s->suggestion_type->value === 'classify_folder'); @endphp
    @forelse ($classifySuggestions as $sug)
      @php $p = $sug->payload_json ?? []; @endphp
      <div class="panel panel-soft">
        <div class="spread">
          <b>Loại: {{ $sug->suggested_doc_type ?? 'unknown' }}</b>
          <span class="tag {{ $sug->decision_status->value === 'pending' ? 'tag-info' : ($sug->decision_status->value === 'accepted' ? '' : 'tag-muted') }}">
            {{ $sug->decision_status->value }}
          </span>
        </div>
        @if ($sug->suggestedFolder)
          <p class="hint">Thư mục gợi ý: <b>{{ $sug->suggestedFolder->name }}</b></p>
        @endif
        @if (isset($p['confidence']))
          <p class="hint">Độ tin cậy: {{ number_format((float) $p['confidence'] * 100, 1) }}%</p>
        @endif
        @if (! empty($p['source_spans']))
          <div style="margin:6px 0;display:flex;gap:4px;flex-wrap:wrap">
            @foreach (array_slice($p['source_spans'], 0, 3) as $sp)
              <a class="tag tag-muted" href="?document={{ $document->id }}&version={{ $selected->id }}&view=source#src-line-{{ $sp['line'] ?? 1 }}">Dòng {{ $sp['line'] ?? 1 }}</a>
            @endforeach
          </div>
        @endif
        @if ($owner && $sug->decision_status->value === 'pending')
          <form class="stack" method="post" action="/modules/documents/ai/suggestions/{{ $sug->id }}/decide" style="margin-top:8px">@csrf
            <select name="override_doc_type" aria-label="Sửa nhãn AI đề xuất">
              <option value="">Giữ nhãn đề xuất ({{ $sug->suggested_doc_type ?? 'unknown' }})</option>
              @foreach (['invoice' => 'Hóa đơn', 'purchase_order' => 'Đơn mua', 'contract' => 'Hợp đồng', 'meeting_minutes' => 'Biên bản', 'hr_policy' => 'Nhân sự', 'technical_spec' => 'Kỹ thuật'] as $k => $lbl)
                <option value="{{ $k }}" @selected($sug->suggested_doc_type === $k)>{{ $lbl }} ({{ $k }})</option>
              @endforeach
            </select>
            <select name="override_folder_id" aria-label="Chọn thư mục khác">
              <option value="">Giữ thư mục đề xuất</option>
              @foreach ($ownedFolders as $of)
                <option value="{{ $of->id }}" @selected($sug->suggested_folder_id == $of->id)>{{ $of->name }}</option>
              @endforeach
            </select>
            <div class="row">
              <button class="btn-primary btn-sm" name="decision" value="accept">Áp dụng (giữ ACL)</button>
              <button class="btn-danger btn-sm" name="decision" value="reject">Từ chối</button>
            </div>
          </form>
        @endif
      </div>
    @empty
      <p class="hint" style="margin-top:8px">Chưa có đề xuất phân loại. Bấm "Chạy AI Phân loại" để đưa vào hàng đợi.</p>
    @endforelse

    @php $classifyJobs = $aiJobs->filter(fn ($j) => $j->task_code->value === 'DOC-AI-01')->take(3); @endphp
    @if ($classifyJobs->count())
      <hr><h3>Tác vụ gần nhất</h3>
      @foreach ($classifyJobs as $j)
        <div class="meta-row">
          <div class="spread">
            <small>#{{ $j->id }} · {{ $j->status->value }}</small>
            <small>{{ $j->confidence !== null ? number_format((float) $j->confidence * 100, 1).'%' : '—' }}</small>
          </div>
          @if ($j->error_message)<small style="color:var(--danger)">{{ $j->error_message }}</small>@endif
          @if (! empty($j->output_payload['unknown_reason']))<small>{{ $j->output_payload['unknown_reason'] }}</small>@endif
        </div>
      @endforeach
    @endif
  </div>

  {{-- TAB 2: AI METADATA (DOC-MF-07) --}}
  <div id="tab-metadata" class="tab-pane">
    <h2 style="margin-bottom:4px">Trích xuất Metadata</h2>
    <p class="hint">DOC-AI-02 · Schema chuẩn có truy vết dòng nguồn</p>

    <form class="stack" method="post" action="/modules/documents/ai/run">@csrf
      <input type="hidden" name="document" value="{{ $document->id }}">
      <input type="hidden" name="version" value="{{ $selected->id }}">
      <input type="hidden" name="task_code" value="DOC-AI-02">
      <select name="schema_code" aria-label="Schema metadata">
        @foreach ($schemas as $sc)
          <option value="{{ $sc->code }}" @selected($document->doc_type_code === $sc->code)>{{ $sc->name }}</option>
        @endforeach
      </select>
      <button class="btn-primary btn-sm">Chạy AI Trích metadata</button>
    </form>

    @php
      $metaSuggestions = $aiSuggestions->filter(fn ($s) => $s->suggestion_type->value === 'extract_metadata');
      $metaJobs = $aiJobs->filter(fn ($j) => $j->task_code->value === 'DOC-AI-02')->take(3);
      $activeSchema = $schemas->firstWhere('code', $document->doc_type_code) ?? $schemas->first();
    @endphp
    @foreach ($metaSuggestions->take(2) as $ms)
      <div class="panel panel-soft">
        <div class="spread">
          <b>Đề xuất #{{ $ms->id }}</b>
          <span class="tag">{{ $ms->decision_status->value }}</span>
        </div>
        @if ($owner && $ms->decision_status->value === 'pending')
          <div class="row" style="margin-top:6px">
            <form method="post" action="/modules/documents/ai/suggestions/{{ $ms->id }}/decide">@csrf
              <input type="hidden" name="decision" value="accept">
              <button class="btn-primary btn-sm">Lưu làm bản nháp</button>
            </form>
            <form method="post" action="/modules/documents/ai/suggestions/{{ $ms->id }}/decide">@csrf
              <input type="hidden" name="decision" value="reject">
              <button class="btn-danger btn-sm">Từ chối</button>
            </form>
          </div>
        @endif
      </div>
    @endforeach

    @if ($metaJobs->count())
      <hr><h3>Tác vụ trích xuất gần nhất</h3>
      @foreach ($metaJobs as $mj)
        <div class="meta-row">
          <div class="spread">
            <small>#{{ $mj->id }} · {{ $mj->status->value }}</small>
            <small>{{ $mj->confidence !== null ? number_format((float) $mj->confidence * 100, 1).'%' : '—' }}</small>
          </div>
          @if ($mj->error_message)<small style="color:var(--danger)">{{ $mj->error_message }}</small>@endif
          @if (! empty($mj->output_payload['unknown_reason']))<small>{{ $mj->output_payload['unknown_reason'] }}</small>@endif
        </div>
      @endforeach
    @endif

    <hr>
    <h3>Giá trị metadata (V{{ $selected->version_no }})</h3>
    @forelse ($metadataValues as $mv)
      <div class="meta-row">
        <div class="spread">
          <b>{{ $mv->field_key }}</b>
          <span class="tag {{ $mv->value_type->value === 'absent' ? 'tag-muted' : '' }}">{{ $mv->value_type->value }} · {{ $mv->status->value }}</span>
        </div>
        @if ($mv->value_json)
          <small>{{ is_array($mv->value_json) && isset($mv->value_json['value']) ? (is_array($mv->value_json['value']) ? implode(', ', $mv->value_json['value']) : (is_bool($mv->value_json['value']) ? ($mv->value_json['value'] ? 'true' : 'false') : $mv->value_json['value'])) : json_encode($mv->value_json, JSON_UNESCAPED_UNICODE) }}</small>
        @else
          <small><i>Không có trong nguồn (absent)</i></small>
        @endif
        @if ($mv->source_line_start)
          <a class="tag tag-muted" style="width:fit-content" href="?document={{ $document->id }}&version={{ $selected->id }}&view=source#src-line-{{ $mv->source_line_start }}">Dòng {{ $mv->source_line_start }}</a>
        @endif
      </div>
    @empty
      <p class="hint">Chưa có metadata nào cho phiên bản này.</p>
    @endforelse

    @if (($owner || $canManage) && $activeSchema)
      <details style="margin-top:8px">
        <summary>Chỉnh sửa / xác nhận metadata thủ công</summary>
        <form class="stack" method="post" action="/modules/documents/metadata">@csrf
          <input type="hidden" name="document" value="{{ $document->id }}">
          <input type="hidden" name="version" value="{{ $selected->id }}">
          <input type="hidden" name="schema_id" value="{{ $activeSchema->id }}">
          @foreach (($activeSchema->fields_json ?? []) as $fi => $spec)
            @php
              $existingMv = $metadataByKey->get($spec['key']);
              $existingVal = '';
              if ($existingMv && is_array($existingMv->value_json)) {
                  $v = $existingMv->value_json['value'] ?? null;
                  $existingVal = is_array($v) ? implode(', ', $v) : ($v !== null ? (string) $v : '');
              }
            @endphp
            <div>
              <small><b>{{ $spec['label'] ?? $spec['key'] }}</b> ({{ $spec['type'] ?? 'string' }})</small>
              <input type="hidden" name="fields[{{ $fi }}][field_key]" value="{{ $spec['key'] }}">
              <input type="hidden" name="fields[{{ $fi }}][value_type]" value="{{ $spec['type'] ?? 'string' }}">
              <input name="fields[{{ $fi }}][value]" value="{{ $existingVal }}" placeholder="Để trống nếu không có (absent)" style="width:100%">
              <input type="number" min="1" name="fields[{{ $fi }}][source_line_start]" value="{{ $existingMv?->source_line_start }}" placeholder="Dòng nguồn (tùy chọn)" style="width:100%;margin-top:3px">
            </div>
          @endforeach
          <select name="status" aria-label="Trạng thái metadata">
            <option value="confirmed">Xác nhận (confirmed)</option>
            <option value="draft">Lưu nháp (draft)</option>
          </select>
          <button class="btn-primary btn-sm">Lưu metadata</button>
        </form>
      </details>
    @endif
  </div>

  {{-- TAB 3: SHARE & ACCESS (DOC-MF-04) --}}
  <div id="tab-share" class="tab-pane">
    <h2 style="margin-bottom:4px">Chia sẻ & Quyền truy cập</h2>
    @if ($owner)
      <small>Cấp quyền theo vai trò nhanh (Viewer / Editor) hoặc chi tiết từng thao tác.</small>
      <form class="stack" method="post" action="/modules/documents/access">@csrf
        <input type="hidden" name="document" value="{{ $document->id }}">
        <input type="email" required placeholder="Email tài khoản Documents" name="email">
        <select name="preset" aria-label="Mẫu quyền">
          <option value="">Tùy chỉnh checkbox bên dưới</option>
          <option value="viewer">Viewer (Chỉ xem & tải)</option>
          <option value="editor">Editor (Xem, tải, cập nhật & quản lý)</option>
        </select>
        <div class="row" style="font-size:12px">
          <label><input type="checkbox" name="actions[]" value="view" checked> Xem</label>
          <label><input type="checkbox" name="actions[]" value="download" checked> Tải</label>
          <label><input type="checkbox" name="actions[]" value="upload"> Cập nhật</label>
          <label><input type="checkbox" name="actions[]" value="share"> Chia sẻ</label>
        </div>
        <input type="date" name="expires_at" aria-label="Ngày hết hạn">
        <button class="btn-primary btn-sm">Cấp quyền</button>
      </form>

      <details style="margin-top:6px">
        <summary>Chia sẻ theo vai trò (Role)</summary>
        <form class="stack" method="post" action="/modules/documents/access">@csrf
          <input type="hidden" name="document" value="{{ $document->id }}">
          <input type="hidden" name="subject_type" value="role">
          <input name="role_name" required placeholder="Tên role (vd: accounting.viewer)">
          <div class="row" style="font-size:12px">
            <label><input type="checkbox" name="actions[]" value="view" checked> Xem</label>
            <label><input type="checkbox" name="actions[]" value="download"> Tải</label>
          </div>
          <input type="date" name="expires_at" aria-label="Ngày hết hạn">
          <button class="btn-sm">Cấp quyền cho vai trò</button>
        </form>
      </details>

      @foreach ($docGrantRows as $perm)
        <form class="meta-row" method="post" action="/modules/documents/access">@csrf
          <input type="hidden" name="document" value="{{ $document->id }}">
          <div class="spread">
            <div>
              <small><b>{{ $perm['label'] }}</b></small>
              <div class="hint">{{ implode(', ', $perm['actions']) }}@if ($perm['expires_at']) · HH: {{ $perm['expires_at']->format('d/m/Y') }}@endif</div>
            </div>
            <button class="btn-quiet btn-sm" style="color:var(--danger)" name="revoke_permission_id" value="{{ $perm['id'] }}">Thu hồi</button>
          </div>
        </form>
      @endforeach

      <hr>
      <h3>Liên kết chia sẻ có token</h3>
      <form class="stack" method="post" action="/modules/documents/share-links">@csrf
        <input type="hidden" name="document" value="{{ $document->id }}">
        <select name="version_id" aria-label="Ghim phiên bản">
          <option value="">Phiên bản hiện hành</option>
          @foreach ($versions as $v)
            <option value="{{ $v->id }}">Ghim V{{ $v->version_no }}</option>
          @endforeach
        </select>
        <input type="date" name="expires_at" aria-label="Hết hạn liên kết">
        <input type="password" name="password" placeholder="Mật khẩu bảo vệ (tùy chọn, ≥4 ký tự)" minlength="4" maxlength="64" autocomplete="new-password" aria-label="Mật khẩu liên kết chia sẻ">
        <input type="hidden" name="allowed_actions[]" value="view">
        <label class="row" style="font-size:12px"><input type="checkbox" name="allowed_actions[]" value="download"> Cho phép tải file gốc</label>
        <button class="btn-sm">Tạo Share Link</button>
      </form>

      @foreach ($shareLinks as $sl)
        <div class="meta-row">
          <div class="spread">
            <small>#{{ $sl->id }} · {{ $sl->version_id ? 'Ghim bản' : 'Hiện hành' }}@if (! empty($sl->password_hash)) · <span class="tag tag-info">Có mật khẩu</span>@endif</small>
            @if ($sl->revoked_at)
              <span class="tag tag-danger">Đã thu hồi</span>
            @elseif ($sl->expires_at && $sl->expires_at->isPast())
              <span class="tag tag-warn">Hết hạn</span>
            @else
              <form method="post" action="/modules/documents/share-links/{{ $sl->id }}/revoke">@csrf
                <button class="btn-quiet btn-sm" style="color:var(--danger)">Thu hồi</button>
              </form>
            @endif
          </div>
          <small class="hint">{{ $sl->created_at?->format('d/m/Y H:i') }} · {{ implode(', ', $sl->allowed_actions ?? []) }} · {{ (int) ($sl->access_count ?? 0) }} lượt truy cập</small>
        </div>
      @endforeach
    @else
      <p class="hint">Bạn đang xem với quyền được chia sẻ. Chỉ chủ sở hữu mới thay đổi quyền.</p>
    @endif
  </div>

  {{-- TAB 4: VERSIONS (DOC-MF-03) --}}
  <div id="tab-versions" class="tab-pane">
    <h2 style="margin-bottom:4px">Lịch sử phiên bản</h2>
    @foreach ($versions as $v)
      <div class="meta-row">
        <div class="spread">
          <a href="?document={{ $document->id }}&version={{ $v->id }}"><b>V{{ $v->version_no }}</b> · {{ $v->original_filename }}</a>
          @if ($v->id == $document->current_version_id)
            <span class="tag">Hiện hành</span>
          @elseif ($owner)
            <form method="post" action="/modules/documents/current">@csrf
              <input type="hidden" name="document" value="{{ $document->id }}">
              <button class="btn-sm" name="version" value="{{ $v->id }}">Chọn làm hiện hành</button>
            </form>
          @endif
        </div>
        <small>{{ $v->created_at?->format('H:i d/m/Y') }} · {{ $v->render_status->value }}@if ($v->change_note) · {{ $v->change_note }}@endif</small>
      </div>
    @endforeach

    @if ($owner || $canUpload)
      <hr>
      <h3>Thêm phiên bản mới</h3>
      <form class="stack" method="post" enctype="multipart/form-data" action="/modules/documents/upload">@csrf
        <input type="hidden" name="document" value="{{ $document->id }}">
        <input type="hidden" name="expected_row_version" value="{{ $document->row_version }}">
        <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
        <input type="file" name="file" aria-label="Phiên bản mới" accept=".md,.txt,.csv,.json,.docx,.pdf,.png,.jpg,.jpeg" required>
        <input name="note" placeholder="Lý do thay đổi" required maxlength="500">
        <button class="btn-primary btn-sm">Tải phiên bản mới</button>
      </form>
    @endif
  </div>

  {{-- TAB 5: MANAGE & LIFECYCLE (DOC-MF-05) --}}
  <div id="tab-manage" class="tab-pane">
    <h2 style="margin-bottom:4px">Di chuyển & Vòng đời</h2>
    @if (! empty($tagsAvailable))
      <h3>Thẻ phân loại (Tags)</h3>
      @if ($document->relationLoaded('tags') && $document->tags->count())
        <div class="doc-tag-row" style="margin-bottom:6px">
          @foreach ($document->tags as $dt)
            <span class="doc-tag-pill">
              #{{ $dt->name }}
              @if ($owner || $canManage)
                <form method="post" action="/modules/documents/tags/detach" style="display:inline">@csrf
                  <input type="hidden" name="document" value="{{ $document->id }}">
                  <input type="hidden" name="tag_id" value="{{ $dt->id }}">
                  <button type="submit" title="Gỡ thẻ {{ $dt->name }}" style="border:0;background:transparent;color:var(--muted);padding:0 2px;font-size:11px;cursor:pointer">×</button>
                </form>
              @endif
            </span>
          @endforeach
        </div>
      @else
        <p class="hint" style="margin-bottom:6px">Chưa có thẻ nào.</p>
      @endif
      @if ($owner || $canManage)
        <form class="row" method="post" action="/modules/documents/tags" style="margin-bottom:10px">@csrf
          <input type="hidden" name="document" value="{{ $document->id }}">
          <input class="grow" name="tags" placeholder="vd: kế-toán, quý-4, khẩn" maxlength="300" aria-label="Thêm thẻ phân cách bằng dấu phẩy" required>
          <button class="btn-sm">Gắn thẻ</button>
        </form>
      @endif
      <hr>
    @endif
    @if ($owner)
      @php
        $ownTree = $ownedFolders->groupBy(fn ($f) => (string) ($f->parent_id ?? ''));
        $moveOpts = collect();
        $walkM = function ($id) use (&$walkM, $ownTree, $moveOpts) {
            foreach ($ownTree->get((string) $id, []) as $n) {
                $moveOpts->push($n);
                $walkM($n->id);
            }
        };
        $walkM('');
      @endphp
      <h3>Thông tin tài liệu</h3>
      <form class="stack" method="post" action="/modules/documents/update">@csrf
        <input type="hidden" name="document" value="{{ $document->id }}">
        <input type="hidden" name="expected_row_version" value="{{ $document->row_version }}">
        <input name="title" value="{{ $document->title }}" required maxlength="255" aria-label="Tiêu đề tài liệu">
        <select name="doc_type_code" aria-label="Loại tài liệu">
          <option value="">Chưa phân loại</option>
          @foreach (['invoice' => 'Hóa đơn', 'purchase_order' => 'Đơn mua', 'contract' => 'Hợp đồng', 'meeting_minutes' => 'Biên bản', 'hr_policy' => 'Nhân sự', 'technical_spec' => 'Kỹ thuật'] as $k => $lbl)
            <option value="{{ $k }}" @selected($document->doc_type_code === $k)>{{ $lbl }}</option>
          @endforeach
        </select>
        <select name="visibility" aria-label="Phạm vi quyền">
          <option value="inherit" @selected($document->visibility->value === 'inherit')>Theo thư mục</option>
          <option value="restricted" @selected($document->visibility->value === 'restricted')>Riêng tư</option>
          <option value="public" @selected($document->visibility->value === 'public')>Công khai</option>
        </select>
        <button class="btn-sm">Lưu thông tin</button>
      </form>

      <hr>
      <h3>Sao chép tài liệu</h3>
      <form class="stack" method="post" action="/modules/documents/copy">@csrf
        <input type="hidden" name="document" value="{{ $document->id }}">
        <input name="title" placeholder="Tên bản sao (tùy chọn)" maxlength="255" aria-label="Tên bản sao">
        <select name="folder" aria-label="Thư mục đích sao chép">
          @foreach ($moveOpts as $f)
            <option value="{{ $f->id }}" @selected($document->folder_id == $f->id)>{{ str_repeat('· ', $f->depth).$f->name }}</option>
          @endforeach
        </select>
        <button class="btn-sm">Tạo bản sao riêng tư</button>
      </form>

      <hr>
      <h3>Di chuyển thư mục</h3>
      <form class="stack" method="post" action="/modules/documents/move">@csrf
        <input type="hidden" name="document" value="{{ $document->id }}">
        <select name="target" aria-label="Thư mục đích">
          @foreach ($moveOpts as $f)
            <option value="{{ $f->id }}" @selected($document->folder_id == $f->id)>{{ str_repeat('· ', $f->depth).$f->name }}</option>
          @endforeach
        </select>
        <label class="row" style="font-size:12px"><input type="checkbox" name="confirm_acl" value="1"> Xác nhận nếu thư mục đích mở rộng quyền</label>
        <button class="btn-sm">Di chuyển tài liệu</button>
      </form>

      <hr>
      <h3>Khóa lưu giữ (Retention Hold)</h3>
      <form class="stack" method="post" action="/modules/documents/retention">@csrf
        <input type="hidden" name="document" value="{{ $document->id }}">
        <input name="reason" placeholder="Lý do lưu giữ pháp lý / nghiệp vụ" value="{{ $document->retention_reason }}" required maxlength="255">
        <button class="btn-sm" name="hold" value="{{ $document->retention_hold ? '0' : '1' }}">
          {{ $document->retention_hold ? 'Gỡ khóa lưu giữ' : 'Bật khóa lưu giữ' }}
        </button>
      </form>

      <hr>
      <h3>Lưu trữ & Thùng rác</h3>
      <form class="stack" method="post" action="/modules/documents/archive" data-confirm="Lưu trữ tài liệu và thu hồi mọi liên kết chia sẻ?">@csrf
        <input type="hidden" name="document" value="{{ $document->id }}">
        <button name="archived" value="1" class="btn-danger btn-sm">Lưu trữ và thu hồi mọi chia sẻ</button>
        <small>Khôi phục sẽ không tự cấp lại quyền cũ.</small>
      </form>

      <hr>
      <form class="stack" method="post" action="/modules/documents/trash" data-confirm="Đưa tài liệu này vào thùng rác?">@csrf
        <input type="hidden" name="document" value="{{ $document->id }}">
        <input name="reason" placeholder="Lý do chuyển vào thùng rác" required maxlength="255">
        <button class="btn-danger btn-sm">Đưa vào thùng rác</button>
      </form>
    @else
      <p class="hint">Chỉ chủ sở hữu tài liệu mới quản lý di chuyển, lưu trữ hoặc xóa.</p>
    @endif
  </div>

  {{-- TAB 6: AUDIT LOG --}}
  <div id="tab-audit" class="tab-pane">
    <h2 style="margin-bottom:4px">{{ $owner ? 'Nhật ký kiểm toán (chỉ chủ sở hữu)' : 'Nhật ký thao tác' }}</h2>
    @forelse ($auditLogs as $log)
      <div class="meta-row">
        <div class="spread">
          <b>{{ $log->action }}</b>
          <small>{{ \Illuminate\Support\Carbon::parse($log->created_at)->format('H:i d/m') }}</small>
        </div>
        <small>{{ $auditActors->get($log->actor_id) ?? ('Actor #'.($log->actor_id ?? 'system')) }}@if ($log->reason) · {{ $log->reason }}@endif</small>
      </div>
    @empty
      <p class="hint">Chưa có bản ghi nhật ký hoặc bạn không phải chủ sở hữu.</p>
    @endforelse
  </div>
</aside>
