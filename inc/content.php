<?php
/**
 * Versioned text records. The existing data/file.php contains GB2312/GBK
 * byte-offset-indexed entries. NEVER recode that file in place: its index
 * references byte positions, not Unicode character positions.
 *
 * V2 writes use UTF-8 JSON inside base64; slashes, backslashes, pipes,
 * leading/trailing spaces, newlines, tabs and HTML are lossless.
 */
function text_v2_valid_utf8($value) {
    return is_string($value) && preg_match('//u', $value) === 1;
}
function text_v2_length($value) {
    // Counts Unicode code points, including emoji, instead of bytes.
    return preg_match_all('/./us', $value, $m);
}
function text_v2_html($value) {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function text_v2_pack($title, $content) {
    return 'V2JSON:'.base64_encode(json_encode(array('subject' => $title, 'content' => $content), JSON_UNESCAPED_UNICODE));
}
function text_v2_unpack($raw) {
    if (strncmp($raw, 'V2JSON:', 7) !== 0) return false;
    $bytes = base64_decode(substr($raw, 7), true);
    if ($bytes === false) return false;
    $parsed = json_decode($bytes, true);
    if (!is_array($parsed) || !isset($parsed['subject']) || !isset($parsed['content']) ||
        !is_string($parsed['subject']) || !is_string($parsed['content'])) return false;
    return $parsed;
}
function text_v2_to_utf8($value) {
    if (text_v2_valid_utf8($value)) return $value;
    $converted = @iconv('GB18030', 'UTF-8//IGNORE', $value);
    return $converted !== false ? $converted : '';
}
/** Decode legacy GBK config values in memory without touching site secrets. */
function text_v2_config_utf8($web) {
    foreach (array('sitename', 'sitefirm') as $field) {
        if (isset($web[$field]) && is_string($web[$field])) {
            $web[$field] = text_v2_to_utf8($web[$field]);
        }
    }
    if (isset($web['subarea']) && is_array($web['subarea'])) {
        foreach ($web['subarea'] as $key => $value) {
            if (is_string($value)) $web['subarea'][$key] = text_v2_to_utf8($value);
        }
    }
    return $web;
}
function text_v2_legacy($value) {
    // In legacy records only a literal '>' represents a line break; a real
    // greater-than sign was saved as &gt;. Decode entities AFTER replacement.
    $value = text_v2_to_utf8($value);
    $value = str_replace('>', "\n", $value);
    return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
function text_v2_message($raw) {
    $v2 = text_v2_unpack($raw);
    if ($v2 !== false) return $v2;
    $split = strpos($raw, '<');
    if ($split !== false) {
        return array('subject' => text_v2_legacy(substr($raw, 0, $split)),
                     'content' => text_v2_legacy(substr($raw, $split + 1)));
    }
    return array('subject' => '', 'content' => text_v2_legacy($raw));
}
function text_v2_reply($raw) {
    // Legacy approved records end with a single spacer after the last pipe.
    if (strncmp($raw, ' V2REPLY:', 9) === 0) $raw = substr($raw, 1);
    if (strncmp($raw, 'V2REPLY:', 8) === 0) {
        $decoded = base64_decode(substr($raw, 8), true);
        if ($decoded !== false && text_v2_valid_utf8($decoded)) return $decoded;
    }
    return text_v2_legacy($raw);
}
function text_v2_problem($value, $limit, $type) {
    if (str_contains($value,'(th-local:')) return '存在尚未提交的本机图片，请重新选择图片后再提交';
    if (!text_v2_valid_utf8($value)) return '文本编码有误，请使用 UTF-8 提交';
    $n = text_v2_length($value);
    if (trim($value) === '' || $n < 1) return $type.'至少需要 1 个有效字符';
    if ($limit > 0 && $n > $limit) return $type.'最多允许 '.$limit.' 个字符';
    return '';
}
/** Token for state-changing message deletion, tied to the existing admin session. */
function text_v2_delete_token() {
    $cookie = isset($_COOKIE['th_admin_auth']) ? (string)$_COOKIE['th_admin_auth'] : '';
    return hash_hmac('sha256', 'delete-message-v1', $cookie.'|'.(string)@file_get_contents('data/admin_key.php'));
}

/** Shared page chrome stays in the allowlist of older online updaters. */
function th_site_label($web) {
    $name = trim((string)($web['sitename'] ?? ''));
    // Older settings forms stored HTML entities. Decode once, then escape on output.
    return $name === '' ? 'TxtHarbor' : html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
function th_icon($name) {
    static $paths = [
        'boat'=>'M3 16h18l-3 4H6l-3-4Zm8-13v10H4L11 3Zm3 2 6 8h-6V5Z',
        'list'=>'M4 5h16v14H4z M8 10h8M8 14h5',
        'new'=>'M12 5v14M5 12h14',
        'user'=>'M16 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0ZM5 20a7 6 0 0 1 14 0',
        'down'=>'m6 9 6 6 6-6',
        'pin'=>'m9 4 11 0-3 3v5l2 3H5l3-3V7L5 4h4ZM12 15v6',
        'clear'=>'M6 6l12 12M6 18 18 6',
        'copy'=>'M9 9h11v12H9zM5 15H3V3h11v2',
        'share'=>'M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-2 2m3 4a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l2-2',
        'arrow'=>'M5 12h14m-6-6 6 6-6 6',
        'clock'=>'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0ZM12 7v5l3 2',
    ];
    return '<svg class="th-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.$paths[$name].'"/></svg>';
}
function th_page_head($web, $title) {
    $version = rawurlencode(trim((string)@file_get_contents(dirname(__DIR__).'/VERSION')));
    $asset = static function($file) use ($version) {
        return 'inc/'.$file.'?v='.$version.'&amp;t='.(int)@filemtime(__DIR__.'/'.$file);
    };
    ?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title><?= text_v2_html(th_site_label($web)) ?> · <?= text_v2_html($title) ?></title>
<script src="<?= $asset('theme.js') ?>"></script>
<?php foreach (['style.css','modern.css','entries.css','theme.css'] as $file): ?>
<link rel="stylesheet" href="<?= $asset($file) ?>">
<?php endforeach; ?>
<script src="<?= $asset('main.js') ?>"></script>
<?php
}
function th_page_header($web, $section, $admin = false) {
    $label = text_v2_html(th_site_label($web));
    $adminPages = ['manage'=>['index.php?admin_run=1','留言管理'], 'settings'=>['admin.php','站点设置'], 'update'=>['update.php','版本更新']];
    ?>
<header id="top">
  <div class="body top-inner">
    <a href="./" id="logo" title="<?= $label ?>"><span class="brand-symbol"><?= th_icon('boat') ?></span><span class="brand-name"><?= $label ?></span></a>
    <?php if ($section !== 'maintenance'): ?>
    <nav class="site-nav" aria-label="主要导航">
      <a href="./"<?= $section==='list'?' aria-current="page"':'' ?>><?= th_icon('list') ?><span>留言列表</span></a>
      <a href="write.php" class="nav-new"<?= $section==='write'?' aria-current="page"':'' ?>><?= th_icon('new') ?>新建留言</a>
      <?php if ($admin): ?>
      <details class="admin-nav">
        <summary aria-label="管理菜单"<?= isset($adminPages[$section])?' class="active"':'' ?>><?= th_icon('user') ?><span>管理</span><?= th_icon('down') ?></summary>
        <div class="admin-links">
        <?php foreach ($adminPages as $key=>[$url,$caption]): ?>
          <a href="<?= $url ?>"<?= $section===$key?' aria-current="page"':'' ?>><?= $caption ?></a>
        <?php endforeach; ?>
          <a href="run.php?act=logout">退出登录</a>
        </div>
      </details>
      <?php endif; ?>
    </nav>
    <?php endif; ?>
    <div class="theme-control">
      <button type="button" class="theme-toggle" id="theme-toggle" aria-label="切换明暗主题"><span class="theme-icon" aria-hidden="true">◐</span><span id="theme-label">自动</span></button>
      <button type="button" class="theme-menu-toggle" id="theme-menu-toggle" aria-label="选择主题" aria-expanded="false" aria-controls="theme-menu"><?= th_icon('down') ?></button>
      <div class="theme-menu" id="theme-menu" role="group" aria-label="显示主题" hidden>
        <button type="button" data-theme-choice="auto">跟随系统</button>
        <button type="button" data-theme-choice="light">浅色</button>
        <button type="button" data-theme-choice="dark">深色</button>
      </div>
    </div>
  </div>
</header>
<iframe id="lastFrame" name="lastFrame" title="操作结果" hidden></iframe>
<?php
}
