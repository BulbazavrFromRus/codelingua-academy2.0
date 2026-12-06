<?php
require_once __DIR__.'/pupils.php';

function is_lesson(array $material): bool {
    return in_array($material['type'], ['html', 'link'], true);
}

function pupil_material(array $pupil, string $id): ?array {
    if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
        return null;
    }
    foreach ($pupil['materials'] as $material) {
        if ($material['id'] === $id) {
            return $material;
        }
    }
    return null;
}

function lesson_files(array $pupil, string $lessonId = ''): array {
    return array_filter($pupil['materials'], static fn($material) =>
        !is_lesson($material) && ($material['lesson_id'] ?? '') === $lessonId
    );
}

function material_url(array $material): string {
    return 'material.php?id='.rawurlencode($material['id']);
}

function material_path(string $id): string {
    return data_dir().'/pupil-'.$id;
}

function material_upload(array $file, string $type): array {
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Выберите файл.');
    }
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
        || ($file['size'] ?? 0) > 10 * 1024 * 1024) {
        throw new RuntimeException('Файл превышает лимит загрузки. Допустимо до 10 МБ с учётом настроек PHP.');
    }
    if ($error !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)) {
        throw new RuntimeException('Загрузка прервалась. Попробуйте ещё раз.');
    }

    $name = basename(str_replace('\\', '/', (string)$file['name']));
    if (!preg_match('/^[^\x00-\x1F\x7F]{1,255}$/uD', $name)) {
        throw new RuntimeException('Переименуйте файл и загрузите его снова.');
    }

    if ($type === 'html') {
        if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['html', 'htm'], true)) {
            throw new RuntimeException('Выберите файл с расширением .html или .htm.');
        }
        $mime = 'text/html';
    } elseif ($type === 'photo') {
        $mime = (@getimagesize($file['tmp_name']))['mime'] ?? '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Выберите фотографию JPEG, PNG или WebP.');
        }
    } else {
        $mime = 'application/octet-stream';
    }

    return ['filename' => $name, 'mime' => $mime];
}
