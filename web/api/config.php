<?php
include("../includes/func.php");
if (strlen($_GET['b_id']) != 10 || preg_match("/[^a-f0-9]/",$_GET['b_id'])){
    die();
}
$result = dbquery("SELECT * FROM `bots` WHERE `b_id` = '".dbescape($_GET['b_id'])."'");
$data = dbarray($result);

//$data = array_map("utf8_encode", $data);

$config = [];

$config['guest_mode'] = (int) $data['b_guestmode'];

$config['jointext'] = $data['b_jointext'];

$config['quote'] = [
  "cron" => $data['b_interval'] . ' ' . $data['b_hours'] . ' * * *',
  "prefix" => $data['b_prefix'],
  "suffix" => $data['b_suffix'],
  "quotes" => array_map("trim", trim($data['b_quotes']) !== "" ? explode("\n", trim($data['b_quotes'])) : [])
];


$calendarEntries = [];
if ($data['b_tactiontexts'] != ""){
  $texts = explode("\n",trim($data['b_tactiontexts']));
  $ctimes = explode("\n",trim($data['b_tactiontimes']));
  if (count($texts) === count($ctimes)){
    foreach ($texts AS $tid => $text){
      $calendarEntries[] = [
         "message" => $texts[$tid],
         "schedule" => implode(" ", array_slice(explode(" ", $ctimes[$tid]), 0, 5))
      ];
    }
  }
}
$config['calendar'] = [
  "entries" => $calendarEntries
];

$customGreetings = [];
if ($data['b_greetname'] !== "") {
  $names = explode("\n", trim($data['b_greetname']));
  $hellos = explode("\n", trim($data['b_greethello']));
  $wbs = explode("\n", trim($data['b_greetwb']));
  if (count($hellos) === count($wbs) && count($hellos) === count($names)) {
    foreach($hellos as $gid => $hello) {
      $customGreetings[$names[$gid]] = [
        "hello" => $hellos[$gid],
        "wb" => $wbs[$gid]
      ];
    }
  }
}

$config['greeting'] = [
  "hello" => $data['b_hitext'],
  "wb" => $data['b_wbtext'],
  "custom" => $customGreetings
];

$config['users'] = [
  "master" => $data['b_chatmaster'],
  "admins" => !empty($data['b_admins']) ? explode("\n", $data['b_admins']) : [],
  "mods" => !empty($data['b_mods']) ? explode("\n", $data['b_mods']) : [],
  "ignored" => !empty($data['b_ignored']) ? explode("\n", $data['b_ignored']) : [],
];



$customCommands = [];
if ($data['b_owncmds'] !== "") {
  $cmds = explode("\n", trim($data['b_owncmds']));
  $outs = explode("\n", trim($data['b_cmdout']));
  $whisper = explode("\n", trim($data['b_cmdfluest']));
  $level = explode("\n", trim($data['b_cmdlevel']));
  if (count($cmds) === count($outs) && count($cmds) === count($whisper) && count($cmds) === count($level)) {
    foreach($cmds as $cid => $cmd) {
      $customCommands[] = [
        "command" => $cmds[$cid],
        "reaction" => explode("%NEW%", $outs[$cid]),
        "whisper_mode" => intval($whisper[$cid]),
        "min_level" => intval($level[$cid]),
      ];
    }
  }
}
$config['commands'] = [
  "list" => $customCommands,
];

$patterns = [];
if ($data['b_kireg'] !== "") {
  $regs = explode("\n", trim($data['b_kireg']));
  $outs = explode("\n", trim($data['b_kiout']));
  $mode = explode("\n", trim($data['b_kimode']));
  $guestMode = explode("\n", trim($data['b_kigmode']));
  $needsName = explode("\n", trim($data['b_kibname']));
  $whisper = explode("\n", trim($data['b_kifluest']));
  if (count($regs) === count($outs) && count($regs) === count($mode) && count($regs) === count($guestMode)) {
    foreach($regs as $rid => $reg) {
      $patterns[] = [
        "pattern" => $regs[$rid],
        "type" => $mode[$rid] === "0" ? "plain" : "regex",
        "reaction" => explode("%NEW%", $outs[$rid]),
        "needs_bot_name" => (bool) $needsName[$rid],
        "guest_reaction" => (bool) $guestMode[$rid],
      ];
    }
  }
}
$config['pattern'] = [
  "list" => $patterns,
];

$hangman = [];
$hangman['show_solution'] = (bool) $data['b_hmshow'];
$hangman['words'] = explode("\n", trim($data['b_hmwords']));
$config['hangman'] = $hangman;

$wordmix = [];
$wordmix['show_solution'] = (bool) $data['b_wmshow'];
$wordmix['words'] = explode("\n", trim($data['b_wmwords']));
$config['wordmix'] = $wordmix;
echo json_encode($config, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
