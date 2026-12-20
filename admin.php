<?php
/* TxtHarbor-build:1.6.0 */

/*
* 程序名称：162100留言本（吧）
* 程序编码：UTF-8
* 作者：162100.com
* 网址：http://bbs.162100.com
* 声明：仅供代码爱好者学习交流，禁用于商业目的，请保留此版权信息
*/

header("content-type: text/html; charset=UTF-8");
require_once('config.php');
require_once __DIR__.'/inc/admin_auth.php';
require_once 'inc/content.php';
require_once 'inc/admin_login.php';
require_once 'inc/github_update.php';
$web = text_v2_config_utf8($web);
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if (!th_admin_authorized()) {
    th_admin_login_page($web, 'admin');
    exit;
}
require_once __DIR__.'/inc/entries.php';
try { $photos=th_photo_read(); }
catch(Throwable $e) { $photos=null; }
$health=th_runtime_health();
function th_choice($title,$field,$selected,$values) {
    echo '<label>'.text_v2_html($title).'<select name="'.$field.'">';
    foreach ($values as $value=>$label) echo '<option value="'.text_v2_html((string)$value).'"'.((string)$selected===(string)$value?' selected':'').'>'.text_v2_html($label).'</option>';
    echo '</select></label>';
}
function th_num($title,$field,$val,$min,$max) {
    echo '<label>'.$title.'<input type="number" name="'.$field.'" value="'.(int)$val.'" min="'.$min.'" max="'.$max.'" required></label>';
}
function th_secret($name,$key,$label,$account) {
    echo '<label>'.$label.'<input name="'.$name.'_'.$key.'" type="password" autocomplete="new-password" placeholder="'.(empty($account[$key])?'尚未填写':'已保存，留空不变').'"></label>';
}
$token=text_v2_delete_token();
$zone=[];
foreach (array_unique(array_merge(range(-12,14),[-9.5,-3.5,3.5,4.5,5.5,5.75,6.5,8.75,9.5,10.5,12.75,$web['time_pos']])) as $offset)
    $zone[(string)$offset]=sprintf('UTC %s%02d:%02d',$offset<0?'-':'+',(int)abs($offset),round(abs($offset)*60)%60).($offset==8?' 北京':'');
ksort($zone,SORT_NUMERIC);
?><!DOCTYPE html>
<html lang="zh-CN"><head>
<?php $pageTitle='站点设置'; th_page_head($web,$pageTitle); ?>
<meta name="robots" content="noindex,nofollow">
</head>
<body class="app-page admin-page">
<?php th_page_header($web,'settings',true); ?>
<main class="page-main">
<section class="intro body"><h1>站点设置</h1><a class="settings-version" href="update.php">v<?= text_v2_html(th_update_version()) ?> · <?= $health['ok']?'检查更新':'修复文件' ?> ↗</a></section>
<section class="body settings-shell">
<nav class="settings-tabs" aria-label="设置分组">
<button type="button" data-panel="site">常规</button>
<button type="button" data-panel="images">图片存储</button>
</nav>
<form class="prefs" id="mainform" name="mainform" data-section="site" action="run.php" method="post" target="lastFrame">
<input type="hidden" name="act" value="set">
<input type="hidden" name="delete_token" value="<?= $token ?>">
<div class="prefs-grid">
<label>站点名称<input name="sitename" value="<?= text_v2_html(th_site_label($web)) ?>" required></label>
<label>站点口号<input name="sitefirm" value="<?= text_v2_html(html_entity_decode($web['sitefirm']??'',ENT_QUOTES,'UTF-8')) ?>"></label>
<?php th_choice('站点状态','site_close',$web['site_close'],['开放','维护中']); ?>
<label>管理密码<input name="password" type="password" autocomplete="new-password" placeholder="留空不修改"></label>
<?php
th_choice('时区','time_pos',$web['time_pos'],$zone);
th_choice('留言排序','order',$web['order'],[1=>'最新优先',2=>'最早优先']);
th_num('每页条数','pagesize',$web['pagesize'],1,999);
th_choice('留言标题','subj_open',$web['subj_open']??0,[0=>'隐藏',10=>'选填',11=>'必填']);
?>
</div>
<div class="pref-group">
<div class="pref-row"><strong>留言分类</strong><button type="button" id="add-category">＋ 添加</button></div>
<div id="categories">
<?php foreach ($web['subarea'] as $val): ?>
<span><input aria-label="分类名" name="subarea[]" maxlength="30" value="<?= text_v2_html(html_entity_decode($val,ENT_QUOTES,'UTF-8')) ?>"><button type="button" aria-label="删除分类">×</button></span>
<?php endforeach; ?>
</div></div>
<details class="pref-group"><summary>发布限制与隐私</summary>
<div class="prefs-grid">
<?php
th_num('最少字数','min_size',MIN_SIZE,1,9999);
th_num('标题字数上限','subj_size',SUBJ_SIZE,1,100);
th_num('折叠高度（px）','maxheight_size',MAXHEIGHT_SIZE,0,2000);
th_num('每 IP 每日留言数','day_size',DAY_SIZE,0,99999);
th_choice('访客留言审核','review',$web['review'],['关闭','开启']);
th_choice('访客验证码','imcode_close',$web['imcode_close'],['开启','关闭']);
th_choice('留言 IP','ip_open',$web['ip_open']?1:0,['不记录','记录']);
th_choice('访客可见 IP','ip_show',$web['ip_open']==11?1:0,['隐藏','脱敏显示']);
?>
</div><small>折叠高度和每日留言数填 0 表示不限。正文上限 <?= (int)WORD_SIZE ?> 字。</small>
</details>
<div class="pref-footer"><button type="submit" class="primary-button">保存常规设置</button></div>
</form>
<?php if (!$photos): ?>
<div class="prefs" data-section="images" hidden>图片索引不可用，请检查 data/cloud_photos.php 并从备份恢复。</div>
<?php else: $p=$photos['provider']; ?>
<form id="photo-settings" class="prefs" data-section="images" data-provider="<?= $p ?>" data-sweep="<?= th_photo_due($photos)?1:0 ?>" hidden>
<input type="hidden" name="csrf" value="<?= $token ?>">
<div class="prefs-grid">
<?php
th_choice('上传权限','mode',$photos['mode'],['off'=>'关闭上传','admin'=>'仅管理员','all'=>'管理员与访客']);
th_choice('默认存储','provider',$p,TH_CLOUDS);
?>
</div>
<?php foreach (TH_CLOUDS as $name=>$label):
    $account=$photos['accounts'][$name]??[];
    $stats=th_photo_stats($photos,$name);
    $limit=$photos['limits'][$name];
    $used=$stats['bytes']/1000000;
    $pc=min(100,100*$used/$limit);
?>
<section class="provider-box pref-group" data-cloud="<?= $name ?>" <?= $name===$p?'':'hidden' ?>>
<div class="pref-row"><strong><?= $label ?></strong><small><?= $stats['count'] ?> 张 · <?= number_format($used,2) ?> / <?= $limit ?> MB</small></div>
<progress aria-label="已用容量" value="<?= $pc ?>" max="100"></progress>
<small class="<?= $pc>=80?'capacity-alert':'' ?>"><?= $pc>=80?'容量提醒 · ':'' ?>本站剩余 <?= number_format(max(0,$limit-$used),2) ?> MB · 暂存 <?= $stats['temp'] ?> 张 · 待清理 <?= $stats['waiting'] ?> 张</small>
<div class="prefs-grid">
<?php if ($name==='qiniu'): th_choice('存储区域','qiniu_region',$account['region']??'cn-east-1',TH_REGIONS);
else: ?>
<label><?= $name==='r2'?'Cloudflare 账户 ID':'ImageKit ID' ?><input name="<?= $name ?>_account" value="<?= text_v2_html($account['account']??'') ?>" placeholder="<?= $name==='r2'?'32 位账户 ID':'仅填 ID，不含域名' ?>"></label>
<?php endif; ?>
<?php if ($name!=='imagekit'): ?>
<label>私有空间名称<input name="<?= $name ?>_bucket" value="<?= text_v2_html($account['bucket']??'') ?>" placeholder="Bucket"></label>
<?php th_secret($name,'key','Access Key ID',$account); endif;
th_secret($name,'secret',$name==='imagekit'?'Private Key':'Secret Access Key',$account);
th_num('本站容量上限（MB）',$name.'_limit',$limit,1,10000000);
?>
</div>
<div class="pref-row"><small><?= $name==='imagekit'?'使用私有文件，请保留默认访问端点。':'请使用私有桶，关闭匿名访问。' ?></small><button type="button" data-op="test">测试读写</button></div>
</section>
<?php endforeach; ?>
<details class="pref-group"><summary>压缩与上传限制</summary><div class="prefs-grid">
<?php
th_num('单张上限（MB）','mb',$photos['mb'],1,10);
th_num('每条最多（张）','count',$photos['count'],1,20);
th_num('每 IP 每天（张）','daily',$photos['daily'],1,9999);
th_num('草稿保留（小时）','hours',$photos['hours'],1,168);
th_num('WebP 质量（50–95）','quality',$photos['quality'],50,95);
?>
</div><small>JPG、PNG、静态 WebP · 长边最多 2048 px · PHP 上传上限 <?= text_v2_html(ini_get('upload_max_filesize')) ?>，请求上限 <?= text_v2_html(ini_get('post_max_size')) ?>。</small></details>
<details class="pref-group"><summary>清理与迁移</summary>
<small>统计仅含本站上传的图片和缩略图，实际计费以云端为准。切换默认存储不会搬动旧图。</small>
<?php foreach ($photos['accounts'] as $key=>$unused):
    $stat=th_photo_stats($photos,$key); ?>
<div class="pref-row"><span><?= TH_CLOUDS[$key] ?> · <?= $stat['count'] ?> 张 · 待清理 <?= $stat['waiting'] ?></span>
<?php if ($p!==$key && isset($photos['accounts'][$p]) && $stat['count']>$stat['temp']): ?>
<button type="button" data-op="move" data-from="<?= $key ?>">迁移至 <?= TH_CLOUDS[$p] ?></button>
<?php endif; ?></div>
<?php endforeach; ?>
<button type="button" data-op="clean">清理过期草稿与待删除图片</button>
</details>
<div class="pref-footer"><output role="status" aria-live="polite"></output><button type="submit" class="primary-button">保存图片设置</button></div>
</form>
<?php endif; ?>
</section></main>
<footer id="foot"><div class="body">© <?= gmdate('Y') ?> <?= text_v2_html(th_site_label($web)) ?></div></footer>
</body></html>
