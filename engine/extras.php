<?php
const EXTRA_REPORTS=['streakcabinet','streaktop','streakdays'];
const HOLIDAYS=[
    'valentine'=>['💝 Valentine’s Day',0xD64376],
    'christmas'=>['🎄 Christmas',0x238457],
    'newyear'=>['🥂 New Year',0xDCAA48]
];
function baseTheme($t){
    $theme=$t['theme']??'metal';
    return $theme==='seasonal'?'metal':$theme;
}
function seasonalEnabled($t){
    return $t['seasonal']??(($t['theme']??'')==='seasonal');
}
function displayTheme($t,$n){
    $theme=baseTheme($t);
    if(!seasonalEnabled($t))return $theme;
    return match(eastern($n)->format('m-d')){
        '02-14'=>'valentine','12-24','12-25'=>'christmas','12-31','01-01'=>'newyear',default=>$theme
    };
}
function roleTitle($t,$role){
    return isset($t[$role.'_title'])?messageBody($t[$role.'_title']):ucfirst($role);
}
function anniversaryBanner($t,$n){
    if($t['down']||isset($t['pausedAt']))return '';
    $now=eastern($n);$start=eastern($t['started']??$t['target']);
    $m=12*($now->format('Y')-$start->format('Y'))+$now->format('n')-$start->format('n');
    if($m<1)return '';
    $date=milestone($start,$m);
    if($date->format('Y-m-d')!==$now->format('Y-m-d'))return '';
    return '🎉 **'.monthsText($m).' today** · '.($now<$date?'Coming up at ':'Reached at ').$date->format('g:i A').' ET';
}
function runsForDisplay($t,$n){
    $runs=[];
    foreach($t['history']??[] as $r){
        $runs[]=['ms'=>$r['ms'],'start'=>$r['started']??($r['end']-$r['ms']),'end'=>$r['end'],'status'=>'Completed'];
    }
    if(active($t,$n)&&!$t['down'])$runs[]=['ms'=>amount($t,$n),'start'=>$t['started']??$t['target'],
        'end'=>$t['pausedAt']??$n,'status'=>isset($t['pausedAt'])?'Paused':'Current'];
    foreach($t['legacyDays']??[] as $i=>$d){
        $date=$t['legacyDates'][$i]??null;
        $start=$date?(new DateTimeImmutable($date['start'],new DateTimeZone('America/New_York'))):null;
        $runs[]=['ms'=>$d*DAY,'start'=>$start?(int)$start->format('Uv'):null,
            'end'=>$start?(int)$start->modify("+$d days")->format('Uv'):null,'status'=>'Imported'];
    }
    return $runs;
}
function lifetimeMs($t,$n){
    return array_sum(runTimes($t))+(active($t,$n)&&!$t['down']?amount($t,$n):0);
}
function lifetimeLevel($days){
    return $days>=500?intdiv($days,500)*500:($days>=365?365:($days>=100?100:0));
}
function nextLifetime($level){
    return match($level){0=>100,100=>365,365=>500,default=>$level+500};
}
function historyReport($t,$cmd,$year,$n){
    $runs=runsForDisplay($t,$n);
    $lines=[label($t)];
    if($cmd==='streakdays'){
        $current=(int)eastern($n)->format('Y');
        if($year===null&&active($t,$n)&&!$t['down']&&
            (int)eastern($t['started']??$t['target'])->format('Y')<$current)
            return runCalendar($t,$runs,$n,0);
        return dayGrid($t,$runs,$year??$current,$n);
    }
    if($cmd==='streaktop'){
        usort($runs,fn($a,$b)=>$b['ms']<=>$a['ms']);
        foreach(array_slice($runs,0,5) as $k=>$r){
            $when='No dates saved';
            if($r['start']!==null)$when=eastern($r['start'])->format('M j, Y').' – '.eastern($r['end']-($r['status']==='Imported'?1:0))->format('M j, Y');
            $lines[]='**'.($k+1).'. '.duration($r['ms']).'** · '.$r['status']."\n".$when;
        }
        if(!$runs)$lines[]='No count-up runs yet.';
        return privateCard(implode("\n\n",$lines),'🏆 Longest runs · Top five');
    }
    $days=intdiv(lifetimeMs($t,$n),DAY);
    $level=lifetimeLevel($days);
    $lines[]='**Lifetime** · '.number_format($days).' full days across '.count($runs).' runs';
    $lines[]='Last milestone · '.($level?number_format($level).' days':'—').'   ·   Next · '.number_format(nextLifetime($level)).' days';
    $lines[]="\n**Times earned across all runs**";
    foreach(STREAK_TIERS as $m=>$_){
        if(!$m)continue;
        $count=0;
        foreach($runs as $r)if($r['start']!==null&&milestone(eastern($r['start']),$m)<=eastern($r['end']))$count++;
        $lines[]=badge($m).' · **'.$count.'**';
    }
    foreach(SPECIAL_DAYS as $d)$lines[]='⭐ '.number_format($d).' days · **'.count(array_filter($runs,fn($r)=>$r['ms']>=$d*DAY)).'**';
    $lines[]="\n*Each run earns each tier once. Undated runs only count toward day totals and day awards.*";
    return privateCard(implode("\n",$lines),'🏅 Achievement cabinet');
}
function runCalendar($t,$runs,$n,$page){
    $origin=eastern($t['started']??$t['target'])->modify('first day of this month')->setTime(0,0);
    $today=eastern($n);
    $months=12*((int)$today->format('Y')-(int)$origin->format('Y'))+(int)$today->format('n')-(int)$origin->format('n');
    $last=intdiv($months,3);
    if($page<0||$page>$last)return quiet('Reopen the calendar.');
    $start=$origin->modify('+'.(3*$page).' months');
    $out=dayGrid($t,$runs,(int)$start->format('Y'),$n,intdiv((int)$start->format('n')-1,3),$start);
    $hash=boardKey($t['name'],$t);
    $buttons=[];
    // At most five buttons, including shortcuts to the start and current month.
    $pages=$last<5?range(0,$last):array_unique([0,max(0,$page-1),$page,min($last,$page+1),$last]);
    foreach($pages as $p){
        $from=$origin->modify('+'.(3*$p).' months');
        $to=$from->modify('+2 months');
        $title=$from->format($from->format('Y')===$to->format('Y')?'M':'M Y').'–'.$to->format('M Y');
        $buttons[]=['type'=>2,'style'=>$p===$page?1:2,'label'=>$title,'disabled'=>$p===$page,
            'custom_id'=>"board:runmonths:$hash:$p"];
    }
    $out['data']['components']=[['type'=>1,'components'=>$buttons]];
    return $out;
}
function dayGrid($t,$runs,$year,$n,$quarter=null,$window=null){
    $today=eastern($n);
    if($year>(int)$today->format('Y'))return quiet('Choose this year or an earlier year.');
    $jan=$today->setDate($year,1,1)->setTime(0,0);
    $quarter??=$year==(int)$today->format('Y')?intdiv((int)$today->format('n')-1,3):0;
    $pageStart=$window??$jan->modify('+'.(3*$quarter).' months');
    $limit=$window?$window->modify('+3 months'):$jan->modify('+1 year');
    $marked=[];$transitions=[];$first=null;$last=null;
    foreach($runs as $r){
        if($r['start']===null||!$r['ms'])continue;
        $transitions[eastern($r['start'])->format('Y-m-d')]=true;
        // Imported dates end on the last whole day, before the exclusive midnight boundary.
        if($r['status']==='Imported'||$r['status']==='Completed'){
            $finish=$r['end']-($r['status']==='Imported'?1:0);
            $transitions[eastern($finish)->format('Y-m-d')]=true;
        }
        $a=eastern($r['status']==='Imported'?$r['start']:$r['end']-$r['ms'])->setTime(0,0);
        $b=eastern($r['end']-1)->setTime(0,0);
        $first=$first?min($first,$a):$a;$last=$last?max($last,$b):$b;
        for($day=max($window??$jan,$a);$day<=$b&&$day<$limit&&$day<=$today;$day=$day->modify('+1 day'))$marked[$day->format('Y-m-d')]=true;
    }
    $text=label($t).' · '.count($marked)." days with locked time".($window?" on this page":"")."\n";
    $text.="🟩 Locked   ⬛ Unlocked (inferred)   ⬜ Unknown / Future\n🟨 Transition day (start or end)   🟦 Today\n";
    $summary=$text;$months=[];
    for($m=0;$m<3;$m++){
        $start=$pageStart->modify("+$m months");
        $text.="\n**".$start->format($window?'F Y':'F')."**\n```\n  Su  Mo  Tu  We  Th  Fr  Sa\n";
        $offset=(int)$start->format('w');
        $months[$start->format('F')]=['offset'=>$offset,'days'=>[]];
        if($window)$months[$start->format('F')]['year']=$start->format('Y');
        $text.=str_repeat('    ',$offset);
        for($d=1;$d<=(int)$start->format('t');$d++){
            $date=$start->setDate((int)$start->format('Y'),(int)$start->format('n'),$d);
            if($d>1&&($offset+$d-1)%7===0)$text.="\n";
            $marker=isset($marked[$date->format('Y-m-d')])?'🟩':($first&&$date>=$first&&$date<=$last&&$date<=$today?'⬛':'⬜');
            $key=$date->format('Y-m-d');
            if($date<=$today&&isset($transitions[$key]))$marker='🟨';
            if($key===$today->format('Y-m-d')){
                $todayStatus=match($marker){'🟨'=>'Transition day','🟩'=>'Locked','⬛'=>'Unlocked (inferred)',default=>'Unknown'};
                $marker='🟦';
            }
            $months[$start->format('F')]['days'][$d]=$marker;
            $text.=$marker.$date->format('d');
        }
        $text.="\n```\n";
    }
    $todayLine=isset($todayStatus)?"🟦 Today · ".$today->format('M j')." · ".$todayStatus."\n":'';
    $text.=$todayLine;
    $heading=$window?$pageStart->format('M Y').' – '.$pageStart->modify('+2 months')->format('M Y').' · Current run':"$year · Annual calendar";
    $out=privateCard($text."\n*Eastern dates. Imported runs mark the first and last locked days in yellow. Pauses and edits can shift dates.*","📅 $heading");
    // Older storage handlers continue to receive the plain text response.
    if(function_exists('calendarUpload')&&is_file(__DIR__.'/calendar.php')){
        $out['calendar']=['months'=>$months,'theme'=>displayTheme($t,$n),'quarter'=>$quarter,'year'=>$year,'startMonth'=>$window?->format('Y-m'),
            'summary'=>$summary.$todayLine.'*Eastern dates · Yellow marks the first and last locked days of imported runs. Pauses and edits can shift dates.*'];
    }
    $buttons=[];
    if($window)return $out;
    $hash=substr(versionOf($t['name']),0,24);
    foreach(['Jan–Mar','Apr–Jun','Jul–Sep','Oct–Dec'] as $q=>$title)
        $buttons[]=['type'=>2,'style'=>$q===$quarter?1:2,'label'=>$title,'disabled'=>$q===$quarter,
            'custom_id'=>"board:quarter:$hash:$year:$q"];
    $out['data']['components']=[['type'=>1,'components'=>$buttons]];
    return $out;
}
function dashboardButtons($timers,$n){
    $row=[];
    foreach(['stats'=>'Statistics','cabinet'=>'Achievements','days'=>'Calendar','top'=>'Top five','help'=>'Help'] as $action=>$label)
        $row[]=['type'=>2,'style'=>2,'label'=>$label,'custom_id'=>'board:'.$action];
    $rows=[['type'=>1,'components'=>$row]];
    foreach($timers as $t)if(active($t,$n)&&$t['down']){
        $rows[]=['type'=>1,'components'=>[
            ['type'=>2,'style'=>3,'label'=>'− Time · Reward','custom_id'=>'board:less'],
            ['type'=>2,'style'=>4,'label'=>'+ Time · Punishment','custom_id'=>'board:more']
        ]];
        break;
    }
    return $rows;
}
function boardKey($key,$t){
    return substr(versionOf([(string)$key,$t['name'],$t['started']??$t['target']]),0,24);
}
function boardAction(&$s,$i,$cfg,$n){
    $data=$i['data'];$user=$i['member']['user']['id']??'';
    $parts=explode(':',$data['custom_id']);
    $action=$parts[1]??'';
    if($action==='runmonths'){
        if($i['type']!==3||!(($i['message']['flags']??0)&64)||count($parts)!==4||
            !preg_match('/^[0-9]{1,5}$/D',$parts[3]))return quiet('Reopen the calendar.');
        foreach($s['timers'] as $timer){
            if(!active($timer,$n)||$timer['down']||boardKey($timer['name'],$timer)!==$parts[2])continue;
            $out=runCalendar($timer,runsForDisplay($timer,$n),$n,(int)$parts[3]);
            if(!isset($out['data']['embeds']))return $out;
            unset($out['data']['flags']);
            $out['type']=7;
            return $out;
        }
        return quiet('Timer changed. Reopen the calendar.');
    }
    if($action==='quarter'){
        // Only edit the private calendar, never the public dashboard.
        if($i['type']!==3||!(($i['message']['flags']??0)&64)||count($parts)!==5||
            !preg_match('/^[0-3]$/D',$parts[4])||!preg_match('/^[0-9]{4}$/D',$parts[3])||
            (int)$parts[3]<1900||(int)$parts[3]>(int)eastern($n)->format('Y'))return quiet('Reopen the calendar.');
        foreach($s['timers'] as $timer){
            if(substr(versionOf($timer['name']),0,24)!==$parts[2])continue;
            $out=dayGrid($timer,runsForDisplay($timer,$n),(int)$parts[3],$n,(int)$parts[4]);
            unset($out['data']['flags']);
            $out['type']=7;
            return $out;
        }
        return quiet('Timer unavailable. Reopen the calendar.');
    }
    if($action==='help')return helpGuide(configCommands());
    $adjust=in_array($action,['more','less'],true);
    $reports=['stats'=>'streakstatsp','cabinet'=>'streakcabinet','days'=>'streakdays','top'=>'streaktop'];
    if(!$adjust&&!isset($reports[$action]))return quiet('Unknown dashboard action.');
    $choices=[];
    foreach($s['timers'] as $k=>$v){
        if(!active($v,$n)||($adjust&&(!$v['down']||holderId($v)!==$user)))continue;
        $choices[boardKey($k,$v)]=$k;
    }
    if(!$choices)return quiet($adjust?'Only the assigned keyholder can change a countdown here. Use a Discord @mention to assign one.':'No active timer.');
    $id=$data['values'][0]??($parts[2]??null);
    if(!$id&&count($choices)>1){
        $options=[];
        foreach(array_slice($choices,0,25,true) as $hash=>$key)$options[]=['label'=>$s['timers'][$key]['name'],'value'=>$hash];
        $out=quiet('Select a timer for this action.');
        $out['data']['components']=[['type'=>1,'components'=>[['type'=>3,'custom_id'=>'board:'.$action,'options'=>$options]]]];
        return $out;
    }
    $id??=array_key_first($choices);
    if(!isset($choices[$id]))return quiet('Timer changed or unavailable. Use the dashboard again.');
    $key=$choices[$id];$t=$s['timers'][$key];
    if(!$adjust){
        $i['type']=2;$i['data']=['name'=>$reports[$action],'options'=>[['name'=>'name','value'=>$t['name']]]];
        return executeCommand($s,$i,$cfg,$n);
    }
    if(isset($t['pausedAt']))return quiet('Resume this countdown before changing its finish time.');
    $ref='board:'.$action.':'.$id.':'.substr(versionOf($t),0,20);
    if($i['type']===3){
        $fields=[];
        foreach(['days'=>5,'hours'=>2,'minutes'=>2] as $field=>$length)$fields[]=['type'=>18,'label'=>ucfirst($field),
            'component'=>['type'=>4,'style'=>1,'custom_id'=>$field,'required'=>false,'placeholder'=>'0','max_length'=>$length]];
        return ['type'=>9,'data'=>['custom_id'=>$ref,'title'=>($action==='less'?'Reward · ':'Add time · ').mb_substr($t['name'],0,14),'components'=>$fields]];
    }
    if($ref!==$data['custom_id'])return quiet('The countdown changed. Please try again.');
    $units=['days'=>0,'hours'=>0,'minutes'=>0];
    foreach($data['components']??[] as $field){
        $input=$field['component']??[];$value=trim($input['value']??'');$unit=$input['custom_id']??'';
        if($value==='')continue;
        if(!isset($units[$unit])||!preg_match('/^\d{1,5}$/D',$value))return quiet('Use whole numbers only.');
        $units[$unit]=(int)$value;
    }
    $delta=DAY*$units['days']+3600000*$units['hours']+60000*$units['minutes'];
    if(!$delta||$units['days']>36500||$units['hours']>23||$units['minutes']>59)return quiet('Enter 1 minute or more. Use hours 0–23 and minutes 0–59.');
    if($action==='less')$delta=-$delta;
    if(amount($t,$n)+$delta<=0)return quiet('This would end the timer. Use a smaller adjustment.');
    $nonce=bin2hex(random_bytes(12));
    $s['pending'][$nonce]=['user'=>$user,'until'=>$n+60000,'key'=>$key,'version'=>versionOf($t),
        'data'=>['name'=>$delta<0?'subtracttime':'addtime','options'=>[['name'=>'name','value'=>$t['name']]]],'boardDelta'=>$delta];
    $out=quiet(label($t).' · '.($delta<0?'Reward −':'Punishment +').duration(abs($delta))."\nCurrent finish · ".when($t['target'])."\nNew finish · ".when($t['target']+$delta)."\nConfirm within 60 seconds.");
    $out['data']['components']=[['type'=>1,'components'=>[
        ['type'=>2,'style'=>1,'label'=>'Confirm','custom_id'=>'yes:'.$nonce],['type'=>2,'style'=>2,'label'=>'Cancel','custom_id'=>'no:'.$nonce]
    ]]];
    return $out;
}
function applyBoardDelta(&$s,$p,$user,$n,$action){
    $key=$p['key'];$t=$s['timers'][$key]??null;
    if(!$t||!active($t,$n)||!$t['down']||holderId($t)!==$user||isset($t['pausedAt'])||$p['version']!==versionOf($t))return quiet('Countdown changed or unavailable.');
    if($action!=='yes')return quiet('Canceled. Nothing changed.');
    $delta=$p['boardDelta'];$left=amount($t,$n)+$delta;
    if($left<=0)return quiet('This change would now end the countdown.');
    $initial=$t['totalMs']??(int)(($t['target']-($t['started']??$t['target']))/2);
    $t['totalMs']=max($left,$initial+$delta);
    $t['target']+=$delta;$s['timers'][$key]=$t;
    return quiet(label($t).' · New finish '.when($t['target']));
}

function envelopeCommand(&$t,$o,$user,$n,$confirmed,$ask){
    if(!empty($t['removed'])||holderId($t)!==$user)return quiet('Only the assigned keyholder can manage envelopes.');
    $date=$o['date']??'';
    if(!$date){
        $dates=array_keys($t['envelopes']??[]);sort($dates);
        return quiet($dates?'Scheduled for 2 PM Eastern · '.implode(', ',$dates):'No sealed envelopes. Use YYYY-MM-DD to choose a date.');
    }
    if(!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D',$date,$p)||!checkdate((int)$p[2],(int)$p[3],(int)$p[1]))return quiet('Enter a valid date as YYYY-MM-DD.');
    $at=new DateTimeImmutable($date.' 14:00',new DateTimeZone('America/New_York'));
    $old=$t['envelopes'][$date]??null;
    if(!isset($o['message']))return quiet($old?messageBody($old['text']):'No message for this date.');
    $text=norm($o['message']);$clear=strtolower($text)==='clear';
    if($clear&&!$old)return quiet('No message to remove.');
    if(!$clear&&!active($t,$n))return quiet('Start a timer to schedule new envelopes.');
    if(!$clear&&($at<=eastern($n)||$text===''||units($text)>240))return quiet('Use a future 2 PM Eastern date and 1–240 characters.');
    if(!$old&&count($t['envelopes']??[])>=30)return quiet('There are already 30 envelopes. Clear one first.');
    if(!$confirmed)return $ask(($clear?'Remove':($old?'Replace':'Schedule')).' the channel message for '.label($t).' on '.$date.' at 2 PM ET?'.($clear?'':"\n".messageBody($text)));
    if($clear)unset($t['envelopes'][$date]);
    else $t['envelopes'][$date]=['author'=>$user,'text'=>$text];
    return quiet($clear?'Envelope removed.':'Sealed for '.$date.' at 2 PM ET.');
}
function scheduledExtras($state,$request,$n){
    $now=eastern($n);$today=$now->format('Y-m-d');
    foreach($state['timers'] as $key=>$t){
        if(!empty($t['removed']))continue;
        $next=$t;$posts=[];
        if(isset($t['celebration'])){
            $posts['end']=$t['celebration'];
            unset($next['celebration']);
        }
        if((int)$now->format('H')>=14&&(int)$now->format('H')<18){
            foreach($t['envelopes']??[] as $date=>$note){
                if($date>$today)continue;
                if(holderId($t)===$note['author'])$posts[$date]=view(label($t)."\n\n> ".messageBody($note['text']),'💌 A sealed envelope from '.roleTitle($t,'keyholder'),0xA32850);
                unset($next['envelopes'][$date]);
            }
        }
        $level=lifetimeLevel(intdiv(lifetimeMs($t,$n),DAY));
        if(!isset($t['lifetimeAward']))$next['lifetimeAward']=$level;
        elseif($level>$t['lifetimeAward']){
            if(!preferences($state)['anniversaries'])$next['lifetimeAward']=$level;
            elseif((int)$now->format('H')>=14&&(int)$now->format('H')<18){
                $posts['life'.$level]=view(label($t).' · **'.number_format($level).' days** across all runs.','🏆 Lifetime milestone',0xFFC943);
                $next['lifetimeAward']=$level;
            }
        }
        if($next===$t)continue;
        foreach($posts as $event=>$body)$request('POST','/messages',$body+['flags'=>4096,'nonce'=>substr(versionOf([$key,$event,$body]),0,24),'enforce_nonce'=>true]);
        transaction(function(&$s)use($key,$t,$next){
            if(($s['timers'][$key]??null)===$t)$s['timers'][$key]=$next;
        });
    }
}
// A tier-colored key and a looping star glint, drawn locally without GD.
function keyImage($hex){
    $pixels='';$base=hexdec($hex);
    for($y=0;$y<128;$y++){
        $pixels.="\0";
        for($x=0;$x<128;$x++){
            $u=($x-$y)/sqrt(2)+64;$v=($x+$y-127)/sqrt(2);
            $r=hypot($u-26,$v);
            $rim=abs($r-22)<8;
            $stem=$u>=43&&$u<133&&abs($v)<8;
            $tooth=$v>=0&&$v<26&&(($u>91&&$u<104)||($u>118&&$u<131));
            if(!$rim&&!$stem&&!$tooth){$pixels.="\0\0\0\0";continue;}
            $light=$rim?1.28-abs($r-22)*.102:1.2-abs($v+2)*.07;
            foreach([16,8,0] as $shift)$pixels.=chr((int)min(255,(($base>>$shift)&255)*max(.58,min(1,$light))+max(0,$light-1)*580));
            $pixels.="\xff";
        }
    }
    return pngData($pixels);
}
function sparkleGif(){
    $gif="GIF89a".pack('vvCCC',128,128,0xF2,0,0).hex2bin('000000ffcc59fff7c7fffefee3982db3531491eafff98fa4');
    $gif.="\x21\xff\x0bNETSCAPE2.0\x03\x01\x00\x00\x00";
    for($frame=0;$frame<8;$frame++){
        $gif.="\x21\xf9\x04\x09".pack('v',10)."\x00\x00\x2c".pack('vvvvC',0,0,128,128,0);
        // Four-bit GIF codes. Reset before the dictionary needs a wider code.
        $bytes='';$codes=[8];
        for($y=0;$y<128;$y++)for($x=0;$x<128;$x++){
            $index=0;
            foreach([[56,68,51,0],[99,24,20,3],[103,98,18,5]] as [$cx,$cy,$radius,$phase]){
                $scale=$radius*(.83+.16*cos(($frame+$phase)*M_PI/4));
                $a=abs($x-$cx)/$scale;$b=abs($y-$cy)/$scale;
                $dist=$a+$b+3.4*$a*$b;
                if($dist<=1)$index=$dist<.32?3:($dist<.58?2:($dist<.88?($phase?6:1):4));
            }
            $codes[]=$index;
            if(count($codes)===6){
                $bytes.=pack('CCC',8+16*$codes[1],$codes[2]+16*$codes[3],$codes[4]+16*$codes[5]);
                $codes=[8];
            }
        }
        $codes[]=9;
        for($j=0;$j<count($codes);$j+=2)$bytes.=chr($codes[$j]+16*($codes[$j+1]??0));
        $gif.="\x03";
        foreach(str_split($bytes,255) as $block)$gif.=chr(strlen($block)).$block;
        $gif.="\0";
    }
    return 'data:image/gif;base64,'.base64_encode($gif.';');
}
function sparkle(){
    return str_replace('<:', '<a:',customIcon('tk_glint','✨'));
}
function iconImage($key){
    if($key==='tk_glint')return sparkleGif();
    if(str_starts_with($key,'key_'))return keyImage(substr($key,4));
    return str_starts_with($key,'tk_')?segmentImage($key):emblemImage($key);
}
