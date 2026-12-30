<?php
$servername = env('DB_HOST', 'localhost');
$username   = env('DB_USER');
$password   = env('DB_PASS');
$dbname     = env('DB_NAME');

$conn = @mysqli_connect($servername, $username, $password, $dbname);

if (!$conn) {
  error_log('[db] connect failed: ' . mysqli_connect_error());
  if (defined('CW_IS_LOCAL') && CW_IS_LOCAL) {
    die('Database connection failed: ' . mysqli_connect_error());
  }
  http_response_code(500);
  die('Service unavailable');
}

mysqli_set_charset($conn, env('DB_CHARSET', 'utf8mb4'));
