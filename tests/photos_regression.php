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
if (!function_exists('imagewebp') || !function_exists('curl_init')) throw new RuntimeException('GD WebP and PHP cURL required for the photo tests');
verify_photo(!str_contains($src.file_get_contents($base.'/inc/photos.php'),'CURLOPT_AWS_SIGV4'),'no native cURL SigV4 option required');
// Public AWS S3 test vectors, never real credentials:
// https://docs.aws.amazon.com/AmazonS3/latest/developerguide/sig-v4-header-based-auth.html
$example=['key'=>'AKIAIOSFODNN7EXAMPLE','secret'=>'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY'];
$fixed=['x-amz-date'=>'20130524T000000Z','host'=>'examplebucket.s3.amazonaws.com'];
$get=th_s3_headers('GET','/test.txt','us-east-1',$example,$fixed+['range'=>'bytes=0-9','x-amz-content-sha256'=>hash('sha256','')]);
verify_photo(str_ends_with(end($get),'Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41'),'AWS S3 published GET signature matches');
$put=th_s3_headers('PUT','/test%24file.text','us-east-1',$example,$fixed+[
    'x-amz-content-sha256'=>hash('sha256','Welcome to Amazon S3.'),'date'=>'Fri, 24 May 2013 00:00:00 GMT',
    'x-amz-storage-class'=>'REDUCED_REDUNDANCY']);
verify_photo(str_ends_with(end($put),'Signature=98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd'),'AWS S3 published PUT signature matches');
$err=th_s3_error(403,'<Error><Code>RequestTimeTooSkewed</Code><Message>sensitive-echo</Message></Error>');
verify_photo(str_contains($err,'HTTP 403') && str_contains($err,'时间') && !str_contains($err,'sensitive-echo'),'clock errors are actionable without reflecting provider content');
$keys=['traffic'=>500,'account'=>str_repeat('a',32),'bucket'=>'cloud-photos','region'=>'cn-east-1','key'=>'testaccount','secret'=>'unit-test-only'];
// Independent Python hmac reference for a path-style R2 thumbnail DELETE.
$del=th_s3_headers('DELETE','/cloud-photos/txtharbor/'.str_repeat('f',32).'-sm.webp','auto',$keys,[
    'host'=>$keys['account'].'.r2.cloudflarestorage.com','x-amz-date'=>'20261220T080910Z','x-amz-content-sha256'=>hash('sha256','')]);
verify_photo(str_ends_with(end($del),'Signature=a9ed2197700291322b9a3f96f025ec6d3fe15ef287a6803eb96a0fa96df539d4'),'R2 thumbnail DELETE signature matches independent reference');
foreach (TH_CLOUDS as $p=>$label) {
    th_cloud_check($p,$keys);
    verify_photo(count(glob($base.'/fake-bucket/*'))===0,"$p private write, read, delete contract");
}
th_photo_update(function(&$s)use($keys){$s['mode']='admin';$s['daily']=2;$s['accounts']=array_fill_keys(array_keys(TH_CLOUDS),$keys);});
$pic=imagecreatetruecolor(600,300);
$bytes=['full'=>th_photo_webp($pic,2048),'small'=>th_photo_webp($pic,400)];
verify_photo(getimagesizefromstring($bytes['small'])[0]===400,'thumbnail dimensions');
ob_start();imagepng($pic);$png=ob_get_clean();
ob_start();imagejpeg($pic);$jpg=ob_get_clean();
foreach (['png'=>$png,'jpg'=>$jpg,'webp'=>$bytes['full']] as $ext=>$raw) {
    $obj=th_photo_objects(str_repeat('d',32),['original'=>$raw])['original'];
    verify_photo(str_ends_with($obj['path'],'-original.'.$ext),'original type detected from content '.$ext);
    foreach (TH_CLOUDS as $p=>$label) {
        $saved=th_cloud_request($p,$keys,'PUT',$obj,$raw);
        $saved['sha256']=hash('sha256',$raw);
        verify_photo(th_cloud_image($p,$keys,$saved)===$raw,"$p preserves original $ext bytes");
        if ($p==='imagekit') {
            touch($base.'/fake-bucket/alter-imagekit');
            reject_photo(fn()=>th_cloud_image($p,$keys,$saved),'reject changed original '.$ext);
            unlink($base.'/fake-bucket/alter-imagekit');
        }
        th_cloud_request($p,$keys,'DELETE',$saved);
    }
}
reject_photo(fn()=>th_cloud_type('txtharbor/'.str_repeat('a',32).'-original.php'),'reject non-image object suffix');
reject_photo(fn()=>th_photo_objects(str_repeat('a',32),['original'=>'invalid']),'reject invalid original');
$all=$bytes+['original'=>$png];
$size=array_sum(array_map('strlen',$all));
th_photo_update(function(&$s)use($size){$s['limits']['r2']=1;$s['pending']['other']=['provider'=>'r2','size'=>1000001-$size,'at'=>time()];});
reject_photo(fn()=>th_photo_store('r2',$all,$owner),'reserve original and both previews together before upload');
verify_photo(!glob($base.'/fake-bucket/*'),'quota failure leaves no cloud objects');
th_photo_update(function(&$s){unset($s['pending']['other']);$s['limits']['r2']=9000;});
$id=th_photo_store('r2',$all,$owner);
verify_photo(th_photo_stats(th_photo_read(),'r2')['bytes']===$size,'total includes original and previews');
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
$migrated=th_photo_read()['files'][$id]['objects']['original'];
verify_photo(th_cloud_image('imagekit',$keys,$migrated)===$png,'R2 to Qiniu to ImageKit retains the exact original');
$draft=th_photo_store('imagekit',$all,$owner);
reject_photo(fn()=>th_photo_store('imagekit',$bytes,$owner),'daily cap applies across all providers');
th_photo_update(function(&$s)use($draft){$s['files'][$draft]['at']-=100000;});
th_photo_detach(['entry1'=>true]);
touch($base.'/fake-bucket/fail-DELETE');
th_photo_collect(1);
verify_photo(count(th_photo_read()['trash'])===3 && !th_photo_read()['files'],'queued after failed delete and expired draft removal');
unlink($base.'/fake-bucket/fail-DELETE');
verify_photo(th_photo_collect(8,true)===3 && !glob($base.'/fake-bucket/*'),'retry clears all cloud objects');
verify_photo(count(glob($base.'/data/*.webp'))===0 && !str_contains(file_get_contents(th_photo_path()),'RIFF'),'no image data stored in site index');

$today=intdiv(time(),86400);
$seed=function($usage)use($today){
    th_photo_atomic(th_meter_path(),'th_meter_read',function(&$s)use($today,$usage){
        $s=['days'=>[$today-32=>['reads'=>100],$today-31=>$usage]];
    });
};
$seed(['reads'=>8999999,'writes'=>899999,'ik_bytes'=>17999999999,'qn_ops'=>45000]);
$object=['path'=>'txtharbor/'.str_repeat('f',32).'.webp'];
$obj=th_cloud_request('r2',$keys,'PUT',$object,$bytes['full']);
verify_photo(th_cloud_image('r2',$keys,$obj)===$bytes['full'],'last permitted read and write, including rolling expiry');
reject_photo(fn()=>th_cloud_image('r2',$keys,$obj),'read limit blocks before network');
reject_photo(fn()=>th_cloud_check('r2',$keys),'test is metered, cannot bypass write limit');
verify_photo(!th_photo_read()['pending'],'refused probe releases reservation');
th_cloud_request('r2',$keys,'DELETE',$obj);
verify_photo(!glob($base.'/fake-bucket/*'),'R2 delete remains available at quota');
reject_photo(fn()=>th_meter_charge('imagekit',[],'GET',['size'=>2]),'ImageKit transfer ceiling');
reject_photo(fn()=>th_meter_charge('qiniu',[],'GET',['size'=>1]),'Qiniu traffic disabled without confirmed allowance');
reject_photo(fn()=>th_meter_charge('qiniu',$keys,'PUT',[]),'Qiniu leaves space for pending deletes');
th_meter_charge('qiniu',$keys,'DELETE',[]);
$seed([]);
th_photo_update(function(&$s){$s['limits']['r2']=999999;$s['trash']['large']=['provider'=>'r2','size'=>9000000000,'retry'=>time()+900];});
verify_photo(th_photo_read()['limits']['r2']===9000,'old site limit clamped');
reject_photo(fn()=>th_cloud_check('r2',$keys),'waiting objects count toward storage even for probes');
th_photo_update(function(&$s){unset($s['trash']['large']);$s['provider']='r2';$s['daily']=20;});
foreach (['one','two','kept'] as $entry) {
    $picId=th_photo_store('r2',$bytes,$owner);
    th_photo_bind('![](th:'.$picId.')',$entry);
    $GLOBALS['th_photo_committed']=true;
}
th_photo_detach(['one'=>true,'two'=>true]);
verify_photo(th_photo_collect(10)===2 && count(glob($base.'/fake-bucket/*'))===2 && isset(th_photo_read()['files'][$picId]),'batch removal deletes both sizes and preserves unrelated images');
file_put_contents(th_meter_path(),'bad');
reject_photo(fn()=>th_cloud_check('r2',$keys),'unreadable meter fails closed');
th_photo_detach(['kept'=>true]);
verify_photo(th_photo_collect()===1 && !glob($base.'/fake-bucket/*'),'meter failure never blocks R2 cleanup');

// v1.6.5 — exercise failures that happen between otherwise successful requests.
unlink(th_meter_path());
$seed(['writes'=>899998]);
$before=th_photo_read();
reject_photo(fn()=>th_photo_store('r2',$all,$owner),'two remaining writes cannot start a three-object R2 upload');
verify_photo(!glob($base.'/fake-bucket/*') && th_photo_read()===$before &&
    th_meter_totals(th_meter_read(),$today)['writes']===899998,'quota rejection leaves neither partial objects nor daily charges');
$seed([]);
$nonce=bin2hex(random_bytes(16));$objects=th_photo_objects($nonce,$all);
th_photo_update(function(&$s)use($nonce,$objects){
    $s['limits']['r2']=1;th_photo_reserve($s,'r2',$nonce,1000000,false);
    $s['pending'][$nonce]['objects']=$objects;$s['pending'][$nonce]['at']-=3600;
});
th_cloud_request('r2',$keys,'PUT',$objects['small'],$all['small']);
verify_photo(th_photo_due(th_photo_read()),'interrupted upload can trigger cleanup without another upload');
reject_photo(fn()=>th_photo_store('r2',$all,$owner),'recovered objects still count until removed');
verify_photo(th_photo_collect(10,true)===1 && !glob($base.'/fake-bucket/*') && !th_photo_read()['pending'],
    'forced cleanup recovers a full bucket even after a refused reservation');
$part=th_cloud_request('imagekit',$keys,'PUT',$objects['small'],$all['small']);
th_photo_update(function(&$s)use($part,$nonce,$objects){
    $s['pending'][$nonce]=['provider'=>'imagekit','size'=>234,'at'=>time()-1000,'objects'=>['small'=>$part,'full'=>$objects['full']]];
});
verify_photo(th_photo_collect()===1 && !glob($base.'/fake-bucket/*'),'interrupted ImageKit transfer deletes known file IDs');
th_photo_update(function(&$s)use($nonce){$s['pending'][$nonce]=['provider'=>'imagekit','size'=>99,'at'=>time()-1000];});
th_photo_collect(5,true);
verify_photo(isset(th_photo_read()['pending'][$nonce]['manual']) && !th_photo_due(th_photo_read()),
    'unidentified old reservations are reported for operator review, not silently dropped');
th_photo_update(function(&$s){$s['pending']=[];});
$pid=th_photo_store('r2',$all,$owner);
$markdown='![图片](th:'.$pid.')';
$content='1700000000|0|'.text_v2_pack('标题',$markdown).'| ';
$slot='15|'.strlen($content);
file_put_contents($base.'/data/file.php','<?php die(); ?>'.$content);
file_put_contents($base.'/data/index.txt',str_pad($slot,15));
$entry=th_entries_scan()[0];
$eid=$entry['id'];
th_photo_bind($markdown,$eid);$GLOBALS['th_photo_committed']=true;
th_photo_mark_detach([$eid]);
verify_photo(th_photo_collect()===0 && isset(th_photo_read()['files'][$pid]),'interrupted before index commit preserves referenced images');
th_photo_mark_detach([$eid]);
file_put_contents($base.'/data/index.txt','');clearstatcache();
verify_photo(th_photo_collect()===1 && !glob($base.'/fake-bucket/*'),'interrupted after index commit recovers the detach job');
$pid=th_photo_store('r2',$all,$owner);
th_photo_bind('![](th:'.$pid.')',$eid);$GLOBALS['th_photo_committed']=true;
$audit=th_photo_audit(th_photo_read());
verify_photo(isset($audit['unused'][$pid]),'inventory detects old unreferenced attachments');
reject_photo(fn()=>th_photo_reconcile('stale'),'audit cannot act on a changed result');
th_photo_reconcile(hash('sha256',serialize($audit['unused'])));
verify_photo(th_photo_collect()===1 && !glob($base.'/fake-bucket/*'),'explicit reconciliation cleans confirmed residual objects');
file_put_contents($base.'/data/index.txt',str_pad($slot,15));clearstatcache();
verify_photo(th_photo_audit(th_photo_read())['missing']===[$eid],'audit flags a missing attachment without deleting the message');
$names=[];
th_photo_update(function(&$s)use(&$names,$eid,$objects) {
    for($i=0;$i<172;$i++) {
        $id=bin2hex(random_bytes(16));$names[]=$id;
        $s['files'][$id]=['id'=>$id,'entry'=>$eid,'size'=>500+$i,'provider'=>'r2','objects'=>$objects,'at'=>time()];
    }
});
$s=th_photo_read();
verify_photo(str_contains(file_get_contents(th_photo_path()),'"_seek"'),'large photo indexes include a lookup table');
foreach ($names as $id) {
    [$found,$accounts]=th_photo_lookup($id);
    if ($found!==$s['files'][$id] || $accounts!==$s['accounts']) throw new RuntimeException('Incorrect photo lookup');
}
verify_photo(count(th_photo_inventory($s,['page'=>2])['list'])===12,'all indexed lookups match the original JSON and inventory is paged');
verify_photo(th_entry_find($eid,[$eid=>['slot'=>$slot]])['id']===$eid,'live slot found and checked');
file_put_contents($base.'/data/index.txt','');clearstatcache();
verify_photo(th_entry_find($eid,[$eid=>['slot'=>$slot]])===null,'a stale locator cannot revive a deleted message');

