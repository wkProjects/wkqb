<?php
// mode, color and count are validated by the route (config/routes.php)
$image = __DIR__ . '/../web/hangman/' . $_GET['mode'] . '/hm' . (int) $_GET['count'] . '.gif';
if (!is_file($image)) {
    http_response_code(404);
    exit;
}
header("Content-Type: image/gif");
header("X-Content-Type-Options: nosniff");
echo pack("H*", str_replace("ff6600", strtolower($_GET['color']), bin2hex(file_get_contents($image))));
