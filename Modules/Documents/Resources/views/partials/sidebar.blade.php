<aside class="card sidebar">
  <h3 style="margin-bottom:6px">Thư viện</h3>
  <a class="nav-item {{ ! $scope && ! $folder ? 'on' : '' }}" href="/modules/documents{{ ($layout ?? 'list') === 'grid' ? '?layout=grid' : '' }}">
    <span class="nav-glyph">◈</span><span class="grow">Tất cả tài liệu</span><span class="count">{{ $counts['all'] ?? 0 }}</span>
  </a>
  <a class="nav-item {{ $scope === 'starred' ? 'on' : '' }}" href="?scope=starred{{ ($layout ?? 'list') === 'grid' ? '&layout=grid' : '' }}">
    <span class="nav-glyph">★</span><span class="grow">Yêu thích</span><span class="count">{{ $counts['starred'] ?? 0 }}</span>
  </a>
  <a class="nav-item {{ $scope === 'recent' ? 'on' : '' }}" href="?scope=recent{{ ($layout ?? 'list') === 'grid' ? '&layout=grid' : '' }}">
    <span class="nav-glyph">◷</span><span class="grow">Gần đây</span><span class="count">{{ $counts['recent'] ?? 0 }}</span>
  </a>
  <a class="nav-item {{ $scope === 'shared' ? 'on' : '' }}" href="?scope=shared{{ ($layout ?? 'list') === 'grid' ? '&layout=grid' : '' }}">
    <span class="nav-glyph">↗</span><span class="grow">Được chia sẻ</span><span class="count">{{ $counts['shared'] ?? 0 }}</span>
  </a>
  <a class="nav-item {{ $archived ? 'on' : '' }}" href="?scope=archived">
    <span class="nav-glyph">◫</span><span class="grow">Đã lưu trữ</span><span class="count">{{ $counts['archived'] ?? 0 }}</span>
  </a>
  <a class="nav-item {{ $trashed ? 'on' : '' }}" href="?scope=trash">
    <span class="nav-glyph">×</span><span class="grow">Thùng rác</span><span class="count">{{ $counts['trashed'] ?? 0 }}</span>
  </a>

  <hr>
  <h3 style="margin-bottom:6px">Cây thư mục</h3>
  @php
    $ownedTree = $ownedFolders->groupBy(fn ($f) => (string) ($f->parent_id ?? ''));
    $ownedList = collect();
    $walkOwned = function ($id) use (&$walkOwned, $ownedTree, $ownedList) {
        foreach ($ownedTree->get((string) $id, []) as $node) {
            $ownedList->push($node);
            $walkOwned($node->id);
        }
    };
    $walkOwned('');
  @endphp

  @foreach ($ownedList as $f)
    <a style="padding-left:{{ 10 + min($f->depth, 8) * 13 }}px"
       class="nav-item {{ $folder?->id == $f->id ? 'on' : '' }}"
       href="?folder={{ $f->id }}">
      <span>{{ $f->visibility->value === 'public' ? '📂' : '▱' }}</span>
      <span class="grow">{{ $f->name }}</span>
    </a>
  @endforeach

  @if ($sharedFolders->count())
    <hr>
    <h3 style="margin-bottom:6px">Thư mục được chia sẻ</h3>
    @foreach ($sharedFolders as $sf)
      <a class="nav-item {{ $folder?->id == $sf->id ? 'on' : '' }}" href="?folder={{ $sf->id }}">
        <span>↗</span>
        <span class="grow">{{ $sf->name }}</span>
      </a>
    @endforeach
  @endif

  <details style="margin-top:10px">
    <summary>Tạo thư mục mới</summary>
    <form class="stack" action="/modules/documents/folders" method="post">@csrf
      <input name="name" placeholder="Tên thư mục" aria-label="Tên thư mục" required maxlength="180">
      <select name="parent" aria-label="Thư mục cha">
        <option value="">Cấp cao nhất</option>
        @foreach ($ownedList as $f)
          <option value="{{ $f->id }}" @selected($folder?->id == $f->id)>{{ str_repeat('· ', $f->depth).$f->name }}</option>
        @endforeach
      </select>
      <select name="visibility" aria-label="Quyền thư mục">
        <option value="restricted">Giới hạn (chỉ định)</option>
        <option value="public">Công khai (nội bộ)</option>
      </select>
      <label class="row" style="font-size:12px">
        <input type="checkbox" name="inherit_acl" value="1"> Kế thừa ACL từ cha
      </label>
      <button class="btn-primary btn-sm">Tạo thư mục</button>
    </form>
  </details>

  @if ($folder && $folderOwner)
    <details style="margin-top:6px">
      <summary>Quản lý thư mục này</summary>
      <form class="stack" method="post" action="/modules/documents/folders/{{ $folder->id }}/update">@csrf
        <input name="name" value="{{ $folder->name }}" required maxlength="180" aria-label="Đổi tên thư mục">
        <select name="visibility" aria-label="Quyền hiển thị">
          <option value="restricted" @selected($folder->visibility->value === 'restricted')>Giới hạn</option>
          <option value="public" @selected($folder->visibility->value === 'public')>Công khai</option>
        </select>
        <label class="row" style="font-size:12px">
          <input type="checkbox" name="inherit_acl" value="1" @checked($folder->inherit_acl)> Kế thừa ACL từ cha
        </label>
        <button class="btn-sm">Lưu thay đổi</button>
      </form>
      <hr>
      <form class="stack" method="post" action="/modules/documents/move">@csrf
        <input type="hidden" name="folder" value="{{ $folder->id }}">
        <select name="target" aria-label="Chuyển đến">
          <option value="">Cấp cao nhất</option>
          @foreach ($ownedList as $f)
            @if ($folder->id != $f->id)
              <option value="{{ $f->id }}">{{ str_repeat('· ', $f->depth).$f->name }}</option>
            @endif
          @endforeach
        </select>
        <button class="btn-sm">Di chuyển thư mục</button>
      </form>
      <hr>
      <form class="stack" method="post" action="/modules/documents/folders/access">@csrf
        <input type="hidden" name="folder" value="{{ $folder->id }}">
        <input type="email" name="email" placeholder="Email chia sẻ thư mục" required>
        <button class="btn-sm">Chia sẻ thư mục</button>
      </form>
      @foreach ($folderGrantRows as $fg)
        <form class="spread" style="margin-top:4px" method="post" action="/modules/documents/folders/access">@csrf
          <input type="hidden" name="folder" value="{{ $folder->id }}">
          <input type="hidden" name="revoke_subject_type" value="{{ $fg['subject_type'] }}">
          <input type="hidden" name="revoke_subject_id" value="{{ $fg['subject_id'] }}">
          <small>{{ $fg['label'] }}</small>
          <button class="btn-quiet btn-sm" style="color:var(--danger)">Thu hồi</button>
        </form>
      @endforeach
      <hr>
      <form class="stack" method="post" action="/modules/documents/folders/{{ $folder->id }}/trash" data-confirm="Đưa thư mục này vào thùng rác?">@csrf
        <button class="btn-danger btn-sm">Đưa thư mục vào thùng rác</button>
      </form>
    </details>
  @endif

  @if (! empty($quotaSummary))
    @php
      $qUsedMb = number_format(((int) ($quotaSummary['used_bytes'] ?? 0)) / 1048576, 1);
      $qTotalMb = number_format(((int) ($quotaSummary['quota_bytes'] ?? 104857600)) / 1048576, 0);
      $qPct = min(100, max(0, (float) ($quotaSummary['percent'] ?? 0)));
      $qCls = ! empty($quotaSummary['exceeded']) ? 'danger' : (! empty($quotaSummary['warning']) ? 'warn' : '');
    @endphp
    <div class="quota-box" role="region" aria-label="Dung lượng lưu trữ">
      <div class="spread">
        <small><b>Dung lượng</b></small>
        <small>{{ $qPct }}%</small>
      </div>
      <div class="quota-bar" aria-hidden="true">
        <div class="quota-fill {{ $qCls }}" style="width:{{ $qPct }}%"></div>
      </div>
      <small>{{ $qUsedMb }} MB / {{ $qTotalMb }} MB</small>
      @if (! empty($quotaSummary['exceeded']))
        <div style="margin-top:4px"><span class="tag tag-danger">Đã vượt hạn mức!</span></div>
      @elseif (! empty($quotaSummary['warning']))
        <div style="margin-top:4px"><span class="tag tag-warn">Sắp đầy dung lượng</span></div>
      @endif
    </div>
  @endif
</aside>
