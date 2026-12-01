// CBA Administrator: results, examination editor and scores.
'use strict';

let currentReport = 0; // 0 = latest generated results, otherwise a saved report id
let attemptList = [];

async function openTab(name) {
  document.querySelectorAll('.tabs button').forEach((b) => b.classList.toggle('active', b.dataset.tab === name));
  document.querySelectorAll('.tab').forEach((t) => { t.hidden = t.id !== 'tab-' + name; });
  if (name === 'results') await loadResults(0);
  if (name === 'editor') await loadEditor();
  if (name === 'scores') await loadScores();
}
document.querySelectorAll('.tabs button').forEach((button) => {
  button.addEventListener('click', () => openTab(button.dataset.tab).catch(handleError));
});

// ---------- Exam Results ----------
async function loadResults(id) {
  const report = id ? await api('report', undefined, '&id=' + id) : await api('results');
  const { reports } = await api('reports');
  currentReport = id;
  $('#savedList').innerHTML = '<option value="0">Latest results (not a saved copy)</option>' +
    reports.map((r) => `<option value="${r.id}">Report #${r.id}: ${esc(r.created)}</option>`).join('');
  $('#savedList').value = String(id);
  $('#saveReportBtn').hidden = id !== 0;
  const rows = report.rows.map((r) =>
    `<tr><td>${Number(r.row_no)}</td><td class="left">${esc(r.full_name)}</td><td>${esc(r.username)}</td><td>${esc(r.attempt1)}</td><td>${esc(r.attempt2)}</td><td><b>${esc(r.final_score)}</b></td><td>${Number(r.percentage).toFixed(2)}%</td><td><b>${esc(r.remarks)}</b></td></tr>`).join('');
  $('#report').innerHTML =
    `<div class="print-head"><img src="assets/img/logo.jpg" alt=""><div><b>WEST CENTRAL COLLEGE OF ARTS AND SCIENCE INC.</b><br>Lubao, Pampanga</div></div>
     <h2>${esc(report.title)}</h2>
     <p class="hint">${id ? 'Saved report #' + id + '. ' : ''}Generated: ${esc(report.generated)}. Passing mark: ${Number(report.passing)}%. Final score is the higher of the two attempts.</p>
     <div class="table-wrap"><table><thead><tr><th>No.</th><th>Full Name</th><th>ID / Username</th><th>Attempt 1</th><th>Attempt 2</th><th>Final Score</th><th>Percent</th><th>Remarks</th></tr></thead>
     <tbody>${rows || '<tr><td colspan="8">No submitted examinations yet.</td></tr>'}</tbody></table></div>
     <div class="signatures"><span>Prepared by</span><span>Noted by</span></div>`;
}

$('#generateBtn').addEventListener('click', (e) => busy(e.target, async () => {
  await loadResults(0);
  notify('Results generated.', true);
}));
$('#saveReportBtn').addEventListener('click', (e) => busy(e.target, async () => {
  const { id } = await api('report_save', {});
  await loadResults(id);
  notify('Report #' + id + ' saved to the database.', true);
}));
$('#savedList').addEventListener('change', (e) => loadResults(Number(e.target.value)).catch(handleError));
$('#pdfBtn').addEventListener('click', () => { window.location.href = 'api/index.php?action=pdf&id=' + currentReport; });
$('#printBtn').addEventListener('click', () => window.print());

// ---------- Edit Examination and Answers ----------
function questionForm(q, number) {
  const options = ['A', 'B', 'C', 'D'].map((letter) => {
    const field = 'option_' + letter.toLowerCase();
    return `<div class="edit-option"><label class="key" title="Mark as correct answer"><input type="radio" name="correct_answer" value="${letter}" ${q.correct_answer === letter ? 'checked' : ''} required> ${letter}</label><input name="${field}" aria-label="Choice ${letter}" value="${esc(q[field] || '')}" maxlength="500" required></div>`;
  }).join('');
  return `<form class="card editor" data-id="${q.id || 0}"><label><b>Question ${number}</b><textarea name="question_text" rows="2" maxlength="2000" required>${esc(q.question_text || '')}</textarea></label>
    <p class="hint">Select the circle beside the correct answer.</p>${options}
    <div class="actions left"><button class="btn">Save</button><button type="button" class="btn danger delete">Delete</button></div></form>`;
}

async function loadEditor() {
  const { questions } = await api('questions');
  $('#questionCount').textContent = questions.length + ' questions in the examination';
  $('#editorList').innerHTML = questions.map((q, i) => questionForm(q, i + 1)).join('');
}

$('#editorList').addEventListener('submit', (event) => {
  event.preventDefault();
  const form = event.target;
  busy(form.querySelector('button'), async () => {
    const data = Object.fromEntries(new FormData(form));
    data.id = Number(form.dataset.id);
    await api('question_save', data);
    // Reload only for a new question, so unsaved edits elsewhere are not lost.
    if (!data.id) await loadEditor();
    notify('Question saved.', true);
  });
});

$('#editorList').addEventListener('click', (event) => {
  if (!event.target.classList.contains('delete')) return;
  const form = event.target.closest('form');
  const id = Number(form.dataset.id);
  if (!id) { form.remove(); return; }
  if (!confirm('Delete this question?')) return;
  busy(event.target, async () => {
    await api('question_delete', { id });
    form.remove();
    const forms = document.querySelectorAll('#editorList form');
    forms.forEach((f, i) => { f.querySelector('b').textContent = 'Question ' + (i + 1); });
    $('#questionCount').textContent = forms.length + ' questions in the examination';
    notify('Question deleted.', true);
  });
});

$('#addQuestionBtn').addEventListener('click', () => {
  let form = document.querySelector('#editorList form[data-id="0"]');
  if (!form) {
    $('#editorList').insertAdjacentHTML('beforeend', questionForm({}, document.querySelectorAll('#editorList form').length + 1));
    form = $('#editorList').lastElementChild;
  }
  form.scrollIntoView({ behavior: 'smooth' });
  form.querySelector('textarea').focus({ preventScroll: true });
});

$('#recheckBtn').addEventListener('click', (e) => {
  if (!confirm('Re-grade all submitted attempts using the saved answer key? Manually edited scores are kept.')) return;
  busy(e.target, async () => {
    const { changed } = await api('recheck', {});
    notify(`Recheck complete. ${changed} computed score(s) changed.`, true);
  });
});

// ---------- Edit Scores ----------
async function loadScores() {
  const data = await api('attempts');
  attemptList = data.attempts;
  $('#passingInput').value = data.passing;
  $('#detailBox').hidden = true;
  renderScores();
}

function renderScores() {
  const term = $('#scoreSearch').value.trim().toLowerCase();
  const rows = attemptList.filter((a) => (a.full_name + ' ' + a.username).toLowerCase().includes(term)).map((a) =>
    `<tr data-id="${a.id}"><td class="left">${esc(a.full_name)}<br><small>${esc(a.username)}</small></td><td>${a.attempt_no}</td>
     <td class="nowrap"><input class="score-input" type="number" min="0" max="${a.total}" step="1" value="${a.score}" aria-label="Score"> / ${a.total}${a.score_edited ? `<br><small>Edited (computed: ${a.auto_score})</small>` : ''}</td>
     <td><input class="remarks-input" maxlength="100" value="${esc(a.remarks_override || '')}" placeholder="${esc(a.remarks)} (automatic)" aria-label="Remarks"></td>
     <td><small>${esc(a.submitted)}${a.submit_type === 'auto' ? '<br>Auto-submitted (time up)' : ''}</small></td>
     <td class="nowrap"><button type="button" class="btn small save">Save</button> <button type="button" class="btn small gray view">View Answers</button></td></tr>`).join('');
  $('#scoreTable').innerHTML = `<div class="table-wrap"><table><thead><tr><th>Student</th><th>Attempt</th><th>Score</th><th>Remarks</th><th>Submitted</th><th>Action</th></tr></thead><tbody>${rows || '<tr><td colspan="6">No submitted examinations found.</td></tr>'}</tbody></table></div>`;
}
$('#scoreSearch').addEventListener('input', renderScores);

$('#scoreTable').addEventListener('click', (event) => {
  const button = event.target.closest('button');
  if (!button) return;
  const row = button.closest('tr');
  const id = Number(row.dataset.id);
  if (button.classList.contains('save')) {
    const input = row.querySelector('.score-input');
    if (!input.checkValidity()) { input.reportValidity(); return; }
    busy(button, async () => {
      await api('score_save', { id, score: input.value, remarks: row.querySelector('.remarks-input').value });
      await loadScores();
      notify('Score saved.', true);
    });
  } else {
    busy(button, async () => {
      const data = await api('attempt_detail', undefined, '&id=' + id);
      const a = attemptList.find((x) => x.id === id);
      $('#detailBox').innerHTML = `<h2>${esc(a.full_name)}: Attempt ${a.attempt_no}</h2><div class="table-wrap"><table><thead><tr><th>No.</th><th>Question</th><th>Student's Answer</th><th>Correct Answer</th><th>Result</th></tr></thead><tbody>` +
        data.questions.map((q, i) => {
          const given = data.answers[q.id];
          const show = (letter) => letter ? esc(letter + '. ' + q.options[letter]) : '<i>No answer</i>';
          return `<tr class="${given === q.key ? 'right' : 'wrong'}"><td>${i + 1}</td><td class="left">${esc(q.text)}</td><td class="left">${show(given)}</td><td class="left">${show(q.key)}</td><td>${given === q.key ? 'Correct' : 'Wrong'}</td></tr>`;
        }).join('') + '</tbody></table></div>';
      $('#detailBox').hidden = false;
      $('#detailBox').scrollIntoView({ behavior: 'smooth' });
    });
  }
});

$('#passingForm').addEventListener('submit', (event) => {
  event.preventDefault();
  busy(event.target.querySelector('button'), async () => {
    await api('passing_save', { passing: Number($('#passingInput').value) });
    await loadScores();
    notify('Passing mark saved.', true);
  });
});
