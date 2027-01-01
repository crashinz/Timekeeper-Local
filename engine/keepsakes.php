<?php
require_once __DIR__.'/extras.php';
const THEMES=['valentine'=>'Valentine’s Day','christmas'=>'Christmas','newyear'=>'New Year','classic'=>'Classic','metal'=>'Metallic','dark'=>'Midnight','lock'=>'Lock & Key','burgundy'=>'Burgundy & Gold'];
const MESSAGE_COMMANDS=['keymessage','milestonemessage','envelope','celebration'];

function holderId($t){
    $ref=$t['keyholder']??'';
    if(preg_match('/^<@!?([0-9]{17,20})>$/D',$ref,$m))return $m[1];
    return preg_match('/^[0-9]{17,20}$/D',$ref)?$ref:null;
}
function messageBody($text){
    // Keep free text on one line and prevent it from creating mentions or formatting.
    return str_replace(['@','<','>','*','_','~','|',chr(96)],["@\u{200b}",'‹','›','∗','＿','∼','¦','’'],$text);
}
function noteLines($t,$slot){
    $note=$t['letters'][$slot]??null;
    if(!$note||$note['author']!==holderId($t))return '';
    $title=isset($t['keyholder_title'])?roleTitle($t,'keyholder'):'your keyholder';
    return "\n\n💌 **From ".$title."**\n> ".messageBody($note['text']);
}
function keyMessage(&$t,$cmd,$o,$user,$n,$prefs,$confirmed,$ask){
    if(!active($t,$n))return quiet('Choose an active timer.');
    if(!holderId($t))return quiet('First set the keyholder using a Discord @mention in /streakstyle.');
    if(holderId($t)!==$user)return quiet('Only the assigned keyholder can manage these messages.');
    $slot='board';$where='on the dashboard and /streak after confirmation';
    if($cmd==='celebration'){
        $slot='finish';$where=$t['down']?'when the countdown finishes':'when this count-up is stopped with /stopstreak';
    }
    if($cmd==='milestonemessage'){
        if($t['down'])return quiet('Milestone messages require a count-up.');
        if(isset($o['month'])===isset($o['days']))return quiet('Choose one milestone, either a month number or a special day.');
        if(isset($o['month'])){
            $month=$o['month'];$slot='m'.$month;
            $at=milestone(eastern($t['started']??$t['target']),$month,true);
            $occasion=monthsText($month);
        }else{
            $days=$o['days'];$slot='d'.$days;
            if(!in_array($days,SPECIAL_DAYS,true))return quiet('Select 100, 365 or 1,000 days.');
            $at=eastern($t['target']+$days*DAY)->setTime(14,0);
            $occasion=$days.' days';
        }
        $where='with the '.$occasion.' announcement on '.$at->format('M j, Y').' at 2 PM ET';
    }
    $old=$t['letters'][$slot]['text']??null;
    if(!isset($o['message']))return quiet(($old===null?'No message saved.':messageBody($old))."\nDestination · ".$where.'.');
    $text=norm($o['message']);
    if(strtolower($text)==='clear'){
        if($old===null)return quiet('No message to clear.');
        if(!$confirmed)return $ask('Clear this message for '.label($t).' '.$where.'?');
        unset($t['letters'][$slot]);
        return quiet('Message removed.');
    }
    if($text===''||units($text)>240)return quiet('Use 1–240 characters.');
    if(isset($at)){
        if(!$prefs['anniversaries'])return quiet('Turn on anniversary notices in /streaksettings first.');
        if(isset($t['pausedAt']))return quiet('Resume the timer before scheduling a message.');
        if($at<=eastern($n))return quiet('Choose a milestone whose 2 PM Eastern announcement is still ahead.');
    }
    if(!$confirmed)return $ask(($old?'Replace':'Save').' the message for '.label($t)."? It will appear ".$where.".\n\n".messageBody($text));
    $t['letters'][$slot]=['author'=>$user,'text'=>$text];
    return quiet('Saved for '.label($t).' · '.$where.'.');
}
function themePreview($t,$o,$n,$alerts,$timers=null){
    if(!active($t,$n))return quiet('Pick an active timer.');
    $out=['flags'=>64,'allowed_mentions'=>['parse'=>[]],'embeds'=>[]];
    foreach(THEMES as $key=>$title){
        if(isset($o['theme'])&&$o['theme']!==$key)continue;
        $copy=$t;$copy['seasonal']=false;$copy['theme']=$key;$copy['bar']=$o['bar']??'auto';
        if(!$copy['down']&&$copy['bar']==='locks')return quiet('The locks bar requires a countdown.');
        if(isset($o['theme']))$body=timerDetail($copy,$n,$alerts,$timers);
        else{
            $pct=$t['down']?countdownPercent($t,$n):calendarInfo($t,$n)[3];
            $body=themeIcon($copy,$n).' '.label($copy).' · '.duration(amount($t,$n),$t['down'])."\n".progressLine($copy,$n,$pct);
        }
        $out['embeds'][]=['title'=>$title.' · Preview','description'=>$body,'color'=>timerColor($copy,$n)];
    }
    if(!isset($o['theme'])&&units(implode('',array_column($out['embeds'],'description')))>5500)
        return quiet('Please select one theme to preview this timer.');
    return reply($out);
}
function validLegacyDates($rows){
    if(!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>5000)return false;
    $previous='';
    foreach($rows as $row){
        foreach(['start','last'] as $field){
            $value=$row[$field]??null;
            if(!is_string($value)||!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D',$value,$p)||!checkdate((int)$p[2],(int)$p[3],(int)$p[1]))return false;
        }
        if($row['start']<=$previous||$row['last']<$row['start'])return false;
        $length=(new DateTimeImmutable($row['start']))->diff(new DateTimeImmutable($row['last']))->days+1;
        if($length!==($row['days']??null))return false;
        $previous=$row['last'];
    }
    return true;
}
function yearReview($t,$year,$n){
    $now=eastern($n);
    if($year>(int)$now->format('Y'))return quiet('Choose the current year or an earlier year.');
    $jan=$now->setDate($year,1,1)->setTime(0,0);
    $from=(int)$jan->format('Uv');$endYear=(int)$jan->modify('+1 year')->format('Uv');
    $until=min($n,$endYear);
    $rows=$t['history']??[];
    if(active($t,$n)&&!$t['down'])$rows[]=['end'=>$t['pausedAt']??$n,'ms'=>amount($t,$n),'started'=>$t['started']??$t['target'],'live'=>true];
    // Spreadsheet entries represent whole calendar days, even across daylight saving.
    foreach($t['legacyDates']??[] as $r){
        $origin=new DateTimeImmutable($r['start'],$now->getTimezone());
        $end=(new DateTimeImmutable($r['last'],$now->getTimezone()))->modify('+1 day');
        $rows[]=['end'=>(int)$end->format('Uv'),'started'=>(int)$origin->format('Uv'),'ms'=>$r['days']*DAY,'legacy'=>true];
    }
    $spans=[];$longest=0;$completed=0;$months=0;$tiers=[];$days=[];$record=0;$bestDate='';
    foreach($rows as $r){
        $legacy=!empty($r['legacy']);$end=$r['end'];$start=$legacy?$r['started']:$end-$r['ms'];
        $a=max($start,$from);$b=min($end,$until);
        if($b<=$a)continue;
        $spans[]=[$a,$b,$legacy];
        $portion=$legacy?eastern($a)->diff(eastern($b))->days*DAY:$b-$a;
        $longest=max($longest,$portion);
        if(empty($r['live'])&&($legacy?$end<=$endYear:$end<$endYear)){
            $completed++;
            if($r['ms']>$record){
                $record=$r['ms'];$bestDate=eastern($end-($legacy?1:0))->format('M j');
            }
        }
        $origin=eastern($r['started']??$start);
        $offset=12*($year-(int)$origin->format('Y'))-(int)$origin->format('n');
        for($k=max(1,$offset+1);$k<=$offset+12;$k++){
            $date=(int)milestone($origin,$k)->format('Uv');
            if($date>$b||$date<$from||$date>=$endYear)continue;
            $months++;
            if(isset(STREAK_TIERS[$k]))$tiers[$k]=badge($k);
        }
        foreach(SPECIAL_DAYS as $d){
            $at=$legacy?(int)$origin->modify("+$d days")->format('Uv'):$start+$d*DAY;
            if($at>=$from&&$at<=$b&&$at<$endYear)$days[$d]=$d.' days';
        }
    }
    if(!$spans)return quiet("No dated count-up time for $year. Use /streaklegacy to add dated imports.");
    sort($spans);$total=0;$last=$from;
    foreach($spans as [$a,$b,$legacy]){
        if($b<=$last)continue;
        $begin=max($a,$last);
        $total+=$legacy&&$begin===$a?eastern($a)->diff(eastern($b))->days*DAY:$b-$begin;
        $last=$b;
    }
    ksort($tiers);ksort($days);
    $lines=[label($t).' · Eastern time','### '.duration($total).' together',
        'Longest stretch within the year · '.duration($longest),
        'Runs · '.count($spans).'   ·   Completed · '.$completed,
        'Monthly milestones · '.$months];
    if($record)$lines[]='🏆 Best run ending this year · '.duration($record).' · '.$bestDate;
    if($tiers)$lines[]='**Achievements**'."\n".implode('  ·  ',$tiers);
    if($days)$lines[]='⭐ '.implode('  ·  ',$days);
    $lines[]="\n*Based on dated runs. Pauses and adjustments can affect estimates across years.*";
    if(!empty($t['legacyDays'])&&empty($t['legacyDates']))$lines[]='Undated imports excluded.';
    return privateCard(implode("\n",$lines),"✨ $year · Year in review");
}
function themeIcon($t,$n){
    $theme=displayTheme($t,$n);
    if(isset(HOLIDAYS[$theme]))return explode(' ',HOLIDAYS[$theme][0])[0];
    return $t['emoji']??match($theme){
        'classic'=>$t['down']?'⏳':'🔥','lock'=>'🔐','dark'=>'🌙',
        'burgundy'=>customIcon('lock_e8b95c','🔐'),default=>'⏱️'
    };
}
function customIcon($key,$fallback){
    $file=__DIR__.'/bar-icons.json';
    $icons=is_file($file)?json_decode(file_get_contents($file),true):[];
    return isset($icons[$key])?'<:'.$key.':'.$icons[$key].'>':$fallback;
}
function progressTarget($t,$n){
    $m=calendarInfo($t,$n)[0];
    $next=$m+1;
    if(isset(STREAK_TIERS[$next]))return 'toward '.explode(' ',STREAK_TIERS[$next][0],2)[1];
    return 'toward '.monthsText($next);
}

// Native 128 px assets, drawn without GD or extra extensions.
function emblemImage($key){
    [$shape,$hex]=explode('_',$key,2);
    $metal=hexdec($hex);$pixels='';
    for($y=0;$y<128;$y++){
        $pixels.="\0";
        for($x=0;$x<128;$x++){
            $u=$x-63.5;$v=$y-77;
            $base=$metal;$light=.62+.36*cos(($x+$y*.5)/15);
            if($shape==='lock'){
                $edge=min(50-abs($u),$y-49,120-$y,11-hypot(max(0,abs($u)-39),max(0,abs($y-84.5)-24.5)));
                if($edge<0){
                    $ring=abs(hypot($u,min(0,$y-41))-28);
                    if($ring>8||$y>59){$pixels.="\0\0\0\0";continue;}
                    $base=0xD6E0EF;$light=1.1-$ring*.088;
                }else{
                    $light=$edge<4?($y<80?1.28:.39):.72+.24*cos(($u+12)/13)+.24*exp(-(($y-58)**2)/40);
                    if(hypot($u,$y-78)<11||($y>78&&$y<105&&abs($u)<5+($y-78)*.16)){$base=0x2b1621;$light=.8;}
                }
            }else{
                $r=hypot($u,$v);
                if($r>47){
                    $stripe=abs($u)+.43*$y;
                    if($y<4||$y>55||$stripe<12||$stripe>52){$pixels.="\0\0\0\0";continue;}
                    $base=$stripe<18||$stripe>46?0xF1C676:0xA32249;
                    $light=1-$y*.009;
                }else{
                    $angle=atan2($u,-$v);
                    $light=match(true){
                        $r>44=>.42,$r>37=>.93+.36*cos($angle+.6),$r>33=>.49,

                        default=>.75+.19*cos(($u+$v)*.09)
                    };
                    $a=abs(fmod($angle+2*M_PI+M_PI/5,2*M_PI/5)-M_PI/5);
                    if($r*(cos($a)+1.86*sin($a))<30)$light=$u+$v<0?1.35:1.13;
                }
            }
            foreach([16,8,0] as $shift){
                $value=($base>>$shift)&255;
                $pixels.=chr((int)min(255,$value*min(1,$light)+max(0,$light-1)*520));
            }
            $pixels.="\xff";
        }
    }
    return pngData($pixels);
}
