/**
 * @Mention utilities: diacritic-insensitive matching, token parsing, and safe segment splitting.
 */

export function stripDiacritics(input) {
  return String(input || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
    .toLowerCase();
}

export function findActiveMentionQuery(text, cursorPos) {
  const before = String(text || '').slice(0, Math.max(0, cursorPos));
  const match = before.match(/(?:^|\s)@([^\s@]{0,40})$/);
  if (!match) return null;
  const query = match[1];
  const start = before.length - query.length - 1;
  return { query, start, end: cursorPos };
}

export function filterMentionCandidates(members, query, excludeUserId = null) {
  const tokens = stripDiacritics(query).trim().split(/\s+/).filter(Boolean);
  return (Array.isArray(members) ? members : []).filter((m) => {
    if (!m || (excludeUserId !== null && Number(m.user_id) === Number(excludeUserId))) {
      return false;
    }
    if (tokens.length === 0) return true;
    const hay = stripDiacritics(m.name) + ' ' + stripDiacritics(m.email);
    return tokens.every((tok) => hay.includes(tok));
  }).slice(0, 8);
}

/**
 * Replaces @Name occurrences for selected users with canonical <@userId> tokens.
 */
export function encodeMentionsInBody(body, selectedMap) {
  let result = String(body || '');
  const entries = Array.from(selectedMap instanceof Map ? selectedMap.entries() : Object.entries(selectedMap || {}))
    .map(([id, name]) => ({ id: Number(id), name: String(name || '') }))
    .filter((e) => e.id > 0 && e.name.length > 0)
    .sort((a, b) => b.name.length - a.name.length);

  for (const entry of entries) {
    const token = '@' + entry.name;
    const replacement = '<@' + String(entry.id) + '>';
    result = result.split(token).join(replacement);
  }
  return result;
}

/**
 * Splits a message body into plain-text and mention segments for XSS-safe DOM rendering.
 */
export function splitMentionSegments(body, memberNameMap) {
  const text = String(body || '');
  const regex = /<@(\d+)>/g;
  const segments = [];
  let lastIndex = 0;
  let match;

  while ((match = regex.exec(text)) !== null) {
    if (match.index > lastIndex) {
      segments.push({ type: 'text', text: text.slice(lastIndex, match.index) });
    }
    const uid = Number(match[1]);
    const label = memberNameMap && (memberNameMap[uid] || memberNameMap[String(uid)])
      ? '@' + String(memberNameMap[uid] || memberNameMap[String(uid)])
      : '@#' + String(uid);
    segments.push({ type: 'mention', userId: uid, text: label });
    lastIndex = regex.lastIndex;
  }

  if (lastIndex < text.length) {
    segments.push({ type: 'text', text: text.slice(lastIndex) });
  }
  return segments;
}
