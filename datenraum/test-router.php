<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($p, '/api/')) { require '/home/user/srv/mate-dev/public/api/index.php'; return true; }
return false;
