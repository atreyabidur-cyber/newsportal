<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/app.php';
if (extension_loaded('zlib') && !ini_get('zlib.output_compression') && !ob_get_level()) ob_start('ob_gzhandler');

$pdo = db();
ensure_advertisements_table($pdo);
$publicAds=site_advertisements($pdo);
$hasBetweenTopAds=false;
foreach($publicAds['home_between_top']??[] as $betweenAd){ if(trim((string)($betweenAd['image_url']??''))!==''){ $hasBetweenTopAds=true; break; } }
seed_local_preview($pdo);
$publicSettings=site_settings_all($pdo);
$siteTitle=trim((string)($publicSettings['site_title']??''))?:'निष्कर्ष न्यूज';
$siteTagline=trim((string)($publicSettings['tagline']??''))?:'सूचना र सञ्चार नागरिकको अधिकार';
$facebookUrl=trim((string)($publicSettings['facebook_url']??''));
if($facebookUrl!=='' && (!filter_var($facebookUrl,FILTER_VALIDATE_URL) || strtolower((string)parse_url($facebookUrl,PHP_URL_SCHEME))!=='https' || !in_array(strtolower((string)parse_url($facebookUrl,PHP_URL_HOST)),['facebook.com','www.facebook.com','m.facebook.com'],true))) $facebookUrl='';
$khabarkitUrl=trim((string)($publicSettings['khabarkit_ad_url']??''))?:'https://khabarkit.nishkarshanews.com';
if(!filter_var($khabarkitUrl,FILTER_VALIDATE_URL)||strtolower((string)parse_url($khabarkitUrl,PHP_URL_SCHEME))!=='https')$khabarkitUrl='https://khabarkit.nishkarshanews.com';
$khabarkitTitle=trim((string)($publicSettings['khabarkit_ad_title']??''))?:'Khabarkit';
$khabarkitBody=trim((string)($publicSettings['khabarkit_ad_body']??''))?:'समाचार उत्पादनका उपयोगी डिजिटल टुलहरू हेर्नुहोस्।';
$articleId = filter_var($_GET['article'] ?? null, FILTER_VALIDATE_INT);
$pageSlug = trim((string)($_GET['page_slug'] ?? ''));
$categorySlug = trim((string)($_GET['category'] ?? ''));
$search = trim((string)($_GET['q'] ?? ''));
$categories = $pdo->query('SELECT id,name,slug FROM categories ORDER BY name')->fetchAll();
$categoryOrder = ['breaking','news','crime','country','sports','dis','eco','social','damak-news','local-level','province1','feature','arts','agriculture','entertainment','video','women-children','मृत्यु','opinion','sci-tech','international','education','blog-2','uncategorized'];
usort($categories, static function(array $a,array $b) use($categoryOrder): int {
    $rankA = array_search($a['slug'],$categoryOrder,true); $rankB = array_search($b['slug'],$categoryOrder,true);
    return ($rankA===false ? 999 : $rankA) <=> ($rankB===false ? 999 : $rankB);
});
$primaryNavSlugs = array_values(array_filter(array_map('trim',explode(',',(string)($publicSettings['nav_categories']??'breaking,crime,country,sports,dis,eco,social')))));
$categoryMap = [];
foreach ($categories as $category) $categoryMap[$category['slug']] = $category;
$primaryNav = [];
foreach ($primaryNavSlugs as $slug) if (isset($categoryMap[$slug])) $primaryNav[] = $categoryMap[$slug];
$categoryGroupDefs = [
    ['title'=>'ताजा समाचार','slugs'=>['breaking','news']],
    ['title'=>'हाम्रो क्षेत्र','slugs'=>['damak-news','local-level','province1','country','social','crime','dis','मृत्यु']],
    ['title'=>'समाज र संस्कृति','slugs'=>['blog-2','opinion','arts','entertainment','women-children','education']],
    ['title'=>'खेल, विज्ञान र विशेष','slugs'=>['eco','agriculture','sports','feature','video','sci-tech','international','uncategorized']],
];
$categoryGroups = [];
$groupedSlugs = [];
foreach ($categoryGroupDefs as $group) {
    $groupItems = [];
    foreach ($group['slugs'] as $slug) if (isset($categoryMap[$slug])) { $groupItems[] = $categoryMap[$slug]; $groupedSlugs[$slug] = true; }
    $categoryGroups[] = ['title'=>$group['title'],'categories'=>$groupItems];
}
foreach ($categories as $category) {
    if (isset($groupedSlugs[$category['slug']])) continue;
    if (str_contains((string)$category['name'],'मृत्यु')) $categoryGroups[1]['categories'][] = $category;
    else $categoryGroups[3]['categories'][] = $category;
}
function nish_category_label(array $category): string {
    return match ((string)$category['slug']) {
        'breaking' => 'ब्रेकिङ',
        'blog-2' => 'ब्लग',
        'uncategorized' => 'अन्य समाचार',
        default => (string)$category['name'],
    };
}

$article = null;
$page = null;
$items = [];
$categoryName = '';
if ($pageSlug !== '') {
    $q = $pdo->prepare("SELECT * FROM pages WHERE slug=? AND status='published' AND (published_at IS NULL OR published_at<=NOW())");
    $q->execute([$pageSlug]);
    $page = $q->fetch() ?: null;
    if (!$page) http_response_code(404);
} elseif ($articleId) {
    $q = $pdo->prepare("SELECT a.*,au.display_name author FROM articles a LEFT JOIN authors au ON au.id=a.author_id WHERE a.id=? AND a.status='published' AND (a.published_at IS NULL OR a.published_at<=NOW())");
    $q->execute([$articleId]);
    $article = $q->fetch() ?: null;
    if($article) record_article_view($pdo,(int)$article['id']);
    if (!$article) http_response_code(404);
} elseif ($categorySlug !== '') {
    $q = $pdo->prepare('SELECT id,name FROM categories WHERE slug=?');
    $q->execute([$categorySlug]);
    $categoryRow = $q->fetch() ?: null;
    $categoryName = (string)($categoryRow['name'] ?? 'समाचार');
    // Two-step forced articles-first plan: the default join order filesorts the
    // whole category (crime took ~800ms this way).
    if ($categoryRow) {
        $q = $pdo->prepare("SELECT a.id FROM articles a STRAIGHT_JOIN article_categories ac ON ac.article_id=a.id WHERE a.status='published' AND (a.published_at IS NULL OR a.published_at<=NOW()) AND ac.category_id=? ORDER BY a.published_at DESC,a.id DESC LIMIT 60");
        $q->execute([(int)$categoryRow['id']]);
        $itemIds = array_map('intval', array_column($q->fetchAll(), 'id'));
        if ($itemIds) {
            $q = $pdo->query("SELECT a.id,a.title,a.excerpt,a.featured_image,a.published_at,au.display_name author FROM articles a LEFT JOIN authors au ON au.id=a.author_id WHERE a.id IN (".implode(',', $itemIds).") ORDER BY a.published_at DESC,a.id DESC");
            $items = $q->fetchAll();
        }
    }
} elseif ($search !== '') {
    // Only the columns the results grid renders — a.* would drag `body` (longtext) for 60 rows.
    $q = $pdo->prepare("SELECT a.id,a.title,a.excerpt,a.featured_image,a.published_at,au.display_name author FROM articles a LEFT JOIN authors au ON au.id=a.author_id WHERE a.status='published' AND (a.published_at IS NULL OR a.published_at<=NOW()) AND (a.title LIKE ? OR a.body LIKE ?) ORDER BY a.published_at DESC,a.id DESC LIMIT 60");
    $q->execute(['%'.$search.'%','%'.$search.'%']);
    $items = $q->fetchAll();
}

$latest = [];
$homeSections = [];
if (!$articleId && $pageSlug === '' && $categorySlug === '' && $search === '') {
    $latest = $pdo->query("SELECT a.*,au.display_name author FROM articles a LEFT JOIN authors au ON au.id=a.author_id WHERE a.status='published' AND (a.published_at IS NULL OR a.published_at<=NOW()) ORDER BY a.published_at DESC,a.id DESC LIMIT 3")->fetchAll();
    $seenHomeStories = array_fill_keys(array_map('intval',array_column($latest,'id')),true);
    foreach (array_slice($categories,0,6) as $cat) {
        // Two-step with a forced articles-first plan: the optimizer otherwise drives from
        // article_categories and filesorts the whole category (up to ~800ms per section).
        $sq = $pdo->prepare("SELECT a.id FROM articles a STRAIGHT_JOIN article_categories ac ON ac.article_id=a.id WHERE a.status='published' AND (a.published_at IS NULL OR a.published_at<=NOW()) AND ac.category_id=? ORDER BY a.published_at DESC,a.id DESC LIMIT 60");
        $sq->execute([$cat['id']]);
        $candidateIds = array_map('intval', array_column($sq->fetchAll(), 'id'));
        $candidates = [];
        if ($candidateIds) $candidates = $pdo->query("SELECT a.id,a.title,a.excerpt,a.featured_image,a.published_at,au.display_name author FROM articles a LEFT JOIN authors au ON au.id=a.author_id WHERE a.id IN (".implode(',', $candidateIds).") ORDER BY a.published_at DESC,a.id DESC")->fetchAll();
        $stories = [];
        foreach ($candidates as $candidate) {
            $candidateId = (int)$candidate['id'];
            if (isset($seenHomeStories[$candidateId])) continue;
            $seenHomeStories[$candidateId] = true;
            $stories[] = $candidate;
            if (count($stories) === 3) break;
        }
        if ($stories) $homeSections[] = ['category'=>$cat,'stories'=>$stories];
    }
}
$breakingStmt = $pdo->prepare("SELECT a.id,a.title FROM articles a JOIN article_categories ac ON ac.article_id=a.id JOIN categories c ON c.id=ac.category_id WHERE c.slug='breaking' AND a.status='published' AND (a.published_at IS NULL OR a.published_at<=NOW()) ORDER BY a.published_at DESC,a.id DESC LIMIT 5");
$breakingStmt->execute();
$breaking = $breakingStmt->fetchAll();
$articleCats = [];
$relatedArticles = [];
$articleCategorySections = [];
if ($article) {
    $q = $pdo->prepare('SELECT c.id,c.name,c.slug FROM categories c JOIN article_categories ac ON ac.category_id=c.id WHERE ac.article_id=? ORDER BY c.name');
    $q->execute([$articleId]);
    $articleCats = $q->fetchAll();
    // EXISTS semi-join with literal category ids: the old subquery shape took 1.3-7s per article.
    $articleCatIds = array_map('intval', array_column($articleCats, 'id'));
    if ($articleCatIds) {
        $related = $pdo->prepare("SELECT a.id,a.title,a.featured_image,a.published_at FROM articles a WHERE a.id<>? AND a.status='published' AND (a.published_at IS NULL OR a.published_at<=NOW()) AND EXISTS(SELECT 1 FROM article_categories ac WHERE ac.article_id=a.id AND ac.category_id IN (".implode(',', $articleCatIds).")) ORDER BY a.published_at DESC,a.id DESC LIMIT 5");
        $related->execute([$articleId]);
        $relatedArticles = $related->fetchAll();
    }
    foreach (array_slice($articleCats,0,2) as $category) {
        // Two-step forced plan, same reason as the homepage sections above.
        $sectionQuery = $pdo->prepare("SELECT a.id FROM articles a STRAIGHT_JOIN article_categories ac ON ac.article_id=a.id WHERE a.status='published' AND (a.published_at IS NULL OR a.published_at<=NOW()) AND a.id<>? AND ac.category_id=? ORDER BY a.published_at DESC,a.id DESC LIMIT 3");
        $sectionQuery->execute([$articleId,(int)$category['id']]);
        $sectionIds = array_map('intval', array_column($sectionQuery->fetchAll(), 'id'));
        $stories = [];
        if ($sectionIds) $stories = $pdo->query("SELECT a.id,a.title,a.excerpt,a.featured_image,a.published_at FROM articles a WHERE a.id IN (".implode(',', $sectionIds).") ORDER BY a.published_at DESC,a.id DESC")->fetchAll();
        if ($stories) $articleCategorySections[] = ['category'=>$category,'stories'=>$stories];
    }
}
$title = $page ? $page['title'] : ($article ? $article['title'] : ($categoryName ?: 'ताजा समाचार'));
$articleMeta=$article?article_meta_values($pdo,(int)$article['id']):[];
// Sakhiya v2b on-device news reader: on for every published story unless the editor switched narration off.
$sakhiyaReader=$article && (($articleMeta['narration_enabled']??'1')!=='0');
$seoTitle=(string)($articleMeta['seo_title']??$title);
$seoDescription=trim(strip_tags((string)($articleMeta['seo_description']??($article['excerpt']??'निष्कर्ष न्यूजका ताजा समाचार, विचार र विशेष सामग्री।'))));
$socialTitle=(string)($articleMeta['social_title']??$seoTitle);
$socialDescription=(string)($articleMeta['social_description']??$seoDescription);
$todayBs = nishkarsha_bs_parts();
$quickCategorySlugs = ['news','country','eco','social','sports','sci-tech','entertainment','opinion','uncategorized'];
$quickCategories = [];
foreach ($quickCategorySlugs as $slug) if (isset($categoryMap[$slug])) $quickCategories[] = $categoryMap[$slug];
$clockNow = new DateTimeImmutable('now',new DateTimeZone('Asia/Kathmandu'));
$currentHour = (int)$clockNow->format('G');
$currentTime12 = $clockNow->format('h:i');
$dayPeriod = $currentHour < 12 ? 'बिहान' : ($currentHour < 16 ? 'दिउँसो' : ($currentHour < 19 ? 'साँझ' : 'राति'));
?><!doctype html>
<html lang="ne">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?=e($seoTitle)?> | <?=e($siteTitle)?></title>
    <meta name="description" content="<?=e($seoDescription)?>">
    <meta property="og:title" content="<?=e($socialTitle)?>">
    <meta property="og:description" content="<?=e($socialDescription)?>">
    <meta property="og:type" content="<?= $article ? 'article' : 'website' ?>">
    <?php if($article && !empty($article['featured_image'])): ?><meta property="og:image" content="<?=e(rtrim((string)config()['base_url'],'/').media_url($article['featured_image']))?>"><?php endif ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Hind+Siliguri:wght@400;500;600;700&family=Mukta:wght@400;500;600;700;800&family=Noto+Sans+Devanagari:wght@400;500;600;700;800&family=Teko:wght@500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Hind+Siliguri:wght@400;500;600;700&family=Mukta:wght@400;500;600;700;800&family=Noto+Sans+Devanagari:wght@400;500;600;700;800&family=Teko:wght@500;600;700&display=swap" rel="stylesheet"></noscript>
    <link rel="stylesheet" href="/assets/site.css">
    <link rel="stylesheet" href="/assets/site-refresh.css?v=2">
    <link rel="stylesheet" href="/assets/site-layout.css?v=1">
    <link rel="stylesheet" href="/assets/site-art-direction.css?v=20">
    <link rel="stylesheet" href="/assets/article-refinements.css?v=12">
    <link rel="stylesheet" href="/assets/ad-slots.css?v=2">
    <link rel="stylesheet" href="/assets/scrollbar.css?v=1">
    <?php if ($article && $sakhiyaReader): ?><link rel="stylesheet" href="/assets/sakhiya/sakhiya-player.css?v=<?=(int)@filemtime(__DIR__.'/assets/sakhiya/sakhiya-player.css')?>"><?php endif ?>
</head>
<body>
<header class="public-header">
    <div class="wrap brand-row">
        <div class="brand-meta" aria-label="आजको नेपाली मिति"><div class="calendar-month"><strong><?=e($todayBs['month_name'] ?? 'नेपाली')?></strong></div><div class="calendar-day"><b><?=e(nish_nepali_digits((string)($todayBs['day'] ?? '—')))?></b></div></div>
        <a class="brand" href="/" aria-label="निष्कर्ष न्यूज गृहपृष्ठ"><img src="/assets/niskarsha-logo-2026.webp" alt="निष्कर्ष न्यूज" decoding="async"></a>
        <div class="header-note" aria-label="नेपालको हालको समय"><span class="clock-indicator" aria-hidden="true"></span><div><small>नेपाल समय</small><strong id="nepali-clock"><?=e(nish_nepali_digits($todayBs['time'] ?? ''))?></strong><span id="nepali-period"><?=e($dayPeriod)?></span></div></div>
    </div>
    <nav class="category-nav" aria-label="मुख्य समाचार श्रेणी">
        <div class="wrap">
            <a href="/" class="home-link">गृहपृष्ठ</a>
            <?php foreach ($primaryNav as $c): ?><a href="/category/<?=e($c['slug'])?>"><?=e($c['slug']==='breaking' ? 'Breaking' : $c['name'])?></a><?php endforeach ?>
            <form class="nav-search" action="/" method="get"><input name="q" placeholder="समाचार खोज्नुहोस्" value="<?=e($search)?>" aria-label="समाचार खोज्नुहोस्"><button type="submit"><span>खोज्नुहोस्</span><b aria-hidden="true">⌕</b></button></form>
        </div>
    </nav>
</header>
<?php if ($breaking): ?>
<div class="breaking" aria-label="ब्रेकिङ समाचार">
    <div class="wrap">
        <strong>ब्रेकिङ</strong>
        <div class="breaking-track" role="list">
            <?php for ($copy=0; $copy<2; $copy++): ?>
            <div class="breaking-group" <?= $copy ? 'aria-hidden="true"' : '' ?>>
                <?php foreach ($breaking as $b): ?><a role="listitem" href="/archives/<?=(int)$b['id']?>"><?=e($b['title'])?></a><?php endforeach ?>
            </div>
            <?php endfor ?>
        </div>
    </div>
</div>
<?php endif ?>

<main class="wrap main-content">
    <?php if(!$article && !$page && !$categorySlug && !$search): render_ad_slot($publicAds,'home_after_ticker','ad-home-banner'); endif ?>
    <?php if ($page): ?>
        <article class="article"><h1><?=e($page['title'])?></h1><div class="article-body"><?=safe_article_html($page['body'])?></div></article>
    <?php elseif ($article): ?>
        <div class="article-layout">
            <article class="article story-article">
                <header class="story-header">
                    <div class="article-tags"><?php foreach ($articleCats as $c): ?><a href="/category/<?=e($c['slug'])?>"><?=e($c['name'])?></a><?php endforeach ?></div>
                    <h1><?=e($article['title'])?></h1>
                    <div class="byline">प्रकाशित: <?=e(nishkarsha_bs_label($article['published_at'] ?? null))?> · <?=e($article['author']?:'निष्कर्ष न्यूज')?></div>
                </header>
                <?php if ($article['featured_image']): ?><img class="article-image" src="<?=e(media_thumb_url($article['featured_image'],1200))?>" alt="<?=e($article['title'])?>" decoding="async" fetchpriority="high"><?php endif ?>
                <?php if ($article['narration_url'] && ($articleMeta['narration_enabled']??'1')!=='0'): ?><div class="audio-box"><strong>यो समाचार सुन्नुहोस्</strong><audio controls preload="none" src="<?=e(media_url($article['narration_url']))?>"></audio></div><?php endif ?>
                <?php if ($sakhiyaReader): ?><div data-sakhiya-reader data-base="/assets/sakhiya/" data-ver="v2b-1" data-rev="<?=(int)@filemtime(__DIR__.'/assets/sakhiya/sakhiya-worker.js')?>" hidden></div><?php endif ?>
                <div class="article-body"><?=safe_article_html($article['body'])?></div>
            </article>
            <aside class="article-sidebar" aria-label="थप समाचार र विषयहरू">
                <section class="article-widget related-widget">
                    <div class="widget-heading"><h2>थप समाचार</h2></div>
                    <?php if ($relatedArticles): ?><div class="related-list">
                        <?php foreach (array_slice($relatedArticles,0,5) as $relatedItem): ?><a class="related-story" href="/archives/<?=(int)$relatedItem['id']?>">
                            <span class="related-copy"><strong><?=e($relatedItem['title'])?></strong></span>
                        </a><?php endforeach ?>
                    </div><?php else: ?><p class="widget-note">थप समाचारहरू छिट्टै यहाँ देखिनेछन्।</p><?php endif ?>
                </section>
                <?php render_ad_slot($publicAds,'article_sidebar_mid','ad-sidebar ad-sidebar-mid') ?>
                <a class="article-widget khabarkit-card" href="<?=e($khabarkitUrl)?>" target="_blank" rel="noopener noreferrer">
                    <span class="promo-label">विज्ञापन</span><strong><?=e($khabarkitTitle)?></strong><span><?=e($khabarkitBody)?></span><b class="khabarkit-cta">टुलहरू हेर्नुहोस् <i aria-hidden="true">↗</i></b>
                </a>
                <section class="article-widget facebook-card">
                    <span class="facebook-mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M13.7 21v-8.2h2.8l.4-3.2h-3.2V7.5c0-.9.3-1.6 1.6-1.6H17V3.1c-.3 0-1.3-.1-2.5-.1-2.5 0-4.2 1.5-4.2 4.3v2.3H7.5v3.2h2.8V21h3.4z"/></svg></span>
                    <span class="promo-label">सामाजिक सञ्जाल</span><h2>फेसबुकमा हामीलाई पछ्याउनुहोस्</h2><p>निष्कर्ष न्यूजका ताजा समाचार र अपडेटहरू पाउनुहोस्।</p>
                    <?php if($facebookUrl!==''): ?><a href="<?=e($facebookUrl)?>" target="_blank" rel="noopener noreferrer">हाम्रो फेसबुक पेज <b aria-hidden="true">↗</b></a><?php else: ?><p class="facebook-missing">फेसबुक पेजको लिंक छिट्टै यहाँ उपलब्ध हुनेछ।</p><?php endif ?>
                </section>
                <?php render_ad_slot($publicAds,'article_sidebar_lower','ad-sidebar ad-sidebar-lower') ?>
            </aside>
        </div>
        <section class="article-explorer category-explorer article-more-explorer" aria-labelledby="article-explorer-title">
            <div class="explorer-heading"><div><span class="eyebrow">थप खोज्नुहोस्</span><h2 id="article-explorer-title">आफ्नो रुचिका समाचार पढ्नुहोस्</h2><p>श्रेणी छान्नुहोस् र आफ्ना रुचिका खबर पढ्नुहोस्।</p></div><span class="explorer-count"><?=count($categories)?> विषय</span></div>
            <nav class="category-directory quick-categories" aria-label="मुख्य समाचारका श्रेणीहरू">
                <?php foreach (array_slice($quickCategories,0,7) as $categoryIndex=>$c): ?><a class="category-tile <?= $categoryIndex===0 ? 'featured-category' : '' ?>" href="/category/<?=e($c['slug'])?>"><span><?=e(nish_category_label($c))?></span><b aria-hidden="true">↗</b></a><?php endforeach ?>
            </nav>
            <details class="all-categories"><summary><span>सबै श्रेणीहरू हेर्नुहोस्</span><b><?=count($categories)?></b></summary><nav class="all-category-list" aria-label="सबै समाचारका श्रेणीहरू">
                <?php foreach ($categories as $c): ?><a class="category-tile" href="/category/<?=e($c['slug'])?>"><span><?=e(nish_category_label($c))?></span><b aria-hidden="true">↗</b></a><?php endforeach ?>
            </nav></details>
        </section>
        <?php render_ad_slot($publicAds,'article_after_explorer','ad-article-wide') ?>
        <?php foreach ($articleCategorySections as $sectionIndex=>$section): ?>
        <section class="article-category-section <?= in_array((string)$section['category']['slug'],['sthaniya-taha','local-level'],true) ? 'article-category-blue' : ($sectionIndex % 2 === 0 ? 'article-category-blue' : 'article-category-red') ?>">
            <div class="article-category-heading"><div><h2><?=e(nish_category_label($section['category']))?></h2></div><a href="/category/<?=e($section['category']['slug'])?>">सबै समाचार <b aria-hidden="true">→</b></a></div>
            <div class="article-category-grid">
                <?php foreach ($section['stories'] as $story): ?><article class="article-category-card"><a href="/archives/<?=(int)$story['id']?>"><?php if ($story['featured_image']): ?><img src="<?=e(media_card_url($story['featured_image']))?>" alt="" loading="lazy" decoding="async"><?php else: ?><div class="article-category-placeholder">निष्कर्ष न्यूज</div><?php endif ?><div class="article-category-copy"><small><?=e(nishkarsha_bs_label($story['published_at'] ?? null))?></small><h3><?=e($story['title'])?></h3></div></a></article><?php endforeach ?>
            </div>
        </section>
        <?php endforeach ?>
    <?php elseif ($categorySlug !== '' || $search !== ''): ?>
        <div class="content-heading"><div><span class="eyebrow">निष्पक्ष समाचार</span><h1><?=e($categoryName ?: 'खोज परिणाम')?></h1></div><span><?=count($items)?> समाचार</span></div>
        <?php if ($items): ?><section class="news-grid">
            <?php foreach ($items as $itemIndex=>$item): ?><article class="news-card"><a href="/archives/<?=(int)$item['id']?>"><?php if ($item['featured_image']): ?><img src="<?=e(media_card_url($item['featured_image']))?>" alt="<?=e($item['title'])?>" <?= $itemIndex===0 ? 'fetchpriority="high"' : 'loading="lazy"' ?> decoding="async"><?php else: ?><div class="image-placeholder">निष्कर्ष न्यूज</div><?php endif ?><div class="news-card-copy"><div class="byline"><?=e(nishkarsha_bs_label($item['published_at'] ?? null))?> · <?=e($item['author']?:'निष्कर्ष न्यूज')?></div><h2><?=e($item['title'])?></h2><?php if ($item['excerpt']): ?><p><?=e(trim(strip_tags((string)$item['excerpt'])))?></p><?php endif ?></div></a></article><?php endforeach ?>
        </section><?php else: ?><div class="empty-state"><h2>अहिले समाचार उपलब्ध छैन।</h2></div><?php endif ?>
    <?php else: ?>
        <section class="latest-block">
            <div class="content-heading latest-heading"><h1>ताजा समाचार</h1><span class="latest-live"><i aria-hidden="true"></i>ताजा अपडेट</span></div>
            <?php if ($latest): ?><div class="latest-grid">
                <?php foreach ($latest as $i=>$item): ?><article class="news-card latest-card <?= $i===0 ? 'lead-card' : '' ?>"><a href="/archives/<?=(int)$item['id']?>"><?php if ($item['featured_image']): ?><img src="<?=e(media_card_url($item['featured_image']))?>" alt="<?=e($item['title'])?>" <?= $i===0 ? 'fetchpriority="high"' : 'loading="lazy"' ?> decoding="async"><?php else: ?><div class="image-placeholder">निष्कर्ष न्यूज</div><?php endif ?><div class="news-card-copy"><h2><?=e($item['title'])?></h2><div class="byline"><?=e(nishkarsha_bs_label($item['published_at'] ?? null))?> · <?=e($item['author']?:'निष्कर्ष न्यूज')?></div></div></a></article><?php if ($i===0): ?><div class="story-divider<?= $hasBetweenTopAds ? ' ad-divider' : '' ?>" aria-hidden="true"></div><?php render_ad_slot($publicAds,'home_between_top','ad-home-between'); elseif ($i < count($latest)-1): ?><div class="story-divider" aria-hidden="true"></div><?php endif ?><?php endforeach ?>
            </div><?php else: ?><div class="empty-state">स्थानीय डेटाबेसमा समाचार छैन।</div><?php endif ?>
        </section>

        <section class="category-explorer" aria-labelledby="category-explorer-title">
            <div class="explorer-heading"><div><span class="eyebrow">तपाईंको रुचिको विषय</span><h2 id="category-explorer-title">विषयअनुसार समाचार खोज्नुहोस्</h2><p>श्रेणी छान्नुहोस् र आफ्ना रुचिका खबर पढ्नुहोस्।</p></div><span class="explorer-count"><?=count($categories)?> विषय</span></div>
            <nav class="category-directory quick-categories" aria-label="मुख्य समाचारका श्रेणीहरू">
                <?php foreach ($quickCategories as $categoryIndex=>$c): ?><a class="category-tile <?= $categoryIndex===0 ? 'featured-category' : '' ?>" href="/category/<?=e($c['slug'])?>"><span><?=e(nish_category_label($c))?></span><b aria-hidden="true">↗</b></a><?php endforeach ?>
            </nav>
            <details class="all-categories"><summary><span>सबै श्रेणीहरू हेर्नुहोस्</span><b><?=count($categories)?></b></summary><nav class="all-category-list" aria-label="सबै समाचारका श्रेणीहरू">
                <?php foreach ($categories as $c): ?><a class="category-tile" href="/category/<?=e($c['slug'])?>"><span><?=e(nish_category_label($c))?></span><b aria-hidden="true">↗</b></a><?php endforeach ?>
            </nav></details>
        </section>

        <?php if (count($homeSections)>0): ?><div class="category-pair">
            <?php foreach (array_slice($homeSections,0,2) as $section): ?><section class="category-section category-pair-section"><div class="content-heading"><div><h2><?=e(nish_category_label($section['category']))?></h2></div><a class="more-link" href="/category/<?=e($section['category']['slug'])?>">सबै →</a></div><div class="category-stories">
            <?php foreach (array_slice($section['stories'],0,2) as $item): ?><article class="category-story"><a href="/archives/<?=(int)$item['id']?>"><?php if ($item['featured_image']): ?><img src="<?=e(media_card_url($item['featured_image']))?>" alt="<?=e($item['title'])?>" loading="lazy" decoding="async"><?php else: ?><div class="small-placeholder">निष्कर्ष</div><?php endif ?><div><span class="byline"><?=e(nishkarsha_bs_label($item['published_at'] ?? null))?> · <?=e($item['author']?:'निष्कर्ष न्यूज')?></span><h3><?=e($item['title'])?></h3><p><?=e(trim(strip_tags((string)$item['excerpt'])))?></p></div></a></article><?php endforeach ?>
            </div></section><?php endforeach ?>
        </div><?php endif ?>
        <?php render_ad_slot($publicAds,'home_category_break','ad-home-category-break') ?>
        <?php foreach (array_slice($homeSections,2,4) as $sectionIndex=>$section): ?><section class="category-section layout-<?=$sectionIndex%3?>" data-category="<?=e($section['category']['slug'])?>"><div class="content-heading"><div><h2><?=e(nish_category_label($section['category']))?></h2></div><a class="more-link" href="/category/<?=e($section['category']['slug'])?>">सबै समाचार →</a></div><div class="category-stories">
            <?php foreach ($section['stories'] as $item): ?><article class="category-story"><a href="/archives/<?=(int)$item['id']?>"><?php if ($item['featured_image']): ?><img src="<?=e(media_card_url($item['featured_image']))?>" alt="<?=e($item['title'])?>" loading="lazy" decoding="async"><?php else: ?><div class="small-placeholder">निष्कर्ष</div><?php endif ?><div><span class="byline"><?=e(nishkarsha_bs_label($item['published_at'] ?? null))?> · <?=e($item['author']?:'निष्कर्ष न्यूज')?></span><h3><?=e($item['title'])?></h3><p><?=e(trim(strip_tags((string)$item['excerpt'])))?></p></div></a></article><?php endforeach ?>
        </div></section><?php endforeach ?>
    <?php endif ?>
</main>

<footer class="public-footer">
    <div class="wrap footer-columns">
        <section class="footer-about"><span class="footer-kicker"><?=e($siteTagline)?> · दमक, झापा</span><strong><?=e($siteTitle)?></strong><p>निष्कर्ष न्यूज झापाको दमकबाट निष्कर्ष मिडिया प्रा.लि. द्वारा सञ्चालित एक विश्वसनीय अनलाइन समाचार पोर्टल हो। डिजिटल प्लेटफर्मका साथै हामीले 'निष्कर्ष साप्ताहिक' पत्रिका मार्फत पनि पाठकहरूसामु सत्य, तथ्य र निष्पक्ष सूचना निरन्तर सम्प्रेषण गर्दै आइरहेका छौँ।</p></section>
        <section><h3>हाम्रो टिम</h3><p>प्रकाशक: निष्कर्ष मिडिया प्रा.लि.<br>दमक-६ झापा, कोशी प्रदेश, नेपाल<br>सम्पादक: करुणा घिमिरे<br>सञ्चालक: बिष्णु प्रसाद पौडेल</p></section>
        <section><h3>सम्पर्कका लागि</h3><p>फोन: <a href="tel:9842666314">9842666314</a><br>इमेल: <a href="mailto:niskarshamedia2078@gmail.com">niskarshamedia2078@gmail.com</a><br>सूचना विभाग दर्ता: ३१७२-२०७८/७९<br>कम्पनि दर्ता: २८२२४७/०७८/०७५</p></section>
        <section class="footer-bottom"><span>© <?=date('Y')?> निष्कर्ष मिडिया प्रा.लि.</span></section>
    </div>
    <div class="footer-wordmark" aria-hidden="true">NISHKARSHA</div>
</footer>
<script src="/assets/nepali-clock.js?v=2" defer></script>
<?php if($article && $sakhiyaReader): ?><script src="/assets/sakhiya/sakhiya-player.js?v=<?=(int)@filemtime(__DIR__.'/assets/sakhiya/sakhiya-player.js')?>" defer></script><?php endif ?>
</body>
</html>
