<?php
/* TxtHarbor-build:1.5.11 */
/** Shared accessible administrator login panel. */
function th_admin_login_html($from = 'index') {
    $errors = array('empty'=>'请输入管理密钥','invalid'=>'管理密钥不正确，请重试','storage'=>'登录密钥正确，但服务器无法保存认证会话；请检查 data 目录或 PHP 临时目录写权限','locked'=>'密码尝试次数过多，请 15 分钟后重试','cookie'=>'服务器已接受管理密钥，但浏览器未保存登录 Cookie；请检查站点 Cookie、反向代理和 CDN 缓存');
    $code = isset($_GET['login_error']) && is_string($_GET['login_error']) ? $_GET['login_error'] : '';
    if ($code === '' && isset($_GET['login_check']) && $_GET['login_check'] === '1') $code = 'cookie';
    $message = $errors[$code] ?? '';
    $returnTo = $from === 'admin' ? 'admin' : 'index';
    return '<div class="admin-login-card rounded body">'
        .'<div class="login-intro">'.th_icon('user').'<p class="admin-login-help">输入管理密钥后，即可'.($returnTo==='admin'?'修改站点设置':'管理留言').'。</p></div>'
        .'<form action="run.php" method="post" id="admin-login-form" accept-charset="UTF-8">'
        .($message!==''?'<p class="admin-login-error" role="alert">'.htmlspecialchars($message,ENT_QUOTES,'UTF-8').'</p>':'')
        .'<input type="hidden" name="act" value="login"><input type="hidden" name="login_from" value="'.$returnTo.'">'
        .'<label class="admin-login-label" for="admin-password">管理密钥</label>'
        .'<input type="password" name="password" id="admin-password" class="admin-login-password" required autocomplete="current-password" placeholder="请输入管理密钥" autofocus>'
        .'<div class="admin-login-footer"><label class="admin-remember"><input type="checkbox" name="save_cookie" value="1" checked> 记住登录</label><a href="./" class="admin-cancel">返回首页</a></div>'
        .'<button class="admin-login-submit" type="submit">登录管理后台 <span aria-hidden="true">→</span></button>'
        .'</form></div>';
}

function th_admin_login_page($web, $from) {
    $pageTitle = '管理员登录';
    ?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<?php th_page_head($web, $pageTitle); ?>
<meta name="robots" content="noindex,nofollow">
</head>
<body class="app-page admin-page">
<?php th_page_header($web, 'settings'); ?>
<main class="page-main">
  <section class="intro body"><h1><?= $pageTitle ?></h1></section>
  <?= th_admin_login_html($from) ?>
</main>
</body>
</html><?php
}
