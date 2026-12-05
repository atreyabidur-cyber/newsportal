<?php
// Router for PHP's built-in development server; production Apache uses .htaccess.
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH) ?: '/';
if(str_starts_with($path,'/wp-content/uploads/')) {
    $rel=rawurldecode(substr($path,strlen('/wp-content/uploads/')));
    if($rel==='' || str_contains($rel,'..') || str_contains($rel,"\\")) { http_response_code(404); echo 'Image not found'; return true; }
    $rel=preg_replace('/\.(?:jpe?g|png|gif|avif)$/i','.webp',$rel) ?? $rel;
    $sourceConfig=dirname(__DIR__).'/wordpress-source.php';
    if(is_file($sourceConfig)) {
        $cfg=require $sourceConfig; $root=realpath((string)($cfg['uploads_path']??''));
        if($root) {
            $file=realpath($root.DIRECTORY_SEPARATOR.$rel);
            if($file && str_starts_with($file,$root.DIRECTORY_SEPARATOR) && is_file($file)) {
                $mime=function_exists('mime_content_type')?mime_content_type($file):'application/octet-stream';
                header('Content-Type: '.($mime?:'application/octet-stream')); header('Content-Length: '.filesize($file));
                header('Cache-Control: public, max-age=86400'); readfile($file); return true;
            }
        }
    }
    http_response_code(404); echo 'Image not found'; return true;
}
if(preg_match('~^/archives/category/([^/]+)(?:/page/(\d+))?/?$~',$path,$m)) { $_GET['category']=rawurldecode($m[1]); $_GET['list_page']=(int)($m[2]??1); require __DIR__.'/index.php'; return true; }
if(preg_match('~^/page/([^/]+)/?$~',$path,$m)) { $_GET['page_slug']=rawurldecode($m[1]); require __DIR__.'/index.php'; return true; }
if(preg_match('~^/archives/(\d+)/?$~',$path,$m)) { $_GET['article']=$m[1]; require __DIR__.'/index.php'; return true; }
if(preg_match('~^/category/([^/]+)/?$~',$path,$m)) { $_GET['category']=rawurldecode($m[1]); require __DIR__.'/index.php'; return true; }
if($path==='/admin') { header('Location: /admin/'); return true; }
$file=__DIR__.$path;
if($path!=='/' && is_file($file)) return false;
if($path==='/' || str_starts_with($path,'/admin/')) { if(str_starts_with($path,'/admin/')) { $admin=__DIR__.'/admin/'.substr($path,7); if($admin!==__DIR__.'/admin/' && is_file($admin)) return false; require __DIR__.'/admin/index.php'; return true; } require __DIR__.'/index.php'; return true; }
http_response_code(404); echo 'Not found'; return true;
