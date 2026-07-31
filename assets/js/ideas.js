(function () {
  const app = document.getElementById('lobby-app');
  const modal = document.getElementById('ideas-modal');
  const openBtn = document.getElementById('ideas-open-btn');
  if (!app || !modal || !openBtn) return;

  const signedIn = app.dataset.signedIn === '1';
  const playerName = app.dataset.playerName || '';
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

  const signinPrompt = document.getElementById('ideas-signin-prompt');
  const playerNameEl = document.getElementById('ideas-player-name');
  const form = document.getElementById('ideas-form');
  const errorEl = document.getElementById('ideas-error');
  const okEl = document.getElementById('ideas-ok');
  const listEl = document.getElementById('ideas-list');
  const tabs = modal.querySelectorAll('.ideas-tab');
  const paneSubmit = document.getElementById('ideas-pane-submit');
  const paneView = document.getElementById('ideas-pane-view');

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function closeModal() {
    modal.hidden = true;
  }

  function openModal() {
    modal.hidden = false;
    if (signedIn) {
      signinPrompt.hidden = true;
      form.hidden = false;
      playerNameEl.textContent = playerName;
    } else {
      signinPrompt.hidden = false;
      form.hidden = true;
    }
    switchTab('submit');
  }

  function switchTab(tab) {
    tabs.forEach((t) => {
      const active = t.dataset.tab === tab;
      t.classList.toggle('is-active', active);
      t.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    paneSubmit.hidden = tab !== 'submit';
    paneView.hidden = tab !== 'view';
    paneSubmit.classList.toggle('is-active', tab === 'submit');
    paneView.classList.toggle('is-active', tab === 'view');
    if (tab === 'view') loadIdeas();
  }

  function renderIdeas(ideas) {
    if (!ideas.length) {
      listEl.innerHTML = '<div class="transcript-empty">No ideas yet. Be the first.</div>';
      return;
    }

    // Ensure highest votes first (server also sorts this way)
    const sorted = [...ideas].sort((a, b) => {
      const diff = (b.upvotes || 0) - (a.upvotes || 0);
      if (diff !== 0) return diff;
      return (b.id || 0) - (a.id || 0);
    });

    listEl.innerHTML = sorted
      .map((idea) => {
        const upActive = idea.upvoted_by_me ? ' is-upvoted' : '';
        return `<article class="idea-item" data-id="${idea.id}">
          <div class="idea-head">
            <button type="button" class="idea-toggle js-idea-toggle" aria-expanded="false">
              <span class="idea-subject">${escapeHtml(idea.subject)}</span>
              <span class="idea-meta">${escapeHtml(idea.player_name)}${idea.created_at ? ' · ' + escapeHtml(idea.created_at) : ''}</span>
              <span class="idea-chevron" aria-hidden="true">▸</span>
            </button>
            <button type="button" class="upvote-btn js-upvote${upActive}" data-id="${idea.id}" title="Upvote">
              <span class="upvote-icon" aria-hidden="true">▲</span>
              <span class="upvote-count">${idea.upvotes}</span>
            </button>
          </div>
          <div class="idea-body" hidden>
            <p class="idea-text">${escapeHtml(idea.body)}</p>
          </div>
        </article>`;
      })
      .join('');
  }

  async function loadIdeas() {
    listEl.innerHTML = '<div class="transcript-empty">Loading…</div>';
    try {
      const res = await fetch('api/ideas.php?action=list', { cache: 'no-store' });
      const json = await res.json();
      if (!json.ok) throw new Error(json.error || 'Failed to load');
      renderIdeas(json.ideas || []);
    } catch (err) {
      listEl.innerHTML = `<div class="transcript-empty">${escapeHtml(err.message || 'Failed')}</div>`;
    }
  }

  openBtn.addEventListener('click', openModal);
  if (new URLSearchParams(window.location.search).get('ideas') === 'open') {
    openModal();
  }

  modal.addEventListener('click', (e) => {
    const closeEl = e.target.closest('[data-close-ideas]');
    if (!closeEl) return;
    closeModal();
    if (closeEl.hasAttribute('data-scroll-signup')) {
      const signup = document.getElementById('signup-form') || document.querySelector('.signup-panel');
      if (signup) signup.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !modal.hidden) closeModal();
  });

  tabs.forEach((tab) => {
    tab.addEventListener('click', () => switchTab(tab.dataset.tab));
  });

  listEl.addEventListener('click', async (e) => {
    const toggle = e.target.closest('.js-idea-toggle');
    if (toggle) {
      const item = toggle.closest('.idea-item');
      const body = item.querySelector('.idea-body');
      const open = body.hidden;
      body.hidden = !open;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      item.classList.toggle('is-open', open);
      return;
    }

    const upBtn = e.target.closest('.js-upvote');
    if (!upBtn) return;
    if (!signedIn) {
      closeModal();
      openModal();
      return;
    }

    upBtn.disabled = true;
    try {
      const res = await fetch('api/ideas.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify({ action: 'upvote', idea_id: Number(upBtn.dataset.id) }),
      });
      const json = await res.json();
      if (!json.ok) throw new Error(json.error || 'Upvote failed');
      upBtn.classList.toggle('is-upvoted', !!json.upvoted_by_me);
      upBtn.querySelector('.upvote-count').textContent = String(json.upvotes);
      // Re-sort list after upvote change
      await loadIdeas();
    } catch (err) {
      alert(err.message || 'Upvote failed');
    } finally {
      upBtn.disabled = false;
    }
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    errorEl.hidden = true;
    okEl.hidden = true;

    const subject = document.getElementById('ideas-subject').value.trim();
    const body = document.getElementById('ideas-body').value.trim();
    const btn = document.getElementById('ideas-submit-btn');
    btn.disabled = true;
    btn.querySelector('.btn-label').textContent = 'SENDING…';

    try {
      const res = await fetch('api/ideas.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify({ action: 'submit', subject, body }),
      });
      const json = await res.json();
      if (!json.ok) throw new Error(json.error || 'Submit failed');
      form.reset();
      playerNameEl.textContent = playerName;
      okEl.hidden = false;
      switchTab('view');
    } catch (err) {
      errorEl.textContent = err.message || 'Submit failed';
      errorEl.hidden = false;
    } finally {
      btn.disabled = false;
      btn.querySelector('.btn-label').textContent = 'SUBMIT IDEA';
    }
  });
})();
