<?php
$nivelSalidaNota = ob_get_level();

if (
    is_string($_POST["action"] ?? null) &&
    in_array(
        trim($_POST["action"]),
        [
            "generarPdfNotaVenta",
            "generarPdfReporteFinanciero"
        ],
        true
    )
) {
    ob_start();
}

date_default_timezone_set('America/Mexico_City');

define("DEBUG_NOTA_PDF", false);
define("DEBUG_ABONOS", false);
define("DEBUG_PRODUCTOS", false);

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, private");
header("X-Content-Type-Options: nosniff");

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/sesion.php';
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/consultas.php';

// RECIBIR EL JWT DEL COLABORADOR

$tokenColaborador = array_key_exists('tokenColaborador', $_POST)
    ? (is_string($_POST['tokenColaborador'])
        ? $_POST['tokenColaborador'] : '')
    : null;

// VALIDAR EL ACCESO DESDE EL CONSTRUCTOR

$consultas = new consultas($tokenColaborador);

unset($tokenColaborador);


// CARGAR LOS MÓDULOS DEL SISTEMA

require_once __DIR__ . "/utils.php";
require_once __DIR__ . "/notaVenta.php";
require_once __DIR__ . "/ticketVenta.php";
require_once __DIR__ . "/cotizacionVenta.php";

$action = is_string($_POST["action"] ?? null)
    ? trim($_POST["action"]) : "";

$utils = new utils();
$response = [];

switch ($action) {
    case "getResumenInicial":
        $response = $consultas->getResumenInicial($_POST);
        break;

    // REPORTES FINANCIEROS

    case "getContextoReportes":

        $response = $consultas->getContextoReportes();
        break;

    case "getReporteFinanciero":

        $response = $consultas->getReporteFinanciero($_POST);
        break;

    case "generarPdfReporteFinanciero":

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $response = $consultas->generarPdfReporteFinanciero($_POST);

        while (ob_get_level() > $nivelSalidaNota) {
            ob_end_clean();
        }

        if (
            ($response["status"] ?? "") === "ok" &&
            isset($response["results"]["pdf"])
        ) {

            $pdf = $response["results"]["pdf"];

            if (
                !is_string($pdf) ||
                substr($pdf, 0, 5) !== "%PDF-"
            ) {

                $response = [
                    "status" => "error",
                    "answer" => "No se generó un PDF válido.",
                    "code" => 500
                ];

                break;
            }

            http_response_code(200);

            header("Content-Type: application/pdf", true);

            header(
                'Content-Disposition: attachment; ' .
                'filename="Reporte_financiero_SM_Corp.pdf"'
            );

            print $pdf;
            exit;
        }

        break;
        
    case "getCajasVenta":
        $response = $consultas->getCajasVenta();
        break;

    case "buscarProductosVenta":
        $response = $consultas->buscarProductosVenta($_POST);
        break;

    case "getContextoVenta":
        $response = $consultas->getContextoVenta();
        break;

    case "calcularPreciosVenta":
        $response = $consultas->calcularPreciosVenta($_POST);
        break;

    case "getUnidadProducto":
        $response = $consultas->getUnidadProducto($_POST);
        break;

    // ADMINISTRACIÓN DE PRODUCTOS Y SERVICIOS

    case "getCatalogosProductos":
        $response = $consultas->getCatalogosProductos();
        break;

    case "getCategoriasProductos":
        $response = $consultas->getCategoriasProductos();
        break;

    case "guardarCategoriaProducto":
        $response = $consultas->guardarCategoriaProducto($_POST);
        break;
        
    case "getProductos":
        $response = $consultas->getProductos($_POST);
        break;
        
    case "getProducto":
        $response = $consultas->getProducto($_POST);
        break;
    
    case "buscarProductoPorBarcode":
        $response = $consultas->buscarProductoPorBarcode($_POST);
        break;
        
    case "guardarProducto":
        $response = $consultas->guardarProducto($_POST);
        break;
        
    case "eliminarProducto":
        $response = $consultas->eliminarProducto($_POST);
        break;

    case "compartirProducto":
        $response = $consultas->compartirProducto($_POST);
        break;

    case "generarQRProducto":
        $response = $consultas->compartirProducto($_POST, true);
        break;
        
    case "getVentas":
        $response = $consultas->getVentas($_POST);
        break;

    case "getVentaEdicion":
        $response = $consultas->getVentaEdicion($_POST);
        break;

    case "cancelarVenta":
        $response = $consultas->cancelarVenta($_POST);
        break;
 
    case "guardarVentaNota":
        $response = $consultas->guardarVentaNota($_POST);
        break;
        
    case "guardarVentaRapida":
        $response = $consultas->guardarVentaRapida($_POST);
        break;

    case "guardarVentaRapida_anterior":

        $response = $consultas->guardarVentaRapida($_POST);

        // PREPARAR TICKET DE LA VENTA REGISTRADA

        if (
            ($response["status"] ?? "") === "ok" &&
            !empty($response["results"]["id"]) &&
            empty($response["results"]["inventario_pendiente"]) &&
            ($_POST["preparar_ticket"] ?? "") === "1"
        ) {

            try {

                $ticket = $consultas->generarTicketVenta([
                    "id" => $response["results"]["id"],
                    "ancho" => $_POST["ancho_ticket"] ?? ""
                ]);

                if (($ticket["status"] ?? "") === "ok") {

                    $response["results"]["ticket_pdf"] =
                        $ticket["results"];

                } else {

                    $response["results"]["ticket_pdf"] = null;

                    $response["results"]["ticket_error"] =
                        $ticket["answer"] ??
                        "No fue posible preparar el ticket.";
                }

            } catch (Throwable $e) {

                $response["results"]["ticket_pdf"] = null;

                $response["results"]["ticket_error"] =
                    "No fue posible preparar el ticket.";
            }
        }

        break;

    // CONTROL DE ENTREGAS

    case "getEntregasVenta":

        $response = $consultas->getEntregasVenta($_POST);

        break;

    case "registrarEntregaVenta":

        $response = $consultas->registrarEntregaVenta($_POST);

        break;

    case "getCatalogosCosteo":
        $response = $consultas->getCatalogosCosteo($_POST);
        break;

    case "operarCosteoComercial":
        $response = $consultas->operarCosteoComercial($_POST);
        break;

    case "guardarCatalogoCosteo":
        $response = $consultas->guardarCatalogoCosteo($_POST);
        break;

    case "cambiarEstadoCatalogoCosteo":
        $response = $consultas->cambiarEstadoCatalogoCosteo($_POST);
        break;

    case "cotizarMaterial":
        $response = $consultas->cotizarMaterial($_POST, false);
        break;

    case "guardarCotizacionCosteo":
        $response = $consultas->cotizarMaterial($_POST, true);
        break;
        
    case "guardarCotizacionMaterial":
        $response = $consultas->cotizarMaterial($_POST, true);
        break;

    case "generarPdfNotaVenta":

        // LIBERAR EL BLOQUEO DE SESIÓN

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $idVenta = isset($_POST["id"]) ? (int)$_POST["id"] : 0;

        $inicio = hrtime(true);

        $response = $consultas->generarPdfNotaVenta($idVenta, $_POST);

        // EVITAR SALIDAS ADICIONALES EN EL DOCUMENTO

        if (ob_get_level() > $nivelSalidaNota) {

            $salida = ob_get_clean();

            if ($salida !== false && $salida !== "") {
                error_log(
                    "Nota de venta: salida adicional de " .
                    strlen($salida) . " bytes."
                );
            }
        }

        // ENTREGAR EL PDF BINARIO

        if (
            ($response["status"] ?? "") === "ok" &&
            isset($response["results"]["pdf"])
        ) {

            $archivo = $response["results"]["pdf"];

            if (
                !is_string($archivo) ||
                !str_starts_with($archivo, "%PDF-")
            ) {

                error_log("Nota de venta: contenido PDF inválido.");

                $response = [
                    "status" => "error",
                    "answer" => "PHP no generó un PDF binario válido.",
                    "code" => 500
                ];

                break;
            }

            http_response_code(200);

            header("Content-Type: application/pdf", true);

            header(
                'Content-Disposition: inline; filename="' .
                $response["results"]["nombre"] . '"'
            );

            header(
                "X-CSM-Copias-Nota: " .
                (int)$response["results"]["copias"]
            );

            header(
                "Server-Timing: nota;dur=" .
                number_format(
                    (hrtime(true) - $inicio) / 1000000,
                    2, ".", ""
                )
            );

            echo $archivo;

            exit;
        }

        break;
        
    case "generarDocumentosNotaVenta":
        $response = $consultas->generarDocumentosNotaVenta($_POST);
        break;
        
    case "generarTicketVenta":
        $response = $consultas->generarTicketVenta($_POST);
        break;

    case "getControlCaja":
        $response = $consultas->getControlCaja($_POST);
        break;
        
    case "abrirCaja":
        $response = $consultas->abrirCaja($_POST);
        break;
    
    case "cerrarCaja":
        $response = $consultas->cerrarCaja($_POST);
        break;
    
    case "getEgresos":
        $response = $consultas->getEgresos();
        break;

    case "guardarCategoriaEgreso":
        $response = $consultas->guardarCategoriaEgreso($_POST);
        break;
    
    case "guardarEgreso":
        $response = $consultas->guardarEgreso($_POST);
        break;
        
    case "getCuentas":
        $response = $consultas->getCuentas($_POST);
        break;
    
    case "crearCuenta":
        $response = $consultas->crearCuenta($_POST);
        break;
    
    case "getDetalleCuenta":
        $response = $consultas->getDetalleCuenta($_POST);
        break;
    
    case "registrarAbonoCuenta":
        $response = $consultas->registrarAbonoCuenta($_POST);
        break;
    
    case "getAbonoGlobalCliente":
        $response = $consultas->getAbonoGlobalCliente($_POST);
        break;

    case "registrarAbonoGlobalCliente":
        $response = $consultas->registrarAbonoGlobalCliente($_POST);
        break;
        
    case "getPersonasCuentas":
        $response = $consultas->getPersonasCuentas($_POST);
        break;
    
    case "getAbonosCuentas":
        $response = $consultas->getAbonosCuentas($_POST);
        break;

    case "generarConcentradoCxc":
        $response = $consultas->generarConcentradoCxc($_POST);
        break;

    case "getClientes":
        $response = $consultas->getClientes($_POST);
        break;

    case "guardarCliente":
        $response = $consultas->guardarCliente($_POST);
        break;

    case "eliminarCliente":
        $response = $consultas->eliminarCliente($_POST);
        break;

    case "getCatalogosClientes":
        $response = $consultas->getCatalogosClientes();
        break;

    case "guardarCatalogoCliente":
        $response = $consultas->guardarCatalogoCliente($_POST);
        break;

    case "getTasasFinanciamiento":
        $response = $consultas->getTasasFinanciamiento($_POST);
        break;

    case "getComisiones":
        $response = $consultas->getComisiones($_POST);
        break;
        
    case "guardarComision":
        $response = $consultas->guardarComision($_POST);
        break;
        
    case "eliminarComision":
        $response = $consultas->eliminarComision($_POST);
        break;

    case "guardarTasaFinanciamiento":
        $response = $consultas->guardarTasaFinanciamiento($_POST);
        break;

    case "cambiarEstadoTasaFinanciamiento":
        $response = $consultas->cambiarEstadoTasaFinanciamiento($_POST);
        break;

    case "eliminarTasaFinanciamiento":
        $response = $consultas->eliminarTasaFinanciamiento($_POST);
        break;

    case "getPaisesEstados":
        $response = $utils->getPaisesEstados($_POST);
        break;

    case "getMonedas":
        $response = $utils->getMonedas();
        break;
        
    case "getColaboradores":
        $response = $consultas->getColaboradores($_POST);
        break;
        
    case "guardarColaborador":
        $response = $consultas->guardarColaborador($_POST);
        break;
        
    case "eliminarColaborador":
        $response = $consultas->eliminarColaborador($_POST);
        break;

    /*case "getPreparacionValesMaterial":
        $response = $consultas->getPreparacionValesMaterial($_POST);
        break;
        
    case "guardarValeMaterial":
        $response = $consultas->guardarValeMaterial($_POST);
        break;
        
    case "confirmarValeMaterial":
        $response = $consultas->confirmarValeMaterial($_POST);
        break;
        
    case "anularValeMaterial":
        $response = $consultas->anularValeMaterial($_POST);
        break;*/

    // VALES DE MATERIAL - PENDIENTES DE INTEGRACIÓN CON COMPRAS

    case "getPreparacionValesMaterial":
    case "guardarValeMaterial":
    case "confirmarValeMaterial":
    case "anularValeMaterial":

        $response = [

            "status" => "warning",
            "answer" => "El módulo de vales se encuentra en preparación.",
            "code" => 410
        ];

        break;

    case "getAlmacenes":
        $response = $consultas->getAlmacenes($_POST);
        break;
        
    case "getInventarioAlmacen":
        $response = $consultas->getInventarioAlmacen($_POST);
        break;
        
    case "getMovimientosAlmacen":
        $response = $consultas->getMovimientosAlmacen($_POST);
        break;
        
    case "guardarMovimientoAlmacen":
        $response = $consultas->guardarMovimientoAlmacen($_POST);
        break;

    case "guardarAjustesAlmacen":
        $response = $consultas->guardarAjustesAlmacen($_POST);
        break;

    case "getDatosEmpresa":
        $response = $consultas->getDatosEmpresa();
        break;

    case "guardarDatosEmpresa":
        $response = $consultas->guardarDatosEmpresa(
            $_POST,
            $_FILES["img_empresa"] ?? null
        );
        break;

    case "getSucursales":
        $response = $consultas->getSucursales();
        break;

    case "guardarSucursal":
        $response = $consultas->guardarSucursal($_POST);
        break;

    case "eliminarSucursal":
        $response = $consultas->eliminarSucursal($_POST);
        break;

    // COTIZACIONES

    case "getContextoCotizacion":
        $response = $consultas->getContextoVenta(true);
        break;

    case "getCotizaciones":
        $response = $consultas->getCotizaciones($_POST);
        break;

    case "getCotizacion":
        $response = $consultas->getCotizacion($_POST);
        break;

    case "calcularCotizacion":
        $response = $consultas->guardarCotizacion($_POST, false);
        break;

    case "guardarCotizacion":
        $response = $consultas->guardarCotizacion($_POST);
        break;

    case "cambiarEstadoCotizacion":
        $response = $consultas->cambiarEstadoCotizacion($_POST);
        break;

    case "generarPdfCotizacion":
        $response = $consultas->generarPdfCotizacion($_POST);
        break;

    default:
        $response["status"] = "warning";
        $response["answer"] = "La acción solicitada no es válida.";
        $response["code"] = 400;
        break;
}

http_response_code(isset($response["code"]) ? (int)$response["code"] : 500);
print json_encode($response, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
?>