<?php

date_default_timezone_set('America/Mexico_City');

require_once __DIR__ . '/../../../php/sesion.php';
require_once __DIR__ . '/../../../php/conexion.php';
require_once __DIR__ . '/consultas.php';

// RECIBIR EL JWT DEL COLABORADOR

$tokenColaborador = array_key_exists('tokenColaborador', $_POST)
    ? (is_string($_POST['tokenColaborador'])
        ? $_POST['tokenColaborador'] : '')
    : null;

// VALIDAR EL ACCESO DESDE EL CONSTRUCTOR

$consultas = new consultas($tokenColaborador);

unset($tokenColaborador);

$action = is_string($_POST["action"] ?? null)
    ? trim($_POST["action"]) : "";

$response = [];

switch ($action) {

    case "getProveedores":
        $response = $consultas->getProveedores($_POST);
        break;

    case "getProveedor":
        $response = $consultas->getProveedor($_POST);
        break;

    case "guardarProveedor":
        $response = $consultas->guardarProveedor($_POST);
        break;

    case "eliminarProveedor":
        $response = $consultas->eliminarProveedor($_POST);
        break;

    default:
        $response["status"] = "warning";
        $response["answer"] = "La acción solicitada no es válida.";
        $response["code"] = 400;
        break;
}

http_response_code(isset($response["code"]) ? (int)$response["code"] : 500);

print json_encode(
    $response,
    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
);
?>