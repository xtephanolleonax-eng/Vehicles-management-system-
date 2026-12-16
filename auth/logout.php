<?php
session_start();
$_SESSION = [];
session_destroy();
header('Location: /parking/auth/login.php');
exit;
