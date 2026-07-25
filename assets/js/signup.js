(function () {
  const form = document.getElementById('signup-form');
  const errorEl = document.getElementById('signup-error');
  const btn = document.getElementById('signup-btn');

  if (!form) return;

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    errorEl.hidden = true;
    btn.disabled = true;
    btn.querySelector('.btn-label').textContent = 'BOOTING…';

    const data = Object.fromEntries(new FormData(form).entries());

    try {
      const res = await fetch('api/register.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data),
      });
      const json = await res.json();
      if (!json.ok) {
        throw new Error(json.error || 'Signup failed');
      }
      btn.querySelector('.btn-label').textContent = 'TEE OFF →';
      window.location.href = json.redirect || 'game.php';
    } catch (err) {
      errorEl.textContent = err.message || 'Something went wrong';
      errorEl.hidden = false;
      btn.disabled = false;
      btn.querySelector('.btn-label').textContent = 'TEE OFF →';
    }
  });
})();
