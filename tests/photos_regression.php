<?php
if (PHP_SAPI!=='cli') exit;
$base=sys_get_temp_dir().'/th-cloud-'.bin2hex(random_bytes(8));
mkdir($base.'/inc',0700,true);mkdir($base.'/data',0700);
register_shutdown_function(function()use($base){
    $remove=function($p) use (&$remove){
        if (is_dir($p)) {
            foreach(array_diff(scandir($p),['.','..']) as $n) $remove($p.'/'.$n);
            rmdir($p);
        } else unlink($p);
    };
    $remove($base);
});
foreach (['entries','photos','content','cloud','markdown'] as $f) copy(dirname(__DIR__).'/inc/'.$f.'.php',$base.'/inc/'.$f.'.php');
$file=$base.'/inc/cloud.php';
$src=file_get_contents($file);
file_put_contents($file,substr($src,0,strpos($src,'function th_cloud_http(')).substr(file_get_contents(__DIR__.'/photo_fixture.php'),5).substr($src,strpos($src,'function th_cloud_request(')));
require $base.'/inc/entries.php';
require $base.'/inc/markdown.php';
function verify_photo($ok,$label) {
    if (!$ok) throw new RuntimeException('FAIL '.$label);
    echo "PASS: $label\n";
}
function reject_photo($fn,$label) {
    try {$fn();} catch (RuntimeException $e) {verify_photo(true,$label);return;}
    throw new RuntimeException('FAIL '.$label);
}
define('ADMIN_POWER',true);
th_access_session();
$owner=th_photo_owner();
$s=th_photo_defaults();
verify_photo(!th_photo_allowed($s),'image upload disabled by default');
if (!function_exists('imagewebp') || !defined('CURLOPT_AWS_SIGV4')) throw new RuntimeException('GD WebP and PHP cURL with SigV4 required for the photo tests');
$keys=['account'=>str_repeat('a',32),'bucket'=>'cloud-photos','region'=>'cn-east-1','key'=>'testaccount','secret'=>'unit-test-only'];
foreach (TH_CLOUDS as $p=>$label) {
    th_cloud_check($p,$keys);
    verify_photo(count(glob($base.'/fake-bucket/*'))===0,"$p private write, read, delete contract");
}
th_photo_update(function(&$s)use($keys){$s['mode']='admin';$s['daily']=2;$s['accounts']=array_fill_keys(array_keys(TH_CLOUDS),$keys);});
$pic=imagecreatetruecolor(600,300);
$bytes=['full'=>th_photo_webp($pic,2048),'small'=>th_photo_webp($pic,400)];
verify_photo(getimagesizefromstring($bytes['small'])[0]===400,'thumbnail dimensions');
$id=th_photo_store('r2',$bytes,$owner);
$body='![截图](th:'.$id.')';
verify_photo(str_contains(th_md_render($body),'class="photo-open"') && !str_contains(th_md_render(' ' . chr(96).$body.chr(96)),'class="photo-open"'),'Markdown display and inline code');
reject_photo(fn()=>th_photo_validate_refs(th_photo_read(),[$id],[$id],'other'),'session-bound uploads');
th_photo_bind($body,'entry1');$GLOBALS['th_photo_committed']=true;
reject_photo(fn()=>th_photo_bind($body,'entry2'),'cannot re-use private image for another post');
th_photo_update(function(&$s){$s['provider']='qiniu';});
touch($base.'/fake-bucket/fail-GET');
reject_photo(fn()=>th_photo_migrate(th_photo_read(),'r2'),'failed migration leaves reference unchanged');
unlink($base.'/fake-bucket/fail-GET');
verify_photo(th_photo_read()['files'][$id]['provider']==='r2','original provider retained');
th_photo_migrate(th_photo_read(),'r2');
th_photo_update(function(&$s){$s['provider']='imagekit';});
touch($base.'/fake-bucket/alter-imagekit');
reject_photo(fn()=>th_photo_migrate(th_photo_read(),'qiniu'),'reject a changed read-back before retiring the original');
unlink($base.'/fake-bucket/alter-imagekit');
verify_photo(th_photo_read()['files'][$id]['provider']==='qiniu' && th_photo_collect(8,true)===2,'only the partial copy and earlier source are queued');
th_photo_migrate(th_photo_read(),'qiniu');
verify_photo(th_photo_read()['files'][$id]['provider']==='imagekit' && th_photo_read()['files'][$id]['entry']==='entry1','successive cloud migrations preserve attachment and owner');
$draft=th_photo_store('imagekit',$bytes,$owner);
reject_photo(fn()=>th_photo_store('imagekit',$bytes,$owner),'daily cap applies across all providers');
th_photo_update(function(&$s)use($draft){$s['files'][$draft]['at']-=100000;});
th_photo_detach(['entry1'=>true]);
touch($base.'/fake-bucket/fail-DELETE');
th_photo_collect(1);
verify_photo(count(th_photo_read()['trash'])===3 && !th_photo_read()['files'],'queued after failed delete and expired draft removal');
unlink($base.'/fake-bucket/fail-DELETE');
verify_photo(th_photo_collect(8,true)===3 && !glob($base.'/fake-bucket/*'),'retry clears all cloud objects');
verify_photo(count(glob($base.'/data/*.webp'))===0 && !str_contains(file_get_contents(th_photo_path()),'RIFF'),'no image data stored in site index');
