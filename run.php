<?php
/* TxtHarbor-build:1.6.5 */

/*
* 程序名称：162100留言本（吧）
* 程序编码：UTF-8
* 作者：162100.com
* 网址：http://bbs.162100.com
* 声明：仅供代码爱好者学习交流，禁用于商业目的，请保留此版权信息
*/

// JSON posts must not be polluted by PHP warnings, template output, or fatal HTML.
// If an unexpected fatal happens after data has been written, do not claim that
// the post was definitely rejected: the browser must avoid an automatic retry.
$th_json_post = isset($_POST['act'], $_POST['ajax']) &&
    in_array($_POST['act'], ['write','del','chk','reply','area_to'], true) && $_POST['ajax'] === '1';
$GLOBALS['th_json_answer_sent'] = false;
$GLOBALS['th_publish_stage'] = 'initial';
if ($th_json_post) {
    ob_start();
    register_shutdown_function(function () {
        if (!empty($GLOBALS['th_json_answer_sent'])) return;
        $err = error_get_last();
        if (!$err || !in_array($err['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR), true)) return;
        $ref = substr(hash('sha256', $err['file'].':'.$err['line'].':'.microtime(true)), 0, 10);
        error_log('TxtHarbor request failed ['.$ref.'] stage='.$GLOBALS['th_publish_stage'].' '.$err['message'].' at '.$err['file'].':'.$err['line']);
        if (ob_get_level() > 0) @ob_end_clean();
        if (headers_sent()) return;
        http_response_code(500);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, private');
        echo json_encode(array('ok'=>false,
          'message'=>'服务器运行错误（编号 '.$ref.'，阶段 '.$GLOBALS['th_publish_stage'].'）。请先核对留言列表，避免重复提交，管理员可在 PHP 日志按编号定位。'),
          JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    });
}
header("content-type: text/html; charset=UTF-8");
// A half-installed release must not become a PHP fatal during publish.
if ($th_json_post) {
    foreach (array('config.php','inc/entries.php','inc/admin_auth.php','inc/github_update.php') as $required) {
        if (!is_file(__DIR__.'/'.$required)) {
            if (ob_get_level()>0) @ob_end_clean();
            http_response_code(503);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(array('ok'=>false,'message'=>'程序文件缺失：'.$required.'。请重新安装完整代码更新包。'),JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}
require_once('config.php');
require_once('inc/entries.php');
require_once('inc/admin_auth.php');
require_once('inc/github_update.php');
$web = text_v2_config_utf8($web);
if (!function_exists('th_admin_handle_request')) {
    if ($th_json_post) {
        if (ob_get_level()>0) @ob_end_clean();
        http_response_code(503); header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(array('ok'=>false,'message'=>'管理员认证文件尚未同步，请安装完整升级包。'),JSON_UNESCAPED_UNICODE);
        exit;
    }
    http_response_code(503); exit('站点认证组件未同步，请管理员修复安装。');
}
th_admin_handle_request($web);
header('Content-Type: text/html; charset=UTF-8');

// Keep old cached forms working during an upgrade. New clients verify the
// operation and IDs before updating the visible list.
function management_finish($ok, $message, $status = 400, $legacyText = '') {
    global $th_json_post, $selected;
    if ($th_json_post) {
        $GLOBALS['th_json_answer_sent'] = true;
        if (ob_get_level() > 0) ob_end_clean();
        http_response_code($ok ? 200 : $status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: private, no-store');
        echo json_encode(['ok'=>$ok, 'message'=>$message, 'act'=>$_POST['act'],
            'cleanup'=>!empty($GLOBALS['th_cloud_cleanup']),
            'refresh'=>!$ok && !empty($GLOBALS['th_list_changed']),
            'ids'=>$ok ? array_keys($selected) : []], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    $js = json_encode($message, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $kind = $ok ? 'ok' : 'i';
    $callback = $ok ? ',function(){htmlbody.location.reload();},80' : '';
    die('<script>main.addSubmitSafe_("'.$kind.'",'.$js.$callback.');</script>'.text_v2_html($legacyText ?: $message));
}

function write_finish($ok, $message, $url = '', $status = 400, $share_url = '') {
    global $th_json_post;
    if ($th_json_post) {
        $GLOBALS['th_json_answer_sent'] = true;
        if (ob_get_level() > 0) @ob_end_clean();
        http_response_code($ok ? 200 : $status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, private');
        echo json_encode(array('ok' => (bool)$ok, 'message' => $message,
            'url' => $ok ? $url : '', 'share_url' => $ok ? $share_url : ''), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    $js_message = json_encode($message, JSON_UNESCAPED_UNICODE |
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    if (!$ok) {
        die('<script>main.addSubmitSafe_("i", '.$js_message.');</script>' .
            htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</body></html>');
    }
    $js_url = json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS |
        JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
    die('<script>main.addSubmitSafe_("ok", '.$js_message.', function () {' .
        'htmlbody.location.replace('.$js_url.');}, 80);</script>' .
        '<a href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'">'.
        htmlspecialchars($message, ENT_QUOTES, 'UTF-8').'</a></body></html>');
}

/*函数集*/
function md162100($str) {
  return substr(sha1(md5($str)), 4, 32);
}

//获取ip
function user_ip() {
    // Never trust X-Forwarded-For or Client-IP from an arbitrary request.
    // Behind a CDN / reverse proxy use the actual REMOTE_ADDR for quotas by
    // default, unless a trusted-proxy configuration is explicitly implemented.
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!is_string($ip) || !filter_var($ip,FILTER_VALIDATE_IP)) return '127.0.0.1';
    return $ip;
}

//删除目录
function deldir($dir, $keep_root=false) {
  if (empty($dir) || !file_exists($dir)) {
    return;
  }
  $n = 0;
  if (is_file($dir)) {
    @unlink($dir);
    $n++;
    return true;
  }
  if ($fp = @opendir($dir)) {
    while (false !== ($file = @readdir($fp))) {
      if ($file != '.' && $file != '..') {
        if (is_dir($dir.'/'.$file)) {
          deldir($dir.'/'.$file);
        } else {
          @unlink($dir.'/'.$file);
          $n++;
        }
      }
    }
    if (readdir($fp) == false) {
      @closedir($fp);
      if ($keep_root == false) {
        @rmdir($dir);
      }
      return $n;
    }
  }
}

//过滤提交
function text_filter($text, $br = '>') {
	$text = stripslashes($text);
	$text = preg_replace('/&#820[3-7];|&lrm;|&rlm;|&#x200[e-f];|&#x202[a-e];|&#xFEFF;/i', '', $text);

	$text = str_replace('&', '&amp;', $text);
	$text = str_replace('<', '&lt;', $text);
	$text = str_replace('>', '&gt;', $text);
	
	$text = preg_replace("/[\r\n]+/", $br, $text);
	$text = preg_replace('/(\s+|\&nbsp\;||	)+/', ' ', $text);
	$text = trim($text);
	$text = str_replace('|', '&#124;', $text);

	filter_badwords($text);
	return $text;
}
//内容提交检查
function filter_result_check($text) {
	$text = preg_replace('/ |&nbsp;|\r?\n|<br(\s+\/)?>/i', '', $text);
	while (preg_match('/<([a-z]+)[^><]*>([^><]*)<\/\1>/i', $text, $mat)) {
		$text = str_replace($mat[0], $mat[2], $text);
	}
	return $text;
}

//服务器端对内容检验
function text_check($text, $len_limi, $type = '内容') {
	global $web;
	$min_size = defined('MIN_SIZE') && is_numeric(MIN_SIZE) && MIN_SIZE > 0 ? MIN_SIZE : 7;
	if (filter_result_check($text) == '') {
		die('<script> main.addSubmitSafe_(\'i\', \'提交被拒绝！问题分析：1、'.$type.'没添写 2、'.$type.'并未输入有效的文本内容，如：你只输入了空格、空html标签等\'); </script>
		提交被拒绝！问题分析：1、'.$type.'没添写 2、'.$type.'并未输入有效的文本内容，如：你只输入了空格、空html标签等</body></html>');
	}
	$n = strlen($text);
	if ($n < $min_size) die('<script> main.addSubmitSafe_(\'i\', \''.($type == '题目' ? ($web['subj_open'] != 11 ? '若填写题目，' : $type) : $type).'请'.$min_size.'个字符起\'); </script>
		提交被拒绝！'.$type.'请'.$min_size.'个字符起</body></html>');
	if (abs($len_limi) > 0) {
		if ($n > $len_limi) die('<script> main.addSubmitSafe_(\'i\', \'提交被拒绝！'.$type.'字数'.$n.'超出当前限量'.$len_limi.'\'); </script>
			提交被拒绝！'.$type.'字数'.$n.'超出当前限量'.$len_limi.'</body></html>');
	}
}

//过滤词汇
function filter_badwords($text) {
	$badwords = @file('inc/badword.php');
    if ($badwords) $badwords = array_map('text_v2_to_utf8', $badwords);
	if ($badwords) {
		if ($text) {
			$badwords = array_filter(preg_replace('/<\?[^\n\r]*\?>[\n\r\s]*/', '', $badwords));
			foreach($badwords as $badword) {
				$badword = trim($badword);
				if ($badword != '') {
					$badword = preg_replace('/[0-9a-z]|[\x80-\xff]{2}/iU', '$0([^0-9a-z\x80-\xff]|(&[#a-z0-9]+;)| )*', $badword);
					$badword = preg_replace('/\(\[\^0-9a-z\\\x80-\\\xff\]\|\(&\[#a-z0-9\]\+;\)\| \)\*$/i', '', $badword);
					$badword = preg_replace('/^\(\[\^0-9a-z\\\x80-\\\xff\]\|\(&\[#a-z0-9\]\+;\)\| \)\*/i', '', $badword);
					if (preg_match('/'.$badword.'/i', $text, $matches)) {
                        if (isset($_POST['act']) && $_POST['act'] === 'write') {
                            write_finish(false, '拒绝！内容有禁用词汇，请修改后重新提交。', '', 422);
                        }
                        management_finish(false, '内容有禁用词汇，请修改后重新提交。', 422);
					}
					unset($matches);
				}
			}
		}
	}
}

// Retry per handle. Never proceed on an unlocked stream.
function f_lock($fp) {
    // Short contention should not stall a request for two seconds.
    $deadline = microtime(true) + 4;
    $pause = 10000;
    while (true) {
        if (flock($fp, LOCK_EX | LOCK_NB)) return true;
        $remaining = (int)(($deadline - microtime(true)) * 1000000);
        if ($remaining <= 0) return false;
        usleep(min($pause, $remaining));
        $pause = min($pause * 2, 200000);
    }
}

//定位写文件
function file_seek_put_contents($file, $text, $loc = 0, $mode = 'rb+') {
    $fp = @fopen($file, $mode);
    if (!$fp) return false;
    if (!f_lock($fp) || @fseek($fp, $loc) !== 0) {
        @flock($fp, LOCK_UN);
        fclose($fp);
        return false;
    }
    $length = strlen($text);
    $written = 0;
    while ($written < $length) {
        $count = @fwrite($fp, substr($text, $written));
        if ($count === false || $count === 0) break;
        $written += $count;
    }
    @flock($fp, LOCK_UN);
    fclose($fp);
    return $written === $length;
}

//找可用的空闲空间
function find_space($strlen) {
	global $GET_POS, $DEL_SPA;
	$DEL_SPA = array();
	if ($fp = @fopen('data/space.txt', 'rb')) {
        if (!f_lock($fp)) { fclose($fp); throw new RuntimeException('无法锁定空闲空间索引'); }
		while (!feof($fp)) {
    	    if ($line = fread($fp, INDEX_WIDTH)) { //一步一步
				$here = ftell($fp) - INDEX_WIDTH;
				if (strstr($line, '|')) {
					list($l, $r) = @explode('|', $line);
					$l = trim($l);
					$r = trim($r);
					if ((is_numeric($l) && $l > 0) && (is_numeric($r) && $r > 0)) {
						if ($l < 15 || $r < LIST_SIZE) {
							$DEL_SPA[] = $here;
							continue;
						}
						$diff = $r - $strlen;
						if ($diff >= 0) {
							$GET_POS = array($l, $here, $l + $strlen, $diff);
							if ($diff < LIST_SIZE) {
								$DEL_SPA[] = $here;
								break;
							}
							//彻底遍历一遍data/space.txt
							//break;
						}
					}
				}
			}
		}
		if (isset($GET_POS) && is_array($GET_POS)) {
			//if ($GET_POS[0] >= 15) {
				$loc = $GET_POS[0];
			//}
		}
		flock($fp, LOCK_UN);
		fclose($fp);
	}
	if (!isset($loc)) {
		$loc = file_size('data/file.php');
	}
	return $loc;
}

//优化处理空闲空间
function comb_space() {
	global $GET_POS, $DEL_SPA, $ADD_SPA;
	$b1 = is_array($GET_POS) && count($GET_POS) == 4 ? true : false;
	$b2 = is_array($DEL_SPA) && count($DEL_SPA) > 0 ? true : false;
	$b3 = is_array($ADD_SPA) && count($ADD_SPA) > 0 ? true : false;
	if ($b1 || $b2 || $b3) {
		if ($fp = @fopen('data/space.txt', 'c+b')) {
            if (!f_lock($fp)) { fclose($fp); throw new RuntimeException('无法锁定空闲空间索引'); }
			if ($b1) {
				if (is_numeric($GET_POS[1]) && $GET_POS[1] >= 0 && $GET_POS[1] % INDEX_WIDTH == 0 && 
					is_numeric($GET_POS[2]) && $GET_POS[2] >= 15 &&
					is_numeric($GET_POS[3]) && $GET_POS[3] >= LIST_SIZE
				) {
					fseek($fp, $GET_POS[1], SEEK_SET);
					fwrite($fp, str_pad($GET_POS[2].'|'.$GET_POS[3], INDEX_WIDTH, ' '));
					unset($GET_POS);
				}
			}
			if ($b2) {
				$reg = str_pad('', INDEX_WIDTH, 'X');
				foreach ($DEL_SPA as $pos) {
					if (is_numeric($pos) && $pos >= 0 && ($pos % INDEX_WIDTH == 0)) {
						fseek($fp, $pos, SEEK_SET);
						fwrite($fp, $reg);
					}
				}
				unset($DEL_SPA, $pos);
				fseek($fp, 0, SEEK_END);
				$eof = ftell($fp);
				$pos = $size = 0;
				while ($pos < $eof) {
					fseek($fp, $pos, SEEK_SET);
        			$content = fread($fp, INDEX_WIDTH * 200);
					$pos = ftell($fp);
					$content = str_replace($reg, '', $content);
					if ($content != '') {
						fseek($fp, $size, SEEK_SET);
						fwrite($fp, $content);
					}
					$size += strlen($content);
					unset($content);
				}
				if ($size < $pos) {
					ftruncate($fp, $size - $size % INDEX_WIDTH);
				}
			}
			if ($b3) {
				foreach ($ADD_SPA as $spa) {
					if (strlen($spa) == INDEX_WIDTH) {
						list($loc, $len) = explode('|', $spa);
						$len = abs(trim($len));
						if (is_numeric($loc) && $loc >= 15 &&
							is_numeric($len) && $len >= LIST_SIZE) {
							fseek($fp, 0, SEEK_END);
							fwrite($fp, $spa);
						}
					}
				}
				unset($ADD_SPA);
			}
			flock($fp, LOCK_UN);
			fclose($fp);
		}
	}
}

if (isset($_GET['media'])) th_photo_endpoint($web);
if (!$th_json_post) {
?><!DOCTYPE html>
<html lang="zh">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<title></title>
<script language="javascript" type="text/javascript" src="inc/main.js?v=<?= rawurlencode(th_update_version()) ?>"></script>
</head>
<body>
<?php
}
if (!isset($_POST['act'])) $_POST['act'] = '';
if (!isset($_REQUEST['act'])) $_REQUEST['act'] = '';
define('ADMIN_POWER', th_admin_authorized());
if (in_array($_POST['act'], array('set','area_to','reply','chk','del'), true)) {
    $token = $_POST['delete_token'] ?? null;
    if (!ADMIN_POWER || !is_string($token) || !hash_equals(text_v2_delete_token(), $token)) {
        http_response_code(403);
        management_finish(false, '登录已失效或权限不足，请重新登录。', 403, '验证失败');
    }
}

//填写
if ($_POST['act'] === 'write') :
    $GLOBALS['th_publish_stage'] = 'integrity';
    if (!function_exists('th_runtime_health')) write_finish(false, '更新组件版本不一致，请重新安装完整升级包。', '', 503);
    $runtime = th_runtime_health();
    if (!$runtime['ok']) {
        write_finish(false, '网站程序文件未同步（'.implode('、', array_slice($runtime['issues'],0,4)).'），请到版本更新中心重新安装当前版本。', '', 503);
    }
    $GLOBALS['th_publish_stage'] = 'validation';

    // A valid admin session or DAY_SIZE=0 bypasses daily limits entirely.
    // Do not access $today/$fd in those cases (PHP 8 throws ValueError).
    $ip = user_ip();
    $track_daily = !ADMIN_POWER && defined('DAY_SIZE') && is_numeric(DAY_SIZE) && DAY_SIZE > 0;
    $today = $track_daily ? gmdate('Ymd', time() + floatval($web['time_pos']) * 3600) : '';
    $fd = $track_daily ? '__temp__/'.$today.'/'.hash('sha256', $ip).'.txt' : '';
    if ($track_daily && is_file($fd)) {
        $n = abs((int)@file_get_contents($fd));
        if ($n >= DAY_SIZE) {
            write_finish(false, '已达到今日发表上限：'.DAY_SIZE.' 条', '', 429);
        }
    }

    if (!is_dir('data') && !@mkdir('data', 0775, true)) {
        write_finish(false, '数据库目录无法创建，请检查 data 目录权限', '', 500);
    }
    if (!file_exists('data/file.php') && @file_put_contents('data/file.php', '<?php die(); ?>', LOCK_EX) === false) {
        write_finish(false, '数据库文件无法创建，请检查目录写权限', '', 500);
    }
    if (!file_exists('data/index.txt') && @file_put_contents('data/index.txt', '', LOCK_EX) === false) {
        write_finish(false, '数据库索引无法创建，请检查目录写权限', '', 500);
    }
    if (!file_exists('data/space.txt') && @file_put_contents('data/space.txt', '', LOCK_EX) === false) {
        write_finish(false, '数据库空间索引无法创建，请检查目录写权限', '', 500);
    }
	
	$fs = file_size('data/index.txt');
	if ($fs % INDEX_WIDTH != 0) {
        write_finish(false, '数据库索引结构异常：请检查 INDEX_WIDTH 配置与 index.txt 文件，不要继续提交。', '', 500);
	}
	
    $selected_area = isset($_POST['posttype']) && is_scalar($_POST['posttype']) ? abs((int)$_POST['posttype']) : 0;
    $posttype = isset($web['subarea'][$selected_area]) ? $selected_area : (int)array_key_first($web['subarea']);

	$subj = isset($_POST['subject']) && is_string($_POST['subject']) ? $_POST['subject'] : '';
    if ($subj !== '') {
        $problem = text_v2_problem($subj, SUBJ_SIZE, '题目');
        if ($problem !== '') write_finish(false, $problem, '', 422);
	} else {
		if ($web['subj_open'] == 11) {
            write_finish(false, '题目不能为空', '', 422);
		}
	}
    $text = isset($_POST['content']) && is_string($_POST['content']) ? $_POST['content'] : '';
    $problem = text_v2_problem($text, WORD_SIZE, '内容');
    if ($problem !== '') write_finish(false, $problem, '', 422);
    // Respect any configured forbidden words without changing the stored data.
    filter_badwords($subj);
    filter_badwords($text);

	if ($web['imcode_close'] !== 1) {
		if (isset($_COOKIE['regimcode_162100bbs']) && !ADMIN_POWER) {
			if ($_POST['imcode'] != $_COOKIE['regimcode_162100bbs']) {
                write_finish(false, '验证码不符，请重新输入', '', 422);
			}
		}
	}

    // Private settings are committed before publishing the record in index.txt.
    $expiry = isset($_POST['expiry']) && is_string($_POST['expiry']) ? $_POST['expiry'] : 'never';
    $expiration = 0;
    if ($expiry === '1d') $expiration=time()+86400;
    elseif ($expiry === '7d') $expiration=time()+7*86400;
    elseif ($expiry === '30d') $expiration=time()+30*86400;
    elseif ($expiry === 'custom') {
        $selected=th_expiry_from_post($_POST);
        if ($selected===null) write_finish(false,'请选择有效的未来日期、小时和分钟（北京时间）','',422);
        $expiration=$selected;
    } elseif ($expiry !== 'never') write_finish(false,'有效期参数不正确','',422);
    $password = isset($_POST['access_password']) && is_string($_POST['access_password']) ? $_POST['access_password'] : '';
    if ($password !== '' && (!text_v2_valid_utf8($password) || text_v2_length($password)<4 || strlen($password)>128))
        write_finish(false, '访问密码至少 4 个字符，不超过 128 字节', '', 422);
    if (isset($_POST['access_password']) && !is_string($_POST['access_password']))
        write_finish(false,'访问密码格式不正确','',422);
    $password_digest = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : '';
    if ($password !== '' && (!is_string($password_digest) || $password_digest === ''))
        write_finish(false,'服务器无法安全生成密码哈希，留言未发布','',500);
    $GLOBALS['th_publish_stage'] = 'metadata-preflight';
    // Preflight the new metadata store BEFORE touching legacy message bytes.
    // Older sites may allow editing existing data files but forbid creating
    // entry_meta.php or lock files in the data/ directory.
    try {
        th_metadata_preflight();
    } catch (Throwable $error) {
        write_finish(false, '无法发布：'.$error->getMessage(), '', 503);
    }
    if (th_photo_ids($text)) {
        try { th_photo_validate_refs(th_photo_read(),th_photo_ids($text),th_photo_ids($text),th_photo_owner()); }
        catch(Throwable $e) { write_finish(false,'图片未上传、已失效或超出数量限制，请检查后重试', '',422); }
    }
    // A global advisory lock also serializes new writes that allocate old free slots.
    $write_lock = @fopen('data/.th-write.lock', 'c');
    if (!$write_lock || !@flock($write_lock, LOCK_EX)) write_finish(false,'写入锁定失败，请重试','',503);
	$strput = time().''.($web['ip_open'] !== 0 ? $ip : '').'|'.$posttype.'|'.text_v2_pack($subj, $text).'|'.($web['review'] == 1 && !ADMIN_POWER ? '|' : ' ').'';
	$strlen = strlen($strput);
	
    $GLOBALS['th_publish_stage'] = 'legacy-slot';
	try { $loc = find_space($strlen); }
    catch (Throwable $error) {
        write_finish(false, '数据库空间索引读取失败，留言未发布。请检查 data/space.txt。', '', 503);
    }

	if ($loc > INT_MAX || strlen($loc.'|'.$strlen) > INDEX_WIDTH) {
        write_finish(false, '数据文件容量达到系统上限', '', 507);
	}
	
	if (file_size('data/index.txt') > INT_MAX) {
        write_finish(false, '数据库索引容量达到系统上限', '', 507);
	}

    $GLOBALS['th_publish_stage'] = 'record-write';
	//处理数据文件
	if (!file_seek_put_contents('data/file.php', $strput, $loc)) {
        write_finish(false, '无法保存留言，服务器数据库目录可能没有写权限', '', 500);
	}
    $new_id = th_entry_id($loc, $strlen, explode('|', $strput));
    try { th_photo_bind($text,$new_id); }
    catch(Throwable $e) { write_finish(false,$e->getMessage(),'',422); }
    unset($text, $strput);
    $GLOBALS['th_publish_stage'] = 'metadata-commit';
    try {
        // The metadata sidecar is an explicit part of this transaction: never expose a
        // password-protected or expiring entry before its access restrictions exist.
        th_metadata_update(function ($all) use ($new_id, $expiration, $password_digest, $loc, $strlen) {
            $all[$new_id] = array('slot'=>$loc.'|'.$strlen,'expires_at'=>$expiration,
                'pinned'=>false,
                'password_hash'=>$password_digest);
            return $all;
        });
    } catch (Throwable $error) {
        write_finish(false, '留言未发布：权限设置保存失败（'.$error->getMessage().'）', '', 503);
    }

    $GLOBALS['th_publish_stage'] = 'index-commit';
	//处理索引文件
    if (@file_put_contents('data/index.txt', str_pad($loc.'|'.$strlen, INDEX_WIDTH, ' '), LOCK_EX | FILE_APPEND) === false) {
        write_finish(false, '无法保存留言，服务器数据库目录可能没有写权限', '', 500);
	}
	
    $GLOBALS['th_photo_committed']=true;
    $GLOBALS['th_publish_stage'] = 'committed';
    // The index append is the durable commit. Compaction is best effort: an
    // exception here must not turn a successful post into a misleading 500.
    try { comb_space(); }
    catch (Throwable $error) { error_log('TxtHarbor optional free-space maintenance failed: '.$error->getMessage()); }
    @flock($write_lock, LOCK_UN); @fclose($write_lock);

    if ($track_daily) {
        // Daily statistics are not part of the database commit; missing files
        // must never turn a successfully saved message into an HTTP 500.
        if (!is_dir('__temp__/'.$today)) @mkdir('__temp__/'.$today, 0775, true);
        if (is_dir('__temp__/'.$today)) {
            $n = (is_file($fd) ? abs((int)@file_get_contents($fd)) : 0) + 1;
            @file_put_contents($fd, (string)$n, LOCK_EX);
            if ($date_all = @glob('__temp__/*', GLOB_ONLYDIR)) {
                foreach ($date_all as $date) {
                    // Only daily YYYYMMDD quota folders may be deleted.
                    // Never delete password_attempts or other authentication state.
                    $folder=basename($date);
                    if ($date !== '__temp__/'.$today && preg_match('/^\d{8}$/D', $folder)) deldir($date);
                }
            }
        }
    }

    // A JSON response proves the index append succeeded before redirect.
    // The client navigates to the exact record's unique index key.
    if ($password !== '' && $password_digest !== '') {
        try {
            th_share_remember($new_id,$password,$password_digest);
        } catch(Throwable $e) {
            error_log('TxtHarbor: cannot remember temporary share link for browser session: '.$e->getMessage());
        }
    }
    $posted_url = './?focus='.$loc.'-'.$strlen;
    write_finish(true, '发布成功，正在打开刚刚提交的留言…', $posted_url, 200, 'entry.php?id='.$new_id);

// 单条和批量操作均使用当前索引中的留言 ID，客户端不提供写入位置。
elseif (in_array($_POST['act'], array('chk','area_to','del','reply'), true)) :
    $action = $_POST['act'];
    $GLOBALS['th_publish_stage'] = 'manage-'.$action;
    $lock = @fopen('data/.th-write.lock', 'c');
    if (!$lock || !f_lock($lock)) management_finish(false, '数据库繁忙，请重试', 503);
    try {
        $ids = $action === 'reply' ? array($_POST['reply_id'] ?? '') : ($_POST['id'] ?? array());
        if ($th_json_post && (!is_array($ids) || (string)count($ids) !== ($_POST['selection_count'] ?? '')))
            management_finish(false, '选择的留言数量不一致，操作已取消。', 422);
        $selected = th_selected_entries($ids);
    } catch (InvalidArgumentException | OutOfBoundsException $error) {
        management_finish(false, '留言列表有变化，本次操作已取消，请重新选择。', 409, '操作已取消');
    } catch (Throwable $error) {
        error_log('TxtHarbor management read failed: '.$error->getMessage());
        management_finish(false, '无法读取留言，请检查索引和扩展信息文件。', 503);
    }

    if ($action === 'reply') {
        $reply_entry = reset($selected);
        $reply_text = $_POST['content'] ?? null;
        if ($reply_entry['pending'] || !is_string($reply_text) || text_v2_problem($reply_text, WORD_SIZE, '回复') !== '')
            management_finish(false, '留言待审核或回复内容不合法', 422);
        filter_badwords($reply_text);
        try {
            th_metadata_update(function($all) use($reply_entry, $reply_text) {
                $all[$reply_entry['id']]['reply'] = $reply_text;
                return $all;
            });
        } catch (Throwable $error) {
            management_finish(false, '回复保存失败', 503);
        }
        management_finish(true, '回复已保存');
    }

    if ($action === 'chk' || $action === 'area_to') {
        $target = $_POST['area_to'] ?? '';
        if ($action === 'area_to' && (!is_string($target) || !preg_match('/^[0-9]$/D', $target) || !isset($web['subarea'][$target])))
            management_finish(false, '所选分类不存在', 422);
        $fp = @fopen('data/file.php', 'rb+');
        if (!$fp || !f_lock($fp)) management_finish(false, '无法锁定留言文件', 503);
        $changed = 0;
        foreach ($selected as $entry) {
            if ($action === 'chk') {
                if (!$entry['pending']) continue;
                $at = $entry['loc'] + $entry['len'] - 2;
                $expected = '||';
                $replacement = '| ';
            } else {
                if (strlen($entry['area']) !== 1 || $entry['area'] === $target) continue;
                // The optional IP follows the timestamp and can have variable length.
                $at = $entry['loc'] + 11 + strlen($entry['ip']);
                $expected = $entry['area'];
                $replacement = $target;
            }
            if (fseek($fp, $at) !== 0 || fread($fp, strlen($expected)) !== $expected ||
                fseek($fp, $at) !== 0 || fwrite($fp, $replacement) !== strlen($replacement))
                management_finish(false, '写入中断，请刷新查看已处理的留言', 503);
            $GLOBALS['th_list_changed'] = true;
            ++$changed;
        }
        fclose($fp);
        management_finish(true, $changed ? ($action==='chk'?'已核准 ':'已修改分类 ').$changed.' 条留言' : '所选留言无需更改');
    }

    // Only recycle slots after the corresponding index records are removed.
    $th_deleted_ids = array_keys($selected);
    try { th_photo_mark_detach($th_deleted_ids); }
    catch(Throwable $e) { management_finish(false,'无法登记图片清理任务，留言未删除，请检查 data 目录',503); }
    $ADD_SPA = array();
    $index = @fopen('data/index.txt', 'rb+');
    if (!$index || !f_lock($index)) management_finish(false, '无法锁定索引', 503);
    $before = stream_get_contents($index);
    if ($before === false || strlen($before) !== fstat($index)['size'] || strlen($before) % INDEX_WIDTH !== 0)
        management_finish(false, '索引读取失败', 503);
    $cursor = 0;
    $after = '';
    foreach ($selected as $entry) {
        $pos = $entry['pos'];
        $slot = $entry['loc'].'|'.$entry['len'];
        if ($pos < $cursor || trim(substr($before, $pos, INDEX_WIDTH)) !== $slot)
            management_finish(false, '索引已变化，请刷新页面', 409);
        $after .= substr($before, $cursor, $pos - $cursor);
        $cursor = $pos + INDEX_WIDTH;
        $ADD_SPA[] = str_pad($slot, INDEX_WIDTH, ' ');
    }
    $after .= substr($before, $cursor);
    if (!rewind($index) || ($after !== '' && fwrite($index, $after) !== strlen($after)) ||
        !ftruncate($index, strlen($after)) || !fflush($index)) {
        if (!rewind($index) || fwrite($index, $before) !== strlen($before) || !ftruncate($index, strlen($before)) || !fflush($index))
            error_log('TxtHarbor: index rollback failed, restore data/index.txt from backup');
        management_finish(false, '索引写入失败，请检查备份', 503);
    }
    fclose($index);
    $GLOBALS['th_list_changed'] = true;
    if ($after === '') {
        // Never truncate the body while a stale free-space map may still refer to it.
        if (file_put_contents('data/space.txt', '', LOCK_EX) !== 0 ||
            file_put_contents('data/file.php', '<?php die(); ?>', LOCK_EX) !== 15)
            error_log('TxtHarbor: empty archive storage could not be reset');
    } else {
        try { comb_space(); }
        catch (Throwable $error) { error_log('TxtHarbor free-space update failed: '.$error->getMessage()); }
    }
    $cleanupError='';
    try {
        if (is_file(th_photo_path())) {
            th_photo_detach($selected);
            $GLOBALS['th_cloud_cleanup']=th_photo_due(th_photo_read());
        }
    } catch(Throwable $e) { $cleanupError='留言已删除，图片清理登记失败，请检查图片索引'; }
    // Never drop access restrictions before the index deletion has succeeded.
    if ($th_deleted_ids) {
        try {
            th_metadata_update(function($all) use($th_deleted_ids) {
                foreach($th_deleted_ids as $id) unset($all[$id]);
                return $all;
            });
        } catch (Throwable $e) {
            $cleanupError='留言索引已删除，但扩展信息清理失败，请检查 data/entry_meta.php';
        }
    }
    fclose($lock);
    th_photo_background(true);
    if ($cleanupError!=='') management_finish(false,$cleanupError,503);
    management_finish(true, '已删除 '.count($selected).' 条留言');

elseif ($_POST['act'] === 'set') :
	if ($_POST['password'] == '') {
		$psw = $web['password'];
	} else {
		if (preg_match('/[\s\r\n]+/', $_POST['password'])) {
			die('<script> main.addSubmitSafe_(\'i\', \'管理密码不能有空格\', \'htmlbody.location.reload();\'); </script>
		<a href="./">管理密码不能有空格</a></body></html>');
		}
		if (strlen($_POST['password']) > 30 || strlen($_POST['password']) < 3) {
			die('<script> main.addSubmitSafe_(\'i\', \'管理密码长度是3-30字符\', \'htmlbody.location.reload();\'); </script>
		<a href="./">管理密码长度是3-30字符</a></body></html>');
		}
		$psw = md162100($_POST['password']);
	}

	$text = '<?php
//@ini_set(\'memory_limit\', \'-1\');
//@ini_set(\'memory_limit\', \'20M\');
@ header("content-type: text/html; charset=UTF-8");
@ini_set(\'display_errors\', false);
@error_reporting(E_ERROR | E_WARNING | E_PARSE);

if (PHP_VERSION < 5) die(\' ERROR! PHP_VERSION 小于 5 \');

$_GET = preg_replace(\'/[\r\n\\\'\"\>\<\&]+/i\', \'\', $_GET);

/*  ┏━━━━━━━━━━━━━━━━━━━━━━━━━━━┓  */
/*  ┃ --------数据库file.php--------                       ┃  */
/*  ┃ 时间戳|类别|内容|是否（留空格开启审核）+管理员回复   ┃  */
/*  ┃ 0000000000|X|X|X    总计16字节                       ┃  */
/*  ┃                                                      ┃  */
/*  ┃ --------索引库index.txt--------                      ┃  */
/*  ┃ 在file.php中的指针位置|数据长度，如：                ┃  */
/*  ┃ 2147483647|9999      总计约15字节                    ┃  */
/*  ┃                                                      ┃  */
/*  ┃ --------索引补丁库space.txt--------                  ┃  */
/*  ┃ 在file.php中的：空闲数据长度|空闲空间指针位置，如：  ┃  */
/*  ┃ 2147483647|9999                                      ┃  */
/*  ┗━━━━━━━━━━━━━━━━━━━━━━━━━━━┛  */

//站点状态
$web[\'site_close\'] = '.(abs($_POST['site_close']) != 1 ? 0 : 1).';
// 使用 php tools/hash_password.php 生成自己的管理密码摘要。
$web[\'password\'] = \''.$psw.'\';
//站点名称
$web[\'sitename\'] = '.var_export(!empty($_POST['sitename']) ? text_filter($_POST['sitename'], '') : '留言吧', true).';
//站点口号
$web[\'sitefirm\'] = '.var_export(!empty($_POST['sitefirm']) ? text_filter($_POST['sitefirm'], '') : '', true).';
//时区调整
$web[\'time_pos\'] = \''.(float)$_POST['time_pos'].'\';
//每页页码
$web[\'pagesize\'] = '.(is_numeric($_POST['pagesize']) && $_POST['pagesize'] > 0 ? abs($_POST['pagesize']) : 30).';
//排序方式 1倒序 2正序
$web[\'order\']    = '.((int)($_POST['order'] ?? 1) === 2 ? 2 : 1).';
';
    // Category numbers are persisted in the legacy record. Never renumber survivors.
    $categoryLock=@fopen('data/.th-write.lock','c');
    if (!$categoryLock || !flock($categoryLock,LOCK_EX)) management_finish(false,'无法锁定分类，请重试',503);
    if (!is_string($_POST['category_version']??null) ||
        !hash_equals(hash('sha256',serialize($web['subarea'])),$_POST['category_version']))
        management_finish(false,'分类或页面版本已变化，请刷新设置页再保存',409);
    $area_new=[];
    $old=$web['subarea'];
    $used=[];
    $kept=(array)($_POST['subarea']??[]);
    $new=(array)($_POST['add_area']??[]);
    if (array_diff_key($old,$kept) || $new) {
        try {
            if (is_file('data/index.txt') && filesize('data/index.txt')) {
                foreach (th_entries_iter(null,null,true,null,true) as $row) $used[(int)$row['area']]=true;
            }
        } catch(Throwable $error){management_finish(false,'留言索引无法读取，未修改分类',503);}
        if (array_intersect_key(array_diff_key($old,$kept),$used))
            management_finish(false,'此分类仍有留言，请在留言管理中先更改这些留言的分类',422);
    }
    foreach ($kept as $key=>$name) {
        if (!isset($old[$key])) management_finish(false,'分类已变更，请刷新重试',409);
        $area_new[$key]=$name;
    }
    foreach ($new as $name) {
        if (is_string($name) && trim($name)==='') continue;
        $free=array_diff(range(0,9),array_keys($area_new),array_keys($used));
        if (!$free) management_finish(false,'没有可用分类编号，请先迁移原分类的留言',422);
        $area_new[reset($free)]=$name;
    }
    foreach ($area_new as $key=>$name) {
        if (!is_string($name) || text_v2_problem(trim($name),30,'留言分类')!=='')
            management_finish(false,'分类名请填写 1 至 30 字，删除请点 ×',422);
        $area_new[$key]=text_filter(trim($name));
    }
    if (count(array_unique($area_new))!==count($area_new)) management_finish(false,'分类名称不能重复',422);
	$text .= '
//留言分类
$web[\'subarea\'] = '.var_export($area_new, true).';

//PHP_INT_MAX 2147483647
define(\'INT_MAX\', PHP_INT_MAX > 9999999999 ? 9999999999 : PHP_INT_MAX);
//最小数据长度
define(\'LIST_SIZE\', 16);
//留言最少字数
define(\'MIN_SIZE\', '.(is_numeric($_POST['min_size']) && $_POST['min_size'] > 0 ? $_POST['min_size'] : 7).');
//留言主题最多字数
define(\'SUBJ_SIZE\', '.(is_numeric($_POST['subj_size']) && $_POST['subj_size'] <= 100 ? abs($_POST['subj_size']) : 100).');
//单次留言（回复）最多字数
define(\'WORD_SIZE\', 9999);
//索引单位宽度，数据库file.php承载极限2147483647 + WORD_SIZE，约2GB
//define(\'INDEX_WIDTH\', strlen(INT_MAX) + 1 + strlen(WORD_SIZE));
define(\'INDEX_WIDTH\', 15);
//文本区域限高折叠
define(\'MAXHEIGHT_SIZE\', '.(is_numeric($_POST['maxheight_size']) && $_POST['maxheight_size'] > 0 ? $_POST['maxheight_size'] : 0).');
//贴子每日每IP限量
define(\'DAY_SIZE\', '.(is_numeric($_POST['day_size']) && $_POST['day_size'] > 0 ? $_POST['day_size'] : 0).');
//审核 1开启 0关闭
$web[\'review\'] = '.(abs($_POST['review']) != 1 ? 0 : 1).';
//验证码 1关闭 0开启
$web[\'imcode_close\'] = '.(abs($_POST['imcode_close']) != 1 ? 0 : 1).';
//留言IP
$web[\'ip_open\'] = '.($_POST['ip_open'] != 1 ? 0 : (($_POST['ip_show'] ?? 0) == 1 ? 11 : 10)).';
'.(in_array((int)$_POST['subj_open'],[10,11],true) ? '//留言主题需要吗？
$web[\'subj_open\'] = '.abs($_POST['subj_open']).';
' : '$web[\'subj_open\'] = 0;'.PHP_EOL).'

//获取文件大小
function my_filesize($file) {
	$size = 0;
	if ($fp = @fopen($file, \'rb\')) {
		if (is_resource($fp)) {
			if (PHP_INT_SIZE < 8) { // 32bit
				if (0 === fseek($fp, 0, SEEK_END)) {
					$size = 0.0;
					$step = 0x7FFFFFFF;
					while ($step > 0) {
						if (0 === fseek($fp, - $step, SEEK_CUR)) {
							$size += floatval($step);
						} else {
							$step >>= 1;
						}
					}
				}
			} elseif (0 === fseek($fp, 0, SEEK_END)) {// 64bit
				$size = ftell($fp);
			}
		}
		@fclose($fp);
	}
	return $size;
}

function file_size($file) {
	if (!($size = filesize($file))) {
		$size = my_filesize($file);
	}
	clearstatcache();
	return $size;
}

';
	if (file_put_contents('config.php', $text, LOCK_EX) === strlen($text)) {
        if (function_exists('opcache_invalidate')) @opcache_invalidate(__DIR__.'/config.php', true);
		die('<script> main.addSubmitSafe_(\'ok\', \'配置成功！\', \'htmlbody.location.reload();\'); </script>
		<a href="./">配置成功！</a></body></html>');
	} else {
		die('<script> main.addSubmitSafe_(\'i\', \'配置失败！请稍后再试\', \'htmlbody.location.reload();\'); </script>
		<a href="./"配置失败！请稍后再试</a></body></html>');
	}

// Legacy online upgrades are deliberately retired. Never fetch old 162100 upgrade packages.
elseif (isset($_REQUEST['act']) && $_REQUEST['act'] == 'upgrade') :
    if (!ADMIN_POWER) die('管理权限不足。</body></html>');
    die('<p>旧升级通道已经停用。请打开 <a href="update.php" target="_top">GitHub 版本更新中心</a>。</p></body></html>');

else :
	die('<script> main.addSubmitSafe_(\'i\', \'错误的命令！\'); </script>
	错误的命令！</body></html>');

endif;

?>
</body>
</html>
