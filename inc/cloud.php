<?php
/* Cloud transports. No caller-supplied hosts, redirects, public object URLs or local fallback. */
const TH_CLOUDS = ['r2'=>'Cloudflare R2','imagekit'=>'ImageKit','qiniu'=>'七牛云'];
const TH_REGIONS = ['cn-east-1'=>'浙江','cn-east-2'=>'浙江 2','cn-north-1'=>'河北','cn-south-1'=>'广东',
    'us-north-1'=>'洛杉矶','ap-southeast-1'=>'新加坡','ap-southeast-2'=>'河内','ap-southeast-3'=>'胡志明'];
function th_cloud_validate($p, $c) {
    if (!isset(TH_CLOUDS[$p]) || !preg_match('/^[!-~]{8,256}$/D',$c['secret']??'')) throw new RuntimeException('请填写有效的私密密钥');
    if ($p==='imagekit') {
        if (!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$c['account']??'')) throw new RuntimeException('请填写 ImageKit ID，不含网址');
        return;
    }
    if (!preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/D',$c['bucket']??'') || str_contains($c['bucket'],'..'))
        throw new RuntimeException('请检查存储桶名称');
    if (!preg_match('/^[A-Za-z0-9_-]{5,128}$/D',$c['key']??'')) throw new RuntimeException('请检查 Access Key');
    if ($p==='r2' && !preg_match('/^[a-f0-9]{32}$/D',$c['account']??'')) throw new RuntimeException('请填写 32 位 Cloudflare 账户 ID');
    if ($p==='qiniu' && !isset(TH_REGIONS[$c['region']??''])) throw new RuntimeException('请选择七牛存储区域');
}
function th_cloud_http($method,$url,$body=null,$opts=[]) {
    if (!function_exists('curl_init')) throw new RuntimeException('请启用 PHP cURL');
    $ch=curl_init($url);
    $out='';
    $opts += [CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>25,
        CURLOPT_FOLLOWLOCATION=>false, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_WRITEFUNCTION=>static function($ch,$part) use (&$out) {
            if (strlen($out)+strlen($part)>12582912) return 0;
            $out.=$part; return strlen($part);
        }];
    if ($body!==null) $opts[CURLOPT_POSTFIELDS]=$body;
    if (!curl_setopt_array($ch,$opts) || curl_exec($ch)===false) throw new RuntimeException('云端连接失败，请检查网络、TLS 和 PHP cURL');
    $code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    if ($method==='DELETE' && $code===404) return '';
    if ($code<200 || $code>=300) throw new RuntimeException("云端请求失败（HTTP $code），请核对区域、密钥和权限");
    return $out;
}
function th_cloud_request($p,$c,$method,$obj,$bytes=null) {
    th_cloud_validate($p,$c);
    $path=$obj['path'];
    if (!preg_match('~^txtharbor/[a-f0-9]{32}(-sm)?\.webp$~D',$path)) throw new RuntimeException('图片路径异常');
    th_meter_charge($p,$c,$method,$obj);
    if ($p==='imagekit') {
        $auth=[CURLOPT_USERPWD=>$c['secret'].':',CURLOPT_HTTPAUTH=>CURLAUTH_BASIC];
        if ($method==='PUT') {
            $data=['file'=>base64_encode($bytes),'fileName'=>basename($path),'folder'=>'/txtharbor',
                'useUniqueFileName'=>'false','overwriteFile'=>'false','isPrivateFile'=>'true'];
            $r=json_decode(th_cloud_http('POST','https://upload.imagekit.io/api/v1/files/upload',$data,$auth),true);
            if (empty($r['fileId']) || ($r['filePath']??'')!=='/'.$path) throw new RuntimeException('ImageKit 未确认文件路径');
            return ['path'=>$path,'fileId'=>$r['fileId'],'size'=>strlen($bytes)];
        }
        if ($method==='DELETE') {
            if (empty($obj['fileId'])) throw new RuntimeException('缺少 ImageKit 文件 ID');
            return th_cloud_http('DELETE','https://api.imagekit.io/v1/files/'.rawurlencode($obj['fileId']),null,$auth);
        }
        // Ask ImageKit to return the exact WebP bytes stored, including for migration.
        $path='tr:orig-true/'.$path;
        $expires=time()+120;
        $signature=hash_hmac('sha1',$path.$expires,$c['secret']);
        return th_cloud_http('GET','https://ik.imagekit.io/'.$c['account'].'/'.$path.'?ik-t='.$expires.'&ik-s='.$signature,
            null,[CURLOPT_HTTPHEADER=>['Accept: image/webp']]);
    }
    if (!defined('CURLOPT_AWS_SIGV4')) throw new RuntimeException('R2 和七牛需要支持 AWS SigV4 的 PHP cURL（PHP 8.2+、libcurl 7.75+）');
    $region=$p==='r2'?'auto':$c['region'];
    $host=$p==='r2'?$c['account'].'.r2.cloudflarestorage.com':'s3.'.$region.'.qiniucs.com';
    $headers=['x-amz-content-sha256: '.hash('sha256',$bytes??'')];
    if ($method==='PUT') $headers[]='Content-Type: image/webp';
    $data=th_cloud_http($method,'https://'.$host.'/'.$c['bucket'].'/'.$path,$bytes,[
        CURLOPT_USERPWD=>$c['key'].':'.$c['secret'],CURLOPT_AWS_SIGV4=>'aws:amz:'.$region.':s3',CURLOPT_HTTPHEADER=>$headers]);
    return $method==='PUT' ? ['path'=>$path,'size'=>strlen($bytes)] : $data;
}
function th_cloud_image($p,$c,$obj) {
    $data=th_cloud_request($p,$c,'GET',$obj);
    $info=@getimagesizefromstring($data);
    if (!$info || $info[2]!==IMAGETYPE_WEBP) throw new RuntimeException('云端未返回 WebP 图片，请检查存储设置');
    return $data;
}
function th_cloud_check($p,$c,$limit=null) {
    th_photo_requirements($p);
    $im=imagecreatetruecolor(4,4);
    $data=th_photo_webp($im,4);
    $id=bin2hex(random_bytes(16));
    $path='txtharbor/'.$id.'.webp';
    th_photo_update(function(&$s)use($id,$p,$data,$limit){
        if ($limit!==null && th_photo_stats($s,$p)['bytes']+strlen($data)>$limit*1000000)
            throw new ThPhotoQuota('测试图片超过本站容量上限');
        th_photo_reserve($s,$p,$id,strlen($data),false);
    });
    $obj=null;
    try {
        $obj=th_cloud_request($p,$c,'PUT',['path'=>$path],$data);
        $read=th_cloud_image($p,$c,$obj);
        if ($read!==$data) throw new RuntimeException('图片回读校验失败');
    } finally {
        try {
            if ($obj) th_cloud_request($p,$c,'DELETE',$obj);
            $obj=null;
        } finally {
            th_photo_update(function(&$s)use($id,$obj,$p,$c,$path){
                if ($obj) {
                    $record=$s['pending'][$id];
                    $record['objects']=[$obj];
                    if (($s['accounts'][$p]??null)===$c) th_photo_retire($s,$record);
                    else {
                        // Do not save unverified credentials or delete from an unrelated bucket.
                        error_log('TxtHarbor: manually remove test image '.$path.' from '.$p);
                        $s['pending'][$id]['manual']=$path;
                        return;
                    }
                }
                unset($s['pending'][$id]);
            });
        }
    }
}
