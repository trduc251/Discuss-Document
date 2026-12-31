import test from 'node:test';
import assert from 'node:assert/strict';
import { createAdaptiveTransport } from '../../Modules/Discuss/Resources/assets/js/discuss-transport.js';
import { createMemoryStore, createOutbox } from '../../Modules/Discuss/Resources/assets/js/discuss-outbox.js';

const response = (data) => ({ ok: true, status: 200, json: async () => data });

test('manual refresh remains usable while automatic polling stays off', async () => {
  const urls = [];
  const transport = createAdaptiveTransport({
    channelId: 3, initialRevision: 0,
    fetchFn: async (url) => {
      urls.push(url);
      return response({ revision_cursor: 21, messages: [{ id: 8 }] });
    },
  });
  transport.pause();
  transport.setOffline(true);
  transport.setOffline(false);
  transport.notifyActivity();
  assert.equal(urls.length, 0);
  await transport.syncOnce();
  await transport.syncOnce();
  assert.match(urls[0], /revision_cursor=0/);
  assert.match(urls[1], /revision_cursor=21/);
  assert.match(urls[1], /after_id=8/);
  assert.equal(transport.getState().paused, true);
  transport.stop();
});

test('a failed render never consumes either cursor', async () => {
  const transport = createAdaptiveTransport({
    channelId: 3, initialRevision: 8, initialAfterId: 20,
    fetchFn: async () => response({ revision_cursor: 12, messages: [{ id: 40 }] }),
    onSync: () => { throw new Error('render failed'); },
  });
  transport.pause();
  await transport.syncOnce();
  assert.equal(transport.getState().revisionCursor, 8);
  assert.equal(transport.getState().afterId, 20);
  transport.stop();
});

test('stop discards a late response and session expiry blocks restart', async () => {
  let release;
  let renders = 0;
  const transport = createAdaptiveTransport({
    channelId: 3, fetchFn: () => new Promise((resolve) => { release = resolve; }),
    onSync: () => { renders++; },
  });
  const pending = transport.syncOnce();
  transport.stop();
  release(response({ messages: [{ id: 8 }] }));
  await pending;
  assert.equal(renders, 0);
  let attempts = 0;
  const expired = createAdaptiveTransport({
    channelId: 3, fetchFn: async () => { attempts++; return { ok: false, status: 401 }; },
  });
  await expired.syncOnce();
  expired.start();
  await expired.syncOnce();
  assert.equal(attempts, 1);
});

test('pending replies keep recipient and request ID and are flushed per channel', async () => {
  const sent = [];
  const box = createOutbox({ userId: 1, channelId: 4, store: createMemoryStore(),
    sendFn: async (item) => { sent.push(item); return { ok: true }; },
    onChange: (items) => assert.ok(items.every((item) => item.channelId === 4)),
  });
  await box.enqueue({ channelId: 4, body: 'A', clientReqId: 'abc', mention: 6, replyToId: 3 });
  await box.enqueue({ channelId: 8, body: 'B', clientReqId: 'def' });
  await box.flush(4);
  assert.deepEqual(sent.map((item) => [item.clientReqId, item.mention, item.replyToId]), [['abc', 6, 3]]);
  assert.equal((await box.list(8)).length, 1);
});

test('an interrupted sending lease is recovered with the same UUID', async () => {
  const store = createMemoryStore();
  const box = createOutbox({ userId: 1, store, sendFn: async () => ({ ok: true }) });
  const item = await box.enqueue({ channelId: 4, body: 'A', clientReqId: 'abc' });
  await store.put({ ...item, status: 'sending', startedAt: Date.now() });
  assert.equal((await box.flush()).length, 0);
  await store.put({ ...item, status: 'sending', startedAt: Date.now() - 70000 });
  assert.equal((await box.flush())[0].clientReqId, 'abc');
  assert.equal(await box.countUnsent(), 0);
});

test('overlapping send/retry and logout cannot duplicate or restore a private draft', async () => {
  let release, begin, calls = 0;
  const started = new Promise((resolve) => { begin = resolve; });
  const box = createOutbox({ userId: 1, store: createMemoryStore(), sendFn: () => {
    calls++;
    return new Promise((resolve) => { release = resolve; begin(); });
  } });
  await box.enqueue({ channelId: 4, body: 'text', clientReqId: 'abc' });
  const first = box.sendOne('abc');
  await started;
  await box.retry('abc');
  await box.clearForLogout();
  release({ ok: false, status: 503 });
  await first;
  assert.equal(calls, 1);
  assert.equal(await box.countUnsent(), 0);
});

test('network failure pauses the queue before subsequent messages', async () => {
  const box = createOutbox({ userId: 1, store: createMemoryStore(), sendFn: async () => ({ ok: false, status: 429 }) });
  for (const id of ['a', 'b']) await box.enqueue({ channelId: 1, body: id, clientReqId: id });
  assert.equal((await box.flush()).length, 1);
  assert.deepEqual((await box.list()).map((m) => m.attempts), [1, 0]);
});
