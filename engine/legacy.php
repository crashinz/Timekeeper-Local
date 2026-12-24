<?php
if(PHP_SAPI!=='cli')exit;

function importSnapshot($rows,$board){
    if(!is_array($rows)||!is_bool($board['enabled']??null))throw new Exception('Missing timer or dashboard data');
    $s=['timers'=>[],'board'=>$board];
    foreach($rows as [$key,$t]){
        if(!isset($t['name'])||(!isset($t['target'])&&!isset($t['ended'])&&empty($t['removed'])))throw new Exception('Invalid timer');
        $s['timers'][$key]=$t;
    }
    return $s;
}
