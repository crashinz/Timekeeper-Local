<?php
require_once __DIR__.'/keepsakes.php';
const SPECIAL_DAYS=[100,365,1000];
function profileFields($t){
    return array_intersect_key($t??[],array_flip(['emoji','theme','seasonal','bar','keyholder','wearer','keyholder_title','wearer_title','envelopes','celebration','lifetimeAward','legacyDays','legacyDates','legacyPair','manualBest']));
}
function styleTimer(&$t,$o){
    // Keep older Discord clients and saved seasonal profiles working.
    if(($t['theme']??'')==='seasonal'){
        $t['seasonal']=seasonalEnabled($t);
        $t['theme']='metal';
    }
    if(($o['theme']??'')==='seasonal'){
        unset($o['theme']);
        $o['seasonal']??=true;
    }
    foreach(['theme','seasonal','bar'] as $k)if(isset($o[$k]))$t[$k]=$o[$k];
    $oldHolder=holderId($t);
    $oldPair=timerPair($t);
    foreach(['keyholder','wearer'] as $role){
        $title=$role.'_title';
        if(isset($o[$title])){
            $v=norm($o[$title]);
            if($v===''||strtolower($v)==='reset')unset($t[$title]);else $t[$title]=$v;
        }
        if(!isset($o[$role]))continue;
        $v=norm($o[$role]);
        if($v===''||strtolower($v)==='clear')unset($t[$role]);
        else $t[$role]=$v;
    }
    // Older histories had no participant IDs. Preserve their attribution before reassignment.
    if($oldPair!==null&&timerPair($t)!==$oldPair){
        foreach($t['history']??[] as $i=>$run){
            if(!array_key_exists('pair',$run))$t['history'][$i]['pair']=$oldPair;
        }
        if(!empty($t['legacyDays']))$t['legacyPair']??=$oldPair;
    }
    if(holderId($t)!==$oldHolder)unset($t['letters'],$t['envelopes'],$t['celebration'],$t['previous']['letters'],$t['previous']['envelopes']);
}
function barMode($t,$n){
    $mode=$t['bar']??'auto';
    if($mode!=='auto')return $mode;
    return match(displayTheme($t,$n)){
        'classic'=>'classic','dark'=>'minimal','lock'=>$t['down']?'locks':'metal',default=>'metal'
    };
}
function countdownPercent($t,$n){
    // Previous releases stored the creation instant minus the initial countdown length.
    $total=$t['totalMs']??max(1,(int)(($t['target']-($t['started']??$t['target']))/2));
    $left=amount($t,$n);
    return $left===0?100:max(0,min(99,(int)floor(100*(1-$left/$total))));
}
function barColor($t,$n){
    return displayTheme($t,$n)==='burgundy'?'e8b95c':sprintf('%06x',timerColor($t,$n));
}
function barKeys($t,$n){
    $color=barColor($t,$n);
    return ['tk_'.$color,'tk_empty'];
}
function progressLine($t,$n,$pct){
    $filled=intdiv($pct,10);
    $key=customIcon('key_'.barColor($t,$n),'🔑');
    $lock=customIcon('lock_'.barColor($t,$n),'🔒');
    [$on,$off]=match(barMode($t,$n)){
        'locks'=>[$lock,'⚫'],'classic'=>['🟩','⬜'],'minimal'=>['━','┄'],default=>['▰','▱']
    };
    if(barMode($t,$n)==='metal'){
        $path=__DIR__.'/bar-icons.json';
        $icons=is_file($path)?json_decode(file_get_contents($path),true):[];
        [$a,$b]=barKeys($t,$n);
        if(isset($icons[$a],$icons[$b]))[$on,$off]=["<:$a:".$icons[$a].'>',"<:$b:".$icons[$b].'>'];
    }
    $bar=str_repeat($on,$filled).str_repeat($off,10-$filled);
    if(barMode($t,$n)==='locks')$bar.=' '.$key;
    elseif(barMode($t,$n)==='metal')$bar=$lock.' '.$bar.($t['down']?' '.$key:'');
    return $bar.'  **'.$pct.'% '.($t['down']?'complete':progressTarget($t,$n)).'**';
}
// Draw one brushed-metal segment at Discord's native emoji size without requiring GD.
function segmentImage($key){
    $color=$key==='tk_empty'?0x414557:hexdec(substr($key,3));
    $pixels='';
    for($y=0;$y<128;$y++){
        $pixels.="\0";
        $light=0.53+0.49*exp(-(($y-39)**2)/170)+0.27*exp(-(($y-89)**2)/55)+0.022*sin($y*3.1);
        for($x=0;$x<128;$x++){
            $edge=17-hypot(max(0,20-min($x,127-$x)),max(0,43-min($y,127-$y)));
            $shine=$edge<3?0.18:($edge<6?1.15:$light);
            foreach([16,8,0] as $shift){
                $v=($color>>$shift)&255;
                $pixels.=chr((int)min(255,$v*min(1,$shine*1.16)+max(0,$shine-.77)*($key==='tk_empty'?50:460)));
            }
            $pixels.=chr((int)(255*min(1,max(0,$edge))));
        }
    }
    return pngData($pixels);
}
function pngData($pixels){
    $chunk=fn($name,$data)=>pack('N',strlen($data)).$name.$data.pack('N',crc32($name.$data));
    $png="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',128,128,8,6,0,0,0)).$chunk('IDAT',gzcompress($pixels)).$chunk('IEND','');
    return 'data:image/png;base64,'.base64_encode($png);
}
function syncBars($cfg,$timers,$n,$request){
    $file=__DIR__.'/bar-icons.json';
    $cache=is_file($file)?decodeFile($file):[];
    $needed=[];
    foreach($timers as $t){
        if(!active($t,$n))continue;
        $color=$t['down']?'7385ff':sprintf('%06x',tierColor(calendarInfo($t,$n)[0]));
        $needed['tk_glint']=true;
        foreach(array_unique([$color,'e8b95c',barColor($t,$n)]) as $metal){
            $needed['key_'.$metal]=true;
            $needed['tk_'.$metal]=true;
            $needed['lock_'.$metal]=true;
        }
        $needed['tk_empty']=true;
        if(!$t['down']){
            $m=calendarInfo($t,$n)[0];
            foreach([$m,$m+1] as $level)$needed['medal_'.sprintf('%06x',tierColor($level))]=true;
        }
    }
    $missing=array_diff_key($needed,$cache);
    if(!$missing)return;
    $route='/applications/'.$cfg['app'].'/emojis';
    $items=$request('GET',$route)['items']??null;
    if(!is_array($items))throw new Exception('Unable to list timer icons');
    $known=array_column($items,'id','name');
    foreach($missing as $key=>$_){
        $id=$known[$key]??($request('POST',$route,['name'=>$key,'image'=>iconImage($key)])['id']??null);
        if(!$id)throw new Exception('Missing timer icon');
        $cache[$key]=$id;
        atomic($file,$cache);
    }
}
// Discord IDs identify members across nickname changes. Roles are ordered.
function timerPair($t){
    $holder=holderId($t);
    $wearer=holderId(['keyholder'=>$t['wearer']??'']);
    return $holder&&$wearer?[$holder,$wearer]:null;
}
function pairAverageLine($t,$timers){
    $pair=timerPair($t);
    if(!$pair)return '';
    $count=0;$total=0;$dated=[];$batches=[];$undated=[];
    foreach($timers as $other){
        $owner=timerPair($other);
        foreach($other['history']??[] as $row){
            $saved=array_key_exists('pair',$row)?$row['pair']:$owner;
            if($saved!==$pair)continue;
            $total+=$row['ms'];$count++;
        }
        $days=$other['legacyDays']??[];
        if(!$days||($other['legacyPair']??$owner)!==$pair)continue;
        // Count identical imports once, preferring dated copies over plain day lists.
        $batch=implode(',',$days);
        if(empty($other['legacyDates'])){$undated[$batch]=$days;continue;}
        $batches[$batch]=true;
        foreach($other['legacyDates'] as $date){
            $dated[$date['start'].'/'.$date['last']]=$date['days'];
        }
    }
    $total+=array_sum($dated)*DAY;$count+=count($dated);
    foreach(array_diff_key($undated,$batches) as $days){
        $total+=array_sum($days)*DAY;$count+=count($days);
    }
    if(!$count)return '';
    return '📊 Average together · '.duration($total/$count).' · '.$count.($count===1?' run':' runs');
}
function runTimes($t){
    return array_merge(array_column($t['history']??[],'ms'),array_map(fn($d)=>$d*DAY,$t['legacyDays']??[]));
}
function bestLine($t,$n){
    $best=recordMs($t);
    if($best===null)return '🏅 First recorded run';
    $gap=$best+1000-amount($t,$n);
    if($gap<=0)return '🏆 **NEW PERSONAL BEST** · Previous '.duration($best);
    return '🏅 Best · '.duration($best)."\n".'To beat it · '.duration($gap,true);
}
function statsLines($t,$n,$stats,$timers=null){
    $times=runTimes($t);$live=active($t,$n)&&!$t['down'];$lines=[];
    $lines[]='Completed runs · '.count($times).' ('.count($t['legacyDays']??[]).' from legacy records)';
    if($times){
        $r=max($times);$idx=array_search($r,$times,true);
        $lines[]='Longest · '.(isset($t['history'][$idx])?resultLine($t['history'][$idx]):duration($r).' · Legacy');
        if($stats)$lines[]='Shortest · '.duration(min($times))."\nTimer Average · ".duration(array_sum($times)/count($times))."\nCompleted time · ".duration(array_sum($times));
    }
    if(isset($t['manualBest']))$lines[]='Manual benchmark · '.duration($t['manualBest']);
    if($live)$lines[]=bestLine($t,$n);
    if($average=pairAverageLine($t,$timers??[$t]))$lines[]=$average;
    if($stats)$lines[]='Lifetime including current · '.duration(array_sum($times)+($live?amount($t,$n):0));
    return $lines;
}
function recordCommand(&$t,$cmd,$o,$n,$confirmed,$ask){
    if($cmd==='streaklegacy'){
        $action=$o['action']??'preview';
        if($action==='remove'){
            if(!$confirmed)return $ask('Remove only the imported durations for '.label($t).'?');
            unset($t['legacyDays'],$t['legacyDates'],$t['legacyPair']);
        }else{
            $dated=is_file(__DIR__.'/legacy-dates.json');
            $file=__DIR__.($dated?'/legacy-dates.json':'/legacy-days.json');
            $input=is_file($file)?json_decode(file_get_contents($file),true):null;
            if($dated&&!validLegacyDates($input))return quiet('Check the dates and day counts in legacy-dates.json.');
            $days=$dated?array_column($input,'days'):$input;
            if(!is_array($days)||!array_is_list($days)||!$days||count($days)>5000||
                array_filter($days,fn($v)=>!is_int($v)||$v<1||$v>36500))return quiet('Upload a valid private legacy-days.json first.');
            $summary=label($t).' · '.count($days).' past runs · '.array_sum($days).' days · Best '.max($days).' days';
            if($dated)$summary.="\nDated · ".$input[0]['start'].' through '.$input[count($input)-1]['last'];
            if($action==='preview')return quiet($summary."\nUse action Apply to include these in statistics and records.");
            if(!$confirmed)return $ask($summary."\nReplace imported durations only? Check for overlap with Discord runs. Your live timer stays unchanged.");
            $t['legacyDays']=$days;
            $t['legacyPair']=timerPair($t);
            if($dated)$t['legacyDates']=$input;else unset($t['legacyDates']);
        }
    }else{
        $ms=1000*(86400*($o['days']??0)+3600*($o['hours']??0)+60*($o['minutes']??0)+($o['seconds']??0));
        if(($o['mode']??'')==='auto'){
            if($ms)return quiet('Omit the duration to return to automatic records.');
            unset($t['manualBest']);
        }elseif($ms>0){
            if(!$confirmed)return $ask('Set '.duration($ms).' as a previous best for '.label($t).'? Longer recorded runs still count.');
            $t['manualBest']=$ms;
        }else return quiet('Enter a positive duration or choose automatic history.');
    }
    if($cmd==='streaklegacy')$t['lifetimeAward']=lifetimeLevel(intdiv(lifetimeMs($t,$n),DAY));
    if(active($t,$n)&&!$t['down'])$t['beat']=recordMs($t)!==null&&amount($t,$n)>=recordMs($t)+1000;
    return quiet('Updated '.label($t).' · Best '.(recordMs($t)===null?'—':duration(recordMs($t))).'. No old announcements replayed.');
}
function calendarCard($t,$n){
    if(!active($t,$n)||$t['down'])return quiet('Choose a live count-up.');
    if(isset($t['pausedAt']))return quiet('Resume the timer to see upcoming dates.');
    $start=eastern($t['started']??$t['target']);$m=calendarInfo($t,$n)[0];$events=[];
    for($i=$m+1;$i<=max(12,$m+6);$i++){
        $date=milestone($start,$i);
        $events[]=[$date,monthsText($i).' · '.badge($i)];
    }
    foreach(SPECIAL_DAYS as $d)if(amount($t,$n)<$d*DAY)$events[]=[eastern($t['target']+$d*DAY),"⭐ $d days"];
    sort($events);$lines=[label($t).' · Eastern time'];
    foreach($events as [$at,$what])$lines[]=$at->format('M j, Y · g:i A').' · '.$what;
    return privateCard(implode("\n",$lines),'📅 Milestone calendar');
}

// Uploading the optional image opts into a single Discord profile update.
function syncProfile($request,$n){
    $path=__DIR__.'/timekeeper.png';
    $status=__DIR__.'/profile-status.json';
    if(!is_file($path)||is_file($status)||filemtime($path)>intdiv($n,1000)-60)return;
    $bytes=file_get_contents($path);
    if(!str_starts_with($bytes,"\x89PNG\r\n\x1a\n")||!str_ends_with($bytes,"IEND\xaeB\x60\x82"))return;
    atomic($status,['result'=>'Updating']);
    $image='data:image/png;base64,'.base64_encode($bytes);
    $errors=[];
    foreach([
        '/users/@me'=>['username'=>'Timekeeper','avatar'=>$image],
        '/applications/@me'=>['description'=>'Private timers, shared milestones and personal bests. Type /streakhelp for commands.','icon'=>$image]
    ] as $route=>$body){
        try{$request('PATCH',$route,$body);}
        catch(Throwable $e){$errors[]=$route.' ('.$e->getCode().')';}
    }
    atomic($status,['result'=>$errors?'Check Discord settings · '.implode(', ',$errors):'Updated']);
}
