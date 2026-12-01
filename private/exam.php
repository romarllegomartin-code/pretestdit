<?php
// Exam, grading and results logic.

function grade(array $snapshot, array $answers): int
{
    $score = 0;
    foreach ($snapshot as $q) {
        if (($answers[$q['id']] ?? '') === $q['key']) $score++;
    }
    return $score;
}

// Keeps only valid letters for questions that belong to this attempt.
function clean_answers($input, array $snapshot): array
{
    $clean = [];
    if (!is_array($input)) return $clean;
    foreach ($snapshot as $q) {
        $a = $input[$q['id']] ?? null;
        if (in_array($a, ['A', 'B', 'C', 'D'], true)) $clean[$q['id']] = $a;
    }
    return $clean;
}

function finalize_attempt(array $attempt, array $answers, string $type, int $when): void
{
    $snapshot = json_decode($attempt['exam_snapshot'], true);
    run("UPDATE attempts SET status = 'submitted', submit_type = ?, submitted_at = ?, answers = ?, score = ?
         WHERE id = ? AND status = 'in_progress'",
        [$type, $when, json_encode((object)$answers), grade($snapshot, $answers), $attempt['id']]);
}

// Auto-submits attempts whose time ran out, even if the student's browser was closed.
function close_expired(): void
{
    $rows = run("SELECT * FROM attempts WHERE status = 'in_progress' AND deadline < ?", [time() - GRACE_SECONDS])->fetchAll();
    foreach ($rows as $a) {
        finalize_attempt($a, json_decode($a['answers'], true) ?: [], 'auto', (int)$a['deadline']);
    }
}

function passing_percent(): int
{
    return (int)run("SELECT setting_value FROM settings WHERE setting_name = 'passing_percent'")->fetchColumn();
}

// Adds the effective score, percentage and remarks to an attempt row.
function describe_attempt(array $a, int $passing): array
{
    $score = (int)($a['score_override'] ?? $a['score']);
    $total = (int)$a['total'];
    $percent = $total ? round($score * 100 / $total, 2) : 0;
    return [
        'id' => (int)$a['id'],
        'attempt_no' => (int)$a['attempt_no'],
        'score' => $score,
        'auto_score' => (int)$a['score'],
        'total' => $total,
        'percentage' => $percent,
        'remarks' => $a['remarks_override'] ?? ($percent >= $passing ? 'PASSED' : 'FAILED'),
        'score_edited' => $a['score_override'] !== null,
        'remarks_override' => $a['remarks_override'],
        'submit_type' => $a['submit_type'],
        'submitted' => date('M d, Y h:i A', (int)$a['submitted_at']),
    ];
}

// One row per student with at least one submitted attempt. Final score = the higher attempt.
function result_rows(): array
{
    $passing = passing_percent();
    $list = run("SELECT a.*, s.full_name, s.username FROM attempts a JOIN students s ON s.id = a.student_id
                 WHERE a.status = 'submitted' ORDER BY s.full_name, s.id, a.attempt_no")->fetchAll();
    $students = [];
    foreach ($list as $a) {
        $id = $a['student_id'];
        if (!isset($students[$id])) {
            $students[$id] = ['full_name' => $a['full_name'], 'username' => $a['username'], 'attempt1' => '-', 'attempt2' => '-', 'best' => null];
        }
        $d = describe_attempt($a, $passing);
        $students[$id]['attempt' . $d['attempt_no']] = $d['score'] . '/' . $d['total'];
        $best = $students[$id]['best'];
        if (!$best || $d['percentage'] > $best['percentage']) $students[$id]['best'] = $d;
    }
    $rows = [];
    foreach (array_values($students) as $i => $s) {
        $b = $s['best'];
        unset($s['best']);
        $rows[] = ['row_no' => $i + 1] + $s + [
            'final_score' => $b['score'] . '/' . $b['total'],
            'percentage' => $b['percentage'],
            'remarks' => $b['remarks'],
        ];
    }
    return $rows;
}
