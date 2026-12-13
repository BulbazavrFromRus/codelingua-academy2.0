<?php
require_once __DIR__.'/storage.php';
function pupils(): array { $f=data_dir().'/pupils.json'; return is_file($f)?json_decode(file_get_contents($f),true,512,JSON_THROW_ON_ERROR):[]; }
function edit_pupils(callable $fn): void { $d=data_dir(); $l=fopen($d.'/pupils.lock','c'); if(!$l||!flock($l,LOCK_EX))throw new RuntimeException('Ошибка блокировки'); try{$p=pupils();$fn($p);$t=tempnam($d,'pupils');if(file_put_contents($t,json_encode($p,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))===false||!rename($t,$d.'/pupils.json'))throw new RuntimeException('Ошибка записи');}finally{flock($l,LOCK_UN);fclose($l);} }
function pupil_session(): void { ini_set('session.use_strict_mode','1');session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','samesite'=>'Strict']);session_start();header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY'); }
function pe($s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function current_pupil(): ?array {$id=$_SESSION['pupil']??'';$p=pupils()[$id]??null;return $p&&!$p['blocked']&&hash_equals($p['version'],$_SESSION['pupil_version']??'')?$p:null;}
function pupil_password(): string {$p=(string)($_POST['password']??'');if(strlen($p)<12||strlen($p)>72)throw new RuntimeException('Пароль: от 12 до 72 байт.');return password_hash($p,PASSWORD_DEFAULT);}

function homework_date(array $assignment): string {
    return (new DateTimeImmutable($assignment['due_date']))->format('d.m.Y');
}

function homework_status(?array $submission): string {
    if (!$submission) {
        return 'unsubmitted';
    }
    return $submission['status'] ?? (isset($submission['comment']) ? 'reviewed' : 'pending');
}

function homework_status_label(string $status): string {
    return match ($status) {
        'pending' => 'На проверке',
        'accepted' => 'Принято',
        'returned' => 'На доработку',
        'reviewed' => 'Проверено',
        default => 'Ответа пока нет',
    };
}

function pending_homework(array $pupils): Generator {
    foreach ($pupils as $pupilId => $pupil) {
        foreach ($pupil['homework'] ?? [] as $assignmentId => $assignment) {
            $submission = $assignment['submission'] ?? null;
            if (homework_status($submission) === 'pending') {
                yield [$pupilId, $pupil['name'], $assignmentId, $assignment];
            }
        }
    }
}
