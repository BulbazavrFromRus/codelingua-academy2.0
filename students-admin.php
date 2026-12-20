<?php
require __DIR__.'/lesson-materials.php';
pupil_session();

if (empty($_SESSION['admin']) || !is_file(data_dir().'/admin.hash')) {
    header('Location: admin.php');
    exit;
}

$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$error = '';
$reviewHistory = ($_GET['history'] ?? '') === '1';
$reviewQueue = !$reviewHistory && ($_GET['review'] ?? '') === '1';
$selectedId = (string)($_GET['pupil'] ?? '');

function pupil_field(string $key, int $max = 200): string {
    $input = $_POST[$key] ?? '';
    $value = is_string($input) ? trim($input) : '';
    if ($value === '' || strlen($value) > $max) {
        throw new RuntimeException('Проверьте заполнение полей.');
    }
    return $value;
}

function pupil_form(string $action, string $id = ''): void {
    global $csrf;
    foreach (['csrf' => $csrf, 'action' => $action, 'id' => $id] as $key => $value) {
        echo '<input type="hidden" name="'.pe($key).'" value="'.pe($value).'">';
    }
}

function progress_phrases(string $field): array {
    $text = $_POST[$field] ?? '';
    if (!is_string($text) || strlen($text) > 40000 || !preg_match('//u', $text)) {
        throw new RuntimeException('Список фраз слишком длинный или содержит некорректный текст.');
    }

    $phrases = [];
    foreach (preg_split('/\R/u', $text) as $line) {
        $phrase = trim(preg_replace('/\h+/u', ' ', $line));
        if ($phrase === '') {
            continue;
        }
        if (strlen($phrase) > 160) {
            throw new RuntimeException('Запишите каждое слово или короткую фразу на отдельной строке.');
        }
        $key = strtolower(str_replace('’', "'", $phrase));
        $phrases[$key] ??= $phrase;
    }
    if (count($phrases) > 1000) {
        throw new RuntimeException('В одном списке может быть до 1000 слов и фраз.');
    }
    return $phrases;
}

function pupil_consent_record(): array {
    $received = $_POST['consent_received'] ?? '';
    $timezone = new DateTimeZone('Asia/Omsk');
    $date = is_string($received) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $received)
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $received, $timezone)
        : false;
    $today = new DateTimeImmutable('today', $timezone);
    if (!$date || $date->format('Y-m-d') !== $received || $date > $today) {
        throw new RuntimeException('Укажите дату получения согласия.');
    }
    $evidence = $_POST['consent_evidence'] ?? '';
    if (!is_string($evidence) || trim($evidence) === '' || strlen($evidence) > 500 || !preg_match('//u', $evidence)) {
        throw new RuntimeException('Укажите, где сохранено подтверждение согласия.');
    }
    return [
        'received' => $received,
        'evidence' => trim($evidence),
        'version' => '2026-12-18',
    ];
}

function pupil_consent_fields(): void { ?>
    <p class="hint">Сохраните ответ ученика или его законного представителя, когда согласие должен дать представитель. В поле ниже укажите, где найти подтверждение.</p>
    <label>Дата получения согласия<input type="date" name="consent_received" required></label>
    <label>Где сохранено подтверждение
        <input name="consent_evidence" maxlength="160" placeholder="Например, переписка в MAX от 18 декабря" required>
    </label>
<?php }

function add_pupil_material(string $pupilId, string $action): string {
    $material = ['id' => bin2hex(random_bytes(16)), 'title' => pupil_field('title')];
    $file = $_FILES['file'] ?? [];
    $path = null;
    $lessonId = (string)($_POST['lesson_id'] ?? '');

    if ($action === 'lesson') {
        $url = trim((string)($_POST['url'] ?? ''));
        if ($url !== '') {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                throw new RuntimeException('Выберите один источник урока: HTML-файл или ссылку.');
            }
            if (strlen($url) > 2000 || !filter_var($url, FILTER_VALIDATE_URL)
                || strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https') {
                throw new RuntimeException('Введите действующую HTTPS-ссылку.');
            }
            $material += ['type' => 'link', 'url' => $url];
        } else {
            $material['type'] = 'html';
        }
    } else {
        $material['type'] = (string)($_POST['type'] ?? '');
        if (!in_array($material['type'], ['photo', 'file'], true)) {
            throw new RuntimeException('Выберите тип вложения.');
        }
        if ($lessonId !== '') {
            $material['lesson_id'] = $lessonId;
        }
    }

    if ($material['type'] !== 'link') {
        $material += material_upload($file, $material['type']);
        $path = material_path($material['id']);
        if (!move_uploaded_file($file['tmp_name'], $path)) {
            throw new RuntimeException('Не удалось сохранить загруженный файл.');
        }
    }

    try {
        edit_pupils(static function (array &$pupils) use ($pupilId, $material, $lessonId, $action) {
            if (!isset($pupils[$pupilId])) {
                throw new RuntimeException('Ученик не найден.');
            }
            if ($action === 'attachment' && $lessonId !== '') {
                $lesson = pupil_material($pupils[$pupilId], $lessonId);
                if (!$lesson || !is_lesson($lesson)) {
                    throw new RuntimeException('Урок этого ученика не найден.');
                }
            }
            $pupils[$pupilId]['materials'][] = $material;
        });
    } catch (Throwable $exception) {
        if ($path !== null) {
            unlink($path);
        }
        throw $exception;
    }

    return $action === 'lesson' ? $material['id'] : $lessonId;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
            throw new RuntimeException('Запрос превышает лимит загрузки, установленный в PHP.');
        }
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Обновите страницу и повторите действие.');
        }

        $action = (string)($_POST['action'] ?? '');
        $selectedId = (string)($_POST['id'] ?? '');
        $lessonAnchor = '';
        if ($action === 'create') {
            $consent = pupil_consent_record();
            $login = strtolower(pupil_field('login', 40));
            if (!preg_match('/^[a-z0-9_.-]{3,40}$/D', $login)) {
                throw new RuntimeException('Логин: от 3 до 40 латинских букв, цифр, точек, дефисов или подчёркиваний.');
            }
            $name = pupil_field('name');
            $hash = pupil_password();
            $selectedId = bin2hex(random_bytes(16));
            edit_pupils(static function (array &$pupils) use ($selectedId, $login, $name, $hash, $consent) {
                foreach ($pupils as $pupil) {
                    if ($pupil['login'] === $login) {
                        throw new RuntimeException('Логин занят.');
                    }
                }
                $pupils[$selectedId] = [
                    'login' => $login, 'name' => $name, 'hash' => $hash,
                    'version' => bin2hex(random_bytes(16)), 'blocked' => false, 'materials' => [],
                    'data_consent' => $consent
                ];
            });
        } elseif ($action === 'pupil_name') {
            $name = pupil_field('name');
            if (!preg_match('//u', $name)) {
                throw new RuntimeException('Проверьте имя и фамилию.');
            }
            edit_pupils(static function (array &$pupils) use ($selectedId, $name) {
                if (!isset($pupils[$selectedId])) {
                    throw new RuntimeException('Ученик не найден.');
                }
                $pupils[$selectedId]['name'] = $name;
            });
        } elseif ($action === 'consent_record') {
            $consent = pupil_consent_record();
            edit_pupils(static function (array &$pupils) use ($selectedId, $consent) {
                if (!isset($pupils[$selectedId])) {
                    throw new RuntimeException('Ученик не найден.');
                }
                if (!empty($pupils[$selectedId]['data_consent'])) {
                    throw new RuntimeException('Подтверждение уже сохранено.');
                }
                $pupils[$selectedId]['data_consent'] = $consent;
            });
        } elseif (in_array($action, ['lesson', 'attachment'], true)) {
            $lessonAnchor = add_pupil_material($selectedId, $action);
        } elseif ($action === 'learning_progress') {
            $summary = $_POST['progress_summary'] ?? '';
            if (!is_string($summary) || strlen($summary) > 1200 || !preg_match('//u', $summary)) {
                throw new RuntimeException('Сократите запись о занятии.');
            }
            $summary = trim($summary);
            $mastered = progress_phrases('progress_mastered');
            $review = array_diff_key(progress_phrases('progress_review'), $mastered);
            $expected = (string)($_POST['progress_version'] ?? '');
            edit_pupils(static function (array &$pupils) use ($selectedId, $summary, $mastered, $review, $expected) {
                if (!isset($pupils[$selectedId])) {
                    throw new RuntimeException('Ученик не найден.');
                }
                $previous = $pupils[$selectedId]['learning_progress'] ?? [];
                if (!hash_equals($previous['version'] ?? '', $expected)) {
                    throw new RuntimeException('Прогресс уже изменился. Проверьте свежие данные перед сохранением.');
                }
                $update = ['summary' => $summary, 'mastered' => array_values($mastered), 'review' => array_values($review)];
                if ($update === array_intersect_key($previous, $update)) {
                    return;
                }
                $update['gain'] = max(0, count($mastered) - count($previous['mastered'] ?? []));
                $update['version'] = bin2hex(random_bytes(16));
                $pupils[$selectedId]['learning_progress'] = $update;
            });
        } elseif ($action === 'meeting_url') {
            $meetingUrl = trim((string)($_POST['meeting_url'] ?? ''));
            if ($meetingUrl !== '') {
                $parts = parse_url($meetingUrl);
                if (strlen($meetingUrl) > 2000 || !filter_var($meetingUrl, FILTER_VALIDATE_URL)
                    || strtolower($parts['scheme'] ?? '') !== 'https'
                    || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
                    throw new RuntimeException('Вставьте полную ссылку, начинающуюся с https://.');
                }
            }
            $meetingStart = isset($_POST['meeting_start']) ? trim((string)$_POST['meeting_start']) : null;
            $meetingTitle = isset($_POST['meeting_title']) ? trim((string)$_POST['meeting_title']) : null;
            if ($meetingStart !== null && $meetingStart !== '' && !lesson_start($meetingStart)) {
                throw new RuntimeException('Укажите корректные дату и время урока.');
            }
            if ($meetingTitle !== null && mb_strlen($meetingTitle) > 120) {
                throw new RuntimeException('Тема урока должна быть не длиннее 120 символов.');
            }
            edit_pupils(static function (array &$pupils) use ($selectedId, $meetingUrl, $meetingStart, $meetingTitle) {
                if (!isset($pupils[$selectedId])) {
                    throw new RuntimeException('Ученик не найден.');
                }
                if ($meetingUrl === '') {
                    unset($pupils[$selectedId]['meeting_url']);
                } else {
                    $pupils[$selectedId]['meeting_url'] = $meetingUrl;
                }
                foreach (['meeting_start' => $meetingStart, 'meeting_title' => $meetingTitle] as $field => $value) {
                    if ($value === '') {
                        unset($pupils[$selectedId][$field]);
                    } elseif ($value !== null) {
                        $pupils[$selectedId][$field] = $value;
                    }
                }
            });
        } elseif ($action === 'homework_review') {
            $assignmentId = pupil_field('assignment_id', 32);
            $revision = pupil_field('revision', 32);
            $decision = $_POST['decision'] ?? '';
            $comment = trim((string)($_POST['comment'] ?? ''));
            if (!in_array($decision, ['accepted', 'returned'], true)) {
                throw new RuntimeException('Выберите решение по работе.');
            }
            if ($decision === 'returned' && $comment === '') {
                throw new RuntimeException('Напишите, что ученику нужно исправить.');
            }
            if (strlen($comment) > 12000 || !preg_match('//u', $comment)) {
                throw new RuntimeException('Сократите комментарий.');
            }
            edit_pupils(static function (array &$pupils) use ($selectedId, $assignmentId, $revision, $decision, $comment, $reviewQueue) {
                $submission = $pupils[$selectedId]['homework'][$assignmentId]['submission'] ?? null;
                if (!$submission || $submission['revision'] !== $revision
                    || ($reviewQueue && homework_status($submission) !== 'pending')) {
                    throw new RuntimeException('Работа или её статус изменились. Обновите страницу перед проверкой.');
                }
                remember_homework_review($pupils[$selectedId], $assignmentId);
                $submission['status'] = $decision;
                $submission['revision'] = bin2hex(random_bytes(16));
                if ($comment === '') {
                    unset($submission['comment']);
                } else {
                    $submission['comment'] = $comment;
                }
                $pupils[$selectedId]['homework'][$assignmentId]['submission'] = $submission;
                remember_homework_review($pupils[$selectedId], $assignmentId, time());
            });
        } elseif (in_array($action, ['homework_add', 'homework_edit', 'homework_remove'], true)) {
            $assignmentId = pupil_field('assignment_id', 32);
            if (!preg_match('/^[a-f0-9]{32}$/D', $assignmentId)) {
                throw new RuntimeException('Задание не найдено.');
            }
            $assignment = null;
            if ($action !== 'homework_remove') {
                $date = pupil_field('due_date', 10);
                $due = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                if (!$due || $due->format('Y-m-d') !== $date || $date < '0001-01-01') {
                    throw new RuntimeException('Укажите корректный срок сдачи.');
                }
                $assignment = ['due_date' => $date, 'instructions' => pupil_field('instructions', 20000)];
            }
            $removedPhotoIds = [];
            edit_pupils(static function (array &$pupils) use ($selectedId, $assignmentId, $assignment, $action, &$removedPhotoIds) {
                if (!isset($pupils[$selectedId])) {
                    throw new RuntimeException('Ученик не найден.');
                }
                $homework = &$pupils[$selectedId]['homework'];
                if ($action !== 'homework_add' && !isset($homework[$assignmentId])) {
                    throw new RuntimeException('Задание не найдено.');
                }
                if ($action !== 'homework_add') {
                    remember_homework_review($pupils[$selectedId], $assignmentId);
                }
                if ($action === 'homework_remove') {
                    $assignmentToRemove = $homework[$assignmentId];
                    $submissions = array_values($assignmentToRemove['attempts'] ?? []);
                    $submissions[] = $assignmentToRemove['submission'] ?? null;
                    foreach ($submissions as $submission) {
                        if (isset($submission['photo']['id'])) {
                            $removedPhotoIds[$submission['photo']['id']] = true;
                        }
                    }
                    unset($homework[$assignmentId]);
                } elseif ($action === 'homework_edit') {
                    $homework[$assignmentId] = $assignment + $homework[$assignmentId];
                } else {
                    $homework[$assignmentId] ??= $assignment;
                }
            });
            foreach (array_keys($removedPhotoIds) as $photoId) {
                if (is_file($path = material_path($photoId))) {
                    unlink($path);
                }
            }
        } else {
            edit_pupils(static function (array &$pupils) use ($action, $selectedId, &$lessonAnchor) {
                if (!isset($pupils[$selectedId])) {
                    throw new RuntimeException('Ученик не найден.');
                }
                $pupil = &$pupils[$selectedId];
                switch ($action) {
                    case 'password':
                        $pupil['hash'] = pupil_password();
                        $pupil['version'] = bin2hex(random_bytes(16));
                        break;
                    case 'toggle':
                        $pupil['blocked'] = !$pupil['blocked'];
                        $pupil['version'] = bin2hex(random_bytes(16));
                        break;
                    case 'remove':
                        $id = (string)($_POST['mid'] ?? '');
                        $material = pupil_material($pupil, $id);
                        if (!$material) {
                            throw new RuntimeException('Материал не найден.');
                        }
                        $lessonAnchor = $material['lesson_id'] ?? '';
                        $pupil['materials'] = array_values(array_filter(
                            $pupil['materials'],
                            static fn($item) => $item['id'] !== $id && ($item['lesson_id'] ?? '') !== $id
                        ));
                        break;
                    default:
                        throw new RuntimeException('Неизвестное действие.');
                }
            });
        }

        $_SESSION['pupil_admin_notice'] = $action === 'homework_review'
            ? ($decision === 'accepted' ? 'Работа принята.' : 'Работа возвращена на доработку.')
            : 'Изменения сохранены.';
        $location = 'students-admin.php?pupil='.rawurlencode($selectedId);
        if ($action === 'meeting_url') {
            $_SESSION['pupil_admin_notice'] = 'Ближайший урок сохранён.';
            $location .= '#meeting';
        } elseif ($action === 'pupil_name') {
            $_SESSION['pupil_admin_notice'] = 'Имя и фамилия сохранены.';
            $location .= '#pupil-name';
        } elseif ($action === 'consent_record') {
            $_SESSION['pupil_admin_notice'] = 'Подтверждение согласия сохранено.';
            $location .= '#data-consent';
        } elseif ($action === 'learning_progress') {
            $_SESSION['pupil_admin_notice'] = 'Прогресс сохранён.';
            $location .= '#learning-progress';
        } elseif ($reviewQueue && $action === 'homework_review') {
            $location = 'students-admin.php?review=1';
        } elseif ($lessonAnchor !== '') {
            $location .= '#lesson-'.rawurlencode($lessonAnchor);
        } elseif (str_starts_with($action, 'homework_')) {
            $location .= '#homework';
        }
        header('Location: '.$location, true, 303);
        exit;
    } catch (Throwable $exception) {
        $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Не удалось сохранить изменения.';
    }
}

$notice = $_SESSION['pupil_admin_notice'] ?? '';
unset($_SESSION['pupil_admin_notice']);
$pupils = pupils();
$selected = $pupils[$selectedId] ?? null;
$pending = $reviewQueue ? iterator_to_array(pending_homework($pupils), false) : [];
$historyFilters = ['' => 'Все решения', 'accepted' => 'Принятые', 'returned' => 'На доработку', 'reviewed' => 'Проверено ранее'];
$historyFilter = (string)($_GET['status'] ?? '');
if (!isset($historyFilters[$historyFilter])) {
    $historyFilter = '';
}
$history = $reviewHistory ? homework_review_history($pupils, $historyFilter) : [];
$title = $reviewHistory ? 'История домашних работ' : ($reviewQueue ? 'На проверку' : ($selected['name'] ?? 'Ученики и уроки'));


function homework_review_form(string $pupilId, string $assignmentId, array $submission): void { ?>
    <h3>Ответ ученика</h3>
    <?php if ($submission['text'] !== ''): ?><p class="homework-answer"><?=pe($submission['text'])?></p><?php endif; ?>
    <?php if ($submission['photo']): ?>
        <?php $photoUrl = homework_photo_url($assignmentId, $submission['photo'], $pupilId); ?>
        <a href="<?=pe($photoUrl)?>" target="_blank" rel="noopener"><img class="homework-photo" src="<?=pe($photoUrl)?>" alt="Фото ответа ученика" loading="lazy"></a>
    <?php endif; ?>
    <form method="post">
        <?php pupil_form('homework_review', $pupilId); ?>
        <input type="hidden" name="assignment_id" value="<?=pe($assignmentId)?>">
        <input type="hidden" name="revision" value="<?=pe($submission['revision'])?>">
        <label>Комментарий ученику<textarea name="comment" maxlength="3000" aria-describedby="review-hint-<?=pe($assignmentId)?>"><?=pe($submission['comment'] ?? '')?></textarea></label>
        <p class="hint" id="review-hint-<?=pe($assignmentId)?>">При возврате напишите, что нужно исправить.</p>
        <div class="teacher-actions">
            <button type="submit" name="decision" value="accepted">Принять работу</button>
            <button type="submit" class="danger" name="decision" value="returned">Вернуть на доработку</button>
        </div>
    </form>
<?php }

function attachment_form(string $pupilId, string $lessonId = ''): void { ?>
    <form method="post" enctype="multipart/form-data">
        <?php pupil_form('attachment', $pupilId); ?>
        <input type="hidden" name="lesson_id" value="<?=pe($lessonId)?>">
        <label>Название вложения<input name="title" required maxlength="200"></label>
        <label>Как показать вложение
            <select name="type">
                <option value="file">Файл для скачивания</option>
                <option value="photo">Фото с предпросмотром</option>
            </select>
        </label>
        <label>Файл до 10 МБ<input type="file" name="file" required></label>
        <button>Прикрепить</button>
    </form>
<?php }

function remove_material_form(string $pupilId, string $id, string $label): void { ?>
    <form method="post">
        <?php pupil_form('remove', $pupilId); ?>
        <input type="hidden" name="mid" value="<?=pe($id)?>">
        <button class="danger"><?=pe($label)?></button>
    </form>
<?php } ?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?=pe($title)?></title>
    <link rel="stylesheet" href="css/admin.css?v=4">
<link rel="stylesheet" href="css/legal.css?v=1">
</head>
<body>
<main>
    <nav class="teacher-actions">
        <a href="admin.php">← Панель преподавателя</a>
        <a href="students-admin.php">Все ученики</a>
        <?php if (!$reviewQueue): ?><a href="students-admin.php?review=1">На проверку</a><?php endif; ?>
        <?php if (!$reviewHistory): ?><a href="students-admin.php?history=1">История домашних работ</a><?php endif; ?>
    </nav>
    <h1><?=pe($title)?></h1>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?=pe($error)?></p><?php endif; ?>
    <?php if ($notice !== ''): ?><p role="status"><?=pe($notice)?></p><?php endif; ?>

    <?php if ($reviewHistory): ?>
        <nav class="teacher-actions homework-filters" aria-label="Фильтр истории">
            <?php foreach ($historyFilters as $status => $label): ?>
                <a href="students-admin.php?history=1<?= $status !== '' ? '&amp;status='.pe($status) : '' ?>"<?= $status === $historyFilter ? ' aria-current="page"' : '' ?>><?=pe($label)?></a>
            <?php endforeach; ?>
        </nav>
        <?php if (!$history): ?>
            <p>В этом разделе пока нет решений по домашним работам.</p>
        <?php else: ?>
            <div class="homework-queue homework-history">
                <?php foreach ($history as $entry): ?>
                    <section>
                        <div class="teacher-actions history-heading">
                            <h2><?=pe($entry['pupil_name'])?></h2>
                            <strong class="history-status history-<?=pe($entry['status'])?>"><?=pe(homework_status_label($entry['status']))?></strong>
                        </div>
                        <p>Срок сдачи: <?=pe(homework_date($entry))?></p>
                        <?php if ($entry['reviewed_at'] !== null): ?>
                            <?php $reviewedAt = (new DateTimeImmutable('@'.$entry['reviewed_at']))->setTimezone(new DateTimeZone('Asia/Omsk')); ?>
                            <p>Дата проверки: <time datetime="<?=pe($reviewedAt->format(DATE_ATOM))?>"><?=pe($reviewedAt->format('d.m.Y H:i'))?></time> (Омск)</p>
                        <?php endif; ?>
                        <details>
                            <summary>Условие задания</summary>
                            <p class="homework-answer"><?=pe($entry['instructions'])?></p>
                        </details>
                        <h3>Комментарий</h3>
                        <p class="homework-answer"><?= $entry['comment'] === '' ? 'Без комментария' : pe($entry['comment']) ?></p>
                        <?php if ($entry['assignment_exists']): ?>
                            <a href="students-admin.php?pupil=<?=pe(rawurlencode($entry['pupil_id']))?>#homework">К заданиям ученика →</a>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php elseif ($reviewQueue): ?>
        <?php if (!$pending): ?>
            <p>Нет домашних работ, ожидающих проверки.</p>
        <?php else: ?>
            <p>Ожидают проверки: <?=count($pending)?></p>
            <div class="homework-queue">
                <?php foreach ($pending as [$pupilId, $pupilName, $assignmentId, $assignment]): ?>
                    <section>
                        <h2><?=pe($pupilName)?></h2>
                        <p>Срок сдачи: <?=pe(homework_date($assignment))?></p>
                        <details>
                            <summary>Условие задания</summary>
                            <p class="homework-answer"><?=pe($assignment['instructions'])?></p>
                        </details>
                        <?php homework_review_form($pupilId, $assignmentId, $assignment['submission']); ?>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php elseif (!$selected): ?>
        <p>Выберите ученика, чтобы добавить уроки, домашние задания и файлы в его кабинет.</p>
        <div class="grid">
            <?php foreach ($pupils as $id => $pupil): ?>
                <section>
                    <h2><?=pe($pupil['name'])?></h2>
                    <p><?=pe($pupil['login'])?> · <?= $pupil['blocked'] ? 'Доступ заблокирован' : 'Доступ открыт' ?></p>
                    <a href="students-admin.php?pupil=<?=pe(rawurlencode($id))?>">Открыть кабинет ученика →</a>
                </section>
            <?php endforeach; ?>
        </div>
        <section class="panel">
            <h2>Новый ученик</h2>
            <p>Перед созданием кабинета отправьте <a href="student-consent.html" target="_blank" rel="noopener">текст согласия на обработку персональных данных</a> и получите подтверждение.</p>
            <form method="post">
                <?php pupil_form('create'); ?>
                <?php pupil_consent_fields(); ?>
                <label>Имя и фамилия<input name="name" maxlength="200" required></label>
                <label>Логин<input name="login" required autocomplete="off"></label>
                <label>Пароль<input name="password" type="password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
                <p class="hint">Используйте минимум 12 символов.</p>
                <button>Создать кабинет</button>
            </form>
        </section>
    <?php else: ?>
        <p>Логин: <?=pe($selected['login'])?> · <?= $selected['blocked'] ? 'Доступ заблокирован' : 'Доступ открыт' ?></p>
        <details class="panel settings" id="pupil-name"<?= ($action ?? '') === 'pupil_name' || $notice === 'Имя и фамилия сохранены.' ? ' open' : '' ?>>
            <summary>Имя и фамилия ученика</summary>
            <form method="post">
                <?php pupil_form('pupil_name', $selectedId); ?>
                <label>Имя и фамилия<input name="name" value="<?=pe($selected['name'])?>" maxlength="200" required></label>
                <button>Сохранить имя и фамилию</button>
            </form>
        </details>

        <details class="panel settings" id="data-consent"<?= ($action ?? '') === 'consent_record' || $notice === 'Подтверждение согласия сохранено.' ? ' open' : '' ?>>
            <summary>Согласие на обработку персональных данных</summary>
            <p><a href="student-consent.html" target="_blank" rel="noopener">Открыть текст согласия</a></p>
            <?php if (!empty($selected['data_consent'])): ?>
                <?php $dataConsent = $selected['data_consent']; ?>
                <p>Дата получения — <?=pe($dataConsent['received'])?>. Редакция текста — <?=pe($dataConsent['version'])?>.</p>
                <p>Подтверждение — <?=pe($dataConsent['evidence'])?>.</p>
            <?php else: ?>
                <p>Подтверждение ещё не сохранено в карточке. Если согласие получено, внесите фактическую дату и место хранения ответа.</p>
                <form method="post">
                    <?php pupil_form('consent_record', $selectedId); ?>
                    <?php pupil_consent_fields(); ?>
                    <button>Сохранить подтверждение</button>
                </form>
            <?php endif; ?>
        </details>

        <section class="panel" id="meeting">
            <h2>Ближайший урок</h2>
            <form method="post">
                <?php pupil_form('meeting_url', $selectedId); ?>
                <label>Тема урока
                    <input type="text" name="meeting_title" maxlength="120" value="<?=pe($selected['meeting_title'] ?? '')?>">
                </label>
                <label>Дата и время (МСК)
                    <input type="datetime-local" name="meeting_start" value="<?=pe($selected['meeting_start'] ?? '')?>">
                </label>
                <label>Ссылка для подключения
                    <input type="url" name="meeting_url" inputmode="url" maxlength="2000"
                           placeholder="https://meet.google.com/…" value="<?=pe($selected['meeting_url'] ?? '')?>">
                </label>
                <p class="hint">Тема, дата и ссылка появятся в начале кабинета ученика. Все поля можно оставлять пустыми.</p>
                <button>Сохранить урок</button>
            </form>
        </section>

        <?php $progress = $selected['learning_progress'] ?? []; ?>
        <details class="panel settings" id="learning-progress"<?= ($action ?? '') === 'learning_progress' || $notice === 'Прогресс сохранён.' ? ' open' : '' ?>>
            <summary>Прогресс на первом экране ученика</summary>
            <form method="post">
                <?php pupil_form('learning_progress', $selectedId); ?>
                <input type="hidden" name="progress_version" value="<?=pe($progress['version'] ?? '')?>">
                <label>Что получилось на занятии
                    <textarea name="progress_summary" rows="2" maxlength="300"
                              placeholder="Рассказал о вчерашнем дне в Past Simple"><?=pe($progress['summary'] ?? '')?></textarea>
                </label>
                <label>Освоенные слова и фразы
                    <textarea name="progress_mastered" rows="4" maxlength="40000"><?=pe(implode("\n", $progress['mastered'] ?? []))?></textarea>
                </label>
                <label>Слова и фразы для повторения
                    <textarea name="progress_review" rows="4" maxlength="40000"><?=pe(implode("\n", $progress['review'] ?? []))?></textarea>
                </label>
                <p class="hint">Одно слово или фраза на строку. Фраза из списка освоенных автоматически уберётся из повторения.</p>
                <button>Сохранить прогресс</button>
            </form>
        </details>

        <details class="panel settings">
            <summary>Настройки доступа</summary>
            <form method="post">
                <?php pupil_form('toggle', $selectedId); ?>
                <button><?= $selected['blocked'] ? 'Разблокировать' : 'Заблокировать' ?></button>
            </form>
            <form method="post">
                <?php pupil_form('password', $selectedId); ?>
                <label>Новый пароль<input type="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
                <button>Сменить пароль</button>
            </form>
        </details>

        <section class="panel" id="homework">
            <h2>Домашние задания</h2>
            <form method="post">
                <?php pupil_form('homework_add', $selectedId); ?>
                <input type="hidden" name="assignment_id" value="<?=bin2hex(random_bytes(16))?>">
                <label>Срок сдачи<input type="date" name="due_date" required></label>
                <label>Что нужно сделать<textarea name="instructions" maxlength="5000" required></textarea></label>
                <button>Назначить задание</button>
            </form>
            <?php foreach (array_reverse($selected['homework'] ?? [], true) as $assignmentId => $assignment): ?>
                <?php $submission = $assignment['submission'] ?? null; ?>
                <?php $status = homework_status($submission); ?>
                <details<?= $status === 'pending' ? ' open' : '' ?>>
                    <summary>Задание до <?=pe(homework_date($assignment))?> · <?=pe(homework_status_label($status))?></summary>
                    <?php if ($submission): ?>
                        <?php homework_review_form($selectedId, $assignmentId, $submission); ?>
                    <?php endif; ?>
                    <form method="post">
                        <?php pupil_form('homework_edit', $selectedId); ?>
                        <input type="hidden" name="assignment_id" value="<?=pe($assignmentId)?>">
                        <label>Срок сдачи<input type="date" name="due_date" value="<?=pe($assignment['due_date'])?>" required></label>
                        <label>Что нужно сделать<textarea name="instructions" maxlength="5000" required><?=pe($assignment['instructions'])?></textarea></label>
                        <button>Сохранить задание</button>
                    </form>
                    <form method="post">
                        <?php pupil_form('homework_remove', $selectedId); ?>
                        <input type="hidden" name="assignment_id" value="<?=pe($assignmentId)?>">
                        <button class="danger">Убрать задание</button>
                    </form>
                </details>
            <?php endforeach; ?>
        </section>

        <section class="panel">
            <h2>Добавить урок</h2>
            <form method="post" enctype="multipart/form-data">
                <?php pupil_form('lesson', $selectedId); ?>
                <label>Тема урока<input name="title" required maxlength="200"></label>
                <p class="hint">Загрузите автономный HTML-файл до 10 МБ или вставьте HTTPS-ссылку, например с Netlify.</p>
                <label>HTML-файл<input type="file" name="file" accept=".html,.htm,text/html"></label>
                <label>Ссылка на урок<input name="url" type="url" placeholder="https://your-lesson.netlify.app"></label>
                <button>Добавить урок</button>
            </form>
        </section>

        <h2>Назначенные уроки</h2>
        <?php $lessons = array_filter($selected['materials'], 'is_lesson'); ?>
        <?php if (!$lessons): ?><p>Уроков пока нет.</p><?php endif; ?>
        <div class="material-list">
            <?php foreach (array_reverse($lessons) as $lesson): ?>
                <section id="lesson-<?=pe($lesson['id'])?>">
                    <h3><?=pe($lesson['title'])?></h3>
                    <p class="hint"><?= $lesson['type'] === 'html' ? 'HTML-урок' : 'Урок по ссылке' ?></p>
                    <?php foreach (lesson_files($selected, $lesson['id']) as $file): ?>
                        <div class="material-row">
                            <span><?=pe($file['title'])?></span>
                            <?php remove_material_form($selectedId, $file['id'], 'Убрать вложение'); ?>
                        </div>
                    <?php endforeach; ?>
                    <details>
                        <summary>Прикрепить фото или файл к уроку</summary>
                        <?php attachment_form($selectedId, $lesson['id']); ?>
                    </details>
                    <details>
                        <summary>Снять урок с публикации</summary>
                        <p class="hint">Урок и его вложения исчезнут из кабинета ученика.</p>
                        <?php remove_material_form($selectedId, $lesson['id'], 'Убрать урок и вложения'); ?>
                    </details>
                </section>
            <?php endforeach; ?>
        </div>

        <h2>Общие материалы ученика</h2>
        <section>
            <?php foreach (lesson_files($selected) as $file): ?>
                <div class="material-row">
                    <span><?=pe($file['title'])?></span>
                    <?php remove_material_form($selectedId, $file['id'], 'Убрать материал'); ?>
                </div>
            <?php endforeach; ?>
            <details>
                <summary>Добавить фото или файл вне урока</summary>
                <?php attachment_form($selectedId); ?>
            </details>
        </section>
    <?php endif; ?>
</main>
<footer class="legal-footer"><a href="privacy.html">Политика обработки персональных данных</a></footer>
</body>
</html>
