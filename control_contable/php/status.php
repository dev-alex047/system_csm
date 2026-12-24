<?php

date_default_timezone_set('America/Mexico_City');

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');

ini_set('display_errors', 0);
ini_set('log_errors', 1);

error_reporting(E_ALL);

$json = [];

try {

    if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {

        header("Allow: POST");

        $json = [

            "status" => "warning",
            "answer" => "Método no permitido.",
            "code" => 405
        ];

    } else {

        $action = is_string($_POST["action"] ?? null)
            ? trim($_POST["action"])
            : "";

        switch ($action) {

            // CONSULTAR VENTA MEDIANTE QR

            case "consultarVentaQR":
            case "consultarProductoQR":

                $token = $_POST["token"] ?? null;

                if (
                    !is_string($token) ||
                    !preg_match('/\A[A-Za-z0-9_-]{22}\z/', $token)
                ) {

                    $json = [

                        "status" => "warning",
                        "answer" => "El código de consulta no es válido.",
                        "code" => 400
                    ];

                    break;
                }

                require_once __DIR__ . "/conexion.php";
                require_once __DIR__ . "/consultas.php";

                $consultas = new consultas(null, true);

                if ($action === "consultarVentaQR") {
                    $json = $consultas->consultarVentaQR($_POST);
                } else {
                    $json = $consultas->consultarProductoQR($_POST);
                }

                break;

            default:

                $json = [

                    "status" => "warning",
                    "answer" => "Acción no disponible.",
                    "code" => 400
                ];

                break;
        }
    }

} catch (Throwable $e) {

    error_log(
        "Error en portal público SM Corp: " .
        get_class($e) . " - " . $e->getCode()
    );

    $json = [

        "status" => "error",
        "answer" => "El servicio de consulta no está disponible temporalmente.",
        "code" => 500
    ];
}

http_response_code((int)($json["code"] ?? 500));

print json_encode(
    $json,
    JSON_UNESCAPED_UNICODE |
    JSON_INVALID_UTF8_SUBSTITUTE
);