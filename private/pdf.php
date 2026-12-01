<?php
// Small built-in PDF writer for the results table. Needs no extra library or internet.

function pdf_text(string $s): string
{
    $s = mb_convert_encoding($s, 'Windows-1252', 'UTF-8'); // keeps Ñ and similar letters
    return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $s);
}

function pdf_cell(float $x, float $y, string $s, int $size = 9, bool $bold = false): string
{
    return sprintf("BT /%s %d Tf %.2F %.2F Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, $x, $y, pdf_text($s));
}

function results_pdf(string $title, string $subtitle, array $rows): string
{
    // column => [label, width, max characters]; A4 landscape is 842 x 595 points
    $cols = [
        'row_no' => ['No.', 30, 5], 'full_name' => ['Full Name', 200, 34], 'username' => ['ID / Username', 120, 21],
        'attempt1' => ['Attempt 1', 62, 10], 'attempt2' => ['Attempt 2', 62, 10], 'final_score' => ['Final Score', 66, 10],
        'percentage' => ['Percent', 56, 9], 'remarks' => ['Remarks', 186, 30],
    ];
    $pages = array_chunk($rows, 20) ?: [[]];
    $streams = [];
    foreach ($pages as $p => $chunk) {
        $c = "0.04 0.12 0.27 rg\n";
        $c .= pdf_cell(30, 555, 'WEST CENTRAL COLLEGE OF ARTS AND SCIENCE INC.', 14, true);
        $c .= pdf_cell(30, 538, 'Lubao, Pampanga', 9);
        $c .= pdf_cell(30, 516, $title, 12, true);
        $c .= pdf_cell(30, 501, $subtitle, 9);
        $y = 472;
        $c .= "30 " . ($y - 7) . " 782 20 re f\n1 1 1 rg\n";
        $x = 30;
        foreach ($cols as $col) { $c .= pdf_cell($x + 4, $y, $col[0], 9, true); $x += $col[1]; }
        $c .= "0 0 0 rg\n0.7 G 0.5 w\n";
        foreach ($chunk as $row) {
            $y -= 20;
            $x = 30;
            foreach ($cols as $key => $col) {
                $value = (string)$row[$key];
                if ($key === 'percentage') $value = number_format((float)$value, 2) . '%';
                if (mb_strlen($value) > $col[2]) $value = mb_substr($value, 0, $col[2] - 3) . '...';
                $c .= pdf_cell($x + 4, $y, $value);
                $x += $col[1];
            }
            $c .= "30 " . ($y - 7) . " m 812 " . ($y - 7) . " l S\n";
        }
        if (!$rows) $c .= pdf_cell(34, $y - 20, 'No submitted examinations yet.');
        if ($p === count($pages) - 1) {
            $c .= pdf_cell(30, 38, 'Prepared by: ______________________      Noted by: ______________________', 9);
        }
        $c .= pdf_cell(740, 20, 'Page ' . ($p + 1) . ' of ' . count($pages), 8);
        $streams[] = $c;
    }

    $obj = [
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
    ];
    $kids = [];
    $n = 5;
    foreach ($streams as $s) {
        $obj[$n] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . ($n + 1) . ' 0 R >>';
        $obj[$n + 1] = '<< /Length ' . strlen($s) . " >>\nstream\n" . $s . "endstream";
        $kids[] = "$n 0 R";
        $n += 2;
    }
    $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    ksort($obj);

    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($obj as $i => $body) {
        $offsets[$i] = strlen($pdf);
        $pdf .= "$i 0 obj\n$body\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($obj) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $o) $pdf .= sprintf("%010d 00000 n \n", $o);
    return $pdf . "trailer\n<< /Size " . (count($obj) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
}
