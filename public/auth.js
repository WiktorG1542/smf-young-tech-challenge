'use strict';

const message = document.getElementById('message');
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

function showMessage(text, isError) {
  message.textContent = text;
  message.hidden = false;
  message.className = 'message ' + (isError ? 'error' : 'ok');
}

async function submitAuth(endpoint, form) {
  const data = Object.fromEntries(new FormData(form));
  const res = await fetch(endpoint, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-CSRF-TOKEN': csrfToken,
    },
    body: JSON.stringify(data),
  });
  const body = await res.json().catch(() => ({}));
  if (res.ok) {
    window.location.href = '/dashboard';
  } else {
    showMessage(body.message || 'Request failed.', true);
  }
}

document.getElementById('login-form').addEventListener('submit', (e) => {
  e.preventDefault();
  submitAuth('/api/login', e.target);
});

document.getElementById('register-form').addEventListener('submit', (e) => {
  e.preventDefault();
  submitAuth('/api/register', e.target);
});

fetch('/api/me', { headers: { 'Accept': 'application/json' } }).then((res) => {
  if (res.ok) window.location.href = '/dashboard';
});
