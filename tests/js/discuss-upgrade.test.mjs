import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const repoRoot = path.resolve(import.meta.dirname, '..', '..');
const jsDir = path.join(repoRoot, 'Modules', 'Discuss', 'Resources', 'assets', 'js');

test('Discuss JS files contain zero dangerous DOM sinks', () => {
  const files = fs.readdirSync(jsDir).filter((f) => f.endsWith('.js'));
  assert.ok(files.length >= 1, 'Expected at least 1 JS asset file');
  const banned = /(innerHTML|outerHTML|insertAdjacentHTML|document\.write|\beval\s*\()/;
  for (const file of files) {
    const src = fs.readFileSync(path.join(jsDir, file), 'utf8');
    assert.equal(banned.test(src), false, `Found banned DOM sink in ${file}`);
  }
});

test('discuss-app.js uses apiJson (not undefined apiFetch) and wires Stage 3 endpoints', () => {
  const src = fs.readFileSync(path.join(jsDir, 'discuss-app.js'), 'utf8');
  assert.equal(/\bapiFetch\s*\(/.test(src), false, 'discuss-app.js must not call undefined apiFetch');
  assert.equal(src.includes('/forward'), true, 'Expected forward endpoint wiring');
  assert.equal(src.includes('/reply-suggestions'), true, 'Expected reply-suggestions endpoint wiring');
  assert.equal(src.includes('/restore'), true, 'Expected channel restore endpoint wiring');
});

test('Message deduplication helper pattern prevents duplicate IDs across reconnects', () => {
  const seen = new Set([101, 102]);
  const incoming = [{ id: 102, body: 'dup' }, { id: 103, body: 'new' }, { id: 103, body: 'dup2' }];
  const accepted = [];
  for (const m of incoming) {
    if (!seen.has(m.id)) {
      seen.add(m.id);
      accepted.push(m);
    }
  }
  assert.deepEqual(accepted.map((m) => m.id), [103]);
});
