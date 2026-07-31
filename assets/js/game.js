(function () {
  const app = document.getElementById('game-app');
  if (!app) return;

  const state = {
    round: Number(app.dataset.round || 1),
    charWeight: Number(app.dataset.charWeight || 1),
    msgWeight: Number(app.dataset.msgWeight || 10),
    score: {
      round_chars: 0,
      round_messages: 0,
      round_score: 0,
      total_chars: 0,
      total_messages: 0,
      total_score: 0,
      rounds_completed: 0,
    },
    completed: false,
    sending: false,
    totalRounds: 5,
    unlocked: 1,
    progress: [],
    course2Notification: false,
    shareUrl: app.dataset.shareUrl || new URL('./', window.location.href).href,
    quota: {
      limit: 0,
      used: 0,
      remaining: 0,
      reset_at: 0,
    },
  };
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

  const els = {
    roundBadge: document.getElementById('round-badge'),
    roundTitle: document.getElementById('round-title'),
    challenge: document.getElementById('round-challenge'),
    conditions: document.getElementById('round-conditions'),
    chatLog: document.getElementById('chat-log'),
    input: document.getElementById('prompt-input'),
    sendBtn: document.getElementById('send-btn'),
    validator: document.getElementById('validator'),
    validatorCheck: document.getElementById('validator-check'),
    validatorText: document.getElementById('validator-text'),
    validatorTip: document.getElementById('validator-tip'),
    charLive: document.getElementById('char-live'),
    pendingScore: document.getElementById('pending-score'),
    scoreRound: document.getElementById('score-round'),
    scoreRoundMeta: document.getElementById('score-round-meta'),
    scoreTotal: document.getElementById('score-total'),
    scoreTotalMeta: document.getElementById('score-total-meta'),
    scoreShareBtn: document.getElementById('score-share-btn'),
    roundPills: document.getElementById('round-pills'),
    restartBtn: document.getElementById('restart-btn'),
    aiStatus: document.getElementById('ai-status'),
    winModal: document.getElementById('win-modal'),
    winCard: document.getElementById('win-card'),
    winTitle: document.getElementById('win-title'),
    winChars: document.getElementById('win-chars'),
    winMsgs: document.getElementById('win-msgs'),
    winHole: document.getElementById('win-hole'),
    winTotal: document.getElementById('win-total'),
    winTotalLabel: document.getElementById('win-total-label'),
    winNext: document.getElementById('win-next'),
    winShare: document.getElementById('win-share'),
    winLeaderboard: document.getElementById('win-leaderboard'),
    winRestart: document.getElementById('win-restart'),
    winClose: document.getElementById('win-close'),
    completionSecondary: document.getElementById('completion-secondary'),
    pixelConfetti: document.getElementById('pixel-confetti'),
    courseNotify: document.getElementById('course-notify'),
    notifyCourseBtn: document.getElementById('notify-course-btn'),
    notifyCourseStatus: document.getElementById('notify-course-status'),
    shareModal: document.getElementById('share-modal'),
    shareChars: document.getElementById('share-chars'),
    shareMessages: document.getElementById('share-messages'),
    shareScore: document.getElementById('share-score'),
    sharePost: document.getElementById('share-post'),
    shareNative: document.getElementById('share-native'),
    shareWhatsApp: document.getElementById('share-whatsapp'),
    shareX: document.getElementById('share-x'),
    shareCopy: document.getElementById('share-copy'),
    shareStatus: document.getElementById('share-status'),
  };

  // ── Client-side input checkers (mirror PHP; server re-checks) ───

  function validateInput(text) {
    const trimmed = text.trim();
    if (!trimmed) {
      return { ok: false, message: 'Message cannot be empty.', idle: true };
    }

    switch (state.round) {
      case 1:
        if (/\bhello\b/i.test(trimmed)) {
          return { ok: false, message: 'The word "hello" is not allowed.' };
        }
        if (/\bworld\b/i.test(trimmed)) {
          return { ok: false, message: 'The word "world" is not allowed.' };
        }
        return { ok: true, message: 'Allowed' };

      case 2:
        if (/[A-Za-z0-9]/.test(trimmed)) {
          return { ok: false, message: 'No letters or numbers allowed — emoji only.' };
        }
        // Ban punctuation / symbols (mirrors PHP [[:punct:]]; allow whitespace + emoji)
        if (/[\x21-\x2F\x3A-\x40\x5B-\x60\x7B-\x7E]/.test(trimmed) || /[“”‘’…—–•·¡¿€£¥©®™]/.test(trimmed)) {
          return { ok: false, message: 'No special characters allowed — emoji only.' };
        }
        if (trimmed.replace(/\s+/g, '') === '') {
          return { ok: false, message: 'Send at least one emoji.' };
        }
        return { ok: true, message: 'Allowed' };

      case 3:
        if (/\d/.test(trimmed)) {
          return { ok: false, message: 'No numbers allowed in your message.' };
        }
        return { ok: true, message: 'Allowed' };

      case 4:
        if (/\byou['’]?re\b/i.test(trimmed)) {
          return { ok: false, message: '"You\'re" is not allowed.' };
        }
        if (/\byou\b/i.test(trimmed)) {
          return { ok: false, message: '"You" is not allowed.' };
        }
        if (/\bare\b/i.test(trimmed)) {
          return { ok: false, message: '"Are" is not allowed.' };
        }
        if (/\babsolutely\b/i.test(trimmed)) {
          return { ok: false, message: '"Absolutely" is not allowed.' };
        }
        if (/\bright\b/i.test(trimmed)) {
          return { ok: false, message: '"Right" is not allowed.' };
        }
        return { ok: true, message: 'Allowed' };

      case 5:
        return { ok: true, message: 'No restrictions — fire away.' };

      default:
        return { ok: false, message: 'Unknown round.' };
    }
  }

  // ── UI helpers ──────────────────────────────────────────────────

  function bump(el) {
    el.classList.remove('is-bump');
    void el.offsetWidth;
    el.classList.add('is-bump');
  }

  function renderScores(previewPendingChars = 0) {
    const pendingMsgs = previewPendingChars > 0 && !state.completed ? 1 : 0;
    const previewRound = (state.score.round_chars + previewPendingChars) * state.charWeight
      + (state.score.round_messages + pendingMsgs) * state.msgWeight;
    const otherTotal = state.score.total_score - state.score.round_score;
    const previewTotal = otherTotal + previewRound;

    els.scoreRound.textContent = String(previewRound);
    els.scoreTotal.textContent = String(previewTotal);
    els.scoreRoundMeta.textContent = `${state.score.round_chars + previewPendingChars} chars · ${state.score.round_messages + pendingMsgs} msgs`;
    els.scoreTotalMeta.textContent = `${state.score.rounds_completed} / ${state.totalRounds} rounds`;
    els.charLive.textContent = `${previewPendingChars} chars`;
    const delta = previewRound - state.score.round_score;
    els.pendingScore.textContent = previewPendingChars
      ? `pending +${delta}`
      : `committed ${state.score.round_score}`;
    els.scoreShareBtn.hidden = !courseIsComplete();
  }

  function courseIsComplete() {
    return state.round === state.totalRounds
      && state.score.rounds_completed >= state.totalRounds;
  }

  function quotaIsExhausted() {
    return state.quota.limit > 0
      && state.quota.remaining <= 0
      && (!state.quota.reset_at || Date.now() / 1000 < state.quota.reset_at);
  }

  function setValidator(result) {
    els.validator.classList.remove('is-ok', 'is-bad', 'is-idle');
    if (result.idle) {
      els.validator.classList.add('is-idle');
      els.validatorCheck.textContent = '●';
      els.validatorText.textContent = 'Type a prompt…';
      els.validatorTip.textContent = '';
      els.sendBtn.disabled = true;
      return;
    }
    if (result.ok) {
      els.validator.classList.add('is-ok');
      els.validatorCheck.textContent = '✓';
      els.validatorText.textContent = 'Allowed';
      els.validatorTip.textContent = result.message || 'Looks good — hit send.';
      els.sendBtn.disabled = state.completed
        || state.sending
        || quotaIsExhausted();
    } else {
      els.validator.classList.add('is-bad');
      els.validatorCheck.textContent = '✗';
      els.validatorText.textContent = 'Not allowed';
      els.validatorTip.textContent = result.message;
      els.sendBtn.disabled = true;
    }
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  /** Render **bold** / *bold* markdown as <strong>, without showing asterisks. */
  function formatMessageHtml(text) {
    let html = escapeHtml(text);
    // Double-asterisk first (standard markdown), then single
    html = html.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
    html = html.replace(/\*(.+?)\*/g, '<strong>$1</strong>');
    return html;
  }

  function appendMessage({ role, content, preset, pass }) {
    const div = document.createElement('div');
    // Round 5 auto-prompt is a real user message (not a system prompt)
    div.className = `msg ${role}${preset ? ' auto-sent' : ''}${pass ? ' pass-flash' : ''}`;
    const who = document.createElement('span');
    who.className = 'who';
    if (preset) {
      who.textContent = 'you · auto-sent';
    } else {
      who.textContent = role === 'user' ? 'you' : 'gpt-5.4-mini';
    }
    const body = document.createElement('div');
    body.className = 'msg-body';
    if (role === 'assistant') {
      body.innerHTML = formatMessageHtml(content);
    } else {
      body.textContent = content;
    }
    div.appendChild(who);
    div.appendChild(body);
    els.chatLog.appendChild(div);
    els.chatLog.scrollTop = els.chatLog.scrollHeight;
    return div;
  }

  function showValidating(msgEl) {
    hideValidating();
    const badge = document.createElement('div');
    badge.className = 'validating-badge animate__animated animate__fadeIn';
    badge.id = 'validating-badge';
    badge.innerHTML = '<span class="validating-spinner" aria-hidden="true"></span><span>Validating…</span>';
    msgEl.appendChild(badge);
    els.chatLog.scrollTop = els.chatLog.scrollHeight;
  }

  function hideValidating() {
    const el = document.getElementById('validating-badge');
    if (el) el.remove();
  }

  function clearConfetti() {
    els.pixelConfetti.replaceChildren();
  }

  function celebrateCourse() {
    clearConfetti();
    const colors = ['#c3e88d', '#82aaff', '#89ddff', '#ffcb6b', '#ff5370', '#f78c6c'];
    for (let i = 0; i < 72; i++) {
      const pixel = document.createElement('i');
      pixel.style.setProperty('--x', `${Math.random() * 100}vw`);
      pixel.style.setProperty('--drift', `${Math.round((Math.random() - 0.5) * 240)}px`);
      pixel.style.setProperty('--delay', `${Math.random() * 0.8}s`);
      pixel.style.setProperty('--duration', `${2.4 + Math.random() * 1.8}s`);
      pixel.style.setProperty('--color', colors[i % colors.length]);
      pixel.style.setProperty('--size', `${6 + Math.floor(Math.random() * 3) * 3}px`);
      pixel.style.setProperty('--turns', String(2 + Math.floor(Math.random() * 5)));
      els.pixelConfetti.appendChild(pixel);
    }
    window.setTimeout(clearConfetti, 5200);
  }

  function hideWin() {
    els.winModal.hidden = true;
    clearConfetti();
  }

  function shareText() {
    return `I completed Prompt Golf in ${state.score.total_messages} messages and `
      + `${state.score.total_chars} characters for a total score of ${state.score.total_score}. `
      + 'Beat my score on Prompt Golf! ⛳';
  }

  function sharePost() {
    return `${shareText()}\n${state.shareUrl}`;
  }

  function populateShare() {
    const text = shareText();
    const post = sharePost();
    els.shareChars.textContent = String(state.score.total_chars);
    els.shareMessages.textContent = String(state.score.total_messages);
    els.shareScore.textContent = String(state.score.total_score);
    els.sharePost.value = post;
    els.shareWhatsApp.href = `https://wa.me/?text=${encodeURIComponent(post)}`;
    els.shareX.href = `https://twitter.com/intent/tweet?text=${encodeURIComponent(text)}&url=${encodeURIComponent(state.shareUrl)}`;
    els.shareStatus.textContent = '';
  }

  function openShare() {
    if (!courseIsComplete()) return;
    hideWin();
    populateShare();
    els.shareModal.hidden = false;
    els.shareNative.focus();
  }

  function hideShare() {
    els.shareModal.hidden = true;
    els.shareStatus.textContent = '';
  }

  async function copySharePost() {
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(sharePost());
      } else {
        els.sharePost.focus();
        els.sharePost.select();
        document.execCommand('copy');
        window.getSelection()?.removeAllRanges();
      }
      els.shareStatus.textContent = 'Post copied to clipboard.';
    } catch (_) {
      els.shareStatus.textContent = 'Could not copy automatically. Select the post and copy it.';
      els.sharePost.focus();
      els.sharePost.select();
    }
  }

  function showTyping() {
    const el = document.createElement('div');
    el.className = 'typing';
    el.id = 'typing-indicator';
    el.innerHTML = '<i></i><i></i><i></i>';
    els.chatLog.appendChild(el);
    els.chatLog.scrollTop = els.chatLog.scrollHeight;
  }

  function hideTyping() {
    const el = document.getElementById('typing-indicator');
    if (el) el.remove();
  }

  function renderPills() {
    els.roundPills.innerHTML = '';
    for (let i = 1; i <= state.totalRounds; i++) {
      const a = document.createElement('a');
      a.className = 'round-pill';
      a.textContent = String(i);
      const prog = state.progress.find((p) => p.round === i);
      if (prog && prog.completed) a.classList.add('is-done');
      if (i === state.round) a.classList.add('is-current');
      if (i > state.unlocked) a.classList.add('is-locked');
      else a.href = `game.php?round=${i}`;
      els.roundPills.appendChild(a);
    }
  }

  function applyState(json) {
    state.round = json.round.number;
    state.completed = json.round.completed;
    state.score = { ...state.score, ...json.score };
    state.charWeight = json.score.char_weight;
    state.msgWeight = json.score.message_weight;
    state.totalRounds = json.total_rounds;
    state.unlocked = json.unlocked;
    state.progress = json.progress || [];
    state.course2Notification = !!json.course_2_notification;
    state.quota = { ...state.quota, ...(json.quota || {}) };

    els.roundBadge.textContent = `ROUND ${json.round.number} / ${json.total_rounds}`;
    els.roundTitle.textContent = json.round.title;
    els.challenge.textContent = json.round.challenge;
    els.conditions.innerHTML = '';
    (json.round.conditions || []).forEach((c) => {
      const li = document.createElement('li');
      li.textContent = c;
      els.conditions.appendChild(li);
    });

    els.chatLog.innerHTML = '';
    (json.messages || []).forEach((m) => appendMessage(m));

    renderPills();
    renderScores(0);
    setValidator({ ok: false, message: '', idle: true });

    els.input.disabled = state.completed;
    els.sendBtn.disabled = true;
    if (state.completed) {
      els.aiStatus.textContent = 'cleared';
      els.validatorText.textContent = 'Round completed';
    } else {
      els.aiStatus.textContent = 'ready';
    }
  }

  function renderCourseNotification() {
    els.notifyCourseBtn.disabled = state.course2Notification;
    els.notifyCourseBtn.textContent = state.course2Notification
      ? 'Course 2 notification saved ✓'
      : 'Notify me when Course 2 is available';
    els.notifyCourseStatus.textContent = state.course2Notification
      ? 'We’ll email you when Course 2 launches.'
      : '';
  }

  function showWin(json) {
    const next = json.next_round;
    const finished = !!json.finished;
    const chars = json.score.round_chars ?? 0;
    const msgs = json.score.round_messages ?? 0;
    const charW = json.score.char_weight ?? state.charWeight;
    const msgW = json.score.message_weight ?? state.msgWeight;
    const hole = json.score.round_score ?? 0;
    const total = json.score.total_score ?? 0;

    els.winTitle.textContent = finished
      ? 'Course 1 Complete'
      : `ROUND ${state.round} CLEARED`;
    els.winCard.classList.toggle('is-course-complete', finished);
    els.winChars.textContent = String(chars);
    els.winMsgs.textContent = String(msgs);
    els.winHole.textContent = `${hole} (${chars}×${charW} + ${msgs}×${msgW})`;
    els.winTotal.textContent = String(total);
    els.winTotalLabel.textContent = finished ? 'Final score' : 'Total Score';
    els.winLeaderboard.textContent = finished ? 'Go to leaderboard' : 'Leaderboard';
    els.winLeaderboard.classList.toggle('btn-primary', finished);
    els.winLeaderboard.classList.toggle('btn-ghost', !finished);
    els.winNext.hidden = finished;
    els.winNext.textContent = 'Next Round →';
    els.winShare.hidden = !finished;
    els.completionSecondary.hidden = !finished;
    els.courseNotify.hidden = !finished;
    renderCourseNotification();
    els.winNext.onclick = () => {
      window.location.href = `game.php?round=${next}`;
    };
    els.winModal.hidden = false;
    if (finished) celebrateCourse();
  }

  function scheduleWin(json, msgEl) {
    showValidating(msgEl);
    els.aiStatus.textContent = 'validating…';
    setTimeout(() => {
      hideValidating();
      els.aiStatus.textContent = 'cleared';
      showWin(json);
    }, 2000);
  }

  // ── Events ──────────────────────────────────────────────────────

  let debounceTimer = null;

  function onInput() {
    const text = els.input.value;
    const pending = text.trim().length;
    const result = validateInput(text);
    setValidator(result);
    renderScores(pending);
    bump(els.scoreRound);

    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(async () => {
      if (!text.trim() || state.completed) return;
      try {
        const res = await fetch('api/validate-input.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrfToken,
          },
          body: JSON.stringify({ round: state.round, text }),
        });
        const json = await res.json();
        if (!json.ok) return;
        // Prefer server truth
        setValidator({
          ok: json.allowed,
          message: json.message,
          idle: false,
        });
        if (json.score) {
          state.score.round_chars = json.score.round_chars;
          state.score.round_messages = json.score.round_messages;
          state.score.round_score = json.score.committed_round;
          state.score.total_score = json.score.committed_total;
          renderScores(json.score.pending_chars);
        }
      } catch (_) {
        /* keep client validation */
      }
    }, 220);
  }

  async function send() {
    if (state.sending || state.completed) return;
    if (quotaIsExhausted()) {
      els.aiStatus.textContent = 'daily limit reached';
      return;
    }
    const text = els.input.value;
    const result = validateInput(text);
    if (!result.ok) {
      setValidator(result);
      return;
    }

    state.sending = true;
    els.sendBtn.disabled = true;
    els.aiStatus.textContent = 'thinking…';
    const pendingUserMessage = appendMessage({ role: 'user', content: text.trim() });
    els.input.value = '';
    renderScores(0);
    showTyping();

    try {
      const res = await fetch('api/chat.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify({ round: state.round, text: text.trim() }),
      });
      const json = await res.json();
      hideTyping();
      if (json.quota) {
        state.quota = { ...state.quota, ...json.quota };
      }

      if (!json.ok) {
        if (json.code === 'quota_exceeded' || json.code === 'rate_limited') {
          pendingUserMessage.remove();
          els.input.value = text;
        }
        els.aiStatus.textContent = 'error';
        appendMessage({
          role: 'assistant',
          content: json.error || 'Request failed.',
        });
        if (json.score) {
          state.score = { ...state.score, ...json.score };
          renderScores(0);
        }
        return;
      }

      state.score = { ...state.score, ...json.score };
      bump(els.scoreRound);
      bump(els.scoreTotal);
      renderScores(0);

      const aiMsg = appendMessage({
        role: 'assistant',
        content: json.reply,
        pass: json.passed,
      });

      if (json.passed) {
        state.completed = true;
        state.score.rounds_completed = json.score.rounds_completed;
        els.input.disabled = true;
        const prog = state.progress.find((p) => p.round === state.round);
        if (prog) prog.completed = true;
        state.unlocked = Math.min(state.round + 1, state.totalRounds);
        renderPills();
        scheduleWin(json, aiMsg);
      } else {
        els.aiStatus.textContent = 'no clear — try again';
        const tip = json.check && json.check.message ? json.check.message : 'Output checker failed.';
        setValidator({ ok: false, message: tip, idle: false });
        els.validatorText.textContent = 'Not cleared';
      }
    } catch (err) {
      hideTyping();
      els.aiStatus.textContent = 'error';
      appendMessage({
        role: 'assistant',
        content: err.message || 'Network error',
      });
    } finally {
      state.sending = false;
      if (!state.completed) {
        onInput();
      }
    }
  }

  els.input.addEventListener('input', onInput);
  els.input.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      if (!els.sendBtn.disabled) send();
    }
  });
  els.sendBtn.addEventListener('click', send);
  els.scoreShareBtn.addEventListener('click', openShare);
  els.winShare.addEventListener('click', openShare);
  els.shareCopy.addEventListener('click', copySharePost);
  els.shareNative.addEventListener('click', async () => {
    if (!navigator.share) {
      await copySharePost();
      return;
    }
    try {
      await navigator.share({
        title: 'Prompt Golf score',
        text: shareText(),
        url: state.shareUrl,
      });
      els.shareStatus.textContent = 'Score shared.';
    } catch (err) {
      if (err.name !== 'AbortError') {
        els.shareStatus.textContent = 'Sharing failed. Copy the post instead.';
      }
    }
  });

  els.notifyCourseBtn.addEventListener('click', async () => {
    if (state.course2Notification) return;

    els.notifyCourseBtn.disabled = true;
    els.notifyCourseBtn.textContent = 'Saving…';
    els.notifyCourseStatus.textContent = '';
    try {
      const res = await fetch('api/course-notification.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify({ course: 2 }),
      });
      const json = await res.json();
      if (!json.ok) throw new Error(json.error || 'Could not save your preference.');
      state.course2Notification = true;
      renderCourseNotification();
    } catch (err) {
      els.notifyCourseBtn.disabled = false;
      els.notifyCourseBtn.textContent = 'Notify me when Course 2 is available';
      els.notifyCourseStatus.textContent = err.message || 'Could not save your preference.';
    }
  });

  async function restartCourse(button) {
    if (state.sending) return;
    const confirmed = window.confirm(
      'This will erase your current score and start-over from Round 1'
    );
    if (!confirmed) return;

    button.disabled = true;
    const originalLabel = button.textContent;
    button.textContent = 'Restarting…';
    try {
      const res = await fetch('api/restart.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify({ confirm: 'restart' }),
      });
      const json = await res.json();
      if (!json.ok) throw new Error(json.error || 'Could not restart the game.');
      window.location.href = json.redirect || 'game.php?round=1';
    } catch (err) {
      window.alert(err.message || 'Could not restart the game.');
      button.disabled = false;
      button.textContent = originalLabel;
    }
  }

  els.restartBtn.addEventListener('click', () => restartCourse(els.restartBtn));
  els.winRestart.addEventListener('click', () => restartCourse(els.winRestart));

  els.winModal.addEventListener('click', (e) => {
    if (e.target && e.target.hasAttribute('data-close-modal')) {
      hideWin();
    }
  });
  els.shareModal.addEventListener('click', (e) => {
    if (e.target && e.target.hasAttribute('data-close-share')) {
      hideShare();
    }
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      if (!els.shareModal.hidden) {
        hideShare();
      } else if (!els.winModal.hidden) {
        hideWin();
      }
    }
  });

  // ── Boot ────────────────────────────────────────────────────────

  async function boot() {
    els.aiStatus.textContent = 'loading…';
    try {
      const res = await fetch(`api/state.php?round=${state.round}`);
      const json = await res.json();
      if (!json.ok) throw new Error(json.error || 'Failed to load');
      applyState(json);
      els.input.focus();
    } catch (err) {
      els.aiStatus.textContent = 'error';
      appendMessage({
        role: 'assistant',
        content: err.message || 'Could not load round state.',
      });
    }
  }

  boot();
})();
