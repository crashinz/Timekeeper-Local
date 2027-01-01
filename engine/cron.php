<?php
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/storage.php';
// Optional private deployment request. Match the exact count-up run, never a replacement.
function enableSeasonalOnce($n){
    $path=__DIR__.'/seasonal-once.json';
    if(!is_file($path))return;
    try{
        $req=decodeFile($path);
        $ok=transaction(function(&$s)use($req,$n){
            $key=$req['key']??null;
            $t=$s['timers'][$key]??null;
            if(!is_int($req['target']??null)||!active($t,$n)||$t['down']||$t['target']!==$req['target'])return false;
            // Re-uploading the request cannot undo a later explicit opt-out.
            if(isset($t['seasonal']))return $t['seasonal']===true;
            if(($t['theme']??'')==='seasonal'&&isset(THEMES[$req['fallback']??'']))
                $s['timers'][$key]['theme']=$req['fallback'];
            $s['timers'][$key]['seasonal']=true;
            return true;
        });
        rename($path,__DIR__.($ok?'/seasonal-enabled.json':'/seasonal-skipped.json'));
    }catch(Throwable $e){echo "Seasonal request pending. Check file and storage.\n";}
}
function syncCommands($cfg,$request){
    // A fresh application has no existing commands. Upsert only this bot's definitions.
    $new=configCommands();
    if(count($new)!==45)throw new Exception('Finish uploading commands.json');
    $hash=versionOf([$cfg['app'],$cfg['server'],$new]);
    $file=__DIR__.'/registered.json';
    $done=is_file($file)?decodeFile($file):[];
    if(($done['release']??'')===$hash)return;
    $route='/applications/'.$cfg['app'].'/guilds/'.$cfg['server'].'/commands';
    $registered=array_column($request('GET',$route),'name');
    foreach($new as $name=>$cmd){
        if(($done['done'][$name]??'')===versionOf($cmd)&&in_array($name,$registered,true))continue;
        $created=$request('POST',$route,$cmd);
        if(($created['name']??'')!==$name)throw new Exception('Registration failed for '.$name);
        $done['done'][$name]=versionOf($cmd);
        atomic($file,$done);
    }
    $registered=array_column($request('GET',$route),'name');
    if(array_diff(array_keys($new),$registered))throw new Exception('Incomplete command registration');
    $done['release']=$hash;
    atomic($file,$done);
}
function notice($t,$n,$prefs=[]){
    if(!empty($t['removed'])||isset($t['ended'])||isset($t['pausedAt']))return null;
    if($t['down']){
        if($t['target']>$n||!empty($t['notified']))return null;
        $t['notified']=true;
        return [$t,view(statusLine($t,$n)."\n".progressLine($t,$n,100).noteLines($t,'finish'),'⏰ Countdown complete',0x7385ff)];
    }
    [$m,$last]=calendarInfo($t,$n,true);
    $next=score($t,$n);$lines=[];$now=eastern($n);
    $letters='';
    $title='Streak celebration';$color=timerColor($t,$n);
    // A new release never replays old milestones. Limit catch-up to the same afternoon.
    $today=$now->format('Y-m-d')===$last->format('Y-m-d')&&(int)$now->format('H')<18;
    if($m>0&&($t['announcedMonth']??0)<$m&&$today&&($prefs['anniversaries']??true)){
        $actual=milestone(eastern($t['started']??$t['target']),$m);
        $early=$now<$actual;
        $letters.=noteLines($t,'m'.$m);
        unset($next['letters']['m'.$m]);
        $color=tierColor($m);
        if(tierAt($m)!==tierAt($m-1)){
            $title=$early?'🎉 Achievement unlocking today!':'🎉 Achievement unlocked!';
            $lines=upgradeLines($t,$m,$actual,$early);
        }else{
            $occasion=($m%12===0?intdiv($m,12).'-year':$m.'-month').' anniversary';
            $lines[]='🎉 '.($early?'Coming up today · ':'Happy ').$occasion.($early?'':'!');
            $lines[]=$actual->format('M j, Y').' at '.$actual->format('g:i A').' ET';
            $lines[]=badge($m).' · '.monthsText($m).($early?' later today':' complete');
        }
    }
    if(($prefs['anniversaries']??true)&&$now->format('H')>=14&&$now->format('H')<18){
        foreach(SPECIAL_DAYS as $d){
            $date=eastern($t['target']+$d*DAY);
            if($date->format('Y-m-d')!==$now->format('Y-m-d')||!empty($t['awards'][$d]))continue;
            $next['awards'][$d]=true;
            $letters.=noteLines($t,'d'.$d);
            unset($next['letters']['d'.$d]);
            if(!$lines)$title='⭐ Special milestone';
            $lines[]='**'.number_format($d).' days** · '.($now<$date?'Coming up at ':'Reached at ').$date->format('g:i A').' ET';
        }
    }
    if($lines)$lines[0]=sparkle().' '.$lines[0];
    $silent=false;
    if(empty($t['beat'])&&$next['beat']&&($prefs['records']??true)){
        if(!$lines){$title='🏆 New personal best!';$silent=true;}
        $lines[]='🏆 **Record broken** · Previous best '.duration(recordMs($t));
    }
    if(!$lines&&$next===$t)return null;
    return [$next,$lines?view(($t['emoji']??'🔥').' '.statusLine($t,$n)."\n\n".implode("\n",$lines).$letters,$title,$color)+($silent?['flags'=>4096]:[]):null];
}
function boardPayload($timers,$n,$compact=false,$alerts=true){
    $rows=[];
    foreach($timers as $k=>$t)if(active($t,$n))$rows[$k]=$t;
    ksort($rows,SORT_NATURAL|SORT_FLAG_CASE);
    // One message, one embed per color. Reserve room for the shared footer.
    $groups=[];$count=0;$size=0;
    foreach($rows as $t){
        $color=timerColor($t,$n);
        $line=$compact?themeIcon($t,$n).' '.statusLine($t,$n).noteLines($t,'board'):timerDetail($t,$n,$alerts,$timers);
        if($compact&&($banner=anniversaryBanner($t,$n)))$line.="\n".$banner;
        $chunk=(isset($groups[$color])?"\n\n":'').$line;
        $length=units($chunk);
        if((count($groups)>=10&&!isset($groups[$color]))||$count>=12||$size+$length>5700||units($groups[$color]??'')+$length>3850)break;
        $groups[$color]=($groups[$color]??'').$chunk;
        $size+=$length;$count++;
    }
    if(!$rows)$groups[0x20c8a6]='No active timers yet.';
    $s='';
    if(count($rows)>$count)$s.="\n+".(count($rows)-$count).' more · /streaks';
    $s.="\n\nUpdated <t:".intdiv($n,1000).":R> · Refreshes every minute";
    $s.="\n\n💡 **Type `/streakhelp` to view all available commands.**\n*Only you can see the help menu.*";
    $groups[array_key_last($groups)].=$s;
    $out=['embeds'=>[],'allowed_mentions'=>['parse'=>[]]];
    foreach($groups as $color=>$description){
        $card=['description'=>$description,'color'=>$color];
        if(!$out['embeds'])$card['title']='Live timers';
        $out['embeds'][]=$card;
    }
    $out['components']=dashboardButtons($rows,$n);
    return $out;
}
function dashboard($b,$msg,$request,$save,$n){
    $id=$b['id']??null;
    if(isset($b['previous'])){
        $request('DELETE','/messages/'.$b['previous']);
        unset($b['previous']);$save($b);
    }
    if(!$b['enabled']){
        if($id){$request('DELETE',"/messages/$id");unset($b['id']);$save($b);}
        return;
    }
    $local=(new DateTimeImmutable('@'.intdiv($n,1000)))->setTimezone(new DateTimeZone('America/New_York'));
    $day=$local->format('Y-m-d');
    $due=$local->format('H')==='14'&&(int)$local->format('i')<5&&($b['day']??'')<$day;
    if(!$id){
        $sent=$request('POST','/messages',$msg+['flags'=>4096]);
        $b['id']=$sent['id'];$save($b);
        if($due){$request('PUT','/messages/pins/'.$b['id']);$b['day']=$day;$save($b);}
        return;
    }
    try{$edited=$request('PATCH',"/messages/$id",$msg);}
    catch(Exception $e){
        if($e->getCode()!==10008)throw $e;
        unset($b['id']);$b['missing']=true;$b['enabled']=false;$save($b);return;
    }
    if(!$due)return;
    $latest=$request('GET','/messages?limit=1')[0]??null;
    if(!$latest)return;
    $b['day']=$day;
    if($latest['id']===$id||($latest['type']===6&&($latest['message_reference']['message_id']??null)===$id)){
        if(empty($edited['pinned']))$request('PUT',"/messages/pins/$id");
        $save($b);return;
    }
    $sent=$request('POST','/messages',$msg+['flags'=>4096]);
    $new=$sent['id'];
    try{$request('PUT',"/messages/pins/$new");}
    catch(Exception $e){$b['previous']=$new;$save($b);$request('DELETE',"/messages/$new");unset($b['previous']);$save($b);throw $e;}
    $b['id']=$new;$b['previous']=$id;$save($b);
    $request('DELETE',"/messages/$id");unset($b['previous']);$save($b);
}
function tick($request,$n,$alertsOnly=false){
    $state=transaction(fn($s)=>$s);
    if(!$alertsOnly){
        snapshot($state,true);
        scheduledExtras($state,$request,$n);
    }
    $state=transaction(fn($s)=>$s);
    foreach($state['timers'] as $k=>$t){
        $event=notice($t,$n,preferences($state));
        if(!$event)continue;
        [$next,$message]=$event;
        if($message)$request('POST','/messages',$message+['nonce'=>substr(versionOf([$k,$next]),0,24),'enforce_nonce'=>true]);
        transaction(function(&$s)use($k,$t,$next){if(($s['timers'][$k]??null)===$t)$s['timers'][$k]=$next;});
    }
    $state=transaction(fn($s)=>$s);
    if($alertsOnly)return;
    $save=function($board){transaction(function(&$s)use($board){
        $enabled=$s['board']['enabled'];$s['board']=$board;$s['board']['enabled']=!empty($board['missing'])?false:$enabled;
        if(!$board['enabled']&&!isset($board['id'])&&isset($s['board']['day']))unset($s['board']['day']);
    });};
    dashboard($state['board'],boardPayload($state['timers'],$n,preferences($state)['compact'],preferences($state)['anniversaries']),$request,$save,$n);
    transaction(function(&$s)use($n){$s['lastTick']=$n;});
}
