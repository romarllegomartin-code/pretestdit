// Shared helpers, navigation, sign in and sign up.
'use strict';

const $ = (selector) => document.querySelector(selector);
const esc = (value) => String(value).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

async function api(action, body, query = '') {
  const options = { credentials: 'same-origin', cache: 'no-store' };
  if (body !== undefined) {
    options.method = 'POST';
    options.headers = { 'Content-Type': 'application/json', 'X-CBA': '1' };
    options.body = JSON.stringify(body);
  }
  let response;
  try {
    response = await fetch('api/index.php?action=' + action + query, options);
  } catch (e) {
    throw new Error('Cannot reach the server. Check your network connection.');
  }
  let data;
  try {
    data = await response.json();
  } catch (e) {
    throw new Error('The server sent an invalid reply. Open the site through Apache (http://localhost/cba/) and check that PHP is working.');
  }
  if (!response.ok) {
    const error = new Error(data.error || 'Request failed.');
    error.status = response.status;
    throw error;
  }
  return data;
}

let messageTimer;
function notify(text, good = false) {
  const box = $('#message');
  box.textContent = text;
  box.className = good ? 'good' : 'bad';
  box.hidden = false;
  clearTimeout(messageTimer);
  messageTimer = setTimeout(() => { box.hidden = true; }, 6000);
}

function handleError(error) {
  if (error.status === 401 && !$('#userBox').hidden) showHome();
  notify(error.message);
}

// Runs a task from a button, preventing double clicks.
async function busy(button, task) {
  button.disabled = true;
  try { await task(); } catch (error) { handleError(error); } finally { button.disabled = false; }
}

function showView(id) {
  ['homeView', 'studentView', 'examView', 'adminView'].forEach((v) => { document.getElementById(v).hidden = v !== id; });
  const inExam = id === 'examView';
  $('#siteHeader').hidden = inExam;
  $('#examBar').hidden = !inExam;
  window.scrollTo(0, 0);
}

function showHome() {
  stopExam();
  $('#userBox').hidden = true;
  $('#loginForm').reset();
  showView('homeView');
}

async function enter(user) {
  $('#userName').textContent = user.name;
  $('#userBox').hidden = false;
  if (user.role === 'admin') {
    showView('adminView');
    await openTab('results');
  } else {
    $('#welcome').textContent = 'Welcome, ' + user.name;
    await showDashboard();
  }
}

$('#loginForm').addEventListener('submit', (event) => {
  event.preventDefault();
  const form = event.target;
  busy(form.querySelector('button'), async () => {
    const data = await api('login', { username: form.username.value, password: form.password.value });
    $('#message').hidden = true;
    await enter(data.user);
  });
});

$('#signupForm').addEventListener('submit', (event) => {
  event.preventDefault();
  const form = event.target;
  if (form.password.value !== form.confirm.value) { notify('The two passwords do not match.'); return; }
  busy(form.querySelector('button'), async () => {
    const username = form.username.value.trim().toLowerCase();
    await api('signup', { full_name: form.full_name.value, username, password: form.password.value });
    form.reset();
    $('#loginForm').username.value = username;
    $('#loginForm').password.focus();
    notify('Sign up successful. You may now sign in.', true);
  });
});

$('#logoutBtn').addEventListener('click', (event) => {
  if (exam && !confirm('Sign out now? The timer will keep running.')) return;
  busy(event.target, async () => {
    await api('logout', {});
    showHome();
  });
});
