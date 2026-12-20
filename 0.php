<?php
/* TxtHarbor-build:1.5.10 */
header('Content-Type: text/html; charset=UTF-8');
require_once 'config.php';
require_once 'inc/content.php';
$web = text_v2_config_utf8($web);
header('Content-Type: text/html; charset=UTF-8');
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<?php $pageTitle = '站点维护'; th_page_head($web, $pageTitle); ?>
</head>
<body class="app-page">

<?php th_page_header($web, 'maintenance', false); ?>
<main class="page-main"><section class="intro body"><h1><?= $pageTitle ?></h1><p>请稍后再访问。</p></section></main>
<footer id="foot"><div class="body"><span>© <?php echo gmdate('Y', time() + floatval($web['time_pos']) * 3600); ?> <?= text_v2_html(th_site_label($web)) ?></span><span></span></div></footer>
</body>
</html>
