<?php
declare(strict_types=1);
// ADMIN-LAYOUT-001: public users page geometry, navigation and read-only facts.
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/UserAccessFixture.php';
$f=null;$process=null;
try {
    $f=new UserAccessFixture(dirname(__DIR__,2));
    for($i=1;$i<=27;$i++){
        $id=9500+$i;
        $f->db->query("INSERT INTO {$f->p}fm2_pilot_users(user_id,full_name,email,phone,status,activation_state,session_version,source_updated_at) VALUES($id,'Layout Person $i','layout.$i@shlz.ru','',1,'active',1,'2026-09-10T03:00:00+03:00')");
        $f->db->query("INSERT INTO {$f->p}fm2_pilot_user_roles(user_id,role_id,origin,assigned_at,assigned_by_user_id) VALUES($id,9210,'fixture','2026-09-10',9101)");
    }
    $f->start();$cookies=[];assertSameValue(303,$f->login($cookies)['status'],'admin login');$before=$f->facts();
    $input=['url'=>'http://127.0.0.1:'.$f->server['port'],'adminCookies'=>$cookies,'artifacts'=>$f->artifacts,'playwright'=>getenv('FMONITOR_TEST_PLAYWRIGHT_MODULE')?:dirname($f->root).'/shlz-ui/node_modules/playwright'];
    $process=proc_open([getenv('FMONITOR_TEST_NODE_BINARY')?:'node',__DIR__.'/admin_layout_browser.mjs'],[0=>['pipe','r'],1=>['file',$f->artifacts.'/layout.log','a'],2=>['file',$f->artifacts.'/layout.log','a']],$pipes,$f->root);
    assertSameValue(true,is_resource($process),'browser started');fwrite($pipes[0],json_encode($input,JSON_THROW_ON_ERROR));fclose($pipes[0]);
    $deadline=microtime(true)+45;
    do{$state=proc_get_status($process);if(!$state['running'])break;usleep(20000);}while(microtime(true)<$deadline);
    if($state['running'])throw new TestFailure('browser deadline; '.$f->artifacts);
    $exit=$state['exitcode'];proc_close($process);$process=null;
    assertSameValue(0,$exit,'ADMIN-LAYOUT-001 browser; '.file_get_contents($f->artifacts.'/layout.log'));
    assertSameValue($before,$f->facts(),'reading/navigating preserves user facts');
    echo 'PASS ADMIN-LAYOUT-001 users layout; artifacts '.$f->artifacts."\n";
}finally{if(is_resource($process)){proc_terminate($process,9);proc_close($process);}if($f instanceof UserAccessFixture)$f->close();}
