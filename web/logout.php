<?php
session_start();
require("includes/func.php");
unset($_SESSION);
session_destroy();
redirect("/start");
?>