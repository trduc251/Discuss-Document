/**
 * Adaptive real-time transport for Discuss (Polling default + Reverb/Echo adapter).
 * Signal-then-fetch: even with Reverb, message content is always fetched via ACL-checked HTTP sync.
 */

export function mergeMessages(existingMap, incomingList) {
  const added = [];
  const updated = [];
  if (!Array.isArray(incomingList)) return { added, updated };
  for (const msg of incomingList) {
    if (!msg || typeof msg.id !== 'number') continue;
    const prev = existingMap.get(msg.id);
    if (!prev) {
      existingMap.set(msg.id, msg);
      added.push(msg);
    } else if ((msg.edit_version || 1) >= (prev.edit_version || 1)) {
      if (msg.edit_version !== prev.edit_version || msg.status !== prev.status || msg.body !== prev.body) {
        existingMap.set(msg.id, msg);
        updated.push(msg);
      }
    }
  }
  return { added, updated };
}

export function createAdaptiveTransport(options) {
  const {
    channelId,
    fetchFn = (url, init) => fetch(url, init),
    driver = 'polling',
    echo = null,
    minIntervalMs = 2000,
    maxIntervalMs = 15000,
    backoffMaxMs = 30000,
    onSync = () => {},
    onRevoked = () => {},
    onStatus = () => {},
  } = options;

  let afterId = Number(options.initialAfterId || 0);
  let sinceVersion = Number(options.initialVersion || 0);
  let revisionCursor = options.initialRevision ?? null;
  let paused = false;
  let sinceTime = options.initialSince || null;
  let intervalMs = minIntervalMs;
  let errorCount = 0;
  let timer = null;
  let stopped = false;
  let busy = false;
  let isHidden = false;
  let isOffline = false;
  let echoChannel = null;

  function scheduleNext(delayMs) {
    if (stopped || paused || isHidden || isOffline) return;
    clearTimer();
    timer = setTimeout(() => {
      syncOnce();
    }, delayMs);
  }

  function clearTimer() {
    if (timer !== null) {
      clearTimeout(timer);
      timer = null;
    }
  }

  async function syncOnce() {
    if (stopped || busy || !channelId) return null;
    busy = true;
    try {
      const qs = new URLSearchParams({
        channel: String(channelId),
        after_id: String(afterId),
        since_version: String(sinceVersion),
      });
      if (revisionCursor !== null) qs.set('revision_cursor', String(revisionCursor));
      else if (sinceTime) qs.set('since', String(sinceTime));

      const res = await fetchFn('/modules/discuss/api/channels/' + String(channelId) + '/sync?' + qs.toString(), {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store',
      });

      if (stopped) return null;
      if ([401, 403, 404, 419].includes(res.status)) {
        stop();
        onStatus('revoked');
        onRevoked(res.status);
        return null;
      }
      if (!res.ok) {
        errorCount += 1;
        const backoff = Math.min(backoffMaxMs, minIntervalMs * Math.pow(2, errorCount));
        onStatus('reconnecting');
        scheduleNext(backoff);
        return null;
      }

      const data = await res.json();
      if (stopped) return null;
      // Advance cursors only after the view successfully applied this batch.
      onSync(data);
      if (Number.isSafeInteger(data.revision_cursor)) revisionCursor = data.revision_cursor;
      errorCount = 0;
      const newMessages = Array.isArray(data.messages) ? data.messages : [];
      const updatedMessages = Array.isArray(data.updated_messages) ? data.updated_messages : [];
      let hadActivity = newMessages.length > 0 || updatedMessages.length > 0;

      for (const m of newMessages) {
        const mid = Number(m.id);
        if (Number.isInteger(mid) && mid > afterId) afterId = mid;
      }
      if (data.channel && typeof data.channel.row_version === 'number') {
        if (data.channel.row_version !== sinceVersion) {
          sinceVersion = data.channel.row_version;
          hadActivity = true;
        }
      }
      if (data.server_time) {
        sinceTime = data.server_time;
      }

      intervalMs = hadActivity ? minIntervalMs : Math.min(maxIntervalMs, Math.round(intervalMs * 1.5));
      onStatus('connected');
      scheduleNext(data.has_more ? 50 : (driver === 'reverb' && echoChannel ? maxIntervalMs : intervalMs));
      return data;
    } catch (_err) {
      if (stopped) return null;
      errorCount += 1;
      const backoff = Math.min(backoffMaxMs, minIntervalMs * Math.pow(2, errorCount));
      onStatus('reconnecting');
      scheduleNext(backoff);
      return null;
    } finally {
      busy = false;
    }
  }

  function start() {
    if (stopped) return;
    paused = false;
    if (!echoChannel && driver === 'reverb' && echo && typeof echo.private === 'function') {
      try {
        echoChannel = echo.private('discuss.channel.' + String(channelId));
        echoChannel.listen('.message.created', () => syncOnce());
        echoChannel.listen('.message.updated', () => syncOnce());
        echoChannel.listen('.channel.updated', () => syncOnce());
        echoChannel.listen('.membership.changed', () => syncOnce());
      } catch (_err) {
        echoChannel = null;
      }
    }
    scheduleNext(minIntervalMs);
  }

  function pause() {
    paused = true;
    clearTimer();
    if (echoChannel && echo && typeof echo.leave === 'function') {
      try {
        echo.leave('discuss.channel.' + String(channelId));
      } catch (_err) {}
      echoChannel = null;
    }
  }

  function stop() {
    stopped = true;
    pause();
  }

  function notifyActivity() {
    intervalMs = minIntervalMs;
    if (!stopped && !isHidden && !isOffline) {
      scheduleNext(minIntervalMs);
    }
  }

  function setHidden(hidden) {
    isHidden = Boolean(hidden);
    if (isHidden) {
      clearTimer();
    } else if (!stopped && !paused && !isOffline) {
      intervalMs = minIntervalMs;
      syncOnce();
    }
  }

  function setOffline(offline) {
    isOffline = Boolean(offline);
    if (isOffline) {
      clearTimer();
      onStatus('offline');
    } else if (!stopped && !paused && !isHidden) {
      intervalMs = minIntervalMs;
      errorCount = 0;
      syncOnce();
    }
  }

  return {
    start,
    pause,
    stop,
    syncOnce,
    notifyActivity,
    setHidden,
    setOffline,
    getState: () => ({ afterId, sinceVersion, sinceTime, revisionCursor, paused, intervalMs, errorCount, stopped, isHidden, isOffline }),
  };
}
