<?php
require __DIR__.'/lesson-materials.php';
pupil_session();

$pupil = current_pupil();
$materialId = (string)($_GET['id'] ?? '');
if (isset($_GET['homework'])) {
    $assignmentId = (string)$_GET['homework'];
    if (isset($_GET['pupil'])) {
        $pupil = !empty($_SESSION['admin']) && is_file(data_dir().'/admin.hash')
            ? (pupils()[(string)$_GET['pupil']] ?? null)
            : null;
    }
    $assignment = $pupil['homework'][$assignmentId] ?? [];
    $photo = isset($_GET['attempt'])
        ? ($assignment['attempts'][(string)$_GET['attempt']]['photo'] ?? null)
        : ($assignment['submission']['photo'] ?? null);
    $material = $photo && $photo['id'] === $materialId ? $photo : null;
} else {
    $material = $pupil ? pupil_material($pupil, $materialId) : null;
}
session_write_close();

if ($material && isset($material['lesson_id'])) {
    $lesson = pupil_material($pupil, $material['lesson_id']);
    if (!$lesson || !is_lesson($lesson)) {
        $material = null;
    }
}

if (!$material || !in_array($material['type'], ['html', 'photo', 'file'], true)
    || !is_file($path = material_path($material['id']))) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Материал недоступен.');
}

if ($material['type'] === 'html') {
    // The student page can embed the lesson. Its scripts execute with an opaque origin.
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: no-referrer');
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: frame-ancestors 'self'; sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data: blob:; media-src data: blob:; font-src data:; connect-src 'none'; form-action 'none'; base-uri 'none'");
} elseif ($material['type'] === 'photo') {
    header('Content-Type: '.$material['mime']);
} else {
    $name = $material['filename'] ?? 'download';
    $fallback = preg_replace('/[^a-zA-Z0-9._ -]/u', '_', $name);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="'.$fallback.'"; filename*=UTF-8\'\''.rawurlencode($name));
}

readfile($path);
