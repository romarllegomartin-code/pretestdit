// Student dashboard, examination, countdown timer and scores.
'use strict';

let exam = null; // the attempt currently on screen

async function showDashboard() {
  stopExam();
  const s = await api('status');
  const left = s.max - s.used;
  $('#attemptInfo').textContent = s.in_progress
    ? 'You have an unfinished attempt. The timer is still running.'
    : left > 0
      ? `Attempts used: ${s.used} of ${s.max}. Remaining: ${left}.`
      : 'You have used all 2 attempts. You can no longer take the exam, but you can view your score.';
  $('#takeBtn').hidden = !(s.in_progress || left > 0);
  $('#takeBtn').textContent = s.in_progress ? 'Resume the Pre-Test' : 'Take the Pre-Test';
  $('#scoreBtn').hidden = s.submitted === 0;
  $('#scoreBox').hidden = true;
  showView('studentView');
}

$('#takeBtn').addEventListener('click', (event) => {
  const resume = event.target.textContent.startsWith('Resume');
  if (!resume && !confirm('Start the Pre-Test now? This uses 1 attempt and starts the 1-hour timer.')) return;
  busy(event.target, async () => {
    try {
      startExam(await api('start', {}));
    } catch (error) {
      if (error.status === 403) await showDashboard();
      throw error;
    }
  });
});

$('#scoreBtn').addEventListener('click', (event) => busy(event.target, async () => {
  const { attempts } = await api('scores');
  $('#scoreBox').innerHTML = '<h2>Your Score</h2><div class="table-wrap"><table><thead><tr><th>Attempt</th><th>Score</th><th>Percentage</th><th>Remarks</th><th>Submitted</th></tr></thead><tbody>' +
    attempts.map((a) => `<tr><td>${a.attempt_no}</td><td><b>${a.score} / ${a.total}</b></td><td>${a.percentage}%</td><td>${esc(a.remarks)}</td><td>${esc(a.submitted)}${a.submit_type === 'auto' ? ' (time up)' : ''}</td></tr>`).join('') +
    '</tbody></table></div>';
  $('#scoreBox').hidden = false;
}));

function startExam(data) {
  stopExam();
  exam = {
    id: data.attempt_id,
    questions: data.questions,
    answers: Object.assign({}, data.answers),
    saving: false, dirty: false, submitting: false, timeUp: false, retryAt: 0, lastSync: performance.now(),
  };
  setTimeLeft(data.seconds_left);
  $('#examTitle').textContent = 'Pre-Test: Attempt ' + data.attempt_no + ' of 2';
  $('#saveState').textContent = '';
  $('#examForm').innerHTML = exam.questions.map((q, i) =>
    `<fieldset class="card question" id="q${q.id}"><legend>${i + 1}. ${esc(q.text)}</legend>` +
    Object.entries(q.options).map(([letter, text]) =>
      `<label class="option"><input type="radio" name="q_${q.id}" value="${letter}" data-id="${q.id}" ${exam.answers[q.id] === letter ? 'checked' : ''}><span><b>${letter}.</b> ${esc(text)}</span></label>`).join('') +
    '</fieldset>').join('');
  showView('examView');
  updateProgress();
  exam.ticker = setInterval(tick, 250);
  tick();
}

function stopExam() {
  if (exam) clearInterval(exam.ticker);
  exam = null;
}

// The server is the real clock; these keep the screen matched to it.
function setTimeLeft(seconds) {
  exam.endClock = Date.now() + seconds * 1000;
}

function tick() {
  if (!exam) return;
  const seconds = Math.max(0, Math.ceil((exam.endClock - Date.now()) / 1000));
  $('#timeText').textContent = String(Math.floor(seconds / 60)).padStart(2, '0') + ':' + String(seconds % 60).padStart(2, '0');
  $('#timer').classList.toggle('warning', seconds <= 300);
  const now = performance.now();
  if (seconds === 0) {
    if (!exam.timeUp) {
      exam.timeUp = true;
      lockExam(true);
      $('#saveState').textContent = 'Time is up. Submitting your answers...';
    }
    if (now >= exam.retryAt) { exam.retryAt = now + 3000; submitExam(true); }
  } else if (now - exam.lastSync > 15000) {
    saveAnswers(); // also re-syncs the timer, and retries a failed save
  }
}

function lockExam(locked) {
  document.querySelectorAll('#examForm input').forEach((input) => { input.disabled = locked; });
}

function updateProgress() {
  const total = exam.questions.length;
  const missing = exam.questions.filter((q) => !exam.answers[q.id]);
  $('#progressText').textContent = `Answered: ${total - missing.length} of ${total}`;
  $('#submitBtn').hidden = missing.length > 0;
  $('#remaining').innerHTML = missing.length
    ? `${missing.length} question(s) left. The Submit button appears when all are answered. <a href="#q${missing[0].id}">Go to next unanswered</a>`
    : 'All questions are answered. You may now submit.';
}

$('#examForm').addEventListener('change', (event) => {
  if (!exam || exam.timeUp) return;
  exam.answers[event.target.dataset.id] = event.target.value;
  updateProgress();
  saveAnswers();
});
$('#examForm').addEventListener('submit', (event) => event.preventDefault());

// Saves one at a time so an older save can never overwrite a newer one.
async function saveAnswers() {
  const current = exam;
  if (!current || current.timeUp || current.submitting) return;
  current.lastSync = performance.now();
  if (current.saving) { current.dirty = true; return; }
  current.saving = true;
  try {
    do {
      current.dirty = false;
      const result = await api('save', { attempt_id: current.id, answers: current.answers });
      if (exam !== current) return;
      if (result.finished) { await examFinished(); return; }
      setTimeLeft(result.seconds_left);
      $('#saveState').textContent = 'Answers saved';
    } while (current.dirty && !current.timeUp);
  } catch (error) {
    if (exam !== current) return;
    if (error.status === 401) handleError(error);
    else $('#saveState').textContent = 'Not saved yet. Retrying... check your connection.';
  } finally {
    current.saving = false;
  }
}

async function submitExam(auto) {
  const current = exam;
  if (!current || current.submitting) return;
  current.submitting = true;
  try {
    const result = await api('submit', { attempt_id: current.id, answers: current.answers, auto });
    if (exam !== current) return;
    if (result.finished) { await examFinished(); return; }
    // The server says there is still time left: continue the exam.
    setTimeLeft(result.seconds_left);
    current.timeUp = false;
    lockExam(false);
  } catch (error) {
    if (exam !== current) return;
    if (error.status === 401 || !auto) handleError(error);
    else $('#saveState').textContent = 'Time is up. Cannot reach the server, retrying...';
  } finally {
    current.submitting = false;
  }
}

async function examFinished() {
  const timedOut = exam && exam.timeUp;
  stopExam();
  try {
    await showDashboard();
    notify(timedOut ? 'Time is up. Your answers were submitted automatically.' : 'Your Pre-Test was submitted to the CBA Administrator.', true);
  } catch (error) {
    showHome();
    notify('Your Pre-Test was submitted. Sign in again to view your score.', true);
  }
}

$('#submitBtn').addEventListener('click', (event) => {
  if (!confirm('Submit your answers? You cannot change them afterwards.')) return;
  busy(event.target, () => submitExam(false));
});

document.addEventListener('visibilitychange', () => { if (!document.hidden && exam) saveAnswers(); });
window.addEventListener('beforeunload', (event) => {
  if (exam) { event.preventDefault(); event.returnValue = ''; }
});
