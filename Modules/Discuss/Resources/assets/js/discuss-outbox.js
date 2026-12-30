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
      req.onsuccess = () => resolve(req.result);
      req.onerror = () => reject(req.error);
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
    const all = await store.getAll();
    for (const item of all) {
      if (item && item.clientReqId) {
        await store.delete(item.clientReqId);
      }
    }
    onChange(await list());
  }

  async function enqueue({ channelId, body, replyToId = null, clientReqId }) {
    const item = {
      clientReqId,
      ownerKey,
      userId: Number(userId),
      unitKey: String(unitKey || 'default'),
      channelId: Number(channelId),
      body: String(body),
      replyToId: replyToId ? Number(replyToId) : null,
      status: 'pending',
      error: null,
      attempts: 0,
      createdAt: Date.now(),
    };
    await store.put(item);
    onChange(await list(item.channelId));
    return item;
  }

  async function sendOne(clientReqId) {
    const all = await store.getAll();
    const item = all.find((r) => r && r.clientReqId === clientReqId && r.ownerKey === ownerKey);
    if (!item || item.status === 'sending' || item.status === 'sent') return item || null;

    item.status = 'sending';
    item.attempts = Number(item.attempts || 0) + 1;
    item.error = null;
    await store.put(item);
    onChange(await list(item.channelId));

    try {
      const result = await sendFn(item);
      if (result && result.ok) {
        item.status = 'sent';
        item.error = null;
        await store.delete(item.clientReqId);
        onChange(await list(item.channelId));
        return { ...item, serverMessage: result.message || null };
      }

      const status = result ? Number(result.status || 0) : 0;
      const permanent = [403, 404, 409, 422].includes(status);
      item.status = permanent ? 'failed' : 'pending';
      item.error = (result && result.error) || (permanent ? 'Không thể gửi tin nhắn (' + status + ').' : 'Mất kết nối, sẽ tự gửi lại.');
      await store.put(item);
      onChange(await list(item.channelId));
      return item;
    } catch (_err) {
      item.status = 'pending';
      item.error = 'Mất kết nối, đang chờ gửi lại.';
      await store.put(item);
      onChange(await list(item.channelId));
      return item;
    }
  }

  async function flush() {
    if (flushing) return [];
    flushing = true;
    const results = [];
    try {
      const pending = (await list()).filter((i) => i.status === 'pending');
      for (const item of pending) {
        results.push(await sendOne(item.clientReqId));
      }
      return results;
    } finally {
      flushing = false;
    }
  }

  async function retry(clientReqId) {
    const all = await store.getAll();
    const item = all.find((r) => r && r.clientReqId === clientReqId && r.ownerKey === ownerKey);
    if (!item) return null;
    item.status = 'pending';
    item.error = null;
    await store.put(item);
    return sendOne(clientReqId);
  }

  async function cancel(clientReqId) {
    const all = await store.getAll();
    const item = all.find((r) => r && r.clientReqId === clientReqId && r.ownerKey === ownerKey);
    if (!item) return false;
    await store.delete(clientReqId);
    onChange(await list(item.channelId));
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
