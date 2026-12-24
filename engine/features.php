<?php
require_once __DIR__.'/enhancements.php';
// All month boundaries are computed from the first day of the target month.
// Adding a month directly to January 31 would skip February.
function eastern($ms){
    return (new DateTimeImmutable('@'.intdiv($ms,1000)))->modify(($ms%1000).' milliseconds')->setTimezone(new DateTimeZone('America/New_York'));
}
function milestone($start,$months,$notification=false){
    $first=$start->modify('first day of this month')->modify("+$months months");
    $date=$first->setDate((int)$first->format('Y'),(int)$first->format('m'),
        min((int)$start->format('j'),(int)$first->format('t')));
    return $notification?$date->setTime(14,0):$date;
}
function calendarInfo($t,$n,$notification=false){
    $start=eastern($t['started']??$t['target']);
    $now=eastern($t['pausedAt']??$n);
    $m=max(0,12*($now->format('Y')-$start->format('Y'))+$now->format('n')-$start->format('n'));
    if($m&&$now<milestone($start,$m,$notification))$m--;
    $last=$m?milestone($start,$m,$notification):$start;
    $next=milestone($start,$m+1,$notification);
    $pct=max(0,min(99,(int)floor(100*($now->getTimestamp()-$last->getTimestamp())/($next->getTimestamp()-$last->getTimestamp()))));
    return [$m,$last,$next,$pct];
}
// Minimum completed months, badge and Discord embed color.
const STREAK_TIERS=[
    0=>['🌱 First month',0x42C77A],
    1=>['🥉 Bronze',0xCD7F42],
    2=>['🥈 Silver',0xC6CED9],
    3=>['🥇 Gold',0xFFC943],
    4=>['🏆 Platinum',0xA6DFFF],
    6=>['💎 Diamond I',0x00E5FF],
    9=>['💎 Diamond II',0x659DFF],
    12=>['💎 Diamond III',0xB895FF],
];
function tierAt($months){
    $level=0;
    foreach(STREAK_TIERS as $minimum=>$tier){
        if($minimum>$months)break;
        $level=$minimum;
    }
    return $level;
}
function badge($m){
    [$fallback,$title]=explode(' ',STREAK_TIERS[tierAt($m)][0],2);
    return customIcon('medal_'.sprintf('%06x',tierColor($m)),$fallback).' '.$title;
}
function tierColor($m){return STREAK_TIERS[tierAt($m)][1];}
function timerColor($t,$n){
    if(($t['theme']??'')==='burgundy')return 0xA32850;
    return $t['down']?0x7385ff:tierColor(calendarInfo($t,$n)[0]);
}
function upgradeLines($t,$m,$actual,$early){
    $lines=['## '.badge($m-1).'  ➜  '.badge($m)];
    $lines[]=($early?'Coming up today · ':'Happy ').$m.'-month anniversary'.($early?'':'!');
    $lines[]='📅 '.$actual->format('M j, Y').' at '.$actual->format('g:i A').' ET';
    foreach(STREAK_TIERS as $month=>[$nextBadge]){
        if($month<=$m)continue;
        $date=milestone(eastern($t['started']??$t['target']),$month);
        $lines[]="\n🎯 **Next achievement** · ".badge($month).' on '.$date->format('M j, Y');
        return $lines;
    }
    $lines[]="\n💎 **Highest tier** · Every month from here stays Diamond III.";
    return $lines;
}
function monthsText($m){return $m.' month'.($m===1?'':'s');}
function timerDetail($t,$n,$alerts=true){
    $paused=isset($t['pausedAt']); $down=$t['down'];
    $theme=$t['theme']??'metal';
    $icon=themeIcon($t,$n);
    $heading='### '.$icon.'  '.label($t).'  ·  '.($paused?'Paused':($down?'Countdown':'Active'));
    $lines=[$heading,'**'.duration(amount($t,$n),$down).'** '.($down?'remaining':'elapsed')];
    if(isset($t['keyholder']))$lines[]='🔑 Keyholder · '.memberLabel($t['keyholder']);
    if(isset($t['wearer']))$lines[]='🔒 Wearer · '.memberLabel($t['wearer']);
    if($down){
        $lines[]=progressLine($t,$n,countdownPercent($t,$n));
        if(!$paused)$lines[]='Finishes '.when($t['target']);
    }else{
        [$m,$last,$next,$pct]=calendarInfo($t,$n);
        $lines[]='';
        $lines[]='**'.badge($m).'**  ·  '.(in_array($theme,['lock','burgundy'],true)?'Locked since ':'Started ').eastern($t['started']??$t['target'])->format('M j, Y').' ET';
        if(!$paused){
            $lines[]='Next anniversary · **'.monthsText($m+1).'** on **'.$next->format('M j, Y').'** at **'.$next->format('g:i A').' ET**';
            $lines[]=$alerts?'🔔 Anniversary notifications · 2 PM ET on the anniversary date':'🔕 Anniversary notifications off';
            $lines[]='⏳ '.duration((int)$next->format('Uv')-$n,true).' until the milestone';
            $lines[]=progressLine($t,$n,$pct);
        }
        $lines[]='';
        $lines[]=bestLine($t,$n);
        $lines[]='Past runs · '.count(runTimes($t));
        $earned=array_filter(SPECIAL_DAYS,fn($d)=>amount($t,$n)>=$d*DAY);
        if($earned)$lines[]='⭐ '.implode(' · ',$earned).' days';
    }
    return implode("\n",$lines).noteLines($t,'board');
}
function units($s){return intdiv(strlen(mb_convert_encoding($s,'UTF-16LE','UTF-8')),2);}
function privateCard($s,$title){
    $out=card($s,$title); $out['data']['flags']=64; return $out;
}
function helpGuide($commands){
    $groups=[[],[],[]];
    $public=['streak','streaks','streakstats','streakrecord','streakhistory','streakcompare','setstreak'];
    foreach($commands as $c){
        $name=$c['name'];
        $holder=in_array($name,MESSAGE_COMMANDS,true);
        $group=$holder?2:(int)isset($c['default_member_permissions']);
        $icon=$holder?'🔑':(in_array($name,$public,true)?'👥':'🔒');
        $desc=preg_replace('/^(Public|Private|Keyholder) · /u','',$c['description']);
        $groups[$group][]=$icon.' /'.$name.' — '.$desc;
    }
    $s="👥 Public reply · 🔒 Private reply · 🔑 Keyholder only (private)\nChanges to the dashboard and scheduled announcements remain visible in the channel.\n\n**Everyone**\n".implode("\n",$groups[0])."\n\n**Manage Server**\n".implode("\n",$groups[1])."\n\n**Assigned keyholder**\n".implode("\n",$groups[2]);
    $s.="\n\n**Calendar milestones**\nAnniversaries follow the original start date and time in Eastern time. Notifications go out at 2 PM Eastern on that date. Short months use their last day. Bronze at 1 month, Silver at 2, Gold at 3, Platinum at 4–5 months and Diamond I, II and III at 6, 9 and 12 months. Special awards at 100, 365 and 1,000 elapsed days.\n\n**Personalize**\n/setstreak or /streakstyle · Classic, Metallic, Midnight, Lock & Key or Burgundy & Gold. Locks to key is for countdowns. Count-ups fill each month. Set keyholder and wearer separately with @mentions or names. Both appear on the dashboard without pings. Enter clear to hide either one.\n\n**Records**\n/streakbest adds a previous best without adding a run. Auto uses completed runs. /streaklegacy previews imported runs. Record alerts follow /streaksettings.";
    $s.="\n\n**Keyholder messages**\nUse a Discord @mention for the keyholder. Only that person can write or review messages. Omit message to read one, or enter clear to remove it. Choose a month number or 100, 365 or 1,000 days for a 2 PM ET announcement. Messages apply to the current run.";
    return privateCard($s,'📖 Timekeeper · '.count($commands).' commands');
}
function backupsList(){
    $out=[];
    foreach(glob(__DIR__.'/backups/*.json')?:[] as $file){
        if(!preg_match('/^(daily-\d{4}-\d{2}-\d{2}|change-\d{13}-[a-f0-9]+)\.json$/D',basename($file)))continue;
        $out[basename($file)]=filemtime($file);
    }
    arsort($out);return $out;
}
function backupLabel($file,$ts){return (str_starts_with($file,'daily-')?'Daily':'Before change').' · '.eastern(1000*$ts)->format('M j, Y g:i:s A T');}
function preferences($s){return ($s['preferences']??[])+['anniversaries'=>true,'records'=>true,'compact'=>false];}
function healthReport($s,$n){
    $last=$s['lastTick']??0; $files=backupsList();
    $b=$s['board'];
    $status=!$last?'Waiting for first run':($n-$last>180000?'⚠️ Over three minutes behind':'✅ On schedule');
    $lastBackup=$files?max($files)*1000:0;
    $board=!empty($b['missing'])?'Missing · use /dashboard':($b['enabled']?'Enabled':'Off');
    $report=$status."\nLast successful minute job · ".($last?when($last):'—')."\nDashboard · ".$board;
    $report.="\nLocal snapshots · ".count($files)."\nLatest backup · ".($lastBackup?when($lastBackup):'None');
    if($n-$lastBackup>DAY+3600000)$report.="\n⚠️ Check daily backups.";
    if(is_file(__DIR__.'/profile-status.json'))$report.="\nDiscord profile · ".decodeFile(__DIR__.'/profile-status.json')['result'];
    return privateCard($report,'🩺 Streak health');
}
// Let Discord render a single member reference. Free-form labels stay literal.
function memberLabel($value){
    if(preg_match('/^<@!?([0-9]{17,20})>$/D',$value,$match))return '<@'.$match[1].'>';
    if(preg_match('/^[0-9]{17,20}$/D',$value))return '<@'.$value.'>';
    return safeText($value);
}
function safeText($s){return chr(96).str_replace(chr(96),"'",$s).chr(96);}
function csvText($s){return preg_match('/^[\s\p{C}]*[=+@-]/u',$s)?"'".$s:$s;}
function historyExport($timers,$key){
    $fp=fopen('php://temp','w+');
    fwrite($fp,"\xEF\xBB\xBF");
    fputcsv($fp,['Streak','Run','Ended (Eastern)','Seconds','Duration','Note'],',','"','');
    $count=0;
    foreach($timers as $k=>$v){
        if($key!==''&&(string)$k!==$key)continue;
        foreach($v['history']??[] as $j=>$r){
            fputcsv($fp,[csvText($v['name']),$j+1,eastern($r['end'])->format('Y-m-d H:i:s T'),intdiv($r['ms'],1000),duration($r['ms']),csvText($r['note']??'')],',','"','');
            $count++;
        }
    }
    if(!$count)return quiet('No completed runs to export.');
    if(ftell($fp)>8000000)return quiet('Select a single streak to reduce the export size.');
    rewind($fp);
    $out=quiet("$count completed runs · Eastern time");
    $out['csv']=stream_get_contents($fp);fclose($fp);
    return $out;
}
function compareRuns($t,$run,$n){
    $rows=$t['history']??[]; $live=active($t,$n)&&!$t['down'];
    if(!$rows||(!$live&&count($rows)<2))return quiet('Save a previous count-up to compare against.');
    $ms=$live?amount($t,$n):$rows[0]['ms'];
    $lines=[label($t).' · '.($live?'Current':'Last completed').' **'.duration($ms).'**'];
    $ids=$run!==null?[$run-1]:array_slice(array_keys($rows),$live?0:1,5);
    foreach($ids as $j){
        if(!isset($rows[$j])||(!$live&&$j===0))return quiet('Choose a different past run from /streakhistory.');
        $r=$rows[$j];$delta=intdiv($ms,1000)-intdiv($r['ms'],1000);
        $lines[]='#'.($j+1).' · '.resultLine($r)."\n".($delta===0?'Tied':duration(abs($delta)*1000).($delta>0?' longer':' shorter'));
    }
    return card(implode("\n\n",$lines),'📊 Run comparison');
}
function logChange(&$s,$user,$cmd,$name,$n){
    $s['activity'][]=['user'=>$user,'cmd'=>$cmd,'name'=>$name,'at'=>$n];
    $s['activity']=array_slice($s['activity'],-200);
}
function restoreTimerData(&$state,$file,$confirmed,$ask,$n){
    $files=backupsList();
    if(!$file){
        $labels=[];
        foreach(array_slice($files,0,10,true) as $f=>$ts)$labels[]=backupLabel($f,$ts);
        return quiet($labels?"Select a backup using the backup option.\n".implode("\n",$labels):'No backups available.');
    }
    if(!isset($files[$file]))return quiet('Choose a current backup from the suggestions.');
    $saved=decodeFile(__DIR__.'/backups/'.$file);
    if(!is_array($saved['timers']??null))return quiet('This backup cannot be read.');
    if(!$confirmed)return $ask('Replace ALL timers and history with '.count($saved['timers']).' timers from '.backupLabel($file,$files[$file]).'? The current dashboard and settings stay in place.');
    $state['timers']=$saved['timers'];
    $state['pending']=[];
    return quiet('Restored timers and history. Check /streaks.');
}
