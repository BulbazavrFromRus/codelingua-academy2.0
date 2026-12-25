<?php
require __DIR__.'/pupils.php';
require_once __DIR__.'/analytics.php';
ini_set('session.use_strict_mode','1');session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','samesite'=>'Strict']);session_start();header('Cache-Control: no-store');header('X-Frame-Options: DENY');header('X-Content-Type-Options: nosniff');
function e($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function field($k,$max){$v=trim((string)($_POST[$k]??''));if($v===''||strlen($v)>$max)throw new RuntimeException('Проверьте заполнение полей.');return $v;}
$hashfile=data_dir().'/admin.hash';$ready=is_file($hashfile);$auth=!empty($_SESSION['admin']);$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){try{if(!hash_equals($csrf,(string)($_POST['csrf']??'')))throw new RuntimeException('Обновите страницу.');$action=$_POST['action']??'';
if($action==='login'){if(!$ready)throw new RuntimeException('Сначала настройте пароль.');$lock=fopen(data_dir().'/login.lock','c+');flock($lock,LOCK_EX);$last=(int)stream_get_contents($lock);if(time()-$last<3){flock($lock,LOCK_UN);fclose($lock);throw new RuntimeException('Повторите через несколько секунд.');}rewind($lock);ftruncate($lock,0);fwrite($lock,(string)time());flock($lock,LOCK_UN);fclose($lock);if(!password_verify((string)($_POST['password']??''),trim(file_get_contents($hashfile))))throw new RuntimeException('Неверный пароль.');session_regenerate_id(true);$_SESSION['admin']=true;unset($_SESSION['csrf']);}
else{if(!$auth||!$ready)throw new RuntimeException('Войдите в систему.');if($action==='logout'){session_destroy();}elseif($action==='review'){ $r=['name'=>field('name',200),'role'=>field('role',300),'text'=>field('text',4000),'log'=>'student.log','color'=>'#7fa3c9'];$idx=filter_var($_POST['idx']??-1,FILTER_VALIDATE_INT);change_content(function(&$d)use($r,$idx){if($idx===-1)$d['reviews'][]=$r;elseif(isset($d['reviews'][$idx]))$d['reviews'][$idx]=$r;else throw new RuntimeException('Отзыв не найден.');});}elseif($action==='delete_review'){ $idx=(int)$_POST['idx'];change_content(function(&$d)use($idx){if(isset($d['reviews'][$idx]))array_splice($d['reviews'],$idx,1);});}elseif($action==='photo'){ $caption=field('caption',500);$f=$_FILES['photo']??[];if(($f['error']??1)!==UPLOAD_ERR_OK||$f['size']>5*1024*1024)throw new RuntimeException('Фото до 5 МБ.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);if(!in_array($mime,['image/jpeg','image/png','image/webp'],true)||!getimagesize($f['tmp_name']))throw new RuntimeException('Только JPEG, PNG или WebP.');$id=bin2hex(random_bytes(16));if(!move_uploaded_file($f['tmp_name'],data_dir().'/'.$id))throw new RuntimeException('Ошибка загрузки.');try{change_content(function(&$d)use($id,$mime,$caption){$d['photos'][]=compact('id','mime','caption');});}catch(Throwable $ex){unlink(data_dir().'/'.$id);throw $ex;}}elseif($action==='delete_photo'){ $id=(string)$_POST['id'];change_content(function(&$d)use($id){$d['photos']=array_values(array_filter($d['photos'],fn($p)=>$p['id']!==$id));});if(preg_match('/^[a-f0-9]{32}$/D',$id)&&is_file(data_dir().'/'.$id))unlink(data_dir().'/'.$id);}else throw new RuntimeException('Неизвестное действие.');}header('Location: admin.php',true,303);exit;}catch(Throwable $ex){$error=$ex instanceof RuntimeException?$ex->getMessage():'Не удалось сохранить изменения.';}}
function show_analytics(): void {
    try {
        $report = analytics_report();
    } catch (Throwable) {
        echo '<section><h2>Статистика сайта</h2><p>Статистика временно недоступна.</p></section>';
        return;
    }
    ?>
    <section aria-labelledby="analytics-title">
        <h2 id="analytics-title">Статистика сайта</h2>
        <p>Периоды включают сегодня по московскому времени. Посетители считаются примерно по браузерам. Ученик учитывается один раз за период после успешного входа. Для каждого браузера показывается первый записанный источник за период.</p>
        <div class="grid">
            <?php foreach ($report as $period): ?>
                <section>
                    <h3><?=e($period['label'])?></h3>
                    <ul>
                        <li>Посетители — <?= $period['visitors'] ?></li>
                        <li>Клики по MAX — <?= $period['clicks']['max'] ?></li>
                        <li>Клики по Telegram — <?= $period['clicks']['telegram'] ?></li>
                        <li>Ученики, вошедшие в кабинет — <?= $period['students'] ?></li>
                    </ul>
                    <h4>Источники посещений</h4>
                    <ul>
                        <?php foreach (ANALYTICS_SOURCES as $source => $label): ?>
                            <li><?=e($label)?> — <?= $period['sources'][$source] ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <h4>Популярные страницы</h4>
                    <?php if ($period['pages']): ?>
                        <ol>
                            <?php foreach ($period['pages'] as $page => $views): ?>
                                <li><?=e(ANALYTICS_PAGES[$page])?> — <?= $views ?> просмотров</li>
                            <?php endforeach; ?>
                        </ol>
                    <?php else: ?>
                        <p>Просмотров пока нет.</p>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
}

function hidden($action){global $csrf;echo '<input type="hidden" name="csrf" value="'.e($csrf).'"><input type="hidden" name="action" value="'.e($action).'">';}
?><!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Управление CodeLingua</title><link rel="stylesheet" href="css/admin.css?v=4"><body><main><nav><a href="index.html">← На сайт</a><?php if($auth):?><form method="post"><?php hidden('logout');?><button>Выйти</button></form><?php endif;?></nav><h1>Панель преподавателя</h1><p>CodeLingua · управление контентом</p><?php if($error):?><p role="alert" class="error"><?=e($error)?></p><?php endif;?><?php if(!$ready):?><section>Панель не настроена. Создайте пароль по инструкции в README-START.md.</section><?php elseif(!$auth):?><section><h2>Вход</h2><form method="post"><?php hidden('login');?><label>Пароль<input type="password" name="password" required autocomplete="current-password"></label><button>Войти</button></form></section><?php else:$d=content_data(); show_analytics(); ?><section><h2>Ученики и уроки</h2><div class="teacher-actions">
<a href="students-admin.php?review=1">На проверку (<?=iterator_count(pending_homework(pupils()))?>) →</a>
<a href="students-admin.php?history=1">История домашних работ →</a>
<a href="students-admin.php">Управление аккаунтами →</a>
</div></section><h2>Отзывы · <?=count($d['reviews'])?></h2><div class="grid"><?php foreach(array_merge($d['reviews'],[['name'=>'','role'=>'','text'=>'']]) as $i=>$r):$new=$i===count($d['reviews']);?><section><h3><?=$new?'Новый отзыв':'Редактировать отзыв'?></h3><form method="post"><?php hidden('review');?><input type="hidden" name="idx" value="<?=$new?-1:$i?>"><label>Имя<input name="name" required value="<?=e($r['name'])?>"></label><label>Описание<input name="role" required value="<?=e($r['role'])?>"></label><label>Отзыв<textarea name="text" required><?=e($r['text'])?></textarea></label><button>Сохранить</button></form><?php if(!$new):?><form method="post"><?php hidden('delete_review');?><input type="hidden" name="idx" value="<?=$i?>"><button class="danger">Удалить отзыв</button></form><?php endif;?></section><?php endforeach;?></div><h2>Фотографии · <?=count($d['photos'])?></h2><div class="grid"><section><form method="post" enctype="multipart/form-data"><?php hidden('photo');?><label>Подпись<input name="caption" required></label><label>Фото<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label><button>Опубликовать фото</button></form><small>Публикуйте фотографии только с необходимыми согласиями.</small></section><?php foreach($d['photos'] as $p):?><section><img src="photo.php?id=<?=e($p['id'])?>" alt="<?=e($p['caption'])?>"><p><?=e($p['caption'])?></p><form method="post"><?php hidden('delete_photo');?><input type="hidden" name="id" value="<?=e($p['id'])?>"><button class="danger">Удалить фото</button></form></section><?php endforeach;?></div><?php endif;?></main></body></html>
