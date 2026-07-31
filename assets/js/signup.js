(function () {
  const form = document.getElementById('signup-form');
  const errorEl = document.getElementById('signup-error');
  const btn = document.getElementById('signup-btn');
  const tabs = document.querySelectorAll('[data-auth-mode]');
  const modeInput = document.getElementById('auth-mode');
  const nameField = document.getElementById('auth-name-field');
  const nameInput = document.getElementById('auth-name');
  const passwordInput = document.getElementById('auth-password');
  const hint = document.getElementById('auth-hint');
  const captcha = document.getElementById('auth-captcha');
  const captchaWarning = document.getElementById('captcha-config-warning');
  const captchaReady = form?.dataset.captchaReady !== '0';
  const forgotPassword = document.getElementById('forgot-password-link');
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

  if (!form) return;

  function buttonLabel(mode) {
    return mode === 'login' ? 'SIGN IN →' : 'START PLAYING →';
  }

  function validatePasswordLength() {
    const min = Number(passwordInput.dataset.minChars || 8);
    const max = Number(passwordInput.dataset.maxChars || 20);
    const length = Array.from(passwordInput.value).length;
    const valid = length >= min && length <= max;
    passwordInput.setCustomValidity(valid ? '' : `Password must be ${min}–${max} characters.`);
    return valid;
  }

  function setMode(mode) {
    const isLogin = mode === 'login';
    modeInput.value = isLogin ? 'login' : 'signup';
    nameField.hidden = isLogin;
    nameInput.disabled = isLogin;
    nameInput.required = !isLogin;
    passwordInput.autocomplete = isLogin ? 'current-password' : 'new-password';
    if (captcha) captcha.hidden = isLogin;
    if (captchaWarning) captchaWarning.hidden = isLogin;
    if (forgotPassword) forgotPassword.hidden = !isLogin;
    hint.textContent = isLogin
      ? 'Continue with the email and password you registered with.'
      : 'Create an account to save your score securely.';
    btn.querySelector('.btn-label').textContent = buttonLabel(modeInput.value);
    btn.disabled = !isLogin && !captchaReady;
    errorEl.hidden = true;

    tabs.forEach((tab) => {
      const active = tab.dataset.authMode === modeInput.value;
      tab.classList.toggle('is-active', active);
      tab.setAttribute('aria-selected', active ? 'true' : 'false');
    });
  }

  tabs.forEach((tab) => {
    tab.addEventListener('click', () => setMode(tab.dataset.authMode));
  });
  passwordInput.addEventListener('input', () => passwordInput.setCustomValidity(''));
  setMode(modeInput.value);

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    errorEl.hidden = true;
    validatePasswordLength();
    if (!form.checkValidity()) {
      form.reportValidity();
      return;
    }

    btn.disabled = true;
    btn.querySelector('.btn-label').textContent = modeInput.value === 'login'
      ? 'SIGNING IN…'
      : 'CREATING…';

    const data = Object.fromEntries(new FormData(form).entries());

    try {
      const res = await fetch('api/register.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify(data),
      });
      const json = await res.json();
      if (!json.ok) {
        if (json.code === 'email_exists') {
          setMode('login');
        }
        throw new Error(json.error || 'Authentication failed');
      }
      window.location.href = json.redirect || 'game.php';
    } catch (err) {
      errorEl.textContent = err.message || 'Something went wrong';
      errorEl.hidden = false;
      if (modeInput.value === 'signup' && window.grecaptcha) {
        window.grecaptcha.reset();
      }
      btn.disabled = false;
      btn.querySelector('.btn-label').textContent = buttonLabel(modeInput.value);
    }
  });
})();
