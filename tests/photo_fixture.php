<?php
// This transport replaces th_cloud_http in a disposable copy of the release only.
function th_cloud_http($method,$url,$body=null,$opts=[]) {
    $host=parse_url($url,PHP_URL_HOST);
    $path=parse_url($url,PHP_URL_PATH);
    $folder=dirname(__DIR__).'/fake-bucket';
    if (!is_dir($folder)) mkdir($folder,0700);
    if (is_file($folder.'/fail-'.$method)) throw new RuntimeException('Simulated error');
    $ik=str_ends_with($host,'.imagekit.io');
    if ($ik) {
        if ($method==='POST') {
            if ($host!=='upload.imagekit.io' || $body['isPrivateFile']!=='true' || $body['useUniqueFileName']!=='false' || !isset($opts[CURLOPT_USERPWD])) throw new RuntimeException('Bad upload');
            $file=$body['folder'].'/'.$body['fileName'];
            $id=md5($file);
            file_put_contents($folder.'/'.$id,base64_decode($body['file']));
            return json_encode(['fileId'=>$id,'filePath'=>$file]);
        }
        if ($method==='GET') {
            parse_str(parse_url($url,PHP_URL_QUERY),$q);
            if ($host!=='ik.imagekit.io'||empty($q['ik-s'])||$q['ik-t']<=time()) throw new RuntimeException('Missing signature');
            if (!str_contains($path,'/tr:orig-true/')) throw new RuntimeException('Expected original WebP');
            $id=md5(str_replace('/tr:orig-true/','/',substr($path,strpos($path,'/',1))));
        } else $id=basename($path);
    } else {
        if (!str_ends_with($host,'.r2.cloudflarestorage.com') && !str_ends_with($host,'.qiniucs.com')) throw new RuntimeException('Unknown host');
        if (!isset($opts[CURLOPT_AWS_SIGV4]) || !str_ends_with($opts[CURLOPT_AWS_SIGV4],':s3')) throw new RuntimeException('Missing auth');
        $id=md5($url);
    }
    if (!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new RuntimeException('Bad file ID');
    $f=$folder.'/'.$id;
    if ($method==='PUT') { file_put_contents($f,$body);return ''; }
    if ($method==='DELETE') { if (is_file($f)) unlink($f);return ''; }
    if (!is_file($f)) throw new RuntimeException('Object missing');
    $result=file_get_contents($f);
    return $ik && is_file($folder.'/alter-imagekit') ? $result.'changed' : $result;
}
