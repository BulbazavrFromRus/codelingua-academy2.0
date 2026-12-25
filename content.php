<?php
require_once __DIR__.'/storage.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Cache-Control: no-store');
    $type = $_POST['type'] ?? null;
    $key = $_POST['key'] ?? null;
    $visitor = $_POST['visitor'] ?? '';
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin'
        || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 1024
        || !is_string($key) || !is_string($visitor)
        || ($visitor !== '' && !preg_match('/^[a-f0-9]{32}$/D', $visitor))) {
        http_response_code(400);
        exit;
    }
    require_once __DIR__.'/analytics.php';
    if (!(($type === 'view' && isset(ANALYTICS_PAGES[$key]))
        || ($type === 'click' && in_array($key, ['max', 'telegram'], true)))) {
        http_response_code(400);
        exit;
    }
    try {
        $source = $_POST['source'] ?? 'unknown';
        analytics_record($type, $key, $visitor,
            $type === 'view' && is_string($source) && isset(ANALYTICS_SOURCES[$source]) ? $source : 'unknown');
        http_response_code(204);
    } catch (Throwable) {
        http_response_code(503);
    }
    exit;
}
header('Content-Type: application/javascript; charset=utf-8');header('Cache-Control: no-store');$d=content_data();$flags=JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE;echo 'CONFIG.reviews='.json_encode($d['reviews'],$flags).';window.lessonPhotos='.json_encode($d['photos'],$flags).';';
