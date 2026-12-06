<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/src/app.php';
$cliRebuild=PHP_SAPI==='cli'&&in_array('--rebuild-index',$argv??[],true);
if(!$cliRebuild){ini_set('session.use_strict_mode','1');session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','samesite'=>'Lax','path'=>'/admin']);session_start();}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=300');
if(!$cliRebuild&&empty($_SESSION['admin_id'])){http_response_code(401);echo json_encode(['error'=>'Please sign in.']);exit;}

$query=trim((string)($_GET['q']??''));
$storage=dirname(__DIR__,2).'/storage';if(!is_dir($storage))@mkdir($storage,0755,true);
$cache=$storage.'/media-library-index-v2.json';$files=[];$cacheLoaded=false;
if(is_file($cache)&&filemtime($cache)>time()-604800){$cached=json_decode((string)file_get_contents($cache),true);if(is_array($cached)){$files=$cached;$cacheLoaded=true;}}
if(!$cacheLoaded){
    $variants=[];
    $add=static function(string $name,string $url,string $relative='')use(&$files,&$variants):void{
        // Hide WordPress-generated thumbnail/crop variants; keep only the original media entry.
        if(preg_match('/^(.*?)-(\d+)x(\d+)(?:-crop)?\.webp$/i',$name,$match)){
            $dir=dirname(str_replace('\\','/',$relative));$base=($dir==='.'?'':$dir.'/').$match[1].'.webp';
            $baseUrl='/wp-content/uploads/'.implode('/',array_map('rawurlencode',explode('/',$base)));
            $variants[$baseUrl][]=['url'=>$url,'area'=>(int)$match[2]*(int)$match[3]];return;
        }
        $files[$url]=['name'=>$name,'url'=>$url,'thumbnail'=>$url];
    };
    $publicUploads=dirname(__DIR__).'/uploads';
    if(is_dir($publicUploads))foreach(new DirectoryIterator($publicUploads) as $file)if($file->isFile()&&strtolower($file->getExtension())==='webp')$add($file->getFilename(),'/uploads/'.$file->getFilename());
    // Read-only scan of the backup is cached for a day, so typing in search never walks the archive.
    $sourceConfig=dirname(__DIR__,2).'/wordpress-source.php';
    if(is_file($sourceConfig)){
        $source=require $sourceConfig;$uploads=(string)($source['uploads_path']??'');
        if($uploads!==''&&is_dir($uploads))try{
            $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploads,FilesystemIterator::SKIP_DOTS));
            foreach($iterator as $file){if(!$file->isFile()||strtolower($file->getExtension())!=='webp')continue;$relative=str_replace('\\','/',substr($file->getPathname(),strlen(rtrim($uploads,'\\/'))+1));$url='/wp-content/uploads/'.implode('/',array_map('rawurlencode',explode('/',$relative)));$add(basename($relative),$url,$relative);}
        }catch(Throwable $ignored){}
    }
    foreach($variants as $baseUrl=>$options){
        // Pick the variant closest to ~50k pixels (about 300px wide): plenty for the
        // picker grid and roughly 10x lighter than the old 300k target.
        usort($options,static fn(array $a,array $b):int=>abs($a['area']-50000)<=>abs($b['area']-50000));
        if(isset($files[$baseUrl]))$files[$baseUrl]['thumbnail']=$options[0]['url'];
        else{$largest=$options[0];foreach($options as $variant)if($variant['area']>$largest['area'])$largest=$variant;$name=basename(rawurldecode((string)parse_url($baseUrl,PHP_URL_PATH)));$files[$largest['url']]=['name'=>$name,'url'=>$largest['url'],'thumbnail'=>$largest['url']];}
    }
    $files=array_values($files);usort($files,static fn(array $a,array $b):int=>strnatcasecmp($a['name'],$b['name']));
    @file_put_contents($cache,json_encode($files,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX);
}
$needle=function_exists('mb_strtolower')?mb_strtolower($query,'UTF-8'):strtolower($query);
if($needle!=='')$files=array_values(array_filter($files,static function(array $file)use($needle):bool{$name=function_exists('mb_strtolower')?mb_strtolower($file['name'],'UTF-8'):strtolower($file['name']);return str_starts_with($name,$needle);}));
if($cliRebuild){echo count($files)." original images indexed.\n";exit;}
$payload=json_encode(['items'=>$files,'total'=>count($files)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
// The full index is ~1.6MB; gzip cuts it to ~400KB on any client that accepts it.
if(isset($_SERVER['HTTP_ACCEPT_ENCODING'])&&str_contains((string)$_SERVER['HTTP_ACCEPT_ENCODING'],'gzip')&&function_exists('gzencode')){header('Content-Encoding: gzip');header('Vary: Accept-Encoding');echo gzencode($payload,6);exit;}
echo $payload;
