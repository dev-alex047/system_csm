<?php

date_default_timezone_set('America/Mexico_City');

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, private");
header("X-Content-Type-Options: nosniff");

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

$raiz = dirname(__DIR__, 3);

require_once $raiz . '/php/sesion.php';
require_once $raiz . '/php/conexion.php';

require_once __DIR__ . '/consultas.php';
//require_once __DIR__ . '/ordenCompraPdf.php';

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
    $consultas = new consultas($_POST["tokenColaborador"]);
} catch (Throwable $e) {

    $response = consultas::respuestaError($e);

    http_response_code($response["code"]);

    print json_encode($response, JSON_UNESCAPED_UNICODE);

    exit;

}

// RECIBIR LA ACCIÓN

$action = is_string($_POST["action"] ?? null) ? trim($_POST["action"]) : "";

// IDENTIFICAR EL TIPO DE OPERACIÓN

$tipoOperacion = $_POST["tipo_operacion"] ?? "ordenes_compra";

if (!is_string($tipoOperacion) || !in_array($tipoOperacion, ["ordenes_compra", "compras_inventario"], true)) {

    $response["status"] = "warning";
    $response["answer"] = "Tipo de operación no válido.";
    $response["code"] = 400;

    http_response_code(400);

    print json_encode($response, JSON_UNESCAPED_UNICODE);

    exit;
}

$inventario = $tipoOperacion === "compras_inventario";

// ACCIONES DISPONIBLES PARA COMPRAS DE INVENTARIO

if (
    $inventario &&
    !in_array(
        $action,
        [
            "getContextoOrdenCompra",
            "buscarProductosOrdenCompra",
            "getPresentacionesCompra",
            "getOrdenesCompra",
            "getOrdenCompra",
            "calcularOrdenCompra",
            "guardarOrdenCompra"
        ],
        true
    )
) {

    $response["status"] = "warning";
    $response["answer"] = "La acción no está disponible para compras de inventario.";
    $response["code"] = 501;

    http_response_code(501);

    print json_encode(
        $response,
        JSON_UNESCAPED_UNICODE
    );

    exit;

}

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

    // CONSULTAR REGISTROS

    case "getOrdenesCompra":

        $response = $consultas->getOrdenesCompra(
            $_POST,
            $inventario
        );

        break;

    case "getOrdenCompra":

        $response = $consultas->getOrdenCompra(
            $_POST,
            $inventario
        );

        break;

    // CALCULAR Y REGISTRAR

    case "calcularOrdenCompra":

        $response = $consultas->guardarOrdenCompra(
            $_POST,
            false,
            $inventario
        );

        break;

    case "guardarOrdenCompra":

        $response = $consultas->guardarOrdenCompra(
            $_POST,
            true,
            $inventario
        );

        break;

    // ESTADOS Y AUTORIZACIONES

     case "cambiarEstadoOrdenCompra":

        $response = $consultas->cambiarEstadoOrdenCompra($_POST);
        break;

    case "cerrarOrdenCompra":

        $response = $consultas->cerrarOrdenCompra($_POST);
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