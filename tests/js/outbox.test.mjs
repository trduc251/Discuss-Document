import test from 'node:test';
import assert from 'node:assert/strict';
import { createMemoryStore, createOutbox } from '../../Modules/Discuss/Resources/assets/js/discuss-outbox.js';

test('outbox transitions pending -> sending -> sent and preserves clientReqId on retry', async () => {
  const store = createMemoryStore();
  const seenIds = [];
  let attempt = 0;

  const outbox = createOutbox({
    userId: 1,
    unitKey: 'HQ',
    store,
    sendFn: async (item) => {
      seenIds.push(item.clientReqId);
      attempt += 1;
      if (attempt === 1) {
        return { ok: false, status: 0, error: 'Network down' };
      }
      return { ok: true, status: 201, message: { id: 99, client_req_id: item.clientReqId } };
    },
  });

  await outbox.enqueue({ channelId: 5, body: 'Hello offline', clientReqId: 'uuid-abc-123' });
  const first = await outbox.flush();
  assert.equal(first[0].status, 'pending');
  assert.equal(await outbox.countUnsent(), 1);

  const second = await outbox.flush();
  assert.equal(second[0].status, 'sent');
  assert.equal(await outbox.countUnsent(), 0);
  assert.deepEqual(seenIds, ['uuid-abc-123', 'uuid-abc-123']);
});

test('outbox marks permanent 403/409 as failed and supports cancel', async () => {
  const store = createMemoryStore();
  const outbox = createOutbox({
    userId: 2,
    unitKey: 'HQ',
    store,
    sendFn: async () => ({ ok: false, status: 403, error: 'Forbidden' }),
  });

  await outbox.enqueue({ channelId: 5, body: 'Blocked', clientReqId: 'uuid-403' });
  const res = await outbox.sendOne('uuid-403');
  assert.equal(res.status, 'failed');
  assert.equal(res.error, 'Forbidden');

  const cancelled = await outbox.cancel('uuid-403');
  assert.equal(cancelled, true);
  assert.equal(await outbox.countUnsent(), 0);
});

test('outbox partitions by userId+unitKey and clears safely on logout', async () => {
  const store = createMemoryStore();
  const boxA = createOutbox({ userId: 1, unitKey: 'U1', store, sendFn: async () => ({ ok: true }) });
  const boxB = createOutbox({ userId: 2, unitKey: 'U1', store, sendFn: async () => ({ ok: true }) });
  const boxAUnit2 = createOutbox({ userId: 1, unitKey: 'U2', store, sendFn: async () => ({ ok: true }) });

  await boxA.enqueue({ channelId: 1, body: 'User 1 U1', clientReqId: 'id-1' });
  await boxB.enqueue({ channelId: 1, body: 'User 2 U1', clientReqId: 'id-2' });
  await boxAUnit2.enqueue({ channelId: 1, body: 'User 1 U2', clientReqId: 'id-3' });

  assert.equal((await boxA.list()).length, 1);
  assert.equal((await boxB.list()).length, 1);
  assert.equal((await boxAUnit2.list()).length, 1);

  const purged = await boxA.purgeForeignUsers();
  assert.equal(purged, 2);
  assert.equal((await boxB.list()).length, 0);

  await boxA.clearForLogout();
  assert.equal((await boxA.list()).length, 0);
});
