<?php
date_default_timezone_set('Asia/Kathmandu');
function config(): array { static $c; if(!$c) { $p=getenv('NISKARSHA_CONFIG') ?: dirname(__DIR__).'/config.php'; if(!is_file($p)) { http_response_code(500); exit('Set up config.php from config.example.php outside the public folder.'); } $c=require $p; } return $c; }
function db(): PDO { static $pdo; if(!$pdo) { $c=config(); $pdo=new PDO($c['dsn'],$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]); } return $pdo; }
function ensure_site_settings(PDO $pdo): void {
    static $ready=false;
    if($ready) return;
    $pdo->exec('CREATE TABLE IF NOT EXISTS site_settings (setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $ready=true;
}
function ensure_advertisements_table(PDO $pdo): void {
    static $ready=false;
    if($ready) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS site_advertisements (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slot_key VARCHAR(64) NOT NULL, image_url VARCHAR(1024) NOT NULL, target_url VARCHAR(1024) NULL, alt_text VARCHAR(255) NOT NULL DEFAULT 'विज्ञापन', position INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX ad_slot_order(slot_key,position,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready=true;
}
function site_advertisements(PDO $pdo): array {
    $grouped=[];
    try { foreach($pdo->query('SELECT id,slot_key,image_url,target_url,alt_text,position FROM site_advertisements ORDER BY slot_key,position,id')->fetchAll() as $ad) $grouped[(string)$ad['slot_key']][]=$ad; }
    catch(PDOException $ignored) { return []; }
    return $grouped;
}
function render_ad_slot(array $ads,string $slotKey,string $class=''): void {
    foreach($ads[$slotKey]??[] as $ad) {
        $image=trim((string)$ad['image_url']);
        if($image==='') continue;
        $target=trim((string)($ad['target_url']??''));
        $className='site-ad'.($class!==''?' '.trim((string)preg_replace('/[^a-z0-9_-]+/i',' ',$class)):'');
        echo '<div class="'.e($className).'" data-ad-slot="'.e($slotKey).'">';
        if($target!=='') echo '<a href="'.e($target).'" target="_blank" rel="sponsored noopener noreferrer">';
        echo '<img src="'.e($image).'" alt="'.e((string)($ad['alt_text']?:'विज्ञापन')).'" loading="lazy" decoding="async">';
        if($target!=='') echo '</a>';
        echo '</div>';
    }
}
function ensure_cms_tables(PDO $pdo): void {
    static $ready=false;
    if($ready) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS article_tags (article_id BIGINT UNSIGNED NOT NULL, tag_name VARCHAR(100) NOT NULL, PRIMARY KEY(article_id,tag_name), INDEX article_tag_lookup(tag_name), FOREIGN KEY(article_id) REFERENCES articles(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS article_meta (article_id BIGINT UNSIGNED NOT NULL, meta_key VARCHAR(100) NOT NULL, meta_value TEXT NOT NULL, PRIMARY KEY(article_id,meta_key), FOREIGN KEY(article_id) REFERENCES articles(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS article_revisions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, article_id BIGINT UNSIGNED NOT NULL, editor_id BIGINT UNSIGNED NULL, title TEXT NOT NULL, body LONGTEXT NOT NULL, excerpt TEXT NULL, featured_image VARCHAR(1024) NULL, narration_url VARCHAR(1024) NULL, status ENUM('draft','published') NOT NULL, published_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX revision_article(article_id,created_at), FOREIGN KEY(article_id) REFERENCES articles(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS article_autosaves (article_id BIGINT UNSIGNED PRIMARY KEY, editor_id BIGINT UNSIGNED NULL, title TEXT NOT NULL, body LONGTEXT NOT NULL, excerpt TEXT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, FOREIGN KEY(article_id) REFERENCES articles(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS article_trash (article_id BIGINT UNSIGNED PRIMARY KEY, old_status ENUM('draft','published') NOT NULL, old_published_at DATETIME NULL, trashed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(article_id) REFERENCES articles(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS article_views (article_id BIGINT UNSIGNED PRIMARY KEY, view_count BIGINT UNSIGNED NOT NULL DEFAULT 0, last_viewed_at DATETIME NULL, FOREIGN KEY(article_id) REFERENCES articles(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready=true;
}
function record_article_view(PDO $pdo,int $articleId): void {
    if($articleId<1) return;
    try { $q=$pdo->prepare('INSERT INTO article_views(article_id,view_count,last_viewed_at) VALUES(?,1,NOW()) ON DUPLICATE KEY UPDATE view_count=view_count+1,last_viewed_at=NOW()'); $q->execute([$articleId]); }
    catch(PDOException $ex) { if(($ex->errorInfo[1]??null)!==1146) throw $ex; }
}
function article_meta_values(PDO $pdo,int $articleId): array {
    try { $q=$pdo->prepare('SELECT meta_key,meta_value FROM article_meta WHERE article_id=?'); $q->execute([$articleId]); $out=[]; foreach($q->fetchAll() as $row) $out[(string)$row['meta_key']]=(string)$row['meta_value']; return $out; }
    catch(PDOException $ex) { if(($ex->errorInfo[1]??null)===1146) return []; throw $ex; }
}
function article_tag_values(PDO $pdo,int $articleId): array {
    try { $q=$pdo->prepare('SELECT tag_name FROM article_tags WHERE article_id=? ORDER BY tag_name'); $q->execute([$articleId]); return array_column($q->fetchAll(),'tag_name'); }
    catch(PDOException $ex) { if(($ex->errorInfo[1]??null)===1146) return []; throw $ex; }
}
function site_setting(PDO $pdo,string $key,string $default=''): string {
    try {
        $q=$pdo->prepare('SELECT setting_value FROM site_settings WHERE setting_key=?');
        $q->execute([$key]);
        $value=$q->fetchColumn();
        return $value===false?$default:(string)$value;
    } catch(PDOException $ex) {
        if(($ex->errorInfo[1]??null)===1146) return $default;
        throw $ex;
    }
}
function site_settings_all(PDO $pdo): array {
    try { $out=[]; foreach($pdo->query('SELECT setting_key,setting_value FROM site_settings')->fetchAll() as $row) $out[(string)$row['setting_key']]=(string)$row['setting_value']; return $out; }
    catch(PDOException $ex) { if(($ex->errorInfo[1]??null)===1146) return []; throw $ex; }
}
function e(?string $v): string { return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function nish_nepali_digits(string $value): string { return strtr($value,['0'=>'०','1'=>'१','2'=>'२','3'=>'३','4'=>'४','5'=>'५','6'=>'६','7'=>'७','8'=>'८','9'=>'९']); }
function nishkarsha_bs_parts(?string $value = null): ?array {
    // Calendar month lengths are adapted from Nilambar Sharma's MIT-licensed converter.
    $months=[2075=>[31,31,32,31,31,31,30,29,30,29,30,30],2076=>[31,32,31,32,31,30,30,30,29,29,30,30],2077=>[31,32,31,32,31,30,30,30,29,30,29,31],2078=>[31,31,31,32,31,31,30,29,30,29,30,30],2079=>[31,31,32,31,31,31,30,29,30,29,30,30],2080=>[31,32,31,32,31,30,30,30,29,29,30,30],2081=>[31,32,31,32,31,30,30,30,29,30,29,31],2082=>[31,31,32,31,31,31,30,29,30,29,30,30],2083=>[31,31,32,31,31,31,30,29,30,29,30,30],2084=>[31,31,32,31,31,30,30,30,29,30,30,30],2085=>[31,32,31,32,30,31,30,30,29,30,30,30],2086=>[30,32,31,32,31,30,30,30,29,30,30,30],2087=>[31,31,32,31,31,31,30,30,29,30,30,30],2088=>[30,31,32,32,30,31,30,30,29,30,30,30],2089=>[30,32,31,32,31,30,30,30,29,30,30,30]];
    // Earlier years are included so archived articles also display in B.S.
    $months=array_replace([
        2000=>[30,32,31,32,31,30,30,30,29,30,29,31],2001=>[31,31,32,31,31,31,30,29,30,29,30,30],2002=>[31,31,32,32,31,30,30,29,30,29,30,30],2003=>[31,32,31,32,31,30,30,30,29,29,30,31],2004=>[30,32,31,32,31,30,30,30,29,30,29,31],2005=>[31,31,32,31,31,31,30,29,30,29,30,30],2006=>[31,31,32,32,31,30,30,29,30,29,30,30],2007=>[31,32,31,32,31,30,30,30,29,29,30,31],2008=>[31,31,31,32,31,31,29,30,30,29,29,31],2009=>[31,31,32,31,31,31,30,29,30,29,30,30],
        2010=>[31,31,32,32,31,30,30,29,30,29,30,30],2011=>[31,32,31,32,31,30,30,30,29,29,30,31],2012=>[31,31,31,32,31,31,29,30,30,29,30,30],2013=>[31,31,32,31,31,31,30,29,30,29,30,30],2014=>[31,31,32,32,31,30,30,29,30,29,30,30],2015=>[31,32,31,32,31,30,30,30,29,29,30,31],2016=>[31,31,31,32,31,31,29,30,30,29,30,30],2017=>[31,31,32,31,31,31,30,29,30,29,30,30],2018=>[31,32,31,32,31,30,30,29,30,29,30,30],2019=>[31,32,31,32,31,30,30,30,29,30,29,31],
        2020=>[31,31,31,32,31,31,30,29,30,29,30,30],2021=>[31,31,32,31,31,31,30,29,30,29,30,30],2022=>[31,32,31,32,31,30,30,30,29,29,30,30],2023=>[31,32,31,32,31,30,30,30,29,30,29,31],2024=>[31,31,31,32,31,31,30,29,30,29,30,30],2025=>[31,31,32,31,31,31,30,29,30,29,30,30],2026=>[31,32,31,32,31,30,30,30,29,29,30,31],2027=>[30,32,31,32,31,30,30,30,29,30,29,31],2028=>[31,31,32,31,31,31,30,29,30,29,30,30],2029=>[31,31,32,31,32,30,30,29,30,29,30,30],
        2030=>[31,32,31,32,31,30,30,30,29,29,30,31],2031=>[30,32,31,32,31,30,30,30,29,30,29,31],2032=>[31,31,32,31,31,31,30,29,30,29,30,30],2033=>[31,31,32,32,31,30,30,29,30,29,30,30],2034=>[31,32,31,32,31,30,30,30,29,29,30,31],2035=>[30,32,31,32,31,31,29,30,30,29,29,31],2036=>[31,31,32,31,31,31,30,29,30,29,30,30],2037=>[31,31,32,32,31,30,30,29,30,29,30,30],2038=>[31,32,31,32,31,30,30,30,29,29,30,31],2039=>[31,31,31,32,31,31,29,30,30,29,30,30],
        2040=>[31,31,32,31,31,31,30,29,30,29,30,30],2041=>[31,31,32,32,31,30,30,29,30,29,30,30],2042=>[31,32,31,32,31,30,30,30,29,29,30,31],2043=>[31,31,31,32,31,31,29,30,30,29,30,30],2044=>[31,31,32,31,31,31,30,29,30,29,30,30],2045=>[31,32,31,32,31,30,30,29,30,29,30,30],2046=>[31,32,31,32,31,30,30,30,29,29,30,31],2047=>[31,31,31,32,31,31,30,29,30,29,30,30],2048=>[31,31,32,31,31,31,30,29,30,29,30,30],2049=>[31,32,31,32,31,30,30,30,29,29,30,30],
        2050=>[31,32,31,32,31,30,30,30,29,30,29,31],2051=>[31,31,31,32,31,31,30,29,30,29,30,30],2052=>[31,31,32,31,31,31,30,29,30,29,30,30],2053=>[31,32,31,32,31,30,30,30,29,29,30,30],2054=>[31,32,31,32,31,30,30,30,29,30,29,31],2055=>[31,31,32,31,31,31,30,29,30,29,30,30],2056=>[31,31,32,31,32,30,30,29,30,29,30,30],2057=>[31,32,31,32,31,30,30,30,29,29,30,31],2058=>[30,32,31,32,31,30,30,30,29,30,29,31],2059=>[31,31,32,31,31,31,30,29,30,29,30,30],
        2060=>[31,31,32,32,31,30,30,29,30,29,30,30],2061=>[31,32,31,32,31,30,30,30,29,29,30,31],2062=>[30,32,31,32,31,31,29,30,29,30,29,31],2063=>[31,31,32,31,31,31,30,29,30,29,30,30],2064=>[31,31,32,32,31,30,30,29,30,29,30,30],2065=>[31,32,31,32,31,30,30,30,29,29,30,31],2066=>[31,31,31,32,31,31,29,30,30,29,29,31],2067=>[31,31,32,31,31,31,30,29,30,29,30,30],2068=>[31,31,32,32,31,30,30,29,30,29,30,30],2069=>[31,32,31,32,31,30,30,30,29,29,30,31],
        2070=>[31,31,31,32,31,31,29,30,30,29,30,30],2071=>[31,31,32,31,31,31,30,29,30,29,30,30],2072=>[31,32,31,32,31,30,30,29,30,29,30,30],2073=>[31,32,31,32,31,30,30,30,29,29,30,31],2074=>[31,31,31,32,31,31,30,29,30,29,30,30],
    ],$months);
    $monthNames=['बैशाख','जेठ','असार','साउन','भदौ','असोज','कात्तिक','मंसिर','पुस','माघ','फागुन','चैत'];
    $zone=new DateTimeZone('Asia/Kathmandu');
    try { $date=$value ? new DateTimeImmutable($value,$zone) : new DateTimeImmutable('now',$zone); } catch(Throwable $e) { return null; }
    $start=new DateTimeImmutable('1943-04-14 00:00:00',$zone); // २००० बैशाख १
    if($date<$start) return null;
    $days=(int)$start->diff($date->setTime(0,0))->format('%a');
    $year=2000;
    while(isset($months[$year])) {
        foreach($months[$year] as $index=>$length) {
            if($days<$length) return ['year'=>$year,'month'=>$index+1,'month_name'=>$monthNames[$index],'day'=>$days+1,'time'=>$date->format('H:i')];
            $days-=$length;
        }
        $year++;
    }
    return null;
}
function nishkarsha_bs_label(?string $value, bool $withTime = true): string {
    $parts=nishkarsha_bs_parts($value);
    if(!$parts) return 'वि.सं. मिति उपलब्ध छैन';
    $label=nish_nepali_digits((string)$parts['year']).' '.$parts['month_name'].' '.nish_nepali_digits((string)$parts['day']);
    return $withTime ? $label.' · '.nish_nepali_digits($parts['time']) : $label;
}
function media_url(?string $v): string {
    $v=trim((string)$v);
    if($v==='') return '';
    if(preg_match('~^https?://~i',$v)) return $v;
    $path='/'.ltrim($v,'/');
    if(str_starts_with($path,'/wp-content/uploads/')) {
        $parts=parse_url($path);
        $relative=rawurldecode(substr((string)($parts['path']??''),strlen('/wp-content/uploads/')));
        if($relative!=='' && !str_contains($relative,'..') && !str_contains($relative,'\\')) {
            $relative=preg_replace('/\.(?:jpe?g|png|gif|avif)$/i','.webp',$relative) ?? $relative;
            $encoded=implode('/',array_map('rawurlencode',explode('/',$relative)));
            return '/wp-content/uploads/'.$encoded.(isset($parts['query'])?'?'.$parts['query']:'').(isset($parts['fragment'])?'#'.$parts['fragment']:'');
        }
    }
    return $path;
}
function media_card_url(?string $value): string {
    return media_url($value);
}
// Kept as an alias so call sites don't break; serves the original image.
function media_thumb_url(?string $value,int $width=640):string{
    return media_url($value);
}
function safe_article_html(string $html): string {
    // WordPress formats plain post_content line breaks through wpautop when rendering.
    // Recreate that behavior for imported posts that store paragraphs as blank lines.
    $html=str_replace(["\r\n","\r"],"\n",trim($html));
    $html=preg_replace('/<!--\s*\/?wp:[\s\S]*?-->/i','',$html) ?? $html;
    if (preg_match('/\n/u',$html) && !preg_match('~</?(?:p|div|h[1-6]|ul|ol|li|blockquote|pre|table|thead|tbody|tr|td|th|figure|figcaption)\b~i',$html)) {
        $paragraphs=preg_split('/\n\s*\n+/u',$html,-1,PREG_SPLIT_NO_EMPTY) ?: [];
        $formatted=[];
        foreach($paragraphs as $paragraph) {
            $paragraph=trim($paragraph);
            if($paragraph==='') continue;
            $formatted[]='<p>'.nl2br($paragraph,false).'</p>';
        }
        if($formatted) $html=implode("\n",$formatted);
    }
    $html=strip_tags($html,'<p><div><span><br><strong><b><em><i><u><ul><ol><li><blockquote><h2><h3><h4><a><img><figure><figcaption><table><thead><tbody><tr><th><td><video><source>');
    $html=preg_replace_callback('/\sstyle\s*=\s*(["\'])(.*?)\1/is',static function(array $match):string{
        $safe=[];
        foreach(explode(';',$match[2]) as $declaration){$parts=explode(':',$declaration,2);if(count($parts)!==2)continue;$property=strtolower(trim($parts[0]));$value=trim($parts[1]);
            if($property==='text-align'&&in_array(strtolower($value),['left','right','center','justify'],true))$safe[]='text-align: '.strtolower($value);
            elseif($property==='color'&&(preg_match('/^#[0-9a-f]{3,8}$/i',$value)||preg_match('/^rgba?\([0-9.,%\s]+\)$/i',$value)||preg_match('/^[a-z]{3,20}$/i',$value)))$safe[]='color: '.$value;
        }
        return $safe?' style="'.e(implode('; ',$safe)).'"':'';
    },$html) ?? $html;
    $html=preg_replace('/\s+on\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i','',$html) ?? '';
    $html=preg_replace_callback('~\bsrc\s*=\s*(["\'])(/wp-content/uploads/[^"\']+)\1~i',static function(array $match): string { return 'src='.$match[1].e(media_url($match[2])).$match[1]; },$html) ?? $html;
    $html=preg_replace_callback('~<img\b([^>]*)>~i',static function(array $match): string {
        $attributes=$match[1];
        if(!preg_match('/\bloading\s*=/i',$attributes)) $attributes.=' loading="lazy"';
        if(!preg_match('/\bdecoding\s*=/i',$attributes)) $attributes.=' decoding="async"';
        return '<img'.$attributes.'>';
    },$html) ?? $html;
    return preg_replace('/(href|src)\s*=\s*(["\'])\s*(javascript:|data:)[^"\']*\2/i','$1="#"',$html) ?? '';
}
function csrf_field(): string { if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">'; }
function csrf_check(): void { if(!hash_equals((string)($_SESSION['csrf']??''),(string)($_POST['csrf']??''))) { http_response_code(400); exit('Invalid form token'); } }
function slugify(string $s): string { $s=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$s) ?: $s; $s=strtolower(preg_replace('/[^a-zA-Z0-9]+/','-',$s) ?? ''); return trim($s,'-') ?: 'news-'.bin2hex(random_bytes(3)); }
function upload_image(array $file): string {
    if(($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) return '';
    if(($file['error']??UPLOAD_ERR_OK)!==UPLOAD_ERR_OK || (int)$file['size']>8*1024*1024) throw new RuntimeException('Upload failed or image exceeds 8 MB.');
    $info=@getimagesize($file['tmp_name']); $mime=$info['mime']??'';
    $ext=['image/webp'=>'webp'][$mime]??null;
    if(!$ext) throw new RuntimeException('Images are converted in your browser before upload. Please use the newsroom image picker.');
    $dir=dirname(__DIR__).'/public/uploads'; if(!is_dir($dir) && !mkdir($dir,0755,true)) throw new RuntimeException('Could not create uploads folder.');
    $name=bin2hex(random_bytes(16)).'.'.$ext;
    $path=$dir.'/'.$name;
    if(!move_uploaded_file($file['tmp_name'],$path)) throw new RuntimeException('Could not save the uploaded image.');
    return '/uploads/'.$name;
}
function upload_media(array $file): array {
    if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new RuntimeException('मिडिया अपलोड हुन सकेन।');
    $finfo=new finfo(FILEINFO_MIME_TYPE);
    $info=@$finfo->file($file['tmp_name']);
    $types=['image/webp'=>'webp','video/mp4'=>'mp4','video/webm'=>'webm','audio/mpeg'=>'mp3','audio/ogg'=>'ogg','audio/wav'=>'wav'];
    if(!isset($types[$info])) throw new RuntimeException('Use WebP images (the newsroom converts them automatically), MP4/WebM video, or MP3/OGG/WAV audio.');
    $limit=str_starts_with($info,'video/')?100*1024*1024:20*1024*1024;
    if((int)($file['size']??0)>$limit) throw new RuntimeException('यो मिडिया फाइलको आकार अनुमति भन्दा ठूलो छ।');
    $dir=dirname(__DIR__).'/public/uploads';
    if(!is_dir($dir) && !mkdir($dir,0755,true)) throw new RuntimeException('मिडिया फोल्डर बनाउन सकिएन।');
    $name=bin2hex(random_bytes(16)).'.'.$types[$info];
    $path=$dir.'/'.$name;
    if(!move_uploaded_file($file['tmp_name'],$path)) throw new RuntimeException('मिडिया सुरक्षित गर्न सकिएन।');
    if(str_starts_with($info,'image/')){
        @unlink(dirname(__DIR__).'/storage/media-library-index-v2.json');
    }
    return ['url'=>'/uploads/'.$name,'mime'=>$info,'name'=>$name,'size'=>(int)$file['size']];
}
function seed_local_preview(PDO $pdo): void {
    $cfg=config(); $host=(string)(parse_url((string)($cfg['base_url']??''),PHP_URL_HOST) ?: '');
    if(!in_array($host,['127.0.0.1','localhost'],true)) return;
    // This runs on each local page request; LIMIT 1 avoids scanning the full articles table.
    if($pdo->query('SELECT 1 FROM articles LIMIT 1')->fetchColumn()) return;
    $categoryRows=[
      ['blog','blog'],['breaking','breaking'],['Uncategorized','uncategorized'],['अपराध','aparadh'],['अर्थ','artha'],['कला/साहित्य','kala-sahitya'],['कृषि / सहकारी','krishi-sahakari'],['खेलकुद','khelkud'],['दमक खबर','damak-khabar'],['देश','desh'],['निष्कर्ष','niskarsha'],['प्रदेश १','pradesh-1'],['फिचर','feature'],['भिडियो','video'],['मनोरञ्जन','manoranjan'],['महिला/ बालबालिका','mahila-balbalika'],['मृत्यु','mrityu'],['विचार/ ब्लग','bichar-blog'],['विज्ञान/ प्रविधि','bigyan-prabidhi'],['विश्व','bishwa'],['शिक्षा','shiksha'],['समाचार','samachar'],['समाज','samaj'],['स्थानीय तह','sthaniya-taha']
    ];
    $addCat=$pdo->prepare('INSERT INTO categories(name,slug) VALUES(?,?) ON DUPLICATE KEY UPDATE name=VALUES(name)');
    foreach($categoryRows as [$name,$slug]) $addCat->execute([$name,$slug]);
    $samples=[
      ['[डेमो] दमकको बिहान: स्थानीय बजारको चहलपहल','demo-damak-market','damak-khabar','काल्पनिक नमुना सामग्री — केवल स्थानीय डिजाइन पूर्वावलोकनका लागि।',8],
      ['[डेमो] विद्यार्थीका लागि नयाँ पुस्तकालय कार्यक्रम','demo-library-program','shiksha','काल्पनिक नमुना सामग्री — कुनै वास्तविक घटना वा दाबी होइन।',22],
      ['[डेमो] स्थानीय सहकारीबारे खुला छलफल','demo-cooperative-talk','krishi-sahakari','काल्पनिक नमुना सामग्री — वास्तविक समाचारका रूपमा प्रकाशन नगर्नुहोस्।',45],
      ['[डेमो] युवा खेलाडीको अभ्यास सत्र','demo-youth-sports','khelkud','काल्पनिक नमुना सामग्री — डिजाइन जाँचका लागि मात्र।',70],
      ['[डेमो] प्रविधि र डिजिटल सीपबारे जानकारी सत्र','demo-digital-skills','bigyan-prabidhi','काल्पनिक नमुना सामग्री — वास्तविक समाचारका रूपमा प्रकाशन नगर्नुहोस्।',95],
      ['[डेमो] समुदायका लागि सरसफाइ अभियान','demo-clean-community','samaj','काल्पनिक नमुना सामग्री — केवल स्थानीय पूर्वावलोकनका लागि।',120]
    ];
    $pdo->beginTransaction();
    try {
      $nextId=(int)$pdo->query('SELECT COALESCE(MAX(id),0)+1 FROM articles')->fetchColumn();
      $add=$pdo->prepare("INSERT INTO articles(id,title,slug,body,excerpt,status,published_at) VALUES(?,?,?,?,?,'published',?)");
      $rel=$pdo->prepare('INSERT INTO article_categories(article_id,category_id) SELECT ?,id FROM categories WHERE slug=?');
      foreach($samples as [$title,$slug,$cat,$excerpt,$mins]) { $published=date('Y-m-d H:i:s',time()-$mins*60); $body='<p>'.$excerpt.'</p><p>यो नमुना वास्तविक घटना होइन। पछि यस ठाउँमा सम्पादकीय रूपमा प्रमाणित समाचार राखिनेछ।</p>'; $add->execute([$nextId,$title,$slug,$body,$excerpt,$published]); $rel->execute([$nextId,$cat]); $nextId++; }
      $pdo->commit();
    } catch(Throwable $e) { $pdo->rollBack(); throw $e; }
}
