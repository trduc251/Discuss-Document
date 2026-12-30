import { el, toast, formatBytes, formatTime, initTheme, openModal, closeModal, closeAllOverlays } from '/modules/discuss/assets/js/discuss-ui.js';
import { createAdaptiveTransport, mergeMessages } from '/modules/discuss/assets/js/discuss-transport.js';
import { createOutbox } from '/modules/discuss/assets/js/discuss-outbox.js';
import { findActiveMentionQuery, filterMentionCandidates, encodeMentionsInBody, splitMentionSegments } from '/modules/discuss/assets/js/discuss-mentions.js';

const cfgEl = document.getElementById('dsc-config');
if (cfgEl) {
  let cfg = {};
  try { cfg = JSON.parse(cfgEl.textContent || '{}'); } catch (_e) { cfg = {}; }
  boot(cfg);
}

function boot(cfg) {
  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const channelId = Number(cfg.channelId || 0);
  const userId = Number(cfg.userId || 0);
  const unitKey = String(cfg.unitKey || 'default');
  const membersMap = cfg.members || {};
  const membersList = Array.isArray(cfg.membersList) ? cfg.membersList : [];
  let rowVersion = Number(cfg.rowVersion || 0);
  let lastId = Number(cfg.lastId || 0);
  let oldestId = Number(cfg.oldestId || 0);
  let isArchived = Boolean(cfg.archived);

  initTheme(document.getElementById('dsc-theme-toggle'));

  const headersJson = () => ({
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-CSRF-TOKEN': csrf,
  });

  async function apiJson(method, url, body = null) {
    const init = {
      method,
      credentials: 'same-origin',
      headers: method === 'GET' ? { Accept: 'application/json' } : headersJson(),
    };
    if (body !== null && method !== 'GET') {
      init.body = JSON.stringify(body);
    }
    const res = await fetch(url, init);
    const data = await res.json().catch(() => ({}));
    return { ok: res.ok, status: res.status, data };
  }

  function uuid() {
    if (window.crypto && typeof crypto.randomUUID === 'function') {
      return crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
      const r = (Math.random() * 16) | 0;
      const v = c === 'x' ? r : (r & 0x3) | 0x8;
      return v.toString(16);
    });
  }

  // Mobile pane toggles
  const sidebar = document.getElementById('dsc-sidebar');
  const rightPanel = document.getElementById('dsc-right');
  document.getElementById('dsc-toggle-sidebar')?.addEventListener('click', () => sidebar?.classList.toggle('open'));
  document.getElementById('dsc-toggle-right')?.addEventListener('click', () => rightPanel?.classList.toggle('open'));

  // Close buttons on modals/drawers
  document.querySelectorAll('[data-close]').forEach((btn) => {
    btn.addEventListener('click', () => closeModal(btn.dataset.close));
  });
  document.querySelectorAll('.dsc-backdrop, .dsc-drawer-backdrop').forEach((bd) => {
    bd.addEventListener('click', (e) => {
      if (e.target === bd) bd.hidden = true;
    });
  });

  // Quick sidebar channel search
  const quickFilter = document.getElementById('dsc-quick-filter');
  quickFilter?.addEventListener('input', () => {
    const q = quickFilter.value.trim().toLowerCase();
    document.querySelectorAll('[data-channel-item]').forEach((node) => {
      const label = (node.dataset.channelName || '').toLowerCase();
      node.hidden = q !== '' && !label.includes(q);
    });
  });

  // Global keyboard shortcuts
  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      quickFilter?.focus();
    } else if (e.key === 'Escape') {
      closeAllOverlays();
      const pop = document.getElementById('dsc-mention-pop');
      if (pop) pop.hidden = true;
    }
  });

  // Right panel tabs
  const tabs = document.querySelectorAll('.dsc-tab');
  function switchTab(tabName) {
    tabs.forEach((t) => t.classList.toggle('on', t.dataset.tab === tabName));
    document.querySelectorAll('.dsc-tab-body').forEach((b) => b.classList.toggle('on', b.dataset.tabBody === tabName));
    if (tabName === 'files' && channelId > 0) loadChannelFiles();
  }
  tabs.forEach((t) => t.addEventListener('click', () => switchTab(t.dataset.tab)));

  // Create Channel modal form
  document.getElementById('btn-open-create-channel')?.addEventListener('click', () => openModal('modal-create-channel'));
  document.getElementById('form-create-channel')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    const fd = new FormData(form);
    const res = await fetch('/modules/discuss/api/channels', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
      body: fd,
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      toast(data.message || 'Không thể tạo kênh.', 'error');
      return;
    }
    window.location.href = '/modules/discuss?channel=' + String(data.channel.id);
  });

  // Direct Message modal
  document.getElementById('btn-open-dm')?.addEventListener('click', async () => {
    openModal('modal-open-dm');
    const host = document.getElementById('dm-user-list');
    if (!host) return;
    host.replaceChildren(el('div', { className: 'hint', text: 'Đang tải danh sách…' }));
    const res = await apiJson('GET', '/modules/discuss/api/users');
    if (!res.ok || !Array.isArray(res.data.users)) {
      host.replaceChildren(el('div', { className: 'hint', text: 'Không tải được danh sách.' }));
      return;
    }
    if (res.data.users.length === 0) {
      host.replaceChildren(el('div', { className: 'hint', text: 'Chưa có thành viên nào khác có quyền Discuss.' }));
      return;
    }
    host.replaceChildren(...res.data.users.map((u) =>
      el('button', {
        type: 'button',
        className: 'dsc-item',
        style: 'width:100%;border:0;background:transparent;text-align:left',
        onClick: async () => {
          const dm = await apiJson('POST', '/modules/discuss/api/direct', { user_id: u.id });
          if (dm.ok && dm.data.channel) {
            window.location.href = '/modules/discuss?channel=' + String(dm.data.channel.id);
          } else {
            toast(dm.data.message || 'Không thể mở tin nhắn cá nhân.', 'error');
          }
        },
      }, [
        el('span', { className: 'avatar', text: (u.name || '?').slice(0, 1).toUpperCase() }),
        el('span', { className: 'dsc-label', text: u.name + ' (' + u.email + ')' }),
      ])
    ));
  });

  // Discover public channels modal
  document.getElementById('btn-open-discover')?.addEventListener('click', async () => {
    openModal('modal-discover');
    const host = document.getElementById('discover-list');
    if (!host) return;
    host.replaceChildren(el('div', { className: 'hint', text: 'Đang tải kênh công khai…' }));
    const res = await apiJson('GET', '/modules/discuss/api/channels/discover');
    if (!res.ok || !Array.isArray(res.data.channels)) {
      host.replaceChildren(el('div', { className: 'hint', text: 'Không tải được danh sách.' }));
      return;
    }
    if (res.data.channels.length === 0) {
      host.replaceChildren(el('div', { className: 'hint', text: 'Không còn kênh công khai nào khác để tham gia.' }));
      return;
    }
    host.replaceChildren(...res.data.channels.map((ch) =>
      el('div', { className: 'panel spread' }, [
        el('div', {}, [
          el('b', { text: '# ' + ch.name }),
          el('div', { className: 'hint', text: (ch.purpose || 'Kênh công khai') + ' · ' + ch.member_count + ' thành viên' }),
        ]),
        el('button', {
          type: 'button',
          className: 'primary',
          text: 'Tham gia',
          onClick: async () => {
            const j = await apiJson('POST', '/modules/discuss/api/channels/' + String(ch.id) + '/join', {});
            if (j.ok) {
              window.location.href = '/modules/discuss?channel=' + String(ch.id);
            } else {
              toast(j.data.message || 'Không thể tham gia kênh.', 'error');
            }
          },
        }),
      ])
    ));
  });

  // Visibility change modal
  document.getElementById('btn-open-visibility')?.addEventListener('click', () => openModal('modal-visibility'));
  document.getElementById('form-visibility')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    const visibility = form.querySelector('[name="visibility"]')?.value;
    const reason = form.querySelector('[name="reason"]')?.value || '';
    const confirmed = form.querySelector('[name="confirmed"]')?.checked;
    const res = await apiJson('POST', '/modules/discuss/api/channels/' + String(channelId) + '/visibility', {
      visibility,
      reason,
      confirmed: confirmed ? 1 : 0,
      row_version: rowVersion,
    });
    if (!res.ok) {
      toast(res.data.message || 'Không thể đổi quyền riêng tư.', 'error');
      return;
    }
    toast('Đã cập nhật quyền riêng tư kênh.', 'ok');
    window.location.reload();
  });

  // Transfer ownership modal
  document.getElementById('btn-open-transfer')?.addEventListener('click', () => openModal('modal-transfer'));
  document.getElementById('form-transfer')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    const targetId = Number(form.querySelector('[name="user_id"]')?.value || 0);
    const reason = form.querySelector('[name="reason"]')?.value || '';
    const res = await apiJson('POST', '/modules/discuss/api/channels/' + String(channelId) + '/transfer-ownership', {
      user_id: targetId,
      reason,
      row_version: rowVersion,
    });
    if (!res.ok) {
      toast(res.data.message || 'Không thể chuyển quyền sở hữu.', 'error');
      return;
    }
    toast('Đã chuyển quyền chủ kênh.', 'ok');
    window.location.reload();
  });

  // Leave channel button
  document.getElementById('btn-leave-channel')?.addEventListener('click', async () => {
    if (!window.confirm('Bạn có chắc chắn muốn rời kênh này?')) return;
    const res = await apiJson('POST', '/modules/discuss/api/channels/' + String(channelId) + '/leave', {});
    if (!res.ok) {
      toast(res.data.message || 'Không thể rời kênh.', 'error');
      return;
    }
    toast('Đã rời kênh.', 'ok');
    window.location.href = '/modules/discuss';
  });

  // Temp mute buttons
  document.querySelectorAll('[data-mute-mode]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const mode = btn.dataset.muteMode;
      const res = await apiJson('POST', '/modules/discuss/api/channels/' + String(channelId) + '/mute', { mode });
      if (!res.ok) {
        toast(res.data.message || 'Không thể cập nhật cài đặt thông báo.', 'error');
        return;
      }
      toast(res.data.muted ? 'Đã tắt thông báo kênh.' : 'Đã bật lại thông báo kênh.', 'ok');
      const lbl = document.getElementById('dsc-mute-state');
      if (lbl) {
        lbl.textContent = res.data.muted
          ? (res.data.muted_until ? 'Đang tắt đến ' + formatTime(res.data.muted_until) : 'Đang tắt vĩnh viễn')
          : 'Đang bật thông báo';
      }
    });
  });

  // Message rendering utilities (strictly safe DOM APIs)
  const msgList = document.getElementById('messages-list');
  const scrollBox = document.getElementById('dsc-scroll');
  const knownMessages = new Map();

  function isNearBottom() {
    if (!scrollBox) return true;
    return scrollBox.scrollHeight - scrollBox.scrollTop - scrollBox.clientHeight < 120;
  }

  function scrollToBottom() {
    if (scrollBox) scrollBox.scrollTop = scrollBox.scrollHeight;
  }

  function appendBodyWithMentions(container, text) {
    const segs = splitMentionSegments(text, membersMap);
    if (segs.length === 0) {
      container.textContent = text;
      return;
    }
    segs.forEach((seg) => {
      if (seg.type === 'mention') {
        container.appendChild(el('span', { className: 'dsc-mention', text: seg.text }));
      } else {
        container.appendChild(document.createTextNode(seg.text));
      }
    });
  }

  function renderAttachmentNodes(attachments) {
    const wrap = el('div');
    if (!Array.isArray(attachments)) return wrap;
    attachments.forEach((att) => {
      const label = att.label || 'Tài liệu bị giới hạn';
      if (!att.allowed || att.revoked) {
        wrap.appendChild(el('div', {}, [el('small', { className: 'danger', text: label })]));
        return;
      }
      const isImg = att.mime_type && att.mime_type.startsWith('image/') && att.preview_url;
      if (isImg) {
        const img = el('img', {
          className: 'dsc-att-thumb',
          src: att.preview_url,
          alt: label,
          loading: 'lazy',
          onClick: () => openPreviewModal(att),
        });
        wrap.appendChild(img);
      }
      const card = el('div', { className: 'dsc-att-card' }, [
        el('span', { text: att.source_type === 'documents_ref' ? '📄' : '📎' }),
        att.can_download && att.download_url
          ? el('a', { href: att.download_url, text: label })
          : el('span', { text: label }),
        att.size_bytes ? el('small', { text: formatBytes(att.size_bytes) }) : null,
        att.previewable && att.preview_url
          ? el('button', { type: 'button', className: 'quiet', text: 'Xem trước', onClick: () => openPreviewModal(att) })
          : null,
      ]);
      wrap.appendChild(card);
    });
    return wrap;
  }

  function openPreviewModal(att) {
    const body = document.getElementById('preview-modal-body');
    const title = document.getElementById('preview-modal-title');
    if (!body) return;
    if (title) title.textContent = att.label || 'Xem trước tệp';
    body.replaceChildren();
    if (att.mime_type && att.mime_type.startsWith('image/')) {
      body.appendChild(el('img', {
        src: att.preview_url,
        alt: att.label || '',
        style: 'max-width:100%;max-height:70vh;display:block;margin:auto;border-radius:8px',
      }));
    } else if (att.mime_type === 'application/pdf') {
      body.appendChild(el('iframe', {
        src: att.preview_url,
        title: att.label || 'PDF',
        style: 'width:100%;height:70vh;border:1px solid var(--border);border-radius:8px',
      }));
    } else {
      body.appendChild(el('p', { className: 'hint', text: 'Định dạng này không hỗ trợ xem trước trực tiếp.' }));
    }
    openModal('modal-preview');
  }

  function buildMessageElement(m) {
    const who = m.author_name || 'Cựu thành viên';
    const meta = el('div', { className: 'row' }, [
      el('b', { text: who }),
      m.sent_at ? el('time', { text: formatTime(m.sent_at) }) : null,
      m.edited && !m.retracted
        ? el('button', {
            type: 'button',
            className: 'quiet',
            text: 'Đã chỉnh sửa',
            onClick: () => openHistoryDrawer(m.id),
          })
        : null,
      Number(m.author_id) === userId ? el('span', { className: 'tag', text: 'Bạn' }) : null,
    ]);

    const content = el('div', { style: 'min-width:0;flex:1' }, [meta]);
    if (m.retracted) {
      content.appendChild(el('i', { className: 'hint', text: 'Tin nhắn đã được thu hồi' }));
      content.appendChild(el('div', { className: 'dsc-msg-actions' }, [
        el('button', { type: 'button', className: 'quiet', text: 'Lịch sử', onClick: () => openHistoryDrawer(m.id) }),
      ]));
    } else {
      if (m.reply_preview) {
        content.appendChild(el('blockquote', { text: '↳ ' + (m.reply_preview.author_name ? m.reply_preview.author_name + ': ' : '') + (m.reply_preview.body || '') }));
      }
      const p = el('p', { className: 'text' });
      appendBodyWithMentions(p, m.body || '');
      content.appendChild(p);
      content.appendChild(renderAttachmentNodes(m.attachments));

      const actions = el('div', { className: 'dsc-msg-actions' });
      if (!isArchived) {
        actions.appendChild(el('button', {
          type: 'button',
          className: 'quiet',
          text: m.reply_count > 0 ? 'Thread (' + m.reply_count + ')' : 'Trả lời Thread',
          onClick: () => openThread(m.id),
        }));
      }
      if (m.can_edit) {
        actions.appendChild(el('button', { type: 'button', className: 'quiet', text: 'Sửa', onClick: () => openEditModal(m) }));
      }
      if (m.can_retract) {
        actions.appendChild(el('button', { type: 'button', className: 'quiet danger', text: 'Thu hồi', onClick: () => openRetractModal(m) }));
      }
      if (m.edited) {
        actions.appendChild(el('button', { type: 'button', className: 'quiet', text: 'Lịch sử', onClick: () => openHistoryDrawer(m.id) }));
      }
      content.appendChild(actions);
    }

    return el('div', {
      className: 'msg',
      id: 'm' + String(m.id),
      dataset: { messageId: String(m.id), editVersion: String(m.edit_version || 1) },
    }, [
      el('span', { className: 'avatar', text: who.slice(0, 1).toUpperCase() }),
      content,
    ]);
  }

  function upsertMessageNode(m, atTop = false) {
    if (!msgList) return;
    const empty = msgList.querySelector('.empty');
    if (empty) empty.remove();
    const existing = msgList.querySelector('[data-message-id="' + String(m.id) + '"]');
    const node = buildMessageElement(m);
    if (existing) {
      existing.replaceWith(node);
    } else if (atTop && msgList.firstChild) {
      msgList.insertBefore(node, msgList.firstChild);
    } else {
      msgList.appendChild(node);
    }
    const mid = Number(m.id);
    if (mid > lastId) lastId = mid;
    if (oldestId === 0 || mid < oldestId) oldestId = mid;
  }

  // Upgrade initial SSR message buttons (edit / retract / history / thread / preview)
  document.querySelectorAll('[data-open-thread]').forEach((b) => {
    b.addEventListener('click', () => openThread(Number(b.dataset.openThread)));
  });
  document.querySelectorAll('[data-open-history]').forEach((b) => {
    b.addEventListener('click', () => openHistoryDrawer(Number(b.dataset.openHistory)));
  });
  document.querySelectorAll('[data-open-retract]').forEach((b) => {
    b.addEventListener('click', () => openRetractModal({
      id: Number(b.dataset.openRetract),
      edit_version: Number(b.dataset.editVersion || 1),
    }));
  });
  document.querySelectorAll('[data-preview-url]').forEach((b) => {
    b.addEventListener('click', () => openPreviewModal({
      label: b.dataset.previewLabel || 'Xem trước',
      mime_type: b.dataset.previewMime || '',
      preview_url: b.dataset.previewUrl || '',
    }));
  });

  // Load history button (scroll up pagination)
  document.getElementById('btn-load-older')?.addEventListener('click', async () => {
    if (!channelId || !oldestId || !scrollBox) return;
    const prevHeight = scrollBox.scrollHeight;
    const res = await apiJson('GET', '/modules/discuss/api/channels/' + String(channelId) + '/messages?before=' + String(oldestId) + '&limit=30');
    if (!res.ok || !Array.isArray(res.data.messages)) {
      toast('Không tải thêm được lịch sử.', 'error');
      return;
    }
    res.data.messages.slice().reverse().forEach((m) => {
      if (!msgList?.querySelector('[data-message-id="' + String(m.id) + '"]')) {
        upsertMessageNode(m, true);
      }
    });
    scrollBox.scrollTop = scrollBox.scrollHeight - prevHeight;
    if (!res.data.has_more_before) {
      document.getElementById('btn-load-older')?.setAttribute('hidden', '');
    }
  });

  // Files panel loader
  async function loadChannelFiles() {
    const host = document.getElementById('dsc-files-list');
    if (!host || !channelId) return;
    host.replaceChildren(el('div', { className: 'dsc-skeleton' }), el('div', { className: 'dsc-skeleton' }));
    const res = await apiJson('GET', '/modules/discuss/api/channels/' + String(channelId) + '/files');
    if (!res.ok || !Array.isArray(res.data.files)) {
      host.replaceChildren(el('p', { className: 'hint', text: 'Không tải được danh sách tệp.' }));
      return;
    }
    if (res.data.files.length === 0) {
      host.replaceChildren(el('p', { className: 'hint', text: 'Chưa có tệp nào được chia sẻ.' }));
      return;
    }
    host.replaceChildren(...res.data.files.map((f) =>
      el('div', { className: 'panel' }, [
        el('div', { className: 'spread' }, [
          f.allowed && f.can_download && f.download_url
            ? el('a', { href: f.download_url, text: f.label })
            : el('span', { className: f.allowed ? '' : 'danger', text: f.label }),
          f.size_bytes ? el('small', { text: formatBytes(f.size_bytes) }) : null,
        ]),
        el('div', { className: 'hint', text: (f.uploaded_by_name || '') + ' · ' + formatTime(f.created_at) }),
      ])
    ));
  }

  // Thread panel loader
  let activeThreadParentId = 0;
  async function openThread(parentId) {
    activeThreadParentId = parentId;
    switchTab('thread');
    rightPanel?.classList.add('open');
    const host = document.getElementById('dsc-thread-body');
    const form = document.getElementById('form-thread-reply');
    if (!host) return;
    host.replaceChildren(el('div', { className: 'dsc-skeleton' }), el('div', { className: 'dsc-skeleton' }));
    const res = await apiJson('GET', '/modules/discuss/api/channels/' + String(channelId) + '/messages/' + String(parentId) + '/thread');
    if (!res.ok || !res.data.parent) {
      host.replaceChildren(el('p', { className: 'hint', text: 'Không thể tải luồng trả lời.' }));
      return;
    }
    host.replaceChildren(
      el('div', { className: 'panel' }, [
        el('b', { text: res.data.parent.author_name || '' }),
        el('p', { className: 'text', text: res.data.parent.retracted ? 'Tin nhắn đã được thu hồi' : res.data.parent.body }),
      ]),
      el('hr'),
      ...(res.data.replies || []).map((rep) => buildMessageElement(rep))
    );
    if (form) form.hidden = isArchived;
  }

  document.getElementById('form-thread-reply')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!activeThreadParentId || !channelId) return;
    const input = document.getElementById('thread-reply-input');
    const body = input?.value.trim() || '';
    if (!body) return;
    const res = await apiJson('POST', '/modules/discuss/api/channels/' + String(channelId) + '/messages', {
      body,
      reply_to_id: activeThreadParentId,
      client_req_id: uuid(),
    });
    if (!res.ok) {
      toast(res.data.message || 'Không gửi được trả lời.', 'error');
      return;
    }
    if (input) input.value = '';
    if (res.data.message) upsertMessageNode(res.data.message);
    openThread(activeThreadParentId);
  });

  // Edit / Retract Modals & History Drawer
  function openEditModal(m) {
    document.getElementById('edit-msg-id').value = String(m.id);
    document.getElementById('edit-msg-ver').value = String(m.edit_version || 1);
    document.getElementById('edit-msg-body').value = m.body || '';
    document.getElementById('edit-msg-reason').value = '';
    openModal('modal-edit');
  }
  document.getElementById('form-edit-msg')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = Number(document.getElementById('edit-msg-id').value);
    const edit_version = Number(document.getElementById('edit-msg-ver').value);
    const body = document.getElementById('edit-msg-body').value;
    const reason = document.getElementById('edit-msg-reason').value;
    const res = await apiJson('PATCH', '/modules/discuss/api/messages/' + String(id), { body, edit_version, reason });
    if (res.status === 409) {
      toast('Xung đột phiên bản: tin nhắn đã được sửa ở nơi khác. Hãy tải lại.', 'error');
      return;
    }
    if (!res.ok) {
      toast(res.data.message || 'Không thể chỉnh sửa tin nhắn.', 'error');
      return;
    }
    closeModal('modal-edit');
    if (res.data.message) upsertMessageNode(res.data.message);
    toast('Đã lưu chỉnh sửa.', 'ok');
  });

  function openRetractModal(m) {
    document.getElementById('retract-msg-id').value = String(m.id);
    document.getElementById('retract-msg-ver').value = String(m.edit_version || 1);
    document.getElementById('retract-msg-reason').value = '';
    openModal('modal-retract');
  }
  document.getElementById('form-retract-msg')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = Number(document.getElementById('retract-msg-id').value);
    const edit_version = Number(document.getElementById('retract-msg-ver').value);
    const reason = document.getElementById('retract-msg-reason').value;
    const res = await apiJson('POST', '/modules/discuss/api/messages/' + String(id) + '/retract', { edit_version, reason });
    if (!res.ok) {
      toast(res.data.message || 'Không thể thu hồi tin nhắn.', 'error');
      return;
    }
    closeModal('modal-retract');
    if (res.data.message) upsertMessageNode(res.data.message);
    toast('Đã thu hồi tin nhắn.', 'ok');
  });

  async function openHistoryDrawer(messageId) {
    const body = document.getElementById('drawer-history-body');
    if (!body) return;
    body.replaceChildren(el('div', { className: 'dsc-skeleton' }), el('div', { className: 'dsc-skeleton' }));
    openModal('drawer-history');
    const res = await apiJson('GET', '/modules/discuss/api/messages/' + String(messageId) + '/history');
    if (!res.ok) {
      body.replaceChildren(el('p', { className: 'hint', text: 'Không tải được lịch sử chỉnh sửa.' }));
      return;
    }
    const revs = Array.isArray(res.data.revisions) ? res.data.revisions : [];
    if (revs.length === 0) {
      body.replaceChildren(el('p', { className: 'hint', text: 'Tin nhắn chưa có lịch sử chỉnh sửa.' }));
      return;
    }
    body.replaceChildren(
      !res.data.can_view_content
        ? el('div', { className: 'panel' }, [el('small', { text: 'Bạn không có quyền xem nội dung chi tiết trước/sau của tin nhắn này.' })])
        : null,
      ...revs.map((rev) =>
        el('div', { className: 'panel' }, [
          el('div', { className: 'spread' }, [
            el('span', { className: 'tag', text: rev.action === 'edit' ? 'Chỉnh sửa' : 'Thu hồi' }),
            el('small', { text: 'v' + rev.edit_version + ' · ' + formatTime(rev.created_at) }),
          ]),
          el('div', { className: 'hint', text: 'Thực hiện bởi: ' + (rev.actor_name || '#' + rev.acted_by) }),
          rev.reason ? el('div', { className: 'hint', text: 'Lý do: ' + rev.reason }) : null,
          rev.can_view_content
            ? el('div', { className: 'stack' }, [
                el('div', {}, [el('small', { text: 'Trước:' }), el('blockquote', { text: rev.before_body || '(rỗng)' })]),
                rev.action === 'edit'
                  ? el('div', {}, [el('small', { text: 'Sau:' }), el('blockquote', { text: rev.after_body || '(rỗng)' })])
                  : null,
              ])
            : null,
        ])
      )
    );
  }

  // Offline Outbox + Send Message Composer + Drag-Drop Files + Mentions
  const outboxHost = document.getElementById('dsc-outbox');
  const outbox = userId > 0 ? createOutbox({
    userId,
    unitKey,
    sendFn: async (item) => {
      const res = await apiJson('POST', '/modules/discuss/api/channels/' + String(item.channelId) + '/messages', {
        body: item.body,
        reply_to_id: item.replyToId,
        client_req_id: item.clientReqId,
      });
      if (res.ok && res.data.message) {
        if (Number(item.channelId) === channelId) {
          upsertMessageNode(res.data.message);
          scrollToBottom();
        }
        return { ok: true, status: res.status, message: res.data.message };
      }
      return { ok: false, status: res.status, error: res.data.message };
    },
    onChange: (items) => renderOutbox(items),
  }) : null;

  function renderOutbox(items) {
    if (!outboxHost) return;
    const statusLabel = { pending: 'Đang chờ gửi', sending: 'Đang gửi…', sent: 'Đã gửi', failed: 'Gửi thất bại' };
    outboxHost.replaceChildren(...(items || []).map((it) =>
      el('div', { className: 'dsc-outbox-item' }, [
        el('div', { style: 'min-width:0;flex:1' }, [
          el('span', { className: 'tag ' + (it.status === 'failed' ? 'danger' : 'warn'), text: statusLabel[it.status] || it.status }),
          el('span', { text: ' ' + it.body.slice(0, 80) }),
          it.error ? el('div', { className: 'hint danger', text: it.error }) : null,
        ]),
        el('div', { className: 'row' }, [
          it.status !== 'sending' ? el('button', { type: 'button', className: 'quiet', text: 'Gửi lại', onClick: () => outbox?.retry(it.clientReqId) }) : null,
          el('button', { type: 'button', className: 'quiet danger', text: 'Hủy', onClick: () => outbox?.cancel(it.clientReqId) }),
        ]),
      ])
    ));
  }

  if (outbox) {
    outbox.purgeForeignUsers().then(() => outbox.list(channelId)).then(renderOutbox).catch(() => {});
  }

  // Logout safety warning & outbox cleanup
  document.getElementById('dsc-logout-form')?.addEventListener('submit', async (e) => {
    if (!outbox) return;
    e.preventDefault();
    const form = e.currentTarget;
    const unsent = await outbox.countUnsent().catch(() => 0);
    if (unsent > 0 && !window.confirm('Bạn còn ' + unsent + ' tin nhắn chưa gửi sẽ bị xóa khi đăng xuất. Tiếp tục?')) {
      return;
    }
    await outbox.clearForLogout().catch(() => {});
    form.submit();
  });

  // Composer: drag-drop multi-file + upload progress + @mention autocomplete
  const composerForm = document.getElementById('dsc-composer-form');
  const composerBox = document.getElementById('dsc-composer');
  const textarea = document.getElementById('body');
  const fileInput = document.getElementById('dsc-file-input');
  const fileChips = document.getElementById('dsc-file-chips');
  const uploadBar = document.getElementById('dsc-upload-bar');
  const uploadFill = document.getElementById('dsc-upload-fill');
  const mentionPop = document.getElementById('dsc-mention-pop');
  const selectedMentions = new Map();
  let queuedFiles = [];
  let mentionCandidates = [];
  let mentionActiveIdx = 0;
  let typingCooldown = 0;

  function renderFileChips() {
    if (!fileChips) return;
    fileChips.replaceChildren(...queuedFiles.map((file, idx) =>
      el('span', { className: 'dsc-chip' }, [
        el('span', { text: file.name + ' (' + formatBytes(file.size) + ')' }),
        el('button', {
          type: 'button',
          className: 'quiet danger',
          text: '×',
          onClick: () => {
            queuedFiles.splice(idx, 1);
            renderFileChips();
          },
        }),
      ])
    ));
  }

  fileInput?.addEventListener('change', () => {
    if (fileInput.files) {
      queuedFiles = Array.from(fileInput.files).slice(0, 5);
      renderFileChips();
    }
  });

  if (composerBox) {
    ['dragenter', 'dragover'].forEach((evt) => {
      composerBox.addEventListener(evt, (e) => {
        e.preventDefault();
        composerBox.classList.add('dragover');
      });
    });
    ['dragleave', 'drop'].forEach((evt) => {
      composerBox.addEventListener(evt, (e) => {
        e.preventDefault();
        composerBox.classList.remove('dragover');
      });
    });
    composerBox.addEventListener('drop', (e) => {
      const files = Array.from(e.dataTransfer?.files || []);
      if (files.length > 0) {
        queuedFiles = queuedFiles.concat(files).slice(0, 5);
        renderFileChips();
      }
    });
  }

  function closeMentionPop() {
    if (mentionPop) mentionPop.hidden = true;
    mentionCandidates = [];
    mentionActiveIdx = 0;
  }

  function pickMention(candidate) {
    if (!textarea || !candidate) return;
    const active = findActiveMentionQuery(textarea.value, textarea.selectionStart || 0);
    if (!active) return;
    const insert = '@' + candidate.name + ' ';
    const before = textarea.value.slice(0, active.start);
    const after = textarea.value.slice(active.end);
    textarea.value = before + insert + after;
    const pos = before.length + insert.length;
    textarea.setSelectionRange(pos, pos);
    selectedMentions.set(candidate.user_id, candidate.name);
    closeMentionPop();
    textarea.focus();
  }

  function renderMentionPop() {
    if (!mentionPop) return;
    if (mentionCandidates.length === 0) {
      closeMentionPop();
      return;
    }
    mentionPop.replaceChildren(...mentionCandidates.map((m, idx) =>
      el('button', {
        type: 'button',
        className: 'dsc-mention-opt' + (idx === mentionActiveIdx ? ' active' : ''),
        onClick: () => pickMention(m),
      }, [
        el('b', { text: m.name }),
        el('small', { text: m.email || '' }),
      ])
    ));
    mentionPop.hidden = false;
  }

  textarea?.addEventListener('input', () => {
    const active = findActiveMentionQuery(textarea.value, textarea.selectionStart || 0);
    if (active) {
      mentionCandidates = filterMentionCandidates(membersList, active.query, userId);
      mentionActiveIdx = 0;
      renderMentionPop();
    } else {
      closeMentionPop();
    }
    const nowTs = Date.now();
    if (channelId > 0 && nowTs - typingCooldown > 3000) {
      typingCooldown = nowTs;
      apiJson('POST', '/modules/discuss/api/channels/' + String(channelId) + '/typing', {}).catch(() => {});
    }
  });

  textarea?.addEventListener('keydown', (e) => {
    if (mentionPop && !mentionPop.hidden && mentionCandidates.length > 0) {
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        mentionActiveIdx = (mentionActiveIdx + 1) % mentionCandidates.length;
        renderMentionPop();
        return;
      }
      if (e.key === 'ArrowUp') {
        e.preventDefault();
        mentionActiveIdx = (mentionActiveIdx - 1 + mentionCandidates.length) % mentionCandidates.length;
        renderMentionPop();
        return;
      }
      if (e.key === 'Enter' || e.key === 'Tab') {
        e.preventDefault();
        pickMention(mentionCandidates[mentionActiveIdx]);
        return;
      }
      if (e.key === 'Escape') {
        closeMentionPop();
        return;
      }
    }
    if (e.key === 'ArrowUp' && textarea.value.trim() === '' && msgList && !isArchived) {
      const ownNodes = Array.from(msgList.querySelectorAll('[data-message-id]')).reverse();
      const target = ownNodes.find((n) => n.querySelector('details summary')?.textContent?.trim() === 'Chỉnh sửa' || knownMessages.get(Number(n.dataset.messageId))?.can_edit);
      if (target) {
        const mid = Number(target.dataset.messageId);
        const known = knownMessages.get(mid);
        const pText = target.querySelector('p.text')?.textContent || '';
        e.preventDefault();
        openEditModal({
          id: mid,
          edit_version: Number(known?.edit_version || target.dataset.editVersion || 1),
          body: known ? known.body : pText,
        });
        return;
      }
    }
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      composerForm?.requestSubmit();
    }
  });

  // Advanced Search API modal with safe <mark> highlight segments & pagination
  let searchPage = 1;
  async function runApiSearch(page = 1) {
    const body = document.getElementById('search-results-body');
    const prevBtn = document.getElementById('search-prev-btn');
    const nextBtn = document.getElementById('search-next-btn');
    const pageInfo = document.getElementById('search-page-info');
    if (!body) return;
    searchPage = page;
    openModal('modal-search-results');
    body.replaceChildren(el('div', { className: 'dsc-skeleton' }), el('div', { className: 'dsc-skeleton' }));

    const qs = new URLSearchParams();
    const scopeVal = document.getElementById('dsc-search-scope')?.value || 'all';
    const qVal = document.getElementById('dsc-search-q')?.value.trim() || '';
    const authorVal = document.getElementById('dsc-search-author')?.value || '';
    const fromVal = document.getElementById('dsc-search-from')?.value || '';
    const toVal = document.getElementById('dsc-search-to')?.value || '';
    const hasFile = document.getElementById('dsc-search-has-file')?.checked;

    qs.set('scope', scopeVal);
    if (scopeVal === 'channel' && channelId > 0) qs.set('channel_id', String(channelId));
    if (qVal) qs.set('q', qVal);
    if (authorVal) qs.set('author_id', authorVal);
    if (fromVal) qs.set('from', fromVal);
    if (toVal) qs.set('to', toVal);
    if (hasFile) qs.set('has_attachments', '1');
    qs.set('page', String(page));

    const res = await apiJson('GET', '/modules/discuss/api/search?' + qs.toString());
    if (!res.ok || !Array.isArray(res.data.results)) {
      body.replaceChildren(el('p', { className: 'hint', text: 'Không thể tìm kiếm lúc này.' }));
      return;
    }
    if (res.data.results.length === 0) {
      body.replaceChildren(el('div', { className: 'empty' }, [el('p', { text: 'Không tìm thấy tin nhắn phù hợp với bộ lọc.' })]));
    } else {
      body.replaceChildren(...res.data.results.map((item) => {
        const snippet = el('p', { className: 'text' });
        const segs = Array.isArray(item.segments) ? item.segments : [{ text: item.body || '', match: false }];
        segs.forEach((seg) => {
          if (seg.match) {
            snippet.appendChild(el('mark', { text: seg.text }));
          } else {
            snippet.appendChild(document.createTextNode(seg.text || ''));
          }
        });
        return el('div', { className: 'panel' }, [
          el('div', { className: 'spread' }, [
            el('div', { className: 'row' }, [
              el('b', { text: item.author_name || 'Cựu thành viên' }),
              el('span', { className: 'tag', text: '# ' + (item.channel_name || '') }),
              item.has_attachments ? el('span', { className: 'tag ok', text: '📎 ' + item.attachment_count + ' tệp' }) : null,
            ]),
            el('time', { text: formatTime(item.sent_at) }),
          ]),
          snippet,
          el('div', { className: 'dsc-msg-actions' }, [
            el('a', { href: '/modules/discuss' + (item.jump_url || ''), text: 'Mở đúng ngữ cảnh →' }),
          ]),
        ]);
      }));
    }
    if (pageInfo) pageInfo.textContent = 'Trang ' + String(res.data.current_page || page);
    if (prevBtn) prevBtn.hidden = !res.data.prev_page_url;
    if (nextBtn) nextBtn.hidden = !res.data.has_more;
  }

  document.getElementById('btn-search-api')?.addEventListener('click', () => runApiSearch(1));
  document.getElementById('search-prev-btn')?.addEventListener('click', () => {
    if (searchPage > 1) runApiSearch(searchPage - 1);
  });
  document.getElementById('search-next-btn')?.addEventListener('click', () => runApiSearch(searchPage + 1));

  composerForm?.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!channelId || !textarea) return;
    const rawBody = textarea.value.trim();
    if (!rawBody) return;

    const encodedBody = encodeMentionsInBody(rawBody, selectedMentions);
    const replyVal = document.getElementById('reply')?.value || '';
    const docCode = composerForm.querySelector('[name="document_code"]')?.value.trim() || '';
    const docVer = composerForm.querySelector('[name="document_version"]')?.value.trim() || '';
    const clientReqId = uuid();

    if (!navigator.onLine) {
      if (queuedFiles.length > 0) {
        toast('Cần kết nối mạng để tải tệp đính kèm lên.', 'error');
        return;
      }
      if (outbox) {
        await outbox.enqueue({ channelId, body: encodedBody, replyToId: replyVal ? Number(replyVal) : null, clientReqId });
        textarea.value = '';
        selectedMentions.clear();
        toast('Đang mất mạng — tin nhắn đã lưu vào hàng đợi gửi lại.', 'info');
      }
      return;
    }

    const fd = new FormData();
    fd.append('body', encodedBody);
    fd.append('client_req_id', clientReqId);
    if (replyVal) fd.append('reply_to_id', replyVal);
    if (docCode) fd.append('document_code', docCode);
    if (docVer) fd.append('document_version', docVer);
    queuedFiles.forEach((f) => fd.append('attachments[]', f));

    const xhr = new XMLHttpRequest();
    xhr.open('POST', '/modules/discuss/api/channels/' + String(channelId) + '/messages');
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
    xhr.withCredentials = true;

    if (queuedFiles.length > 0 && uploadBar && uploadFill) {
      uploadBar.hidden = false;
      uploadFill.style.width = '0%';
      xhr.upload.onprogress = (ev) => {
        if (ev.lengthComputable) {
          uploadFill.style.width = Math.round((ev.loaded / ev.total) * 100) + '%';
        }
      };
    }

    xhr.onload = () => {
      if (uploadBar) uploadBar.hidden = true;
      let data = {};
      try { data = JSON.parse(xhr.responseText || '{}'); } catch (_e) {}
      if (xhr.status >= 200 && xhr.status < 300) {
        textarea.value = '';
        selectedMentions.clear();
        queuedFiles = [];
        if (fileInput) fileInput.value = '';
        renderFileChips();
        const cancelBtn = document.getElementById('cancel');
        const replyInput = document.getElementById('reply');
        if (replyInput) replyInput.value = '';
        if (cancelBtn) cancelBtn.hidden = true;
        if (data.message) {
          upsertMessageNode(data.message);
          scrollToBottom();
        }
        transport?.notifyActivity();
      } else {
        toast(data.message || 'Gửi tin nhắn thất bại (' + xhr.status + ').', 'error');
      }
    };

    xhr.onerror = async () => {
      if (uploadBar) uploadBar.hidden = true;
      if (queuedFiles.length === 0 && outbox) {
        await outbox.enqueue({ channelId, body: encodedBody, replyToId: replyVal ? Number(replyVal) : null, clientReqId });
        textarea.value = '';
        selectedMentions.clear();
        toast('Lỗi mạng — tin nhắn đã lưu tạm để tự gửi lại.', 'info');
      } else {
        toast('Lỗi kết nối khi tải tệp lên.', 'error');
      }
    };

    xhr.send(fd);
  });

  // Adaptive transport & online/offline status
  const connDot = document.getElementById('dsc-conn-dot');
  const connText = document.getElementById('dsc-conn-text');
  const offlineBanner = document.getElementById('dsc-offline-banner');
  const typingEl = document.getElementById('dsc-typing');

  function setConnStatus(state) {
    if (connDot) {
      connDot.className = 'dsc-dot' + (state === 'offline' ? ' offline' : (state === 'reconnecting' ? ' reconnecting' : ''));
    }
    const labels = {
      connected: 'Đã kết nối',
      reconnecting: 'Đang kết nối lại…',
      offline: 'Ngoại tuyến',
      revoked: 'Mất quyền truy cập',
    };
    if (connText) connText.textContent = labels[state] || state;
    if (offlineBanner) offlineBanner.hidden = state !== 'offline';
  }

  let transport = null;
  if (channelId > 0 && msgList) {
    transport = createAdaptiveTransport({
      channelId,
      driver: cfg.realtimeDriver || 'polling',
      echo: window.Echo || null,
      initialAfterId: lastId,
      initialVersion: rowVersion,
      minIntervalMs: Number(cfg.pollMinMs || 2500),
      maxIntervalMs: Number(cfg.pollMaxMs || 15000),
      onStatus: setConnStatus,
      onRevoked: () => {
        if (msgList) {
          msgList.replaceChildren(el('div', { className: 'empty' }, [
            el('h2', { text: 'Bạn không còn quyền truy cập kênh này' }),
            el('p', { text: 'Kết nối dữ liệu đã được ngắt.' }),
          ]));
        }
        toast('Quyền truy cập kênh đã bị thu hồi.', 'error');
      },
      onSync: (data) => {
        const shouldScroll = isNearBottom();
        if (Array.isArray(data.messages)) {
          const { added } = mergeMessages(knownMessages, data.messages);
          added.forEach((m) => upsertMessageNode(m));
        }
        if (Array.isArray(data.updated_messages)) {
          data.updated_messages.forEach((m) => upsertMessageNode(m));
        }
        if (Array.isArray(data.retracted_ids)) {
          data.retracted_ids.forEach((rawId) => {
            const node = msgList.querySelector('[data-message-id="' + String(rawId) + '"]');
            if (node && node.querySelector('p.text')) {
              upsertMessageNode({ id: Number(rawId), retracted: true, author_name: 'Thành viên', edit_version: 99 });
            }
          });
        }
        if (typingEl) {
          const typers = Array.isArray(data.typing_users) ? data.typing_users : [];
          typingEl.textContent = typers.length > 0
            ? typers.map((t) => t.name).join(', ') + ' đang nhập tin nhắn…'
            : '';
        }
        const badge = document.getElementById('sidebar-unread-total');
        if (badge && typeof data.unread_total === 'number') {
          badge.textContent = String(data.unread_total);
        }
        if (data.channel && typeof data.channel.row_version === 'number') {
          rowVersion = data.channel.row_version;
        }
        if (shouldScroll) scrollToBottom();
      },
    });

    const autoBox = document.getElementById('poll-auto');
    const pollBtn = document.getElementById('poll-refresh');
    const pollStatus = document.getElementById('poll-status');
    pollBtn?.addEventListener('click', async () => {
      const data = await transport.syncOnce();
      if (pollStatus && data) {
        pollStatus.textContent = 'Đã làm mới · ' + String(data.unread_total || 0) + ' chưa đọc';
      }
    });
    autoBox?.addEventListener('change', () => {
      if (autoBox.checked) {
        transport.start();
        if (pollStatus) pollStatus.textContent = 'Đang bật tự làm mới.';
      } else {
        transport.stop();
        if (pollStatus) pollStatus.textContent = 'Đã tắt tự làm mới.';
      }
    });

    window.addEventListener('online', () => {
      transport.setOffline(false);
      outbox?.flush();
      toast('Đã có mạng trở lại — đang đồng bộ tin nhắn.', 'ok');
    });
    window.addEventListener('offline', () => {
      transport.setOffline(true);
      toast('Bạn đang ngoại tuyến.', 'error');
    });
    document.addEventListener('visibilitychange', () => {
      if (autoBox?.checked) transport.setHidden(document.hidden);
    });
  }

  // Highlight deep-linked message (?around=ID or #mID)
  if (cfg.aroundId) {
    const target = document.getElementById('m' + String(cfg.aroundId));
    if (target) {
      target.classList.add('highlighted');
      target.scrollIntoView({ block: 'center' });
    }
  } else {
    scrollToBottom();
  }
}
