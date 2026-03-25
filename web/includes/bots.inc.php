<?php

use RenokiCo\PhpK8s\KubernetesCluster;
use RenokiCo\PhpK8s\K8s;
use RenokiCo\PhpK8s\Exceptions\KubernetesAPIException;
use wkprojects\wkapi\Chat;
use wkprojects\wkapi\Constants;
$cluster = KubernetesCluster::fromUrl($_ENV['KUBE_API_ENDPOINT'])
  ->withToken($_ENV['KUBE_API_TOKEN'])
  ->withCaCertificate(__DIR__ . '/../../' . $_ENV['KUBE_CA_CERT']);

function getSid($server, $cid, $user, $pass) {
//    $result=dbquery("SELECT `b_sid`,`b_sid_nonce` FROM `bots` WHERE b_server='".dbescape($server)."' AND b_cid='".dbescape($cid)."' AND b_name='".dbescape($user)."'");
//    $d=dbarray($result);
//    if (!empty($d['b_sid_nonce']) && !empty($d['b_sid'])) {
//        return decryptSodiumPw($d['b_sid_nonce'],$d['b_sid']);
//    }

    try {
        $chat = new Chat("server".$server,$cid,$user,$pass);
    } catch (\Exception $e) {
        return null;
    }


    $api_sid = $chat->getApiSid();

//    if (!empty($api_sid) && $result->num_rows > 0) {
//        $sid = encryptSodiumPw($api_sid);
//        dbquery("UPDATE bots SET b_sid='".dbescape($sid['password'])."', b_sid_nonce='".dbescape($sid['nonce'])."' WHERE b_server='".dbescape($server)."' AND b_cid='".dbescape($cid)."' AND b_name='".dbescape($user)."'");
//    }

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
        global $cluster;
        $bots = [];

        $deployments = $cluster->getAllDeployments('wkqb');
        foreach ($deployments as $deployment) {
                $bots[$deployment->getLabels()["id"]] = $deployment->getLabels();
        }
        return $bots;
}

function getFailingBots() {
        global $cluster;
        $bots = [];
        $deployments = $cluster->getAllDeployments('wkqb');
        foreach ($deployments as $deployment) {
                foreach ($deployment->getConditions() as $condition) {
                        if (!isset($condition)) { continue; }
                        if ($condition["type"] === "Progressing" && $condition["status"] === "False") {
                                $bots[] = $deployment->getLabels()["id"];
                        }
                        if ($condition["type"] === "Available" && $condition["status"] === "False" && $condition["reason"] !== "MinimumReplicasUnavailable") {
                                $bots[] = $deployment->getLabels()["id"];
                        }
                        if ($condition["type"] === "Available" && $condition["status"] === "False" && $condition["reason"] === "MinimumReplicasUnavailable") {
                                if (new DateTimeImmutable($condition["lastUpdateTime"]) < new DateTimeImmutable("now - 2 hours")) {
                                        $bots[] = $deployment->getLabels()["id"];
                                }
                        }
                }

        }
        return $bots;
}

function isBotRunning($bid) {
        global $cluster;
        try {
                $cluster->deployment()->whereNamespace('wkqb')->getByName("wkqb-".$bid);
        } catch (KubernetesAPIException $e) {
                return false;
        }
        return true;

}

function botLog($bot_id, $level = "INFO", $logger = "system", $message = "") {
        global $dblink;
        $level = strtoupper($level);
        if (!in_array(strtoupper($level), ['DEBUG', 'INFO', 'WARN', 'ERROR'])) {
                throw new \InvalidArgumentException("Invalid log level '{$level}'.");
        }

        $query = $dblink->prepare("INSERT INTO system_logs (`bot`, `logger`, `level`, `message`) VALUES (?, ?, ?, ?)");
        $query->bind_param('ssss', $bot_id, $logger, $level, $message);
        $query->execute();

}

function getOwnBots($myID){
        if (empty($myID)){
                return [];
        }
        $botarray = [];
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
        global $cluster;
        global $twig;
        $bot=dbquery("SELECT `b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce`,`b_debug`,`b_branch` FROM `bots` WHERE `b_id`='".$bot_id."'");
        if (dbrows($bot) != 1){
                return "nobot";
        }
        $bdata=dbarray($bot);
        try {
          $chat2 = new Chat("server".$bdata['b_server'],$bdata['b_cid'],$bdata['b_name'],decryptSodiumPw($bdata['b_sodium_nonce'],$bdata['b_sodium_pw']), getSid($bdata['b_server'], $bdata['b_cid'], $bdata['b_name'], decryptSodiumPw($bdata['b_sodium_nonce'],$bdata['b_sodium_pw'])));
        } catch (\Exception $e) {
                return "wrongdata";
        }
        if (isBotRunning($bot_id)){
                return "isloggedin";
        }
        if ($chat2->checkUser()!=Constants::USER_CREDENTIALS_CORRECT || $chat2->getSid() != $chat2->getApiSid()){
                return "wrongdata";
        } else {

                $secret_template = $twig->load('secret.yaml.twig');
                $secret_yaml = $secret_template->render([
                        "base_url" => URL,
                        "bot" => [
                                "id" => $bot_id,
                                "server" => "server" . $bdata['b_server'],
                                "chat" => $bdata['b_cid'],
                                "name" => $bdata['b_name'],
                                "password" => decryptSodiumPw($bdata['b_sodium_nonce'],$bdata['b_sodium_pw']),
                        ],

                ]);
                $secret = $cluster->fromYaml($secret_yaml);
                $secret->createOrUpdate();

                $template = $twig->load('deployment.yaml.twig');
                $branch = !empty($bdata['b_branch']) ? $bdata['b_branch'] : 'main';
                $yaml = $template->render([
                        "bot" => [
                                "id" => $bot_id,
                                "server" => "server" . $bdata['b_server'],
                                "chat" => $bdata['b_cid'],
                                "name" => $bdata['b_name'],
                                "password" => decryptSodiumPw($bdata['b_sodium_nonce'],$bdata['b_sodium_pw']),
                        ],
                        "image" => "ghcr.io/wkprojects/wkqb:{$branch}",
                        "log_level" => $bdata['b_debug'] == 1 ? 'DEBUG' : 'INFO',
                ]);

                $deployment = $cluster->fromYaml($yaml);
                $resource = $deployment->createOrUpdate();
                return true;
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

function doBotLogout($bot_id){
        global $cluster;
        $bot=dbquery("SELECT `b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce` FROM `bots` WHERE `b_id`='".$bot_id."'");
        if (dbrows($bot) != 1){
                return "nobot";
        }
        $bdata=dbarray($bot);
        $chat=new Webkicks($bdata['b_cid'],$bdata['b_server'],$bdata['b_name'],decryptSodiumPw($bdata['b_sodium_nonce'],$bdata['b_sodium_pw']), getSid($bdata['b_server'], $bdata['b_cid'], $bdata['b_name'], decryptSodiumPw($bdata['b_sodium_nonce'],$bdata['b_sodium_pw'])));
        if (!isBotRunning($bot_id)){
                return "notloggedin";
        }
        return $cluster->deployment()->whereNamespace('wkqb')->getByName("wkqb-".$bot_id)->delete() && $cluster->secret()->whereNamespace('wkqb')->getByName("wkqb-".$bot_id)->delete();
}

function doBotReload($bot_id){
        return false;
}
