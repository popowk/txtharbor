<?php
/* Only credentials, ownership and object references live in data/. */
require_once __DIR__.'/cloud.php';
const TH_PHOTO_CAPS=['r2'=>9000,'imagekit'=>2700,'qiniu'=>9000];
class ThPhotoQuota extends RuntimeException {}
function th_meter_path() { return dirname(__DIR__).'/data/cloud_meter.php'; }
function th_meter_read() {
    $file=th_meter_path();
    if (!is_file($file)) return ['days'=>[]];
    $raw=@file_get_contents($file);
    if (!is_string($raw) || !str_starts_with($raw,TH_META_PREFIX) ||
        !is_array($s=json_decode(substr($raw,strlen(TH_META_PREFIX)),true)) || !is_array($s['days']??null))
        throw new ThPhotoQuota('用量记录异常，请检查 data/cloud_meter.php');
    foreach ($s['days'] as $day=>$data) {
        if (!is_int($day) || !is_array($data)) throw new ThPhotoQuota('用量记录异常');
        foreach ($data as $n) if (!is_int($n) || $n<0) throw new ThPhotoQuota('用量记录异常');
    }
    return $s;
}
// A sliding UTC window also covers non-calendar billing cycles. Keep future days on clock rollback.
function th_meter_totals($s,$today) {
    $totals=[];
    foreach ($s['days'] as $day=>$data) if ($day>$today-32)
        foreach ($data as $key=>$n) $totals[$key]=($totals[$key]??0)+$n;
    return $totals;
}
function th_meter_charge($p,$c,$method,$obj) {
    if ($method==='DELETE' && $p!=='qiniu') return;
    $charges=[];
    if ($p==='r2') {
        if ($method==='GET') $charges['reads']=[1,9000000,'R2 读取'];
        else $charges['writes']=[1,900000,'R2 写入'];
    } elseif ($method==='GET') {
        // Old objects lack individual sizes. Charge the maximum response in that case.
        $bytes=max(1,(int)($obj['size']??12582912));
        if ($p==='imagekit') $charges['ik_bytes']=[$bytes,18000000000,'ImageKit 流量'];
        else {
            $charges['qn_reads']=[1,900000,'七牛读取'];
            $charges['qn_bytes']=[$bytes,min(9000,(int)($c['traffic']??0))*1000000,'七牛直连流量'];
        }
    } elseif ($p==='qiniu') {
        // Reserve at least half the write budget for deletes.
        $charges['qn_ops']=[1,$method==='DELETE'?90000:45000,'七牛写入与删除'];
    }
    if (!$charges) return;
    th_photo_atomic(th_meter_path(),'th_meter_read',function(&$s)use($charges){
        $today=intdiv(time(),86400);
        $totals=th_meter_totals($s,$today);
        foreach ($charges as $key=>[$n,$cap,$label]) {
            if (($totals[$key]??0)+$n>$cap) throw new ThPhotoQuota($label.'已达本站额度，已暂停该操作');
            $s['days'][$today][$key]=($s['days'][$today][$key]??0)+$n;
        }
        foreach ($s['days'] as $day=>$_) if ($day<=$today-32) unset($s['days'][$day]);
    });
}
function th_photo_defaults() {
    return ['mode'=>'off','provider'=>'r2','mb'=>5,'count'=>9,'daily'=>30,'hours'=>24,'quality'=>82,
        'limits'=>TH_PHOTO_CAPS,'accounts'=>[],'files'=>[],'trash'=>[],'usage'=>[],'pending'=>[]];
}
function th_photo_path() { return dirname(__DIR__).'/data/cloud_photos.php'; }
function th_photo_read() {
    $file=th_photo_path();
    if (!is_file($file)) return th_photo_defaults();
    $data=@file_get_contents($file);
    if (!is_string($data) || !str_starts_with($data,TH_META_PREFIX) ||
        !is_array($state=json_decode(substr($data,strlen(TH_META_PREFIX)),true)) || !isset($state['files'],$state['accounts']))
        throw new RuntimeException('图片索引异常，请检查 data/cloud_photos.php');
    foreach (TH_PHOTO_CAPS as $p=>$max) $state['limits'][$p]=max(1,min($max,(int)($state['limits'][$p]??$max)));
    return $state+th_photo_defaults();
}
// Never hold this lock while waiting for a cloud request.
function th_photo_update($fn) {
    return th_photo_atomic(th_photo_path(),'th_photo_read',$fn);
}
function th_photo_atomic($path,$read,$fn) {
    $lock=@fopen(dirname($path).($path===th_photo_path()?'/.th-photos.lock':'/.th-meter.lock'),'c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('图片索引不可写');
    $temp=null;
    try {
        $s=$read();
        $before=$s;
        $result=$fn($s);
        if ($s===$before) return $result;
        $data=TH_META_PREFIX.json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        $temp=dirname($path).'/photos_'.bin2hex(random_bytes(10)).'.php';
        if (@file_put_contents($temp,$data,LOCK_EX)!==strlen($data) || !@chmod($temp,0600) || !@rename($temp,$path))
            throw new RuntimeException('无法保存图片设置，请检查 data 目录权限');
        return $result;
    } finally { if ($temp && is_file($temp)) @unlink($temp); fclose($lock); }
}
function th_photo_requirements($p) {
    if (!function_exists('imagewebp') || !function_exists('imagecreatefromstring') || !(imagetypes()&IMG_WEBP))
        throw new RuntimeException('请安装支持 WebP 的 PHP GD 扩展');
    if (!function_exists('curl_init')) throw new RuntimeException('请启用 PHP cURL');
    if (!function_exists('hash_hmac')) throw new RuntimeException('请启用 PHP hash_hmac 用于云端请求签名');
}
function th_photo_allowed($s) {
    return isset($s['accounts'][$s['provider']]) && ($s['mode']==='all' || ($s['mode']==='admin' && th_is_admin()));
}
function th_photo_owner() { return hash('sha256',th_access_csrf()); }
function th_photo_ids($text) {
    preg_match_all('~!\[[^\]\n]{0,180}\]\(th:([a-f0-9]{32})\)~u',$text,$m);
    return array_values(array_unique($m[1]));
}
function th_photo_stats($s,$p) {
    $bytes=$count=$temp=$waiting=0;
    foreach ($s['files'] as $img) if ($img['provider']===$p) {
        $bytes+=$img['size']; $count++; if ($img['entry']==='') $temp++;
    }
    foreach ($s['trash'] as $img) if ($img['provider']===$p) { $bytes+=$img['size']; $waiting++; }
    foreach ($s['pending'] as $img) if ($img['provider']===$p) $bytes+=$img['size'];
    return compact('bytes','count','temp','waiting');
}
function th_photo_number($input,$key,$min,$max) {
    $value=filter_var($input[$key]??null,FILTER_VALIDATE_INT);
    if ($value===false || $value<$min || $value>$max) throw new RuntimeException("请填写 $min 至 $max 之间的整数");
    return $value;
}
function th_photo_settings(&$s,$input,$test=false) {
    $p=$input['provider']??'';
    $mode=$input['mode']??'';
    if (!is_string($p) || !isset(TH_CLOUDS[$p]) || !in_array($mode,['off','admin','all'],true)) throw new RuntimeException('请选择图片服务和上传权限');
    $old=$s['accounts'][$p]??[];
    $c=[];
    $fields=['r2'=>['account','bucket','key','secret'],'imagekit'=>['account','secret'],'qiniu'=>['region','bucket','key','secret']];
    foreach ($fields[$p] as $f) {
        $value=$input[$p.'_'.$f]??'';
        if (!is_string($value)) throw new RuntimeException('配置格式错误');
        $c[$f]=trim($value);
        if (in_array($f,['key','secret'],true) && $c[$f]==='') $c[$f]=$old[$f]??'';
    }
    if ($p==='qiniu') {
        $c['traffic']=th_photo_number($input,'qiniu_traffic',0,9000);
        if (!$c['traffic'] && ($mode!=='off' || $test)) throw new ThPhotoQuota('七牛直连下载可能计费，请先确认可用流量，或改用 R2');
    }
    if ($mode!=='off' || $test || $c['secret']!=='') {
        th_cloud_validate($p,$c);

        if ($mode!=='off') th_photo_requirements($p);
        if ($old && th_photo_stats($s,$p)['bytes']>0) {
            foreach (['account','region','bucket'] as $field) if (($c[$field]??'')!==($old[$field]??''))
                throw new RuntimeException('此空间还有图片或待清理文件，请先迁移，再更换空间');
        }
        $s['accounts'][$p]=$c;
    }
    $s['mode']=$mode; $s['provider']=$p;
    foreach (['mb'=>[1,10],'count'=>[1,20],'daily'=>[1,9999],'hours'=>[1,168],'quality'=>[50,95]] as $k=>$range)
        $s[$k]=th_photo_number($input,$k,...$range);
    $s['limits'][$p]=th_photo_number($input,$p.'_limit',1,TH_PHOTO_CAPS[$p]);
}
function th_photo_webp($source,$max,$quality=82) {
    $w=imagesx($source); $h=imagesy($source); $scale=min(1,$max/max($w,$h));
    $width=max(1,(int)round($w*$scale)); $height=max(1,(int)round($h*$scale));
    $canvas=imagecreatetruecolor($width,$height);
    imagealphablending($canvas,false); imagesavealpha($canvas,true);
    imagecopyresampled($canvas,$source,0,0,0,0,$width,$height,$w,$h);
    ob_start();
    try { $ok=imagewebp($canvas,null,$quality); $bytes=ob_get_contents(); } finally { ob_end_clean(); }
    if (!$ok || !$bytes || strlen($bytes)>11000000) throw new RuntimeException('图片转换失败，请缩小后重试');
    return $bytes;
}
function th_photo_encode($file,$s) {
    if (($file['error']??-1)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) throw new RuntimeException('上传失败，请检查 PHP 上传大小上限');
    $path=$file['tmp_name'];
    if (filesize($path)>$s['mb']*1048576) throw new RuntimeException('图片超过单张限制');
    $info=@getimagesize($path);
    if (!$info || !in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)) throw new RuntimeException('仅支持 JPG、PNG 和静态 WebP');
    if ($info[0]*$info[1]>16000000 || max($info[0],$info[1])>10000) throw new RuntimeException('像素过大，请先缩小图片');
    $memory=ini_get('memory_limit');
    $cap=function_exists('ini_parse_quantity') ? ini_parse_quantity($memory) : -1;
    if ($cap>0 && memory_get_usage(true)+$info[0]*$info[1]*9+25165824>$cap)
        throw new RuntimeException('图片超出服务器处理能力，请缩小后上传');
    $original=file_get_contents($path);
    if ($original===false || strlen($original)!==filesize($path)) throw new RuntimeException('原图读取失败');
    $img=@imagecreatefromstring($original);
    if (!$img) throw new RuntimeException('无法读取图片');
    if ($info[2]===IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $direction=(int)(@exif_read_data($path)['Orientation']??1);
        if (in_array($direction,[2,4,5,7],true)) imageflip($img,IMG_FLIP_HORIZONTAL);
        $angle=[3=>180,4=>180,5=>90,6=>-90,7=>-90,8=>90][$direction]??0;
        if ($angle) $img=imagerotate($img,$angle,0);
    }
    return ['full'=>th_photo_webp($img,2048,$s['quality']),'small'=>th_photo_webp($img,400,min(78,$s['quality'])),'original'=>$original];
}
function th_photo_reserve(&$s,$p,$id,$size,$charge) {
    $now=time();
    // Interrupted transfers still consume space until their remote deletion succeeds.
    foreach ($s['pending'] as $key=>$r) if ($r['at']<$now-900 && !empty($r['objects']) && isset($s['accounts'][$r['provider']])) {
        th_photo_retire($s,$r);
        unset($s['pending'][$key]);
    }
    if (th_photo_stats($s,$p)['bytes']+$size>min(TH_PHOTO_CAPS[$p],$s['limits'][$p])*1000000) throw new ThPhotoQuota('已达本站设置的存储上限');
    if ($charge) {
        if (!th_photo_allowed($s) || $s['provider']!==$p) throw new RuntimeException('上传设置已变化，请刷新页面');
        $day=gmdate('Ymd',$now+28800);
        $ip=hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown');
        $s['usage']=[$day=>$s['usage'][$day]??[]];
        $n=$s['usage'][$day][$ip]??0;
        if ($n>=$s['daily']) throw new RuntimeException('已达今日图片上传上限');
        $s['usage'][$day][$ip]=$n+1;
    }
    $s['pending'][$id]=['provider'=>$p,'size'=>$size,'at'=>$now];
    return $s['accounts'][$p]??null;
}
function th_photo_retire(&$s,$record) {
    $record['retry']=0;
    $s['trash'][bin2hex(random_bytes(12))]=$record;
}
// Derive suffixes from validated bytes. Older records may only contain full and small.
function th_photo_objects($nonce,$variants) {
    $suffix=['full'=>'.webp','small'=>'-sm.webp'];
    if (isset($variants['original'])) {
        $info=@getimagesizefromstring($variants['original']);
        $suffix['original']='-original.'.match ($info[2]??null) {
            IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp',
            default=>throw new RuntimeException('不支持的原图格式'),
        };
    }
    $objects=[];
    foreach ($variants as $name=>$bytes) {
        if (!isset($suffix[$name])) throw new RuntimeException('图片类型异常');
        $objects[$name]=['path'=>'txtharbor/'.$nonce.$suffix[$name]];
    }
    return $objects;
}
// Upload every variant before publishing. Migrations require a successful read-back.
function th_photo_store($p,$variants,$owner,$source=null) {
    $nonce=bin2hex(random_bytes(16));
    $id=$source['id']??$nonce;
    $size=array_sum(array_map('strlen',$variants));
    $objects=th_photo_objects($nonce,$variants);
    $account=th_photo_update(function(&$s)use($p,$nonce,$size,$source,$objects){
        $account=th_photo_reserve($s,$p,$nonce,$size,!$source);
        if (!$account) throw new RuntimeException('图片空间未配置');
        if ($p==='qiniu' && empty($account['traffic'])) throw new ThPhotoQuota('七牛直连下载额度未设置');
        if ($p!=='imagekit') $s['pending'][$nonce]['objects']=$objects;
        return $account;
    });
    $record=['provider'=>$p,'size'=>$size,'id'=>$id,'entry'=>$source['entry']??'','owner'=>$owner,'at'=>time(),'objects'=>[]];
    try {
        foreach ($variants as $name=>$bytes) {
            $object=$objects[$name];
            try { $record['objects'][$name]=th_cloud_request($p,$account,'PUT',$object,$bytes); }
            catch (ThPhotoQuota $e) { throw $e; }
            catch (Throwable $e) {
                if ($p!=='imagekit') $record['objects'][$name]=$object;
                throw $e;
            }
            if ($name==='original') $record['objects'][$name]['sha256']=hash('sha256',$bytes);
            if ($source) {
                $check=th_cloud_image($p,$account,$record['objects'][$name]);
                if ($check!==$bytes) throw new RuntimeException('迁移校验失败');
            }
        }
        th_photo_update(function(&$s)use($id,$nonce,$record,$source,$account,$p){
            if (($s['files'][$id]??null)!==$source || ($s['accounts'][$p]??null)!==$account || !isset($s['pending'][$nonce]))
                throw new RuntimeException('图片状态已变化，请重试');
            unset($s['pending'][$nonce]);
            if ($source) th_photo_retire($s,$source);
            $s['files'][$id]=$record;
        });
        return $id;
    } catch (Throwable $error) {
        th_photo_update(function(&$s)use($nonce,$record){
            unset($s['pending'][$nonce]);
            if ($record['objects']) th_photo_retire($s,$record);
        });
        throw $error;
    }
}

// Call under the site's write lock. A draft may be claimed once by its uploading session.
function th_photo_validate_refs($s,$ids,$added,$owner) {
    if (!th_photo_allowed($s) || count($ids)>$s['count']) throw new RuntimeException('上传已关闭或图片数量超过限制');
    foreach ($added as $id) {
        $f=$s['files'][$id]??null;
        if (!$f || $f['entry']!=='' || !hash_equals($f['owner'],$owner) || $f['at']<time()-$s['hours']*3600)
            throw new RuntimeException('图片已过期、已使用或不属于当前会话，请重新上传');
    }
}
function th_photo_bind($body,$entry,$old='') {
    $ids=th_photo_ids($body);
    $added=array_diff($ids,th_photo_ids($old));
    if (!$added) return;
    $owner=th_photo_owner();
    th_photo_update(function(&$s)use($owner,$ids,$added,$entry){
        th_photo_validate_refs($s,$ids,$added,$owner);
        foreach ($added as $id) $s['files'][$id]['entry']=$entry;
    });
    // Revert newly claimed drafts on a failed metadata/index write.
    $GLOBALS['th_photo_committed']=false;
    register_shutdown_function(static function()use($added,$entry){
        if (!empty($GLOBALS['th_photo_committed'])) return;
        try {
            th_photo_update(function(&$s)use($added,$entry){
                foreach ($added as $id) if (($s['files'][$id]['entry']??'')===$entry) $s['files'][$id]['entry']='';
            });
        } catch (Throwable $e) { error_log('TxtHarbor: unable to restore image draft'); }
    });
}
function th_photo_detach($entryIds,$keep=[]) {
    if (!is_file(th_photo_path())) return;
    th_photo_update(function(&$s)use($entryIds,$keep){
        foreach ($s['files'] as $id=>$file) if (isset($entryIds[$file['entry']]) && !in_array($id,$keep,true)) {
            th_photo_retire($s,$file); unset($s['files'][$id]);
        }
    });
}
function th_photo_migrate($s,$from) {
    $p=$s['provider'];
    if (!isset($s['accounts'][$p],$s['accounts'][$from]) || $from===$p) throw new RuntimeException('请先保存不同的目标空间');
    foreach ($s['files'] as $file) {
        if ($file['entry']==='' || $file['provider']!==$from) continue;
        $data=[];
        foreach ($file['objects'] as $kind=>$obj) $data[$kind]=th_cloud_image($from,$s['accounts'][$from],$obj);
        th_photo_store($p,$data,'',$file);
        return true;
    }
    return false;
}
function th_photo_collect($limit=2,$force=false) {
    if (!is_file(th_photo_path())) return 0;
    $done=0;
    for ($i=0;$i<$limit;$i++) {
        $job=th_photo_update(function(&$s)use($force) {
            foreach ($s['files'] as $id=>$f) if ($f['entry']==='' && $f['at']<time()-$s['hours']*3600) {
                th_photo_retire($s,$f); unset($s['files'][$id]);
            }
            foreach ($s['trash'] as $key=>$f) {
                if (($f['lease']??0)>time() || (!$force && $f['retry']>time())) continue;
                $s['trash'][$key]['lease']=time()+120;
                return [$key,$f,$s['accounts'][$f['provider']]];
            }
            return null;
        });
        if (!$job) break;
        [$key,$file,$account]=$job;
        try {
            foreach ($file['objects'] as $obj) th_cloud_request($file['provider'],$account,'DELETE',$obj);
            th_photo_update(function(&$s)use($key){unset($s['trash'][$key]);});
            $done++;
        } catch (Throwable $e) {
            th_photo_update(function(&$s)use($key){$s['trash'][$key]['retry']=time()+600; unset($s['trash'][$key]['lease']);});
            if ($force) throw $e;
        }
    }
    return $done;
}
function th_photo_due($s) {
    foreach ($s['trash'] as $file) if (max($file['retry'],$file['lease']??0)<=time()) return true;
    foreach ($s['files'] as $file) if ($file['entry']==='' && $file['at']<time()-$s['hours']*3600) return true;
    return false;
}
function th_photo_background($afterDelete=false) {
    if (!is_file(th_photo_path())) return;
    $fpm=function_exists('fastcgi_finish_request');
    if (!$fpm && !$afterDelete) return;
    register_shutdown_function(static function()use($fpm,$afterDelete){
        try {
            if (!th_photo_due(th_photo_read())) return;
            ignore_user_abort(true);
            if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
            if ($fpm) fastcgi_finish_request();
            else { if (ob_get_level()) @ob_flush(); flush(); }
            // A slow provider must not monopolize an HTTP worker. Other workers use leases.
            $until=microtime(true)+($fpm && $afterDelete?8:1);
            $left=$afterDelete?20:2;
            do {
                if (!th_photo_collect(1)) break;
            } while (--$left>0 && microtime(true)<$until);
        } catch(Throwable $e) { error_log('TxtHarbor: pending cloud cleanup'); }
    });
}
function th_photo_reply($data,$status=200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
// Bind settings requests to the already authenticated session, independently of legacy admin_key.php.
function th_photo_proof() {
    return hash_hmac('sha256','txtharbor-photo-settings-v1',$_COOKIE[th_admin_cookie_name()]);
}
function th_photo_admin_input($action) {
    $type=strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]));
    if ($type!=='application/json') {
        // Retain form support for already open tabs without accepting a missing or invalid token.
        $token=$_POST['csrf']??null;
        if (!is_string($token) || !hash_equals(text_v2_delete_token(),$token))
            th_photo_reply(['ok'=>false,'code'=>'csrf','message'=>'旧版表单未通过校验，请刷新后台并确认已加载新版脚本。'],403);
        return $_POST;
    }
    if (($_SERVER['HTTP_X_TXTHARBOR']??'')!=='settings' ||
        (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE']!=='same-origin'))
        th_photo_reply(['ok'=>false,'code'=>'source','message'=>'未收到本站设置请求标识，请检查代理是否保留 X-TxtHarbor 请求头。'],403);
    $raw=file_get_contents('php://input',false,null,0,16385);
    if ($raw===false || $raw==='')
        th_photo_reply(['ok'=>false,'code'=>'empty_body','message'=>'服务器未收到设置内容，请检查反向代理是否转发请求正文。'],400);
    if (strlen($raw)>16384)
        th_photo_reply(['ok'=>false,'code'=>'body_size','message'=>'设置内容过长，请检查密钥栏是否包含多余内容。'],413);
    $packet=json_decode($raw,true,6);
    if (!is_array($packet) || ($packet['action']??null)!==$action || !is_array($packet['fields']??null))
        th_photo_reply(['ok'=>false,'code'=>'body_format','message'=>'设置内容格式异常，请刷新后台并检查代理是否修改了请求正文。'],400);
    if (!is_string($packet['proof']??null) || !hash_equals(th_photo_proof(),$packet['proof']))
        th_photo_reply(['ok'=>false,'code'=>'csrf','message'=>'当前登录与打开设置时不一致，请在同一窗口重试。'],403);
    foreach ($packet['fields'] as $value) if (!is_string($value))
        th_photo_reply(['ok'=>false,'code'=>'field_type','message'=>'设置字段格式错误，请刷新后台。'],400);
    return $packet['fields'];
}
function th_photo_endpoint($web) {
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Referrer-Policy: no-referrer');
    $action=$_GET['media']??'';
    $admin=th_admin_authorized();
    try {
        if ($web['site_close']===1 && !$admin) {http_response_code(404);exit;}
        $s=th_photo_read();
        $download=$action==='download';
        if (($action==='view' || $download) && $_SERVER['REQUEST_METHOD']==='GET') {
            $id=$_GET['photo']??'';
            $file=is_string($id)?($s['files'][$id]??null):null;
            $entry=$file && $file['entry']!=='' ? th_entry_find($file['entry']) : null;
            if (!$entry || !th_entry_public_content($entry) || !in_array($id,th_photo_ids($entry['content']),true)) {
                http_response_code(404);exit;
            }
            if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
            $p=$file['provider'];
            $original=$file['objects']['original']??null;
            $best=$original??$file['objects']['full'];
            $object=$download?$best:$file['objects'][isset($_GET['small'])?'small':'full'];
            $mime=th_cloud_type($object['path']);
            if (!$download && $mime!=='image/webp') {http_response_code(404);exit;}
            $data=th_cloud_image($p,$s['accounts'][$p],$object);
            header('Content-Type: '.$mime);
            if ($download) {
                $suffix=$original?'original':'preview';
                $filename='TxtHarbor-'.substr($id,0,12).'-'.$suffix.'.'.pathinfo($object['path'],PATHINFO_EXTENSION);
                header('Content-Disposition: attachment; filename="'.$filename.'"');
                header("Content-Security-Policy: default-src 'none'; sandbox");
            } elseif (!isset($_GET['small'])) {
                header('X-Photo-Variant: '.($original?'original':'preview'));
                header('X-Photo-Format: '.pathinfo($best['path'],PATHINFO_EXTENSION));
                header('X-Photo-Bytes: '.(int)($best['size']??strlen($data)));
            }
            echo $data;exit;
        }
        if ($_SERVER['REQUEST_METHOD']!=='POST') {http_response_code(405);exit;}
        if ($action==='upload') {
            $token=$_POST['csrf']??null;
            if (empty($_POST) && empty($_FILES)) throw new RuntimeException('请求过大，请检查 PHP post_max_size');
            if (!th_photo_allowed($s) || !th_access_csrf_valid($token))
                th_photo_reply(['ok'=>false,'message'=>'无上传权限或会话已过期，请刷新页面'],403);
            $owner=th_photo_owner();session_write_close();
            th_photo_requirements($s['provider']);
            $day=gmdate('Ymd',time()+28800);
            if (($s['usage'][$day][hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown')]??0)>=$s['daily'])
                throw new RuntimeException('已达今日图片上传上限');
            $variants=th_photo_encode($_FILES['image']??[],$s);
            $id=th_photo_store($s['provider'],$variants,$owner);
            th_photo_reply(['ok'=>true,'id'=>$id]);
        }
        if (!$admin) th_photo_reply(['ok'=>false,'code'=>'session','message'=>'管理员会话已失效，请重新登录'],401);
        $input=th_photo_admin_input($action);
        if ($action==='save' || $action==='verify' || $action==='test') {
            $p=$input['provider']??'';
            $before=is_string($p)?($s['accounts'][$p]??null):null;
            if ($action!=='save') {
                th_photo_settings($s,$input,true);
                th_cloud_check($p,$s['accounts'][$p],$s['limits'][$p]);
                if ($action==='test') th_photo_reply(['ok'=>true,'message'=>'上传、读取和删除均成功']);
            }
            th_photo_update(function(&$state)use($p,$before,$action,$input){
                if ($action==='verify' && ($state['accounts'][$p]??null)!==$before)
                    throw new RuntimeException('配置已变化，请刷新后重试');
                th_photo_settings($state,$input);
            });
            if ($action==='verify') th_photo_reply(['ok'=>true,'message'=>'测试通过，图片设置已保存']);
            th_photo_reply(['ok'=>true,'message'=>'图片设置已保存']);

        } elseif ($action==='clean' || $action==='sweep') {
            $n=th_photo_collect(2,$action==='clean');
            $left=th_photo_read();
            $more=$action==='clean' ? count($left['trash'])>0 : th_photo_due($left);
            th_photo_reply(['ok'=>true,'message'=>'清理完成','more'=>$n>0 && $more]);
        } elseif ($action==='move') {
            $from=$input['from']??'';
            if (!is_string($from) || ($input['target']??'')!==$s['provider']) throw new RuntimeException('迁移目标已改变，请刷新页面');
            $moved=th_photo_migrate($s,$from);
            th_photo_reply(['ok'=>true,'more'=>$moved,'message'=>'迁移完成']);
        }
        http_response_code(404);exit;
    } catch (Throwable $e) {
        if ($action==='view' || $action==='download') {http_response_code($e instanceof ThPhotoQuota?429:502);exit;}
        $message=$e instanceof RuntimeException ? $e->getMessage() : '图片操作失败，请检查扩展和存储配置';
        th_photo_reply(['ok'=>false,'message'=>$message],$e instanceof ThPhotoQuota?429:422);
    }
}
function th_photo_max_bytes($s) {
    $max=$s['mb']*1048576;
    if (function_exists('ini_parse_quantity')) {
        foreach (['upload_max_filesize','post_max_size'] as $option) {
            $limit=ini_parse_quantity(ini_get($option));
            if ($limit>0) $max=min($max,max(0,$limit-($option==='post_max_size'?4096:0)));
        }
    }
    return $max;
}
function th_photo_editor() {
    try {
        $s=th_photo_read();
        if (!th_photo_allowed($s)) return;
        $token=th_access_csrf();
    } catch(Throwable $e) { return; }
    ?>
    <div class="photo-picker" data-count="<?= (int)$s['count'] ?>" data-mb="<?= th_photo_max_bytes($s)/1048576 ?>" data-token="<?= text_v2_html($token) ?>">
      <input type="file" accept="image/jpeg,image/png,image/webp" multiple hidden>
      <button type="button" class="tool-button photo-choose"><svg viewBox="0 0 24 24" class="th-icon" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="m4 18 5-4 3 2 4-5 5 6"/></svg>添加图片</button>
      <small>可粘贴或拖入 · 每条 <?= (int)$s['count'] ?> 张 · 单张 <?= round(th_photo_max_bytes($s)/1048576,2) ?> MB</small>
      <small class="photo-original-note">可查看留言的人能下载原图，原图可能包含拍摄地点等信息。</small>
      <div class="photo-list" aria-live="polite"></div>
    </div>
    <?php
}
