<?php
require __DIR__.'/storage.php';$id=$_GET['id']??'';if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)){http_response_code(404);exit;}foreach(content_data()['photos'] as $p){if($p['id']===$id){$f=data_dir().'/'.$id;if(is_file($f)){header('Content-Type: '.$p['mime']);header('X-Content-Type-Options: nosniff');readfile($f);exit;}}}http_response_code(404);
