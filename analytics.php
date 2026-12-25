<?php
require_once __DIR__.'/storage.php';

const ANALYTICS_PAGES = [
    'home' => 'Главная',
    'student' => 'Кабинет ученика',
    'lesson' => 'Материалы урока',
    'interview' => 'Бесплатный материал',
];

const ANALYTICS_SOURCES = [
    'telegram' => 'Telegram',
    'search' => 'Поиск',
    'direct' => 'Прямой вход / без источника',
    'other' => 'Другие сайты и кампании',
    'unknown' => 'Источник не записан',
];

function analytics_today(): DateTimeImmutable {
    return new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow'));
}

function analytics_read(string $path): array {
    if (!is_file($path)) {
        return [];
    }
    return json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
}

function analytics_record(string $type, string $key, string $visitor = '', string $source = 'unknown'): void {
    $directory = data_dir();
    $lock = fopen($directory.'/analytics.lock', 'c+');
    if (!$lock || !flock($lock, LOCK_EX)) {
        if ($lock) fclose($lock);
        throw new RuntimeException('Analytics lock unavailable');
    }
    $temporary = null;
    try {
        $path = $directory.'/analytics.json';
        $days = analytics_read($path);
        $today = analytics_today();
        $date = $today->format('Y-m-d');
        $cutoff = $today->modify('-29 days')->format('Y-m-d');
        $days = array_filter($days, static fn(string $day): bool => $day >= $cutoff, ARRAY_FILTER_USE_KEY);
        $day = &$days[$date];
        if ($type === 'login') {
            $day['students'][hash('sha256', $key)] = true;
        } else {
            if ($visitor !== '') {
                $previousSource = $day['visitors'][$visitor] ?? null;
                if ($previousSource === null && count($day['visitors'] ?? []) < 10000) {
                    $day['visitors'][$visitor] = $source;
                } elseif (($previousSource === true || $previousSource === 'unknown') && $source !== 'unknown') {
                    $day['visitors'][$visitor] = $source;
                }
            }
            $field = $type === 'view' ? 'pages' : 'clicks';
            $day[$field][$key] = ($day[$field][$key] ?? 0) + 1;
        }
        $temporary = tempnam($directory, 'analytics-');
        if (!$temporary || file_put_contents($temporary, json_encode($days, JSON_THROW_ON_ERROR)) === false
            || !rename($temporary, $path)) {
            throw new RuntimeException('Analytics save failed');
        }
        $temporary = null;
    } finally {
        if ($temporary && is_file($temporary)) unlink($temporary);
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function analytics_report(): array {
    $days = analytics_read(data_dir().'/analytics.json');
    ksort($days);
    $today = analytics_today();
    $result = [];
    foreach ([1 => 'Сегодня', 7 => '7 дней', 30 => '30 дней'] as $length => $label) {
        $start = $today->modify('-'.($length - 1).' days')->format('Y-m-d');
        $end = $today->format('Y-m-d');
        $visitors = $students = $pages = [];
        $clicks = ['max' => 0, 'telegram' => 0];
        foreach ($days as $date => $day) {
            if ($date < $start || $date > $end) continue;
            foreach ($day['visitors'] ?? [] as $visitor => $source) {
                if (!isset($visitors[$visitor]) || $visitors[$visitor] === 'unknown') {
                    $visitors[$visitor] = is_string($source) && isset(ANALYTICS_SOURCES[$source]) ? $source : 'unknown';
                }
            }
            $students += $day['students'] ?? [];
            foreach ($day['pages'] ?? [] as $page => $count) {
                if (isset(ANALYTICS_PAGES[$page])) $pages[$page] = ($pages[$page] ?? 0) + $count;
            }
            foreach ($clicks as $channel => &$count) {
                $count += $day['clicks'][$channel] ?? 0;
            }
            unset($count);
        }
        arsort($pages);
        $sources = array_fill_keys(array_keys(ANALYTICS_SOURCES), 0);
        foreach ($visitors as $source) {
            $sources[$source]++;
        }
        $result[] = ['label' => $label, 'visitors' => count($visitors), 'students' => count($students),
            'pages' => $pages, 'clicks' => $clicks, 'sources' => $sources];
    }
    return $result;
}
