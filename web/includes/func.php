<?php
require_once __DIR__ . '/../../vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../..');
$dotenv->safeLoad();
$loader = new \Twig\Loader\FilesystemLoader(__DIR__ . '/../../templates');
$twig = new \Twig\Environment($loader, [
    'cache' => '/tmp/twig',
    'auto_reload' => true
]);
$twig->addFilter(
	new \Twig\TwigFilter('base64_encode', 'base64_encode')
);
if ($_ENV['USE_FORWARDED_HEADERS'] === "1") {
  define("URL", $_SERVER['HTTP_X_FORWARDED_PROTO'] . "://" . $_SERVER['HTTP_X_FORWARDED_HOST']);
} else {
  define("URL", $_SERVER["REQUEST_SCHEME"]."://".$_SERVER['HTTP_HOST']);
}
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(0, "/", $_SERVER['SERVER_NAME'], true, true);
}
require("api.php");
setlocale (LC_TIME, 'de_DE.UTF-8', 'de_DE', 'de_DE.UTF8', 'ge');
//$options = explode("\n",$globconf);
define("BOTVERSION","5.0");

// PDO connection, the only database connection
$db = \Wkqb\Database::fromEnv($_ENV);

function redirect($location, $script = false) {
	if (!$script) {
		header("Location: ".str_replace("&amp;", "&", $location));
		exit;
	} else {
		die("<script type='text/javascript'>document.location.href='".str_replace("&amp;", "&", $location)."'</script>\n");
		exit;
	}
}

function arrayDuplicate($array){
	return array_unique(array_diff_assoc($array,array_unique($array)));
}

function array_iunique($array) {
    return array_intersect_key($array,array_unique(array_map("strtolower",$array)));
}

function createSubNav($myID,$bot_id){
	$userbots = getOwnBots($myID);
	$masterlink = ($userbots[$bot_id]["master"]==$myID)?'/admin/master/'.$bot_id:'/admin/removebot/'.$bot_id;
	$masterdesc = ($userbots[$bot_id]["master"]==$myID)?'Master':'Bot abgeben';
	return [
		'Allgemein' => '/admin/config/'.$bot_id,
		'Sprüche' => '/admin/quotes/'.$bot_id,
		'Spruchliste' => '/admin/quotelist/'.$bot_id,
		'Hangman' => '/admin/hangman/'.$bot_id,
		'Quiz' => '/admin/quiz/'.$bot_id,
		'Wordmix' => '/admin/wordmix/'.$bot_id,
		'Begrüßungen' => '/admin/greetings/'.$bot_id,
		'Eigene Befehle' => '/admin/cmds/'.$bot_id,
		'KI' => '/admin/ki/'.$bot_id,
		'Umfragen' => '/admin/polls/'.$bot_id,
		'Kalender' => '/admin/calendar/'.$bot_id,
		'Log' => '/admin/log/' . $bot_id,
		$masterdesc => $masterlink,
	];
}

function createImagesFolder($topFolder, $newColor, $oldColor="ff6600"){
    if($handle = opendir("$topFolder$oldColor")){
		mkdir("$topFolder$newColor", 0755);
		while (false !== ($file = readdir($handle))) {
			if(!preg_match("/.gif$/i", $file))continue;
    //echo "$filen";
			$fileCont = file_get_contents("$topFolder$oldColor/$file");
			$fileCont = bin2hex($fileCont);
    //echo $fileCont."<br>";
			$fileCont = str_replace($oldColor, $newColor, $fileCont);
			$fileCont = pack("H*" , $fileCont);
			file_put_contents("$topFolder$newColor/$file", $fileCont, FILE_BINARY);
		}
		closedir($handle);
	}
}
function getBase64Image($imageFile, $color, $oldColor="ff6600"){
	$fileCont = file_get_contents($imageFile);
    //echo "/*color: $color*/";
    $fileCont = bin2hex($fileCont);
    $fileCont = preg_replace("/$oldColor/", $color, $fileCont);
    $fileCont = pack("H*" , $fileCont);
    //file_put_contents("$topFolder$oldColor/$color.gif", $fileCont, FILE_BINARY);
    return base64_encode($fileCont);
}

require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/passwords.inc.php';
require_once __DIR__ . '/bots.inc.php';
