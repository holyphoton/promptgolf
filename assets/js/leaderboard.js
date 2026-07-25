(function () {
  const body = document.getElementById('leader-body');
  const status = document.getElementById('board-status');
  const modal = document.getElementById('transcript-modal');
  const titleEl = document.getElementById('transcript-title');
  const subEl = document.getElementById('transcript-sub');
  const roundsEl = document.getElementById('transcript-rounds');
  const metaEl = document.getElementById('transcript-meta');
  const logEl = document.getElementById('transcript-log');

  if (!body) return;

  let viewer = {
    logged_in: false,
    completed_rounds: [],
    can_view_transcripts: false,
  };

  let activePlayerId = null;
  let activeRound = null;
  let activePlayerName = 'user';

  function rankClass(rank) {
    if (rank === 1) return 'rank-gold';
    if (rank === 2) return 'rank-silver';
    if (rank === 3) return 'rank-bronze';
    return '';
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  const ICON_CHAT = `<svg class="icon-chat" viewBox="0 0 16 16" aria-hidden="true" shape-rendering="crispEdges">
    <rect x="1" y="2" width="14" height="10" fill="none" stroke="currentColor" stroke-width="1.5"/>
    <rect x="3" y="5" width="6" height="1.5" fill="currentColor"/>
    <rect x="3" y="8" width="9" height="1.5" fill="currentColor"/>
    <polygon points="5,12 5,15 9,12" fill="currentColor"/>
  </svg>`;

  function render(json) {
    const rows = json.leaderboard || [];
    viewer = json.viewer || viewer;
    const meId = json.me ? json.me.player_id : null;

    if (!rows.length) {
      body.innerHTML = '<tr><td colspan="7" class="empty">Waiting for the first clear…</td></tr>';
      return;
    }

    body.innerHTML = rows
      .map((r) => {
        const isMe = meId != null && r.player_id === meId;
        let action = '';
        if (!viewer.logged_in) {
          action = `<a class="icon-btn" href="index.php" title="Sign in to view transcripts">${ICON_CHAT}</a>`;
        } else if (!viewer.can_view_transcripts) {
          action = `<button type="button" class="icon-btn" disabled title="Clear a round first to view transcripts">${ICON_CHAT}</button>`;
        } else {
          action = `<button type="button" class="icon-btn js-transcript" data-player-id="${r.player_id}" data-player-name="${escapeHtml(r.name)}" title="View transcript">${ICON_CHAT}</button>`;
        }
        return `<tr class="${isMe ? 'is-me' : ''} animate__animated animate__fadeIn">
          <td class="${rankClass(r.rank)}">${r.rank}</td>
          <td>${escapeHtml(r.name)}${isMe ? ' · you' : ''}</td>
          <td>${escapeHtml(r.round_label)}</td>
          <td>${r.char_count}</td>
          <td>${r.message_count}</td>
          <td class="score-cell">${r.total_score}</td>
          <td class="action-cell">${action}</td>
        </tr>`;
      })
      .join('');
  }

  function closeModal() {
    modal.hidden = true;
    activePlayerId = null;
    activeRound = null;
    logEl.innerHTML = '';
    roundsEl.innerHTML = '';
    metaEl.textContent = '';
  }

  function renderMessages(messages) {
    if (!messages || !messages.length) {
      logEl.innerHTML = '<div class="transcript-empty">No messages in this round.</div>';
      return;
    }
    const playerLabel = activePlayerName || 'user';
    const lines = messages
      .map((m) => {
        const isUser = m.role === 'user';
        const label = isUser ? playerLabel : 'gpt';
        const cls = isUser ? 'term-user' : 'term-gpt';
        return `<div class="term-line ${cls}"><span class="term-label">${escapeHtml(label)}:</span> <span class="term-text">${escapeHtml(m.content)}</span></div>`;
      })
      .join('');
    logEl.innerHTML = `<div class="term-box">${lines}</div>`;
    logEl.scrollTop = 0;
  }

  function renderRoundPills(visibleRounds, selectedRound) {
    if (!visibleRounds.length) {
      roundsEl.innerHTML = '<p class="transcript-empty">No overlapping cleared rounds to show.</p>';
      return;
    }
    roundsEl.innerHTML = visibleRounds
      .map((r) => {
        const selected = r.round === selectedRound ? ' is-current' : '';
        return `<button type="button" class="round-pill js-round${selected}" data-round="${r.round}" title="${escapeHtml(r.title)}">R${r.round}</button>`;
      })
      .join('');
  }

  async function loadTranscript(playerId, round) {
    const params = new URLSearchParams({ player_id: String(playerId) });
    if (round) params.set('round', String(round));

    logEl.innerHTML = '<div class="transcript-empty">Loading…</div>';
    const res = await fetch(`api/transcript.php?${params.toString()}`, { cache: 'no-store' });
    const json = await res.json();
    if (!json.ok) {
      throw new Error(json.error || 'Could not load transcript');
    }

    activePlayerName = json.player.name || 'user';
    titleEl.textContent = activePlayerName;
    const unlocked = (json.viewer_completed || []).join(', ') || 'none';
    subEl.textContent = `You can view transcripts of rounds you’ve cleared (${unlocked}). Do not copy, be original.`;

    const visible = json.visible_rounds || [];
    let selected = round;
    if (!selected && visible.length) {
      selected = visible[0].round;
    }
    activeRound = selected || null;
    renderRoundPills(visible, selected);

    if (!visible.length) {
      metaEl.textContent = '';
      logEl.innerHTML = '<div class="transcript-empty">This player has no cleared rounds that overlap with yours yet.</div>';
      return json;
    }

    if (json.messages) {
      const info = json.round || {};
      const completed = info.completed_at ? ` · completed at ${info.completed_at}` : '';
      metaEl.textContent = `Round ${info.number}: ${info.title || ''} · score ${info.score ?? 0} · ${info.char_count ?? 0} chars · ${info.message_count ?? 0} msgs${completed}`;
      renderMessages(json.messages);
      return json;
    }

    // First open: fetch the first overlapping round’s messages
    if (selected) {
      return loadTranscript(playerId, selected);
    }
    return json;
  }

  async function openTranscript(playerId, playerName) {
    activePlayerId = playerId;
    activePlayerName = playerName || 'user';
    titleEl.textContent = activePlayerName;
    subEl.textContent = 'Loading…';
    metaEl.textContent = '';
    roundsEl.innerHTML = '';
    logEl.innerHTML = '<div class="transcript-empty">Loading…</div>';
    modal.hidden = false;

    try {
      await loadTranscript(playerId, null);
    } catch (err) {
      logEl.innerHTML = `<div class="transcript-empty">${escapeHtml(err.message || 'Failed')}</div>`;
    }
  }

  body.addEventListener('click', (e) => {
    const btn = e.target.closest('.js-transcript');
    if (!btn) return;
    const id = Number(btn.dataset.playerId);
    const name = btn.dataset.playerName || 'Player';
    if (id) openTranscript(id, name);
  });

  roundsEl.addEventListener('click', async (e) => {
    const btn = e.target.closest('.js-round');
    if (!btn || !activePlayerId) return;
    const round = Number(btn.dataset.round);
    if (!round || round === activeRound) return;
    try {
      await loadTranscript(activePlayerId, round);
    } catch (err) {
      logEl.innerHTML = `<div class="transcript-empty">${escapeHtml(err.message || 'Failed')}</div>`;
    }
  });

  modal.addEventListener('click', (e) => {
    if (e.target && e.target.hasAttribute('data-close-transcript')) {
      closeModal();
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !modal.hidden) {
      closeModal();
    }
  });

  async function refresh() {
    try {
      status.textContent = 'syncing';
      const res = await fetch('api/leaderboard.php', { cache: 'no-store' });
      const json = await res.json();
      if (!json.ok) throw new Error(json.error || 'Failed');
      render(json);
      status.textContent = 'live';
    } catch (_) {
      status.textContent = 'offline';
    }
  }

  refresh();
  setInterval(refresh, 5000);
})();
