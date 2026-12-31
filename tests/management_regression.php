<?php
/** Exercise the real form handlers in disposable site copies, one action per process. */
if (PHP_SAPI !== 'cli') exit;
if (!isset($argv[1])) {
    foreach (['chk','reply','area_to','del','stale','invalid_token','set','remove_unused','remove_used'] as $case) {
        passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.$case, $status);
        if ($status !== 0) exit(1);
    }
    exit;
}
$case = $argv[1];
$project = dirname(__DIR__);
$base = sys_get_temp_dir().'/th-management-'.bin2hex(random_bytes(6));
mkdir($base.'/inc',0700,true);
mkdir($base.'/data',0700);
foreach (glob($project.'/inc/*.php') as $file) {
    if (basename($file) !== 'badword.php') copy($file, $base.'/inc/'.basename($file));
}
copy($project.'/run.php',$base.'/run.php');
copy($project.'/config.example.php',$base.'/config.php');
chdir($base);
require 'config.php';
require 'inc/entries.php';
require 'inc/admin_auth.php';
$web['subarea'] = ['留言','测试'];
if (str_starts_with($case,'remove_')) $web['subarea']=[0=>'留言',1=>'测试',2=>'其他'];
$_SERVER['DOCUMENT_ROOT']=$base;
$_SERVER['REQUEST_METHOD']='POST';
$token = bin2hex(random_bytes(32));
$_COOKIE[th_admin_cookie_name()] = $token;
th_admin_store(th_admin_sessions_path(),function($all) use ($token,$web) {
    return [hash('sha256',$token)=>['exp'=>time()+300,'pw'=>hash('sha256',$web['password'])]];
});
$head = '<?php die(); ?>';
$records = ['17000000002001:db8::1|1|first|'.($case==='chk'?'|':' '),'1700000001127.0.0.1|0|second| '];
$index = str_pad(strlen($head).'|'.strlen($records[0]),INDEX_WIDTH)
        .str_pad((strlen($head)+strlen($records[0])).'|'.strlen($records[1]),INDEX_WIDTH);
file_put_contents('data/file.php',$head.implode('',$records));
file_put_contents('data/index.txt',$index);
file_put_contents('data/space.txt','');
$initial = th_entries_scan();
$first = $initial[0]['id'];
$_POST = ['act'=>$case,'delete_token'=>text_v2_delete_token(),'id'=>[$first],
    'area_to'=>'0','reply_id'=>$first,'content'=>'管理回复'];
if ($case==='stale') { $_POST['act']='del'; $_POST['id'][]=str_repeat('e',24); }
if ($case==='invalid_token') { $_POST['act']='del'; $_POST['delete_token']='invalid'; }
if (str_starts_with($case,'remove_')) $_POST['act']='set';
if ($_POST['act']==='set') $_POST += ['order'=>'2','password'=>'','time_pos'=>'8','pagesize'=>'10',
    'sitename'=>"It's fine",'sitefirm'=>'','site_close'=>'0','category_version'=>hash('sha256',serialize($web['subarea'])),'subarea'=>['notes','测试'],'min_size'=>'1',
    'subj_size'=>'100','maxheight_size'=>'400','day_size'=>'10','review'=>'0',
    'imcode_close'=>'1','ip_open'=>'0','subj_open'=>'10'];
if ($case==='remove_unused') {
    // Use nonconsecutive categories, with id 1 unused and a record still in 2.
    $_POST['subarea']=[0=>'留言',2=>'其他'];
    $records[0]=str_replace('|1|first','|2|first',$records[0]);
    file_put_contents('data/file.php',$head.implode('',$records));
    $initial=th_entries_scan();$first=$initial[0]['id'];
}
if ($case==='remove_used') $_POST['subarea']=[0=>'留言',2=>'其他'];
ob_start();
register_shutdown_function(function() use ($base,$case,$initial,$first,$index,$head,$records) {
    $output = ob_get_clean();
    $rows = th_entries_scan();
    $ok = count($rows)===2 && $rows[0]['id']===$first && $rows[1]===$initial[1];
    switch ($case) {
        case 'chk': $ok = $ok && !$rows[0]['pending']; break;
        case 'reply': $ok = $ok && $rows[0]['reply']==='管理回复'; break;
        case 'area_to': $ok = $ok && $rows[0]['area']==='0' && $rows[0]['ip']==='2001:db8::1'; break;
        case 'del': $ok = count($rows)===1 && $rows[0]['id']===$initial[1]['id']
            && file_get_contents('data/space.txt')===substr($index,0,INDEX_WIDTH); break;
        case 'remove_used': $ok=$ok && str_contains($output,'此分类仍有留言')
            && file_get_contents('config.php')===file_get_contents(__DIR__.'/../config.example.php');break;
        case 'remove_unused': $ok=$ok && $rows[0]['area']==='2' && str_contains(file_get_contents('config.php'),"2 => '其他'");break;
        case 'set': $ok = $ok && strpos(file_get_contents('config.php'), "\$web['order']    = 2;")!==false; break;
        case 'stale':
        case 'invalid_token':
            $ok = $ok && $rows===$initial && file_get_contents('data/space.txt')===''
                && file_get_contents('data/index.txt')===$index && file_get_contents('data/file.php')===$head.implode('',$records)
                && strpos($output,$case==='stale'?'操作已取消':'验证失败')!==false;
            break;
        default: $ok=false;
    }
    chdir(dirname($base));
    $remove = function($path) use (&$remove) {
        if (!is_dir($path)) { unlink($path); return; }
        foreach (array_diff(scandir($path),['.','..']) as $name) $remove($path.'/'.$name);
        rmdir($path);
    };
    $remove($base);
    if (!$ok) { fwrite(STDERR,"FAIL: $case\n"); exit(1); }
    echo "PASS: $case\n";
});
require 'run.php';
