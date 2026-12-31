<?php
/* TxtHarbor-build:1.6.5 */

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

$authorized=th_admin_authorized();
if (isset($_GET['media'])) {
    require_once __DIR__.'/inc/entries.php';
    header('X-Content-Type-Options: nosniff');
    header('Cross-Origin-Resource-Policy: same-origin');
    if (!$authorized) th_photo_reply(['ok'=>false,'code'=>'session','message'=>'管理员会话已失效。请在新标签页登录，再回到这里重试，已填内容可以保留。'],401);
    if ($_SERVER['REQUEST_METHOD']!=='POST') th_photo_reply(['ok'=>false,'message'=>'需要 POST 请求'],405);
    if ($_GET['media']==='session' && ($_SERVER['HTTP_X_TXTHARBOR']??'')==='settings') {
        // Session changes in another tab should not force the user to re-enter secrets.
        if (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE']!=='same-origin')
            th_photo_reply(['ok'=>false,'message'=>'请在本站管理页操作'],403);
        th_photo_reply(['ok'=>true,'csrf'=>text_v2_delete_token(),'settingsProof'=>th_photo_proof()]);
    }
    if (!in_array($_GET['media'],['test','verify','save','move','clean','sweep','library','audit','reindex','inspect','reconcile','resolve'],true))
        th_photo_reply(['ok'=>false,'message'=>'无效的设置操作'],400);
    th_photo_endpoint($web);
}
if (!$authorized) {
    th_admin_login_page($web, 'admin');
    exit;
}
require_once __DIR__.'/inc/entries.php';
try { $meter=th_meter_totals(th_meter_read(),intdiv(time(),86400)); }
catch(Throwable $e) { $meter=null; }
try { $photos=th_photo_read(); }
catch(Throwable $e) { $photos=null; }
$health=th_runtime_health();
$runtime=[
    '组件'=>$health['ok']?'正常':implode('、',$health['issues']),
    'PHP'=>PHP_VERSION,
    '图像处理'=>function_exists('imagewebp') && function_exists('imagecreatefromstring') && (imagetypes()&IMG_WEBP)?'GD · WebP':'缺少 GD / WebP',
    '云端请求'=>function_exists('curl_init') && function_exists('hash_hmac')?'cURL · 签名可用':'请检查 cURL 和 hash_hmac',
    '数据目录'=>is_writable(__DIR__.'/data')?'可写':'不可写',
    '常规设置'=>is_writable(__DIR__.'/config.php')?'可写':'不可写',
    '升级支持'=>class_exists('ZipArchive')?'ZIP 可用':'缺少 ZipArchive',
    '网络连接'=>th_admin_cookie_secure()?'HTTPS':'PHP 未识别 HTTPS'
];
try { th_access_session(); $runtime['访客会话']='可用'; session_write_close(); }
catch(Throwable $e){$runtime['访客会话']='请检查 PHP Session 目录';}
function th_photo_alerts($name,$used,$limit,$meter,$account) {
    $checks=['容量'=>[$used,$limit]];
    if ($name==='r2') $checks+=['写入'=>[$meter['writes']??0,900000],'读取'=>[$meter['reads']??0,9000000]];
    if ($name==='imagekit') $checks+=['流量'=>[$meter['ik_bytes']??0,18000000000]];
    if ($name==='qiniu') $checks+=['直连流量'=>[$meter['qn_bytes']??0,($account['traffic']??0)*1000000],
        '读取'=>[$meter['qn_reads']??0,900000],'写入'=>[$meter['qn_ops']??0,45000],'写删'=>[$meter['qn_ops']??0,90000]];
    foreach ($checks as $type=>[$value,$max]) {
        if (!$max || $value<$max*.8) continue;
        $rate=floor(100*$value/$max);
        echo '<strong class="quota-alert '.($rate>=90?'urgent':'').'">'.$type.'已用 '.$rate.'%'.($rate>=100?' · 已达上限':'').'</strong> ';
    }
}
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
<button type="button" data-panel="library">图片管理</button>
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
<input type="hidden" name="category_version" value="<?= hash('sha256',serialize($web['subarea'])) ?>">
<div id="categories">
<?php foreach ($web['subarea'] as $key=>$val): ?>
<span><input aria-label="分类名" name="subarea[<?= (int)$key ?>]" maxlength="30" value="<?= text_v2_html(html_entity_decode($val,ENT_QUOTES,'UTF-8')) ?>"><button type="button" aria-label="删除分类">×</button></span>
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
<details class="pref-group" id="runtime-check"><summary>运行状态 · PHP <?= text_v2_html(PHP_VERSION) ?></summary>
<div class="runtime-grid">
<?php foreach($runtime as $name=>$value): ?><div><small><?= $name ?></small><?= text_v2_html($value) ?></div><?php endforeach; ?>
<div><small>会话与缓存</small><span data-check-message>尚未检查</span></div></div>
<button type="button" data-runtime>检测后台连接</button></details>
<div class="pref-footer"><button type="submit" class="primary-button">保存常规设置</button></div>
</form>
<?php if (!$photos): ?>
<div class="prefs" data-section="images" hidden>图片索引不可用，请检查 data/cloud_photos.php 并从备份恢复。</div>
<?php else: $p=$photos['provider']; ?>
<form id="photo-settings" method="post" class="prefs" data-section="images" data-provider="<?= $p ?>" data-sweep="<?= th_photo_due($photos)?1:0 ?>" hidden>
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
<small class="<?= $pc>=80?'capacity-alert':'' ?>">本站剩余 <?= number_format(max(0,$limit-$used),2) ?> MB · 暂存 <?= $stats['temp'] ?> 张 · 预留 <?= $stats['reserved'] ?> 笔 · 待清理 <?= $stats['waiting'] ?> 张</small>
<?php th_photo_alerts($name,$used,$limit,$meter,$account); ?>
<?php if ($meter===null): ?><small class="capacity-alert">用量记录异常，请检查 data/cloud_meter.php</small>
<?php elseif ($name==='r2'): ?>
<small>近 32 天 · 写入 <?= number_format($meter['writes']??0) ?> / 90 万 · 读取 <?= number_format($meter['reads']??0) ?> / 900 万</small>
<?php elseif ($name==='imagekit'): ?>
<small>近 32 天 · 流量 <?= number_format(($meter['ik_bytes']??0)/1000000,2) ?> / 18,000 MB</small>
<?php else: ?>
<small>近 32 天 · 写删 <?= number_format($meter['qn_ops']??0) ?> / 9 万 · 读取 <?= number_format($meter['qn_reads']??0) ?> / 90 万 · 直连 <?= number_format(($meter['qn_bytes']??0)/1000000,2) ?> MB</small>
<?php endif; ?>
<details class="connection" <?= empty($account['secret'])?'open':'' ?>><summary><?= empty($account['secret'])?'连接设置':'已配置 · '.text_v2_html($account['bucket']??$account['account']??'').' · 更换连接' ?></summary>
<?php if ($name==='r2'): ?>
<div class="pref-row"><a href="https://dash.cloudflare.com/?to=/:account/r2/overview" target="_blank" rel="noopener noreferrer">打开 R2 概览 ↗</a><small>账户详细信息 → API 令牌 → 管理</small></div>
<small>选标准存储、私有桶，令牌仅授权该桶「对象读和写」。</small>
<input type="password" autocomplete="off" data-r2-paste aria-label="粘贴 R2 凭据" placeholder="粘贴整段 S3 凭据，自动识别密钥">
<small role="status" data-r2-feedback></small>
<?php endif; ?>
<div class="prefs-grid">
<?php if ($name==='qiniu'): th_choice('存储区域','qiniu_region',$account['region']??'cn-east-1',TH_REGIONS);
else: ?>
<label><?= $name==='r2'?'账户 ID':'ImageKit ID' ?><input name="<?= $name ?>_account" value="<?= text_v2_html($account['account']??'') ?>" placeholder="<?= $name==='r2'?'32 位，可从端点识别':'仅填 ID，不含域名' ?>"></label>
<?php endif; ?>
<?php if ($name!=='imagekit'): ?>
<label>私有桶名称<input name="<?= $name ?>_bucket" value="<?= text_v2_html($account['bucket']??($name==='r2'?'txtharbor':'')) ?>" placeholder="Bucket"></label>
<?php endif; ?>
<?php if ($name==='r2'): ?></div>
<details class="cloud-keys"><summary><?= empty($account['secret'])?'手动填写密钥':'密钥已保存 · 点击更换' ?></summary><div class="prefs-grid"><?php endif; ?>
<?php
if ($name!=='imagekit') th_secret($name,'key','Access Key ID',$account);
th_secret($name,'secret',$name==='imagekit'?'Private Key':'Secret Access Key',$account);
if ($name==='qiniu') th_num('已确认直连流量（MB）','qiniu_traffic',$account['traffic']??0,0,9000);
?>
</div>
<?php if ($name==='r2'): ?></details>
<?php elseif ($name==='qiniu'): ?><small class="capacity-alert">七牛直连可能收费。仅填已确认的可用直连额度，填 0 暂停读写，含旧图读取。写删累计达到 4.5 万后只允许删除。</small>
<?php else: ?><small>使用私有文件，请保留默认访问端点。</small><?php endif; ?>
</details>
<details class="cloud-budget"><summary>本站额度 · 最多 <?= TH_PHOTO_CAPS[$name] ?> MB</summary>
<div class="prefs-grid"><?php th_num('容量上限（MB）',$name.'_limit',$limit,1,TH_PHOTO_CAPS[$name]); ?></div>
<small>仅统计本站。请求从升级起按近 32 天累计，失败也计入。其他应用和已有用量请查云端账单。</small></details>
</section>
<?php endforeach; ?>
<details class="pref-group"><summary>压缩与上传限制</summary><div class="prefs-grid">
<?php
th_num('单张上限（MB）','mb',$photos['mb'],1,10);
th_num('每条最多（张）','count',$photos['count'],1,20);
th_num('每 IP 每天（张）','daily',$photos['daily'],1,9999);
th_num('提交暂存（小时）','hours',$photos['hours'],1,168);
th_num('WebP 质量（50–95）','quality',$photos['quality'],50,95);
?>
</div><small>JPG、PNG、静态 WebP · 保留原图，预览长边最多 2048 px · PHP 上传上限 <?= text_v2_html(ini_get('upload_max_filesize')) ?>，请求上限 <?= text_v2_html(ini_get('post_max_size')) ?>。</small></details>
<details class="pref-group"><summary>清理与迁移</summary>
<small>统计含本站上传的原图、大图和缩略图，实际计费以云端为准。切换默认存储不会搬动旧图。</small>
<?php foreach ($photos['accounts'] as $key=>$unused):
    $stat=th_photo_stats($photos,$key); ?>
<div class="pref-row"><span><?= TH_CLOUDS[$key] ?> · <?= $stat['count'] ?> 张 · 待清理 <?= $stat['waiting'] ?></span>
<?php if ($p!==$key && isset($photos['accounts'][$p]) && $stat['count']>$stat['temp']): ?>
<button type="button" data-op="move" data-from="<?= $key ?>">迁移至 <?= TH_CLOUDS[$p] ?></button>
<?php endif; ?></div>
<?php endforeach; ?>
<button type="button" data-op="clean">清理过期暂存与待删除图片</button>
</details>
<div class="pref-footer"><output role="status" aria-live="polite"></output><a data-login href="admin.php#images" target="_blank" rel="noopener" hidden>在新标签登录</a><button type="button" data-op="test">仅测试</button><button type="button" data-op="save">仅保存</button><button type="submit" class="primary-button">测试并保存</button></div>
</form>
<?php endif; ?>
<section class="prefs library" data-section="library" hidden>
<div class="pref-row"><strong data-inventory>图片管理</strong><select data-filter aria-label="筛选存储"><option value="">全部存储</option>
<?php foreach(TH_CLOUDS as $key=>$name): ?><option value="<?= $key ?>"><?= $name ?></option><?php endforeach; ?></select></div>
<div class="library-actions"><button type="button" data-audit>检查留言引用</button><button type="button" data-inspect-page>核验本页云端文件</button><button type="button" data-clean>重试清理</button><button type="button" data-reindex>优化旧图索引</button></div>
<small>引用检查在本站完成。预览与云端核验会消耗读取额度。时间为北京时间。</small>
<output aria-live="polite"></output>
<div data-audit-result></div><div data-manual></div><div data-photos></div>
<div class="pref-row library-pages"><button type="button" data-back>上一页</button><small data-page></small><button type="button" data-forward>下一页</button></div>
</section>
</section></main>
<footer id="foot"><div class="body">© <?= gmdate('Y') ?> <?= text_v2_html(th_site_label($web)) ?></div></footer>
</body></html>
