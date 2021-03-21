<?php

function getSid($server, $cid, $user, $pass) {
    $result=dbquery("SELECT `b_sid`,`b_sid_nonce` FROM `bots` WHERE b_server='".dbescape($server)."' AND b_cid='".dbescape($cid)."' AND b_name='".dbescape($user)."'");
    $d=dbarray($result);
    if (!empty($d['b_sid_nonce']) && !empty($d['b_sid'])) {
        return decryptSodiumPw($d['b_sid_nonce'],$d['b_sid']);
    }
    $api_sid = json_decode(utf8_encode(file_get_contents("https://server{$server}.webkicks.de/{$cid}/api/get_sid", false, stream_context_create(
        ['http' =>
            [
                'method' => 'POST',
                'header' => 'Content-type: application/x-www-form-urlencoded',
                'content' => http_build_query([
                    "cid" => $cid,
                    "user" => $user,
                    "pass" => $pass,
                    "job" => "get_sid"
                ])
            ]
        ]
    ))))->sid;
    if (!empty($api_sid)) {
        $sid = encryptSodiumPw($api_sid);
        dbquery("UPDATE bots SET b_sid='".dbescape($sid['password'])."', b_sid_nonce='".dbescape($sid['nonce'])."' WHERE b_server='".dbescape($server)."' AND b_cid='".dbescape($cid)."' AND b_name='".dbescape($user)."'");
    }
    return $api_sid;
}

function genBID(){
        $random=mt_rand(0,time());
        $botid=substr(sha1($random),3,10);
        $result = dbquery("SELECT `b_id` FROM `bots` WHERE `b_id` = '".$botid."'");
        if (dbrows($result)>0){
                $retval = genBID();
        }else{
                $retval = $botid;
        }
        return $retval;
}

function getRunningBots(){
        $out=shell_exec("sudo ".$_SERVER['DOCUMENT_ROOT']."/../scripts/list");
        $bots=explode("\n",$out);
        $barray=array();
        foreach ($bots as $bot){
        preg_match_all("/(wkqb_([a-z0-9]+))/i",$bot,$match);
        if (array_key_exists(1, $match) && array_key_exists(0, $match[1]) && $match[1][0]){
                $barray[]=$match[2][0];
                }
        }
        return $barray;
}

function getRunningBotsPerServer() {
        $bots = getRunningBots();
        $r = dbquery("SELECT b_server,count(1) AS count FROM `bots` WHERE `b_id` IN (" . implode(",", array_map("addQuotes", $bots)) . ") GROUP BY `b_server`");
        $servers = [];
        if (dbrows($r) > 0) {
        while ($d = mysqli_fetch_array($r, MYSQLI_ASSOC)) {
              $servers[$d['b_server']] = $d["count"];
        }
        }
        return $servers;
}
function isBotRunning($bid) {
        $out=shell_exec("sudo ".$_SERVER['DOCUMENT_ROOT']."/../scripts/list $bid");
        preg_match_all("/(wkqb_([a-z0-9]+))/i",$out,$match);
        if ($match[1][0]){
                return true;
        }else{
                return false;
        }

}
function killBot($bid){
        return shell_exec("sudo ".$_SERVER['DOCUMENT_ROOT']."/../scripts/stop $bid");
}

function botLog($id,$str){
        $fh = fopen($_SERVER['DOCUMENT_ROOT'] . "/../log/bot_".$id.".log","a");
        fwrite($fh,strftime("(%d.%m.%Y %H:%M:%S)",time())." ".$str."\n");
        fclose($fh);
}

function getOwnBots($myID){
        if (empty($myID)){
                return array();
        }
        $bots=dbquery('SELECT `b_id` FROM `user_bots` WHERE `u_id`="'.dbescape($myID).'" ORDER BY `b_name`');
//      $bots=dbquery('(SELECT `b_id`,`b_name` AS `name` FROM `user_bots` WHERE `user_bots`.`u_id`="'.dbescape($myID).'") UNION (SELECT `b_id`,`b_name` AS `name` FROM `bots` WHERE `bots`.`b_master`="'.dbescape($myID).'")  ORDER BY `name`');
        while ($bdata=dbarray($bots)){
                $thisbot=dbquery('SELECT `b_id`,`b_server`,`b_cid`,`b_name`,`b_master` FROM `bots` WHERE `b_id`="'.dbescape($bdata['b_id']).'"');
                $botdata=dbarray($thisbot);
                $botarray[]=array("server" => $botdata['b_server'], "cid" => $botdata['b_cid'], "name" => $botdata['b_name'], "id" => $botdata['b_id'], "master" => $botdata['b_master']);
        }
        return $botarray;
}

function doBotLogin($bot_id){
        $bot=dbquery("SELECT `b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce`,`b_beta` FROM `bots` WHERE `b_id`='".$bot_id."'");
        if (dbrows($bot) != 1){
                return "nobot";
        }
        $bdata=dbarray($bot);

        $chat=new Webkicks($bdata['b_cid'],$bdata['b_server'],$bdata['b_name'],decryptSodiumPw($bdata['b_sodium_nonce'],$bdata['b_sodium_pw']), getSid($bdata['b_server'], $bdata['b_cid'], $bdata['b_name'], decryptSodiumPw($bdata['b_sodium_nonce'],$bdata['b_sodium_pw'])));
        if (isBotRunning($bot_id)){
                return "isloggedin";
        }
        if ($chat->checkUser()==0){
                return "wrongdata";
        }else{
		$cmd = "sudo ".$_SERVER['DOCUMENT_ROOT']."/../scripts/start ".$bot_id . ($bdata["b_beta"]==="1" ? " beta":"");
                $sh = exec($cmd, $out, $ret);
                if ($ret === 0){
                        return true;
                } else {
                        return false;
               }
        }
}

function doBotSay($bot_id,$message){
        $bot=dbquery("SELECT `b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce` FROM `bots` WHERE `b_id`='".$bot_id."'");
        if (dbrows($bot) != 1){
                return "nobot";
        }
        $bdata=dbarray($bot);
        $chat=new Webkicks($bdata['b_cid'],$bdata['b_server'],$bdata['b_name'],decryptSodiumPw($bdata['b_sodium_nonce'],$bdata['b_sodium_pw']), getSid($bdata['b_server'], $bdata['b_cid'], $bdata['b_name'], decryptSodiumPw($bdata['b_sodium_nonce'],$bdata['b_sodium_pw'])));
        if ($chat->checkUser()){
                $send = $chat->sendeText($message);
                if ($send){
                        return true;
                }else{
                        return false;
                }
        }else{
                return "wrongdata";
        }
}

function doBotLogout($bot_id,$silent = false){
        $bot=dbquery("SELECT `b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce` FROM `bots` WHERE `b_id`='".$bot_id."'");
        if (dbrows($bot) != 1){
                return "nobot";
        }
        $bdata=dbarray($bot);
        $chat=new Webkicks($bdata['b_cid'],$bdata['b_server'],$bdata['b_name'],decryptSodiumPw($bdata['b_sodium_nonce'],$bdata['b_sodium_pw']), getSid($bdata['b_server'], $bdata['b_cid'], $bdata['b_name'], decryptSodiumPw($bdata['b_sodium_nonce'],$bdata['b_sodium_pw'])));
        if (!isBotRunning($bot_id)){
                return "notloggedin";
        }
        $out = [];
        $ret = "";
        $kill=exec("sudo ".$_SERVER['DOCUMENT_ROOT']."/../scripts/stop ".$bot_id, $out, $ret);
//      if (!$silent){  $chat->sendeText("/exit"); }
        if ($ret !== 0 && $ret !== 130){
                return false;
        }else{
                return true;
        }
}

function doBotReload($bot_id){
        $bot=dbquery("SELECT `b_id` FROM `bots` WHERE `b_id`='".$bot_id."'");
        if (dbrows($bot) != 1){
                return "nobot";
        }
        if (!isBotRunning($bot_id)){
                return "notloggedin";
        }
        $reload=exec("sudo ".$_SERVER['DOCUMENT_ROOT']."/../scripts/reload ".$bot_id, $out, $status);
        if ($status != 0){
                return false;
        }else{
                return true;
        }
}

