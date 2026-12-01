<?php
// All requests from the website come here: api/index.php?action=...
ini_set('display_errors', '0');
require __DIR__ . '/../private/config.php';
require __DIR__ . '/../private/db.php';
require __DIR__ . '/../private/exam.php';
date_default_timezone_set(APP_TIMEZONE);

function respond(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}
function fail(string $message, int $code = 400): void { respond(['error' => $message], $code); }

set_exception_handler(function (Throwable $e) {
    error_log($e);
    if ($e instanceof PDOException) {
        fail('Database error. Make sure MySQL is running in XAMPP and check private/config.php. Details are in the Apache error log.', 500);
    }
    fail('Server error. Check the Apache error log in XAMPP.', 500);
});

ini_set('session.gc_maxlifetime', '14400');
session_name('CBASESSID');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'path' => '/']);
session_start();

$action = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';
$in = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_SERVER['HTTP_X_CBA'] ?? '') !== '1') fail('Request not allowed.', 403);
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) $in = [];
}
function need_post(): void { if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('POST required.', 405); }
function text(array $in, string $key): string { return is_string($in[$key] ?? null) ? trim($in[$key]) : ''; }

function need_role(string $role): int
{
    if (($_SESSION['role'] ?? '') !== $role) fail('Please sign in again.', 401);
    return (int)$_SESSION['uid'];
}

function sign_in(string $role, int $id, string $name): void
{
    session_regenerate_id(true);
    $_SESSION = ['role' => $role, 'uid' => $id, 'name' => $name];
}

// Locks the student's attempt row so two requests cannot change it at once.
function locked_attempt(int $attemptId, int $studentId): array
{
    $a = run('SELECT * FROM attempts WHERE id = ? AND student_id = ? FOR UPDATE', [$attemptId, $studentId])->fetch();
    if (!$a) { db()->rollBack(); fail('Attempt not found.', 404); }
    return $a;
}

function report_meta(int $id): array
{
    $r = run('SELECT * FROM reports WHERE id = ?', [$id])->fetch();
    if (!$r) fail('Saved report not found.', 404);
    $rows = run('SELECT * FROM report_rows WHERE report_id = ? ORDER BY row_no', [$id])->fetchAll();
    return ['title' => $r['title'], 'passing' => (int)$r['passing_percent'], 'generated' => date('M d, Y h:i A', (int)$r['created_at']), 'rows' => $rows, 'saved' => true];
}

function live_report(): array
{
    return ['title' => 'Computer-Based Pre-Test: Examination Results', 'passing' => passing_percent(), 'generated' => date('M d, Y h:i A'), 'rows' => result_rows(), 'saved' => false];
}

db(); // connects, and installs the database on first run

switch ($action) {

// ---------- Accounts ----------
case 'me':
    if (empty($_SESSION['role'])) respond(['user' => null]);
    respond(['user' => ['role' => $_SESSION['role'], 'name' => $_SESSION['name']]]);

case 'signup':
    need_post();
    $name = mb_strtoupper(preg_replace('/\s+/u', ' ', text($in, 'full_name')));
    $user = strtolower(text($in, 'username'));
    $pass = is_string($in['password'] ?? null) ? $in['password'] : '';
    if (!preg_match("/^[\p{L}][\p{L} .,'\-]{3,119}$/u", $name)) fail("Enter your full name, e.g. DELA CRUZ, JUAN C.");
    if (!preg_match('/^[a-z0-9._\-]{4,30}$/', $user)) fail('Username must be 4 to 30 characters: letters, numbers, dot, dash or underscore (no spaces).');
    if (strlen($pass) < 8 || strlen($pass) > 72) fail('Password must be 8 to 72 characters.');
    $taken = run('SELECT 1 FROM admins WHERE username = ?', [$user])->fetchColumn()
          || run('SELECT 1 FROM students WHERE username = ?', [$user])->fetchColumn();
    if ($taken) fail('That username is already registered.');
    try {
        run('INSERT INTO students (full_name, username, password_hash, created_at) VALUES (?, ?, ?, ?)',
            [$name, $user, password_hash($pass, PASSWORD_DEFAULT), time()]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') fail('That username is already registered.');
        throw $e;
    }
    respond(['ok' => true]);

case 'login':
    need_post();
    $user = strtolower(text($in, 'username'));
    $pass = is_string($in['password'] ?? null) ? $in['password'] : '';
    $admin = run('SELECT * FROM admins WHERE username = ?', [$user])->fetch();
    if ($admin && password_verify($pass, $admin['password_hash'])) {
        sign_in('admin', (int)$admin['id'], 'CBA Administrator');
    } else {
        $s = run('SELECT * FROM students WHERE username = ?', [$user])->fetch();
        if (!$s || !password_verify($pass, $s['password_hash'])) fail('Incorrect username or password.', 401);
        sign_in('student', (int)$s['id'], $s['full_name']);
    }
    respond(['user' => ['role' => $_SESSION['role'], 'name' => $_SESSION['name']]]);

case 'logout':
    need_post();
    $_SESSION = [];
    session_destroy();
    respond(['ok' => true]);

// ---------- Student ----------
case 'status':
    $sid = need_role('student');
    close_expired();
    $list = run('SELECT status FROM attempts WHERE student_id = ?', [$sid])->fetchAll(PDO::FETCH_COLUMN);
    respond([
        'max' => MAX_ATTEMPTS,
        'used' => count($list),
        'in_progress' => in_array('in_progress', $list, true),
        'submitted' => count(array_keys($list, 'submitted', true)),
    ]);

case 'start': // starts a new attempt, or resumes the one still running
    need_post();
    $sid = need_role('student');
    close_expired();
    db()->beginTransaction();
    run('SELECT id FROM students WHERE id = ? FOR UPDATE', [$sid]);
    $a = run("SELECT * FROM attempts WHERE student_id = ? AND status = 'in_progress'", [$sid])->fetch(); // student row is already locked; locking attempts too could deadlock a class
    if (!$a) {
        $used = (int)run('SELECT COUNT(*) FROM attempts WHERE student_id = ?', [$sid])->fetchColumn();
        if ($used >= MAX_ATTEMPTS) { db()->rollBack(); fail('You have already used all your attempts.', 403); }
        $snapshot = [];
        foreach (run('SELECT * FROM questions ORDER BY id')->fetchAll() as $q) {
            $snapshot[] = ['id' => (int)$q['id'], 'text' => $q['question_text'],
                'options' => ['A' => $q['option_a'], 'B' => $q['option_b'], 'C' => $q['option_c'], 'D' => $q['option_d']],
                'key' => $q['correct_answer']];
        }
        if (!$snapshot) { db()->rollBack(); fail('The examination has no questions yet.'); }
        $now = time();
        run("INSERT INTO attempts (student_id, attempt_no, started_at, deadline, exam_snapshot, answers, total) VALUES (?, ?, ?, ?, ?, '{}', ?)",
            [$sid, $used + 1, $now, $now + EXAM_SECONDS, json_encode($snapshot), count($snapshot)]);
        $a = run('SELECT * FROM attempts WHERE id = ?', [db()->lastInsertId()])->fetch();
    }
    db()->commit();
    $questions = array_map(function ($q) { unset($q['key']); return $q; }, json_decode($a['exam_snapshot'], true)); // never send the key
    respond([
        'attempt_id' => (int)$a['id'], 'attempt_no' => (int)$a['attempt_no'], 'questions' => $questions,
        'answers' => (object)(json_decode($a['answers'], true) ?: []),
        'seconds_left' => max(0, (int)$a['deadline'] - time()),
    ]);

case 'save':   // autosave while answering
case 'submit':
    need_post();
    $sid = need_role('student');
    db()->beginTransaction();
    $a = locked_attempt((int)($in['attempt_id'] ?? 0), $sid);
    if ($a['status'] !== 'in_progress') { db()->commit(); respond(['finished' => true]); }
    $snapshot = json_decode($a['exam_snapshot'], true);
    $now = time();
    $deadline = (int)$a['deadline'];
    if ($now > $deadline + GRACE_SECONDS) { // too late: only what was saved in time counts
        finalize_attempt($a, json_decode($a['answers'], true) ?: [], 'auto', $deadline);
        db()->commit();
        respond(['finished' => true]);
    }
    $answers = clean_answers($in['answers'] ?? null, $snapshot);
    if ($action === 'save') {
        run('UPDATE attempts SET answers = ? WHERE id = ?', [json_encode((object)$answers), $a['id']]);
        db()->commit();
        respond(['finished' => false, 'seconds_left' => max(0, $deadline - $now)]);
    }
    $timeUp = $now >= $deadline - 3;
    if (!$timeUp && count($answers) < count($snapshot)) {
        db()->rollBack();
        if (!empty($in['auto'])) respond(['finished' => false, 'seconds_left' => $deadline - $now]);
        fail('Please answer all questions before submitting.');
    }
    finalize_attempt($a, $answers, $timeUp ? 'auto' : 'manual', min($now, $deadline));
    db()->commit();
    respond(['finished' => true]);

case 'scores':
    $sid = need_role('student');
    close_expired();
    $passing = passing_percent();
    $list = run("SELECT * FROM attempts WHERE student_id = ? AND status = 'submitted' ORDER BY attempt_no", [$sid])->fetchAll();
    respond(['attempts' => array_map(function ($a) use ($passing) { return describe_attempt($a, $passing); }, $list)]);

// ---------- Admin: examination ----------
case 'questions':
    need_role('admin');
    respond(['questions' => run('SELECT * FROM questions ORDER BY id')->fetchAll()]);

case 'question_save':
    need_post();
    need_role('admin');
    $values = [];
    foreach (['question_text', 'option_a', 'option_b', 'option_c', 'option_d'] as $f) {
        $v = text($in, $f);
        if ($v === '' || mb_strlen($v) > ($f === 'question_text' ? 2000 : 500)) fail('Fill in the question and all four choices (not too long).');
        $values[] = $v;
    }
    $key = text($in, 'correct_answer');
    if (!in_array($key, ['A', 'B', 'C', 'D'], true)) fail('Choose the correct answer.');
    $values[] = $key;
    $id = (int)($in['id'] ?? 0);
    if ($id) {
        $values[] = $id;
        run('UPDATE questions SET question_text = ?, option_a = ?, option_b = ?, option_c = ?, option_d = ?, correct_answer = ? WHERE id = ?', $values);
    } else {
        run('INSERT INTO questions (question_text, option_a, option_b, option_c, option_d, correct_answer) VALUES (?, ?, ?, ?, ?, ?)', $values);
    }
    respond(['ok' => true]);

case 'question_delete':
    need_post();
    need_role('admin');
    run('DELETE FROM questions WHERE id = ?', [(int)($in['id'] ?? 0)]);
    respond(['ok' => true]);

case 'recheck': // re-grade submitted attempts using the current answer key
    need_post();
    need_role('admin');
    close_expired();
    $keys = run('SELECT id, correct_answer FROM questions')->fetchAll(PDO::FETCH_KEY_PAIR);
    db()->beginTransaction();
    $changed = 0;
    foreach (run("SELECT * FROM attempts WHERE status = 'submitted' FOR UPDATE")->fetchAll() as $a) {
        $snapshot = json_decode($a['exam_snapshot'], true);
        foreach ($snapshot as &$q) { if (isset($keys[$q['id']])) $q['key'] = $keys[$q['id']]; }
        unset($q);
        $score = grade($snapshot, json_decode($a['answers'], true) ?: []);
        if ($score !== (int)$a['score']) $changed++;
        run('UPDATE attempts SET score = ?, exam_snapshot = ? WHERE id = ?', [$score, json_encode($snapshot), $a['id']]);
    }
    db()->commit();
    respond(['changed' => $changed]);

// ---------- Admin: scores ----------
case 'attempts':
    need_role('admin');
    close_expired();
    $passing = passing_percent();
    $out = [];
    foreach (run("SELECT a.*, s.full_name, s.username FROM attempts a JOIN students s ON s.id = a.student_id
                  WHERE a.status = 'submitted' ORDER BY s.full_name, s.id, a.attempt_no")->fetchAll() as $a) {
        $out[] = describe_attempt($a, $passing) + ['full_name' => $a['full_name'], 'username' => $a['username']];
    }
    respond(['attempts' => $out, 'passing' => $passing]);

case 'attempt_detail':
    need_role('admin');
    $a = run('SELECT * FROM attempts WHERE id = ?', [(int)($_GET['id'] ?? 0)])->fetch();
    if (!$a) fail('Attempt not found.', 404);
    respond(['questions' => json_decode($a['exam_snapshot'], true), 'answers' => (object)(json_decode($a['answers'], true) ?: [])]);

case 'score_save':
    need_post();
    need_role('admin');
    $a = run("SELECT * FROM attempts WHERE id = ? AND status = 'submitted'", [(int)($in['id'] ?? 0)])->fetch();
    if (!$a) fail('Attempt not found.', 404);
    $score = text($in, 'score'); // blank = return to the automatic score
    if ($score !== '' && (!ctype_digit($score) || (int)$score > (int)$a['total'])) fail('Score must be a whole number from 0 to ' . $a['total'] . '.');
    $remarks = text($in, 'remarks'); // blank = automatic PASSED / FAILED
    if (mb_strlen($remarks) > 100) fail('Remarks must be 100 characters or less.');
    $override = ($score === '' || (int)$score === (int)$a['score']) ? null : (int)$score;
    run('UPDATE attempts SET score_override = ?, remarks_override = ? WHERE id = ?', [$override, $remarks === '' ? null : $remarks, $a['id']]);
    respond(['ok' => true]);

case 'passing_save':
    need_post();
    need_role('admin');
    $p = (int)($in['passing'] ?? 0);
    if ($p < 1 || $p > 100) fail('Passing mark must be from 1 to 100.');
    run("UPDATE settings SET setting_value = ? WHERE setting_name = 'passing_percent'", [(string)$p]);
    respond(['ok' => true]);

// ---------- Admin: exam results ----------
case 'results':
    need_role('admin');
    close_expired();
    respond(live_report());

case 'report_save':
    need_post();
    need_role('admin');
    close_expired();
    $r = live_report();
    if (!$r['rows']) fail('There are no submitted examinations to save yet.');
    db()->beginTransaction();
    run('INSERT INTO reports (title, passing_percent, created_at) VALUES (?, ?, ?)', [$r['title'], $r['passing'], time()]);
    $id = (int)db()->lastInsertId();
    foreach ($r['rows'] as $row) {
        run('INSERT INTO report_rows (report_id, row_no, full_name, username, attempt1, attempt2, final_score, percentage, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $row['row_no'], $row['full_name'], $row['username'], $row['attempt1'], $row['attempt2'], $row['final_score'], $row['percentage'], $row['remarks']]);
    }
    db()->commit();
    respond(['id' => $id]);

case 'reports':
    need_role('admin');
    $list = run('SELECT id, created_at FROM reports ORDER BY id DESC')->fetchAll();
    respond(['reports' => array_map(function ($r) {
        return ['id' => (int)$r['id'], 'created' => date('M d, Y h:i A', (int)$r['created_at'])];
    }, $list)]);

case 'report':
    need_role('admin');
    respond(report_meta((int)($_GET['id'] ?? 0)));

case 'pdf':
    need_role('admin');
    close_expired();
    require __DIR__ . '/../private/pdf.php';
    $id = (int)($_GET['id'] ?? 0);
    $r = $id ? report_meta($id) : live_report();
    $pdf = results_pdf($r['title'], 'Generated: ' . $r['generated'] . '    Passing mark: ' . $r['passing'] . '%', $r['rows']);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="pretest-results-' . date('Ymd-His') . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;

default:
    fail('Unknown action.', 404);
}
