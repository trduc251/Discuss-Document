import test from 'node:test';
import assert from 'node:assert/strict';
import {
  encodeMentionsInBody,
  filterMentionCandidates,
  findActiveMentionQuery,
  splitMentionSegments,
} from '../../Modules/Discuss/Resources/assets/js/discuss-mentions.js';

test('findActiveMentionQuery detects @query at start and mid-sentence', () => {
  assert.deepEqual(findActiveMentionQuery('@minh', 5), { query: 'minh', start: 0, end: 5 });
  assert.deepEqual(findActiveMentionQuery('Xin chào @nguy', 14), { query: 'nguy', start: 9, end: 14 });
  assert.equal(findActiveMentionQuery('user@example.com', 16), null);
});

test('filterMentionCandidates matches Vietnamese names without diacritics', () => {
  const members = [
    { user_id: 1, name: 'Nguyễn Văn Đức', email: 'duc@test' },
    { user_id: 2, name: 'Trần Thị Hoa', email: 'hoa@test' },
    { user_id: 3, name: 'Tôi', email: 'me@test' },
  ];
  const res = filterMentionCandidates(members, 'nguyen duc', 3);
  assert.equal(res.length, 1);
  assert.equal(res[0].user_id, 1);
  assert.equal(filterMentionCandidates(members, '', 3).length, 2);
});

test('encodeMentionsInBody and splitMentionSegments handle multiple mentions safely', () => {
  const map = new Map([
    [10, 'Nguyễn Văn A'],
    [20, 'Trần B'],
  ]);
  const encoded = encodeMentionsInBody('Nhờ @Nguyễn Văn A và @Trần B xem giúp', map);
  assert.equal(encoded, 'Nhờ <@10> và <@20> xem giúp');

  const segs = splitMentionSegments(encoded, { 10: 'Nguyễn Văn A', 20: 'Trần B' });
  assert.deepEqual(segs, [
    { type: 'text', text: 'Nhờ ' },
    { type: 'mention', userId: 10, text: '@Nguyễn Văn A' },
    { type: 'text', text: ' và ' },
    { type: 'mention', userId: 20, text: '@Trần B' },
    { type: 'text', text: ' xem giúp' },
  ]);
});
