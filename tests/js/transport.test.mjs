import test from 'node:test';
import assert from 'node:assert/strict';
import { createAdaptiveTransport, mergeMessages } from '../../Modules/Discuss/Resources/assets/js/discuss-transport.js';

test('mergeMessages deduplicates by id and applies newer edit_version', () => {
  const map = new Map();
  const r1 = mergeMessages(map, [
    { id: 1, body: 'hi', edit_version: 1, status: 'sent' },
    { id: 1, body: 'hi', edit_version: 1, status: 'sent' },
    { id: 2, body: 'yo', edit_version: 1, status: 'sent' },
  ]);
  assert.equal(r1.added.length, 2);
  assert.equal(r1.updated.length, 0);

  const r2 = mergeMessages(map, [
    { id: 1, body: 'hi edited', edit_version: 2, status: 'edited' },
    { id: 2, body: 'yo', edit_version: 1, status: 'sent' },
  ]);
  assert.equal(r2.added.length, 0);
  assert.equal(r2.updated.length, 1);
  assert.equal(map.get(1).body, 'hi edited');
});

test('transport stops immediately and calls onRevoked on 404/403', async () => {
  let revokedCode = null;
  let syncCalls = 0;
  const transport = createAdaptiveTransport({
    channelId: 9,
    fetchFn: async () => {
      syncCalls += 1;
      return { ok: false, status: 404, json: async () => ({}) };
    },
    onRevoked: (code) => {
      revokedCode = code;
    },
  });

  await transport.syncOnce();
  assert.equal(revokedCode, 404);
  assert.equal(transport.getState().stopped, true);
  await transport.syncOnce();
  assert.equal(syncCalls, 1);
});

test('transport advances cursor and slows polling when idle', async () => {
  const responses = [
    { ok: true, status: 200, json: async () => ({ messages: [{ id: 10, body: 'a', edit_version: 1 }], updated_messages: [], channel: { row_version: 2 }, server_time: '2026-12-30T10:00:00Z' }) },
    { ok: true, status: 200, json: async () => ({ messages: [], updated_messages: [], channel: { row_version: 2 }, server_time: '2026-12-30T10:00:05Z' }) },
  ];
  const transport = createAdaptiveTransport({
    channelId: 1,
    minIntervalMs: 2000,
    maxIntervalMs: 10000,
    fetchFn: async () => responses.shift(),
  });
  await transport.syncOnce();
  assert.equal(transport.getState().afterId, 10);
  assert.equal(transport.getState().intervalMs, 2000);
  await transport.syncOnce();
  assert.equal(transport.getState().intervalMs, 3000);
  transport.stop();
});
