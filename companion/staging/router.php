<?php
$uri=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));
if(!in_array($_SERVER['REMOTE_ADDR'],['127.0.0.1','::1'],true)||preg_match('~(^|/)\.|wp-content/database|debug\.log|wp-config|\.sqlite|\.sql|wp-cron\.php|wp-content/uploads/.*\.php~i',$uri)){http_response_code(404);exit;}
if(is_file($_SERVER['DOCUMENT_ROOT'].$uri))return false;
require $_SERVER['DOCUMENT_ROOT'].'/index.php';
