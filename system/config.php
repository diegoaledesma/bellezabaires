<?php
// FILE: /profesionales/system/config.php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

define('DB_HOST', 'localhost');
define('DB_USER', 'u118629991_profesionales');
define('DB_PASS', 'piZNai$Je3');
define('DB_NAME', 'u118629991_profesionales');

define('SITE_URL', 'https://bellezabaires.com.ar/profesionales');
define('UPLOADS_PATH', '../uploads/');
define('UPLOADS_URL', SITE_URL . '/uploads/');

define('EMAIL_FROM', 'info@bellezabaires.com.ar');
define('EMAIL_NAME', 'Belleza Baires');

date_default_timezone_set('America/Argentina/Buenos_Aires');
?>