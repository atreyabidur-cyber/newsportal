<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/src/app.php';
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','samesite'=>'Lax','path'=>'/admin']);
session_start();
header('Content-Type: application/json; charset=utf-8');
if(empty($_SESSION['admin_id'])) { http_response_code(401); echo json_encode(['error'=>'लगइन आवश्यक छ।'],JSON_UNESCAPED_UNICODE); exit; }
try {
    csrf_check();
    $media=upload_media($_FILES['media']??[]);
    echo json_encode($media,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
} catch(Throwable $ex) {
    http_response_code($ex instanceof RuntimeException?422:500);
    echo json_encode(['error'=>$ex instanceof RuntimeException?$ex->getMessage():'मिडिया अपलोड हुन सकेन।'],JSON_UNESCAPED_UNICODE);
}
