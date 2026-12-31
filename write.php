<?php
/* TxtHarbor-build:1.6.5 */
/*
 * 162100 留言本衍生界面，原项目版权信息保留。
 * 作者：162100.com；仅供学习交流，禁用于商业目的。
 */
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
require_once 'config.php';
require_once __DIR__.'/inc/admin_auth.php';
require_once 'inc/entries.php';
$web = text_v2_config_utf8($web);
header('Content-Type: text/html; charset=UTF-8');
if ($web['site_close'] === 1) { header('Location: 0.php'); exit; }
$category = isset($_GET['subarea']) && is_numeric($_GET['subarea']) && isset($web['subarea'][$_GET['subarea']]) ? (int)$_GET['subarea'] : (int)array_key_first($web['subarea']);
$isAdmin = th_admin_authorized();
try { if (th_photo_allowed(th_photo_read())) th_access_session(); } catch (Throwable $e) { /* Text posting stays available. */ }
th_photo_background();
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<?php $pageTitle = '新建留言'; th_page_head($web, $pageTitle); ?>
<script>
main.minWordCount = 1;
main.maxSubjectWordCount = <?php echo SUBJ_SIZE; ?>;
main.maxContentWordCount = <?php echo WORD_SIZE; ?>;
</script>
</head>
<body class="app-page composer-page">

<?php th_page_header($web, 'write', $isAdmin); ?>
<main class="page-main">
  <section class="intro body"><h1><?= $pageTitle ?></h1></section>
  <form id="mainform" name="mainform" method="post" action="run.php" target="lastFrame" onsubmit="return main.submitMessage(event, this);" accept-charset="UTF-8">
    <input type="hidden" name="act" value="write" />
    <div class="body rounded editor-card">
      <div class="texts editor-content">
        <?php if (count($web['subarea']) === 1) { ?>
        <input type="hidden" name="posttype" value="<?= (int)key($web['subarea']) ?>">
        <?php } elseif (count($web['subarea']) > 1) { ?>
        <div class="field-block"><div class="field-title"><label>内容分类</label></div>
          <div id="subarea" class="tag-selector">
            <?php foreach ($web['subarea'] as $key => $value) { ?>
            <label for="p<?php echo (int)$key; ?>" <?php if ($category === (int)$key) echo 'id="is"'; ?> onclick="main.confirmSubarea(this);"><input type="radio" name="posttype" id="p<?php echo (int)$key; ?>" value="<?php echo (int)$key; ?>" <?php if ($category === (int)$key) echo 'checked'; ?> /><span><?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?></span></label>
            <?php } ?>
          </div>
        </div>
        <?php } ?>
        <?php if ($web['subj_open'] === 10 || $web['subj_open'] === 11) { ?>
        <div class="field-block"><div class="field-title"><label for="subject">留言标题 <?php if ($web['subj_open'] === 11) { ?><span class="redword">*</span><?php } else { ?><small>选填</small><?php } ?></label><span id="max_words_subject" class="counter"></span></div>
          <input type="text" id="subject" name="subject" class="modern-input" placeholder="输入留言标题" oninput="main.runGetWordCount('subject', main.maxSubjectWordCount);" autocomplete="off" />
        </div>
        <?php } ?>
        <div class="field-block"><div class="field-title"><label for="content">正文内容 <span class="redword">*</span></label><span id="max_words_content" class="counter"></span></div>
          <div class="text-editor"><textarea id="content" name="content" rows="9" spellcheck="false" placeholder="输入或粘贴正文，支持 Markdown" oninput="main.runGetWordCount('content', main.maxContentWordCount);"></textarea>
            <div class="editor-toolbar"><div class="toolbar-actions"><button type="button" class="tool-button" onclick="main.clearInput('content');"><?= th_icon('clear') ?> <span>清空</span></button><button type="button" class="tool-button paste" onclick="main.pasteInput('content');"><?= th_icon('copy') ?> <span>粘贴</span></button></div></div>
          </div>
        </div>
        <?php th_photo_editor(); ?>
        <?php if ($web['imcode_close'] !== 1 && !$isAdmin) { ?>
        <div class="field-block" id="imcodediv"><div class="field-title"><label for="imcode">验证码 <span class="redword">*</span></label></div><div class="captcha-row"><input type="text" name="imcode" id="imcode" size="6" maxlength="6" autocomplete="off" /><iframe id="imcodejs" name="imcodejs" title="验证码" frameborder="0" marginwidth="0" marginheight="0" scrolling="no" src="inc/imcode.html"></iframe></div></div>
        <?php } ?>
        <div class="entry-publish-options">
          <div class="field-title"><label>分享设置</label><small>默认永久公开，密码留空表示不加密</small></div>
          <div class="entry-options-grid"><label>有效期
            <select name="expiry" id="expiry-option"><option value="never">永久有效</option><option value="1d">1 天</option><option value="7d">7 天</option><option value="30d">30 天</option><option value="custom">自定义时间</option></select>
          </label><label>访问密码（可选）<div class="password-tools"><input id="publish-access-password" type="password" name="access_password" class="modern-input" autocomplete="new-password" minlength="4" placeholder="至少 4 位，留空表示公开"><button type="button" class="tool-button" onclick="main.generateAccessPassword('publish-access-password',this)">随机生成</button></div><small>默认生成 4 位小写字母和数字，更长的密码更安全</small></label></div>
          <?php $th_default_time=(new DateTimeImmutable('now',new DateTimeZone('Asia/Shanghai')))->modify('+1 day'); ?>
          <div class="expiry-picker" id="expiry-custom-wrap" hidden>
            <span class="expiry-picker-title">自定义到期时间 <small>北京时间 UTC+8</small></span>
            <div class="expiry-picker-fields">
              <label for="publish-expiry-date">日期<input type="date" id="publish-expiry-date" name="expiry_date" class="modern-input" value="<?php echo $th_default_time->format('Y-m-d'); ?>" disabled></label>
              <label for="publish-expiry-hour">小时（0–23）<select id="publish-expiry-hour" name="expiry_hour" disabled><?php for($i=0;$i<24;$i++): $v=sprintf('%02d',$i); ?><option value="<?php echo $v; ?>" <?php echo $i===23?'selected':''; ?>><?php echo $v; ?> 时</option><?php endfor; ?></select></label>
              <label for="publish-expiry-minute">分钟（0–59）<select id="publish-expiry-minute" name="expiry_minute" disabled><?php for($i=0;$i<60;$i++): $v=sprintf('%02d',$i); ?><option value="<?php echo $v; ?>" <?php echo $i===59?'selected':''; ?>><?php echo $v; ?> 分</option><?php endfor; ?></select></label>
            </div>
            <small>到期只隐藏访问，不会自动清空留言数据。</small>
          </div>
        </div>
        <div class="editor-footer"><span class="privacy-hint">保留换行、空格及特殊字符</span><button class="send2 primary-button" type="submit">发布留言 <span aria-hidden="true">↗</span></button></div>
        <div id="submit-feedback" class="submit-feedback" role="alert" aria-live="assertive" hidden></div>
      </div>
    </div>
  </form>
</main>
<footer id="foot"><div class="body"><span>© <?php echo gmdate('Y', time() + floatval($web['time_pos']) * 3600); ?> <?= text_v2_html(th_site_label($web)) ?></span><span></span></div></footer>
<noscript><div class="warning">请开启 JavaScript 以使用快捷操作和提交反馈。</div></noscript>
<script>
(function(){
  main.setupExpiryPicker('expiry-option','expiry-custom-wrap');
  main.runGetWordCount('content', main.maxContentWordCount);
  if (document.getElementById('subject')) main.runGetWordCount('subject', main.maxSubjectWordCount);
})();
</script>
</body>
</html>
