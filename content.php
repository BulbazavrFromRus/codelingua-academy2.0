<?php
require __DIR__.'/storage.php'; header('Content-Type: application/javascript; charset=utf-8');header('Cache-Control: no-store');$d=content_data();$flags=JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE;echo 'CONFIG.reviews='.json_encode($d['reviews'],$flags).';window.lessonPhotos='.json_encode($d['photos'],$flags).';';
