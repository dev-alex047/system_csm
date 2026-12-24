<?php

require_once __DIR__ . '/jwtsl.php';
require_once __DIR__ . '/qr.php';

$jwt = new jwtsl();
$qr = new QR();

$imagen = $qr->generarDataUri('https://marite.com.mx/');

echo '<img src="' . htmlspecialchars($imagen, ENT_QUOTES, 'UTF-8') . '" width="250" alt="Código QR">';

/*$token = $jwt->encryptCorp(1);

echo $token;*/

/*$token = "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJjb3JwX2lkIjoxLCJpc3MiOiJzbWNvcnAiLCJhdWQiOiJzbWNvcnAtc2VsZWNjaW9uIiwiaWF0IjoxNzk3OTU2OTgzLCJleHAiOjE3OTc5NjA1ODMsInRpcG8iOiJDT1JQIn0.pM6nF6zCv84TJcMkTDCbc2g4qjvfSvS_EJrPYMuezqU";

$datos = $jwt->decryptCorp($token);

if ($datos !== null) {
    $corp_id = $datos['corp_id'];
}

echo json_encode($datos, JSON_UNESCAPED_UNICODE);*/

