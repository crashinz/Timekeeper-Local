<?php
// Local JSON lines over stdin/stdout. There is no HTTP listener or saved bot token.
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/cron.php';
require __DIR__.'/legacy.php';

function sendLine($data){
    $line=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
    $offset=0;
    while($offset<strlen($line)){
        $count=fwrite(STDOUT,substr($line,$offset));
        if(!$count)throw new Exception('Pipe closed');
        $offset+=$count;
    }
    fflush(STDOUT);
}
function receiveLine(){
    $line=fgets(STDIN);
    if($line===false)throw new Exception('Pipe closed');
    return json_decode($line,true,512,JSON_THROW_ON_ERROR);
}
function requestDiscord($method,$route,$body=null){
    sendLine(['request'=>[$method,$route,$body]]);
    $response=receiveLine();
    if(isset($response['error'])){
        $code=(int)$response['error'];
        if($method==='DELETE'&&$code===10008)return [];
        throw new Exception('Discord request failed',$code);
    }
    return $response['data']??[];
}
function initialize($cfg){
    $path=__DIR__.'/state.json';
    $owner=[$cfg['app'],$cfg['server'],$cfg['channel']];
    if(!file_exists($path)){
        $old=dirname(__DIR__).'/timers.json';
        $board=dirname(__DIR__).'/dashboard-'.$cfg['channel'].'.json';
        $s=decodeFile(__DIR__.'/state.example.json');
        if(is_file($old)){
            $s=importSnapshot(decodeFile($old),is_file($board)?decodeFile($board):$s['board']);
        }
        $s['desktopOwner']=$owner;
        atomic($path,$s);
    }
    transaction(function(&$s)use($owner){
        if(!is_array($s['timers']??null)||!is_bool($s['board']['enabled']??null))throw new Exception('Invalid state');
        if(isset($s['desktopOwner'])&&$owner!==$s['desktopOwner'])throw new Exception('Different installation',1001);
        $s['desktopOwner']=$owner;
    });
}
function nextAlert(){
    return transaction(function($s){
        $next=null;
        foreach($s['timers'] as $t){
            if(empty($t['down'])||!empty($t['removed'])||isset($t['pausedAt'])||!empty($t['notified']))continue;
            $next=min($next??PHP_INT_MAX,$t['target']);
        }
        return $next;
    });
}
try{
    $job=receiveLine();$cfg=$job['cfg']+['live'=>true];$result=null;
    $api=fn($method,$suffix,$body=null)=>requestDiscord($method,'/channels/'.$cfg['channel'].$suffix,$body);
    switch($job['op']){
        case 'init':initialize($cfg);break;
        case 'register':syncCommands($cfg,'requestDiscord');break;
        case 'command':$result=interaction($job['interaction'],$cfg);break;
        case 'alerts':tick($api,nowms(),true);break;
        case 'tick':tick($api,nowms());break;
        case 'art':
            syncProfile('requestDiscord',nowms());
            syncBars($cfg,transaction(fn($s)=>$s['timers']),nowms(),'requestDiscord');
            break;
        default:throw new Exception('Invalid job');
    }
    sendLine(['result'=>$result,'next'=>nextAlert()]);
}catch(Throwable $e){
    sendLine(['failed'=>(int)$e->getCode(),'source'=>basename($e->getFile()).':'.$e->getLine()]);
    exit(1);
}
