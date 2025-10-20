<?php
ini_set("default_charset","ISO-8859-1");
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
  define("URL", $_SERVER['HTTP_X_FORWARDED_PROTO'] . "://" . $_SERVER['HTTP_X_FORWARDED_HOST']."/");
  define("DOMAIN", $_SERVER['HTTP_X_FORWARDED_HOST']);
} else {
  define("URL", $_SERVER["REQUEST_SCHEME"]."://".$_SERVER['HTTP_HOST']."/");
  define("DOMAIN", $_SERVER['HTTP_HOST']);
}
if (session_status() == PHP_SESSION_NONE) {
    session_set_cookie_params(0, "/", DOMAIN, true, true);
}
require("api.php");
setlocale (LC_ALL, 'de_DE ISO-8859-1', 'de_DE', 'de_DE.UTF8', 'ge');
//$options = explode("\n",$globconf);
define("BOTVERSION","5.0");

function dbconnect() {
	global $dbuser,$dbname;
        $db_connect = mysqli_init();
        if (intval($_ENV["DB_USE_SSL"]) === 1 && !in_array($_ENV["DB_HOST"], ["127.0.0.1", "localhost"])) {
                $db_connect->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, true);
                $db_connect->ssl_set(NULL, NULL, $_ENV["DB_SSL_CA_FILE"], NULL, NULL);
        }
        $db_connect->real_connect($_ENV["DB_HOST"], $_ENV["DB_USER"], $_ENV["DB_PASS"], $_ENV["DB_NAME"]);
	//$db_connect = mysqli_connect($_ENV["DB_HOST"], $_ENV["DB_USER"], $_ENV["DB_PASS"], $_ENV["DB_NAME"]);
	$db_connect->set_charset("latin1");
	if (!$db_connect) {
		die("<div style='font-family:Verdana;text-align:center;'><strong>Konnte keine Datenbankverbindung aufbauen</strong></div>");
	} else {
		return $db_connect;
	}
}
$dblink = dbconnect();
function dbclose(){
	global $dblink;
	mysqli_close($dblink);
}

function dbquery($query) {
	global $dblink;
	$result = mysqli_query($dblink, $query);
	if (!$result) {
		echo mysqli_error($dblink);
		return false;
	} else {
		return $result;
	}
}

function dbrows($query) {
	global $dblink;
	$result = mysqli_num_rows($query);
	return $result;
}

function dbarray($query) {
	global $dblink;
	$result = mysqli_fetch_array($query);
	if (!$result) {
		echo mysqli_error($dblink);
		return false;
	} else {
		return $result;
	}
}

function dbescape($query) {
	global $dblink;
	$result=mysqli_real_escape_string($dblink, $query);
	return $result;
}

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

function addQuotes($str) {
  return "'" . dbescape($str) . "'";
}

require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/passwords.inc.php';
require_once __DIR__ . '/bots.inc.php';
