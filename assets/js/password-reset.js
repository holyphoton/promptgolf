(function () {
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

  async function postJson(url, data) {
    const response = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken,
      },
      body: JSON.stringify(data),
    });
    const json = await response.json();
    if (!json.ok) throw new Error(json.error || 'Request failed.');
    return json;
  }

  const requestForm = document.getElementById('password-reset-request-form');
  if (requestForm) {
    const button = document.getElementById('password-reset-request-btn');
    const error = document.getElementById('password-reset-request-error');
    const success = document.getElementById('password-reset-request-success');

    requestForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      error.hidden = true;
      success.hidden = true;
      if (!requestForm.checkValidity()) {
        requestForm.reportValidity();
        return;
      }

      button.disabled = true;
      button.querySelector('.btn-label').textContent = 'SENDING…';
      try {
        const data = Object.fromEntries(new FormData(requestForm).entries());
        const json = await postJson('api/password-reset-request.php', data);
        success.textContent = json.message;
        success.hidden = false;
        requestForm.reset();
        if (window.grecaptcha) window.grecaptcha.reset();
      } catch (err) {
        error.textContent = err.message || 'Could not request a reset link.';
        error.hidden = false;
        if (window.grecaptcha) window.grecaptcha.reset();
      } finally {
        button.disabled = false;
        button.querySelector('.btn-label').textContent = 'EMAIL RESET LINK';
      }
    });
  }

  const resetForm = document.getElementById('password-reset-form');
  if (resetForm) {
    const button = document.getElementById('password-reset-btn');
    const error = document.getElementById('password-reset-error');
    const passwordInputs = resetForm.querySelectorAll('input[type="password"]');

    function validatePasswordLengths() {
      let valid = true;
      passwordInputs.forEach((input) => {
        const min = Number(input.dataset.minChars || 8);
        const max = Number(input.dataset.maxChars || 20);
        const length = Array.from(input.value).length;
        const message = length >= min && length <= max
          ? ''
          : `Password must be ${min}–${max} characters.`;
        input.setCustomValidity(message);
        if (message) valid = false;
      });
      return valid;
    }

    passwordInputs.forEach((input) => {
      input.addEventListener('input', () => input.setCustomValidity(''));
    });

    resetForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      error.hidden = true;
      validatePasswordLengths();
      if (!resetForm.checkValidity()) {
        resetForm.reportValidity();
        return;
      }

      const data = Object.fromEntries(new FormData(resetForm).entries());
      if (data.password !== data.confirm_password) {
        error.textContent = 'Passwords do not match.';
        error.hidden = false;
        return;
      }

      button.disabled = true;
      button.querySelector('.btn-label').textContent = 'UPDATING…';
      try {
        const json = await postJson('api/password-reset.php', data);
        window.location.href = json.redirect || 'index.php?password_reset=1';
      } catch (err) {
        error.textContent = err.message || 'Could not reset password.';
        error.hidden = false;
        button.disabled = false;
        button.querySelector('.btn-label').textContent = 'SET NEW PASSWORD';
      }
    });
  }
})();
