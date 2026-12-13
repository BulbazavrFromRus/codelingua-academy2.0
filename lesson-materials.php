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

function homework_photo_url(string $assignmentId, array $photo, string $pupilId = '', string $attempt = ''): string {
    $query = ['homework' => $assignmentId, 'id' => $photo['id']];
    if ($attempt !== '') {
        $query['attempt'] = $attempt;
    }
    if ($pupilId !== '') {
        $query['pupil'] = $pupilId;
    }
    return 'material.php?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

function submit_homework(string $assignmentId, string $revision, string $text, array $file, bool $removePhoto): void {
    if (!preg_match('/^[a-f0-9]{32}$/D', $assignmentId)) {
        throw new RuntimeException('Задание недоступно.');
    }
    if (strlen($text) > 20000 || !preg_match('//u', $text)) {
        throw new RuntimeException('Сократите текст ответа.');
    }

    $pupilId = $_SESSION['pupil'] ?? '';
    $version = $_SESSION['pupil_version'] ?? '';
    $newPhoto = null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $newPhoto = material_upload($file, 'photo') + ['id' => bin2hex(random_bytes(16)), 'type' => 'photo'];
    }
    $newPath = $newPhoto ? material_path($newPhoto['id']) : null;
    try {
        edit_pupils(static function (array &$pupils) use ($pupilId, $version, $assignmentId, $revision, $text, $file, $removePhoto, $newPhoto, $newPath) {
            $pupil = $pupils[$pupilId] ?? null;
            if (!$pupil || $pupil['blocked'] || !hash_equals($pupil['version'], $version)
                || !isset($pupil['homework'][$assignmentId])) {
                throw new RuntimeException('Задание недоступно.');
            }
            $previous = $pupil['homework'][$assignmentId]['submission'] ?? null;
            $status = homework_status($previous);
            if ($status === 'accepted') {
                throw new RuntimeException('Работа уже принята. Пересдача откроется, если преподаватель вернёт её на доработку.');
            }
            if (($previous['revision'] ?? '') !== $revision) {
                throw new RuntimeException('Ответ уже изменился. Обновите страницу и попробуйте снова.');
            }
            $photo = $newPhoto ?? ($removePhoto ? null : ($previous['photo'] ?? null));
            if ($text === '' && !$photo) {
                throw new RuntimeException('Напишите ответ или прикрепите фото.');
            }
            if ($previous && $text === $previous['text'] && $photo === ($previous['photo'] ?? null)) {
                if ($status === 'returned') {
                    throw new RuntimeException('Исправьте текст или прикрепите новое фото, чтобы пересдать работу.');
                }
                return;
            }
            if ($newPath && !move_uploaded_file($file['tmp_name'], $newPath)) {
                throw new RuntimeException('Фото не удалось сохранить. Попробуйте ещё раз.');
            }
            $assignment = &$pupils[$pupilId]['homework'][$assignmentId];
            if ($previous) {
                remember_homework_review($pupils[$pupilId], $assignmentId);
                $assignment['attempts'][$previous['revision']] = $previous;
            }
            $assignment['submission'] = [
                'text' => $text,
                'photo' => $photo,
                'revision' => bin2hex(random_bytes(16)),
                'status' => 'pending',
                'submitted_at' => time(),
            ];
        });
    } catch (Throwable $exception) {
        if ($newPath && is_file($newPath)) {
            unlink($newPath);
        }
        throw $exception;
    }
}
