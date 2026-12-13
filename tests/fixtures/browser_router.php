<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$assets = realpath(dirname(__DIR__,2).'/public/assets');
$file = realpath(dirname(__DIR__,2).$path);
if ($file && str_starts_with($file,$assets.'/') && is_file($file) && in_array(pathinfo($file,PATHINFO_EXTENSION),['js','css','json','woff','woff2','png','jpg','svg','webp'],true)) return false;
require dirname(__DIR__,2).'/index.php';
