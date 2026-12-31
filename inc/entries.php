<?php
/* TxtHarbor-build:1.6.5 */
/** TxtHarbor v1.5 entry extension. Old byte-indexed record data is read-only. */
require_once __DIR__.'/content.php';
const TH_META_PREFIX = "<?php exit; ?>\n";
require_once __DIR__.'/photos.php';
if (PHP_SAPI==='cli' && realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__ && ($argv[1]??'')==='clean-photos') {
    echo th_photo_collect(50)." images cleaned\n";
    exit;
}
function th_meta_path() { return dirname(__DIR__).'/data/entry_meta.php'; }
function th_meta_guard_path() { return dirname(__DIR__).'/data/entry_meta_guard.php'; }
/**
 * File metadata is kept separate from the old byte-indexed data store.
 * Read with a shared advisory lock to protect Windows/in-place fallbacks.
 */
function th_metadata_read($already_locked = false) {
    $path = th_meta_path();
    $mutex = null;
    if (!$already_locked && is_file(dirname($path).'/.th-meta.lock')) {
        $mutex = @fopen(dirname($path).'/.th-meta.lock', 'rb');
        if ($mutex && !@flock($mutex, LOCK_SH)) {
            @fclose($mutex);
            throw new RuntimeException('留言权限数据暂时无法锁定，请重试');
        }
    }
    try {
        if (!is_file($path)) {
            if (is_file(th_meta_guard_path())) throw new RuntimeException('留言权限数据缺失；已停止访问，请管理员恢复 data/entry_meta.php');
            return array();
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || strncmp($raw, TH_META_PREFIX, strlen(TH_META_PREFIX)) !== 0) {
            throw new RuntimeException('留言权限数据无法读取，已停止访问');
        }
        $data = json_decode(substr($raw, strlen(TH_META_PREFIX)), true);
        if (!is_array($data) || !isset($data['entries']) || !is_array($data['entries'])) {
            throw new RuntimeException('留言权限数据不完整，已停止访问');
        }
        return $data['entries'];
    } finally {
        if ($mutex) { @flock($mutex, LOCK_UN); @fclose($mutex); }
    }
}
/** Fail before touching the old record when new metadata cannot be stored. */
function th_metadata_preflight() {
    $dir = dirname(th_meta_path());
    if (!is_dir($dir)) throw new RuntimeException('data 目录不存在');
    $meta = th_meta_path();
    $lock = $dir.'/.th-meta.lock';
    // Directory creation is needed on the first write; existing writable files
    // support hosts that prohibit directory changes while allowing data writes.
    if (!is_writable($dir) && (!is_file($meta) || !is_writable($meta) || !is_file($lock) || !is_writable($lock))) {
        throw new RuntimeException('data 目录无法创建留言权限文件；请给 PHP 运行账户 data 目录写入权限');
    }
    // A missing or malformed protected sidecar is never replaced silently.
    th_metadata_read();
}
/** Rewrite with a lock and restore old bytes on a failed in-place fallback. */
function th_meta_inplace_replace($path, $bytes) {
    $fp = @fopen($path, 'c+b');
    if (!$fp || !@flock($fp, LOCK_EX)) {
        if ($fp) @fclose($fp);
        return false;
    }
    try {
        @rewind($fp);
        $original = @stream_get_contents($fp);
        if (!is_string($original)) return false;
        @rewind($fp);
        $length = strlen($bytes);
        $offset = 0;
        while ($offset < $length) {
            $n = @fwrite($fp, substr($bytes, $offset));
            if ($n === false || $n === 0) break;
            $offset += $n;
        }
        $ok = $offset === $length && @ftruncate($fp, $length) && @fflush($fp);
        if (!$ok) {
            @rewind($fp);
            @fwrite($fp, $original);
            @ftruncate($fp, strlen($original));
            @fflush($fp);
        }
        return $ok;
    } finally {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
}
/** Atomic sidecar updates on POSIX; Windows/limited hosts use locked fallback. */
function th_metadata_update($callback) {
    $dir = dirname(th_meta_path());
    th_metadata_preflight();
    $lock = @fopen($dir.'/.th-meta.lock', 'c');
    if (!$lock || !@flock($lock, LOCK_EX)) {
        if ($lock) @fclose($lock);
        throw new RuntimeException('无法获得留言设置文件锁，请检查 data 目录的 .th-meta.lock 权限');
    }
    try {
        $entries = th_metadata_read(true);
        $new = $callback($entries);
        if (!is_array($new)) throw new RuntimeException('无效的留言元数据');
        $json = json_encode(array('version'=>1, 'entries'=>$new), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
        if ($json === false) throw new RuntimeException('留言设置序列化失败');
        $bytes = TH_META_PREFIX.$json;
        // Guard is durable and always written before metadata becomes public.
        if (!is_file(th_meta_guard_path()) && @file_put_contents(th_meta_guard_path(), '<?php exit; ?>', LOCK_EX) === false) {
            throw new RuntimeException('无法创建留言保护标记，请检查 data 目录权限');
        }
        if (is_writable($dir)) {
            $tmp = $dir.'/entry_meta_'.bin2hex(random_bytes(8)).'.php';
            if (@file_put_contents($tmp, $bytes, LOCK_EX) === false) throw new RuntimeException('写入权限文件失败，请检查 data 目录权限');
            @chmod($tmp, 0600);
            if (@rename($tmp, th_meta_path())) return $new;
            // Windows or restricted hosts may not allow replacing a file via rename.
            @unlink($tmp);
        }
        if (!is_file(th_meta_path()) || !is_writable(th_meta_path()) || !th_meta_inplace_replace(th_meta_path(), $bytes)) {
            throw new RuntimeException('权限文件无法替换；请检查 data/entry_meta.php 的写入权限');
        }
        return $new;
    } finally { @flock($lock, LOCK_UN); @fclose($lock); }
}
function th_entry_id($loc, $len, $row) {
    return substr(hash('sha256', (string)$loc."\0".(string)$len."\0".(string)($row[0]??'')."\0".(string)($row[2]??'')), 0, 24);
}
// Compare the edit form snapshot, including settings, before changing any attachments.
function th_entry_revision($entry) {
    return hash('sha256',serialize(array_intersect_key($entry,array_flip([
        'id','subject','content','expires_at','pinned','edited_at','password_hash','pending','area'
    ]))));
}
function th_entry_find($id, $meta = null) {
    if (!is_string($id) || !preg_match('/^[a-f0-9]{24}$/D', $id)) return null;
    $meta ??= th_metadata_read();
    // A locator is a hint, never permission. Match the live index slot and recompute the ID.
    $slot=$meta[$id]['slot']??null;
    if (is_string($slot) && preg_match('/^\d+\|\d+$/D',$slot)) {
        $index=@file_get_contents(dirname(__DIR__).'/data/index.txt');
        $width=defined('INDEX_WIDTH')?INDEX_WIDTH:15;
        if (is_string($index) && strlen($index)%$width===0) {
            $at=strpos($index,str_pad($slot,$width));
            if ($at!==false && $at%$width===0) {
                foreach (th_entries_iter($meta,[$id=>true],false,$at) as $entry) return $entry;
            }
        }
    }
    foreach (th_entries_iter($meta,[$id=>true]) as $entry) if ($entry['id'] === $id) return $entry;
    return null;
}
/** Scan current index instead of trusting a submitted record offset. */
function th_entries_scan($meta = null) {
    return iterator_to_array(th_entries_iter($meta), false);
}
/** Stream records so a detail lookup can stop as soon as the ID matches. */
function th_entries_iter($meta = null, $wanted = null, $thin=false, $only=null, $strict=false) {
    if ($meta === null) $meta = th_metadata_read();
    $base = dirname(__DIR__).'/data';
    $idx = @fopen($base.'/index.txt', 'rb');
    $body = @fopen($base.'/file.php', 'rb');
    if (!$idx || !$body) { if ($idx) fclose($idx); if ($body) fclose($body);
        if ($strict) throw new RuntimeException('留言索引无法读取，已停止清理');
        return; }
    $width = defined('INDEX_WIDTH') ? INDEX_WIDTH : 15;
    $size = @filesize($base.'/index.txt');
    if ($size === false || $size % $width !== 0) { fclose($idx); fclose($body); throw new RuntimeException('留言索引文件损坏'); }
    try {
        if ($only!==null && ($only<0 || $only%$width || fseek($idx,$only)!==0)) return;
        for ($pos=$only??0; $pos<$size && ($only===null || $pos===$only); $pos+=$width) {
            $line = trim(fread($idx, $width));
            if (!preg_match('/^(\d+)\|(\d+)$/D', $line, $parts)) {
                if ($strict) throw new RuntimeException('留言数据不完整，已停止清理');
                continue;
            }
            $loc=(int)$parts[1]; $len=(int)$parts[2];
            if ($loc < 15 || $len < 1 || $len > 10000000 || fseek($body, $loc) !== 0) {
                if ($strict) throw new RuntimeException('留言数据不完整，已停止清理');
                continue;
            }
            $raw = fread($body, $len);
            if (strlen($raw) !== $len) {
                if ($strict) throw new RuntimeException('留言数据不完整，已停止清理');
                continue;
            }
            $row = explode('|', $raw);
            if (count($row)<3 || !preg_match('/^\d{10}/', $row[0])) {
                if ($strict) throw new RuntimeException('留言数据不完整，已停止清理');
                continue;
            }
            $id=th_entry_id($loc, $len, $row);
            // Skip decoding unselected bodies during a management request.
            if ($wanted !== null && !isset($wanted[$id])) continue;
            $props=isset($meta[$id]) && is_array($meta[$id]) ? $meta[$id] : array();
            if (array_key_exists('password_hash', $props) && !is_string($props['password_hash']))
                throw new RuntimeException('密码保护记录无效，已暂停访问');
            if (array_key_exists('expires_at', $props) && (!is_int($props['expires_at']) || $props['expires_at'] < 0))
                throw new RuntimeException('留言有效期记录无效，已暂停访问');
            if ($thin) {
                yield ['id'=>$id,'loc'=>$loc,'len'=>$len,'pos'=>$pos,'area'=>$row[1],
                    'pinned'=>!empty($props['pinned']),'expires_at'=>$props['expires_at']??0];
                continue;
            }
            $content=text_v2_message($row[2]);
            if (isset($props['content']) && is_string($props['content'])) $content['content']=$props['content'];
            if (isset($props['subject']) && is_string($props['subject'])) $content['subject']=$props['subject'];
            yield array('id'=>$id,'loc'=>$loc,'len'=>$len,'pos'=>$pos,'ip'=>substr($row[0],10), 'area'=>$row[1],
                'created_at'=>(int)substr($row[0],0,10), 'subject'=>$content['subject'], 'content'=>$content['content'],
                'pinned'=>!empty($props['pinned']), 'expires_at'=>max(0,(int)($props['expires_at']??0)),
                'password_hash'=>isset($props['password_hash']) && is_string($props['password_hash']) ? $props['password_hash'] : '',
                'edited_at'=>(int)($props['edited_at']??0),
                'reply'=>isset($props['reply']) && is_string($props['reply']) ? $props['reply'] :
                    (count($row)===4 && trim($row[3])!=='' ? text_v2_reply($row[3]) : ''),
                'pending'=>count($row)===5 && trim($row[3])==='' && trim($row[4])==='');
        }
    } finally {
        fclose($idx);
        fclose($body);
    }
}
/** The index is already chronological. Keep that order within each group. */
function th_archive_entries($entries, $order) {
    $pinned = $regular = array();
    foreach ($entries as $entry) {
        if (!th_entry_visible($entry)) continue;
        if ($entry['pinned']) $pinned[] = $entry;
        else $regular[] = $entry;
    }
    if ($order !== 2) {
        $pinned = array_reverse($pinned);
        $regular = array_reverse($regular);
    }
    return array_merge($pinned, $regular);
}
function th_is_admin() { return defined('ADMIN_POWER') ? ADMIN_POWER : (function_exists('th_admin_authorized') && th_admin_authorized()); }
/** Parse custom expiry in Beijing local time. Explicit date/hour/minute fields
 * work in browsers with incomplete datetime-local time selection. Legacy
 * expiry_custom values remain accepted for old cached forms. */
function th_expiry_from_post($post) {
    $timezone = new DateTimeZone('Asia/Shanghai');
    if (isset($post['expiry_date']) || isset($post['expiry_hour']) || isset($post['expiry_minute'])) {
        $day = $post['expiry_date'] ?? null;
        $hour = $post['expiry_hour'] ?? null;
        $minute = $post['expiry_minute'] ?? null;
        if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) ||
            !is_string($hour) || !preg_match('/^(?:[01]\d|2[0-3])$/D', $hour) ||
            !is_string($minute) || !preg_match('/^[0-5]\d$/D', $minute)) return null;
        $value=$day.' '.$hour.':'.$minute;
        $format='!Y-m-d H:i';
        $check='Y-m-d H:i';
    } else {
        $value=$post['expiry_custom'] ?? null;
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T(?:[01]\d|2[0-3]):[0-5]\d$/D', $value)) return null;
        $format='!Y-m-d\\TH:i';
        $check='Y-m-d\\TH:i';
    }
    try {
        $date=DateTimeImmutable::createFromFormat($format,$value,$timezone);
        if (!$date || $date->format($check)!==$value || $date->getTimestamp()<=time()) return null;
        return $date->getTimestamp();
    } catch (Throwable $e) { return null; }
}
function th_entry_expired($entry) {return $entry['expires_at'] > 0 && $entry['expires_at'] <= time();}
/** A site-specific PHP session prevents cross-app PHPSESSID collisions. When
 * shared-host session.save_path is unwritable, use private system temporary storage.
 * Never silently continue with a non-persistent session: that breaks CSRF and unlock. */
function th_access_session_path() {
    $root=realpath(dirname(__DIR__)) ?: dirname(__DIR__);
    $folder=rtrim(sys_get_temp_dir(), '/\\').'/txtharbor-session-'.substr(hash('sha256',$root),0,20);
    $publicRoot=isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    if ($publicRoot && ($folder===$publicRoot || strpos($folder,rtrim($publicRoot,'/\\').DIRECTORY_SEPARATOR)===0))
        throw new RuntimeException('PHP 临时目录位于网站公开目录，拒绝存储访问凭据');
    if (!is_dir($folder)) @mkdir($folder,0700,true);
    if (is_dir($folder) && is_writable($folder)) {
        // Existing directory permissions must not expose session files to other users.
        $permissions=@fileperms($folder);
        if (DIRECTORY_SEPARATOR !== '\\' && $permissions !== false && ($permissions & 0077) !== 0) @chmod($folder,0700);
        $permissions=@fileperms($folder);
        if (DIRECTORY_SEPARATOR === '\\' || ($permissions !== false && ($permissions & 0077) === 0)) return $folder;
    }
    // Hosting providers sometimes prohibit PHP's system temporary directory.
    // In that case the preconfigured private session path is still permitted.
    $configured=session_save_path();
    if (is_string($configured) && $configured !== '') {
        $parts=explode(';',$configured); $path=end($parts); // PHP may prefix depth/mode
        if (is_dir($path) && is_writable($path)) return $configured;
    }
    throw new RuntimeException('PHP Session 存储不可写，请检查 PHP 临时目录或 session.save_path');
}
function th_access_session() {
    if (session_status()===PHP_SESSION_ACTIVE) return;
    if (session_status()===PHP_SESSION_DISABLED) throw new RuntimeException('服务器已禁用 PHP Session');
    if (headers_sent($file,$line)) throw new RuntimeException('响应已输出，无法建立会话：'.$file.':'.$line);
    if (ini_get('session.save_handler')==='files') {
        $store=th_access_session_path();
        if (@session_save_path($store)===false) throw new RuntimeException('无法指定 PHP Session 存储位置');
    }
    session_name('THSESSID');
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    ini_set('session.gc_maxlifetime','86400');
    $path=str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/entry.php'));
    $path=$path==='/' || $path==='.' ? '/' : rtrim($path,'/').'/';
    session_set_cookie_params(array('lifetime'=>0,'path'=>$path,
        'secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off',
        'httponly'=>true,'samesite'=>'Lax'));
    if (@session_start()!==true || session_status()!==PHP_SESSION_ACTIVE)
        throw new RuntimeException('PHP Session 无法启动或持久化，请检查服务器文件权限');
}
/** The browser holds only the opaque, HttpOnly PHP session cookie.
 * A short-lived share key stays server-side in its private session, never in permanent post data. */
function th_share_remember($id, $password, $hash) {
    if (!is_string($password) || $password==='' || !is_string($hash) || $hash==='') return;
    th_access_session();
    if (session_status()!==PHP_SESSION_ACTIVE) throw new RuntimeException('浏览器会话不可用');
    if (!isset($_SESSION['th_share_keys']) || !is_array($_SESSION['th_share_keys'])) $_SESSION['th_share_keys']=array();
    $now=time();
    foreach ($_SESSION['th_share_keys'] as $oldid=>$record) {
        if (!is_array($record) || (int)($record['time']??0)<$now-86400) unset($_SESSION['th_share_keys'][$oldid]);
    }
    // Never save the plaintext to an HTTP cookie. PHP session storage should be private.
    $_SESSION['th_share_keys'][$id]=array('key'=>$password,'fingerprint'=>hash('sha256',$hash),'time'=>$now);
    if (!isset($_SESSION['th_unlock']) || !is_array($_SESSION['th_unlock'])) $_SESSION['th_unlock']=array();
    $_SESSION['th_unlock'][$id]=hash('sha256',$hash);
    if (count($_SESSION['th_share_keys'])>25) $_SESSION['th_share_keys']=array_slice($_SESSION['th_share_keys'],-25,null,true);
}
function th_share_secret($entry) {
    if ($entry['password_hash']==='') return '';
    th_access_session();
    if (session_status()!==PHP_SESSION_ACTIVE) return null;
    $data=$_SESSION['th_share_keys'][$entry['id']]??null;
    if (!is_array($data) || !is_string($data['key']??null) ||
        (int)($data['time']??0)<time()-86400 ||
        !is_string($data['fingerprint']??null) ||
        !hash_equals(hash('sha256',$entry['password_hash']),$data['fingerprint'])) return null;
    return $data['key'];
}
function th_entry_unlocked($entry) {
    if (th_is_admin()) return true;
    if ($entry['password_hash'] === '') return true;
    th_access_session();
    return isset($_SESSION['th_unlock'][$entry['id']]) && hash_equals(hash('sha256', $entry['password_hash']), $_SESSION['th_unlock'][$entry['id']]);
}
function th_entry_visible($entry) {
    return th_is_admin() || !th_entry_expired($entry);
}
function th_entry_public_content($entry) {
    return th_entry_visible($entry) && (!$entry['pending'] || th_is_admin()) && th_entry_unlocked($entry);
}
/** Resolve the entire batch against the live index before changing any bytes. */
function th_selected_entries($ids) {
    if (!is_array($ids) || !$ids) throw new InvalidArgumentException('未选择留言');
    $wanted = array();
    foreach ($ids as $id) {
        if (!is_string($id) || !preg_match('/^[a-f0-9]{24}$/D', $id))
            throw new InvalidArgumentException('留言编号无效');
        $wanted[$id] = true;
    }
    $selected = array();
    foreach (th_entries_iter(null, $wanted) as $entry) {
        $selected[$entry['id']] = $entry;
        if (count($selected) === count($wanted)) break;
    }
    if (count($wanted) !== count($selected)) throw new OutOfBoundsException('留言列表已变化');
    return $selected;
}
function th_entry_key($entry) {return $entry['loc'].'|'.$entry['len'].'|'.$entry['pos'];}
function th_entry_share($entry) {return 'entry.php?id='.$entry['id'];}
function th_access_csrf() {
    th_access_session();
    if (empty($_SESSION['th_csrf'])) $_SESSION['th_csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['th_csrf'];
}
function th_access_csrf_valid($value) {return is_string($value) && hash_equals(th_access_csrf(), $value);}
/** IP + entry aware attempt limit, avoids session-reset bypass. */
function th_access_rate($id, $success = null) {
    // Prefer site temp; fall back to PHP's private temp area and then private data storage.
    // Never mistake an unwritable counter directory for "too many attempts".
    $root=dirname(__DIR__);
    $directories=array(
        $root.'/__temp__/password_attempts',
        rtrim(sys_get_temp_dir(), '/\\').'/txtharbor-'.substr(hash('sha256',$root),0,20).'/password_attempts',
        $root.'/data/.password_attempts');
    $addr=(string)($_SERVER['REMOTE_ADDR']??'unknown');
    $filename=hash('sha256',$id.'|'.$addr).'.php';
    $fp=false;
    foreach ($directories as $dir) {
        if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) continue;
        $candidate=@fopen($dir.'/'.$filename,'c+');
        if ($candidate && @flock($candidate, LOCK_EX)) { $fp=$candidate;break; }
        if ($candidate) @fclose($candidate);
    }
    if (!$fp) throw new RuntimeException('密码尝试记录不可写，请检查 __temp__ 或 PHP 临时目录权限');
    try {
        rewind($fp); $raw=stream_get_contents($fp);
        $x=strncmp($raw,TH_META_PREFIX,strlen(TH_META_PREFIX))===0 ? json_decode(substr($raw,strlen(TH_META_PREFIX)),true):null;
        if (!is_array($x) || (int)($x['since']??0) < time()-900) $x=array('since'=>time(),'count'=>0);
        if ($success === null) return $x['count'] < 6;
        $x['count'] = $success ? 0 : $x['count']+1;
        if ($success) $x['since']=time();
        rewind($fp); ftruncate($fp,0);
        $ok=fwrite($fp,TH_META_PREFIX.json_encode($x))!==false;
        fflush($fp);
        if (!$ok) throw new RuntimeException('密码尝试计数无法保存');
        return true;
    } finally { flock($fp,LOCK_UN); fclose($fp); }
}
