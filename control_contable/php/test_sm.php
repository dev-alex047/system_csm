<?php

require_once __DIR__ . '/jwtsl.php';

$jwt = new jwtsl();

$token = $jwt->encryptCorp(1);

echo $token;