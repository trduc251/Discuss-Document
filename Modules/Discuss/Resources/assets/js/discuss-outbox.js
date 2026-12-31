/**
 * Offline Message Queue (Outbox) partitioned by {userId, unitKey}.
 * Text-only messages are persisted in IndexedDB; attachments require connectivity.
 * States: pending -> sending -> sent | failed.
 */

export const OUTBOX_DB_NAME = 'erp-discuss-outbox';
export const OUTBOX_STORE = 'messages';

export function createMemoryStore() {
  const rows = new Map();
  return {
    async getAll() {
      return Array.from(rows.values()).map((r) => ({ ...r }));
    },
    async put(item) {
      rows.set(item.clientReqId, { ...item });
    },
    async delete(clientReqId) {
      rows.delete(clientReqId);
    },
  };
}

export function createIndexedDbStore() {
  let dbPromise = null;

  function openDb() {
    if (dbPromise) return dbPromise;
    dbPromise = new Promise((resolve, reject) => {
      const req = indexedDB.open(OUTBOX_DB_NAME, 1);
      req.onupgradeneeded = () => {
        const db = req.result;
        if (!db.objectStoreNames.contains(OUTBOX_STORE)) {
          db.createObjectStore(OUTBOX_STORE, { keyPath: 'clientReqId' });
        }
      };
      req.onsuccess = () => resolve(req.result);
      req.onerror = () => reject(req.error);
    });
    return dbPromise;
  }

  async function withStore(mode, fn) {
    const db = await openDb();
    return new Promise((resolve, reject) => {
      const tx = db.transaction(OUTBOX_STORE, mode);
      const store = tx.objectStore(OUTBOX_STORE);
      const req = fn(store);
      tx.oncomplete = () => resolve(req.result);
      tx.onabort = () => reject(tx.error || new Error('Không lưu được dữ liệu ngoại tuyến.'));
      tx.onerror = () => reject(tx.error);
    });
  }

  return {
    getAll: () => withStore('readonly', (s) => s.getAll()),
    put: (item) => withStore('readwrite', (s) => s.put(item)),
    delete: (key) => withStore('readwrite', (s) => s.delete(key)),
  };
}

export function createOutbox(options) {
  const {
    userId,
    unitKey = 'default',
    store = typeof indexedDB !== 'undefined' ? createIndexedDbStore() : createMemoryStore(),
    sendFn,
    onChange = () => {},
  } = options;

  const ownerKey = String(userId) + ':' + String(unitKey || 'default');
  let flushing = false;
  let closed = false;
  const inFlight = new Set();
  const leaseMs = 60000;
  const emit = async () => onChange(await list(options.channelId ?? null));

  async function list(channelId = null) {
    const all = await store.getAll();
    return all
      .filter((item) => item && item.ownerKey === ownerKey && (channelId === null || Number(item.channelId) === Number(channelId)))
      .sort((a, b) => Number(a.createdAt || 0) - Number(b.createdAt || 0));
  }

  async function purgeForeignUsers() {
    const all = await store.getAll();
    let purged = 0;
    for (const item of all) {
      if (item && item.ownerKey !== ownerKey) {
        await store.delete(item.clientReqId);
        purged += 1;
      }
    }
    return purged;
  }

  async function clearForLogout() {
    closed = true;
    const all = await list();
    for (const item of all) {
      if (item && item.clientReqId) {
        await store.delete(item.clientReqId);
      }
    }
    await emit();
  }

  async function enqueue({ channelId, body, replyToId = null, mention = null, clientReqId }) {
    if (closed) throw new Error('Đã đăng xuất.');
    const item = {
      clientReqId,
      ownerKey,
      userId: Number(userId),
      unitKey: String(unitKey || 'default'),
      channelId: Number(channelId),
      body: String(body),
      mention: mention ? Number(mention) : null,
      replyToId: replyToId ? Number(replyToId) : null,
      status: 'pending',
      error: null,
      attempts: 0,
      createdAt: Date.now(),
    };
    await store.put(item);
    await emit();
    return item;
  }

  async function sendOne(clientReqId) {
    if (closed || inFlight.has(clientReqId)) return null;
    inFlight.add(clientReqId);
    try {
      const item = (await list()).find((row) => row.clientReqId === clientReqId);
      if (!item || closed || item.status === 'sent') return null;
      if (item.status === 'sending' && Date.now() - (item.startedAt || 0) < leaseMs) return item;

      item.status = 'sending';
      item.startedAt = Date.now();
      item.attempts = Number(item.attempts || 0) + 1;
      item.error = null;
      await store.put(item);
      await emit();

      let result;
      try {
        if (closed) return null;
        result = await sendFn(item);
      } catch {
        result = { ok: false, status: 0 };
      }
      // Never recreate a cancelled row or restore text after logout.
      if (closed || !(await list()).some((row) => row.clientReqId === clientReqId)) return null;
      if (result?.ok) {
        item.status = 'sent';
        await store.delete(clientReqId);
        await emit();
        return { ...item, serverMessage: result.message || null };
      }
      const status = Number(result?.status || 0);
      const permanent = status >= 400 && status < 500 && ![408, 429].includes(status);
      item.status = permanent ? 'failed' : 'pending';
      item.error = result?.error || (permanent ? 'Không thể gửi tin nhắn (' + status + ').' : 'Mất kết nối, sẽ tự gửi lại.');
      await store.put(item);
      await emit();
      return item;
    } finally {
      inFlight.delete(clientReqId);
    }
  }

  async function flush(channelId = null) {
    if (flushing) return [];
    flushing = true;
    const results = [];
    try {
      const pending = (await list(channelId)).filter((i) => i.status === 'pending'
        || (i.status === 'sending' && Date.now() - (i.startedAt || 0) >= leaseMs));
      for (const item of pending) {
        const result = await sendOne(item.clientReqId);
        results.push(result);
        if (result?.status === 'pending' || result?.status === 'sending') break;
      }
      return results;
    } finally {
      flushing = false;
    }
  }

  async function retry(clientReqId) {
    return sendOne(clientReqId);
  }

  async function cancel(clientReqId) {
    const all = await store.getAll();
    const item = all.find((r) => r && r.clientReqId === clientReqId && r.ownerKey === ownerKey);
    if (!item || inFlight.has(clientReqId)) return false;
    await store.delete(clientReqId);
    await emit();
    return true;
  }

  async function countUnsent() {
    return (await list()).filter((i) => i.status !== 'sent').length;
  }

  return {
    list,
    enqueue,
    sendOne,
    flush,
    retry,
    cancel,
    purgeForeignUsers,
    clearForLogout,
    countUnsent,
  };
}
