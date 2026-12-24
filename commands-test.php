<?php
require __DIR__.'/engine/legacy.php';
require __DIR__.'/engine/cron.php';
function check($ok,$name){if(!$ok)throw new Exception("Failed $name");}
$cfg=['channel'=>'room','server'=>'server','app'=>'app','live'=>true];
$n=1700000000000;
$s=importSnapshot([['sample',['name'=>'Sample','target'=>$n-3000,'down'=>false]]],['enabled'=>true]);
$i=['application_id'=>'app','member'=>['permissions'=>'32','user'=>['id'=>'me']],'guild_id'=>'server','channel_id'=>'room','type'=>2];
function runCmd($cmd,$o=[],$confirm=true){
    global $s,$n,$cfg,$i;
    $opts=[];foreach($o+['name'=>'Sample'] as $k=>$v)$opts[]=['name'=>$k,'value'=>$v];
    $r=respond($s,$i+['data'=>['name'=>$cmd,'options'=>$opts]],$cfg,$n);
    if($confirm&&isset($r['data']['components'])){
        $id=$r['data']['components'][0]['components'][0]['custom_id'];
        $r=respond($s,['type'=>3,'data'=>['custom_id'=>$id]]+$i,$cfg,$n);
    }
    return $r['data']['content']??$r['data']['embeds'][0]['description'];
}
check(count(configCommands())===40,'command count');
foreach(configCommands() as $c)check(str_contains(runCmd('streakhelp'),'/'.$c['name']),'help');
check(str_contains(runCmd('streak'),'3s'),'import');
runCmd('pausestreak');$n+=9000;runCmd('resumestreak');$n+=2000;
check(str_contains(runCmd('stopstreak'),'5s'),'pause');
check(str_contains(runCmd('streakhistory'),'5s'),'history');
check(str_contains(runCmd('streakstats'),'Average'),'stats');
check(str_contains(runCmd('streakrecord'),'Longest'),'record');
runCmd('undostop');runCmd('editstreak',['minutes'=>1]);
check(str_contains(runCmd('streaks'),'1m'),'edit');
runCmd('setstreak',['direction'=>'up']);check(count($s['timers']['sample']['history'])===1,'reset');
check(notice($s['timers']['sample'],$n+62000)[0]['beat'],'best');
runCmd('deletehistory',['run'=>1]);check(!$s['timers']['sample']['history'],'remove run');
runCmd('renamestreak',['new_name'=>'Game']);runCmd('deletestreak',['name'=>'Game']);
check($s['timers']['game']['removed'],'rename delete');
runCmd('setstreak',['direction'=>'down','seconds'=>5]);
check(notice($s['timers']['sample'],$n+5000)[0]['notified'],'countdown');
runCmd('dashboard',['action'=>'off']);check(!$s['board']['enabled'],'off');
$i['member']['permissions']='0';check(str_contains(runCmd('deletestreak'),'Manage Server'),'manager');
foreach(['2026-12-13 19:00 UTC','2026-07-13 18:00 UTC','2026-12-13 05:00 UTC'] as $time){
    $calls=[];$b=['enabled'=>true,'id'=>'old'];
    $request=function($m,$p,$body=null)use(&$calls){
        $calls[]=$m.' '.$p;
        if($m==='GET')return [['id'=>'other','type'=>0]];
        if($m==='POST')check($body['flags']===4096,'silent');
        return ['id'=>'new'];
    };
    dashboard($b,boardPayload($s['timers'],$n),$request,function($next)use(&$b){$b=$next;},strtotime($time)*1000);
    check(count($calls)===(str_contains($time,'05:00')?1:5),'Eastern');
    if(count($calls)>1)check($calls[3]==='PUT /messages/pins/new'&&$calls[4]==='DELETE /messages/old','pin order');
}
echo "PHP tests passed.\n";
