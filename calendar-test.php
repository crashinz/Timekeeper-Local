<?php
// Exercise backup restore and command registration only in a temporary directory.
$dir=sys_get_temp_dir().'/streakbot-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
foreach(['cron.php','core.php','storage.php','commands.json','features.php','enhancements.php','keepsakes.php','extras.php','calendar.php'] as $f)copy(__DIR__.'/engine/'.$f,$dir.'/'.$f);
require $dir.'/cron.php';
function expect($ok,$label){if(!$ok)throw new Exception($label);}
function stamp($date){return strtotime($date.' America/New_York')*1000;}
function fixture($date){return ['name'=>'Sample','target'=>stamp($date),'down'=>false,'history'=>[]];}
try{
    $t=fixture('2026-10-30 23:18:18');
    $n=stamp('2026-12-12 18:00');
    foreach([1=>'Bronze',2=>'Silver',3=>'Gold',4=>'Platinum',5=>'Platinum',6=>'Diamond I',7=>'Diamond I',9=>'Diamond II',12=>'Diamond III',24=>'Diamond III'] as $months=>$tier){
        $anniversary=milestone(eastern($t['target']),$months)->getTimestamp()*1000;
        expect(str_contains(timerDetail($t,$anniversary),$tier),'dashboard badge '.$months);
        $alert=milestone(eastern($t['target']),$months,true)->getTimestamp()*1000;
        $event=notice(score($t,$alert-60000),$alert);
        $announcement=$event[1]['embeds'][0];
        expect(str_contains($announcement['description'],$tier),'announcement badge '.$months);
        $upgrade=in_array($months,[1,2,3,4,6,9,12],true);
        expect(str_contains($announcement['title'],'Achievement unlocking')===$upgrade,'special title only on upgrades');
        expect(str_contains($announcement['description'],'➜')===$upgrade,'tier transition only on upgrades');
        expect(str_contains($announcement['description'],'Highest tier')===($months===12),'final tier');
        expect(str_contains($announcement['description'],'Next achievement')===($upgrade&&$months<12),'upcoming tier');
        $colors=['Bronze'=>0xCD7F42,'Silver'=>0xC6CED9,'Gold'=>0xFFC943,'Platinum'=>0xA6DFFF,'Diamond I'=>0x00E5FF,'Diamond II'=>0x659DFF,'Diamond III'=>0xB895FF];
        expect($announcement['color']===$colors[$tier],'announcement color');
        expect(boardPayload([$t],$anniversary)['embeds'][0]['color']===$colors[$tier],'earned dashboard color');
    }
    [$m,,$next]=calendarInfo($t,$n);
    expect($m===1&&$next->format('Y-m-d H:i T')==='2026-12-30 23:18 EST','Eastern anniversary');
    foreach([['2026-10-30','2026-11-30',1],['2027-01-30','2027-02-28',1],['2027-01-30','2027-03-30',2],['2028-01-31','2028-02-29',1],['2028-02-29','2029-02-28',12],['2028-01-31','2028-03-31',2]] as [$a,$b,$k]){
        $start=eastern(stamp($a));
        expect(milestone($start,$k)->format('Y-m-d H:i')==="$b 00:00",'month clamping '.$b);
    }
    [$t,$message]=notice($t,$n);
    expect(!$message,'no replay after migration');
    $due=stamp('2026-12-30 14:00');
    expect(!notice($t,$due-1000),'early');
    [$updated,$message]=notice($t,$due);
    expect(str_contains($message['embeds'][0]['description'],'2-month'),'announcement');
    $actual=stamp('2026-12-30 23:18:18');
    expect(str_contains($message['embeds'][0]['description'],'Coming up today'),'advance notice');
    expect(str_contains(timerDetail($updated,$due),'11:18 PM ET')&&str_contains(timerDetail($updated,$due),'2 PM ET'),'separate times');
    expect(str_contains(timerDetail($updated,$actual-1),'Bronze'),'badge unchanged until anniversary');
    expect(str_contains(timerDetail($updated,$actual),'Silver'),'badge at actual start time');
    expect(boardPayload([$updated],$actual-1)['embeds'][0]['color']===0xCD7F42,'Bronze before milestone');
    expect(boardPayload([$updated],$actual)['embeds'][0]['color']===0xC6CED9,'Silver at milestone');
    expect(str_contains($message['embeds'][0]['description'],'Gold on Jan 30, 2027'),'next tier date');
    $mixed=[$t,fixture('2026-12-22'),fixture('2026-09-20'),fixture('2026-08-10'),fixture('2026-05-30'),fixture('2026-11-29'),['name'=>'Countdown','down'=>true,'target'=>$actual+1000000]];
    foreach([false,true] as $compact){
        $cards=boardPayload(array_merge($mixed,$mixed),$actual,$compact)['embeds'];
        expect(count($cards)===7&&count(array_unique(array_column($cards,'color')))===7,'distinct tier colors in a single message');
        $all=implode('',array_column($cards,'description'));
        expect(units($all)<5980&&substr_count($all,'/streakhelp')===1,'shared help and message size');
    }
    expect(notice($updated,$actual)===null,'no late-night second announcement');
    $morning=score(fixture('2026-10-30 09:15:00'),$n);
    $am=stamp('2026-12-30 09:15:00');
    expect(calendarInfo($morning,$am)[0]===2&&notice($morning,$am)===null,'morning anniversary stays quiet');
    expect(str_contains(notice($morning,$due)[1]['embeds'][0]['description'],'Happy 2-month'),'afternoon announcement');
    expect(notice($updated,$due+60000)===null,'duplicate');
    expect(notice($t,$due,['anniversaries'=>false])[1]===null,'muted');
    expect(notice($t+['pausedAt'=>$n],$due)===null,'pause');
    $s=['timers'=>['sample'=>$t],'board'=>['enabled'=>true,'id'=>'current']];
    $cfg=['app'=>'app','server'=>'server','channel'=>'room','live'=>true];
    $id=0;
    $invoke=function($cmd,$opts=[],$confirm=true,$admin=true)use(&$s,$cfg,&$id,$n){
        $i=['type'=>2,'member'=>['user'=>['id'=>'test'],'permissions'=>$admin?'32':'0'],'guild_id'=>'server','channel_id'=>'room','data'=>['name'=>$cmd,'options'=>[]]];
        foreach($opts as $k=>$v)$i['data']['options'][]=['name'=>$k,'value'=>$v];
        $out=respond($s,$i,$cfg,$n);
        if($confirm&&isset($out['data']['components'])){
            $i['type']=3;
            $i['data']=['custom_id'=>$out['data']['components'][0]['components'][0]['custom_id']];
            return respond($s,$i,$cfg,$n+1);
        }
        return $out;
    };
    $name=['name'=>'Sample'];
    expect($invoke('streak',$name)['data']['embeds'][0]['color']===0xCD7F42,'individual streak border');
    $snapshot=$s;
    atomic($dir.'/legacy-days.json',[10,50,15]);
    $apply=$name+['action'=>'apply'];
    expect(isset($invoke('streaklegacy',$apply,false)['data']['components']),'confirm legacy');
    expect(!isset($s['timers']['sample']['legacyDays']),'no unconfirmed changes');
    $invoke('streaklegacy',$apply);$invoke('streaklegacy',$apply);
    $sample=$s['timers']['sample'];
    expect(count(runTimes($sample))===3&&recordMs($sample)===50*DAY&&$sample['target']===$t['target'],'legacy idempotency');
    expect(str_contains($invoke('streakstats',$name)['data']['embeds'][0]['description'],'75d'),'combined stats');
    $public=$invoke('streakstats',$name,true,false)['data'];
    $private=$invoke('streakstatsp',$name,true,false)['data'];
    expect(!isset($public['flags'])&&$private['flags']===64,'public and private stats visibility');
    expect($public['embeds']===$private['embeds'],'same statistics for both commands');
    $invoke('streakbest',$name+['days'=>55]);
    $sample=$s['timers']['sample'];
    expect(recordMs($sample)===55*DAY&&count(runTimes($sample))===3,'manual benchmark');
    $at=$sample['target']+55*DAY+1000;
    $event=notice($sample,$at);
    expect(str_contains($event[1]['embeds'][0]['title'],'personal best')&&$event[1]['flags']===4096,'quiet record announcement');
    expect(!notice($event[0],$at+60000),'single personal best');
    expect(notice($sample,$at,['records'=>false])[1]===null,'record opt out');
    $invoke('streakbest',$name+['mode'=>'auto']);
    expect(recordMs($s['timers']['sample'])===50*DAY,'use history again');
    $memberId='123456789012345678';
    foreach([$memberId,'<@'.$memberId.'>','<@!'.$memberId.'>'] as $input){
        $reply=$invoke('streakstyle',$name+['keyholder'=>$input])['data'];
        $member='<@'.$memberId.'>';
        expect(str_contains($reply['content'],'Keyholder · '.$member)&&$reply['flags']===64,'private keyholder display');
        $board=boardPayload($s['timers'],$n);
        $detail=$invoke('streak',$name)['data'];
        foreach([$reply,$board,$detail] as $payload)expect($payload['allowed_mentions']['parse']===[],'no mention notifications');
        foreach([$board,$detail] as $payload)expect(str_contains($payload['embeds'][0]['description'],'Keyholder · '.$member),'render keyholder name');
    }
    expect(memberLabel('@everyone')===safeText('@everyone'),'literal label');
    $wearer='<@987654321012345678>';
    $before=$s['timers']['sample'];
    $reply=$invoke('streakstyle',$name+['wearer'=>$wearer])['data'];
    expect($reply['flags']===64&&$reply['allowed_mentions']['parse']===[],'private style and no pings');
    expect($s['timers']['sample']===($before+['wearer'=>$wearer]),'only wearer changed');
    foreach([$reply['content'],boardPayload($s['timers'],$n)['embeds'][0]['description'],$invoke('streak',$name)['data']['embeds'][0]['description']] as $text){
        expect(str_contains($text,'Keyholder · '.$member)&&str_contains($text,'Wearer · '.$wearer),'both roles shown');
    }
    $pairTimer=$s['timers']['sample'];
    $other=['name'=>'Another','keyholder'=>$memberId,'wearer'=>'987654321012345678',
        'history'=>[['ms'=>5*DAY]],'removed'=>true,'manualBest'=>100*DAY,'legacyDays'=>[10,50,15]];
    $different=array_replace($other,['keyholder'=>'111111111111111111','history'=>[['ms'=>200*DAY]]]);
    $pairTimers=[$pairTimer,$other,$different];
    $average='Average together · 20d 0h 0m 0s · 4 runs';
    expect(str_contains(boardPayload($pairTimers,$n)['embeds'][0]['description'],$average),'pair average with repeated import, archived run, different holder');
    expect(str_contains(pairAverageLine($pairTimer,[$pairTimer]),'25d 0h 0m 0s'),'imported days');
    $closed=archiveRuns($pairTimer,$n);
    expect($closed[0]['pair']===timerPair($pairTimer),'snapshot pair on stop');
    $shift=$other;
    styleTimer($shift,['wearer'=>'111111111111111111']);
    expect(pairAverageLine($shift,[$shift])===''&&str_contains(pairAverageLine($pairTimer,[$shift]),'4 runs'),'history follows original pair');
    $before['legacyPair']=timerPair($pairTimer);
    $invoke('streakstyle',$name+['wearer'=>'clear']);
    expect($s['timers']['sample']===$before,'independent clear');
    $invoke('streakstyle',$name+['theme'=>'lock','keyholder'=>'Tester']);
    $sample=$s['timers']['sample'];
    expect(str_contains(timerDetail($sample,$n),'Locked since')&&str_contains(timerDetail($sample,$n),'Tester'),'lock theme');
    expect($invoke('streakcalendar',$name)['data']['flags']===64,'private calendar');
    $checkPng=function($response,$q){
        $calendar=$response['calendar'];
        unset($response['calendar']);
        [$msg,$png,$file]=calendarUpload($response,$calendar);
        expect($msg['type']===($q===0?4:7)&&($q!==0||$msg['data']['flags']===64),'private PNG callback');
        expect($file==='calendar-2024-q'.($q+1).'.png'&&$msg['data']['embeds'][0]['image']['url']==='attachment://'.$file,'quarter image link');
        expect(getimagesizefromstring($png)[0]===630&&strlen($png)<500000&&count($calendar['months'])===3,'valid calendar PNG');
    };
    $rollover=stamp('2027-01-01 12:00');
    $cross=fixture('2026-10-30 23:18:18');
    $crossState=['timers'=>['sample'=>$cross]];
    $startPage=historyReport($cross,'streakdays',null,$rollover);
    expect(array_keys($startPage['calendar']['months'])===['October','November','December'],'open at October after New Year');
    expect($startPage['calendar']['months']['October']['days'][30]==='🟨','highlight start');
    $jump=$startPage['data']['components'][0]['components'][1];
    expect($jump['label']==='Jan–Mar 2027','next calendar year');
    $press=['type'=>3,'data'=>['custom_id'=>$jump['custom_id']],'message'=>['flags'=>64]];
    $janPage=boardAction($crossState,$press,$cfg,$rollover);
    expect($janPage['type']===7&&$janPage['calendar']['months']['January']['days'][1]==='🟦','private next year');
    $press['message']['flags']=0;
    expect(boardAction($crossState,$press,$cfg,$rollover)['type']!==7,'cannot edit public board');
    $nov=historyReport(fixture('2026-11-30 18:00'),'streakdays',null,$rollover);
    expect($nov['calendar']['months']['January']['year']==='2027','year changes inside page');
    [$pageBody,$image,$filename]=calendarUpload($nov,$nov['calendar']);
    expect($filename==='calendar-2026-11.png'&&getimagesizefromstring($image)[0]===630,'cross-year attachment');
    $leap=historyReport(fixture('2023-12-31 15:00'),'streakdays',null,stamp('2024-03-01 13:00'));
    expect($leap['calendar']['months']['February']['days'][29]==='🟩','leap day');
    $long=runCalendar($cross,runsForDisplay($cross,$rollover),stamp('2030-10-01'),7);
    expect(count($long['data']['components'][0]['components'])===5,'multi-year navigation fits');
    $firstPage=$invoke('streakdays',$name+['year'=>2024],false);
    $checkPng($firstPage,0);
    $grid=$invoke('streakdays',$name+['year'=>2024],false)['data'];
    $days=$grid['embeds'][0]['description'];
    $buttons=$grid['components'][0]['components'];
    expect(count($buttons)===4&&$buttons[0]['disabled'],'calendar navigation');
    foreach([1,2,3] as $q){
        $interaction=['type'=>3,'guild_id'=>$cfg['server'],'channel_id'=>$cfg['channel'],'member'=>['user'=>['id'=>'123456789012345678']],
            'message'=>['flags'=>64],'data'=>['custom_id'=>$buttons[$q]['custom_id']]];
        $page=respond($s,$interaction,$cfg,$n);
        $checkPng($page,$q);
        $body=$page['data']['embeds'][0]['description'];
        expect($page['type']===7&&units($body)<1600&&$page['data']['components'][0]['components'][$q]['disabled'],'private calendar page');
        $days.=$body;
    }
    expect(str_contains($days,'**August**')&&str_contains($days,'**December**'),'calendar through December');
    expect($grid['flags']===64&&preg_match_all('/[🟩⬛⬜🟨🟦][0-9]{2}/u',$days)===366,'numbered private leap year');
    expect(str_contains($days,"  Sa\n    ⬜01⬜02⬜03⬜04⬜05⬜06\n⬜07")&&str_contains($days,"⬜29\n```\n\n**March**"),'weekday alignment and leap day');
    $runs=[];
    foreach(['2026-01-01','2026-01-03'] as $date)$runs[]=['start'=>stamp($date),'end'=>stamp($date)+DAY,'ms'=>DAY,'status'=>'Imported'];
    $days=dayGrid($sample,$runs,2026,stamp('2026-01-04'))['data']['embeds'][0]['description'];
    foreach([1,2,3] as $q)$days.=dayGrid($sample,$runs,2026,stamp('2026-01-04'),$q)['data']['embeds'][0]['description'];
    expect(str_contains($days,"🟨01⬛02🟨03\n🟦04")&&preg_match_all('/[🟩⬛⬜🟨🟦][0-9]{2}/u',$days)===365,'numbered statuses and week wrap');
    $now=stamp('2026-01-09 15:00');
    $live=fixture('2026-01-07 09:00');
    $live['history']=[['end'=>stamp('2026-01-05 00:00'),'ms'=>3*DAY]];
    $renderDays=fn($timer,$at)=>dayGrid($timer,runsForDisplay($timer,$at),2026,$at)['data']['embeds'][0]['description'];
    $grid=$renderDays($live,$now);
    expect(str_contains($grid,"⬜01🟨02🟩03\n🟩04🟨05⬛06🟨07🟩08🟦09⬜10")&&str_contains($grid,'Today · Jan 9 · Locked'),'midnight end, gap, and active day');
    expect(str_contains($renderDays($live,stamp('2026-01-07 10:00')),'Today · Jan 7 · Transition day'),'today preserves transition label');
    $live['pausedAt']=stamp('2026-01-08 10:00');
    expect(str_contains($renderDays($live,$now),'🟨07🟩08🟦09'),'pause is not a completed run');
    $invoke('stopstreak',$name);
    $invoke('undostop',$name);
    expect(recordMs($s['timers']['sample'])===50*DAY,'undo with legacy');
    $invoke('streaklegacy',$name+['action'=>'remove']);
    expect(recordMs($s['timers']['sample'])===null,'remove legacy only');
    $invoke('setstreak',$name+['direction'=>'down','hours'=>1,'bar'=>'locks']);
    $down=$s['timers']['sample'];
    expect(substr_count(timerDetail($down,$n+1800001),'🔒')===5&&countdownPercent($down,$n+3600001)===100,'lock countdown');
    $invoke('streakstyle',$name+['bar'=>'metal']);
    $down=$s['timers']['sample'];
    expect($down['target']===$n+3600001,'style preserves target');
    $created=0;
    $icons=function($method,$route,$data=null)use(&$created){
        expect($route==='/applications/app/emojis','emoji endpoint');
        if($method==='GET')return ['items'=>[]];
        $bytes=base64_decode(explode(',',$data['image'])[1]);
        expect(getimagesizefromstring($bytes)[0]===128&&strlen($bytes)<262144,'valid segment');
        return ['id'=>(string)(100000000000000000+(++$created))];
    };
    syncBars($cfg,[$down],$n,$icons);syncBars($cfg,[$down],$n,$icons);
    expect($created>=3&&substr_count(timerDetail($down,$n+1800001),'<:tk_')===10,'metallic bar with cached icons');
    // Exercise the actual interaction adapter. Dashboard buttons must never edit the public message.
    $liveNow=nowms();$holder='123456789012345678';
    $cd=['name'=>'Sample','down'=>true,'target'=>$liveNow+7200000,'totalMs'=>7200000,'keyholder'=>$holder];
    $click=function($custom,$type=3,$extras=[],$user='123456789012345678')use($cfg){
        return interaction(['id'=>bin2hex(random_bytes(8)),'application_id'=>'app','type'=>$type,'guild_id'=>'server','channel_id'=>'room',
          'member'=>['user'=>['id'=>$user],'permissions'=>'32'],'data'=>['custom_id'=>$custom]+$extras],$cfg);
    };
    $boardTest=['timers'=>['sample'=>$cd],'board'=>['enabled'=>true]];
    atomic($dir.'/state.json',$boardTest);
    expect(count(boardPayload([$t],$n)['components'])===1&&count(boardPayload([$cd],$liveNow)['components'])===2,'time buttons only for countdowns');
    foreach(['stats','cabinet','top','days','help'] as $action){
        $r=$click('board:'.$action);
        expect($r['type']===4&&$r['data']['flags']===64,'dashboard button private '.$action);
    }
    $deny=$click('board:more',3,[],'other');
    expect($deny['type']===4&&$deny['data']['flags']===64,'unassigned manager cannot use time buttons');
    $form=function($action,$minutes)use($click){
        $modal=$click('board:'.$action);
        expect($modal['type']===9,'keyholder modal');
        return $click($modal['data']['custom_id'],5,['components'=>[['component'=>['custom_id'=>'minutes','value'=>$minutes]]]]);
    };
    foreach(['less'=>-1,'more'=>1] as $op=>$sign){
        $before=decodeFile($dir.'/state.json')['timers']['sample']['target'];
        $confirm=$form($op,'10');
        expect($confirm['data']['flags']===64&&str_contains($confirm['data']['content'],'New finish'),'private time preview');
        $button=$confirm['data']['components'][0]['components'][0]['custom_id'];
        $click($button,3,[],'other');
        expect(decodeFile($dir.'/state.json')['timers']['sample']['target']===$before,'only original user can confirm');
        expect($click($button)['type']===7,'private confirmation updates');
        $click($button);
        expect(decodeFile($dir.'/state.json')['timers']['sample']['target']===$before+$sign*600000,'one time change');
    }
    expect(!isset($form('less','-1')['data']['components']),'reject invalid amount');
    $pending=$form('more','20');
    $button=$pending['data']['components'][0]['components'][0]['custom_id'];
    transaction(function(&$state){$state['timers']['sample']['keyholder']='999999999999999999';});
    $click($button);
    expect(decodeFile($dir.'/state.json')['timers']['sample']['target']===$cd['target'],'keyholder rechecked');
    $boardTest['timers']['two']=['name'=>'Two']+$cd;
    atomic($dir.'/state.json',$boardTest);
    $picker=$click('board:less')['data']['components'][0]['components'][0];
    expect(count($picker['options'])===2&&$click($picker['custom_id'],3,['values'=>[$picker['options'][1]['value']]])['type']===9,'select among multiple timers');
    expect(str_contains(timerDetail($t,stamp('2026-12-30 00:01')),'months today'),'anniversary starts at midnight');
    expect(!str_contains(timerDetail($t,stamp('2026-12-31 00:01')),'months today'),'anniversary ends at midnight');
    foreach(['2026-12-25'=>'christmas','2027-01-01'=>'newyear','2027-02-14'=>'valentine','2027-03-01'=>'metal'] as $d=>$key)
        expect(displayTheme(['theme'=>'seasonal'],stamp($d))===$key,'seasonal theme '.$d);
    $sample=fixture('2026-10-01')+['theme'=>'lock'];
    styleTimer($sample,['seasonal'=>true]);
    foreach(['2026-12-23 23:59'=>'lock','2026-12-24 00:00'=>'christmas','2026-12-25 23:59'=>'christmas',
        '2026-12-26 00:00'=>'lock','2026-12-31'=>'newyear','2027-01-01'=>'newyear','2027-01-02'=>'lock',
        '2027-02-14'=>'valentine','2027-02-15'=>'lock'] as $date=>$theme)
        expect(displayTheme($sample,stamp($date))===$theme,'holiday boundary '.$date);
    styleTimer($sample,['theme'=>'burgundy']);
    expect(barColor($sample,stamp('2026-12-25'))==='238457'&&barColor($sample,stamp('2026-12-26'))==='e8b95c','restore changed theme');
    $run=fixture('2026-10-01')+['theme'=>'lock'];
    $initial=['board'=>[],'timers'=>['sample'=>$run]];
    atomic($dir.'/state.json',$initial);
    $request=['key'=>'sample','target'=>$run['target']];
    atomic($dir.'/seasonal-once.json',['target'=>1]+$request);
    enableSeasonalOnce($n);
    expect(decodeFile($dir.'/state.json')===$initial&&is_file($dir.'/seasonal-skipped.json'),'skip different session');
    atomic($dir.'/seasonal-once.json',$request);
    enableSeasonalOnce($n);
    expect(decodeFile($dir.'/state.json')['timers']['sample']===($run+['seasonal'=>true])&&is_file($dir.'/seasonal-enabled.json'),'activate specific session');
    transaction(function(&$s){$s['timers']['sample']['seasonal']=false;});
    atomic($dir.'/seasonal-once.json',$request);
    enableSeasonalOnce($n);
    expect(!decodeFile($dir.'/state.json')['timers']['sample']['seasonal'],'respect opt out');
    expect(str_contains(sparkle(),'<a:tk_glint:'),'animated achievement');
    foreach(SPECIAL_DAYS as $d){
        $alert=(int)eastern($t['target']+$d*DAY)->setTime(14,0)->format('Uv');
        [$updated,$msg]=notice(score($t,$alert-60000),$alert);
        expect(str_contains($msg['embeds'][0]['description'],number_format($d).' days')&&notice($updated,$alert+60000)===null,'single day award');
    }
    file_put_contents($dir.'/timekeeper.png',base64_decode(explode(',',segmentImage('tk_empty'))[1]));
    $actions=[];
    $profile=function($method,$route,$body)use(&$actions){
        expect($method==='PATCH','profile update');
        $actions[$route][]=$body;
    };
    syncProfile($profile,nowms()+120000);syncProfile($profile,nowms()+180000);
    expect(count($actions['/users/@me'])===1&&$actions['/users/@me'][0]['username']==='Timekeeper'&&isset($actions['/applications/@me'][0]['description']),'profile update once');
    $s=$snapshot;
    $s['timers']['sample']['keyholder']='<@123456789012345678>';
    $forHolder=function($cmd,$opts=[],$who='123456789012345678')use(&$s,$cfg,$n,$name){
        $i=['type'=>2,'member'=>['user'=>['id'=>$who],'permissions'=>'0'],'guild_id'=>'server','channel_id'=>'room','data'=>['name'=>$cmd,'options'=>[]]];
        foreach($opts+$name as $k=>$v)$i['data']['options'][]=['name'=>$k,'value'=>$v];
        $reply=respond($s,$i,$cfg,$n);
        if(isset($reply['data']['components'])){
            $i['type']=3;
            $i['data']=['custom_id'=>$reply['data']['components'][0]['components'][0]['custom_id']];
            return respond($s,$i,$cfg,$n+1);
        }
        return $reply;
    };
    $holderSnapshot=$s;
    $invoke('streakstyle',$name+['keyholder_title'=>'Guardian','wearer_title'=>'Partner','wearer'=>'Member']);
    $body=timerDetail($s['timers']['sample'],$n);
    expect(str_contains($body,'Guardian ·')&&str_contains($body,'Partner ·'),'custom titles');
    $forHolder('envelope',['date'=>'2026-12-29','message'=>'A secret']);
    $forHolder('celebration',['message'=>'Well done']);
    $copy=$s['timers']['sample'];
    expect(!str_contains(timerDetail($copy,$n),'A secret'),'envelope sealed');
    $stopped=$s;
    $invoke('stopstreak',$name);
    expect(str_contains(json_encode($s['timers']['sample']['celebration']),'Well done'),'end message queued');
    $s=$stopped;
    $requests=[];
    $send=function($method,$path,$body)use(&$requests){$requests[]=$body;};
    atomic($dir.'/state.json',$s);
    foreach(['13:59','14:00','14:01'] as $time){
        scheduledExtras(decodeFile($dir.'/state.json'),$send,stamp('2026-12-29 '.$time));
        expect(count($requests)===($time==='13:59'?0:1),'one envelope at 2 PM');
    }
    expect(str_contains(json_encode($requests),'A secret'),'envelope text');
    $life=['timers'=>['sample'=>['name'=>'Sample','target'=>$due-2*DAY,'legacyDays'=>[498],'lifetimeAward'=>365,'down'=>false]],'board'=>['enabled'=>false]];
    atomic($dir.'/state.json',$life);
    scheduledExtras($life,$send,$due);
    scheduledExtras(decodeFile($dir.'/state.json'),$send,$due+60000);
    expect(count($requests)===2&&str_contains(json_encode($requests[1]),'500 days'),'one cumulative award');
    $s=$holderSnapshot;
    $forHolder('keymessage',['message'=>'Welcome']);
    $forHolder('milestonemessage',['month'=>2,'message'=>'Silver surprise']);
    $forHolder('milestonemessage',['days'=>100,'message'=>'Hundred surprise']);
    $blocked=$forHolder('milestonemessage',['month'=>2],'222222222222222222');
    expect(!str_contains(json_encode($blocked),'surprise'),'non-keyholder cannot read');
    $forHolder('keymessage',['message'=>'Override'],'222222222222222222');
    $edited=$s['timers']['sample'];
    $body=timerDetail($edited,$n);
    expect(str_contains($body,'Welcome')&&!str_contains($body,'surprise'),'only dashboard message visible');
    $response=$invoke('streakstyle',$name+['seasonal'=>true])['data'];
    expect($response['flags']===64&&str_contains($response['content'],'Seasonal · On')&&$s['timers']['sample']===($edited+['seasonal'=>true]),'private toggle only');
    $invoke('streakstyle',$name+['seasonal'=>false]);
    expect(!seasonalEnabled($s['timers']['sample']),'disable switch');
    $beforePreview=$s['timers'];
    $preview=$invoke('streakpreview',$name)['data'];
    expect($beforePreview===$s['timers']&&$preview['flags']===64&&count($preview['embeds'])===8,'private theme gallery');
    expect(!str_contains(json_encode($preview),'surprise'),'no spoilers');
    $full=$invoke('streakpreview',$name+['theme'=>'burgundy'])['data'];
    expect($full['embeds'][0]['color']===0xA32850&&str_contains($full['embeds'][0]['description'],'% toward Silver'),'burgundy full preview');
    [$posted,$announcement]=notice($edited,$due);
    expect(str_contains(json_encode($announcement),'Silver surprise')&&!str_contains(json_encode($announcement),'Hundred surprise'),'monthly message release');
    expect(!isset($posted['letters']['m2'])&&notice($posted,$due+60000)===null,'one release');
    $hundred=(int)eastern($t['target']+100*DAY)->setTime(14,0)->format('Uv');
    expect(str_contains(json_encode(notice($posted,$hundred)[1]),'Hundred surprise'),'special message release');
    $forHolder('keymessage',['message'=>'clear']);
    expect(!isset($s['timers']['sample']['letters']['board']),'clear dashboard message');
    $invoke('streakstyle',$name+['keyholder'=>'clear']);
    expect(empty($s['timers']['sample']['letters']),'changing keyholder clears surprises');
    $s=$snapshot;
    $dates=[['start'=>'2023-12-30','last'=>'2024-01-03','days'=>5],['start'=>'2024-03-01','last'=>'2024-03-31','days'=>31]];
    expect(validLegacyDates($dates)&&!validLegacyDates(array_reverse($dates)),'validate chronological import');
    atomic($dir.'/legacy-dates.json',$dates);
    $invoke('streaklegacy',$apply);$invoke('streaklegacy',$apply);
    expect(count(runTimes($s['timers']['sample']))===2,'dated import replaces previous list');
    foreach([2023=>2,2024=>34] as $year=>$total){
        $review=$invoke('streakyear',$name+['year'=>$year])['data'];
        expect($review['flags']===64&&str_contains($review['embeds'][0]['description'],"### ".$total."d 0h"),'annual calendar days with DST and New Year');
    }
    syncBars($cfg,[$t],$n,$icons);
    $checkBody=timerDetail($t,$n);
    expect(str_contains($checkBody,'<:lock_cd7f42:')&&str_contains($checkBody,'<:medal_cd7f42:'),'custom Bronze graphics');
    $s=$snapshot;
    $invoke('streakemoji',$name+['emoji'=>'🔒']);
    expect($s['timers']['sample']['emoji']==='🔒','emoji');
    $invoke('addtime',$name+['hours'=>1]);
    expect($s['timers']['sample']['target']===$t['target']-3600000,'add hour');
    $invoke('subtracttime',$name+['minutes'=>60]);
    expect($s['timers']['sample']['target']===$t['target'],'subtract hour');
    $saved=$s;
    snapshot($s,true);
    $invoke('stopstreak',$name);
    $invoke('streaknotes',$name+['note'=>'=1+1']);
    $csv=$invoke('exportstreaks');
    expect(str_contains($csv['csv'],"'=1+1"),'CSV');
    expect(!isset($invoke('exportstreaks',[],true,false)['csv']),'CSV permissions');
    $invoke('setstreak',$name+['direction'=>'up']);
    expect($s['timers']['sample']['emoji']==='🔒','emoji persisted');
    expect(str_contains($invoke('streakcompare',$name)['data']['embeds'][0]['description'],'shorter'),'comparison');
    $guide=explode("\n",helpGuide(configCommands())['data']['embeds'][0]['description']);
    foreach(['streak','streaks','streakstats','streakrecord','streakhistory','streakcompare'] as $report){
        $opts=$name+match($report){'streakhistory'=>['page'=>1],'streakcompare'=>['run'=>1],default=>[]};
        $pub=$invoke($report,$opts,true,false)['data'];
        $priv=$invoke($report.'p',$opts,true,false)['data'];
        expect(isset($pub['embeds'])&&!isset($pub['flags'])&&$priv===($pub+['flags'=>64]),$report.' visibility and matching results');
        $line=array_search('👥 /'.$report.' — '.str_replace('Public · ','',configCommands()[$report]['description']),$guide,true);
        expect($line!==false&&str_starts_with($guide[$line+1],'🔒 /'.$report.'p — '),$report.' paired in help');
        expect(configCommands()[$report]['options']===configCommands()[$report.'p']['options'],'identical report options');
    }
    expect($invoke('streaklog')['data']['flags']===64,'private log');
    expect($invoke('streakhealth')['data']['flags']===64,'private health');
    $beforeChanges=$s;
    foreach(['pausestreak'=>[], 'resumestreak'=>[], 'streakemoji'=>['emoji'=>'🔥'], 'renamestreak'=>['new_name'=>'Renamed']] as $action=>$extra){
        $result=$invoke($action,$name+$extra)['data'];
        expect(isset($result['embeds'])&&$result['flags']===64,'private success for '.$action);
    }
    $s=$beforeChanges;
    $invoke('streaksettings',['compact'=>true,'anniversaries'=>false]);
    $s['board']['id']='different';
    $invoke('streakrestore',['backup'=>'daily-'.gmdate('Y-m-d').'.json']);
    expect($s['timers']===$saved['timers']&&$s['board']['id']==='different'&&preferences($s)['compact'],'restore');
    expect(units(helpGuide(configCommands())['data']['embeds'][0]['description'])<4096,'help limit');
    expect(units(boardPayload(array_fill(0,20,$t),$n)['embeds'][0]['description'])<4096,'dashboard limit');
    foreach([true,false] as $compact){
        foreach([[],[$t],array_fill(0,24,$t)] as $rows){
            $text=boardPayload($rows,$n,$compact)['embeds'][0]['description'];
            expect(substr_count($text,'/streakhelp')===1&&str_ends_with($text,'*Only you can see the help menu.*'),'dashboard help hint');
            expect(units($text)<=4096,'dashboard with help within limit');
        }
    }
    $recorded=[];
    $mock=function($method,$route,$data=null)use(&$recorded){
        if($method==='GET')return $recorded;
        expect($method==='POST'&&$route==='/applications/app/guilds/server/commands','guild scope');
        $recorded[]=$data;return $data;
    };
    syncCommands($cfg,$mock);syncCommands($cfg,$mock);
    expect(array_column($recorded,'name')===array_keys(configCommands()),'register all commands exactly once');
    $fresh=decodeFile(__DIR__.'/engine/state.example.json');
    expect($fresh['timers']===[]&&$fresh['board']['enabled']===false,'clean installation');
    $s=$fresh;
    $start=$invoke('setstreak',['name'=>'Example','direction'=>'up'])['data'];
    expect(isset($start['embeds'])&&!isset($start['flags']),'public first timer');
    expect($invoke('streakp',['name'=>'Example'],true,false)['data']['flags']===64,'first timer private lookup');
    expect($invoke('streaksp',[],true,false)['data']['flags']===64,'first private list');
    foreach(configCommands() as $cmd){
        $optional=false;
        foreach($cmd['options'] as $option){
            if(empty($option['required']))$optional=true;
            elseif($optional)throw new Exception('bad option order');
        }
    }
    atomic($dir.'/state.json',$saved);
    tick(fn($method,$path,$body)=>['id'=>'current'],$n);
    expect(decodeFile($dir.'/state.json')['lastTick']===$n,'health heartbeat');
    echo "Calendar, dashboard, commands, registration and restore tests passed.\n";
}finally{
    foreach(glob($dir.'/backups/*.json') as $file)unlink($file);
    if(is_dir($dir.'/backups'))rmdir($dir.'/backups');
    foreach(glob($dir.'/*') as $file)unlink($file);
    rmdir($dir);
}
