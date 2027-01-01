<?php
require_once __DIR__.'/core.php';
function decodeFile($f){return json_decode(file_get_contents($f),true,512,JSON_THROW_ON_ERROR);}
function atomic($path,$value){
    $raw=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    if(file_put_contents($path.'.tmp',$raw)!==strlen($raw)||!rename($path.'.tmp',$path))throw new Exception('Storage error');
}
function snapshot($s,$daily=false){
    $dir=__DIR__.'/backups';
    if(!is_dir($dir)&&!mkdir($dir,0700))throw new Exception('Create backup directory');
    $prefix=$dir.'/'.($daily?'daily-':'change-');
    $path=$prefix.($daily?gmdate('Y-m-d'):nowms().'-'.bin2hex(random_bytes(4))).'.json';
    if(!file_exists($path))atomic($path,['timers'=>$s['timers'],'board'=>$s['board']]);
    foreach(array_slice(array_reverse(glob($prefix.'*.json')),$daily?14:30) as $file)unlink($file);
}
function transaction($fn){
    $lock=fopen(__DIR__.'/data.lock','c');
    if(!$lock||!flock($lock,LOCK_EX))throw new Exception('Storage unavailable');
    try {
        $path=__DIR__.'/state.json';
        if(!file_exists($path))throw new Exception('Missing desktop state');
        $s=decodeFile($path); $before=$s;
        $result=$fn($s);
        if($before['timers']!==$s['timers'])snapshot($before);
        if($before!==$s)atomic($path,$s);
        return $result;
    }finally{fclose($lock);}
}
function interaction($i,$cfg){
    if($i['application_id']!==$cfg['app'])throw new Exception('Unexpected application');
    if($i['type']===1)return ['type'=>1];
    if(!$cfg['live'])return $i['type']===4?['type'=>8,'data'=>['choices'=>[]]]:quiet('StreakBot is in setup mode.');
    $response=transaction(function(&$s)use($i,$cfg){
        $n=nowms();$id=$i['id'];
        foreach($s['seen']??[] as $k=>$until)if($until<$n)unset($s['seen'][$k]);
        if(isset($s['seen'][$id]))return quiet('Already handled.');
        $out=respond($s,$i,$cfg,$n);
        if($i['type']!==4)$s['seen'][$id]=$n+600000;
        if($i['type']===3&&preg_match('/^(yes|no):/',$i['data']['custom_id']??'')){
            $out['type']=7; unset($out['data']['flags']);
            $out['data']+=['components'=>[],'content'=>null];
        }
        return $out;
    });
    if(isset($response['calendar'])){
        $calendar=$response['calendar'];
        unset($response['calendar']);
        if($response['type']===7)$response['data']['attachments']=[];
        try{
            [$message,$bytes,$filename]=calendarUpload($response,$calendar);
            $message['png']=['name'=>$filename,'data'=>base64_encode($bytes)];
            return $message;
        }catch(Throwable $e){return $response;}
    }
    return $response;
}
function calendarUpload($message,$calendar){
    require_once __DIR__.'/calendar.php';
    $png=calendarPng($calendar['months'],$calendar['theme'],$calendar['quarter']);
    $filename='calendar-'.($calendar['startMonth']??($calendar['year'].'-q'.($calendar['quarter']+1))).'.png';
    $embed=&$message['data']['embeds'][0];
    $embed['description']=$calendar['summary'];
    $embed['image']=['url'=>'attachment://'.$filename];
    return [$message,$png,$filename];
}
