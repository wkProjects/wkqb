<?php
header("Content-Security-Policy: default-src 'self' ; script-src 'self' 'unsafe-inline' ; style-src 'self' 'unsafe-inline'; frame-ancestors 'none' ; form-action 'self' ; base-uri " . URL.'/' . "; manifest-src 'none' ; ");
header("Referrer-Policy: no-referrer");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
if (!\Wkqb\Session::isLoggedIn()){
	redirect("/start");
}else{
	$myID = $_SESSION['u_id'];
	$myNick = $_SESSION['u_nick'];
	$error = '';
}
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="de" lang="de">
	<head>
		<title>wkQuoteBot | wkqb.de</title>
		<meta http-equiv="content-type" content="text/html" />
		<meta name="description" content="" />
		<meta name="author" content="" />
		<meta name="keywords" content="" />
		<meta name="csrf-token" content="<?=\Wkqb\Session::csrfToken();?>" />
		<base href="<?=URL.'/';?>" />
		<link href="style/style.css?v=<?=md5_file(__DIR__ . '/../web/style/style.css')?>" type="text/css" rel="stylesheet" />
		<script type="text/javascript" src="/js/prototype.js?v=<?=md5_file(__DIR__ . '/../web/js/prototype.js')?>"></script>
		<script type="text/javascript" src="/js/functions.js?v=<?=md5_file(__DIR__ . '/../web/js/functions.js')?>"></script>

<?php
  if (isset($metatags) && is_array($metatags)) {
    foreach ($metatags as $name => $content) {
      printf('<meta name="%s" content="%s" />', e($name), e($content));
    }
  }
?>

	</head>
	<body>
		<div id="container">
			<div id="top">
				<div id="tabs">
					<ul id="top-navi">
						<li><a href="/admin/start">Start</a></li>
						<?php
						$myBots = getOwnBots($myID);
						if (count($myBots) > 0){echo '<li class="spacer"></li>';}
						$i = 0;
						foreach ($myBots as $ownbot){
							$style = (isBotRunning($ownbot["id"]))?"color:#090;":"color:#900;";
							echo '<li><a id="bot'.$i.'" style="'.$style.'" href="/admin/config/'.$i.'">'.e($ownbot["name"]).'</a></li>';
							echo "\n";
							$i++;
						}
						?>
						<li class="spacer"></li>
						<li><a href="https://webkicks.de/forum/viewforum.php?f=29">Support &amp; Dokumentation</a></li>
						<li><a href="https://wkprojects.org/chat">Chat</a></li>
					</ul>
				</div>
				<div id="header">
					<img src="/style/banner.png" alt="Banner wkQB.de" />
				</div>
				<div class="clear"></div>
			</div>
