<?php

require_once __DIR__ . '/jwtsl.php';

$jwt = new jwtsl();

$token = $jwt->encryptCorp(1);

echo $token;

/*$token = "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJjb3JwX2lkIjoxLCJpc3MiOiJzbWNvcnAiLCJhdWQiOiJzbWNvcnAtc2VsZWNjaW9uIiwiaWF0IjoxNzk3OTU1ODMzLCJleHAiOjE3OTc5NTY0MzMsInRpcG8iOiJDT1JQIn0.HACJs0P-adGuKg8ZZRGUIXl-SmtnyZdMzJjfqUHcY4w";

$datos = $jwt->decryptCorp($token);

if ($datos !== null) {
    $corp_id = $datos['corp_id'];
}

echo json_encode($datos, JSON_UNESCAPED_UNICODE);*/