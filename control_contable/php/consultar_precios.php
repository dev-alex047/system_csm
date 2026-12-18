<?php
ob_start();

date_default_timezone_set('America/Mexico_City');

header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

$action = isset($_POST["action"]) && is_string($_POST["action"])
    ? trim($_POST["action"]) : "";

$response = [];

try {

    require_once __DIR__ . "/conexion.php";
    require_once __DIR__ . "/consultas.php";

    $consultas = new consultas();

    switch ($action) {

        case "consultarPreciosPublicos":
            $response = $consultas->consultarPreciosPublicos($_POST);
            break;

        case "generarPdfCotizacionPublica":
            $response = $consultas->generarPdfCotizacionPublica($_POST);
            break;

        default:
            $response["status"] = "warning";
            $response["answer"] = "La acción solicitada no es válida.";
            $response["code"] = 400;
            break;

    }

} catch (Throwable $e) {

    error_log("API pública de precios: " . $e->getMessage());

    $response = [
        "status" => "error",
        "answer" => "No fue posible realizar la consulta.",
        "code" => 500
    ];

}

ob_end_clean();

http_response_code(isset($response["code"]) ? (int)$response["code"] : 500);

// DESCARGAR COTIZACIÓN PDF

if ($action === "generarPdfCotizacionPublica" && ($response["status"] ?? "") === "ok") {

    $archivo = $response["results"];

    header("Content-Type: application/pdf");
    header('Content-Disposition: attachment; filename="' . $archivo["nombre"] . '"');

    print $archivo["contenido"];

    exit;

}

// RESPUESTA JSON

header("Content-Type: application/json; charset=utf-8");

print json_encode(
    $response,
    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
);