<?php
require __DIR__.'/lesson-materials.php';
pupil_session();

$csrf = $_SESSION['student_csrf'] ??= bin2hex(random_bytes(32));
$error = '';
$homeworkError = '';
$homeworkErrorId = '';
$homeworkDraft = '';
$notice = $_SESSION['student_homework_notice'] ?? '';
unset($_SESSION['student_homework_notice']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH']) && current_pupil()) {
        $error = 'Файл превышает лимит загрузки. Допустимо до 10 МБ.';
    } elseif (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $error = 'Обновите страницу.';
    } elseif (($_POST['action'] ?? '') === 'logout') {
        unset($_SESSION['pupil'], $_SESSION['pupil_version']);
        session_regenerate_id(true);
        header('Location: student.php', true, 303);
        exit;
    } elseif (($_POST['action'] ?? '') === 'request_free_lesson') {
        try {
            $id = (string)($_SESSION['pupil'] ?? '');
            $version = (string)($_SESSION['pupil_version'] ?? '');
            edit_pupils(static function (array &$pupils) use ($id, $version): void {
                $pupil = $pupils[$id] ?? null;
                if (!$pupil || $pupil['blocked'] || !hash_equals($pupil['version'], $version)) {
                    throw new RuntimeException('Войдите в кабинет и повторите действие.');
                }
                if (pending_free_lesson($pupil) !== null) {
                    throw new RuntimeException('Заявка уже ждёт подтверждения.');
                }
                if (pupil_points_balance($pupil) < FREE_LESSON_POINTS) {
                    throw new RuntimeException('Пока не хватает баллов на бесплатное занятие.');
                }
                $pupils[$id]['free_lesson_requests'][bin2hex(random_bytes(16))] = [
                    'status' => 'pending', 'points' => FREE_LESSON_POINTS,
                ];
            });
            header('Location: student.php#lesson-reward', true, 303);
            exit;
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
    } elseif (($_POST['action'] ?? '') === 'submit_homework') {
        $homeworkErrorId = (string)($_POST['assignment_id'] ?? '');
        $homeworkDraft = trim((string)($_POST['answer'] ?? ''));
        try {
            submit_homework($homeworkErrorId, (string)($_POST['revision'] ?? ''), $homeworkDraft, $_FILES['photo'] ?? [], isset($_POST['remove_photo']));
            $_SESSION['student_homework_notice'] = 'Домашняя работа отправлена.';
            header('Location: student.php#homework-'.$homeworkErrorId, true, 303);
            exit;
        } catch (RuntimeException $exception) {
            $homeworkError = $exception->getMessage();
        } catch (Throwable $exception) {
            $homeworkError = 'Ответ не удалось сохранить. Попробуйте ещё раз.';
        }
    } else {
        $login = strtolower(trim((string)($_POST['login'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $lock = fopen(data_dir().'/student-login.lock', 'c+');
        if (!$lock || !flock($lock, LOCK_EX)) {
            if ($lock) {
                fclose($lock);
            }
            $error = 'Вход временно недоступен. Попробуйте ещё раз.';
        } else {
            $last = (int)stream_get_contents($lock);
            $canAttempt = time() - $last >= 2;
            if ($canAttempt) {
                rewind($lock);
                ftruncate($lock, 0);
                fwrite($lock, (string)time());
            }
            flock($lock, LOCK_UN);
            fclose($lock);

            if ($canAttempt) {
                foreach (pupils() as $id => $pupil) {
                    if ($pupil['login'] === $login && !$pupil['blocked'] && password_verify($password, $pupil['hash'])) {
                        try {
                            require_once __DIR__.'/analytics.php';
                            analytics_record('login', (string)$id);
                        } catch (Throwable) {
                            // Analytics must not block a valid pupil login.
                        }
                        session_regenerate_id(true);
                        $_SESSION['pupil'] = $id;
                        $_SESSION['pupil_version'] = $pupil['version'];
                        unset($_SESSION['student_csrf']);
                        header('Location: student.php', true, 303);
                        exit;
                    }
                }
                $error = 'Неверный логин или пароль.';
            } else {
                $error = 'Повторите через несколько секунд.';
            }
        }
    }
}

$pupil = current_pupil();
$lessonRequested = isset($_GET['lesson']);
$lesson = $pupil && $lessonRequested ? pupil_material($pupil, (string)$_GET['lesson']) : null;
if ($lesson && !is_lesson($lesson)) {
    $lesson = null;
}
if ($pupil && $lessonRequested && !$lesson) {
    http_response_code(404);
}

function student_lesson_url(array $lesson): string {
    return 'student.php?lesson='.rawurlencode($lesson['id']);
}

function study_illustration(): void { ?>
    <div class="study-art" aria-hidden="true">
        <div class="study-orbit"></div>
        <div class="study-orbit study-orbit--inner"></div>
        <span class="study-spark study-spark--mint">✦</span>
        <span class="study-spark study-spark--lavender">✧</span>
        <div class="study-tile study-tile--english"><span>Aa</span><i></i><i></i></div>
        <div class="study-tile study-tile--math"><span>∑</span></div>
        <span class="study-spark study-spark--small">✦</span>
    </div>
<?php }

function show_materials(array $materials): void { ?>
    <div class="grid student-grid">
        <?php foreach ($materials as $material): ?>
            <section class="file-card student-card">
                <h3><?=pe($material['title'])?></h3>
                <?php if ($material['type'] === 'photo'): ?>
                    <img loading="lazy" src="<?=pe(material_url($material))?>" alt="<?=pe($material['title'])?>">
                <?php else: ?>
                    <a class="student-card-action" href="<?=pe(material_url($material))?>" download>Скачать файл <span aria-hidden="true">↓</span></a>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
<?php } ?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $lesson ? pe($lesson['title']).' · ' : '' ?>Кабинет ученика</title>
    <link rel="stylesheet" href="css/admin.css">
    <link rel="stylesheet" href="css/student.css?v=7">
    <link rel="stylesheet" href="css/new-year.css?v=4">
    <script src="js/new-year.js?v=5" defer></script>
<script src="js/analytics.js?v=1" defer></script>
</head>
<body class="student-page">
<header class="student-header">
    <nav class="student-shell" aria-label="Навигация по кабинету">
        <a class="student-brand" href="<?= $pupil ? 'student.php' : 'index.html' ?>">
            <span class="student-brand-mark" aria-hidden="true">&lt;/&gt;</span> CodeLingua
        </a>
        <div class="student-nav-actions">
            <?php if ($pupil && $lessonRequested): ?>
                <a class="student-nav-link" href="student.php">← Все уроки</a>
            <?php elseif (!$pupil): ?>
                <a class="student-nav-link" href="index.html">← На главную</a>
            <?php endif; ?>
            <?php if ($pupil): ?>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?=pe($csrf)?>">
                    <input type="hidden" name="action" value="logout">
                    <button class="student-logout">Выйти</button>
                </form>
            <?php endif; ?>
        </div>
    </nav>
</header>
<main class="student-shell student-main">
    <?php if (!$pupil): ?>
        <div class="student-login-layout">
            <section class="student-hero student-hero--login">
                <div class="student-hero-copy">
                    <p class="student-kicker">CodeLingua</p>
                    <h1>Кабинет ученика</h1>
                    <p>Ваши уроки и материалы для занятий в одном месте.</p>
                </div>
                <?php study_illustration(); ?>
            </section>
            <section class="student-card student-login">
                <h2>Вход в кабинет</h2>
                <?php if ($error !== ''): ?><p class="error" role="alert"><?=pe($error)?></p><?php endif; ?>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?=pe($csrf)?>">
                    <label>Логин<input name="login" required autocomplete="username"></label>
                    <label>Пароль<input type="password" name="password" required autocomplete="current-password"></label>
                    <button class="student-button student-button--primary">Войти</button>
                </form>
                <p class="student-muted">Нет доступа? Обратитесь к преподавателю.</p>
            </section>
        </div>
    <?php elseif ($lesson): ?>
        <section class="student-hero student-hero--compact">
            <div class="student-hero-copy">
                <p class="student-kicker">Урок</p>
                <h1><?=pe($lesson['title'])?></h1>
                <?php if ($lesson['type'] === 'link'): ?>
                    <a class="student-button student-button--mint" href="<?=pe($lesson['url'])?>" target="_blank" rel="noopener noreferrer">Открыть в новой вкладке <span aria-hidden="true">↗</span></a>
                <?php endif; ?>
            </div>
            <?php study_illustration(); ?>
        </section>
        <?php if ($lesson['type'] === 'html'): ?>
            <div class="lesson-viewer">
                <a class="student-button student-button--outline" href="<?=pe(material_url($lesson))?>" target="_blank" rel="noopener noreferrer">Открыть на весь экран <span aria-hidden="true">↗</span></a>
                <iframe src="<?=pe(material_url($lesson))?>" title="<?=pe($lesson['title'])?>" sandbox="allow-scripts"></iframe>
            </div>
        <?php endif; ?>
        <?php $files = lesson_files($pupil, $lesson['id']); ?>
        <?php if ($files): ?>
            <h2 class="student-section-title">Вложения к уроку</h2>
            <?php show_materials($files); ?>
        <?php endif; ?>
    <?php elseif ($lessonRequested): ?>
        <section class="student-card student-empty">
            <h1>Урок недоступен</h1>
            <p class="student-muted">Откройте список уроков, назначенных вам преподавателем.</p>
            <a class="student-button student-button--primary" href="student.php">К списку уроков</a>
        </section>
    <?php else: ?>
        <?php
        $lessons = array_reverse(array_filter($pupil['materials'], 'is_lesson'));
        $meetingUrl = $pupil['meeting_url'] ?? '';
        $meetingTitle = $pupil['meeting_title'] ?? '';
        $meetingStart = lesson_start($pupil['meeting_start'] ?? '');
        $meetingIsPast = $meetingStart && $meetingStart < new DateTimeImmutable('now');
        $homework = $pupil['homework'] ?? [];
        $toSubmit = homework_to_submit($homework);
        $nextAssignmentId = array_key_first($toSubmit);
        $nextAssignment = $toSubmit[$nextAssignmentId] ?? null;
        $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow'));
        ?>
        <section class="student-hero student-hero--dashboard">
            <div class="student-hero-copy">
                <p class="student-kicker">Кабинет ученика</p>
                <h1>Привет, <?=pe($pupil['name'])?>!</h1>
            </div>
            <div class="student-dashboard-overview">
                <section class="student-dashboard-panel">
                    <h2>Ближайший урок</h2>
                    <?php if (!$meetingIsPast && ($meetingStart || $meetingUrl !== '' || $meetingTitle !== '')): ?>
                        <?php if ($meetingTitle !== ''): ?><p><strong><?=pe($meetingTitle)?></strong></p><?php endif; ?>
                        <?php if ($meetingStart): ?>
                            <p><time datetime="<?=pe($meetingStart->format(DATE_ATOM))?>"><?=pe($meetingStart->format('d.m.Y · H:i'))?></time> МСК</p>
                        <?php else: ?>
                            <p>Время уточнит преподаватель.</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <p>Следующий урок пока не назначен.</p>
                    <?php endif; ?>
                    <?php if ($meetingUrl !== ''): ?>
                        <a class="student-button student-button--mint" href="<?=pe($meetingUrl)?>" target="_blank" rel="noopener noreferrer">Подключиться к уроку <span aria-hidden="true">↗</span></a>
                    <?php endif; ?>
                    <?php if ($lessons): ?>
                        <a class="student-dashboard-link" href="<?=pe(student_lesson_url($lessons[0]))?>">Последний добавленный материал <span aria-hidden="true">→</span></a>
                    <?php endif; ?>
                </section>
                <section class="student-dashboard-panel">
                    <h2>Что нужно сдать</h2>
                    <?php if ($nextAssignment): ?>
                        <p>
                            <?php if ($nextAssignment['due_date'] < $today->format('Y-m-d')): ?><strong>Срок прошёл.</strong> <?php endif; ?>
                            Сдать до <time datetime="<?=pe($nextAssignment['due_date'])?>"><?=pe(homework_date($nextAssignment))?></time>
                        </p>
                        <?php if (homework_status($nextAssignment['submission'] ?? null) === 'returned'): ?>
                            <p><strong>На доработку</strong></p>
                        <?php endif; ?>
                        <p class="student-dashboard-excerpt"><?=pe($nextAssignment['instructions'])?></p>
                        <a class="student-button student-button--mint" href="#homework-<?=pe($nextAssignmentId)?>">Открыть задание <span aria-hidden="true">→</span></a>
                        <?php if (count($toSubmit) > 1): ?>
                            <a class="student-dashboard-link" href="#student-homework-list">Всего к сдаче · <?=count($toSubmit)?></a>
                        <?php endif; ?>
                    <?php else: ?>
                        <p>Сейчас нет заданий, которые нужно сдать.</p>
                    <?php endif; ?>
                </section>
            </div>
            <?php
            $balance = pupil_points_balance($pupil);
            $requests = $pupil['free_lesson_requests'] ?? [];
            $lastRequest = end($requests);
            ?>
            <section class="student-dashboard-panel" id="lesson-reward">
                <h2>Баллы до бесплатного занятия</h2>
                <p><strong><?= $balance ?> из <?= FREE_LESSON_POINTS ?> баллов</strong></p>
                <progress value="<?= min($balance, FREE_LESSON_POINTS) ?>" max="<?= FREE_LESSON_POINTS ?>" aria-label="Прогресс до бесплатного занятия"></progress>
                <p>+<?= HOMEWORK_POINTS ?> баллов за домашку, сданную вовремя и принятую преподавателем.</p>
                <?php if (pending_free_lesson($pupil) !== null): ?>
                    <p role="status">Заявка на бесплатное занятие ждёт подтверждения. Баллы пока на твоём счёте.</p>
                <?php else: ?>
                    <?php if (($lastRequest['status'] ?? '') === 'confirmed'): ?>
                        <p role="status">Заявка подтверждена. Договорись с преподавателем о времени занятия.</p>
                    <?php elseif (($lastRequest['status'] ?? '') === 'declined'): ?>
                        <p role="status">Преподаватель отклонил заявку. Баллы остались на твоём счёте.</p>
                    <?php endif; ?>
                    <?php if ($balance >= FREE_LESSON_POINTS): ?>
                        <form method="post" action="student.php#lesson-reward">
                            <input type="hidden" name="csrf" value="<?=pe($csrf)?>">
                            <button class="student-button student-button--mint" type="submit" name="action" value="request_free_lesson">Получить бесплатное занятие</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
            <?php
            $progress = $pupil['learning_progress'] ?? [];
            $masteredCount = count($progress['mastered'] ?? []);
            $toReview = $progress['review'] ?? [];
            $summary = $progress['summary'] ?? '';
            ?>
            <div class="student-progress">
                <h2>Твой прогресс</h2>
                <?php if ($summary !== '' || $masteredCount || $toReview): ?>
                    <?php if ($masteredCount || $toReview): ?>
                        <div class="student-progress-total">
                            <span class="student-progress-label">Слова и фразы</span>
                            <strong><?= $masteredCount ?></strong> освоено
                            <?php if (!empty($progress['gain'])): ?>
                                <span class="student-progress-gain">+<?= (int)$progress['gain'] ?> за последнее обновление</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($summary !== ''): ?>
                        <p><?=pe($summary)?></p>
                    <?php endif; ?>
                    <?php if ($toReview): ?>
                        <details>
                            <summary>На повторении · <?=count($toReview)?></summary>
                            <ul lang="en">
                                <?php foreach ($toReview as $phrase): ?>
                                    <li><?=pe($phrase)?></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                <?php else: ?>
                    <p>Здесь появятся твои результаты после занятия.</p>
                <?php endif; ?>
            </div>
        </section>
        <h2 class="student-section-title" id="student-homework-list">Домашние задания</h2>
        <?php if ($notice !== ''): ?><p role="status"><?=pe($notice)?></p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="error" role="alert"><?=pe($error)?></p><?php endif; ?>
        <?php if ($homeworkError !== ''): ?><p class="error" role="alert"><?=pe($homeworkError)?></p><?php endif; ?>
        <?php
        $homework = array_reverse($homework, true);
        $reviewsByAssignment = [];
        foreach ($pupil['homework_review_history'] ?? [] as $revision => $review) {
            $reviewsByAssignment[$review['assignment_id']][$revision] = $review;
        }
        ?>
        <?php if ($homework): ?>
            <div class="grid student-grid">
                <?php foreach ($homework as $assignmentId => $assignment): ?>
                    <?php
                    $submission = $assignment['submission'] ?? null;
                    $status = homework_status($submission);
                    $attempts = array_reverse($assignment['attempts'] ?? [], true);
                    $reviews = array_reverse($reviewsByAssignment[$assignmentId] ?? [], true);
                    // Each archived answer already contains its latest review.
                    $otherReviews = array_diff_key($reviews, $attempts);
                    unset($otherReviews[$submission['revision'] ?? '']);
                    ?>
                    <section class="student-card student-homework" id="homework-<?=pe($assignmentId)?>">
                        <h3>Сдать до <time datetime="<?=pe($assignment['due_date'])?>"><?=pe(homework_date($assignment))?></time></h3>
                        <p><?=pe($assignment['instructions'])?></p>
                        <p><strong>Статус: <?=pe(homework_status_label($status))?></strong></p>
                        <?php if ($submission): ?>
                            <?php if ($status === 'accepted' && $submission['text'] !== ''): ?>
                                <p><?=pe($submission['text'])?></p>
                            <?php endif; ?>
                            <?php if ($submission['photo']): ?>
                                <a href="<?=pe(homework_photo_url($assignmentId, $submission['photo']))?>" target="_blank" rel="noopener">Открыть прикреплённое фото</a>
                            <?php endif; ?>
                            <?php if (isset($submission['comment'])): ?>
                                <div class="homework-feedback">
                                    <strong>Комментарий преподавателя</strong>
                                    <p><?=pe($submission['comment'])?></p>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($status !== 'accepted'): ?>
                        <?php if ($status === 'returned'): ?><p>Исправь ответ по комментарию и отправь его снова.</p><?php endif; ?>
                        <form method="post" action="student.php#homework-<?=pe($assignmentId)?>" enctype="multipart/form-data">
                            <input type="hidden" name="csrf" value="<?=pe($csrf)?>">
                            <input type="hidden" name="action" value="submit_homework">
                            <input type="hidden" name="assignment_id" value="<?=pe($assignmentId)?>">
                            <input type="hidden" name="revision" value="<?=pe($submission['revision'] ?? '')?>">
                            <label>Твой ответ<textarea name="answer" maxlength="5000" rows="3"><?=pe($homeworkErrorId === $assignmentId ? $homeworkDraft : ($submission['text'] ?? ''))?></textarea></label>
                            <label>Фото до 10 МБ<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
                            <?php if (!empty($submission['photo'])): ?>
                                <label><input type="checkbox" name="remove_photo"> Убрать прикреплённое фото</label>
                            <?php endif; ?>
                            <button class="student-button student-button--primary"><?= $status === 'returned' ? 'Пересдать задание' : ($submission ? 'Отправить обновлённый ответ' : 'Сдать задание') ?></button>
                        </form>
                        <?php endif; ?>
                        <?php if ($attempts || $otherReviews): ?>
                            <details class="homework-attempts">
                                <summary>История попыток</summary>
                                <?php foreach ($attempts as $revision => $attempt): ?>
                                    <div class="homework-attempt">
                                        <p><strong>Предыдущий ответ · <?=pe(homework_status_label(homework_status($attempt)))?></strong></p>
                                        <?php if (isset($attempt['submitted_at'])): ?>
                                            <?php $sent = (new DateTimeImmutable('@'.$attempt['submitted_at']))->setTimezone(new DateTimeZone('Asia/Omsk')); ?>
                                            <p class="student-muted">Отправлен <time datetime="<?=pe($sent->format(DATE_ATOM))?>"><?=pe($sent->format('d.m.Y H:i'))?></time> (Омск)</p>
                                        <?php endif; ?>
                                        <?php if ($attempt['text'] !== ''): ?><p><?=pe($attempt['text'])?></p><?php endif; ?>
                                        <?php if ($attempt['photo']): ?>
                                            <a href="<?=pe(homework_photo_url($assignmentId, $attempt['photo'], '', $revision))?>" target="_blank" rel="noopener">Открыть фото предыдущего ответа</a>
                                        <?php endif; ?>
                                        <?php if (isset($attempt['comment'])): ?>
                                            <div class="homework-feedback">
                                                <strong>Комментарий преподавателя</strong>
                                                <p><?=pe($attempt['comment'])?></p>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                                <?php foreach ($otherReviews as $review): ?>
                                    <div class="homework-attempt">
                                        <p><strong>Предыдущее решение · <?=pe(homework_status_label($review['status']))?></strong></p>
                                        <?php if ($review['comment'] !== ''): ?><p><?=pe($review['comment'])?></p><?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </details>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="student-muted">Домашних заданий пока нет.</p>
        <?php endif; ?>
        <div class="student-section-heading">
            <h2 class="student-section-title">Мои уроки</h2>
            <?php if ($lessons): ?><span class="student-count">Всего: <?=count($lessons)?></span><?php endif; ?>
        </div>
        <?php if ($lessons): ?>
            <div class="grid student-grid">
                <?php foreach ($lessons as $item): ?>
                    <a class="student-card student-lesson-card" href="<?=pe(student_lesson_url($item))?>" aria-label="Открыть урок «<?=pe($item['title'])?>»">
                        <span class="student-lesson-icon<?= $item['type'] === 'link' ? ' student-lesson-icon--link' : '' ?>" aria-hidden="true"><?= $item['type'] === 'link' ? '↗' : '▤' ?></span>
                        <h3><?=pe($item['title'])?></h3>
                        <span class="student-card-action">Открыть урок <span aria-hidden="true">→</span></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <section class="student-card student-empty">
                <span class="student-lesson-icon" aria-hidden="true">▤</span>
                <h3>Уроков пока нет</h3>
                <p class="student-muted">Когда преподаватель назначит урок, его можно будет открыть здесь.</p>
            </section>
        <?php endif; ?>
        <?php $files = lesson_files($pupil); ?>
        <?php if ($files): ?>
            <h2 class="student-section-title">Общие материалы</h2>
            <?php show_materials($files); ?>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
