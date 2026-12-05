<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/app.php';
$sourceConfigPath=dirname(__DIR__).'/wordpress-source.php';
if(!is_file($sourceConfigPath)) { fwrite(STDERR,"Copy wordpress-source.example.php to wordpress-source.php and set the local source database.\n"); exit(1); }
$cfg=require $sourceConfigPath; $prefix=(string)($cfg['prefix']??'wp_');
if(!preg_match('/^[A-Za-z0-9_]+$/',$prefix)) { fwrite(STDERR,"Invalid table prefix.\n"); exit(1); }
$src=new PDO($cfg['dsn'],$cfg['user'],$cfg['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$dst=db();
$t=static fn(string $name): string=>'`'.$prefix.$name.'`';
$existing=(int)$dst->query("SELECT COUNT(*) FROM articles WHERE slug NOT LIKE 'demo-%'")->fetchColumn();
if($existing>0) { fwrite(STDERR,"Target database already contains imported/non-demo articles. Import stopped without changes.\n"); exit(1); }

$users=[]; foreach($src->query('SELECT ID,display_name,user_email FROM '.$t('users')) as $u) $users[(int)$u['ID']]=$u;
$authorCache=[];
$authorId=static function(int $wpId) use($users,$dst,&$authorCache): ?int {
    if(isset($authorCache[$wpId])) return $authorCache[$wpId];
    if(!isset($users[$wpId])) return null;
    $u=$users[$wpId]; $name=trim((string)$u['display_name']) ?: 'Niskarsha News'; $email=trim((string)$u['user_email']); $email=$email!==''?$email:null;
    $q=$dst->prepare('SELECT id FROM authors WHERE display_name=? AND email <=> ? LIMIT 1'); $q->execute([$name,$email]); $id=$q->fetchColumn();
    if(!$id) { $dst->prepare('INSERT INTO authors(display_name,email) VALUES(?,?)')->execute([$name,$email]); $id=$dst->lastInsertId(); }
    return $authorCache[$wpId]=(int)$id;
};
$slugToCategory=[];
$catStmt=$src->query('SELECT t.term_id,t.name,t.slug,tt.term_taxonomy_id FROM '.$t('terms').' t JOIN '.$t('term_taxonomy').' tt ON tt.term_id=t.term_id WHERE tt.taxonomy="category"');
foreach($catStmt as $c) {
    $q=$dst->prepare('INSERT INTO categories(name,slug) VALUES(?,?) ON DUPLICATE KEY UPDATE name=VALUES(name)'); $q->execute([$c['name'],$c['slug']]);
    $q=$dst->prepare('SELECT id FROM categories WHERE slug=?'); $q->execute([$c['slug']]); $slugToCategory[(int)$c['term_taxonomy_id']]=(int)$q->fetchColumn();
}

$dst->beginTransaction();
try {
    $dst->exec("DELETE ac FROM article_categories ac JOIN articles a ON a.id=ac.article_id WHERE a.slug LIKE 'demo-%'");
    $dst->exec("DELETE FROM articles WHERE slug LIKE 'demo-%'");
    $postSql='SELECT p.ID,p.post_author,p.post_date,p.post_title,p.post_name,p.post_content,p.post_excerpt,p.post_status,p.post_type,thumb.meta_value AS thumb_id,filemeta.meta_value AS attached_file FROM '.$t('posts').' p LEFT JOIN '.$t('postmeta').' thumb ON thumb.post_id=p.ID AND thumb.meta_key="_thumbnail_id" LEFT JOIN '.$t('postmeta').' filemeta ON filemeta.post_id=CAST(thumb.meta_value AS UNSIGNED) AND filemeta.meta_key="_wp_attached_file" WHERE p.post_type IN ("post","page") AND p.post_status IN ("publish","future","draft","pending","private") ORDER BY p.ID';
    $posts=$src->query($postSql);
    $articleInsert=$dst->prepare('INSERT INTO articles(id,author_id,title,slug,body,excerpt,status,published_at,featured_image) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE author_id=VALUES(author_id),title=VALUES(title),slug=VALUES(slug),body=VALUES(body),excerpt=VALUES(excerpt),status=VALUES(status),published_at=VALUES(published_at),featured_image=VALUES(featured_image)');
    $pageInsert=$dst->prepare('INSERT INTO pages(id,author_id,title,slug,body,status,published_at) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE author_id=VALUES(author_id),title=VALUES(title),slug=VALUES(slug),body=VALUES(body),status=VALUES(status),published_at=VALUES(published_at)');
    $relDelete=$dst->prepare('DELETE FROM article_categories WHERE article_id=?'); $relAdd=$dst->prepare('INSERT IGNORE INTO article_categories(article_id,category_id) VALUES(?,?)');
    $terms=$src->prepare('SELECT term_taxonomy_id FROM '.$t('term_relationships').' WHERE object_id=?');
    $countArticles=0; $countPages=0;
    foreach($posts as $p) {
        $id=(int)$p['ID']; $status=in_array($p['post_status'],['publish','future'],true)?'published':'draft';
        $date=str_starts_with((string)$p['post_date'],'0000-00-00')?null:$p['post_date'];
        $body=(string)$p['post_content'];
        $body=preg_replace('~https?://(?:www\.)?(?:nishkarshanews\.com|niskarshamedia\.com\.np)/wp-content/uploads/~i','/wp-content/uploads/',$body)??$body;
        $slug=(string)$p['post_name']; if($slug==='') $slug=slugify((string)$p['post_title']);
        $aid=$authorId((int)$p['post_author']);
        if($p['post_type']==='post') {
            $image=null; $attached=trim((string)$p['attached_file']);
            if($attached!=='' && !str_contains($attached,'..')) $image='/wp-content/uploads/'.ltrim($attached,'/');
            $articleInsert->execute([$id,$aid,$p['post_title'],$slug,$body,$p['post_excerpt'],$status,$date,$image]);
            $relDelete->execute([$id]); $terms->execute([$id]);
            foreach($terms->fetchAll(PDO::FETCH_COLUMN) as $ttid) if(isset($slugToCategory[(int)$ttid])) $relAdd->execute([$id,$slugToCategory[(int)$ttid]]);
            $countArticles++;
        } else {
            $pageInsert->execute([$id,$aid,$p['post_title'],$slug,$body,$status,$date]); $countPages++;
        }
    }
    $dst->commit();
    echo "Imported {$countArticles} WordPress news posts and {$countPages} pages from prefix {$prefix}.\n";
    echo "Featured images point to the extracted uploads folder; no image files were copied or changed.\n";
} catch(Throwable $e) { if($dst->inTransaction()) $dst->rollBack(); fwrite(STDERR,"Import failed; target transaction rolled back. ".$e->getMessage()."\n"); exit(1); }
