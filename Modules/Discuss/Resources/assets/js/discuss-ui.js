/**
 * Safe DOM helpers, toast notifications, modal/drawer controls, and theme switcher.
 * Strictly avoids HTML-string injection sinks (uses DOM APIs & textContent only).
 */

export function el(tag, attrs = {}, children = []) {
  const node = document.createElement(tag);
  for (const [key, val] of Object.entries(attrs || {})) {
    if (val === undefined || val === null || val === false) continue;
    if (key === 'className') {
      node.className = String(val);
    } else if (key === 'text') {
      node.textContent = String(val);
    } else if (key.startsWith('on') && typeof val === 'function') {
      node.addEventListener(key.slice(2).toLowerCase(), val);
    } else if (key === 'dataset' && typeof val === 'object') {
      for (const [dk, dv] of Object.entries(val)) {
        if (dv !== undefined && dv !== null) node.dataset[dk] = String(dv);
      }
    } else if (val === true) {
      node.setAttribute(key, '');
    } else {
      node.setAttribute(key, String(val));
    }
  }
  const list = Array.isArray(children) ? children : [children];
  for (const child of list) {
    if (child === null || child === undefined || child === false) continue;
    if (typeof child === 'string' || typeof child === 'number') {
      node.appendChild(document.createTextNode(String(child)));
    } else {
      node.appendChild(child);
    }
  }
  return node;
}

export function toast(message, kind = 'info', durationMs = 3600) {
  let host = document.querySelector('#dsc-toasts');
  if (!host) {
    host = el('div', { id: 'dsc-toasts', className: 'dsc-toasts', 'aria-live': 'polite' });
    document.body.appendChild(host);
  }
  const item = el('div', { className: 'dsc-toast ' + kind, role: 'status', text: message });
  host.appendChild(item);
  setTimeout(() => {
    item.remove();
  }, durationMs);
}

export function formatBytes(bytes) {
  const n = Number(bytes || 0);
  if (n <= 0) return '';
  if (n < 1024) return n + ' B';
  if (n < 1024 * 1024) return (n / 1024).toFixed(1) + ' KB';
  return (n / (1024 * 1024)).toFixed(1) + ' MB';
}

export function formatTime(iso) {
  if (!iso) return '';
  try {
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return String(iso);
    const pad = (x) => String(x).padStart(2, '0');
    return pad(d.getHours()) + ':' + pad(d.getMinutes()) + ' · ' + pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear();
  } catch (_err) {
    return String(iso);
  }
}

export function initTheme(toggleBtn) {
  const storageKey = 'erp-discuss-theme';
  const saved = (() => {
    try {
      return localStorage.getItem(storageKey);
    } catch (_err) {
      return null;
    }
  })();
  const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  const initial = saved || (prefersDark ? 'dark' : 'light');
  document.documentElement.dataset.theme = initial;
  if (toggleBtn) {
    const updateLabel = () => {
      toggleBtn.textContent = document.documentElement.dataset.theme === 'dark' ? '☀ Sáng' : '☾ Tối';
    };
    updateLabel();
    toggleBtn.addEventListener('click', () => {
      const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
      document.documentElement.dataset.theme = next;
      try {
        localStorage.setItem(storageKey, next);
      } catch (_err) {}
      updateLabel();
    });
  }
}

export function openModal(id) {
  const m = document.getElementById(id);
  if (m) m.hidden = false;
}

export function closeModal(id) {
  const m = document.getElementById(id);
  if (m) m.hidden = true;
}

export function closeAllOverlays() {
  document.querySelectorAll('.dsc-backdrop, .dsc-drawer-backdrop').forEach((n) => {
    n.hidden = true;
  });
}
