<?php
if (PHP_SAPI !== 'cli-server' || $_SERVER['REMOTE_ADDR'] !== '127.0.0.1') exit;
if (in_array($_SERVER['REQUEST_URI'], ['/global','/namespace','/multi','/matomo.php','/essential'],true)) file_put_contents(__DIR__.'/gate.log',$_SERVER['REQUEST_URI']."\n",FILE_APPEND | LOCK_EX);
echo 'ok';
