import { el, toast, formatBytes, formatTime, initTheme, openModal, closeModal, closeAllOverlays } from './discuss-ui.js';
import { createAdaptiveTransport, mergeMessages } from './discuss-transport.js';
import { createOutbox } from './discuss-outbox.js';
import { findActiveMentionQuery, filterMentionCandidates, encodeMentionsInBody, splitMentionSegments } from './discuss-mentions.js';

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
  const rowVersion = Number(cfg.rowVersion || 0);
  let lastId = Number(cfg.lastId || 0);
  let oldestId = Number(cfg.oldestId || 0);
  let isArchived = Boolean(cfg.archived);
  let revoked = false;
  const live = Boolean(cfg.liveView);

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
    try {
      const res = await fetch(url, init);
      const data = await res.json().catch(() => ({}));
      return { ok: res.ok && !revoked, status: res.status, data };
    } catch {
      return { ok: false, status: 0, data: { message: 'Mất kết nối. Vui lòng thử lại.' } };
    }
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

  // Mobile pane toggles & desktop collapsible sidebar
  const shellEl = document.querySelector('.dsc-shell');
  const sidebar = document.getElementById('dsc-sidebar');
  const rightPanel = document.getElementById('dsc-right');
  const collapseBtn = document.getElementById('dsc-collapse-sidebar');
  try {
    if (localStorage.getItem('discuss:sidebar-collapsed') === '1') {
      shellEl?.classList.add('sidebar-collapsed');
    }
  } catch {}
  collapseBtn?.addEventListener('click', () => {
    const collapsed = shellEl?.classList.toggle('sidebar-collapsed');
    try { localStorage.setItem('discuss:sidebar-collapsed', collapsed ? '1' : '0'); } catch {}
  });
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
  document.querySelectorAll('[data-dismiss-pane]').forEach((btn) => {
    btn.addEventListener('click', () => document.getElementById(btn.dataset.dismissPane)?.classList.remove('open'));
  });
  const searchToggle = document.getElementById('dsc-toggle-search');
  const searchForm = document.getElementById('dsc-search-form');
  searchToggle?.setAttribute('aria-expanded', String(!searchForm?.hidden));
  searchToggle?.addEventListener('click', () => {
    searchForm.hidden = !searchForm.hidden;
    searchToggle.setAttribute('aria-expanded', String(!searchForm.hidden));
    if (!searchForm.hidden) document.getElementById('dsc-search-q')?.focus();
  });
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
      sidebar?.classList.add('open');
      quickFilter?.focus();
    } else if (e.key === 'Escape') {
      closeAllOverlays();
      sidebar?.classList.remove('open');
      rightPanel?.classList.remove('open');
      const pop = document.getElementById('dsc-mention-pop');
      if (pop) pop.hidden = true;
    }
  });

  // Right panel tabs
  const tabs = document.querySelectorAll('.dsc-tab');
  function switchTab(tabName) {
    tabs.forEach((t) => {
      t.classList.toggle('on', t.dataset.tab === tabName);
      t.setAttribute('aria-selected', String(t.dataset.tab === tabName));
    });
    document.querySelectorAll('.dsc-tab-body').forEach((b) => b.classList.toggle('on', b.dataset.tabBody === tabName));
    if (tabName === 'files' && channelId > 0) loadChannelFiles();
    if (tabName === 'pins' && channelId > 0) loadPinnedMessages();
  }
  tabs.forEach((t) => t.addEventListener('click', () => switchTab(t.dataset.tab)));
  document.getElementById('dsc-toggle-pins')?.addEventListener('click', () => {
    switchTab('pins');
    rightPanel?.classList.add('open');
  });

  const ALLOWED_REACTIONS = Array.isArray(cfg.allowedReactions) && cfg.allowedReactions.length
    ? cfg.allowedReactions
    : ['👍', '❤️', '😂', '🎉', '👀', '🔥', '✅', '🙏'];

  function updatePinnedBadge(count) {
    const btn = document.getElementById('dsc-toggle-pins');
    const num = document.getElementById('dsc-pinned-count');
    if (num) num.textContent = String(count);
    if (btn) btn.hidden = Number(count) <= 0;
  }

  function updatePresenceUI(onlineIds) {
    const set = new Set((Array.isArray(onlineIds) ? onlineIds : []).map(Number));
    document.querySelectorAll('[data-member-presence]').forEach((dot) => {
      const uid = Number(dot.dataset.memberPresence);
      const on = set.has(uid);
      dot.classList.toggle('online', on);
      dot.title = on ? 'Trực tuyến' : 'Ngoại tuyến';
    });
    document.querySelectorAll('[data-member-status]').forEach((lbl) => {
      const uid = Number(lbl.dataset.memberStatus);
      lbl.textContent = set.has(uid) ? 'Trực tuyến' : 'Ngoại tuyến';
    });
    const hdrDot = document.getElementById('dsc-header-presence');
    if (hdrDot) {
      const othersOnline = Array.from(set).some((id) => id !== userId);
      hdrDot.classList.toggle('online', othersOnline);
      if (hdrDot.parentElement?.lastChild) {
        hdrDot.parentElement.lastChild.textContent = othersOnline ? ' Trực tuyến' : ' Ngoại tuyến';
      }
    }
  }

  function closeEmojiPicker() {
    document.querySelectorAll('.dsc-emoji-picker').forEach((p) => p.remove());
  }

  async function toggleReaction(messageId, emoji) {
    closeEmojiPicker();
    const res = await apiJson('POST', '/modules/discuss/api/messages/' + String(messageId) + '/reactions', { emoji });
    if (!res.ok) {
      toast(res.data?.message || 'Không thể thả cảm xúc.', 'error');
      return;
    }
    if (res.data?.message) upsertMessageNode(res.data.message);
  }

  function openEmojiPicker(anchorBtn, messageId) {
    const existing = anchorBtn.parentElement?.querySelector('.dsc-emoji-picker');
    if (existing) { existing.remove(); return; }
    closeEmojiPicker();
    const picker = el('div', { className: 'dsc-emoji-picker', role: 'menu', 'aria-label': 'Chọn cảm xúc' },
      ALLOWED_REACTIONS.map((em) => el('button', {
        type: 'button',
        className: 'dsc-emoji-opt',
        text: em,
        onClick: (ev) => { ev.stopPropagation(); toggleReaction(messageId, em); },
      }))
    );
    anchorBtn.parentElement?.appendChild(picker);
  }

  async function togglePinMessage(messageId) {
    const res = await apiJson('POST', '/modules/discuss/api/messages/' + String(messageId) + '/pin', {});
    if (!res.ok) {
      toast(res.data?.message || 'Không thể ghim tin nhắn.', 'error');
      return;
    }
    if (res.data?.message) upsertMessageNode(res.data.message);
    toast(res.data.pinned ? 'Đã ghim tin nhắn.' : 'Đã bỏ ghim tin nhắn.', 'ok');
    loadPinnedMessages();
  }

  async function loadPinnedMessages() {
    const host = document.getElementById('dsc-pins-list');
    if (!host || !channelId) return;
    host.replaceChildren(el('div', { className: 'dsc-skeleton' }));
    const res = await apiJson('GET', '/modules/discuss/api/channels/' + String(channelId) + '/pins');
    if (!res.ok || !Array.isArray(res.data.pins)) {
      host.replaceChildren(el('p', { className: 'hint', text: 'Không tải được tin nhắn đã ghim.' }));
      return;
    }
    updatePinnedBadge(res.data.pins.length);
    if (res.data.pins.length === 0) {
      host.replaceChildren(el('p', { className: 'hint', text: 'Chưa có tin nhắn nào được ghim.' }));
      return;
    }
    host.replaceChildren(...res.data.pins.map((pm) =>
      el('div', { className: 'panel dsc-pin-card' }, [
        el('div', { className: 'spread' }, [
          el('b', { text: pm.author_name || 'Thành viên' }),
          el('time', { text: formatTime(pm.sent_at) }),
        ]),
        el('p', { className: 'text', text: pm.body || '' }),
        el('div', { className: 'row', style: 'margin-top:6px' }, [
          el('a', { className: 'quiet', href: '#m' + String(pm.id), text: 'Tới tin nhắn' }),
          pm.can_pin ? el('button', { type: 'button', className: 'quiet danger', text: 'Bỏ ghim', onClick: () => togglePinMessage(pm.id) }) : null,
        ]),
      ])
    ));
  }

  document.addEventListener('click', (ev) => {
    if (!ev.target.closest?.('.dsc-emoji-picker') && !ev.target.closest?.('[data-open-react]')) {
      closeEmojiPicker();
    }
  });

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
    }).catch(() => null);
    if (!res) {
      toast('Mất kết nối. Vui lòng thử tạo kênh lại.', 'error');
      return;
    }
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

  function selectReply(id, name) {
    const reply = document.getElementById('reply');
    const cancel = document.getElementById('cancel');
    if (!reply || !cancel) return;
    reply.value = id || '';
    cancel.hidden = !id;
    cancel.textContent = id ? 'Trả lời ' + name + ' ×' : '';
    if (id) document.getElementById('body')?.focus();
  }
  document.querySelectorAll('[data-reply]').forEach((button) => {
    button.addEventListener('click', () => selectReply(button.dataset.reply, button.dataset.name));
  });
  document.getElementById('cancel')?.addEventListener('click', () => selectReply(null));

  function buildMessageElement(m, inThread = false) {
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
      m.pinned && !m.retracted ? el('span', { className: 'tag dsc-pin-badge', text: '📌 Đã ghim' }) : null,
    ]);

    const content = el('div', { style: 'min-width:0;flex:1' }, [meta]);
    if (m.retracted) {
      content.appendChild(el('i', { className: 'hint', text: 'Tin nhắn đã được thu hồi' }));
      content.appendChild(el('div', { className: 'dsc-msg-actions' }, [
        el('button', { type: 'button', className: 'quiet', text: 'Lịch sử', onClick: () => openHistoryDrawer(m.id) }),
      ]));
    } else {
      if (m.forwarded_from) {
        content.appendChild(el('div', { className: 'hint dsc-forward-badge', text: '↷ Chuyển tiếp từ ' + (m.forwarded_from.author_name || 'Thành viên') }));
      }
      if (m.reply_preview) {
        content.appendChild(el('blockquote', { dataset: { parentId: m.reply_preview.id }, text: '↳ ' + (m.reply_preview.author_name ? m.reply_preview.author_name + ': ' : '') + (m.reply_preview.body || '') }));
      }
      const p = el('p', { className: 'text' });
      appendBodyWithMentions(p, m.body || '');
      content.appendChild(p);
      content.appendChild(renderAttachmentNodes(m.attachments));

      if (!inThread && Array.isArray(m.reactions) && m.reactions.length > 0) {
        content.appendChild(el('div', { className: 'dsc-reactions', dataset: { reactionsFor: String(m.id) } },
          m.reactions.map((rx) => el('button', {
            type: 'button',
            className: 'dsc-react-chip' + (rx.reacted_by_me ? ' mine' : ''),
            'aria-pressed': String(Boolean(rx.reacted_by_me)),
            onClick: () => toggleReaction(m.id, rx.emoji),
          }, [
            el('span', { text: rx.emoji }),
            el('span', { className: 'dsc-react-count', text: String(rx.count) }),
          ]))
        ));
      }

      const actions = el('div', { className: 'dsc-msg-actions' });
      if (!isArchived && !inThread && live) {
        actions.appendChild(el('button', {
          type: 'button', className: 'quiet', text: '☺+', title: 'Thả cảm xúc',
          onClick: (ev) => openEmojiPicker(ev.currentTarget, m.id),
        }));
      }
      if (!isArchived && !inThread && m.can_pin && live) {
        actions.appendChild(el('button', {
          type: 'button', className: 'quiet', text: m.pinned ? 'Bỏ ghim' : 'Ghim',
          onClick: () => togglePinMessage(m.id),
        }));
      }
      if (!isArchived && !inThread && live) {
        actions.appendChild(el('button', {
          type: 'button', className: 'quiet', text: 'Trả lời', onClick: () => selectReply(m.id, who),
        }));
      }
      if (!inThread) {
        actions.appendChild(el('button', {
          type: 'button', className: 'quiet', text: 'Chuyển tiếp', onClick: () => openForwardModal(m.id),
        }));
        actions.appendChild(el('button', {
          type: 'button',
          className: 'quiet',
          text: m.reply_count > 0 ? 'Luồng (' + m.reply_count + ')' : 'Mở luồng',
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
      id: (inThread ? 'thread-m' : 'm') + String(m.id),
      dataset: { messageId: String(m.id), editVersion: String(m.edit_version || 1) },
    }, [
      el('span', { className: 'avatar', text: who.slice(0, 1).toUpperCase() }),
      content,
    ]);
  }

  function upsertMessageNode(m, atTop = false) {
    if (!msgList || revoked || !m?.id || (m.channel_id && Number(m.channel_id) !== channelId)) return;
    const prev = knownMessages.get(m.id);
    if (prev?.retracted && !m.retracted) return;
    if (prev && prev.edit_version > m.edit_version) return;
    knownMessages.set(m.id, m);
    const empty = msgList.querySelector('.empty');
    if (empty) empty.remove();
    const existing = msgList.querySelector('[data-message-id="' + String(m.id) + '"]');
    if (existing && Number(existing.dataset.editVersion) > Number(m.edit_version)) return;
    const node = buildMessageElement(m);
    if (existing) {
      existing.replaceWith(node);
    } else if (atTop && msgList.firstChild) {
      msgList.insertBefore(node, msgList.firstChild);
    } else {
      const later = lastId > m.id
        ? Array.from(msgList.querySelectorAll('[data-message-id]')).find((other) => Number(other.dataset.messageId) > m.id)
        : null;
      msgList.insertBefore(node, later || null);
    }
    const mid = Number(m.id);
    if (mid > lastId) lastId = mid;
    if (oldestId === 0 || mid < oldestId) oldestId = mid;
  }

  msgList?.querySelectorAll('.msg').forEach((node) => {
    const text = node.querySelector('p.text');
    if (text?.textContent.includes('<@') && cfg.liveView) {
      const raw = text.textContent;
      text.replaceChildren();
      appendBodyWithMentions(text, raw);
    }
    const edit = node.querySelector('[data-edit-own]');
    const fallback = node.querySelector('[data-fallback-edit]');
    if (!edit || !fallback) return;
    edit.hidden = false;
    node.querySelector('[data-open-retract]').hidden = false;
    fallback.hidden = true;
    edit.addEventListener('click', () => openEditModal({
      id: Number(edit.dataset.editOwn), body: fallback.querySelector('textarea').value,
      edit_version: Number(node.dataset.editVersion),
    }));
  });

  // Upgrade initial SSR message buttons (edit / retract / history / thread / preview / react / pin)
  document.querySelectorAll('[data-open-react]').forEach((b) => {
    b.addEventListener('click', (ev) => openEmojiPicker(ev.currentTarget, Number(b.dataset.openReact)));
  });
  document.querySelectorAll('[data-react-msg]').forEach((b) => {
    b.addEventListener('click', () => toggleReaction(Number(b.dataset.reactMsg), b.dataset.reactEmoji));
  });
  document.querySelectorAll('[data-toggle-pin]').forEach((b) => {
    b.addEventListener('click', () => togglePinMessage(Number(b.dataset.togglePin)));
  });
  document.querySelectorAll('[data-open-thread]').forEach((b) => {
    b.addEventListener('click', () => openThread(Number(b.dataset.openThread)));
  });
  document.querySelectorAll('[data-forward-msg]').forEach((b) => {
    b.addEventListener('click', () => openForwardModal(Number(b.dataset.forwardMsg)));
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
  let threadRequest = 0;
  const analysisLink = document.getElementById('dsc-thread-analysis');
  async function openThread(parentId) {
    const requestId = ++threadRequest;
    if (activeThreadParentId !== parentId) {
      const input = document.getElementById('thread-reply-input');
      if (input) input.value = '';
    }
    activeThreadParentId = parentId;
    switchTab('thread');
    rightPanel?.classList.add('open');
    const host = document.getElementById('dsc-thread-body');
    const form = document.getElementById('form-thread-reply');
    if (!host) return;
    if (analysisLink) analysisLink.hidden = true;
    if (form) form.hidden = true;
    host.replaceChildren(el('div', { className: 'dsc-skeleton' }));
    const res = await apiJson('GET', '/modules/discuss/api/channels/' + String(channelId) + '/messages/' + String(parentId) + '/thread');
    if (requestId !== threadRequest || revoked) return;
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
      ...(res.data.replies || []).map((rep) => buildMessageElement(rep, true))
    );
    if (form) form.hidden = isArchived || res.data.parent.retracted;
    if (analysisLink && cfg.allowThreadAnalysis && !res.data.parent.retracted) {
      analysisLink.href = '/modules/discuss/ai/' + channelId + '?thread=' + parentId;
      analysisLink.hidden = false;
    }
  }

  document.getElementById('form-thread-reply')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    if (!activeThreadParentId || !channelId || form.dataset.busy || form.hidden) return;
    const parent = activeThreadParentId;
    const input = document.getElementById('thread-reply-input');
    const body = input?.value.trim() || '';
    if (!body) return;
    form.dataset.busy = '1';
    const res = await apiJson('POST', '/modules/discuss/api/channels/' + String(channelId) + '/messages', {
      body,
      reply_to_id: parent,
      client_req_id: uuid(),
    });
    delete form.dataset.busy;
    if (!res.ok) {
      toast(res.data.message || 'Không gửi được trả lời.', 'error');
      return;
    }
    if (live && res.data.message) upsertMessageNode(res.data.message);
    if (activeThreadParentId === parent) {
      if (input?.value.trim() === body) input.value = '';
      openThread(parent);
    }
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
    if (res.data.message) applyRevision(res.data.message);
    if (activeThreadParentId) openThread(activeThreadParentId);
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
    if (res.data.message) applyRevision(res.data.message);
    if (activeThreadParentId) openThread(activeThreadParentId);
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
    channelId,
    sendFn: async (item) => {
      const res = await apiJson('POST', '/modules/discuss/api/channels/' + String(item.channelId) + '/messages', {
        body: item.body,
        reply_to_id: item.replyToId,
        mention: item.mention,
        client_req_id: item.clientReqId,
      });
      if (res.ok && res.data.message) {
        if (live && Number(item.channelId) === channelId) {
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
    if (!outboxHost || revoked || !live) return;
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
          it.status !== 'sending' ? el('button', { type: 'button', className: 'quiet danger', text: 'Hủy', onClick: () => outbox?.cancel(it.clientReqId) }) : null,
        ]),
      ])
    ));
  }

  async function flushPending() {
    if (!outbox || !live || revoked || !navigator.onLine || isArchived) return;
    await outbox.flush(channelId).catch(() => toast('Không đọc được hàng đợi ngoại tuyến.', 'error'));
  }
  if (outbox && live) {
    outbox.purgeForeignUsers().then(() => outbox.list(channelId)).then((items) => {
      renderOutbox(items);
      if (items.length) flushPending();
    }).catch(() => {});
    window.setInterval(() => {
      if (!document.hidden && outboxHost?.childElementCount) flushPending();
    }, 30000);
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
  const composerBox = composerForm;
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

  function selectFiles(files) {
    if (files.length > cfg.maxFiles || files.some((f) => f.size > cfg.maxFileKb * 1024)) {
      toast('Vượt số lượng hoặc kích thước tệp cho phép. Hãy chọn lại.', 'error');
      return;
    }
    queuedFiles = files;
    renderFileChips();
  }
  fileInput?.addEventListener('change', () => {
    if (fileInput.files) {
      selectFiles(Array.from(fileInput.files));
      fileInput.value = '';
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
        selectFiles(queuedFiles.concat(files));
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
        const pText = target.querySelector('[data-fallback-edit] textarea')?.value || target.querySelector('p.text')?.textContent || '';
        e.preventDefault();
        openEditModal({
          id: mid,
          edit_version: Number(known?.edit_version || target.dataset.editVersion || 1),
          body: known ? known.body : pText,
        });
        return;
      }
    }
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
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
    if (!channelId || !textarea || isArchived || revoked || composerForm.dataset.busy) return;
    const rawBody = textarea.value.trim();
    if (!rawBody) return;

    const encodedBody = encodeMentionsInBody(rawBody, selectedMentions);
    const replyVal = document.getElementById('reply')?.value || '';
    const docCode = composerForm.querySelector('[name="document_code"]')?.value.trim() || '';
    const docVer = composerForm.querySelector('[name="document_version"]')?.value.trim() || '';
    const mentionSelect = composerForm.querySelector('[name="mention"]');
    const mention = Number(mentionSelect?.value || 0) || null;
    const files = queuedFiles.slice();
    const clientReqId = uuid();
    const submit = composerForm.querySelector('[type="submit"]');
    composerForm.dataset.busy = '1';
    submit.disabled = true;
    function finish() {
      delete composerForm.dataset.busy;
      submit.disabled = false;
      if (uploadBar) uploadBar.hidden = true;
    }
    function clearSent() {
      if (textarea.value.trim() === rawBody) {
        textarea.value = '';
        selectedMentions.clear();
        closeMentionPop();
      }
      const codeField = composerForm.querySelector('[name="document_code"]');
      const versionField = composerForm.querySelector('[name="document_version"]');
      if (codeField?.value.trim() === docCode && versionField?.value.trim() === docVer) {
        codeField.value = '';
        versionField.value = '';
      }
      if (Number(mentionSelect?.value) === mention) mentionSelect.value = '';
      if (document.getElementById('reply')?.value === replyVal) selectReply(null);
      queuedFiles = queuedFiles.filter((file) => !files.includes(file));
      renderFileChips();
    }
    async function saveOffline() {
      try {
        if (files.length || docCode || docVer || !outbox || !window.indexedDB) {
          toast('Chưa gửi được. Hãy giữ nguyên nội dung và thử lại khi có mạng. Tệp và liên kết tài liệu cần kết nối.', 'error');
          return;
        }
        await outbox.enqueue({ channelId, body: encodedBody, mention, replyToId: replyVal ? Number(replyVal) : null, clientReqId });
        clearSent();
        toast('Đã lưu tin nhắn vào hàng đợi trên thiết bị này.', 'info');
      } catch {
        toast('Không lưu được tin ngoại tuyến. Nội dung vẫn còn trong ô soạn.', 'error');
      } finally {
        finish();
      }
    }
    if (!navigator.onLine) {
      await saveOffline();
      return;
    }

    const fd = new FormData();
    fd.append('body', encodedBody);
    fd.append('client_req_id', clientReqId);
    if (mention) fd.append('mention', String(mention));
    if (replyVal) fd.append('reply_to_id', replyVal);
    if (docCode) fd.append('document_code', docCode);
    if (docVer) fd.append('document_version', docVer);
    files.forEach((f) => fd.append('attachments[]', f));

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

    xhr.timeout = 60000;
    xhr.onload = () => {
      finish();
      if (revoked) return;
      let data = {};
      try { data = JSON.parse(xhr.responseText || '{}'); } catch {}
      if (xhr.status >= 200 && xhr.status < 300 && data.message?.id) {
        clearSent();
        upsertMessageNode(data.message);
        scrollToBottom();
        transport?.notifyActivity();
      } else {
        toast(data.message || 'Gửi tin nhắn thất bại (' + xhr.status + ').', 'error');
      }
    };
    xhr.onerror = xhr.ontimeout = saveOffline;
    xhr.onabort = finish;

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

  const jump = document.getElementById('dsc-jump');
  jump?.addEventListener('click', () => {
    scrollToBottom();
    jump.hidden = true;
  });
  scrollBox?.addEventListener('scroll', () => {
    if (jump && isNearBottom()) jump.hidden = true;
  });

  function applyRevision(m) {
    const node = msgList?.querySelector('[data-message-id="' + m.id + '"]');
    if (node && Number(node.dataset.editVersion) > Number(m.edit_version)) return;
    if (node) upsertMessageNode(m);
    msgList?.querySelectorAll('[data-parent-id="' + m.id + '"]').forEach((quote) => {
      quote.textContent = '↳ ' + (m.retracted ? 'Tin đã thu hồi' : String(m.body || '').slice(0, 160));
    });
    if (m.retracted && Number(document.getElementById('reply')?.value) === m.id) selectReply(null);
    if (m.retracted && Number(document.getElementById('edit-msg-id')?.value) === m.id) {
      closeModal('modal-edit');
      document.getElementById('edit-msg-body').value = '';
    }
  }

  let transport = null;
  if (channelId > 0 && msgList && live) {
    transport = createAdaptiveTransport({
      channelId,
      driver: cfg.realtimeDriver || 'polling',
      echo: window.Echo || null,
      initialAfterId: lastId,
      initialVersion: rowVersion,
      initialRevision: Number(cfg.revisionCursor || 0),
      minIntervalMs: Number(cfg.pollMinMs || 2500),
      maxIntervalMs: Number(cfg.pollMaxMs || 15000),
      onStatus: setConnStatus,
      onRevoked: () => {
        revoked = true;
        knownMessages.clear();
        cfgEl.remove();
        closeAllOverlays();
        document.querySelectorAll('.dsc-backdrop, .dsc-drawer-backdrop').forEach((node) => node.remove());
        document.querySelector('.dsc-shell')?.replaceChildren(el('main', { className: 'empty', role: 'alert' }, [
          el('h2', { text: 'Bạn không còn quyền truy cập kênh này' }),
          el('a', { href: '/modules/discuss', text: 'Về danh sách kênh' }),
        ]));
      },
      onSync: (data) => {
        const shouldScroll = isNearBottom();
        const incoming = Array.isArray(data.messages) ? data.messages : [];
        const changes = Array.isArray(data.updated_messages) ? data.updated_messages : [];
        const { added, updated } = mergeMessages(knownMessages, incoming);
        added.forEach((m) => upsertMessageNode(m));
        updated.forEach(applyRevision);
        changes.forEach(applyRevision);
        const threadOpen = activeThreadParentId && document.querySelector('[data-tab-body="thread"].on');
        if (threadOpen && [...incoming, ...changes].some((m) => m.id === activeThreadParentId || m.reply_to_id === activeThreadParentId)) {
          openThread(activeThreadParentId);
        }
        if (added.length && !shouldScroll && jump) jump.hidden = false;
        if (typingEl) {
          const typers = Array.isArray(data.typing_users) ? data.typing_users : [];
          typingEl.textContent = typers.length > 0
            ? typers.map((t) => t.name).join(', ') + ' đang nhập tin nhắn…'
            : '';
        }
        const badge = document.getElementById('sidebar-unread-total');
        if (badge && typeof data.unread_total === 'number') {
          badge.textContent = String(data.unread_total);
          badge.hidden = data.unread_total === 0;
        }
        if (Array.isArray(data.online_user_ids)) updatePresenceUI(data.online_user_ids);
        if (data.channel && typeof data.channel.pinned_count === 'number') {
          updatePinnedBadge(data.channel.pinned_count);
        }
        if (data.channel && data.channel.row_version !== rowVersion) {
          const notice = document.getElementById('dsc-channel-change');
          if (notice) notice.hidden = false;
          isArchived = Boolean(data.channel.archived);
          if (composerForm) composerForm.hidden = isArchived;
          if (isArchived) document.getElementById('form-thread-reply')?.setAttribute('hidden', '');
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
    // Preserve the opt-in default and remember the choice for this account and unit.
    const preference = 'discuss:auto:' + userId + ':' + unitKey;
    if (autoBox) {
      try { autoBox.checked = localStorage.getItem(preference) === '1'; } catch {}
    }
    if (document.hidden) transport.setHidden(true);
    if (autoBox?.checked) transport.start();
    else transport.pause();
    if (!navigator.onLine) transport.setOffline(true);
    autoBox?.addEventListener('change', () => {
      try { localStorage.setItem(preference, autoBox.checked ? '1' : '0'); } catch {}
      if (autoBox.checked) {
        transport.start();
        if (pollStatus) pollStatus.textContent = 'Đang bật tự làm mới.';
      } else {
        transport.pause();
        if (pollStatus) pollStatus.textContent = 'Đã tắt tự làm mới.';
      }
    });

    window.addEventListener('online', () => {
      transport.setOffline(false);
      setConnStatus('connected');
      flushPending();
      toast('Đã có mạng trở lại — đang đồng bộ tin nhắn.', 'ok');
    });
    window.addEventListener('offline', () => {
      transport.setOffline(true);
      toast('Bạn đang ngoại tuyến.', 'error');
    });
    document.addEventListener('visibilitychange', () => {
      transport.setHidden(document.hidden);
      if (!document.hidden) flushPending();
    });
  }

  // Forward message, soft delete/restore channel, and offline reply suggestions
  function openForwardModal(messageId) {
    const inp = document.getElementById('forward-msg-id');
    if (inp) inp.value = String(messageId);
    const note = document.getElementById('forward-msg-note');
    if (note) note.value = '';
    openModal('modal-forward');
  }

  document.getElementById('form-forward-msg')?.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const messageId = Number(document.getElementById('forward-msg-id')?.value || 0);
    const targetId = Number(document.getElementById('forward-target-channel')?.value || 0);
    const note = document.getElementById('forward-msg-note')?.value || '';
    const includeAtt = Boolean(document.getElementById('forward-include-att')?.checked);
    if (!messageId || !targetId) return;
    try {
      const res = await apiJson('POST', '/modules/discuss/api/messages/' + messageId + '/forward', {
        target_channel_id: targetId, note, include_attachments: includeAtt,
      });
      closeModal('modal-forward');
      toast('Đã chuyển tiếp tin nhắn.', 'ok');
      if (res?.message && targetId === channelId) upsertMessageNode(res.message);
    } catch (err) {
      toast(err.message || 'Không chuyển tiếp được tin nhắn.', 'error');
    }
  });

  document.getElementById('btn-open-delete-channel')?.addEventListener('click', () => openModal('modal-delete-channel'));
  document.getElementById('form-delete-channel')?.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    if (!channelId) return;
    const reason = document.getElementById('delete-channel-reason')?.value || '';
    const confirmed = Boolean(document.getElementById('delete-channel-confirm')?.checked);
    try {
      await apiJson('DELETE', '/modules/discuss/api/channels/' + channelId, {
        row_version: rowVersion, confirmed, reason,
      });
      toast('Đã xóa mềm kênh.', 'ok');
      location.href = '/modules/discuss';
    } catch (err) {
      toast(err.message || 'Không xóa được kênh.', 'error');
    }
  });

  document.getElementById('btn-open-deleted-channels')?.addEventListener('click', async () => {
    const box = document.getElementById('deleted-channels-list');
    if (!box) return;
    box.replaceChildren(el('p', { className: 'hint', text: 'Đang tải…' }));
    openModal('modal-deleted-channels');
    try {
      const data = await apiJson('GET', '/modules/discuss/api/channels/deleted');
      const items = Array.isArray(data?.channels) ? data.channels : [];
      if (!items.length) {
        box.replaceChildren(el('p', { className: 'hint', text: 'Bạn chưa có kênh nào đã xóa mềm.' }));
        return;
      }
      box.replaceChildren(...items.map((c) => el('div', { className: 'panel spread', style: 'margin:0' }, [
        el('div', {}, [
          el('b', { text: '# ' + c.name }),
          el('div', { className: 'hint', text: c.delete_reason || 'Không có lý do' }),
        ]),
        el('button', {
          type: 'button',
          className: 'primary',
          text: 'Khôi phục',
          onClick: async () => {
            try {
              await apiJson('POST', '/modules/discuss/api/channels/' + c.id + '/restore');
              toast('Đã khôi phục kênh.', 'ok');
              location.href = '/modules/discuss?channel=' + c.id;
            } catch (err) {
              toast(err.message || 'Không khôi phục được kênh.', 'error');
            }
          },
        }),
      ])));
    } catch (err) {
      box.replaceChildren(el('p', { className: 'danger', text: err.message || 'Lỗi tải danh sách kênh đã xóa.' }));
    }
  });

  document.getElementById('btn-load-reply-suggestions')?.addEventListener('click', async () => {
    const box = document.getElementById('dsc-reply-suggestions');
    const ta = document.getElementById('body');
    if (!box || !ta || !channelId) return;
    try {
      const data = await apiJson('GET', '/modules/discuss/api/channels/' + channelId + '/reply-suggestions');
      const list = Array.isArray(data?.suggestions) ? data.suggestions : [];
      if (!list.length) {
        box.hidden = true;
        return;
      }
      box.replaceChildren(...list.map((txt) => el('button', {
        type: 'button',
        className: 'dsc-reply-chip',
        text: txt,
        onClick: () => {
          ta.value = txt;
          ta.focus();
          box.hidden = true;
        },
      })));
      box.hidden = false;
    } catch (err) {
      toast(err.message || 'Không tải được gợi ý trả lời.', 'error');
    }
  });

  // Highlight deep-linked message (?around=ID or #mID)
  const anchor = /^#m([1-9][0-9]*)$/.exec(location.hash);
  const targetId = cfg.aroundId || (anchor && Number(anchor[1]));
  if (targetId) {
    const target = document.getElementById('m' + String(targetId));
    if (!target && !cfg.aroundId && channelId && live) {
      location.replace('?channel=' + channelId + '&around=' + targetId + '#m' + targetId);
    }
    if (target) {
      target.classList.add('highlighted');
      target.scrollIntoView({ block: 'center' });
    }
  } else {
    scrollToBottom();
  }
}
