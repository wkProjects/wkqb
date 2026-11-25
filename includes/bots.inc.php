<?php

use Wkqb\Bot\BotController;
use Wkqb\Bot\BotLog;
use Wkqb\Kubernetes\Client as KubernetesClient;
use Wkqb\Webkicks\ChatFactory;
use wkprojects\wkapi\Exception\ApiException;
use wkprojects\wkapi\Exception\WkApiException;

$chatFactory = ChatFactory::fromEnv($_ENV);
$botController = new BotController(
        $db,
        KubernetesClient::fromEnv($_ENV, dirname(__DIR__)),
        $chatFactory,
        new BotLog($db),
        static fn (string $nonce, string $encrypted): string => (string) decryptSodiumPw($nonce, $encrypted),
        URL,
);

/**
 * Session id of the chat account, null if the chat or the credentials are wrong
 * (or Webkicks can't be reached, which is logged).
 */
function getSid($server, $cid, $user, $pass) {
        global $chatFactory;
        try {
                return $chatFactory->chat((string) $server, (string) $cid, (string) $user, (string) $pass)->getApiSid();
        } catch (ApiException $e) {
                logWebkicksError($e);
                return null;
        } catch (WkApiException | \InvalidArgumentException $e) {
                return null;
        }
}

/** Logs a failed Webkicks request without the URL, which can contain the session id. */
function logWebkicksError(\Throwable $e) {
        $previous = $e->getPrevious();
        error_log('Webkicks: ' . $e->getMessage() . ($previous !== null ? ' (' . get_class($previous) . ')' : ''));
}

/** Whether the chat exists on the given server (false for unknown servers). */
function chatExists($server, $cid) {
        global $chatFactory;
        try {
                $chatFactory->chat((string) $server, (string) $cid);
                return true;
        } catch (ApiException $e) {
                logWebkicksError($e);
                return false;
        } catch (WkApiException | \InvalidArgumentException $e) {
                return false;
        }
}

function genBID(){
        global $db;
        $random=mt_rand(0,time());
        $botid=substr(sha1($random),3,10);
        if ($db->exists("SELECT `b_id` FROM `bots` WHERE `b_id` = ?", [$botid])){
                $retval = genBID();
        }else{
                $retval = $botid;
        }
        return $retval;
}

/** @return array<string, true> the running bots, keyed by bot id */
function getRunningBots(){
        global $botController;
        return array_fill_keys($botController->runningBotIds(), true);
}

function isBotRunning($bid) {
        global $botController;
        return $botController->isRunning((string) $bid);
}

function botLog($bot_id, $level = "INFO", $logger = "system", $message = "") {
        global $db;
        (new BotLog($db))->write((string) $bot_id, (string) $level, (string) $logger, (string) $message);
}

function getOwnBots($myID){
        if (empty($myID)){
                return [];
        }
        global $db;
        $botarray = [];
        $bots=$db->fetchAll('SELECT b.`b_id`,b.`b_server`,b.`b_cid`,b.`b_name`,b.`b_master` FROM `user_bots` ub JOIN `bots` b ON b.`b_id`=ub.`b_id` WHERE ub.`u_id`=? ORDER BY ub.`b_name`,ub.`b_id`', [$myID]);
        foreach ($bots as $botdata){
                $botarray[]=array("server" => $botdata['b_server'], "cid" => $botdata['b_cid'], "name" => $botdata['b_name'], "id" => $botdata['b_id'], "master" => $botdata['b_master']);
        }
        return $botarray;
}

/**
 * @return true|string see Wkqb\Bot\BotController::start()
 */
function doBotLogin($bot_id){
        global $botController;
        return $botController->start((string) $bot_id);
}

function doBotSay($bot_id,$message){
        global $db;
        $bdata=$db->fetch("SELECT `b_server`,`b_cid`,`b_name`,`b_sodium_pw`,`b_sodium_nonce` FROM `bots` WHERE `b_id`=?", [$bot_id]);
        if ($bdata === null){
                return "nobot";
        }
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

/**
 * @return true|string see Wkqb\Bot\BotController::stop()
 */
function doBotLogout($bot_id){
        global $botController;
        return $botController->stop((string) $bot_id);
}

function doBotReload($bot_id){
        return false;
}
