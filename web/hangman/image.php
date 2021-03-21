<?php

header("Content-Type: image/gif");
$mode = $_GET['mode'];
$color = $_GET['color'];
$count = $_GET['count'];
$im = file_get_contents("$mode/hm$count.gif");
$im = bin2hex($im);
$im = str_replace("ff6600", $color, $im);
$im = pack("H*" , $im);
echo $im;
