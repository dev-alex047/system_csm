<?php

date_default_timezone_set('America/Mexico_City');

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, private");
header("X-Content-Type-Options: nosniff");

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

$raiz = dirname(__DIR__, 2);

require_once $raiz . '/php/sesion.php';
require_once $raiz . '/php/conexion.php';

require_once __DIR__ . '/consultas.php';
require_once __DIR__ . '/ordenCompraPdf.php';

// VALIDAR EL TOKEN DEL COLABORADOR

$response = [];

if (
    empty($_POST["tokenColaborador"]) ||
    !is_string($_POST["tokenColaborador"])
) {

    $response["status"] = "warning";
    $response["answer"] = "No existe una sesión válida.";
    $response["code"] = 401;

    http_response_code(401);

    print json_encode(
        $response,
        JSON_UNESCAPED_UNICODE
    );

    exit;

}

// VALIDAR EL ACCESO DESDE EL CONSTRUCTOR

try {

    $consultas = new consultasOrdenesCompra(
        $_POST["tokenColaborador"]
    );

} catch (Throwable $e) {

    $response = consultasOrdenesCompra::respuestaError($e);

    http_response_code($response["code"]);

    print json_encode(
        $response,
        JSON_UNESCAPED_UNICODE
    );

    exit;

}

// RECIBIR LA ACCIÓN

$action = is_string($_POST["action"] ?? null)
    ? trim($_POST["action"]) : "";

switch ($action) {

    // CONTEXTO GENERAL

    case "getContextoOrdenCompra":

        $response = $consultas->getContextoOrdenCompra();
        break;

    // PRODUCTOS Y PRESENTACIONES

    case "buscarProductosOrdenCompra":

        $response = $consultas->buscarProductosOrdenCompra($_POST);
        break;

    case "getPresentacionesCompra":

        $response = $consultas->getPresentacionesCompra($_POST);
        break;

    // CONSULTAR ÓRDENES DE COMPRA

    case "getOrdenesCompra":

        $response = $consultas->getOrdenesCompra($_POST);
        break;

    case "getOrdenCompra":

        $response = $consultas->getOrdenCompra($_POST);
        break;

    // CALCULAR, REGISTRAR Y EDITAR

    case "calcularOrdenCompra":

        $response = $consultas->guardarOrdenCompra($_POST, false);
        break;

    case "guardarOrdenCompra":

        $response = $consultas->guardarOrdenCompra($_POST);
        break;

    // ESTADOS Y AUTORIZACIONES

    case "cambiarEstadoOrdenCompra":

        $response = $consultas->cambiarEstadoOrdenCompra($_POST);
        break;

    // DOCUMENTOS PDF

    case "generarPdfOrdenCompra":

        $response = $consultas->generarPdfOrdenCompra($_POST);
        break;

    default:

        $response["status"] = "warning";
        $response["answer"] = "La acción solicitada no es válida.";
        $response["code"] = 400;

        break;

}

http_response_code((int)($response["code"] ?? 500));

print json_encode($response,JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

?>