<?php
declare(strict_types=1);
require_once __DIR__.'/features.php';
const DAY = 86400000;
function nowms(): int { return (int)floor(microtime(true)*1000); }
function norm($s){return trim(preg_replace('/[\s\x00-\x1f\x7f]+/u',' ',$s));}
function label($t){return chr(96).str_replace(chr(96),"'",$t['name']).chr(96);}
function when($ms){return '<t:'.intdiv($ms,1000).':f>';}
function amount($t,$now){return max(0,(($t['pausedAt']??$now)-$t['target'])*($t['down']?-1:1));}
function active($t,$now){return $t && empty($t['removed']) && !isset($t['ended']) && (!$t['down']||amount($t,$now)>0);}
function duration($ms,$down=false){
    $s=(int)($down?ceil($ms/1000):floor($ms/1000));
    return sprintf('%dd %dh %dm %ds',intdiv($s,86400),intdiv($s,3600)%24,intdiv($s,60)%60,$s%60);
}
function recordMs($t){$times=runTimes($t);if(isset($t['manualBest']))$times[]=$t['manualBest'];return $times?max($times):null;}
function score($t,$n){
    $ms=amount($t,$n); $r=recordMs($t);
    if(!$t['down'])$t['announcedMonth']=calendarInfo($t,$n,true)[0];
    $t['beat']=$r!==null && $ms>=$r+1000;
    return $t;
}
function resultLine($r){return when($r['end']).' — '.duration($r['ms']);}
function statusLine($t,$n){
    $name=label($t);
    if(isset($t['ended']))return $name.' stopped '.resultLine($t['history'][0]);
    $ms=amount($t,$n);
    if($t['down']&&!$ms)return $name.' finished '.when($t['target']);
    return $name.' — '.duration($ms,$t['down']).($t['down']?' remaining':' elapsed').(isset($t['pausedAt'])?' ⏸ paused':'');
}
function view($text,$title='⏱️ Timekeeper',$color=0x26cbb6){
    return ['embeds'=>[['title'=>$title,'description'=>$text,'color'=>$color]],'allowed_mentions'=>['parse'=>[]]];
}
function reply($data){return ['type'=>4,'data'=>$data];}
function quiet($s){return reply(['content'=>$s,'flags'=>64,'allowed_mentions'=>['parse'=>[]]]);}
function card($s,$title='⏱️ Timekeeper'){return reply(view($s,$title));}
function configCommands(){
    static $commands;
    return $commands??=array_column(json_decode(file_get_contents(__DIR__.'/commands.json'),true,512,JSON_THROW_ON_ERROR),null,'name');
}
function versionOf($t){return hash('sha256',json_encode($t,JSON_THROW_ON_ERROR));}
function archiveRuns($t,$n){
    $h=$t['history']??[];
    if(active($t,$n)&&!$t['down'])array_unshift($h,['pair'=>timerPair($t),'end'=>$n,'ms'=>amount($t,$n),'started'=>$t['started']??$t['target']]);
    return $h;
}
function listing($rows,$page,$title){
    $pages=ceil(count($rows)/10);
    if(!$pages)return quiet('Nothing to show yet.');
    if($page<1||$page>$pages)return quiet('Choose a page between 1 and '.$pages.'.');
    return card(implode("\n",array_slice($rows,($page-1)*10,10)),$title." · $page/$pages");
}
function respond(&$state,$i,$cfg,$n){
    $data=$i['data'];
    if($i['type']===3){
        $id=explode(':',$data['custom_id'],2)[1]??'';
        $data=$state['pending'][$id]['data']??[];
    }
    $before=$state;
    $out=executeCommand($state,$i,$cfg,$n);
    foreach(['timers','board','preferences'] as $field){
        if(($state[$field]??null)!==($before[$field]??null)){
            $options=array_column($data['options']??[],'value','name');
            $name=$options['name']??'';
            if(isset($options['new_name']))$name.=' → '.$options['new_name'];
            logChange($state,$i['member']['user']['id'],$data['name'],$name,$n);
            break;
        }
    }
    return $out;
}
function executeCommand(&$state,$i,$cfg,$n){
    $type=$i['type']; $auto=$type===4;
    $empty=['type'=>8,'data'=>['choices'=>[]]];
    if(($i['guild_id']??'')!==$cfg['server']||($i['channel_id']??'')!==$cfg['channel'])
        return $auto?$empty:quiet('Use this command in the designated channel.');
    $user=$i['member']['user']['id']??'';
    $manager=((int)($i['member']['permissions']??0)&40)!==0;
    $data=$i['data']; $confirmed=false;
    $timers=&$state['timers'];
    foreach($state['pending']??[] as $id=>$p)if($p['until']<$n)unset($state['pending'][$id]);
    if(in_array($type,[3,5],true)&&str_starts_with($data['custom_id']??'','board:'))return boardAction($state,$i,$cfg,$n);
    if($type===5)return quiet('Unknown form.');
    if($type===3){
        [$action,$id]=array_pad(explode(':',$data['custom_id'],2),2,'');
        $p=$state['pending'][$id]??null;
        if(isset($p['boardDelta'])&&$p['user']===$user){
            unset($state['pending'][$id]);
            return applyBoardDelta($state,$p,$user,$n,$action);
        }
        if(!$p||$p['user']!==$user||(!$manager&&!in_array($p['data']['name'],MESSAGE_COMMANDS,true)))return quiet('Expired or unavailable. Run the command again.');
        unset($state['pending'][$id]);
        if($action!=='yes')return quiet('Canceled. Nothing changed.');
        if(versionOf($p['data']['name']==='streakrestore'?$timers:($timers[$p['key']]??null))!==$p['version'])return quiet('Timer changed. Try again.');
        $confirmed=true; $data=$p['data'];
    }
    $cmd=$data['name']??''; $commands=configCommands();
    if(!isset($commands[$cmd])||(!$manager&&isset($commands[$cmd]['default_member_permissions'])))
        return $auto?$empty:quiet('You need Manage Server for this command.');
    $o=array_column($data['options']??[],'value','name');
    $name=norm($o['name']??''); $key=mb_strtolower($name);
    $t=$timers[$key]??null; $h=$t['history']??[];
    // Reuse the public command for identical options, autocomplete and output.
    $privateReports=['streakp'=>'streak','streaksp'=>'streaks','streakstatsp'=>'streakstats','streakrecordp'=>'streakrecord',
        'streakhistoryp'=>'streakhistory','streakcomparep'=>'streakcompare'];
    if(isset($privateReports[$cmd])){
        $i['data']['name']=$privateReports[$cmd];
        $response=executeCommand($state,$i,$cfg,$n);
        if(!$auto)$response['data']['flags']=64;
        return $response;
    }
    if($auto){
        if($cmd==='streakrestore'){
            foreach(backupsList() as $file=>$ts){
                $title=backupLabel($file,$ts);
                if(!str_contains(strtolower($title.' '.$file),strtolower($o['backup']??'')))continue;
                $empty['data']['choices'][]=['name'=>$title,'value'=>$file];
                if(count($empty['data']['choices'])===25)break;
            }
            return $empty;
        }
        foreach($timers as $k=>$v){
            if(!str_contains((string)$k,$key))continue;
            $ok=match($cmd){
                'setstreak','streakbest','streaklegacy','streakcabinet','streaktop','streakdays','streakyear','streakstats','streakrecord','renamestreak'=>true,
                'streakhistory','deletehistory','streaknotes','streakcompare','exportstreaks'=>!empty($v['history']),
                'undostop'=>isset($v['ended']),
                'pausestreak'=>active($v,$n)&&!isset($v['pausedAt']),
                'resumestreak'=>active($v,$n)&&isset($v['pausedAt']),
                'addtime','subtracttime','editstreak'=>active($v,$n),
                'stopstreak','streakcalendar'=>active($v,$n)&&!$v['down'],
                default=>empty($v['removed'])
            };
            if($ok)$empty['data']['choices'][]=['name'=>$v['name'],'value'=>$v['name']];
            if(count($empty['data']['choices'])>=25)break;
        }
        return $empty;
    }
    if($cmd==='streakhelp')return helpGuide($commands);
    if($cmd==='streakhealth')return healthReport($state,$n);
    if($cmd==='exportstreaks')return historyExport($timers,$key);
    if($cmd==='streaklog'){
        $lines=[];
        foreach(array_reverse($state['activity']??[]) as $a)$lines[]=when($a['at']).' · <@'.$a['user'].'> · /'.$a['cmd'].' '.safeText($a['name']);
        $out=listing($lines,$o['page']??1,'Recent changes');$out['data']['flags']=64;return $out;
    }
    if($cmd==='streaksettings'){
        $prefs=preferences($state);
        foreach($prefs as $k=>$v)if(isset($o[$k]))$prefs[$k]=(bool)$o[$k];
        if($o)$state['preferences']=$prefs;
        $lines=['Monthly anniversaries follow the original start time. Notifications are scheduled for 2 PM Eastern.'];
        foreach($prefs as $k=>$v)$lines[]=ucfirst($k).' · '.($v?'On':'Off');
        return quiet(implode("\n",$lines));
    }
    if($cmd==='dashboard'){
        unset($state['board']['missing']);
        $state['board']['enabled']=($o['action']??'show')!=='off';
        return quiet('Dashboard change scheduled for the next minute.');
    }
    if($cmd==='streaks'){
        $rows=[];
        foreach($timers as $v)if(active($v,$n))$rows[]=statusLine($v,$n);
        return listing($rows,$o['page']??1,'Active timers');
    }

    $ask=function($text)use(&$state,$user,$key,$data,$t,$n){
        $id=bin2hex(random_bytes(12));
        $state['pending'][$id]=['key'=>$key,'user'=>$user,'until'=>$n+60000,'data'=>$data,'version'=>versionOf($data['name']==='streakrestore'?$state['timers']:$t)];
        $out=quiet($text."\nConfirm within 60 seconds.");
        $out['data']['components']=[['type'=>1,'components'=>[
            ['type'=>2,'style'=>4,'label'=>'Confirm','custom_id'=>'yes:'.$id],
            ['type'=>2,'style'=>2,'label'=>'Cancel','custom_id'=>'no:'.$id]]]];
        return $out;
    };
    if($cmd==='streakrestore')return restoreTimerData($state,$o['backup']??null,$confirmed,$ask,$n);
    if($name==='')return quiet('Enter a timer name.');
    if(!$t&&$cmd!=='setstreak')return quiet('Unknown timer. Try /streaks.');
    if(in_array($cmd,EXTRA_REPORTS,true))return historyReport($t,$cmd,$o['year']??null,$n);
    if($cmd==='envelope')return envelopeCommand($timers[$key],$o,$user,$n,$confirmed,$ask);
    if(in_array($cmd,MESSAGE_COMMANDS,true))return keyMessage($timers[$key],$cmd,$o,$user,$n,preferences($state),$confirmed,$ask);
    if($cmd==='streakyear')return yearReview($t,$o['year']??(int)eastern($n)->format('Y'),$n);
    if($cmd==='streakpreview')return themePreview($t,$o,$n,preferences($state)['anniversaries'],$timers);
    if($cmd==='streakcalendar')return calendarCard($t,$n);
    if(in_array($cmd,['streakbest','streaklegacy'],true))return recordCommand($timers[$key],$cmd,$o,$n,$confirmed,$ask);
    if(($o['bar']??'')==='locks'&&!($cmd==='setstreak'?$o['direction']==='down':!empty($t['down'])))return quiet('Locks to key is for countdowns. Try Metallic for a count-up.');
    if($cmd==='streakstyle'){
        styleTimer($timers[$key],$o);
        $v=$timers[$key];
        return quiet('Theme · '.THEMES[baseTheme($v)].' · Seasonal · '.(seasonalEnabled($v)?'On':'Off')
            ."\nShowing now · ".THEMES[displayTheme($v,$n)].' · Bar · '.barMode($v,$n)."\n🔑 ".roleTitle($v,'keyholder')." · ".memberLabel($v['keyholder']??'hidden')
            ."\n🔒 ".roleTitle($v,'wearer')." · ".memberLabel($v['wearer']??'hidden'));
    }
    if($cmd==='streakcompare')return compareRuns($t,$o['run']??null,$n);
    if($cmd==='streaknotes'){
        $idx=($o['run']??1)-1;
        if(!isset($h[$idx]))return quiet('Select a completed run from /streakhistory.');
        $old=$h[$idx]['note']??'';
        if(!isset($o['note']))return quiet($old===''?'No note for this run.':safeText($old));
        $note=norm($o['note']);
        if($note==='')return quiet('Enter a note or type clear.');
        if($old!==''&&!$confirmed)return $ask('Replace the existing note for '.label($t).' run #'.($idx+1).'?');
        if($note==='clear')unset($timers[$key]['history'][$idx]['note']);
        else $timers[$key]['history'][$idx]['note']=$note;
        return quiet($note==='clear'?'Note removed.':'Note saved to manager-only history notes.');
    }
    if($cmd==='streakemoji'){
        $icon=trim($o['emoji']);
        if($icon==='reset')unset($timers[$key]['emoji']);
        elseif(preg_match('/^<a?:[a-zA-Z0-9_]{2,32}:\d{17,20}>$/D',$icon)||
            (preg_match('/^\X$/uD',$icon)&&preg_match('/[\p{So}\x{1F1E6}-\x{1FAFF}\x{20E3}]/u',$icon)))$timers[$key]['emoji']=$icon;
        else return quiet('Choose a single emoji, a Discord custom emoji, or reset.');
        return privateCard(($timers[$key]['emoji']??'Default icon') . ' · '.label($t),'Timer emoji');
    }
    if($cmd==='addtime'||$cmd==='subtracttime'){
        if(!active($t,$n))return quiet('Choose an active timer.');
        $delta=1000*(86400*($o['days']??0)+3600*($o['hours']??0)+60*($o['minutes']??0)+($o['seconds']??0));
        if(!$delta)return quiet('Pick a positive duration.');
        if($cmd==='subtracttime')$delta=-$delta;
        $new=amount($t,$n)+$delta;
        if($new<0||($t['down']&&!$new))return quiet('That would go below zero or end a countdown.');
        if(!$confirmed)return $ask('Adjust '.label($t).' by '.($delta>0?'+':'−').duration(abs($delta)).'?');
        $t['started']??=$t['target'];
        if($t['down']){
            $initial=$t['totalMs']??(int)(($t['target']-$t['started'])/2);
            $t['totalMs']=max($new,$initial+$delta);
        }
        $t['target']+=($t['down']?1:-1)*$delta;
        $timers[$key]=score($t,$n);
        return card(statusLine($t,$n));
    }
    if($cmd==='streakhistory'){
        $rows=[];
        foreach($h as $j=>$row)$rows[]='#'.($j+1).'  '.resultLine($row);
        return listing($rows,$o['page']??1,'🔓 '.$t['name'].' · Release history');
    }
    if($cmd==='renamestreak'){
        $new=norm($o['new_name']); $k=mb_strtolower($new);
        if($new===''||($k!==$key&&isset($timers[$k])))return quiet('Choose an unused name.');
        unset($timers[$key]); $t['name']=$new; $timers[$k]=$t;
        return privateCard('Renamed the timer and its history to '.label($t),'Timer renamed');
    }
    if($cmd==='deletehistory'){
        $idx=$o['run']-1;
        if(!isset($h[$idx]))return quiet('Check /streakhistory for run numbers.');
        if(!$confirmed)return $ask('Remove '.label($t).' run #'.$o['run'].' ending '.resultLine($h[$idx]).'?');
        array_splice($h,$idx,1); $t['history']=$h;
        if(!$idx&&isset($t['ended']))$t=profileFields($t)+['name'=>$name,'removed'=>true,'history'=>$h];
        if(active($t,$n)&&!$t['down'])$t=score($t,$n);
        if(!$h&&!isset($t['legacyDays'])&&!isset($t['manualBest'])&&!empty($t['removed']))unset($timers[$key]);else $timers[$key]=$t;
        return quiet('Removed the selected result.');
    }
    if(in_array($cmd,['streak','streakstats','streakrecord'],true)){
        if($cmd==='streak'&&!empty($t['removed']))return quiet('Timer removed. Try /streakhistory.');
        if($cmd==='streak'&&active($t,$n)){
            $detail=timerDetail($t,$n,preferences($state)['anniversaries'],$timers);
            return reply(view($detail,'⏱️ Timekeeper',timerColor($t,$n)));
        }
        $running=active($t,$n)&&!$t['down'];
        $lines=[empty($t['removed'])?statusLine($t,$n):label($t)];
        if($running)$lines[]='Started '.when($t['started']??$t['target']);
        if(active($t,$n)&&$t['down']&&!isset($t['pausedAt']))$lines[]='Finishes '.when($t['target']);
        $lines=array_merge($lines,statsLines($t,$n,$cmd==='streakstats',$timers));
        return card(implode("\n\n",$lines),match($cmd){'streakstats'=>'📊 Statistics','streakrecord'=>'🏆 Record',default=>'⏱️ Timer'});
    }
    if($cmd==='setstreak'||$cmd==='editstreak'){
        $edit=$cmd==='editstreak';
        if($edit&&(!active($t,$n)||!array_intersect(array_keys($o),['days','hours','minutes','seconds'])))return quiet('Specify a new total for a running or paused timer.');
        $ms=1000*(86400*($o['days']??0)+3600*($o['hours']??0)+60*($o['minutes']??0)+($o['seconds']??0));
        $down=$edit?$t['down']:$o['direction']==='down';
        if($down&&!$ms)return quiet('Set a countdown above zero.');
        if(!$confirmed&&active($t,$n))return $ask(($edit?'Edit ':'Replace ').statusLine($t,$n).' with '.duration($ms).($down?' remaining?':' elapsed?'));
        if(!$edit)$t=profileFields($t)+['name'=>$name,'down'=>$down,'history'=>archiveRuns($t,$n),'started'=>$n-$ms];
        else $t['started']??=$t['target'];
        if(!$edit){
            if(!$down&&($t['bar']??'')==='locks')unset($t['bar']);
            styleTimer($t,$o);
        }
        if($down)$t['totalMs']=$ms;
        $t['target']=($t['pausedAt']??$n)+($down?$ms:-$ms);
        $timers[$key]=score($t,$n);
        $s=($edit?'Updated ':'Started ').statusLine($t,$n);
        if(!$edit&&!empty($t['history']))$s.="\n**Past runs · /streakhistory**\n".implode("\n",array_map('resultLine',array_slice($t['history'],0,10)));
        return card($s);
    }
    if(!empty($t['removed']))return quiet('Timer removed.');
    if($cmd==='deletestreak'){
        if(!$confirmed)return $ask('Remove '.label($t).' and retain saved history?');
        $h=archiveRuns($t,$n);
        unset($t['envelopes'],$t['celebration']);
        if($h||isset($t['legacyDays'])||isset($t['manualBest']))$timers[$key]=profileFields($t)+['name'=>$name,'history'=>$h,'removed'=>true];else unset($timers[$key]);
        return quiet('Timer removed. Saved history retained.');
    }
    if($cmd==='undostop'){
        if(!isset($t['ended']))return quiet('Only a stopped timer can be restored.');
        if(!$confirmed)return $ask('Undo the last stop of '.label($t).'?');
        $row=array_shift($h);
        $prev=$t['previous']??['target'=>$t['ended']-$row['ms']];
        unset($t['celebration']);
        $prev=array_diff_key($prev,profileFields($prev));
        $timers[$key]=profileFields($t)+['name'=>$t['name'],'history'=>$h,'down'=>false]+$prev;
        return card(statusLine($timers[$key],$n));
    }
    if(!active($t,$n))return quiet('This timer has ended.');
    if($cmd==='stopstreak'){
        if($t['down'])return quiet('Use /deletestreak to cancel a countdown.');
        if(!$confirmed)return $ask('Stop and save '.statusLine($t,$n).'?');
        $endMessage=noteLines($t,'finish');
        $h=archiveRuns($t,$n); unset($t['history']);
        $t=profileFields($t)+['name'=>$t['name'],'ended'=>$n,'down'=>false,'previous'=>$t,'history'=>$h];
        if($endMessage!=='')$t['celebration']=view(statusLine($t,$n).$endMessage,'🎉 Run complete',0xE8B95C);
    }elseif($cmd==='pausestreak'&&!isset($t['pausedAt'])){
        $t['pausedAt']=$n;
    }elseif($cmd==='resumestreak'&&isset($t['pausedAt'])){
        $t['started']??=$t['target']; $t['target']+=$n-$t['pausedAt']; unset($t['pausedAt']);
    }else return quiet('Timer already in that state.');
    $timers[$key]=$t;
    return privateCard(statusLine($t,$n),'⏱️ Timekeeper');
}
