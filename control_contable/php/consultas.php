<?php

class consultas {

    private const OPERACION_INVENTARIO_VENTA = 2;

    private const COLORES_NOTA = [
        "COLOR",
        "AZUL",
        "VINO",
        "BRONCE",
        "PIZARRA",
        "GRAFITO",
        "GRIS"
    ];
   private const URL_CONSULTA_QR = 'https://sanmncorp.com/control_contable/status.html';

   private const FORMAS_PAGO_VENTA = [
    "EFECTIVO" => "Efectivo",
    "CHEQUE" => "Cheque nominativo",
    "TRANSFERENCIA" => "Transferencia electrónica",
    "TARJETA_CREDITO" => "Tarjeta de crédito",
    "TARJETA_DEBITO" => "Tarjeta de débito",
    "MONEDERO_ELECTRONICO" => "Monedero electrónico",
    "DINERO_ELECTRONICO" => "Dinero electrónico",
    "TARJETA_SERVICIOS" => "Tarjeta de servicios",
    "INTERMEDIARIO_PAGO" => "Intermediario de pago"
];

    private $conn;

    private string $corpId = '';
    private string $corpMatrizId = '';
    private string $corpOrigenId = '';

    private string $nombreSucursal = '';
    private string $nombreOperador = '';
    private string $username = '';

    private int $usuarioOperador = 0;
    private int $roleId = 0;

    public function __construct(
        ?string $tokenColaborador = null,
        bool $publico = false
    ) {
        if (!$publico) {

            require_once __DIR__ . '/sesion.php';

            // VALIDAR EL JWT Y RECUPERAR EL CONTEXTO AUTORIZADO

            $contexto = csmExigirSesion($tokenColaborador);

            $this->corpId = (string)$contexto['csm_corp_id'];
            $this->corpMatrizId = (string)$contexto['csm_corp_matriz_id'];
            $this->corpOrigenId = (string)$contexto['csm_corp_origen_id'];

            $this->nombreSucursal = (string)$contexto['csm_sucursal'];
            $this->nombreOperador = (string)$contexto['csm_nombre'];
            $this->username = (string)$contexto['csm_username'];

            $this->usuarioOperador = (int)$contexto['csm_user_id'];
            $this->roleId = (int)$contexto['csm_role_id'];

        } elseif ($tokenColaborador !== null) {
            throw new InvalidArgumentException(
                'El acceso público no admite credenciales.'
            );
        }

        $this->connectToDatabase();
    }

    private function connectToDatabase() {
        $conexion = new conexion();
        $this->conn = $conexion->getConnection();

        if (!$this->conn || $this->conn->connect_error) {
            $this->conn = null;
            return false;
        }

        $this->conn->set_charset("utf8mb4");
        $this->conn->query("SET SESSION collation_connection = 'utf8mb4_general_ci'");

        return true;
    }
 
public function getResumenInicial($data = []) {
    $json = [];

    $inicio = is_string($data["fecha_inicio"] ?? null)
        ? trim($data["fecha_inicio"]) : date("Y-m-01");

    $fin = is_string($data["fecha_fin"] ?? null)
        ? trim($data["fecha_fin"]) : date("Y-m-d");

    if (!$this->conn) {
        return [
            "status" => "error",
            "answer" => "No hay conexión con MySQL.",
            "code" => 500
        ];
    }

    try {

        if (
            !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $inicio) ||
            !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $fin)
        ) {
            throw new InvalidArgumentException(
                "Selecciona un rango de fechas válido."
            );
        }

        $fechaInicio = DateTime::createFromFormat("!Y-m-d", $inicio);
        $fechaFin = DateTime::createFromFormat("!Y-m-d", $fin);

        if (
            !$fechaInicio ||
            !$fechaFin ||
            $fechaInicio->format("Y-m-d") !== $inicio ||
            $fechaFin->format("Y-m-d") !== $fin ||
            $inicio > $fin
        ) {
            throw new InvalidArgumentException(
                "Selecciona un rango de fechas válido."
            );
        }

        if ($fechaInicio->diff($fechaFin)->days > 365) {
            throw new InvalidArgumentException(
                "El periodo máximo permitido es de 366 días."
            );
        }

        $corp = $this->corpClientes();

        $consultasPeriodo = [
            "ventas" => "
                SELECT COUNT(*) AS cantidad,
                       COALESCE(SUM(total_amount), 0) AS importe
                FROM sales
                WHERE corp_id = ?
                  AND eliminado = 0
                  AND cancelado = 0
                  AND created_at >= ?
                  AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
            ",

            "salidas" => "
                SELECT COUNT(*) AS cantidad,
                       COALESCE(SUM(amount), 0) AS importe
                FROM account_moves
                WHERE corp_id = ?
                  AND type = 'SALIDA'
                  AND status = 'PAGADO'
                  AND `date` >= ?
                  AND `date` < DATE_ADD(?, INTERVAL 1 DAY)
            ",

            "ultimas_ventas" => "
                SELECT id, client_name, payment_method,
                       total_amount, created_at
                FROM sales
                WHERE corp_id = ?
                  AND eliminado = 0
                  AND cancelado = 0
                  AND created_at >= ?
                  AND created_at < DATE_ADD(?, INTERVAL 1 DAY)
                ORDER BY created_at DESC, id DESC
                LIMIT 8
            ",

            "movimientos" => "
                SELECT id, `date`, type, origin,
                       user_reference_name, amount, status
                FROM account_moves
                WHERE corp_id = ?
                  AND `date` >= ?
                  AND `date` < DATE_ADD(?, INTERVAL 1 DAY)
                ORDER BY `date` DESC, id DESC
                LIMIT 8
            "
        ];

        $resultados = [];

        foreach ($consultasPeriodo as $clave => $sql) {

            $filas = $this->filasCosteo(
                $sql,
                [$corp, $inicio, $fin]
            );

            $resultados[$clave] = in_array(
                $clave,
                ["ultimas_ventas", "movimientos"],
                true
            ) ? $filas : $filas[0];

        }

        $consultasSaldo = [
            "caja" => "
                SELECT COUNT(*) AS cantidad,
                       COALESCE(SUM(current_balance), 0) AS saldo
                FROM cash_registers
                WHERE corp_id = ?
                  AND kind = 'CASH'
                  AND is_active = 1
            ",

            "cobrar" => "
                SELECT COUNT(*) AS cantidad,
                       COALESCE(SUM(pending_amount), 0) AS saldo
                FROM receivables
                WHERE corp_id = ?
                  AND status <> 'CANCELADO'
                  AND pending_amount > 0
            ",

            "pagar" => "
                SELECT COUNT(*) AS cantidad,
                       COALESCE(SUM(pending_amount), 0) AS saldo
                FROM payables
                WHERE corp_id = ?
                  AND status <> 'CANCELADO'
                  AND pending_amount > 0
            "
        ];

        foreach ($consultasSaldo as $clave => $sql) {
            $resultados[$clave] = $this->filaCosteo(
                $sql,
                [$corp]
            );
        }

        $analitica = $this->tendenciaResumenFinanciero($corp, $inicio, $fin);

        $json["status"] = "ok";
        $json["answer"] = "Resumen consultado correctamente.";
        $json["results"] = [
            "hoy" => date("Y-m-d"),
            "periodo" => [
                "inicio" => $inicio,
                "fin" => $fin
            ],
            "ventas" => $resultados["ventas"],
            "salidas" => $resultados["salidas"],
            "caja" => $resultados["caja"],
            "cobrar" => $resultados["cobrar"],
            "pagar" => $resultados["pagar"],
            "ultimas_ventas" => $resultados["ultimas_ventas"],
            "movimientos" => $resultados["movimientos"],
            "analitica" => $analitica
        ];
        $json["code"] = 200;

    } catch (InvalidArgumentException $e) {

        $json = [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 400
        ];

    } catch (Throwable $e) {

        error_log("Resumen contable: " . $e->getMessage());

        $json = [
            "status" => "error",
            "answer" => "No fue posible obtener el resumen contable.",
            "code" => 500
        ];

    }

    return $json;
}

private function ejecutarSqlVenta($sql, $tipos = '', $parametros = []) {
    $stmt = $this->conn->prepare($sql);
    if (!$stmt) throw new RuntimeException($this->conn->error, (int)$this->conn->errno);

    if ($tipos !== '') {
        $argumentos = [$tipos];
        foreach ($parametros as $i => &$valor) $argumentos[] = &$valor;
        unset($valor);
        if (!call_user_func_array([$stmt, 'bind_param'], $argumentos)) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException($error);
        }
    }

    if (!$stmt->execute()) {
        $error = $stmt->error;
        $codigo = (int)$stmt->errno;
        $stmt->close();
        throw new RuntimeException($error, $codigo);
    }
    return $stmt;
}

private function centavosVenta($valor) {
    if (!is_string($valor) && !is_numeric($valor)) return null;
    $valor = trim((string)$valor);
    if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $valor)) return null;
    $partes = explode('.', $valor, 2);
    return (int)$partes[0] * 100 + (int)str_pad(isset($partes[1]) ? $partes[1] : '', 2, '0');
}

private function cantidadMilesimasVenta($valor) {

    if (!is_string($valor) && !is_numeric($valor)) {
        return null;
    }

    $valor = trim((string)$valor);

    if (!preg_match(
        '/^(?:\d{1,8}(?:\.\d{1,3}0*)?|\.\d{1,3}0*)$/D',
        $valor
    )) {
        return null;
    }

    $partes = explode('.', $valor, 2);

    $decimal = str_pad(
        substr($partes[1] ?? '', 0, 3),
        3,
        '0'
    );

    return (int)$partes[0] * 1000 + (int)$decimal;

}

private function unidadCatalogoCodigo($codigo) {
    if ($codigo === '') return null;

    $stmt = $this->ejecutarSqlVenta(

    "SELECT unit
FROM products
WHERE corp_id = ?
  AND code = ?
  AND eliminado = 0
  AND modo_precio = 'NORMAL'
LIMIT 2",

    "ss",

    [
        $this->corpClientes(),
        $codigo
    ]

);

    $resultado = $stmt->get_result();
    $primera = $resultado->fetch_assoc();
    $segunda = $resultado->fetch_assoc();
    $stmt->close();

    // Solo aceptar una coincidencia inequívoca.
    if (!$primera || $segunda) return null;

    $unidad = trim((string)$primera["unit"]);
    if ($unidad === '') return null;

    if (strlen($unidad) > 40) {
        throw new InvalidArgumentException("La unidad del catálogo excede 40 caracteres.");
    }

    return $unidad;
}

private function unidadVenta($item, $codigo) {
    $catalogo = $this->unidadCatalogoCodigo($codigo);

    if ($catalogo !== null) {
        return $catalogo;
    }

    $unidad = strtoupper($this->textoVenta($item, "unidad", 40));

    
    /*$permitidas = [
        "PZA", "PAQ", "CAJA", "KG", "G", "TON",
        "M", "M2", "M3", "L", "ML", "BULTO",
        "SACO", "ROLLO", "JGO", "SERV",
        "HORA", "DIA", "VIAJE"
    ];*/


$permitidas = [];

foreach ($this->unidadesProducto() as $grupo) {

    $permitidas = array_merge(
        $permitidas,
        array_keys($grupo)
    );

}


    if (!in_array($unidad, $permitidas, true)) {
        throw new InvalidArgumentException("Selecciona una unidad válida para cada artículo.");
    }

    return $unidad;
}

public function buscarProductosVenta($data = []) {

    $json = [];

    try {

        if (!$this->conn) {

            throw new RuntimeException(
                "No existe conexión con MySQL."
            );

        }

        $corp = $this->corpClientes();

        $buscar = $this->textoVenta(
            $data,
            "buscar",
            100
        );

        $productos = [];


//$modoBarcode = ($data["modo"] ?? "") === "BARCODE";

$modoBarcode = ($data["modo"] ?? "") === "BARCODE";

$soloEspeciales = ($data["modo"] ?? "") === "ESPECIALES";

$filtroEspecial = $soloEspeciales ? " AND modo_precio = 'ESPECIAL' " : "";

if ($modoBarcode && !preg_match('/^[A-Za-z0-9._-]{1,50}$/D', $buscar)) {

    throw new InvalidArgumentException(
        "El código de barras no es válido."
    );

}

if ($modoBarcode || $soloEspeciales || strlen($buscar) >= 2) {
        $almacenId = $this->almacenPrincipal($corp);
            $escapado = str_replace(
                ["!", "%", "_"],
                ["!!", "!%", "!_"],
                $buscar
            );

            $contiene = "%" . $escapado . "%";
            $empieza = $escapado . "%";

            // BÚSQUEDA EXACTA DESDE EL ESCÁNER

if ($modoBarcode) {

    $alternativo = $buscar;

    // COMPATIBILIDAD ENTRE UPC-A Y EAN-13

    if (preg_match('/^[0-9]{12}$/D', $buscar)) {

        $alternativo = "0" . $buscar;

    } elseif (preg_match('/^0[0-9]{12}$/D', $buscar)) {

        $alternativo = substr($buscar, 1);

    }

    $stmt = $this->ejecutarSqlVenta(

        "SELECT
            id,
            code,
            name,
            unit,
            public_price AS precio1,
            CASE
    WHEN tipo_producto = 'PRODUCTO' THEN (
        SELECT COALESCE(SUM(am.cantidad), 0)
        FROM almacen_movimientos am
        WHERE am.corp_id = products.corp_id
          AND am.producto_id = products.id
          AND am.almacen_id = ?
    )
    ELSE NULL
END AS stock,
            image_path,
            barcode,
            modo_precio,
tipo_producto,
precio_variable,

CASE
    WHEN modo_precio <> 'ESPECIAL' THEN 1

    WHEN EXISTS (
        SELECT 1
        FROM materiales_costeo m

        INNER JOIN materiales_presentaciones mp
            ON mp.corp_id = m.corp_id
            AND mp.material_id = m.id

        WHERE m.corp_id = products.corp_id
          AND m.producto_id = products.id
          AND m.unidad = products.unit
          AND m.activo = 1
          AND m.eliminado = 0
          AND mp.activo = 1
          AND mp.eliminado = 0
          AND mp.permite_venta = 1
          AND mp.factor_numerador > 0
          AND mp.factor_denominador > 0
    ) THEN 1

        ELSE 0
END AS configurado_venta

FROM products

WHERE corp_id = ?
  AND eliminado = 0
  AND barcode IN (?, ?)

ORDER BY id ASC

LIMIT 2",

                "isss",
        [
            $almacenId,
            $corp,
            $buscar,
            $alternativo
        ]

    );

} else {

            $stmt = $this->ejecutarSqlVenta(

                "SELECT
                    id,
                    code,
                    name,
                    unit,
                    public_price AS precio1,
                    CASE
    WHEN tipo_producto = 'PRODUCTO' THEN (
        SELECT COALESCE(SUM(am.cantidad), 0)
        FROM almacen_movimientos am
        WHERE am.corp_id = products.corp_id
          AND am.producto_id = products.id
          AND am.almacen_id = ?
    )
    ELSE NULL
END AS stock,
                    image_path,
                    barcode,
                    modo_precio,
                    tipo_producto,
                    precio_variable,

CASE
    WHEN modo_precio <> 'ESPECIAL' THEN 1

    WHEN EXISTS (
        SELECT 1
        FROM materiales_costeo m

        INNER JOIN materiales_presentaciones mp
            ON mp.corp_id = m.corp_id
            AND mp.material_id = m.id

        WHERE m.corp_id = products.corp_id
          AND m.producto_id = products.id
          AND m.unidad = products.unit
          AND m.activo = 1
          AND m.eliminado = 0
          AND mp.activo = 1
          AND mp.eliminado = 0
          AND mp.permite_venta = 1
          AND mp.factor_numerador > 0
          AND mp.factor_denominador > 0
    ) THEN 1

        ELSE 0
END AS configurado_venta

FROM products

WHERE corp_id = ?
  AND eliminado = 0

  {$filtroEspecial}

  AND (
      name LIKE ? ESCAPE '!'
      OR code LIKE ? ESCAPE '!'
      OR barcode LIKE ? ESCAPE '!'
  )

ORDER BY

    CASE
        WHEN code = ? THEN 0
        WHEN code LIKE ? ESCAPE '!' THEN 1
        WHEN name LIKE ? ESCAPE '!' THEN 2
        ELSE 3
    END,

    name ASC,
    id ASC

LIMIT 12",

                                "isssssss",
                [
                    $almacenId,
                    $corp,
                    $contiene,
                    $contiene,
                    $contiene,
                    $buscar,
                    $empieza,
                    $empieza
                ]

            );
            }

            $resultado = $stmt->get_result();
            

            while ($fila = $resultado->fetch_assoc()) {

                                $productos[] = [
                    "id" => (int)$fila["id"],
                    "codigo" => (string)($fila["code"] ?? ""),
                    "image_path" => (string)($fila["image_path"] ?? ""),
                    "barcode" => (string)($fila["barcode"] ?? ""),
                    "nombre" => (string)$fila["name"],
                    "unidad" => (string)($fila["unit"] ?? ""),
                    "precio" => $fila["precio1"] === null ? "" : (string)$fila["precio1"],
                    "stock" => $fila["stock"] === null ? null : (string)$fila["stock"],
                    "modo_precio" => $fila["modo_precio"],
                    "tipo_producto" => $fila["tipo_producto"],
                    "precio_variable" => (int)$fila["precio_variable"],
                    "configurado_venta" => (int)$fila["configurado_venta"]
                ];

            }

            $stmt->close();

        }

        $json["status"] = "ok";
        $json["answer"] = "Productos consultados.";
        $json["results"] = $productos;
        $json["code"] = 200;

    } catch (InvalidArgumentException $e) {

        $json["status"] = "warning";
        $json["answer"] = $e->getMessage();
        $json["code"] = 400;

    } catch (Throwable $e) {

        error_log(
            "Búsqueda de productos: " . $e->getMessage()
        );

        $json["status"] = "error";
        $json["answer"] = "No fue posible buscar productos.";
        $json["code"] = 500;

    }

    return $json;
}

private function direccionDestinoVenta(array $d): string {
    $calle = trim(implode(" ", array_filter([
        trim((string)($d["calle"] ?? "")),
        trim((string)($d["numero_exterior"] ?? "")),
        !empty($d["numero_interior"]) ? "Int. ".$d["numero_interior"] : ""
    ], static fn($v) => $v !== "")));

    $partes = [
        $d["nombre"] ?? "",
        $calle,
        $d["colonia"] ?? "",
        $d["municipio"] ?? "",
        $d["estado"] ?? "",
        !empty($d["codigo_postal"]) ? "C.P. ".$d["codigo_postal"] : "",
        $d["referencias"] ?? ""
    ];

    $partes = array_map(static fn($v) => trim((string)$v), $partes);

    return implode(", ", array_unique(array_filter(
        $partes, static fn($v) => $v !== ""
    )));
}

public function consultarPreciosPublicos(array $data = []): array {
    try {

        if (!$this->conn) {
            throw new RuntimeException("No existe conexión con MySQL.");
        }

        // CORPORATIVO AUTORIZADO PARA CONSULTA PÚBLICA
        $corp = "1";

        $empresa = $this->filaCosteo(
            "SELECT moneda_principal, whatsapp
             FROM corporativos
             WHERE corp_id = ?
               AND id = 1
               AND activo = 1
               AND eliminado = 0
             LIMIT 1",
            [$corp]
        );

        if (!$empresa) {
            return [
                "status" => "warning",
                "answer" => "El catálogo no está disponible.",
                "code" => 404
            ];
        }

        $moneda = strtoupper(trim((string)$empresa["moneda_principal"]));

        if (!preg_match('/^[A-Z]{3}$/D', $moneda)) {
            throw new RuntimeException("Moneda del corporativo no válida.");
        }

        // OBTENER WHATSAPP COMERCIAL DEL CORPORATIVO

        $whatsapp = preg_replace(
            '/[\s()+.-]+/',
            '',
            (string)($empresa["whatsapp"] ?? "")
        );

        // AGREGAR CLAVE INTERNACIONAL DE MÉXICO

        if (preg_match('/\A[0-9]{10}\z/', $whatsapp)) {
            $whatsapp = "52" . $whatsapp;
        }

        // VALIDAR NÚMERO COMERCIAL

        if (!preg_match('/\A52[1-9][0-9]{9}\z/', $whatsapp)) {
            $whatsapp = "";
        }

        $modo = $data["modo"] ?? "TEXTO";

        if (!in_array($modo, ["TEXTO", "BARCODE", "DETALLE"], true)) {
            throw new InvalidArgumentException("Modo de búsqueda no válido.");
        }

        $buscar = $this->textoVenta($data, "buscar", 100);

        $sql = "SELECT
                    id,
                    code AS codigo,
                    name AS nombre,
                    unit AS unidad,
                    barcode,
                    brand AS marca,
                    image_path,
                    description AS descripcion,
                    public_price,
                    modo_precio,
                    precio_variable,
                    tipo_producto
                FROM products
                WHERE corp_id = ?
                  AND eliminado = 0";

        $params = [$corp];

        // CONSULTAR UN PRODUCTO SELECCIONADO
        if ($modo === "DETALLE") {

            $id = $this->idCosteo(["id" => $buscar], "id");

            $sql .= " AND id = ? LIMIT 1";
            $params[] = $id;

        } else {

            // COMPATIBILIDAD UPC-A Y EAN-13
            $alternativo = $buscar;

            if (preg_match('/^[0-9]{12}$/D', $buscar)) {
                $alternativo = "0" . $buscar;
            } elseif (preg_match('/^0[0-9]{12}$/D', $buscar)) {
                $alternativo = substr($buscar, 1);
            }

            if ($modo === "BARCODE") {

                if (!preg_match('/^[A-Za-z0-9._-]{1,50}$/D', $buscar)) {
                    throw new InvalidArgumentException(
                        "El código de barras no es válido."
                    );
                }

                $sql .= " AND barcode IN (?, ?)
                          ORDER BY id ASC
                          LIMIT 2";

                $params = array_merge($params, [
                    $buscar,
                    $alternativo
                ]);

            } else {

                if (mb_strlen($buscar, "UTF-8") < 2) {
                    return [
                        "status" => "ok",
                        "answer" => "Escribe al menos 2 caracteres.",
                        "results" => [],
                        "code" => 200
                    ];
                }

                $escapado = str_replace(
                    ["!", "%", "_"],
                    ["!!", "!%", "!_"],
                    $buscar
                );

                $contiene = "%" . $escapado . "%";
                $empieza = $escapado . "%";

                $sql .= " AND (
                              barcode IN (?, ?)
                              OR code LIKE ? ESCAPE '!'
                              OR name LIKE ? ESCAPE '!'
                              OR barcode LIKE ? ESCAPE '!'
                          )
                          ORDER BY
                              CASE
                                  WHEN barcode IN (?, ?) THEN 0
                                  WHEN code = ? THEN 1
                                  WHEN name LIKE ? ESCAPE '!' THEN 2
                                  WHEN code LIKE ? ESCAPE '!' THEN 3
                                  ELSE 4
                              END,
                              name ASC,
                              id ASC
                          LIMIT 12";

                $params = array_merge($params, [
                    $buscar,
                    $alternativo,
                    $contiene,
                    $contiene,
                    $contiene,
                    $buscar,
                    $alternativo,
                    $buscar,
                    $empieza,
                    $empieza
                ]);

            }

        }

        $filas = $this->filasCosteo($sql, $params);
        $productos = [];

        // DEVOLVER EL DETALLE COMPLETO CUANDO EL ESCÁNER
        // IDENTIFIQUE UN ÚNICO PRODUCTO

        $detalle = $modo === "DETALLE" ||
            ($modo === "BARCODE" && count($filas) === 1);

        foreach ($filas as $fila) {

            $precio = $this->centavosVenta(
                $fila["public_price"]
            );

            // VALIDAR EL PRECIO REGISTRADO EN EL CATÁLOGO

            $precio = $this->centavosVenta(
                $fila["public_price"]
            );

            $precioValido =
                $precio !== null &&
                $precio > 0 &&
                $precio <= 100000000;

            // DETERMINAR SI EL PRECIO REQUIERE CONFIRMACIÓN

            $requiereConfirmacion =
                $fila["modo_precio"] !== "NORMAL" ||
                (int)$fila["precio_variable"] !== 0;

            $disponibilidad = "";

            if ($detalle) {

                if ($fila["tipo_producto"] === "PRODUCTO") {

                    $stock = $this->stockAlmacen(
                        $corp,
                        (int)$fila["id"]
                    );

                    $disponibilidad = (float)$stock > 0
                        ? "Disponible"
                        : "Consultar disponibilidad";

                } else {

                    $disponibilidad = "Servicio";

                }

            }

            $productos[] = [
                "id" => (int)$fila["id"],
                "codigo" => (string)$fila["codigo"],
                "nombre" => (string)$fila["nombre"],
                "unidad" => (string)$fila["unidad"],
                "barcode" => (string)$fila["barcode"],
                "marca" => (string)$fila["marca"],
                "image_path" => (string)$fila["image_path"],
                "descripcion" => $detalle ? (string)$fila["descripcion"] : "",
                "precio" => $precioValido ? number_format($precio / 100, 2, ".", "") : null,
                "requiere_confirmacion" => $requiereConfirmacion,
                "precio_variable" => (int)$fila["precio_variable"] === 1,
                "whatsapp" => $whatsapp,
                "moneda" => $moneda,
                "disponibilidad" => $disponibilidad,
                "fecha_consulta" => date("d/m/Y H:i")
            ];

        }

        return [
            "status" => "ok",
            "answer" => "Productos consultados correctamente.",
            "results" => $productos,
            "code" => 200
        ];

    } catch (InvalidArgumentException $e) {

        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 400
        ];

    } catch (Throwable $e) {

        error_log("Consulta pública de precios: " . $e->getMessage());

        return [
            "status" => "error",
            "answer" => "No fue posible consultar el catálogo.",
            "code" => 500
        ];

    }
}

public function generarPdfCotizacionPublica(array $data = []): array {
    try {

        // RECUPERAR INFORMACIÓN VIGENTE DEL CATÁLOGO

        $resultado = $this->consultarPreciosPublicos([
            "modo" => "DETALLE",
            "buscar" => $data["id"] ?? ""
        ]);

        if (($resultado["status"] ?? "") !== "ok") {
            return $resultado;
        }

        $producto = $resultado["results"][0] ?? null;

        if (!$producto) {

            return [
                "status" => "warning",
                "answer" => "El producto ya no está disponible.",
                "code" => 404
            ];

        }

        // NO GENERAR COTIZACIONES CON PRECIOS VARIABLES

        // NO GENERAR COTIZACIONES CON PRECIOS
        // QUE REQUIERAN CONFIRMACIÓN EN MOSTRADOR

        if (
            $producto["precio"] === null ||
            $producto["requiere_confirmacion"]
        ) {
            return [
                "status" => "warning",
                "answer" => "Confirma el precio vigente con nuestro equipo de ventas.",
                "code" => 422
            ];

        }

        require_once __DIR__ . "/cotizacionItem.php";

        $pdf = new cotizacionItem();

        $contenido = $pdf->generarDocumento($producto);

        if (!str_starts_with($contenido, "%PDF-")) {
            throw new RuntimeException("El documento generado no es válido.");
        }

        $nombre = "SMCorp_Cotizacion_" .
            (int)$producto["id"] . "_" .
            date("Ymd_His") . ".pdf";

        return [
            "status" => "ok",
            "answer" => "Cotización generada correctamente.",
            "results" => [
                "nombre" => $nombre,
                "contenido" => $contenido
            ],
            "code" => 200
        ];

    } catch (Throwable $e) {

        error_log(
            "Generar cotización pública: " . $e->getMessage()
        );

        return [
            "status" => "error",
            "answer" => "No fue posible generar la cotización.",
            "code" => 500
        ];

    }
}

public function getContextoVenta(bool $cotizacion = false): array {
    $json = [];

    try {
        $corp = $this->corpClientes();

        $listas = $this->listasProducto($corp);
        $destinos = $this->filasCosteo(
    "SELECT id,nombre,calle,numero_exterior,numero_interior,
            colonia,municipio,estado,codigo_postal,referencias
     FROM destinos_costeo
     WHERE corp_id=? AND activo=1 AND eliminado=0
     ORDER BY nombre", [$corp]
);

foreach ($destinos as &$d) {
    $d["direccion"] = $this->direccionDestinoVenta($d);
}
unset($d);

        $vehiculos = $this->filasCosteo(
            "SELECT id, nombre, unidad_capacidad, capacidad
             FROM vehiculos_costeo
             WHERE corp_id=? AND activo=1 AND eliminado=0
             ORDER BY nombre", [$corp]
        );

        $comisiones = $this->filasCosteo(
    "SELECT id,
            nombre,
            porcentaje,
            monto_extra,
            tipo_aplicacion
     FROM comisiones
     WHERE corp_id = ?
       AND tipo = 1
       AND eliminado = 0
     ORDER BY nombre ASC, id ASC",
    [$corp]
);

$json["results"] = [
    "listas" => $listas,
    "destinos" => $destinos,
    "vehiculos" => $vehiculos,
    "comisiones" => $comisiones
];

        if ($cotizacion) {
            $usuario = $this->filaCosteo(
                "SELECT id FROM users
                 WHERE corp_id = ?
                   AND id = ?
                   AND is_active = 1
                 LIMIT 1",
                [
                    $this->corpOrigenId,
                    $this->usuarioOperador
                ]
            );

            if (!$usuario) {
                throw new DomainException("No tienes acceso a este corporativo.");
            }

            $json["results"]["vendedores"] = $this->filasCosteo(
                "SELECT id, nombre, apellidos
                 FROM colaboradores
                 WHERE corp_id=? AND eliminado=0
                 ORDER BY nombre, apellidos, id",
                [$corp]
            );

            $json["results"]["almacenes"] = $this->filasCosteo(
                "SELECT id, nombre, principal
                 FROM almacenes
                 WHERE corp_id=? AND activo=1 AND eliminado=0
                 ORDER BY principal DESC, nombre",
                [$corp]
            );

            $json["results"]["fecha_vencimiento"] = date("Y-m-d", strtotime("+15 days"));
            $json["results"]["moneda"] = "MXN";
            $json["results"]["unidades"] = $this->unidadesProducto();
        }

        $json["status"] = "ok";
        $json["answer"] = "Información comercial consultada.";
        $json["code"] = 200;

    } catch (DomainException $e) {
        $json = [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 403
        ];

    } catch (Throwable $e) {
        error_log("Contexto de venta: " . $e->getMessage());

        $json["status"] = "error";
        $json["answer"] = "No fue posible consultar la información comercial.";
        $json["code"] = 500;
    }

    return $json;
}


private function contextoComercialVenta(array $venta, bool $rapida, bool $cotizacion = false): array {
    $corp = $this->corpClientes();
    $tipoPrecio = 1;
    $clienteId = null;
    $destino = null;
    $manual = false;
    $entregaLibre = false;

    if (!$rapida) {
        if (!empty($venta["cliente_id"])) {
            $clienteId = $this->idCosteo($venta, "cliente_id");

            /*$cliente = $this->filaCosteo(
                "SELECT id, tipo_precio_id
                 FROM clientes
                 WHERE corp_id=? AND id=? AND eliminado=0
                   AND tipo=1", [$corp, $clienteId]
            );*/

            $cliente = $this->filaCosteo("SELECT id, tipo_precio_id FROM clientes WHERE corp_id=? AND id=? AND eliminado=0 AND (tipo=1 OR (tipo=0 AND ?=1)) LIMIT 1", [$corp, $clienteId, (int)$cotizacion]);

            if (!$cliente) {
                throw new InvalidArgumentException("El cliente ya no está disponible.");
            }

            $tipoPrecio = (int)($cliente["tipo_precio_id"] ?? 1);

        } else {
            $nombre = $this->textoVenta($venta, "cliente", 100);
            $nombre = preg_replace('/\s+/u', ' ', $nombre);

            if ($nombre !== "") {
                $clientes = $this->filasCosteo(
                    "SELECT id, tipo_precio_id
                     FROM clientes
                     WHERE corp_id=? AND eliminado=0
                       AND TRIM(CONCAT_WS(' ',nombre,apellido))=?
                     LIMIT 2", [$corp, $nombre]
                );

                if (count($clientes) > 1) {
                    throw new InvalidArgumentException("Selecciona el cliente correcto del catálogo.");
                }

                if (count($clientes) === 1) {
                    $tipoPrecio = (int)($clientes[0]["tipo_precio_id"] ?? 1);
                }
            }
        }

        $listaManual = $this->idCosteo([
            "lista" => $venta["tipo_precio_manual"] ?? 0
        ], "lista", true);

        if ($listaManual > 0) {
            $this->exigirAdminClientes();
            $tipoPrecio = $listaManual;
            $manual = true;
        }

        $destinoId = $this->idCosteo([
    "destino" => $venta["destino_id"] ?? 0
], "destino", true);

$modoEntrega = $venta["entrega_libre"] ?? 0;

if (!in_array($modoEntrega,[0,1,"0","1"],true)) {
    throw new InvalidArgumentException("Modalidad de entrega inválida.");
}

$entregaLibre = (int)$modoEntrega === 1;

if ($entregaLibre && $destinoId > 0) {
    throw new InvalidArgumentException("Selecciona un solo tipo de entrega.");
}

if ($destinoId > 0) {
            $destino = $this->filaCosteo(
    "SELECT id,nombre,calle,numero_exterior,numero_interior,
            colonia,municipio,estado,codigo_postal,referencias
     FROM destinos_costeo
     WHERE corp_id=? AND id=? AND activo=1 AND eliminado=0",
    [$corp,$destinoId]
);

            if (!$destino) {
                throw new InvalidArgumentException("El destino seleccionado ya no está disponible.");
            }
        }
    }

    if ($tipoPrecio < 1 || $tipoPrecio > 10) {
        throw new InvalidArgumentException("La lista de precios del cliente no es válida.");
    }

    $listas = $this->listasProducto($corp);
    $lista = $listas[$tipoPrecio - 1];

    return [
        "corp" => $corp,
        "tipo_precio_id" => $tipoPrecio,
        "lista_nombre" => $lista["nombre"],
        "lista_costeo_id" => $lista["lista_costeo_id"],
        "destino_id" => (int)($destino["id"] ?? 0),
"entrega_libre" => $entregaLibre,
"destino_nombre" => $entregaLibre
    ? "Entrega libre"
    : ($destino["nombre"] ?? "Patio"),
"destino_direccion" => $destino ? $this->direccionDestinoVenta($destino) : "",
        "precio_por_cantidad" => !$rapida && !$manual
    ];
}

private function precioCatalogoVenta(
    array $producto,
    int $tipoPrecio,
    int $cantidad1000,
    bool $porCantidad
): array {
    $campo = $tipoPrecio === 1
        ? "public_price" : "precio" . $tipoPrecio;

    $precio = $this->centavosVenta($producto[$campo] ?? "");
    $aplicado = $tipoPrecio;

    if ($porCantidad) {
        for ($i = 2; $i <= 10; $i++) {
            //$desde = $this->centavosVenta($producto["desde".$i] ?? "");
            $desde = $this->cantidadMilesimasVenta($producto["desde".$i] ?? "");
            $especial = $this->centavosVenta($producto["precio".$i] ?? "");

            if ($desde > 0 && $cantidad1000 >= $desde && $especial > 0) {
                $precio = $especial;
                $aplicado = $i;
            }
        }
    }

    if ($precio === null || $precio <= 0) {
        $precio = $this->centavosVenta($producto["public_price"] ?? "");
        $aplicado = 1;
    }

    return [
        "centavos" => $precio,
        "tipo_precio_id" => $aplicado
    ];
}


public function getUnidadProducto($data = []) {
    if (!$this->conn) {
        return [
            "status"=>"error",
            "answer"=>"No existe conexión con MySQL.",
            "code"=>500
        ];
    }

    try {
        $codigo = $this->textoVenta($data, "codigo", 80);
        $unidad = $this->unidadCatalogoCodigo($codigo);

        return [
            "status"=>"ok",
            "answer"=>"Unidad consultada correctamente.",
            "results"=>[
                "encontrado"=>$unidad !== null,
                "unidad"=>$unidad === null ? "" : $unidad
            ],
            "code"=>200
        ];
    } catch (InvalidArgumentException $e) {
        return [
            "status"=>"warning",
            "answer"=>$e->getMessage(),
            "code"=>400
        ];
    } catch (Throwable $e) {
      

        return [
            "status"=>"error",
            "answer"=>"No fue posible consultar la unidad.",
            "code"=>500
        ];
    }
}


private function textoVenta($datos, $campo, $maximo) {
    $valor = isset($datos[$campo]) ? $datos[$campo] : '';
    if (!is_string($valor) && !is_numeric($valor)) throw new InvalidArgumentException('Dato inválido: ' . $campo);
    $valor = trim((string)$valor);
    if (strlen($valor) > $maximo || strpos($valor, "\0") !== false) throw new InvalidArgumentException('El campo ' . $campo . ' excede su longitud permitida.');
    return $valor;
}

private function fechaOperacion($datos, $cajaId = null, $permitirSoloFecha = false) {
    $ahora = date("Y-m-d H:i:s");
    $valor = isset($datos["fecha_operacion"]) ? $datos["fecha_operacion"] : "";

    if ($valor === "" || $valor === null) return $ahora;

    if (!is_string($valor)) {
        throw new InvalidArgumentException(
            "Formato de fecha inválido."
        );
    }

    $valor = trim($valor);

    // ASIGNAR HORA AUTOMÁTICA CUANDO SOLO SE ENVÍA LA FECHA
    if ($permitirSoloFecha &&
        preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valor)) {

        $valor .= "T" . substr($ahora, 11, 5);
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $valor)) {
        throw new InvalidArgumentException(
            "Formato de fecha inválido."
        );
    }

    $stmt = $this->ejecutarSqlVenta(
        "SELECT role_id FROM users
         WHERE corp_id = ?
           AND id = ?
           AND is_active = 1
         LIMIT 1",
        "si", [$this->corpOrigenId, $this->usuarioOperador]
    );

    $usuario = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$usuario || (int)$usuario["role_id"] !== 1) {
        throw new InvalidArgumentException("Solo un administrador puede cambiar la fecha de una operación.");
    }

    $fecha = DateTime::createFromFormat("!Y-m-d\TH:i", $valor);

    if (!$fecha || $fecha->format("Y-m-d\TH:i") !== $valor) {
        throw new InvalidArgumentException("La fecha indicada no es válida.");
    }

    $fechaSql = $fecha->format("Y-m-d H:i:s");

    if ($fechaSql > $ahora || $fechaSql < "2000-01-01 00:00:00") {
        throw new InvalidArgumentException("Selecciona una fecha pasada válida, no futura.");
    }

    if ($cajaId !== null && $cajaId > 0) {
        $stmt = $this->ejecutarSqlVenta(
            "SELECT opened_at FROM cash_shifts
             WHERE corp_id = ?
               AND cash_register_id = ?
               AND status = 'ABIERTO'
             ORDER BY id DESC
             LIMIT 1",
            "si",
            [$this->corpClientes(), $cajaId]
        );
        $turno = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$turno) {
            throw new InvalidArgumentException("La caja no tiene un turno abierto.");
        }

        if ($fechaSql < $turno["opened_at"]) {
            throw new InvalidArgumentException(
                "La fecha del movimiento no puede ser anterior a la apertura del turno de caja."
            );
        }

        /*if ($fechaSql < $turno["opened_at"]) {
            $fechaSql = $turno["opened_at"];
        }*/
    }

    return $fechaSql;
}

private function validarInventarioOmitidoVenta(
    array $venta,
    bool $permitirSoloFecha = false
): int {

    $valor = array_key_exists(
        "inventario_omitido",
        $venta
    )
        ? $venta["inventario_omitido"]
        : 0;

    if (!in_array($valor, [0, 1, "0", "1"], true)) {

        throw new InvalidArgumentException(
            "La configuración de inventario no es válida."
        );

    }

    $omitido = (int)$valor;

    if ($omitido === 0) {
        return 0;
    }

    // SOLAMENTE LOS ADMINISTRADORES PUEDEN OMITIR INVENTARIO

    $this->exigirAdminClientes();

    // DEBE CORRESPONDER A UNA OPERACIÓN ANTERIOR

    if (
        ($venta["modo_fecha"] ?? "") !== "MANUAL" ||
        empty($venta["fecha_operacion"])
    ) {

        throw new InvalidArgumentException(
            "Selecciona la fecha original de la venta histórica."
        );

    }

    $fecha = $this->fechaOperacion(
        $venta,
        null,
        $permitirSoloFecha
    );

    if ($fecha >= date("Y-m-d H:i:00")) {

        throw new InvalidArgumentException(
            "La venta sin descuento de inventario " .
            "debe corresponder a una operación anterior."
        );

    }

    return 1;

}

public function getCajasVenta() {
    $json = [];

    if (!$this->conn) {
        return [
            "status" => "error",
            "answer" => "No existe conexión con MySQL.",
            "code" => 500
        ];
    }

    try {

        $cajas = $this->filasCosteo(
            "SELECT r.id, r.name, r.current_balance
             FROM cash_registers r
             WHERE r.corp_id = ?
               AND r.kind = 'CASH'
               AND r.is_active = 1
               AND EXISTS (
                   SELECT 1
                   FROM cash_shifts s
                   WHERE s.corp_id = r.corp_id
                     AND s.cash_register_id = r.id
                     AND s.status = 'ABIERTO'
               )
             ORDER BY r.name ASC",
            [$this->corpClientes()]
        );

        foreach ($cajas as &$caja) {
            $caja["id"] = (int)$caja["id"];
        }
        unset($caja);

        $json = [
            "status" => "ok",
            "answer" => "Cajas consultadas correctamente.",
            "results" => $cajas,
            "code" => 200
        ];

    } catch (Throwable $e) {

        error_log("Consultar cajas de venta: " . $e->getMessage());

        $json = [
            "status" => "error",
            "answer" => "No fue posible consultar las cajas.",
            "code" => 500
        ];

    }

    return $json;
}


public function getVentas($data = []) {
    $json = [];

    if (!$this->conn) {
        $json["status"] = "error";
        $json["answer"] = "No hay conexión con MySQL.";
        $json["code"] = 500;
    } else {
        try {
            $buscar = isset($data["buscar"]) ? trim((string)$data["buscar"]) : "";
            $tipo = isset($data["tipo"]) ? (string)$data["tipo"] : "TODAS";
            $inicio = isset($data["inicio"]) ? (string)$data["inicio"] : "";
            $fin = isset($data["fin"]) ? (string)$data["fin"] : "";
            $pagina = max(1, min(100000, isset($data["pagina"]) ? (int)$data["pagina"] : 1));
            $limite = 12;

            if (strlen($buscar) > 100 || !in_array($tipo, ["TODAS", "NOTA", "RAPIDA"], true)) {
                throw new InvalidArgumentException("Revisa los filtros de búsqueda.");
            }

            foreach ([$inicio, $fin] as $fecha) {
                if ($fecha === "") continue;
                $valida = DateTime::createFromFormat("!Y-m-d", $fecha);
                if (!$valida || $valida->format("Y-m-d") !== $fecha) {
                    throw new InvalidArgumentException("Indica fechas válidas.");
                }
            }
            
            if ($inicio !== "" && $fin !== "" && $inicio > $fin) {
                throw new InvalidArgumentException("La fecha inicial no puede superar la final.");
            }

            $where = " WHERE s.corp_id = ?
            AND s.eliminado = 0
            AND s.sale_kind IN ('NOTA','RAPIDA')";

            $tipos = "s";
            $params = [$this->corpClientes()];


            if ($tipo !== "TODAS") {
                $where .= " AND s.sale_kind = ?";
                $tipos .= "s";
                $params[] = $tipo;
            }

            if ($inicio !== "") {
                $where .= " AND s.created_at >= ?";
                $tipos .= "s";
                $params[] = $inicio . " 00:00:00";
            }

            if ($fin !== "") {
                $where .= " AND s.created_at <= ?";
                $tipos .= "s";
                $params[] = $fin . " 23:59:59";
            }

            if ($buscar !== "") {
                $patron = "%" . str_replace(["!", "%", "_"], ["!!", "!%", "!_"], $buscar) . "%";
                $where .= " AND (
                    s.note_folio LIKE ? ESCAPE '!'
                    OR s.ticket_barcode LIKE ? ESCAPE '!'
                    OR s.client_name LIKE ? ESCAPE '!'
                    OR s.seller_name LIKE ? ESCAPE '!'
                    OR EXISTS (
                        SELECT 1 FROM sale_items si
                        WHERE si.sale_id = s.id
                        AND si.corp_id = s.corp_id
                        AND si.manual_name LIKE ? ESCAPE '!'
                    )
                )";
                $tipos .= "sssss";
                array_push($params, $patron, $patron, $patron, $patron, $patron);
            }

            $stmt = $this->ejecutarSqlVenta(
                "SELECT COUNT(*) AS total FROM sales s" . $where,
                $tipos, $params
            );
            $total = (int)$stmt->get_result()->fetch_assoc()["total"];
            $stmt->close();

            $paginas = max(1, (int)ceil($total / $limite));
            $pagina = min($pagina, $paginas);
            $offset = ($pagina - 1) * $limite;

            $sql = "SELECT s.id, s.sale_kind, s.note_folio,
                s.ticket_barcode, s.cliente_id,
                s.client_name, s.seller_name,
                s.created_at, s.fecha_edicion,
s.payment_method, s.tipo_pago, s.metodo_pago,
s.total_amount,
                s.initial_paid,
s.pending_amount,
s.inventario_estado,
s.inventario_omitido,
s.cancelado,
                CASE WHEN s.inventario_plan IS NULL THEN 0 ELSE 1 END AS tiene_plan_inventario,
                CASE WHEN s.document_signature_png IS NULL
                          OR OCTET_LENGTH(s.document_signature_png) = 0
                     THEN 0 ELSE 1 END AS tiene_firma
                FROM sales s" . $where . "
                ORDER BY s.created_at DESC, s.id DESC
                LIMIT ? OFFSET ?";

            $stmt = $this->ejecutarSqlVenta(
                $sql, $tipos . "ii", array_merge($params, [$limite, $offset])
            );
            $ventas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            $posiciones = [];
            $ids = [];

            foreach ($ventas as $i => &$venta) {
                $venta["id"] = (int)$venta["id"];
                $venta["items"] = [];
                $posiciones[$venta["id"]] = $i;
                $ids[] = $venta["id"];
            }
            unset($venta);

            if ($ids) {
                $marcas = implode(",", array_fill(0, count($ids), "?"));

               $stmt = $this->ejecutarSqlVenta(
    "SELECT sale_id, quantity, price, total,
            manual_name, manual_code, unit_code AS unidad
     FROM sale_items
     WHERE corp_id = ?
       AND sale_id IN (" . $marcas . ")
     ORDER BY sale_id, id",
    "s" . str_repeat("i", count($ids)),
    array_merge([$this->corpClientes()], $ids)
);

                $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();

                foreach ($items as $item) {
                    $ventas[$posiciones[(int)$item["sale_id"]]]["items"][] = $item;
                }
            }

                        // CONSULTAR ESTADOS DE ENTREGA

            if ($ids) {

                $bloqueoEntregas = $this->bloquearAlmacen();

                try {

                    $entregas = $this->cargarEntregasVentas(
                        $this->corpClientes(),
                        $ids
                    );

                } finally {

                    $this->valeLiberar($bloqueoEntregas);
                }

                foreach ($ventas as &$venta) {

                    $entrega = $entregas[$venta["id"]];

                    $venta["entrega"] = [

                        "estado" => (int)$venta["cancelado"] === 1
                            ? "CANCELADA"
                            : $entrega["estado"],

                        "partidas" => $entrega["partidas"],

                        "completas" => $entrega["completas"],

                        "tiene_entregas" => $entrega["tiene_entregas"]
                    ];
                }

                unset($venta);
            }

            $json["status"] = "ok";
            $json["answer"] = "Ventas consultadas correctamente.";
            $json["results"] = [
                "ventas" => $ventas,
                "total" => $total,
                "pagina" => $pagina,
                "paginas" => $paginas
            ];
            $json["code"] = 200;

        } catch (InvalidArgumentException $e) {
            $json["status"] = "warning";
            $json["answer"] = $e->getMessage();
            $json["code"] = 400;
        } catch (Throwable $e) {
            
            $json["status"] = "error";
            $json["answer"] = "No fue posible consultar el historial de ventas.";
            $json["code"] = 500;
        }
    }

    return $json;
}

private function validarCobrosCancelacion(
    array $venta, array $cuentas, string $folio, string $lock
): array {
    $id = (int)$venta["id"];
    $forma = strtoupper($venta["payment_method"]);
    $credito = in_array($forma,["CREDITO","PARCIALIDADES"],true);
    $total = $this->centavosVenta($venta["total_amount"]);
    $inicial = $this->centavosVenta($venta["initial_paid"]);
    $saldo = $this->centavosVenta($venta["pending_amount"]);

    if ($total === null || $inicial === null || $saldo === null ||
        $total <= 0 || $inicial > $total) {
        throw new InvalidArgumentException("Los importes de la venta son inconsistentes.",409);
    }

    $cuenta = null;
    $abonos = [];
    $cobros = [];
    $pagado = $inicial;

    // VALIDAR CUENTA POR COBRAR

    if ($credito) {
        if (count($cuentas) !== 1 ||
            ($forma === "CREDITO" && $inicial !== 0) ||
            ($forma === "PARCIALIDADES" && ($inicial <= 0 || $inicial >= $total))) {
            throw new InvalidArgumentException("El crédito presenta inconsistencias.",409);
        }

        $cuenta = $cuentas[0];
        $pagado = $this->centavosVenta($cuenta["paid_amount"]);

        if ($pagado === null || $pagado < $inicial || $pagado > $total ||
            (int)$cuenta["client_id"] !== (int)$venta["cliente_id"] ||
            $this->centavosVenta($cuenta["total_amount"]) !== $total ||
            $this->centavosVenta($cuenta["pending_amount"]) !== $total-$pagado ||
            $saldo !== $total-$pagado ||
            $cuenta["status"] !== ($saldo === 0 ? "PAGADO" : "PENDIENTE")) {
            throw new InvalidArgumentException("Los saldos del crédito no coinciden.",409);
        }

        $abonos = $this->filasCosteo(
    "SELECT * FROM account_settlements
     WHERE corp_id = ?
       AND account_type='COBRAR'
       AND account_id=?
     ORDER BY id".$lock,
    [$this->corpClientes(), $cuenta["id"]]
);

    } elseif ($cuentas || $inicial !== $total || $saldo !== 0) {
        throw new InvalidArgumentException("El cobro original presenta inconsistencias.",409);
    }

    // VALIDAR COBRO INICIAL

    $movimientos = $this->filasCosteo(
    "SELECT * FROM account_moves
     WHERE corp_id = ?
       AND (
           (link_type='VENTA' AND link_id=?)
           OR ticket_number=?
       )
     ORDER BY id".$lock,
    [$this->corpClientes(), $id, $folio]
);

    $cajaInicial = (int)$venta["cash_register_id"];

    if ($inicial > 0) {
        $m = $movimientos[0] ?? null;
        $origen = $cajaInicial > 0 ? "CAJA" : "BANCO";

        if (count($movimientos) !== 1 ||
            $m["type"] !== "VENTA" ||
            $m["link_type"] !== "VENTA" ||
            (int)$m["link_id"] !== $id ||
            $m["ticket_number"] !== $folio ||
            $m["status"] !== "PAGADO" ||
            $m["origin"] !== $origen ||
            (int)$m["cash_register_id"] !== $cajaInicial ||
            (int)$m["user_id"] !== (int)$venta["user_id"] ||
            $this->centavosVenta($m["amount"]) !== $inicial ||
            ($forma === "EFECTIVO" && $cajaInicial <= 0) ||
            ($forma === "TRANSFERENCIA" && $cajaInicial > 0)) {
            throw new InvalidArgumentException("No se pudo verificar el cobro inicial.",409);
        }

        $cobros[] = $m;

    } elseif ($movimientos || $cajaInicial > 0 ||
    $this->filaCosteo(
        "SELECT id FROM cash_flows
         WHERE corp_id = ?
           AND reference=?
         LIMIT 1".$lock,
        [$this->corpClientes(), $folio]
    )) {
    throw new InvalidArgumentException(
        "Existen cobros iniciales inesperados.", 409
    );
}

    // VALIDAR ABONOS INDIVIDUALES Y GLOBALES

    $sumaAbonos = 0;
    $grupos = [];

    foreach ($abonos as $a) {
        $importe = $this->centavosVenta($a["amount"]);
        $movimientoId = (int)$a["account_move_id"];

        if ($importe === null || $importe <= 0 || $movimientoId <= 0) {
            throw new InvalidArgumentException("Existe un abono sin respaldo contable.",409);
        }

        $sumaAbonos += $importe;
        $grupos[$movimientoId] = true;
    }

    if ($inicial+$sumaAbonos !== $pagado) {
        throw new InvalidArgumentException("Los abonos no coinciden con el importe pagado.",409);
    }

    foreach (array_keys($grupos) as $movimientoId) {
        $m = $this->filaCosteo(
    "SELECT * FROM account_moves
     WHERE corp_id = ?
       AND id=?
     LIMIT 1".$lock,
    [$this->corpClientes(), $movimientoId]
);

        if (!$m || $m["type"] !== "ENTRADA" ||
            $m["link_type"] !== "CXC" || $m["status"] !== "PAGADO" ||
            !in_array($m["origin"],["CAJA","BANCO"],true)) {
            throw new InvalidArgumentException("Un abono tiene un movimiento contable inválido.",409);
        }

        // Un abono global puede pertenecer a varias cuentas.

       $aplicaciones = $this->filasCosteo(
    "SELECT * FROM account_settlements
     WHERE corp_id = ?
       AND account_move_id=?
     ORDER BY id".$lock,
    [$this->corpClientes(), $movimientoId]
);

        $sumaMovimiento = 0;
        $cuentasMovimiento = [];
        $metodo = $m["origin"] === "CAJA" ? "EFECTIVO" : "TRANSFERENCIA";

        foreach ($aplicaciones as $a) {
            $importe = $this->centavosVenta($a["amount"]);

            if ($importe === null || $importe <= 0 ||
                $a["account_type"] !== "COBRAR" ||
                $a["method"] !== $metodo ||
                (int)$a["cash_register_id"] !== (int)$m["cash_register_id"] ||
                (int)$a["user_id"] !== (int)$m["user_id"]) {
                throw new InvalidArgumentException("Un pago distribuido presenta inconsistencias.",409);
            }

            $sumaMovimiento += $importe;
            $cuentasMovimiento[] = (int)$a["account_id"];
        }

        if ($sumaMovimiento !== $this->centavosVenta($m["amount"]) ||
            !in_array((int)$m["link_id"],$cuentasMovimiento,true) ||
            !in_array((int)$cuenta["id"],$cuentasMovimiento,true)) {
            throw new InvalidArgumentException("No coincide la distribución del abono.",409);
        }

        $cobros[] = $m;
    }

    if ($cuenta) {
        $movimientosCuenta = $this->filasCosteo(
    "SELECT id FROM account_moves
     WHERE corp_id = ?
       AND link_type='CXC'
       AND link_id=?
     ORDER BY id".$lock,
    [$this->corpClientes(), $cuenta["id"]]
);

        foreach ($movimientosCuenta as $m) {
            if (!isset($grupos[(int)$m["id"]])) {
                throw new InvalidArgumentException("Existe un cobro sin abono relacionado.",409);
            }
        }
    }

    // VERIFICAR EL HISTORIAL DE EFECTIVO

    $flujos = [];

    foreach ($cobros as $m) {
        $registros = $this->filasCosteo(
    "SELECT * FROM cash_flows
     WHERE corp_id = ?
       AND reference=?
     ORDER BY id".$lock,
    [$this->corpClientes(), $m["ticket_number"]]
);

        if ($m["origin"] === "CAJA") {
            $f = $registros[0] ?? null;

            if (count($registros) !== 1 ||
                (int)$m["cash_register_id"] <= 0 ||
                $f["type"] !== "IN" ||
                (int)$f["cash_register_id"] !== (int)$m["cash_register_id"] ||
                (int)$f["user_id"] !== (int)$m["user_id"] ||
                $this->centavosVenta($f["amount"]) !==
                    $this->centavosVenta($m["amount"])) {
                throw new InvalidArgumentException("No coincide el historial de efectivo.",409);
            }

            $flujos[] = $f;

        } elseif ($registros || (int)$m["cash_register_id"] !== 0) {
            throw new InvalidArgumentException("El cobro bancario tiene movimientos inesperados.",409);
        }
    }

    return [
        "cuenta"=>$cuenta,
        "abonos"=>$abonos,
        "cobros"=>$cobros,
        "flujos"=>$flujos,
        "recibido_centavos"=>$pagado,
        "recibido"=>number_format($pagado/100,2,".","")
    ];
}

private function cargarVentaEdicion(string $corp, int $id, bool $bloquear = false, bool $cancelacion = false): array {
    $lock = $bloquear ? " FOR UPDATE" : "";

    $existe = $this->filaCosteo(
        "SELECT id FROM sales WHERE corp_id=? AND id=? LIMIT 1",
        [$corp, $id]
    );

    if (!$existe) {
        throw new InvalidArgumentException("La venta no existe.", 404);
    }

    $cuentas = $this->filasCosteo(
    "SELECT * FROM receivables
     WHERE corp_id = ?
       AND sale_id=?
     ORDER BY id".$lock,
    [$this->corpClientes(), $id]
);

    $venta = $this->filaCosteo(
        "SELECT * FROM sales WHERE corp_id=? AND id=? LIMIT 1".$lock,
        [$corp, $id]
    );

    if (!$venta || (int)$venta["eliminado"] === 1) {
        throw new InvalidArgumentException("La venta no está disponible.",404);
    }

    if ((int)$venta["cancelado"] === 1) {
         throw new InvalidArgumentException("La venta ya está cancelada.",409);
    }

    $estado = (int)$venta["inventario_estado"];

$requiereDevolucionInventario = false;
    if (
    (int)$venta["inventario_omitido"] === 1 &&
    (
        $estado !== 0 ||
        $venta["inventario_plan"] !== null
    )
) {

    throw new InvalidArgumentException(
        "La venta histórica tiene un estado " .
        "de inventario inconsistente.",
        409
    );

}

    if ($estado === 0 && $venta["inventario_plan"] === null) {
        if ($this->filaCosteo(
            "SELECT id FROM almacen_movimientos
             WHERE corp_id=? AND operacion_tipo=? AND operacion_id=? LIMIT 1",
            [$corp,self::OPERACION_INVENTARIO_VENTA,$id]
        )) {
            throw new InvalidArgumentException(
                "La venta tiene un historial de inventario inesperado.",409
            );
        }
    } elseif ($estado === 2) {
        $plan = json_decode($venta["inventario_plan"] ?? "",true);

        if (!is_array($plan) || ($plan["version"] ?? 0) !== 1 ||
            !isset($plan["almacen_id"],$plan["productos"]) ||
            !is_array($plan["productos"])) {
            throw new InvalidArgumentException(
                "El plan de inventario no es válido.",409
            );
        }

        $this->verificarInventarioVenta(
    $corp,
    $id,
    $plan
);

// DETERMINAR SI EXISTE MERCANCÍA POR REINCORPORAR

$requiereDevolucionInventario =
    (int)$venta["inventario_omitido"] === 0 &&
    !empty($plan["productos"]);
    } else {
        throw new InvalidArgumentException(
            "La venta tiene inventario pendiente o inconsistente.",409
        );
    }

    $tipo = $venta["sale_kind"];
    $forma = strtoupper($venta["payment_method"]);
    $credito = $forma === "CREDITO";
    $efectivo = $forma === "EFECTIVO";
    $folio = $tipo === "NOTA" ? $venta["note_folio"] : $venta["ticket_barcode"];
    $total = $this->centavosVenta($venta["total_amount"]);

    $formasPermitidas = ["CREDITO","EFECTIVO","TRANSFERENCIA"];

    if ($cancelacion) {
        $formasPermitidas[] = "PARCIALIDADES";
    }

    if (!in_array($tipo,["NOTA","RAPIDA"],true) ||
        !in_array($forma,$formasPermitidas,true) ||
        ($tipo === "RAPIDA" && $credito)) {
        throw new InvalidArgumentException(
            "La modalidad de esta venta no permite realizar la operación.",409
        );
    }

    if (!$total || !$folio || !empty($venta["document_signature_png"])) {
        throw new InvalidArgumentException("La venta no está disponible para edición.", 409);
    }

    $cuenta = null;
    $movimiento = null;
    $flujo = null;
    $caja = null;
    $turno = null;

    $datosCancelacion = null;

    if ($cancelacion) {
        $datosCancelacion = $this->validarCobrosCancelacion(
            $venta,$cuentas,$folio,$lock
        );

        $cuenta = $datosCancelacion["cuenta"];

    } else {

        // VALIDAR CUENTA POR COBRAR O PAGO COMPLETO

        if ($credito) {
        if (count($cuentas) !== 1 ||
            $this->centavosVenta($venta["initial_paid"]) !== 0 ||
            $venta["cash_register_id"] !== null) {
            throw new InvalidArgumentException("La venta tiene operaciones contables asociadas.", 409);
        }

        $cuenta = $cuentas[0];

        if ($cuenta["status"] !== "PENDIENTE" ||
            (int)$cuenta["client_id"] !== (int)$venta["cliente_id"] ||
            $this->centavosVenta($cuenta["paid_amount"]) !== 0 ||
            $this->centavosVenta($cuenta["total_amount"]) !== $total ||
            $this->centavosVenta($cuenta["pending_amount"]) !== $total ||
            $this->centavosVenta($venta["pending_amount"]) !== $total) {
            throw new InvalidArgumentException("La venta tiene abonos o saldos inconsistentes.", 409);
        }

       if ($this->filaCosteo(
    "SELECT id FROM account_settlements
     WHERE corp_id = ?
       AND account_type='COBRAR'
       AND account_id=?
     LIMIT 1".$lock,
    [$this->corpClientes(), $cuenta["id"]]
)) {
    throw new InvalidArgumentException(
        "La venta tiene abonos registrados.", 409
    );
}

    } elseif ($cuentas ||
        $this->centavosVenta($venta["initial_paid"]) !== $total ||
        $this->centavosVenta($venta["pending_amount"]) !== 0) {
        throw new InvalidArgumentException("El cobro original presenta inconsistencias.", 409);
    }

    // VALIDAR CAJA Y TURNO ORIGINAL

    if ($efectivo) {
        $idCaja = (int)$venta["cash_register_id"];

       $caja = $this->filaCosteo(
    "SELECT id, name, current_balance
     FROM cash_registers
     WHERE corp_id = ?
       AND id=?
       AND kind='CASH'
       AND is_active=1
     LIMIT 1".$lock,
    [$this->corpClientes(), $idCaja]
);

        $turno = $this->filaCosteo(
    "SELECT id, opening_flow_id, opened_at
     FROM cash_shifts
     WHERE corp_id = ?
       AND cash_register_id=?
       AND status='ABIERTO'
     LIMIT 1".$lock,
    [$this->corpClientes(), $idCaja]
);

        if (!$caja || !$turno) {
            throw new InvalidArgumentException("La caja original no tiene un turno abierto.", 409);
        }

        if ($cancelacion) {
            $saldoCaja = $this->centavosVenta($caja["current_balance"]);

            if ($saldoCaja === null || $saldoCaja < $total) {
                throw new InvalidArgumentException(
                    "No hay efectivo suficiente en la caja original.",409
                );
            }
        }

        $flujos = $this->filasCosteo(
    "SELECT * FROM cash_flows
     WHERE corp_id = ?
       AND cash_register_id=?
       AND reference=?
     ORDER BY id".$lock,
    [$this->corpClientes(), $idCaja, $folio]
);

        if (count($flujos) !== 1) {
            throw new InvalidArgumentException("No se encontró un movimiento único de efectivo.", 409);
        }

        $flujo = $flujos[0];

        if ($flujo["type"] !== "IN" ||
            (int)$flujo["user_id"] !== (int)$venta["user_id"] ||
            (int)$flujo["id"] <= (int)$turno["opening_flow_id"] ||
            $this->centavosVenta($flujo["amount"]) !== $total) {
            throw new InvalidArgumentException("El cobro pertenece a otro turno o presenta inconsistencias.", 409);
        }

    } elseif ($venta["cash_register_id"] !== null ||
    $this->filaCosteo(
        "SELECT id FROM cash_flows
         WHERE corp_id = ?
           AND reference=?
         LIMIT 1".$lock,
        [$this->corpClientes(), $folio]
    )) {
    throw new InvalidArgumentException(
        "La venta tiene movimientos de efectivo inesperados.", 409
    );
}

    // VALIDAR MOVIMIENTO CONTABLE

   $movimientos = $this->filasCosteo(
    "SELECT * FROM account_moves
     WHERE corp_id = ?
       AND (
           (link_type='VENTA' AND link_id=?)
           OR ticket_number=?
           OR (link_type='CXC' AND link_id=?)
       )
     ORDER BY id".$lock,
    [
        $this->corpClientes(),
        $id,
        $folio,
        $cuenta["id"] ?? null
    ]
);

    if ($credito) {
        if ($movimientos) {
            throw new InvalidArgumentException("El crédito tiene movimientos contables asociados.", 409);
        }
    } else {
        if (count($movimientos) !== 1) {
            throw new InvalidArgumentException("No existe un movimiento único de cobro.", 409);
        }

        $movimiento = $movimientos[0];

        if ($movimiento["type"] !== "VENTA" ||
            $movimiento["link_type"] !== "VENTA" ||
            (int)$movimiento["link_id"] !== $id ||
            (int)$movimiento["user_id"] !== (int)$venta["user_id"] ||
            $movimiento["ticket_number"] !== $folio ||
            $movimiento["status"] !== "PAGADO" ||
            $movimiento["origin"] !== ($efectivo ? "CAJA" : "BANCO") ||
            (int)$movimiento["cash_register_id"] !== (int)$venta["cash_register_id"] ||
            $this->centavosVenta($movimiento["amount"]) !== $total) {
            throw new InvalidArgumentException("El movimiento contable no coincide con la venta.", 409);
        }
    }

    }

        // VALIDAR ENTREGAS REGISTRADAS

    if ($this->filaCosteo(
        "SELECT id
         FROM entregas
         WHERE corp_id = ?
           AND origen_tipo = 'VENTA'
           AND origen_id = ?
         LIMIT 1",
        [$corp, $id]
    )) {

        throw new InvalidArgumentException(
            "La venta tiene entregas registradas. " .
            "No es posible editarla o cancelarla directamente.",
            409
        );
    }

    // VALIDAR OPERACIONES DEPENDIENTES

    $validaciones = [
    [
        "SELECT id FROM refund_requests
         WHERE corp_id = ? AND sale_id=?".
        ($cancelacion ? " AND status<>'RECHAZADO'" : "")." LIMIT 1",
        [$this->corpClientes(), $id],
        "La venta tiene solicitudes de devolución."
    ],
    [
        "SELECT id FROM refunds
         WHERE corp_id = ? AND sale_id=?
         LIMIT 1",
        [$this->corpClientes(), $id],
        "La venta tiene devoluciones registradas."
    ]
];

    foreach ($validaciones as $v) {
        if ($this->filaCosteo($v[0].$lock,$v[1])) {
            throw new InvalidArgumentException($v[2],409);
        }
    }

   $items = $this->filasCosteo(
    "SELECT * FROM sale_items
     WHERE corp_id = ?
       AND sale_id=?
     ORDER BY id".$lock,
    [$this->corpClientes(), $id]
);

    if (!$items) {
        throw new InvalidArgumentException("La venta no tiene artículos.", 409);
    }

    return [
        "venta" => $venta,
        "requiere_devolucion_inventario" => $requiereDevolucionInventario,
        "cuenta" => $cuenta,
        "movimiento" => $movimiento,
        "flujo" => $flujo,
        "caja" => $caja,
        "turno" => $turno,
        "items" => $items,
        "folio" => $folio,
        "datos_cancelacion" => $datosCancelacion,
        "version" => hash("sha256", serialize([
            $venta, $cuenta, $items, $movimiento, $flujo,
            $datosCancelacion
        ]))
    ];
}

public function getVentaEdicion(array $data = []): array {
    try {
        $this->exigirAdminClientes();
        $corp = $this->corpClientes();
        $id = $this->idCosteo($data, "id");

        $cancelacion = ($data["modo"] ?? "") === "CANCELACION";
        $resultado = $this->cargarVentaEdicion($corp,$id,false,$cancelacion);
        $venta = $resultado["venta"];
        $items = [];

        foreach ($resultado["items"] as $item) {
            // Los fletes se recalculan automáticamente.
            if ((int)$item["es_flete"] === 1) continue;

            $detalle = json_decode(
                (string)($item["detalle_comercial"] ?? ""), true
            );

            if (!is_array($detalle)) $detalle = [];

            $items[] = [
                "id" => (int)$item["id"],
                "product_id" => (int)($item["product_id"] ?? 0),
                "origen" => !empty($item["product_id"]) ? "CATALOGO" : "MANUAL",
                "especial" => !empty($detalle["especial"]),
                "variable" => !empty($detalle["variable"]),
                "nombre" => $item["manual_name"],
                "codigo" => $item["manual_code"],
                "unidad" => $item["unit_code"],
                "cantidad" => $item["quantity"],
                "precio" => $item["price"],
                "total" => $item["total"],
                "presentacion_id" => (int)($detalle["presentacion_id"] ?? 0),
                "tipo_precio_aplicado" => (int)($detalle["tipo_precio_id"] ?? 0),
                "vehiculo_cotizado_id" => (int)($detalle["vehiculo_id"] ?? 0),
                "viajes_cotizados" => (int)($detalle["logistica"]["viajes"] ?? 0),
                "total_cotizado" => $detalle["total"] ?? $item["total"],
                "precio_manual_venta" => !empty($detalle["precio_editado"])
                    ? $item["price"] : null,
                "detalle_comercial" => $detalle
            ];
        }

        return [
            "status" => "ok",
            "answer" => "Venta consultada correctamente.",
            "results" => [
                "id" => (int)$venta["id"],
                "tipo" => $venta["sale_kind"] === "RAPIDA" ? "rapida" : "nota",
                "inventario_estado" => (int)$venta["inventario_estado"],
                "inventario_omitido" => (int)$venta["inventario_omitido"],
                "requiere_devolucion_inventario" => $resultado["requiere_devolucion_inventario"],
                "version" => $resultado["version"],
                "folio" => $resultado["folio"],
                "caja_id" => (int)($venta["cash_register_id"] ?? 0),
                "caja_nombre" => $resultado["caja"]["name"] ?? "",
                "fecha_edicion" => $venta["fecha_edicion"],
                "cliente_id" => (int)$venta["cliente_id"],
                "cliente" => $venta["client_name"],
                "vendedor" => $venta["seller_name"],
                "direccion" => $venta["client_address"],
                "telefono" => $venta["client_phone"],
                "forma_pago" => strtoupper($venta["payment_method"]),
                "tipo_pago" => $venta["tipo_pago"] ?? null,
                "metodo_pago" => $venta["metodo_pago"] ?? null,
                "referencia" => $venta["bank_reference"],
                "fecha_operacion" => str_replace(
                    " ", "T", substr($venta["created_at"], 0, 16)
                ),
                "observaciones" => $venta["notes"],
                "tipo_precio_id" => (int)($venta["tipo_precio_id"] ?? 1),
                "destino_id" => (int)($venta["destino_id"] ?? 0),
                "destino_nombre" => $venta["destino_nombre"] ?? "Patio",
                "entrega_libre" => ($venta["destino_nombre"] ?? "") === "Entrega libre" ? 1 : 0,
                "comision_id" => (int)($venta["comision_id"] ?? 0),
                "total" => $venta["total_amount"],
                "recibido" => $venta["initial_paid"],
                "saldo" => $venta["pending_amount"],
                "importe_reembolso" => $resultado["datos_cancelacion"]["recibido"] ?? null,
                "items" => $items
            ],
            "code" => 200
        ];

    } catch (DomainException $e) {
        return ["status"=>"warning", "answer"=>$e->getMessage(), "code"=>403];

    } catch (InvalidArgumentException $e) {
        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => $e->getCode() ?: 400
        ];

    } catch (Throwable $e) {
        error_log("Consultar edición de venta: ".$e->getMessage());
        return [
            "status" => "error",
            "answer" => "No fue posible consultar la venta.",
            "code" => 500
        ];
    }
}

public function cancelarVenta(array $data = []): array {
    $bloqueoAlmacen = null;
    $transaccion = false;

    try {
        if (!$this->conn) {
            throw new RuntimeException("No existe conexión con MySQL.");
        }

        $this->exigirAdminClientes();

        $corp = $this->corpClientes();
        $id = $this->idCosteo($data,"id");

        $bloqueoAlmacen = $this->bloquearAlmacen(true);

        // VALIDAR EXISTENCIA Y CANCELACIÓN PREVIA

        $registrada = $this->filaCosteo(
            "SELECT id,ticket_barcode,eliminado,cancelado,inventario_estado
             FROM sales WHERE corp_id=? AND id=? LIMIT 1",
            [$corp,$id]
        );

        if (!$registrada || (int)$registrada["eliminado"] === 1) {
            throw new InvalidArgumentException("La venta no está disponible.",404);
        }

        if ((int)$registrada["cancelado"] === 1) {
            $pendiente = (int)$registrada["inventario_estado"] === 1 &&
                !$this->recuperarInventarioVentas($corp);

            return [
                "status"=>"ok",
                "answer"=>$pendiente
                    ? "La venta ya está cancelada; su inventario sigue pendiente."
                    : "La venta ya estaba cancelada.",
                "results"=>[
                    "id"=>$id,
                    "folio"=>$registrada["ticket_barcode"],
                    "cancelada"=>true,
                    "duplicada"=>true,
                    "inventario_pendiente"=>$pendiente
                ],
                "code"=>200
            ];
        }

        if (!$this->recuperarInventarioVentas($corp)) {
            throw new InvalidArgumentException(
                "Existen movimientos de inventario pendientes de recuperar.",409
            );
        }

        // VALIDAR CONFIRMACIÓN

        $version = $this->textoVenta($data,"version",64);

        if (!preg_match('/^[a-f0-9]{64}$/D',$version)) {
            throw new InvalidArgumentException(
                "Consulta nuevamente la venta antes de cancelarla."
            );
        }


        if (!$this->conn->begin_transaction()) {
            throw new RuntimeException("No fue posible iniciar la cancelación.");
        }

        $transaccion = true;
        $original = $this->cargarVentaEdicion($corp,$id,true,true);
        $venta = $original["venta"];
        $cuenta = $original["cuenta"];
        $folio = $original["folio"];

        if (!hash_equals($original["version"],$version)) {
            throw new InvalidArgumentException(
                "La venta cambió. Consulta nuevamente su información.",409
            );
        }

        // VALIDAR DEVOLUCIÓN REAL DE INVENTARIO

$requiereDevolucionInventario =
    $original["requiere_devolucion_inventario"];

if (
    $requiereDevolucionInventario &&
    (string)($data["confirmar_mercancia"] ?? "") !== "1"
) {

    throw new InvalidArgumentException(
        "Confirma la devolución de la mercancía descontada."
    );

}

        $forma = strtoupper($venta["payment_method"]);
        $credito = in_array($forma,["CREDITO","PARCIALIDADES"],true);
        $total = $venta["total_amount"];
        $reembolsoCentavos = $original["datos_cancelacion"]["recibido_centavos"] ?? null;
        $importeDevuelto = $original["datos_cancelacion"]["recibido"] ?? null;

        if (!is_int($reembolsoCentavos) ||
            $reembolsoCentavos < 0 ||
            $this->centavosVenta($importeDevuelto) !== $reembolsoCentavos ||
            $reembolsoCentavos > $this->centavosVenta($total)) {
            throw new RuntimeException(
                "No fue posible verificar el importe de la devolución."
            );
        }
        $fecha = date("Y-m-d H:i:s");
        $planInventario = null;

        // PREPARAR DEVOLUCIÓN DE INVENTARIO

        if ($requiereDevolucionInventario) {
            $planAnterior = json_decode($venta["inventario_plan"],true);

            $planInventario = $this->prepararInventarioVenta(
                $corp,[],$planAnterior
            );

            $planInventario["cancelacion"] = true;

            foreach ($planInventario["movimientos"] as &$movimiento) {
                $movimiento["tipo"] = 7;
            }
            unset($movimiento);
        }

        // VALIDAR DISTRIBUCIÓN DEL REEMBOLSO

        $efectivoCentavos = 0;
        $transferenciaCentavos = 0;
        $cajaId = null;
        $referencia = "";

        if ($reembolsoCentavos > 0) {
            if ((string)($data["confirmar_reembolso"] ?? "") !== "1") {
                throw new InvalidArgumentException(
                    "Confirma que el dinero fue devuelto al cliente."
                );
            }

            $efectivoCentavos = $this->centavosVenta(
                $data["reembolso_efectivo"] ?? ""
            );

            if ($efectivoCentavos === null ||
                $efectivoCentavos > $reembolsoCentavos) {
                throw new InvalidArgumentException("El importe de efectivo no es válido.");
            }

            $transferenciaCentavos = $reembolsoCentavos-$efectivoCentavos;

            if ($transferenciaCentavos > 0) {
                $referencia = $this->textoVenta($data,"referencia_reembolso",64);

                if ($referencia === "") {
                    throw new InvalidArgumentException(
                        "Captura la referencia del reembolso bancario."
                    );
                }
            }

            // UTILIZAR UNA CAJA ACTUALMENTE ABIERTA

            if ($efectivoCentavos > 0) {
                $cajaId = $this->idCosteo($data,"caja_id");

                $caja = $this->filaCosteo(
    "SELECT id,current_balance
     FROM cash_registers
     WHERE corp_id = ?
       AND id=?
       AND kind='CASH'
       AND is_active=1
     LIMIT 1 FOR UPDATE",
    [$this->corpClientes(), $cajaId]
);

                $turno = $this->filaCosteo(
    "SELECT id FROM cash_shifts
     WHERE corp_id = ?
       AND cash_register_id=?
       AND status='ABIERTO'
     LIMIT 1 FOR UPDATE",
    [$this->corpClientes(), $cajaId]
);

                if (!$caja || !$turno) {
                    throw new InvalidArgumentException(
                        "Selecciona una caja con turno abierto.",409
                    );
                }

                $saldoCaja = $this->centavosVenta($caja["current_balance"]);

                if ($saldoCaja === null || $saldoCaja < $efectivoCentavos) {
                    throw new InvalidArgumentException(
                        "La caja no tiene suficiente efectivo para el reembolso.",409
                    );
                }
            }
        }

        // CANCELAR CUENTA POR COBRAR

        if ($credito) {
            $stmt = $this->ejecutarSqlVenta(
    "UPDATE receivables
     SET status='CANCELADO',
         updated_at=NOW()
     WHERE corp_id = ?
       AND id=?
       AND sale_id=?
       AND status IN ('PENDIENTE','PAGADO')
       AND paid_amount=?",
    "siis",
    [
        $this->corpClientes(),
        $cuenta["id"],
        $id,
        $importeDevuelto
    ]
);

            $afectados = $stmt->affected_rows;
            $stmt->close();

            if ($afectados !== 1) {
                throw new RuntimeException("No fue posible cancelar el crédito.");
            }
        }

        // PREPARAR REEMBOLSOS

        $reembolsos = [];

        if ($efectivoCentavos > 0) {
            $reembolsos[] = [
                "codigo"=>"CV-".$id."-E",
                "origen"=>"CAJA",
                "caja"=>$cajaId,
                "referencia"=>null,
                "importe"=>number_format($efectivoCentavos/100,2,".","")
            ];
        }

        if ($transferenciaCentavos > 0) {
            $reembolsos[] = [
                "codigo"=>"CV-".$id."-T",
                "origen"=>"BANCO",
                "caja"=>null,
                "referencia"=>$referencia,
                "importe"=>number_format($transferenciaCentavos/100,2,".","")
            ];
        }

        $descripcion = "Cancelación de venta ".$folio;

        // REGISTRAR CONTRAMOVIMIENTOS

        foreach ($reembolsos as $r) {
            $codigo = $r["codigo"];
            $origen = $r["origen"];
            $idCaja = $r["caja"];
            $importe = $r["importe"];
            $refMovimiento = $r["referencia"] ?? $codigo;

            $this->ejecutarSqlVenta(
    "INSERT INTO refunds (
        corp_id,
        sale_id,code,amount,cash_register_id,origin,
        bank_reference,note,created_at
    ) VALUES (?,?,?,?,?,?,?,?,?)",
    "sississss",
    [
        $this->corpClientes(),
        $id,
        $codigo,
        $importe,
        $idCaja,
        $origen,
        $r["referencia"],
        $descripcion,
        $fecha
    ]
)->close();

            $this->ejecutarSqlVenta(
    "INSERT INTO account_moves (
        corp_id,
        `date`,`type`,`origin`,cash_register_id,
        user_reference_name,reference,amount,user_id,
        link_type,link_id,ticket_number,status,
        note,notes,created_at,updated_at
    ) VALUES (?,?,'SALIDA',?,?,?,?,?,?,'VENTA',?,?,
              'PAGADO',?,?,?,?)",
    "sssisssiisssss",
    [
        $this->corpClientes(),
        $fecha,
        $origen,
        $idCaja,
        $venta["client_name"],
        $refMovimiento,
        $importe,
        $this->usuarioOperador,
        $id,
        $codigo,
        $descripcion,
        "Reembolso por cancelación de venta.",
        $fecha,
        $fecha
    ]
)->close();

            if ($origen === "CAJA") {
                $this->ejecutarSqlVenta(
    "INSERT INTO cash_flows (
        corp_id,
        cash_register_id,user_id,amount,`type`,
        description,reference,created_at
    ) VALUES (?,?,?,?,'OUT',?,?,?)",
    "siissss",
    [
        $this->corpClientes(),
        $idCaja,
        $this->usuarioOperador,
        $importe,
        $descripcion,
        $codigo,
        $fecha
    ]
)->close();

                $stmt = $this->ejecutarSqlVenta(
    "UPDATE cash_registers
     SET current_balance=current_balance-?,
         updated_at=?
     WHERE corp_id = ?
       AND id=?
       AND kind='CASH'
       AND is_active=1
       AND current_balance>=?",
    "sssis",
    [
        $importe,
        $fecha,
        $this->corpClientes(),
        $idCaja,
        $importe
    ]
);

                $afectados = $stmt->affected_rows;
                $stmt->close();

                if ($afectados !== 1) {
                    throw new RuntimeException(
                        "No fue posible actualizar el saldo de caja."
                    );
                }
            }
        }

        // CANCELAR LA VENTA SIN ELIMINAR SU HISTORIAL

        $stmt = $this->ejecutarSqlVenta(
            "UPDATE sales SET cancelado=1,pending_amount=0,
                    updated_at=NOW()
             WHERE corp_id=? AND id=? AND eliminado=0 AND cancelado=0",
            "si",[$corp,$id]
        );

        $afectados = $stmt->affected_rows;
        $stmt->close();

        if ($afectados !== 1) {
            throw new RuntimeException("No fue posible cancelar la venta.");
        }

        // CONSERVAR EL PLAN PARA RECUPERACIÓN EN MYISAM

        if ($planInventario !== null) {
            $this->guardarPlanInventarioVenta($corp,$id,$planInventario);
        }

        if (!$this->conn->commit()) {
            throw new RuntimeException("No fue posible confirmar la cancelación.");
        }

        $transaccion = false;

        // APLICAR DEVOLUCIÓN DE INVENTARIO

        $pendiente = $planInventario !== null &&
            !$this->recuperarInventarioVentas($corp);

        return [
            "status"=>"ok",
            "answer" => $pendiente

    ? "Venta cancelada; devolución de inventario pendiente."

    : (
        $requiereDevolucionInventario

            ? "Venta cancelada y mercancía reincorporada correctamente."

            : "Venta cancelada correctamente. El inventario permanece sin cambios."
    ),
            "results"=>[
                "id"=>$id,
                "folio"=>$folio,
                "total"=>$total,
                "forma_pago"=>$forma,
                "cancelada"=>true,
                "credito_cancelado"=>$credito,
                "importe_devuelto"=>$importeDevuelto,
                "reembolso_efectivo"=>number_format($efectivoCentavos/100,2,".",""),
                "reembolso_transferencia"=>number_format($transferenciaCentavos/100,2,".",""),
                "inventario_pendiente"=>$pendiente,
                "duplicada"=>false
            ],
            "code"=>200
        ];

    } catch (DomainException $e) {
        if ($transaccion) $this->conn->rollback();

        return ["status"=>"warning","answer"=>$e->getMessage(),"code"=>403];

    } catch (InvalidArgumentException | UnexpectedValueException $e) {
        if ($transaccion) $this->conn->rollback();

        return [
            "status"=>"warning",
            "answer"=>$e->getMessage(),
            "code"=>in_array($e->getCode(),[404,409],true)
                ? $e->getCode() : 400
        ];

    } catch (Throwable $e) {
        if ($transaccion) $this->conn->rollback();

        error_log("Cancelar venta: ".$e->getMessage());

        return [
            "status"=>"error",
            "answer"=>"No fue posible confirmar la cancelación. Consulta el historial antes de reintentar.",
            "code"=>500
        ];

    } finally {
        $this->valeLiberar($bloqueoAlmacen);
    }
}

private function actualizarVentaExistente(
    array $original,
    array $venta,
    array $ctx,
    array $items,
    ?int $comisionId,
    array $datos
): array {
    $anterior = $original["venta"];
    $cuenta = $original["cuenta"];
    $movimiento = $original["movimiento"];
    $flujo = $original["flujo"];
    $caja = $original["caja"];
    $corp = $ctx["corp"];
    $id = (int)$anterior["id"];
    $folio = $original["folio"];
    $forma = strtoupper($anterior["payment_method"]);
    $credito = $forma === "CREDITO";

    $total = $datos["total"];
    $totalAnterior = $this->centavosVenta($anterior["total_amount"]);
    $totalNuevo = $this->centavosVenta($total);
    $diferencia = $totalNuevo - $totalAnterior;

    if (!$credito && (int)($venta["confirmar_cobro"] ?? 0) !== 1) {
        throw new InvalidArgumentException("Confirma que el importe corresponde al cobro real.");
    }

    $pagado = $credito ? "0.00" : $total;
    $saldo = $credito ? $total : "0.00";
    $referencia = $forma === "TRANSFERENCIA" ? $datos["referencia"] : "";
    $ajuste = number_format($diferencia / 100, 2, ".", "");

    // FECHA DE LA OPERACIÓN

    $fechaOperacion = $anterior["created_at"];
    $fechaSolicitada = $this->textoVenta($venta, "fecha_operacion", 20);
    $fechaOriginal = str_replace(" ", "T", substr($fechaOperacion, 0, 16));

    if ($fechaSolicitada !== "" && $fechaSolicitada !== $fechaOriginal) {
        if (!$credito) {
            throw new InvalidArgumentException("No se permite cambiar la fecha de un cobro registrado.");
        }

        $fechaOperacion = $this->fechaOperacion($venta, null, true);
    }

    if ($cuenta && !empty($cuenta["due_date"]) &&
        $cuenta["due_date"] < substr($fechaOperacion, 0, 10)) {
        throw new InvalidArgumentException("La fecha supera el vencimiento de la cuenta.");
    }

    // VALIDAR AJUSTE DE CAJA

    $saldoCaja = null;

    if ($flujo) {
        $saldoCaja = $this->centavosVenta($caja["current_balance"]);

        if ($saldoCaja === null ||
            $saldoCaja + $diferencia < 0 ||
            $saldoCaja + $diferencia > 9999999999) {
            throw new InvalidArgumentException("El ajuste produciría un saldo de caja inválido.", 409);
        }
    }

    // RESOLVER CLIENTE DE LA VENTA

    $clienteNuevo = false;
    $clienteConvertido = false;

    if ($anterior["sale_kind"] === "NOTA") {
        $datosCliente = $this->resolverClienteVentaNota(
            $corp,
            $datos["clienteId"],
            $datos["cliente"]
        );

        $datos["clienteId"] = $datosCliente["id"];
        $datos["cliente"] = $datosCliente["nombre"];
        $clienteNuevo = $datosCliente["nuevo"];
        $clienteConvertido = $datosCliente["convertido"];

        if ($credito && $datos["clienteId"] === null) {
            throw new InvalidArgumentException(
                "No se puede registrar una cuenta por cobrar sin cliente."
            );
        }
    }

    // ACTUALIZAR LA VENTA ORIGINAL

    $parametros = [
        $datos["cliente"], $datos["clienteId"], $datos["direccion"],
        $datos["telefono"], $datos["vendedor"], $datos["observaciones"],
        $fechaOperacion, $total, $pagado, $saldo, $referencia,
        $ctx["destino_id"] ?: null, $ctx["destino_nombre"],
        $ctx["tipo_precio_id"], $comisionId, $corp, $id
    ];

    $stmt = $this->ejecutarSqlVenta(
        "UPDATE sales SET
            client_name=?, cliente_id=?,
            client_address=?, client_phone=?,
            seller_name=?, notes=?, created_at=?,
            total_amount=?, initial_paid=?, pending_amount=?,
            bank_reference=?, destino_id=?, destino_nombre=?,
            tipo_precio_id=?, comision_id=?,
            updated_at=NOW(), fecha_edicion=NOW()
         WHERE corp_id=? AND id=?",
        str_repeat("s", count($parametros)), $parametros
    );
    $stmt->close();

    // ACTUALIZAR ARTÍCULOS

    $stmt = $this->ejecutarSqlVenta(
    "DELETE FROM sale_items
     WHERE corp_id = ?
       AND sale_id=?",
    "si",
    [$this->corpClientes(), $id]
);
    $eliminados = $stmt->affected_rows;
    $stmt->close();

    if ($eliminados !== count($original["items"])) {
        throw new RuntimeException("Los artículos originales fueron modificados.");
    }

    $this->insertarArticulosVenta($id, $items);

    // ACTUALIZAR CUENTA POR COBRAR O COBRO EXISTENTE

    if ($credito) {
        $stmt = $this->ejecutarSqlVenta(
    "UPDATE receivables SET
        client_id=?,
        client_name=?,
        total_amount=?,
        created_at=?,
        updated_at=NOW()
     WHERE corp_id = ?
       AND id=?
       AND sale_id=?
       AND status='PENDIENTE'
       AND paid_amount=0",
    "issssii",
    [
        $datos["clienteId"],
        $datos["cliente"],
        $total,
        $fechaOperacion,
        $this->corpClientes(),
        $cuenta["id"],
        $id
    ]
);
        $stmt->close();

    } else {
        $referenciaMovimiento = $referencia !== "" ? $referencia : $folio;

        $stmt = $this->ejecutarSqlVenta(
    "UPDATE account_moves SET
        amount=?,
        reference=?,
        user_reference_name=?,
        notes=?,
        updated_at=NOW()
     WHERE corp_id = ?
       AND id=?
       AND link_type='VENTA'
       AND link_id=?",
    "sssssii",
    [
        $total,
        $referenciaMovimiento,
        $datos["vendedor"],
        $datos["observaciones"],
        $this->corpClientes(),
        $movimiento["id"],
        $id
    ]
);
        $stmt->close();

        // AJUSTAR ÚNICAMENTE LA DIFERENCIA DE EFECTIVO

        if ($flujo && $diferencia !== 0) {
            $stmt = $this->ejecutarSqlVenta(
    "UPDATE cash_flows SET amount=?
     WHERE corp_id = ?
       AND id=?
       AND cash_register_id=?
       AND type='IN'",
    "ssii",
    [
        $total,
        $this->corpClientes(),
        $flujo["id"],
        $caja["id"]
    ]
);
            $stmt->close();

            $stmt = $this->ejecutarSqlVenta(
    "UPDATE cash_registers SET
        current_balance=current_balance+?,
        updated_at=NOW()
     WHERE corp_id = ?
       AND id=?
       AND kind='CASH'
       AND is_active=1",
    "ssi",
    [
        $ajuste,
        $this->corpClientes(),
        $caja["id"]
    ]
);

            $actualizados = $stmt->affected_rows;
            $stmt->close();

            if ($actualizados !== 1) {
                throw new RuntimeException("No fue posible ajustar el saldo de caja.");
            }
        }
    }

    // COMPROBAR CONSISTENCIA ANTES DEL COMMIT

    $actualizada = $this->cargarVentaEdicion($corp, $id, true);

    if ($this->centavosVenta($actualizada["venta"]["total_amount"]) !== $totalNuevo ||
        (int)$actualizada["venta"]["cliente_id"] !== (int)$datos["clienteId"] ||
        $actualizada["folio"] !== $folio ||
        (int)($actualizada["cuenta"]["id"] ?? 0) !== (int)($cuenta["id"] ?? 0) ||
        (int)($actualizada["movimiento"]["id"] ?? 0) !== (int)($movimiento["id"] ?? 0) ||
        (int)($actualizada["flujo"]["id"] ?? 0) !== (int)($flujo["id"] ?? 0)) {
        throw new RuntimeException("No fue posible validar la actualización de la venta.");
    }

    if ($caja && $this->centavosVenta($actualizada["caja"]["current_balance"]) !==
        $saldoCaja + $diferencia) {
        throw new RuntimeException("El saldo final de caja no coincide con el ajuste.");
    }

    return [
        "id" => $id,
        "folio" => $folio,
        "referencia" => $folio,
        "tipo" => $anterior["sale_kind"],
        "cliente_id" => $datos["clienteId"],
        "cliente" => $datos["cliente"],
        "total_anterior" => $anterior["total_amount"],
        "total" => $total,
        "diferencia" => $ajuste,
        "recibido" => $pagado,
        "saldo" => $saldo,
        "forma_pago" => $forma,
        "fecha_edicion" => $actualizada["venta"]["fecha_edicion"],
        "version" => $actualizada["version"],
        "cliente_nuevo" => $clienteNuevo,
        "cliente_convertido" => $clienteConvertido,
        "duplicada" => false,
        "editada" => true
    ];
}

private function resolverClienteVentaNota($corpId, $clienteId, $nombre) {
    $registro = null;

    if ($clienteId !== null) {
        $stmt = $this->ejecutarSqlVenta(
            "SELECT id, nombre, apellido, tipo
             FROM clientes
             WHERE corp_id = ?
               AND id = ?
               AND eliminado = 0
             LIMIT 1 FOR UPDATE",
            "si",
            [$corpId, $clienteId]
        );

        $registro = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$registro) {
            throw new InvalidArgumentException(
                "El cliente seleccionado ya no está disponible."
            );
        }

    } elseif ($nombre !== '') {
        $stmt = $this->ejecutarSqlVenta(
            "SELECT id, nombre, apellido, tipo
             FROM clientes
             WHERE corp_id = ?
               AND eliminado = 0
               AND TRIM(CONCAT_WS(' ', nombre, apellido))
                   COLLATE utf8mb4_general_ci
                   = ? COLLATE utf8mb4_general_ci
             LIMIT 2 FOR UPDATE",
            "ss",
            [$corpId, $nombre]
        );

        $resultado = $stmt->get_result();
        $registro = $resultado->fetch_assoc();
        $segunda = $resultado->fetch_assoc();
        $stmt->close();

        if ($segunda) {
            throw new InvalidArgumentException(
                "Existe más de un cliente con ese nombre. Selecciona el cliente correcto del catálogo."
            );
        }
    }

    if ($registro) {
    $idCliente = (int)$registro['id'];
    $tipoCliente = (int)$registro['tipo'];

    $nombreCompleto = trim(
        (string)$registro['nombre'] . ' ' .
        (string)($registro['apellido'] ?? '')
    );

    if ($nombreCompleto === '' || strlen($nombreCompleto) > 100) {
        throw new InvalidArgumentException(
            "El nombre del cliente no es válido para la nota."
        );
    }

    // CONVERTIR PROSPECTO EN CLIENTE
    if ($tipoCliente === 0) {
        $stmt = $this->ejecutarSqlVenta(
            "UPDATE clientes
             SET tipo = 1,
                 fechaEditado = NOW()
             WHERE corp_id = ?
               AND id = ?
               AND tipo = 0
               AND eliminado = 0",
            "si",
            [$corpId, $idCliente]
        );

        $stmt->close();

    } elseif ($tipoCliente !== 1) {
        throw new InvalidArgumentException(
            "El tipo de cliente no es válido."
        );
    }

    return [
        'id' => $idCliente,
        'nombre' => $nombreCompleto,
        'nuevo' => false,
        'convertido' => $tipoCliente === 0
    ];
}

    if ($nombre === '') {
        return [
            'id' => null,
            'nombre' => 'Público general',
            'nuevo' => false,
            'convertido' => false
        ];
    }

    $stmt = $this->ejecutarSqlVenta(
        "INSERT INTO clientes (
            corp_id,
            nombre,
            apellido,
            tipo,
            tipo_precio_id,
            limite_credito,
            formAlta,
            eliminado
        ) VALUES (
            ?, ?, NULL, 1, 1, 0, 'ORGANICO', 0
        )",
        "ss",
        [$corpId, $nombre]
    );

    $idNuevo = (int)$this->conn->insert_id;
    $stmt->close();

    if ($idNuevo <= 0) {
        throw new RuntimeException(
            "No fue posible obtener el ID del nuevo cliente."
        );
    }

    return [
        'id' => $idNuevo,
        'nombre' => $nombre,
        'nuevo' => true,
        'convertido' => false
    ];
}

private function calcularComisionVenta(
    array $venta,
    int $subtotalCentavos,
    string $corp,
    bool $validarCotizacion = true
): array {

    $id = $this->enteroProducto(
        $venta["comision_id"] ?? 0,
        "comision_id",
        0,
        4294967295
    );

    // VENTA SIN COMISIÓN

    if ($id === 0) {

        return [
            "id" => null,
            "recargo_centavos" => 0
        ];

    }

    // CONSULTAR COMISIÓN DEL CORPORATIVO

    $comision = $this->filaCosteo(
        "SELECT id,
                nombre,
                porcentaje,
                monto_extra,
                tipo_aplicacion
         FROM comisiones
         WHERE corp_id = ?
           AND id = ?
           AND tipo = 1
           AND eliminado = 0
         LIMIT 1",
        [$corp, $id]
    );

    if (!$comision) {

        throw new InvalidArgumentException(
            "La comisión ya no está disponible.",
            409
        );

    }

    $tipo = $comision["tipo_aplicacion"];

    $porcentaje = $this->decimalProducto(
        $comision["porcentaje"],
        "porcentaje",
        3,
        4
    );

    $extra = $this->decimalProducto(
        $comision["monto_extra"],
        "monto_extra",
        8,
        4
    );

    if (
        $porcentaje === null ||
        $extra === null ||
        (float)$porcentaje > 100 ||
        !in_array($tipo, ["RECARGO", "GASTO"], true)
    ) {

        throw new RuntimeException(
            "La configuración de la comisión no es válida."
        );

    }

    // CONVERTIR LA TARIFA A ENTEROS

    $tasa = (int)str_replace(".", "", $porcentaje);
    $fijo = (int)str_replace(".", "", $extra);

    $divisor = 1000000;

    // CALCULAR LA COMISIÓN EN CENTAVOS

    $importeCentavos =

        intdiv($subtotalCentavos, $divisor) * $tasa +

        intdiv($fijo, 100) +

        intdiv(
            ($subtotalCentavos % $divisor) * $tasa +
            ($fijo % 100) * 10000 +
            500000,
            $divisor
        );

    // VALIDAR QUE LA TARIFA VISUALIZADA SIGA VIGENTE

    $cotizacion = $venta["comision_cotizacion"] ?? null;

    if ($validarCotizacion && (
        !is_array($cotizacion) ||
        ($cotizacion["nombre"] ?? null) !== (string)$comision["nombre"] ||
        ($cotizacion["porcentaje"] ?? null) !== $porcentaje ||
        ($cotizacion["monto_extra"] ?? null) !== $extra ||
        ($cotizacion["tipo_aplicacion"] ?? null) !== $tipo ||
        ($cotizacion["subtotal_centavos"] ?? null) !== $subtotalCentavos ||
        ($cotizacion["importe_centavos"] ?? null) !== $importeCentavos
    )) {
        throw new InvalidArgumentException(
            "La comisión o el importe de la venta cambió.",
            409
        );
    }

    // ÚNICAMENTE LOS RECARGOS INCREMENTAN EL TOTAL

    $recargoCentavos = $tipo === "RECARGO"
        ? $importeCentavos
        : 0;

    if (
        $subtotalCentavos + $recargoCentavos
        > 9999999999
    ) {

        throw new InvalidArgumentException(
            "El total de la venta supera el máximo permitido."
        );

    }

    return [
        "id" => (int)$comision["id"],
        "recargo_centavos" => $recargoCentavos
    ];

}

private function obtenerDatosPagoVenta(
    array $venta,
    string $forma,
    string $metodoAbono = ""
): array {

    $credito = in_array(
        $forma,
        ["CREDITO", "PARCIALIDADES"],
        true
    );

    $tipoPago = $credito ? "PPD" : "PUE";

    // VALIDAR MÉTODO DE PAGO PUE O PPD

    $tipoSolicitado = $this->textoVenta(
        $venta,
        "tipo_pago",
        3
    );

    if (
        $tipoSolicitado !== "" &&
        $tipoSolicitado !== $tipoPago
    ) {

        throw new InvalidArgumentException(
            "El método de pago no coincide con la condición de la venta."
        );

    }

    // RECIBIR FORMA DE PAGO REAL

    $metodoSolicitado = $this->textoVenta(
        $venta,
        "metodo_pago",
        25
    );

    $canalCobro = null;
    $metodoPago = null;

    // DETERMINAR LA MODALIDAD INTERNA

    switch ($forma) {

        case "EFECTIVO":
        case "TRANSFERENCIA":

            $canalCobro = $forma;

            $metodoPago = $metodoSolicitado !== ""
                ? $metodoSolicitado
                : $forma;

            break;

        case "PARCIALIDADES":

            $canalCobro = $metodoAbono;

            $metodoPago = $metodoSolicitado !== ""
                ? $metodoSolicitado
                : $metodoAbono;

            break;

        case "CREDITO":

            $metodoPago = $metodoSolicitado !== ""
                ? $metodoSolicitado
                : null;

            break;

        default:

            throw new InvalidArgumentException(
                "La modalidad de pago no es válida."
            );

    }

    // VALIDAR FORMA DE PAGO

    if (
        $metodoPago !== null &&
        !isset(self::FORMAS_PAGO_VENTA[$metodoPago])
    ) {

        throw new InvalidArgumentException(
            "La forma de pago no es válida."
        );

    }

    // VALIDAR CONSISTENCIA DEL CANAL CONTABLE

    if ($canalCobro !== null) {

        $canalEsperado = $metodoPago === "EFECTIVO"
            ? "EFECTIVO"
            : "TRANSFERENCIA";

        if ($canalCobro !== $canalEsperado) {

            throw new InvalidArgumentException(
                "La forma de pago no coincide con el canal del cobro."
            );

        }

    }

    // VALIDAR ABONO INICIAL

    $abonoSolicitado = $this->textoVenta(
        $venta,
        "abono",
        11
    );

    if (
        $forma !== "PARCIALIDADES" &&
        $abonoSolicitado !== "" &&
        $this->centavosVenta($abonoSolicitado) !== 0
    ) {

        throw new InvalidArgumentException(
            "El abono inicial no coincide con la modalidad de la venta."
        );

    }

    return [
        "tipo_pago" => $tipoPago,
        "metodo_pago" => $metodoPago
    ];

}

public function guardarVentaNota($data, bool $rapidaEdicion = false) {
    $json = [];
    $transaccion = false;
    $token = '';
    $etapa = "validaciones";
    $idVentaAnterior = null;
    $originalEdicion = null;
    $bloqueoAlmacen = null;
 
    if (!$this->conn) {
        $json = ['status'=>'error','answer'=>'No existe conexión con MySQL.','code'=>500];
    } else {
        try {
            $venta = isset($data['venta']) && is_string($data['venta']) ? json_decode($data['venta'], true) : null;
            if (!is_array($venta)) throw new InvalidArgumentException('No se recibieron datos válidos de la venta.');

            $bloqueoAlmacen = $this->bloquearAlmacen(true);

            // IDENTIFICAR MODALIDAD DE GUARDADO

if (array_key_exists("id_venta_anterior", $data)) {
    $idVentaAnterior = $this->idCosteo($data, "id_venta_anterior");
    $this->exigirAdminClientes();

    $versionEdicion = $this->textoVenta($venta, "version", 64);

    if (!preg_match('/^[a-f0-9]{64}$/D', $versionEdicion)) {
        throw new InvalidArgumentException("Consulta nuevamente la venta antes de editarla.");
    }
} elseif (array_key_exists("version", $venta)) {
    throw new InvalidArgumentException("No se recibió el identificador de la venta original.");
}

$esEdicion = $idVentaAnterior !== null;

if ($rapidaEdicion) {
    if (!$esEdicion) {
        throw new InvalidArgumentException("No se recibió la venta original.");
    }

    $venta["cliente_id"] = null;
    $venta["cliente"] = "Mostrador";
    $venta["vendedor"] = "Mostrador";
    $venta["direccion"] = "";
    $venta["telefono"] = "";
    $venta["destino_id"] = 0;
    $venta["entrega_libre"] = 0;
    $venta["tipo_precio_manual"] = 0;
}

$modoFecha = isset($venta["modo_fecha"])
    ? (string)$venta["modo_fecha"]
    : "";

$fechaSolicitada = isset($venta["fecha_operacion"])
    ? trim((string)$venta["fecha_operacion"])
    : "";

if (!in_array($modoFecha, ["AUTOMATICA", "MANUAL"], true)) {
    throw new InvalidArgumentException(
        "Actualiza la página. Se detectó una versión anterior del formulario."
    );
}

if ($modoFecha === "MANUAL" && $fechaSolicitada === "") {
    throw new InvalidArgumentException(
        "No se recibió la fecha seleccionada por el administrador."
    );
}

if ($modoFecha === "AUTOMATICA" && $fechaSolicitada !== "") {
    throw new InvalidArgumentException(
        "La modalidad de fecha no coincide con la fecha enviada."
    );
}


            // PROTECCIÓN CONTRA REGISTROS DUPLICADOS

            if (!$esEdicion) {
                $token = $this->textoVenta($venta, "solicitud_id", 32);

                if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
                    throw new InvalidArgumentException("Identificador de solicitud inválido.");
                }

                $hash = hash("sha256", $data["venta"]);
                $registrada = $this->ventaRegistradaComercial($token, "NOTA", $hash);

                if ($registrada !== null) return $registrada;
            }

            if (!$this->recuperarInventarioVentas($this->corpClientes())) {
                return [
                    "status"=>"warning",
                    "answer"=>"Hay movimientos de ventas pendientes de recuperar.",
                    "code"=>503
                ];
            }

            //$cliente = '';
            $cliente = $this->textoVenta($venta, 'cliente', 100);
            $cliente = preg_replace('/\s+/u', ' ', $cliente);
            $vendedor = $this->textoVenta($venta, 'vendedor', 100);
            $direccion = $this->textoVenta($venta, 'direccion', 255);
            $telefono = $this->textoVenta($venta, 'telefono', 50);
            $folioManual = $this->textoVenta($venta, 'folio', 50);
            $observaciones = $this->textoVenta($venta, 'observaciones', 500);
            $forma = $this->textoVenta($venta, 'forma_pago', 30);
            $metodoAbono = $this->textoVenta($venta, 'metodo_abono', 30);
            $referencia = $this->textoVenta($venta, 'referencia', 80);
            $referenciaAbono = $this->textoVenta($venta, 'referencia_abono', 80);
            $cajaId = isset($venta['caja_id']) ? (int)$venta['caja_id'] : 0;

            if ($vendedor === '') {
                throw new InvalidArgumentException(
                    'Debes indicar el vendedor.'
                );
            }
            
            

            /*$clienteId = filter_var(
                $venta['cliente_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($clienteId === false) {
                throw new InvalidArgumentException(
                    'Debes seleccionar un cliente registrado.'
                );
            }

            $corpId = $this->corpClientes();

            $stmt = $this->ejecutarSqlVenta(
                "SELECT id, nombre, apellido, tipo
                 FROM clientes
                 WHERE corp_id = ?
                   AND id = ?
                   AND eliminado = 0
                 LIMIT 1",
                "si",
                [$corpId, $clienteId]
            );

            $registroCliente = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$registroCliente) {
                throw new InvalidArgumentException(
                    'El cliente seleccionado no existe o fue eliminado.'
                );
            }

            if ((int)$registroCliente['tipo'] !== 1) {
                throw new InvalidArgumentException(
                    'No puedes registrar ventas a prospectos.'
                );
            }

            $cliente = trim(
                (string)$registroCliente['nombre'] . ' ' .
                (string)($registroCliente['apellido'] ?? '')
            );

            if ($cliente === '' || strlen($cliente) > 100) {
                throw new InvalidArgumentException(
                    'El nombre del cliente no es válido para la nota.'
                );
            }*/

                $corpId = $this->corpClientes();
$clienteId = null;

if (
    isset($venta['cliente_id']) &&
    $venta['cliente_id'] !== ''
) {
    $clienteId = filter_var(
        $venta['cliente_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($clienteId === false) {
        throw new InvalidArgumentException(
            'El identificador del cliente no es válido.'
        );
    }
}

$requiereCliente = in_array(
    $forma,
    ['CREDITO', 'PARCIALIDADES'],
    true
);

if ($requiereCliente && $clienteId === null && $cliente === '') {
    throw new InvalidArgumentException(
        'Indica el nombre del cliente para registrar una venta con saldo pendiente.'
    );
}


            if ($folioManual !== '' && !preg_match('~^[A-Za-z0-9][A-Za-z0-9._/-]{0,49}$~D', $folioManual)) throw new InvalidArgumentException('El folio solamente permite letras, números, puntos, guiones y diagonales.');
            if (!in_array($forma, ['EFECTIVO','TRANSFERENCIA','CREDITO','PARCIALIDADES'], true)) throw new InvalidArgumentException('Modalidad de pago inválida.');
            // VALIDAR LOS DATOS DE PAGO DE LA NUEVA VENTA

if (!$esEdicion) {

    $datosPago = $this->obtenerDatosPagoVenta(
        $venta,
        $forma,
        $metodoAbono
    );

    $tipoPago = $datosPago["tipo_pago"];
    $metodoPago = $datosPago["metodo_pago"];

}
            if (!isset($venta['items']) || !is_array($venta['items']) || count($venta['items']) < 1 || count($venta['items']) > 100) throw new InvalidArgumentException('Agrega entre 1 y 100 artículos.');


/*$ctx = $this->contextoComercialVenta($venta,false);

$preparacion = $this->prepararArticulosVenta($venta,$ctx);
$items = $preparacion["items"];
$totalCentavos = $preparacion["totalCentavos"];*/

if ($esEdicion) {
    $etapa = "validar_edicion";

        $tablas = ["sales", "sale_items"];

    if ($forma === "CREDITO") {
        $tablas[] = "receivables";
    } else {
        $tablas[] = "account_moves";

        if ($forma === "EFECTIVO") {
            $tablas = array_merge($tablas, [
                "cash_flows", "cash_registers", "cash_shifts"
            ]);
        }
    }

    $marcas = implode(",", array_fill(0, count($tablas), "?"));

    $motores = $this->filasCosteo(
        "SELECT TABLE_NAME, ENGINE
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA=DATABASE()
           AND TABLE_NAME IN ($marcas)",
        $tablas
    );

    $encontradas = array_column($motores, "ENGINE", "TABLE_NAME");

    foreach ($tablas as $tabla) {
        if (strcasecmp($encontradas[$tabla] ?? "", "InnoDB") !== 0) {
            throw new InvalidArgumentException(
                "No se puede editar la venta: la tabla ".$tabla." debe utilizar InnoDB.", 409
            );
        }
    }

    if (!$this->conn->begin_transaction()) {
        throw new RuntimeException("No fue posible iniciar la transacción.");
    }

    $transaccion = true;
    $originalEdicion = $this->cargarVentaEdicion($corpId, $idVentaAnterior, true);
    $anterior = $originalEdicion["venta"];

    if (!hash_equals($originalEdicion["version"], $versionEdicion)) {
        throw new InvalidArgumentException(
            "La venta fue modificada. Abre nuevamente la edición.", 409
        );
    }

    if ($anterior["sale_kind"] !== ($rapidaEdicion ? "RAPIDA" : "NOTA")) {
        throw new InvalidArgumentException("El tipo de venta no coincide con el original.", 409);
    }

    if (strtoupper($anterior["payment_method"]) !== $forma) {
        throw new InvalidArgumentException("Debe conservarse la forma de pago original.", 409);
    }

    if ($folioManual !== "" && $folioManual !== $originalEdicion["folio"]) {
        throw new InvalidArgumentException("No se permite modificar el folio original.");
    }

    if ($forma === "EFECTIVO" && $cajaId !== (int)$anterior["cash_register_id"]) {
        throw new InvalidArgumentException("Debe conservarse la caja original.", 409);
    }

    /*if (!$rapidaEdicion) {
        if ($forma === "CREDITO" && $clienteId === null) {
            throw new InvalidArgumentException("Selecciona un cliente registrado.");
        }

        if ($clienteId !== null) {
            $registroCliente = $this->filaCosteo(
                "SELECT id, nombre, apellido FROM clientes
                 WHERE corp_id=? AND id=? AND tipo=1 AND eliminado=0
                 LIMIT 1 FOR UPDATE",
                [$corpId, $clienteId]
            );

            if (!$registroCliente) {
                throw new InvalidArgumentException("El cliente seleccionado no está disponible.");
            }

            $cliente = trim($registroCliente["nombre"]." ".($registroCliente["apellido"] ?? ""));

            if ($cliente === "" || strlen($cliente) > 100) {
                throw new InvalidArgumentException("El nombre del cliente no es válido.");
            }

        } elseif ($forma !== "CREDITO" && ($cliente === "" || $cliente === "Público general")) {
            $cliente = "Público general";
        } elseif (empty($anterior["cliente_id"]) && $cliente === $anterior["client_name"]) {
            $cliente = $anterior["client_name"];
        } else {
            throw new InvalidArgumentException("Selecciona un cliente registrado del catálogo.");
        }
    }

    $venta["cliente_id"] = $clienteId;
    $venta["cliente"] = $cliente;*/

    if (!$rapidaEdicion && !$requiereCliente &&
        $clienteId === null && $cliente === "Público general") {
        $cliente = "";
    }

    $venta["cliente_id"] = $clienteId;
    $venta["cliente"] = $cliente;
}

$etapa = "calcular_venta";

$ctx = $this->contextoComercialVenta($venta, $rapidaEdicion);

$preparacion = $this->prepararArticulosVenta(
    $venta,
    $ctx
);

$items = $preparacion["items"];
$totalCentavos = $preparacion["totalCentavos"];
$planInventario = null;

// DETERMINAR MODALIDAD DE INVENTARIO

$inventarioOmitido = $esEdicion

    ? (int)$originalEdicion["venta"]["inventario_omitido"]

    : $this->validarInventarioOmitidoVenta(
        $venta,
        true
    );

// PREPARAR INVENTARIO

if (!$esEdicion) {

    if ($inventarioOmitido === 0) {

        $planInventario = $this->prepararInventarioVenta(
            $ctx["corp"],
            $items
        );

    }

} elseif (
    $inventarioOmitido === 0 &&
    (int)$originalEdicion["venta"]["inventario_estado"] === 2
) {

    $planAnterior = json_decode(
        $originalEdicion["venta"]["inventario_plan"],
        true
    );

    $planInventario = $this->prepararInventarioVenta(
        $ctx["corp"],
        $items,
        $planAnterior
    );

}

// APLICAR COMISIÓN DE VENTA

$comision = $this->calcularComisionVenta(
    $venta,
    $totalCentavos,
    $ctx["corp"]
);

$totalCentavos += $comision["recargo_centavos"];

// El destino de venta no cambia el domicilio del cliente.
// DIRECCIÓN DE ENTREGA DE LA VENTA
// DIRECCIÓN DE ENTREGA

if ($ctx["entrega_libre"]) {
    if ($direccion === "") {
        throw new InvalidArgumentException("Escribe el nombre del lugar de entrega.");
    }
} elseif ($ctx["destino_id"] > 0) {
    $prefijo = $ctx["destino_nombre"]." - ";

    $direccionOriginal = $esEdicion &&
        (int)$originalEdicion["venta"]["destino_id"] === $ctx["destino_id"] &&
        $direccion === $originalEdicion["venta"]["client_address"];

    if (!$direccionOriginal) {
        if ($direccion === "") {
            $direccion = $ctx["destino_direccion"];
        } elseif ($direccion !== $ctx["destino_direccion"] &&
                  strpos($direccion, $prefijo) !== 0) {
            $direccion = $prefijo.$direccion;
        }
    }
} else {
    $direccion = "";
}

if (strlen($direccion) > 255) {
    throw new InvalidArgumentException("La dirección de entrega supera la longitud permitida.");
}

            /*$items = [];
            $totalCentavos = 0;

            foreach ($venta['items'] as $index => $item) {
                if (!is_array($item) || (isset($item['origen']) && $item['origen'] !== 'MANUAL')) throw new InvalidArgumentException('Origen de artículo no permitido.');

                $nombre = $this->textoVenta($item, 'nombre', 200);
                $codigo = $this->textoVenta($item, 'codigo', 80);
                $unidad = $this->unidadVenta($item, $codigo);
                $cantidad100 = $this->centavosVenta(isset($item['cantidad']) ? $item['cantidad'] : '');
                $precioCentavos = $this->centavosVenta(isset($item['precio']) ? $item['precio'] : '');

                if ($nombre === '' || $cantidad100 === null || $cantidad100 < 1 || $cantidad100 > 10000000 || $precioCentavos === null || $precioCentavos > 100000000) {
                    throw new InvalidArgumentException('Revisa descripción, cantidad o precio del artículo ' . ($index + 1) . '.');
                }

                $importeCentavos = (int)round(($cantidad100 * $precioCentavos) / 100);
                if ($importeCentavos > 9999999999) throw new InvalidArgumentException('El importe de un artículo supera el máximo permitido.');

                $totalCentavos += $importeCentavos;
                if ($totalCentavos > 9999999999) throw new InvalidArgumentException('El total supera $99,999,999.99.');

                $items[] = [
                    'nombre'=>$nombre,
                    'codigo'=>$codigo,
                    'cantidad'=>number_format($cantidad100 / 100, 2, '.', ''),
                    'unidad'=>$unidad,
                    'precio'=>number_format($precioCentavos / 100, 2, '.', ''),
                    'importe'=>number_format($importeCentavos / 100, 2, '.', '')
                ];
            }

            if ($totalCentavos <= 0) throw new InvalidArgumentException('El total de la venta debe ser mayor que cero.');*/

            $pagadoCentavos = 0;
            $metodoCobro = '';
            $referenciaCobro = '';

            if ($forma === 'EFECTIVO' || $forma === 'TRANSFERENCIA') {
                $pagadoCentavos = $totalCentavos;
                $metodoCobro = $forma;
                $referenciaCobro = $forma === 'TRANSFERENCIA' ? $referencia : '';
            } elseif ($forma === 'PARCIALIDADES') {
                $pagadoCentavos = $this->centavosVenta(isset($venta['abono']) ? $venta['abono'] : '');
                if ($pagadoCentavos === null || $pagadoCentavos <= 0 || $pagadoCentavos >= $totalCentavos) throw new InvalidArgumentException('El abono debe ser mayor que cero y menor que el total.');
                if (!in_array($metodoAbono, ['EFECTIVO','TRANSFERENCIA'], true)) throw new InvalidArgumentException('Método del abono inválido.');
                $metodoCobro = $metodoAbono;
                $referenciaCobro = $metodoAbono === 'TRANSFERENCIA' ? $referenciaAbono : '';
            }

            if ($pagadoCentavos > 0 && $metodoCobro === 'EFECTIVO' && $cajaId <= 0) throw new InvalidArgumentException('Selecciona una caja activa para recibir efectivo.');

            $saldoCentavos = $totalCentavos - $pagadoCentavos;
            $total = number_format($totalCentavos / 100, 2, '.', '');
            $pagado = number_format($pagadoCentavos / 100, 2, '.', '');
            $saldo = number_format($saldoCentavos / 100, 2, '.', '');

            if ($esEdicion) {
                if ($totalCentavos <= 0 || $totalCentavos > 9999999999) {
                    throw new InvalidArgumentException("El importe de la venta no es válido.");
                }

                if ($this->centavosVenta($venta["total_confirmado"] ?? "") !== $totalCentavos) {
                    throw new InvalidArgumentException(
                        "El importe cambió. Confirma nuevamente la venta.", 409
                    );
                }

                $etapa = "actualizar_venta";

                $resultados = $this->actualizarVentaExistente(
                    $originalEdicion,
                    $venta,
                    $ctx,
                    $items,
                    $comision["id"],
                    compact("clienteId", "cliente", "direccion", "telefono",
                            "vendedor", "observaciones", "referencia", "total")
                );

                if ($planInventario !== null) {
                    $this->guardarPlanInventarioVenta(
                        $ctx["corp"],$idVentaAnterior,$planInventario
                    );

                    unset($resultados["version"]);
                }

                if (!$this->conn->commit()) {
                    throw new RuntimeException("No fue posible confirmar la edición.");
                }

                $transaccion = false;
                $resultados["inventario_pendiente"] =
                    !$this->recuperarInventarioVentas($ctx["corp"]);

                return [
                    "status"=>"ok",
                    "answer"=>$resultados["inventario_pendiente"]
                        ? "Venta actualizada; inventario pendiente. No repitas la operación."
                        : "Venta actualizada correctamente.",
                    "results"=>$resultados,
                    "code"=>200
                ];
            }

            if ($this->usuarioOperador <= 0) throw new InvalidArgumentException('Configura el usuario operador en consultas.php.');

            $stmt = $this->ejecutarSqlVenta(
                "SELECT id FROM users
                 WHERE corp_id = ?
                   AND id = ?
                   AND is_active = 1
                 LIMIT 1",
                "si", [$this->corpOrigenId, $this->usuarioOperador]
            );
            $existeUsuario = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$existeUsuario) throw new InvalidArgumentException('El usuario operador configurado no existe en users.');

            
            //$stmt = $this->ejecutarSqlVenta('SELECT id, note_folio FROM sales WHERE request_token = ? LIMIT 1', 's', [$token]);
            
            $stmt = $this->ejecutarSqlVenta(
    "SELECT id, note_folio, created_at FROM sales WHERE corp_id = ? AND request_token = ? LIMIT 1",
    "ss", [$this->corpClientes(),$token]
);
            $anterior = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($anterior) {
                return $this->ventaRegistradaComercial($token,"NOTA",$hash);

/*                if ($modoFecha === "MANUAL") {
    $fechaEsperada = str_replace("T", " ", $fechaSolicitada);

    if (substr((string)$anterior["created_at"], 0, strlen($fechaEsperada)) !== $fechaEsperada) {
        throw new InvalidArgumentException(
            "Esta nota ya fue registrada con una fecha diferente. " .
            "No se modificó la venta existente."
        );
    }
}

                $json = [
                    'status'=>'ok','answer'=>'Esta nota ya estaba registrada; no se duplicó.',
                    'results'=>['id'=>(int)$anterior['id'],'folio'=>$anterior['note_folio'],'duplicada'=>true],
                    'code'=>200
                ];*/
            } else {
                $fecha = date('Y-m-d H:i:s');
                $idCajaVenta = $pagadoCentavos > 0 && $metodoCobro === 'EFECTIVO' ? $cajaId : null;
                //$fechaOperacion = $this->fechaOperacion($venta, $idCajaVenta);
                //$fechaOperacion = $this->fechaOperacion($venta);
                $fechaOperacion = $this->fechaOperacion($venta, null, true);

// Fecha del movimiento de efectivo: corresponde al turno actual.
$fechaCobro = $idCajaVenta !== null ? $fecha : $fechaOperacion;
                $folioInicial = $folioManual !== '' ? $folioManual : null;
                $ticketInicial = null;

                if (!$this->conn->begin_transaction()) throw new RuntimeException('No fue posible iniciar la transacción.');
                $transaccion = true;

                if ($idCajaVenta !== null) {
                    $stmt = $this->ejecutarSqlVenta(
    "SELECT id FROM cash_registers
     WHERE corp_id = ?
       AND id = ?
       AND kind = 'CASH'
       AND is_active = 1
     FOR UPDATE",
    "si",
    [$this->corpClientes(), $idCajaVenta]
);
                    $cajaValida = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    
                    if (!$cajaValida) throw new InvalidArgumentException('La caja seleccionada ya no está activa.');
                    
                   $stmt = $this->ejecutarSqlVenta(
    "SELECT id FROM cash_shifts
     WHERE corp_id = ?
       AND cash_register_id = ?
       AND status = 'ABIERTO'
     LIMIT 1",
    "si",
    [$this->corpClientes(), $idCajaVenta]
);
$turnoAbierto = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$turnoAbierto) throw new InvalidArgumentException("Debes abrir un turno de caja antes de recibir efectivo.");
                }

                $etapa = "resolver_cliente";

$datosCliente = $this->resolverClienteVentaNota(
    $corpId,
    $clienteId,
    $cliente
);

$clienteId = $datosCliente['id'];
$cliente = $datosCliente['nombre'];
$clienteNuevo = $datosCliente['nuevo'];
$clienteConvertido = $datosCliente['convertido'];

if ($saldoCentavos > 0 && $clienteId === null) {
    throw new InvalidArgumentException(
        'No se puede registrar una cuenta por cobrar sin cliente.'
    );
}

                $etapa = "insertar_venta";
                

$stmt = $this->ejecutarSqlVenta(
    "INSERT INTO sales (
        user_id, corp_id, client_name, cliente_id,
        client_address, client_phone, payment_method,
        bank_reference, cash_register_id, pending_amount,
        total_amount, ticket_barcode, notes, created_at,
        updated_at, sale_kind, note_folio, seller_name,
        initial_paid, request_token,
        tipo_pago, metodo_pago,
        inventario_omitido,
        inventario_estado,
        inventario_plan
    ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,NULL)",
    "ississssisssssssssssssi",
    [
        $this->usuarioOperador,
        $corpId,
        $cliente,
        $clienteId,
        $direccion,
        $telefono,
        $forma,
        $referenciaCobro,
        $idCajaVenta,
        $saldo,
        $total,
        $ticketInicial,
        $observaciones,
        $fechaOperacion,
        $fecha,
        'NOTA',
        $folioInicial,
        $vendedor,
        $pagado,
        $token,
        $tipoPago,
        $metodoPago,
        $inventarioOmitido
    ]
);


                $stmt->close();

                $idVenta = (int)$this->conn->insert_id;
                $this->guardarContextoVenta(
    $idVenta,
    $ctx,
    $hash,
    $comision["id"]
);
                $folio = $folioInicial !== null ? $folioInicial : 'N-' . str_pad((string)$idVenta, 8, '0', STR_PAD_LEFT);

                $stmt = $this->ejecutarSqlVenta(
    "UPDATE sales
     SET note_folio = ?,
         ticket_barcode = ?
     WHERE corp_id = ?
       AND id = ?",
    "sssi",
    [
        $folio,
        $folio,
        $this->corpClientes(),
        $idVenta
    ]
);

                $stmt->close();


$stmtFecha = $this->ejecutarSqlVenta(
    "SELECT created_at FROM sales
     WHERE corp_id = ?
       AND id = ?
     LIMIT 1",
    "si",
    [$this->corpClientes(), $idVenta]
);

$filaFecha = $stmtFecha->get_result()->fetch_assoc();
$stmtFecha->close();

$fechaGuardada = isset($filaFecha["created_at"])
    ? (string)$filaFecha["created_at"]
    : "";

if ($modoFecha === "MANUAL") {
    $fechaEsperada = substr($fechaOperacion, 0, 16);

    if (substr($fechaGuardada, 0, 16) !== $fechaEsperada) {
        throw new RuntimeException(
            "La fecha almacenada no coincide con la fecha de operación."
        );
    }
}


                $etapa = "insertar_articulos";
                $this->insertarArticulosVenta($idVenta,$items);

                $etapa = "guardar_plan_inventario";

if ($planInventario !== null) {

    $this->guardarPlanInventarioVenta(
        $ctx["corp"],
        $idVenta,
        $planInventario
    );

}

                /*
$stmtItem = $this->conn->prepare(
    "INSERT INTO sale_items
    (sale_id,product_id,quantity,price,total,item_origin,manual_name,manual_code,unit_code)
    VALUES (?,NULL,?,?,?,'MANUAL',?,?,?)"
);

if (!$stmtItem) throw new RuntimeException($this->conn->error);

$cantidad = $precio = $importe = '0.00';
$nombreArticulo = $codigoArticulo = $unidadArticulo = '';

if (!$stmtItem->bind_param(
    'issssss',
    $idVenta, $cantidad, $precio, $importe,
    $nombreArticulo, $codigoArticulo, $unidadArticulo
)) {
    throw new RuntimeException($stmtItem->error);
}

foreach ($items as $item) {
    $cantidad = $item['cantidad'];
    $precio = $item['precio'];
    $importe = $item['importe'];
    $nombreArticulo = $item['nombre'];
    $codigoArticulo = $item['codigo'];
    $unidadArticulo = $item['unidad'];

    if (!$stmtItem->execute()) {
        $error = new RuntimeException($stmtItem->error);
        $stmtItem->close();
        throw $error;
    }
}

$stmtItem->close();*/


                /*if ($saldoCentavos > 0) {
                    $stmt = $this->ejecutarSqlVenta(
                        "INSERT INTO receivables (sale_id,client_id,client_name,user_id,total_amount,paid_amount,pending_amount,status,due_date,created_at,updated_at) VALUES (?,NULL,?,?,?,?,?,'PENDIENTE',NULL,?,?)",
                        'isisssss', [$idVenta,$cliente,$this->usuarioOperador,$total,$pagado,$saldo,$fecha,$fecha]
                    );
                    $stmt->close();
                }


$stmt = $this->ejecutarSqlVenta(
    "UPDATE receivables SET document_reference=? WHERE sale_id=?",
    "si",[$folio,$idVenta]
);
$stmt->close();*/


$etapa = "registrar_cuenta_cobrar";

if ($saldoCentavos > 0) {
    $descripcionCuenta = "Venta con nota " . $folio;

    

$stmt = $this->ejecutarSqlVenta(
    "INSERT INTO receivables (
        corp_id,
        sale_id, client_id, client_name, user_id,
        total_amount, paid_amount, status, due_date,
        created_at, updated_at, description,
        document_reference, request_token
    ) VALUES (?,?,?,?,?,?,?,'PENDIENTE',NULL,?,?,?,?,?)",
    "siisisssssss",
    [
        $this->corpClientes(),
        $idVenta,
        $clienteId,
        $cliente,
        $this->usuarioOperador,
        $total,
        $pagado,
        $fechaOperacion,
        $fecha,
        $descripcionCuenta,
        $folio,
        $token
    ]
);

$stmt->close();
}

$etapa = "registrar_cobro";
                if ($pagadoCentavos > 0) {
                    $origen = $metodoCobro === 'EFECTIVO' ? 'CAJA' : 'BANCO';
                    $referenciaMovimiento = $referenciaCobro !== '' ? $referenciaCobro : $folio;
                    $notaMovimiento = 'Cobro inicial de venta';

                    $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO account_moves (
        corp_id,
        `date`,`type`,`origin`,cash_register_id,
        user_reference_name,reference,amount,user_id,
        link_type,link_id,ticket_number,status,
        note,notes,created_at,updated_at
    ) VALUES (?,?,'VENTA',?,?,?,?,?,?,'VENTA',?,?,
              'PAGADO',?,?,?,?)",
    "sssisssiisssss",
    [
        $this->corpClientes(),
        $fechaCobro,
        $origen,
        $idCajaVenta,
        $vendedor,
        $referenciaMovimiento,
        $pagado,
        $this->usuarioOperador,
        $idVenta,
        $folio,
        $notaMovimiento,
        $observaciones,
        $fecha,
        $fecha
    ]
);

                    $stmt->close();

                    if ($metodoCobro === 'EFECTIVO') {
                        $descripcion = 'Cobro de venta ' . $folio;

                        $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO cash_flows (
        corp_id,
        cash_register_id,user_id,amount,
        `type`,description,reference,created_at
    ) VALUES (?,?,?,?,'IN',?,?,?)",
    "siissss",
    [
        $this->corpClientes(),
        $idCajaVenta,
        $this->usuarioOperador,
        $pagado,
        $descripcion,
        $folio,
        $fecha
    ]
);

                        $stmt->close();

                        $stmt = $this->ejecutarSqlVenta(
    "UPDATE cash_registers
     SET current_balance = current_balance + ?,
         updated_at = ?
     WHERE corp_id = ?
       AND id = ?
       AND kind = 'CASH'
       AND is_active = 1",
    "sssi",
    [
        $pagado,
        $fecha,
        $this->corpClientes(),
        $idCajaVenta
    ]
);
                        if ($stmt->affected_rows !== 1) throw new RuntimeException('No se pudo actualizar la caja.');
                        $stmt->close();
                    }
                }

                $etapa = "confirmar_transaccion";
                if (!$this->conn->commit()) throw new RuntimeException('No fue posible confirmar la transacción.');

                $transaccion = false;
                $pendienteInventario = !$this->recuperarInventarioVentas($ctx["corp"]);

                $json = [
                    'status'=>'ok',
                    'answer'=>$pendienteInventario ? 'Venta registrada; inventario pendiente. No repitas la operación.' : 'Venta registrada correctamente.',
                    'results'=>[
                        'id' => $idVenta,
                        'folio' => $folio,
                        'total' => $total,
                        'recibido' => $pagado,
                        'saldo' => $saldo,
                        'forma_pago' => $forma,
                        'cliente_id' => $clienteId,
                        'cliente' => $cliente,
                        'cliente_nuevo' => $clienteNuevo,
                        'cliente_convertido' => $clienteConvertido,
                        'inventario_pendiente' => $pendienteInventario,
                        'duplicada' => false
                    ],
                    'code'=>200
                ];
            }
        } catch (DomainException $e) {
    if ($transaccion) $this->conn->rollback();

    $json["status"] = "warning";
    $json["answer"] = $e->getMessage();
    $json["code"] = 403;

} catch (InvalidArgumentException $e) {
    if ($transaccion) $this->conn->rollback();

    $codigo = in_array($e->getCode(), [404, 409], true)
        ? $e->getCode() : 400;

    $json["status"] = "warning";
    $json["answer"] = $e->getMessage();
    $json["code"] = $codigo;
    $json["recalcular"] = $codigo === 409 &&
        ($idVentaAnterior === null || $etapa === "calcular_venta");
                } catch (Throwable $e) {
            if ($transaccion) $this->conn->rollback();

            error_log("Guardar venta: ".$etapa." - ".$e->getMessage());

            $json["status"] = "error";
            $json["answer"] = $idVentaAnterior !== null
                ? "No fue posible actualizar la venta."
                : "No fue posible confirmar el registro de la venta.";
            $json["code"] = 500;

            if ((int)$e->getCode() === 1062 && $token !== "" && isset($hash)) {
                try {
                    $registrada = $this->ventaRegistradaComercial($token, "NOTA", $hash);
                    if ($registrada !== null) $json = $registrada;
                } catch (Throwable $otroError) {
                    error_log($otroError->getMessage());
                }
            }
        } finally {
            $this->valeLiberar($bloqueoAlmacen);
        }
    }

    return $json;
}

private function prepararPagoDocumentoVenta(array $venta): array {

    $modalidad = strtoupper(
        trim((string)($venta["payment_method"] ?? ""))
    );

    $tipoPago = strtoupper(
        trim((string)($venta["tipo_pago"] ?? ""))
    );

    $metodoPago = strtoupper(
        trim((string)($venta["metodo_pago"] ?? ""))
    );

    // DETERMINAR LA CONDICIÓN DE PAGO

    $credito = in_array(
        $modalidad,
        ["CREDITO", "PARCIALIDADES"],
        true
    );

    $contado = in_array(
        $modalidad,
        ["EFECTIVO", "TRANSFERENCIA"],
        true
    );

    $condicion = $credito
        ? "A crédito"
        : ($contado ? "De contado" : "No registrada");

    // COMPATIBILIDAD CON VENTAS ANTERIORES

    if (!in_array($tipoPago, ["PUE", "PPD"], true)) {

        $tipoPago = $credito
            ? "PPD"
            : ($contado ? "PUE" : "No registrado");

    }

    if ($metodoPago === "" && $contado) {

        $metodoPago = $modalidad;

    }

    // DESCRIPCIÓN DE LA FORMA DE PAGO

    $formas = self::FORMAS_PAGO_VENTA;

   $formaPago = $formas[$metodoPago]
    ?? (
        $modalidad === "CREDITO"
            ? "Por definir"
            : "No registrada"
    );

    if (isset($formas[$metodoPago])) {

        if ($modalidad === "CREDITO") {

            $formaPago .= " (prevista)";

        } elseif ($modalidad === "PARCIALIDADES") {

            $formaPago .= " (abono inicial)";

        }

    }

    // INFORMACIÓN PARA LOS DOCUMENTOS DE VENTA

    $venta["pago_condicion"] = $condicion;
    $venta["pago_forma"] = $formaPago;
    $venta["pago_tipo"] = $tipoPago;

    return $venta;

}

private function getDatosNotaVentaPdf($idVenta)
{
    $json = array();

    //$stmt = $this->conn->prepare("SELECT id, note_folio, client_name, client_address, client_phone, seller_name, payment_method, bank_reference, total_amount, initial_paid, pending_amount, notes, created_at FROM sales WHERE id = ? AND sale_kind = 'NOTA' LIMIT 1");
    
    
$corp = $this->corpClientes();

$stmt = $this->conn->prepare(
    "SELECT
        s.id,
        s.note_folio,
        s.qr_token,
        s.client_name,
        s.client_address,
        s.client_phone,
        s.seller_name,
        s.payment_method,
        s.tipo_pago,
        s.metodo_pago,
        s.bank_reference,
        s.total_amount,
        s.initial_paid,
        s.pending_amount,
        s.notes,
        s.created_at,
        r.id AS cuenta_id,
        r.total_amount AS cuenta_total,
        r.paid_amount AS cuenta_pagado,
        r.pending_amount AS cuenta_saldo,
        r.status AS cuenta_estado
     FROM sales s
     LEFT JOIN receivables r
    ON r.sale_id = s.id
    AND r.corp_id = s.corp_id
     WHERE s.id = ?
       AND s.corp_id = ?
       AND s.sale_kind = 'NOTA'
       AND s.cancelado = 0
       AND s.eliminado = 0
     LIMIT 1"
);


    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("is", $idVenta, $corp);

    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }

    $result = $stmt->get_result();
    $venta = $result->fetch_assoc();
    $stmt->close();

    if (!$venta) {
        return null;
    }


$total = $this->centavosVenta($venta["total_amount"]);
$saldo = $this->centavosVenta($venta["pending_amount"]);
$inicial = $this->centavosVenta($venta["initial_paid"]);
$tieneCuenta = $venta["cuenta_id"] !== null;

$cuentaLiquidada = $tieneCuenta && $venta["cuenta_estado"] === "PAGADO"
    && $this->centavosVenta($venta["cuenta_total"]) === $total
    && $this->centavosVenta($venta["cuenta_pagado"]) === $total
    && $this->centavosVenta($venta["cuenta_saldo"]) === 0;

$venta["pagada"] = $total !== null && $total > 0 && $saldo === 0
    && ($tieneCuenta ? $cuentaLiquidada : $inicial === $total);

$venta["pagado_total"] = ($total !== null && $saldo !== null && $saldo >= 0 && $saldo <= $total)
    ? number_format(($total - $saldo) / 100, 2, ".", "") : $venta["initial_paid"];


    //$stmtItems = $this->conn->prepare("SELECT quantity, price, total, manual_name, manual_code FROM sale_items WHERE sale_id = ? ORDER BY id ASC");
    
$stmtItems = $this->conn->prepare(
    "SELECT
        si.quantity,
        si.price,
        si.total,
        si.manual_name,
        si.manual_code,

        COALESCE(
            NULLIF(TRIM(si.unit_code), ''),
            NULLIF(TRIM(p.unit), ''),
            NULLIF(TRIM(pc.unit), ''),
            '-'
        ) AS unidad

     FROM sale_items si

     INNER JOIN sales s
    ON s.id = si.sale_id
    AND s.corp_id = si.corp_id
    AND s.corp_id = ?

     LEFT JOIN products p
        ON p.id = si.product_id
        AND p.corp_id = s.corp_id

     LEFT JOIN (
         SELECT
            corp_id,
            code,
            MAX(NULLIF(TRIM(unit), '')) AS unit
         FROM products
         WHERE corp_id = ?
           AND code IS NOT NULL
           AND code <> ''
         GROUP BY corp_id, code
         HAVING COUNT(*) = 1
     ) pc
        ON pc.code = si.manual_code
        AND pc.corp_id = s.corp_id

     WHERE si.sale_id = ?

     ORDER BY si.id ASC"
);

    
    if (!$stmtItems) {
        return null;
    }

    $stmtItems->bind_param("ssi", $corp, $corp, $idVenta);

    if (!$stmtItems->execute()) {
        $stmtItems->close();
        return null;
    }

    $resultItems = $stmtItems->get_result();
    $venta["items"] = array();

    while ($item = $resultItems->fetch_assoc()) {
        $venta["items"][] = $item;
    }

    $stmtItems->close();

    // OBTENER ENLACE DE CONSULTA DE LA VENTA

    $venta["qr_url"] = $this->obtenerUrlQRVenta(
        $venta,
        $corp
    );

    unset($venta["qr_token"]);

    return $this->prepararPagoDocumentoVenta($venta);
}

private function preferenciasImpresionNota(): array {

    $configuracion = $this->filaCosteo(
        "SELECT copias_nota,
                color_nota_cliente,
                color_nota_empresa
         FROM corporativos
         WHERE corp_id = ?
           AND id = 1
           AND activo = 1
           AND eliminado = 0
         LIMIT 1",
        [$this->corpClientes()]
    );

    if (!$configuracion) {
        throw new InvalidArgumentException(
            "No se encontró la configuración de impresión."
        );
    }

    return $configuracion;
}

public function generarPdfNotaVenta($idVenta, array $opciones = []) {
    if (!$this->conn) {
        return [
            "status" => "error",
            "answer" => "No hay conexión con MySQL.",
            "code" => 500
        ];
    }

    try {
        $vistaPrevia = ($opciones["vista_previa"] ?? "") === "1";

        $previsualizarVenta =
    ($opciones["previsualizar_venta"] ?? "") === "1";

if (($opciones["solo_configuracion"] ?? "") === "1") {

    return [
        "status" => "ok",
        "answer" => "Preferencias consultadas.",
        "results" => $this->preferenciasImpresionNota(),
        "code" => 200
    ];
}

        // CONFIGURACIÓN DE IMPRESIÓN

        if ($vistaPrevia) {
            $this->exigirAdminClientes();

            $configuracion = $opciones;

            // DOCUMENTO DE EJEMPLO SIN REGISTRAR UNA VENTA

            $venta = [
                "id" => 0,
                "note_folio" => "EJEMPLO",
                "qr_url" => self::URL_CONSULTA_QR . "?demo=1",
                "client_name" => "Cliente de ejemplo",
                "client_address" => "Recoger en patio",
                "client_phone" => "",
                "seller_name" => "Mostrador",
                "payment_method" => "EFECTIVO",
                "tipo_pago" => "PUE",
                "metodo_pago" => "EFECTIVO",
                "bank_reference" => "",
                "total_amount" => "1250.00",
                "initial_paid" => "1250.00",
                "pagado_total" => "1250.00",
                "pending_amount" => "0.00",
                "pagada" => true,
                "notes" => "VISTA PREVIA. SIN VALOR COMERCIAL.",
                "created_at" => date("Y-m-d H:i:s"),
                "items" => [
                    [
                        "manual_code" => "EJ-001",
                        "manual_name" => "Material de ejemplo",
                        "unidad" => "PZA",
                        "quantity" => "2.00",
                        "price" => "625.00",
                        "total" => "1250.00"
                    ]
                ]
            ];

        } else {

    $ids = [$idVenta];

    if (isset($opciones["ids"])) {

        if (
            !is_string($opciones["ids"]) ||
            strlen($opciones["ids"]) > 200
        ) {
            throw new InvalidArgumentException(
                "La selección de notas no es válida."
            );
        }

        $ids = json_decode($opciones["ids"], true);
    }

    if (
        !is_array($ids) ||
        !$ids ||
        count($ids) > 4
    ) {
        throw new InvalidArgumentException(
            "Selecciona entre una y cuatro notas."
        );
    }

    foreach ($ids as $id) {

        if (!is_int($id) || $id <= 0) {
            throw new InvalidArgumentException(
                "ID de venta inválido."
            );
        }
    }

    if (count(array_unique($ids)) !== count($ids)) {
        throw new InvalidArgumentException(
            "La selección contiene notas duplicadas."
        );
    }

    $ventas = [];

    foreach ($ids as $id) {

        $datosVenta = $this->getDatosNotaVentaPdf($id);

        if (!$datosVenta) {

            return [
                "status" => "warning",
                "answer" => "Una de las notas seleccionadas ya no está disponible.",
                "code" => 404
            ];
        }

        $ventas[] = $datosVenta;
    }

    $venta = $ventas[0];

    // PREFERENCIAS PREDETERMINADAS DE LA EMPRESA

    $configuracion = $this->preferenciasImpresionNota();

    // PREFERENCIAS EXCLUSIVAS DE ESTA IMPRESIÓN

        // PERMITIR ÚNICAMENTE CAMBIAR LA CANTIDAD DE COPIAS

    if (array_key_exists("copias_nota", $opciones)) {
        $configuracion["copias_nota"] = $opciones["copias_nota"];
    }
}

if ($vistaPrevia) {

    $venta = $this->prepararPagoDocumentoVenta(
        $venta
    );

    $ventas = [$venta];

}

        $copias = $configuracion["copias_nota"] ?? null;
        $colorCliente = $configuracion["color_nota_cliente"] ?? null;
        $colorEmpresa = $configuracion["color_nota_empresa"] ?? null;

        if (!in_array($copias, [1, 2, "1", "2"], true)) {
            throw new InvalidArgumentException("Cantidad de copias no válida.");
        }

        if (
            !in_array($colorCliente, self::COLORES_NOTA, true) ||
            !in_array($colorEmpresa, self::COLORES_NOTA, true)
        ) {
            throw new InvalidArgumentException(
                "Configuración de color no válida."
            );
        }

        $pdf = new notaVenta();

        $enMemoria = $vistaPrevia || $previsualizarVenta;

$archivo = $pdf->generarLoteImpresion(
    $ventas,
    (int)$copias,
    $colorCliente,
    $colorEmpresa,
    $enMemoria
);

                if ($enMemoria) {

            return [
                "status" => "ok",
                "answer" => "Vista previa generada.",
                "results" => [
                    "pdf" => $archivo,
                    "copias" => (int)$copias,
                    "nombre" => count($ventas) > 1
                        ? "notas-de-venta.pdf"
                        : "nota-" . (int)$venta["id"] . ".pdf"
                ],
                "code" => 200
            ];
        }

        return [
            "status" => "ok",
            "answer" => "Nota de venta generada correctamente.",
            "results" => [
                "id" => (int)$venta["id"],
                "folio" => $venta["note_folio"],
                "archivo" => $archivo["ruta_web"],
                "nombre" => $archivo["nombre"],
                "paginas" => $archivo["paginas"],
                "copias" => (int)$copias
            ],
            "code" => 200
        ];

    } catch (DomainException $e) {
        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 403
        ];

    } catch (InvalidArgumentException $e) {
        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 400
        ];

    } catch (Throwable $e) {
        error_log("Generar nota de venta: " . $e->getMessage());

        $json = [
            "status" => "error",
            "answer" => "No fue posible generar la nota de venta.",
            "code" => 500
        ];

        if (defined("DEBUG_NOTA_PDF") && DEBUG_NOTA_PDF) {
            $json["debug"] = [
                "mensaje" => $e->getMessage(),
                "archivo" => basename($e->getFile()),
                "linea" => $e->getLine()
            ];
        }

        return $json;
    }
}

public function guardarVentaRapida($data) {
    if (array_key_exists("id_venta_anterior", $data)) {
        return $this->guardarVentaNota($data, true);
    }
    $json = [];
    $transaccion = false;
    $token = '';
    $bloqueoAlmacen = null;

    try {
        $venta = isset($data["venta"]) && is_string($data["venta"]) ? json_decode($data["venta"], true) : null;
        if (!is_array($venta)) throw new InvalidArgumentException("Datos de venta inválidos.");
        $bloqueoAlmacen = $this->bloquearAlmacen(true);

        if (array_key_exists("version", $venta)) {
            throw new InvalidArgumentException("No se recibió el identificador de la venta original.");
        }


$modoFecha = isset($venta["modo_fecha"])
    ? (string)$venta["modo_fecha"]
    : "";

$fechaSolicitada = isset($venta["fecha_operacion"])
    ? trim((string)$venta["fecha_operacion"])
    : "";

if (!in_array($modoFecha, ["AUTOMATICA", "MANUAL"], true)) {
    throw new InvalidArgumentException(
        "Actualiza la página. Se detectó una versión anterior del formulario."
    );
}

if ($modoFecha === "MANUAL" && $fechaSolicitada === "") {
    throw new InvalidArgumentException(
        "No se recibió la fecha seleccionada por el administrador."
    );
}

if ($modoFecha === "AUTOMATICA" && $fechaSolicitada !== "") {
    throw new InvalidArgumentException(
        "La modalidad de fecha no coincide con la fecha enviada."
    );
}


        $token = $this->textoVenta($venta, "solicitud_id", 32);
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) throw new InvalidArgumentException("Identificador de solicitud inválido.");


        $hash = hash("sha256", $data["venta"]);
$registrada = $this->ventaRegistradaComercial($token, "RAPIDA", $hash);

if ($registrada !== null) return $registrada;

if (!$this->recuperarInventarioVentas($this->corpClientes())) {
    return [
        "status"=>"warning",
        "answer"=>"Hay movimientos de ventas pendientes de recuperar.",
        "code"=>503
    ];
}

        $forma = $this->textoVenta($venta, "forma_pago", 30);
        $referencia = $this->textoVenta($venta, "referencia", 80);
        $observaciones = $this->textoVenta($venta, "observaciones", 500);
        $cajaId = isset($venta["caja_id"]) && ctype_digit((string)$venta["caja_id"]) ? (int)$venta["caja_id"] : 0;

        if (!in_array($forma, ["EFECTIVO", "TRANSFERENCIA"], true)) throw new InvalidArgumentException("Solo se admite efectivo o transferencia.");
        
        // VALIDAR DATOS DE PAGO DE LA VENTA RÁPIDA

$datosPago = $this->obtenerDatosPagoVenta(
    $venta,
    $forma
);

$tipoPago = $datosPago["tipo_pago"];
$metodoPago = $datosPago["metodo_pago"];
        
        if ($forma === "EFECTIVO" && $cajaId <= 0) throw new InvalidArgumentException("Selecciona una caja para recibir efectivo.");
        if ($forma !== "TRANSFERENCIA") $referencia = "";
        if (!isset($venta["items"]) || !is_array($venta["items"]) || count($venta["items"]) < 1 || count($venta["items"]) > 100) throw new InvalidArgumentException("Agrega entre 1 y 100 artículos.");


        /*$ctx = $this->contextoComercialVenta($venta,true);

$preparacion = $this->prepararArticulosVenta($venta,$ctx);
$items = $preparacion["items"];
$totalCentavos = $preparacion["totalCentavos"];*/

$ctx = $this->contextoComercialVenta($venta, true);

$preparacion = $this->prepararArticulosVenta(
    $venta,
    $ctx
);

$items = $preparacion["items"];

$totalCentavos = $preparacion["totalCentavos"];

// DETERMINAR MODALIDAD DE INVENTARIO

$inventarioOmitido =
    $this->validarInventarioOmitidoVenta(
        $venta
    );

$planInventario = null;

if ($inventarioOmitido === 0) {

    $planInventario = $this->prepararInventarioVenta(
        $ctx["corp"],
        $items
    );

}

// APLICAR COMISIÓN DE VENTA

$comision = $this->calcularComisionVenta(
    $venta,
    $totalCentavos,
    $ctx["corp"]
);

$totalCentavos += $comision["recargo_centavos"];
        /*$items = [];
        $totalCentavos = 0;

        foreach ($venta["items"] as $i => $item) {
            if (!is_array($item) || ($item["origen"] ?? "") !== "MANUAL") throw new InvalidArgumentException("Origen de artículo no válido.");

            $nombre = $this->textoVenta($item, "nombre", 200);
            $codigo = $this->textoVenta($item, "codigo", 80);
            $unidad = $this->unidadVenta($item, $codigo);
            $cantidad100 = $this->centavosVenta($item["cantidad"] ?? "");
            $precioCentavos = $this->centavosVenta($item["precio"] ?? "");

            if ($nombre === "" || $cantidad100 === null || $cantidad100 < 1 || $cantidad100 > 10000000 || $precioCentavos === null || $precioCentavos > 100000000) {
                throw new InvalidArgumentException("Revisa el artículo " . ($i + 1) . ".");
            }

            $importeCentavos = intdiv($cantidad100 * $precioCentavos + 50, 100);
            $totalCentavos += $importeCentavos;

            if ($totalCentavos > 9999999999) throw new InvalidArgumentException("El total supera el máximo permitido.");

            $items[] = [
                "nombre" => $nombre,
                "codigo" => $codigo,
                "cantidad" => number_format($cantidad100 / 100, 2, ".", ""),
                "unidad" => $unidad,
                "precio" => number_format($precioCentavos / 100, 2, ".", ""),
                "importe" => number_format($importeCentavos / 100, 2, ".", "")
            ];
        }

        if ($totalCentavos <= 0) throw new InvalidArgumentException("El total debe ser mayor que cero.");*/

        $total = number_format($totalCentavos / 100, 2, ".", "");
        $usuario = (int)$this->usuarioOperador;
        if ($usuario <= 0) throw new InvalidArgumentException("Configura el operador.");

        $stmt = $this->ejecutarSqlVenta(
            "SELECT id, sale_kind, ticket_barcode, total_amount, payment_method, created_at FROM sales WHERE corp_id = ? AND request_token = ? LIMIT 1",
            "ss", [$this->corpClientes(),$token]
        );
        $anterior = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($anterior) {
            return $this->ventaRegistradaComercial($token,"RAPIDA",$hash);

/*
if ($modoFecha === "MANUAL") {
    $fechaEsperada = str_replace("T", " ", $fechaSolicitada);

    if (substr((string)$anterior["created_at"], 0, strlen($fechaEsperada)) !== $fechaEsperada) {
        throw new InvalidArgumentException(
            "Esta solicitud ya tiene una venta registrada con otra fecha. " .
            "No se modificó el registro existente."
        );
    }
}

            if ($anterior["sale_kind"] !== "RAPIDA" || $anterior["payment_method"] !== $forma || $this->centavosVenta($anterior["total_amount"]) !== $totalCentavos) {
                throw new InvalidArgumentException("Este identificador ya se utilizó para otra operación.");
            }

            $json["status"] = "ok";
            $json["answer"] = "Esta venta ya estaba registrada; no se duplicó.";
            $json["results"] = [
                "id" => (int)$anterior["id"],
                "referencia" => $anterior["ticket_barcode"],
                "total" => $anterior["total_amount"],
                "forma_pago" => $forma,
                "duplicada" => true
            ];
            $json["code"] = 200;*/
        } else {
            $stmt = $this->ejecutarSqlVenta(
                "SELECT id FROM users
                 WHERE corp_id = ?
                   AND id = ?
                   AND is_active = 1
                 LIMIT 1",
                "si", [$this->corpOrigenId, $usuario]
            );
            $existeUsuario = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$existeUsuario) throw new InvalidArgumentException("El operador configurado no existe.");

            if (!$this->conn->begin_transaction()) throw new RuntimeException("No se pudo iniciar la transacción.");
            $transaccion = true;

            $fecha = date("Y-m-d H:i:s");
            $idCajaVenta = $forma === "EFECTIVO" ? $cajaId : null;
            //$fechaOperacion = $this->fechaOperacion($venta, $idCajaVenta);
            $fechaOperacion = $this->fechaOperacion($venta);
            $fechaCobro = $idCajaVenta !== null ? $fecha : $fechaOperacion;

            if ($idCajaVenta !== null) {
                $stmt = $this->ejecutarSqlVenta(
    "SELECT id FROM cash_registers
     WHERE corp_id = ?
       AND id = ?
       AND kind = 'CASH'
       AND is_active = 1
     FOR UPDATE",
    "si",
    [$this->corpClientes(), $idCajaVenta]
);
                $caja = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$caja) throw new InvalidArgumentException("La caja no existe o está inactiva.");

                $stmt = $this->ejecutarSqlVenta(
    "SELECT id FROM cash_shifts
     WHERE corp_id = ?
       AND cash_register_id = ?
       AND status = 'ABIERTO'
     LIMIT 1 FOR UPDATE",
    "si",
    [$this->corpClientes(), $idCajaVenta]
);
                $turno = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$turno) throw new InvalidArgumentException("Abre un turno de caja antes de cobrar en efectivo.");
            }

$stmt = $this->ejecutarSqlVenta(
    "INSERT INTO sales (
        user_id, corp_id, client_name, client_address,
        client_phone, payment_method, bank_reference,
        cash_register_id, pending_amount, total_amount,
        ticket_barcode, notes, created_at, updated_at,
        sale_kind, note_folio, seller_name, initial_paid,
        request_token, tipo_pago, metodo_pago,
        inventario_omitido,
        inventario_estado,
        inventario_plan
    ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,NULL)",
    "issssssisssssssssssssi",
    [
        $usuario,
        $this->corpClientes(),
        "Mostrador",
        "",
        "",
        $forma,
        $referencia,
        $idCajaVenta,
        "0.00",
        $total,
        null,
        $observaciones,
        $fechaOperacion,
        $fecha,
        "RAPIDA",
        null,
        "Mostrador",
        $total,
        $token,
        $tipoPago,
        $metodoPago,
        $inventarioOmitido
    ]
);

            $stmt->close();

            $idVenta = (int)$this->conn->insert_id;
            $this->guardarContextoVenta(
    $idVenta,
    $ctx,
    $hash,
    $comision["id"]
);
            $numero = "VR-" . str_pad((string)$idVenta, 8, "0", STR_PAD_LEFT);

            $stmt = $this->ejecutarSqlVenta(
    "UPDATE sales
     SET ticket_barcode = ?
     WHERE corp_id = ?
       AND id = ?",
    "ssi",
    [
        $numero,
        $this->corpClientes(),
        $idVenta
    ]
);

$stmt->close();

if ($modoFecha === "MANUAL") {
    $stmtFecha = $this->ejecutarSqlVenta(
    "SELECT created_at FROM sales
     WHERE corp_id = ?
       AND id = ?
     LIMIT 1",
    "si",
    [$this->corpClientes(), $idVenta]
);

    $filaFecha = $stmtFecha->get_result()->fetch_assoc();
    $stmtFecha->close();

    $fechaGuardada = (string)($filaFecha["created_at"] ?? "");
    $fechaEsperada = str_replace("T", " ", $fechaSolicitada);

    if (substr($fechaGuardada, 0, 16) !== $fechaEsperada) {
        throw new RuntimeException(
            "La fecha almacenada no coincide con la fecha seleccionada."
        );
    }
}


            
/*$stmtItem = $this->conn->prepare(
    "INSERT INTO sale_items
    (sale_id,product_id,quantity,price,total,item_origin,manual_name,manual_code,unit_code)
    VALUES (?,NULL,?,?,?,'MANUAL',?,?,?)"
);

if (!$stmtItem) {
    throw new RuntimeException($this->conn->error);
}

$cantidad = $precio = $importe = "0.00";
$nombreArticulo = $codigoArticulo = $unidadArticulo = "";

if (!$stmtItem->bind_param(
    "issssss",
    $idVenta, $cantidad, $precio, $importe,
    $nombreArticulo, $codigoArticulo, $unidadArticulo
)) {
    throw new RuntimeException($stmtItem->error);
}

foreach ($items as $item) {
    $cantidad = $item["cantidad"];
    $precio = $item["precio"];
    $importe = $item["importe"];
    $nombreArticulo = $item["nombre"];
    $codigoArticulo = $item["codigo"];
    $unidadArticulo = $item["unidad"];

    if (!$stmtItem->execute()) {
        $error = new RuntimeException($stmtItem->error);
        $stmtItem->close();
        throw $error;
    }
}

$stmtItem->close();*/

$this->insertarArticulosVenta(
    $idVenta,
    $items
);

if ($planInventario !== null) {

    $this->guardarPlanInventarioVenta(
        $ctx["corp"],
        $idVenta,
        $planInventario
    );

}


            $origen = $forma === "EFECTIVO" ? "CAJA" : "BANCO";
            $referenciaMovimiento = $referencia !== "" ? $referencia : $numero;

            $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO account_moves (
        corp_id,
        `date`,`type`,`origin`,cash_register_id,
        user_reference_name,reference,amount,user_id,
        link_type,link_id,ticket_number,status,
        note,notes,created_at,updated_at
    ) VALUES (?,?,'VENTA',?,?,?,?,?,?,'VENTA',?,?,
              'PAGADO',?,?,?,?)",
    "sssisssiisssss",
    [
        $this->corpClientes(),
        $fechaCobro,
        $origen,
        $idCajaVenta,
        "Mostrador",
        $referenciaMovimiento,
        $total,
        $usuario,
        $idVenta,
        $numero,
        "Cobro de venta rápida",
        $observaciones,
        $fecha,
        $fecha
    ]
);

            $stmt->close();

            if ($idCajaVenta !== null) {
                $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO cash_flows (
        corp_id,
        cash_register_id,user_id,amount,`type`,
        description,reference,created_at
    ) VALUES (?,?,?,?,'IN',?,?,?)",
    "siissss",
    [
        $this->corpClientes(),
        $idCajaVenta,
        $usuario,
        $total,
        "Cobro venta rápida " . $numero,
        $numero,
        $fecha
    ]
);

                $stmt->close();

               $stmt = $this->ejecutarSqlVenta(
    "UPDATE cash_registers
     SET current_balance = current_balance + ?,
         updated_at = ?
     WHERE corp_id = ?
       AND id = ?
       AND kind = 'CASH'
       AND is_active = 1",
    "sssi",
    [
        $total,
        $fecha,
        $this->corpClientes(),
        $idCajaVenta
    ]
);

                if ($stmt->affected_rows !== 1) throw new RuntimeException("No se pudo actualizar el saldo de la caja.");
                $stmt->close();
            }

            if (!$this->conn->commit()) throw new RuntimeException("No fue posible confirmar la venta.");
            $transaccion = false;

            $pendienteInventario = !$this->recuperarInventarioVentas($ctx["corp"]);
            
            $json["status"] = "ok";
            $json["answer"] = $pendienteInventario ? "Venta registrada; inventario pendiente. No repitas la operación." : "Venta rápida registrada correctamente.";
            $json["results"] = [
                "id" => $idVenta,
                "referencia" => $numero,
                "total" => $total,
                "forma_pago" => $forma,
                "inventario_pendiente" => $pendienteInventario,
                "duplicada" => false
            ];
            $json["code"] = 200;
        }
    } catch (DomainException $e) {
    if ($transaccion) $this->conn->rollback();

    $json["status"] = "warning";
    $json["answer"] = $e->getMessage();
    $json["code"] = 403;

} catch (InvalidArgumentException $e) {
    if ($transaccion) $this->conn->rollback();

    $json["status"] = "warning";
    $json["answer"] = $e->getMessage();
    $json["code"] = $e->getCode() === 409 ? 409 : 400;
    $json["recalcular"] = $e->getCode() === 409;

} catch (Throwable $e) {
        if ($transaccion) $this->conn->rollback();
        

        $json["status"] = "error";
        $json["answer"] = "No fue posible guardar la venta rápida.";
        $json["code"] = 500;

        if ((int)$e->getCode() === 1062 && $token !== "" && isset($hash)) {
    try {
        $registrada = $this->ventaRegistradaComercial($token,"RAPIDA",$hash);
        //$registrada = $this->ventaRegistradaComercial($token,"NOTA",$hash);
        if ($registrada !== null) $json = $registrada;
    } catch (Throwable $otroError) {
        error_log($otroError->getMessage());
    }
}

        /*if ((int)$e->getCode() === 1062 && $token !== "") {
            try {
                $stmt = $this->ejecutarSqlVenta(
                    "SELECT id,sale_kind,ticket_barcode,total_amount,payment_method,created_at FROM sales WHERE corp_id = ? AND request_token = ? LIMIT 1",
                    "ss", [$this->corpClientes(),$token]
                );
                $repetida = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                
if (
    $repetida &&
    $repetida["sale_kind"] === "RAPIDA" &&
    $repetida["payment_method"] === $forma &&
    $this->centavosVenta($repetida["total_amount"]) === $totalCentavos &&
    (
        $modoFecha !== "MANUAL" ||
        substr((string)$repetida["created_at"], 0, 16) ===
        str_replace("T", " ", $fechaSolicitada)
    )
) {

                    $json["status"] = "ok";
                    $json["answer"] = "La venta ya estaba registrada; no se duplicó.";
                    $json["results"] = [
                        "id" => (int)$repetida["id"],
                        "referencia" => $repetida["ticket_barcode"],
                        "total" => $repetida["total_amount"],
                        "forma_pago" => $forma,
                        "duplicada" => true
                    ];
                    $json["code"] = 200;
                } else {
                    $json["status"] = "warning";
                    $json["answer"] = "Identificador único utilizado por otra operación.";
                    $json["code"] = 409;
                }
            } catch (Throwable $otroError) {

                
                
            }
        }*/
    } finally {
        $this->valeLiberar($bloqueoAlmacen);
    }

    

    return $json;
}

private function resumenMovimientosCaja($cajaId, $inicioId, $finId = null) {
    $json = [];

    $extra = $finId === null ? "" : " AND id <= ?";
    $parametros = [
        $this->corpClientes(),
        $cajaId,
        $inicioId
    ];

    $tipos = "sii";

    if ($finId !== null) {
        $parametros[] = $finId;
        $tipos .= "i";
    }

    $sql = "SELECT
                COALESCE(SUM(
                    CASE WHEN `type` = 'IN' THEN amount ELSE 0 END
                ), 0) AS ingresos,

                COALESCE(SUM(
                    CASE WHEN `type` = 'OUT' THEN amount ELSE 0 END
                ), 0) AS salidas,

                COALESCE(MAX(id), 0) AS ultimo

            FROM cash_flows
            WHERE corp_id = ?
              AND cash_register_id = ?
              AND id > ?" . $extra;

    $stmt = $this->ejecutarSqlVenta(
        $sql,
        $tipos,
        $parametros
    );

    $resultado = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $json["ingresos"] = $resultado["ingresos"];
    $json["salidas"] = $resultado["salidas"];
    $json["ultimo"] = (int)$resultado["ultimo"];

    return $json;
}

public function getControlCaja($data = []) {
    $json = [];

    if (!$this->conn) {
        $json["status"] = "error";
        $json["answer"] = "No hay conexión con MySQL.";
        $json["code"] = 500;
    } else {
        try {
            $corp = $this->corpClientes();

            $stmt = $this->ejecutarSqlVenta(
                "SELECT id, name, current_balance
                 FROM cash_registers
                 WHERE corp_id = ?
                   AND kind = 'CASH'
                   AND is_active = 1
                 ORDER BY name ASC",
                "s",
                [$corp]
            );
            $cajas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            $id = isset($data["caja_id"]) ? (int)$data["caja_id"] : 0;
            if ($id <= 0 && !empty($cajas)) {
                $id = (int)$cajas[0]["id"];
            }

            $existe = false;
            foreach ($cajas as $caja) {
                if ((int)$caja["id"] === $id) {
                    $existe = true;
                    break;
                }
            }

            if ($id > 0 && !$existe) {
                throw new InvalidArgumentException("Selecciona una caja activa.");
            }

            $turno = null;
            $movimientos = [];

            if ($id > 0) {
                $stmt = $this->ejecutarSqlVenta(
                    "SELECT *
                     FROM cash_shifts
                     WHERE corp_id = ?
                       AND cash_register_id = ?
                     ORDER BY id DESC
                     LIMIT 1",
                    "si",
                    [$corp, $id]
                );
                $turno = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($turno) {
                    $inicioId = (int)$turno["opening_flow_id"];
                    $finId = null;

                    if ($turno["status"] === "CERRADO") {
                        if ($turno["closing_flow_id"] === null) {
                            throw new RuntimeException("El turno cerrado no tiene un movimiento final válido.");
                        }
                        $finId = (int)$turno["closing_flow_id"];
                    }

                    $totales = $this->resumenMovimientosCaja($id, $inicioId, $finId);

                    if ($turno["status"] === "ABIERTO") {
                        $ingresos = $this->centavosVenta($totales["ingresos"]);
                        $salidas = $this->centavosVenta($totales["salidas"]);
                        $fondo = $this->centavosVenta($turno["opening_balance"]);

                        if ($ingresos === null || $salidas === null || $fondo === null) {
                            throw new RuntimeException("No fue posible calcular los importes del turno.");
                        }

                        $turno["ingresos"] = $totales["ingresos"];
                        $turno["salidas"] = $totales["salidas"];
                        $turno["esperado"] = number_format(($fondo + $ingresos - $salidas) / 100, 2, ".", "");
                    } else {
                        $turno["ingresos"] = $turno["income_cash"];
                        $turno["salidas"] = $turno["expense_cash"];
                        $turno["esperado"] = $turno["expected_balance"];
                    }

                    $extra = $finId === null ? "" : " AND id <= ?";
                    $parametros = [$corp, $id, $inicioId];
                    $tipos = "sii";

                    if ($finId !== null) {
                        $parametros[] = $finId;
                        $tipos .= "i";
                    }

                    $sql = "SELECT id, created_at, `type`,
                                   description, reference, amount
                            FROM cash_flows
                            WHERE corp_id = ?
                              AND cash_register_id = ?
                              AND id > ?" . $extra . "
                            ORDER BY id DESC
                            LIMIT 15";

                    $stmt = $this->ejecutarSqlVenta($sql, $tipos, $parametros);
                    $movimientos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $stmt->close();
                }
            }

            $json["status"] = "ok";
            $json["answer"] = "Control de caja consultado correctamente.";
            $json["results"] = [
                "cajas" => $cajas,
                "caja_id" => $id,
                "turno" => $turno,
                "movimientos" => $movimientos
            ];
            $json["code"] = 200;

        } catch (InvalidArgumentException $e) {
            $json["status"] = "warning";
            $json["answer"] = $e->getMessage();
            $json["code"] = 400;
        } catch (Throwable $e) {
            
            $json["status"] = "error";
            $json["answer"] = "No fue posible consultar el control de caja.";
            $json["code"] = 500;
        }
    }

    return $json;
}

public function abrirCaja($data) {
    $json = [];
    $transaccion = false;

    if (!$this->conn) {
        $json["status"] = "error";
        $json["answer"] = "No hay conexión con MySQL.";
        $json["code"] = 500;
    } else {
        try {
            $id = isset($data["caja_id"]) ? (int)$data["caja_id"] : 0;
            $fondoCentavos = $this->centavosVenta(isset($data["fondo"]) ? $data["fondo"] : "");

            if ($id <= 0 || $fondoCentavos === null) {
                throw new InvalidArgumentException("Selecciona una caja y un fondo inicial válido.");
            }

            if ($this->usuarioOperador <= 0) {
                throw new InvalidArgumentException("Configura el usuario operador.");
            }

            $stmt = $this->ejecutarSqlVenta(
                "SELECT id FROM users
                 WHERE corp_id = ?
                   AND id = ?
                   AND is_active = 1
                 LIMIT 1",
                "si", [$this->corpOrigenId, $this->usuarioOperador]
            );
            $usuario = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$usuario) {
                throw new InvalidArgumentException("El usuario operador no existe.");
            }

            if (!$this->conn->begin_transaction()) {
                throw new RuntimeException("No fue posible iniciar la transacción.");
            }
            $transaccion = true;

            $stmt = $this->ejecutarSqlVenta(
    "SELECT id, current_balance
     FROM cash_registers
     WHERE corp_id = ?
       AND id = ?
       AND kind = 'CASH'
       AND is_active = 1
     FOR UPDATE",
    "si",
    [$this->corpClientes(), $id]
);
            $caja = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$caja) {
                throw new InvalidArgumentException("La caja seleccionada no existe o está inactiva.");
            }

            $stmt = $this->ejecutarSqlVenta(
    "SELECT id FROM cash_shifts
     WHERE corp_id = ?
       AND cash_register_id = ?
       AND status = 'ABIERTO'
     LIMIT 1",
    "si",
    [$this->corpClientes(), $id]
);
            $turnoAbierto = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($turnoAbierto) {
                throw new InvalidArgumentException("Esta caja ya tiene un turno abierto.");
            }

            $saldoActual = $this->centavosVenta($caja["current_balance"]);

            if ($saldoActual === null) {
                throw new RuntimeException("El saldo registrado de la caja no es válido.");
            }

            $fecha = date("Y-m-d H:i:s");
            $fondo = number_format($fondoCentavos / 100, 2, ".", "");

            if ($saldoActual !== $fondoCentavos) {
                $diferencia = $fondoCentavos - $saldoActual;
                $tipo = $diferencia > 0 ? "IN" : "OUT";
                $monto = number_format(abs($diferencia) / 100, 2, ".", "");
                $descripcion = "Ajuste del fondo al abrir turno";

                $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO cash_flows (
        corp_id,
        cash_register_id,
        user_id,
        amount,
        `type`,
        description,
        reference,
        created_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
    "siisssss",
    [
        $this->corpClientes(),
        $id,
        $this->usuarioOperador,
        $monto,
        $tipo,
        $descripcion,
        "AJUSTE_APERTURA",
        $fecha
    ]
);

                $stmt->close();

                $stmt = $this->ejecutarSqlVenta(
    "UPDATE cash_registers
     SET current_balance = ?,
         updated_at = ?
     WHERE corp_id = ?
       AND id = ?
       AND kind = 'CASH'
       AND is_active = 1",
    "sssi",
    [
        $fondo,
        $fecha,
        $this->corpClientes(),
        $id
    ]
);

                if ($stmt->affected_rows !== 1) {
                    throw new RuntimeException("No se pudo actualizar el fondo inicial de la caja.");
                }
                $stmt->close();
            }

            $stmt = $this->ejecutarSqlVenta(
    "SELECT COALESCE(MAX(id), 0) AS ultimo
     FROM cash_flows
     WHERE corp_id = ?
       AND cash_register_id = ?",
    "si",
    [$this->corpClientes(), $id]
);
            $ultimoMovimiento = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $base = (int)$ultimoMovimiento["ultimo"];

           $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO cash_shifts (
        corp_id,
        cash_register_id,
        user_id,
        opened_at,
        opening_balance,
        opening_flow_id,
        status,
        created_at,
        updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, 'ABIERTO', ?, ?)",
    "siississ",
    [
        $this->corpClientes(),
        $id,
        $this->usuarioOperador,
        $fecha,
        $fondo,
        $base,
        $fecha,
        $fecha
    ]
);

            $stmt->close();

            $turnoId = (int)$this->conn->insert_id;

            if (!$this->conn->commit()) {
                throw new RuntimeException("No fue posible confirmar la apertura de caja.");
            }
            $transaccion = false;

            $json["status"] = "ok";
            $json["answer"] = "Caja abierta correctamente.";
            $json["results"] = [
                "turno_id" => $turnoId,
                "caja_id" => $id,
                "fondo_inicial" => $fondo,
                "fecha_apertura" => $fecha,
                "estado" => "ABIERTO"
            ];
            $json["code"] = 200;

        } catch (InvalidArgumentException $e) {
            if ($transaccion) {
                $this->conn->rollback();
            }
            $json["status"] = "warning";
            $json["answer"] = $e->getMessage();
            $json["code"] = 400;
        } catch (Throwable $e) {
            if ($transaccion) {
                $this->conn->rollback();
            }
            
            $json["status"] = "error";
            $json["answer"] = "No fue posible abrir la caja.";
            $json["code"] = 500;
        }
    }

    return $json;
}

public function cerrarCaja($data) {
    $json = [];
    $transaccion = false;

    if (!$this->conn) {
        $json["status"] = "error";
        $json["answer"] = "No hay conexión con MySQL.";
        $json["code"] = 500;
    } else {
        try {
            /*$idCaja = isset($data["caja_id"]) ? (int)$data["caja_id"] : 0;

$rawDenominaciones = isset($data["denominaciones"]) && is_string($data["denominaciones"])
    ? $data["denominaciones"] : "";*/


$idCaja = isset($data["caja_id"]) ? (int)$data["caja_id"] : 0;
$contadoCentavos = $this->centavosVenta(isset($data["contado"]) ? $data["contado"] : "");

$rawDenominaciones = isset($data["denominaciones"]) && is_string($data["denominaciones"])
    ? $data["denominaciones"] : "";


if (strlen($rawDenominaciones) > 600) {
    throw new InvalidArgumentException("El desglose de efectivo es demasiado grande.");
}

$denominaciones = json_decode($rawDenominaciones, true);
$permitidas = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50];
$desgloseSeguro = [];
$totalDesglose = 0;

if (!is_array($denominaciones) || count($denominaciones) !== count($permitidas)) {
    throw new InvalidArgumentException("El desglose de billetes y monedas está incompleto.");
}

foreach ($permitidas as $centavos) {
    $clave = (string)$centavos;

    if (!array_key_exists($clave, $denominaciones)) {
        throw new InvalidArgumentException("Falta una denominación en el arqueo.");
    }

    $cantidad = $denominaciones[$clave];

    if (!is_int($cantidad) || $cantidad < 0 || $cantidad > 100000) {
        throw new InvalidArgumentException("Cantidad inválida para la denominación de $" . number_format($centavos / 100, 2));
    }

    $totalDesglose += $centavos * $cantidad;

    if ($totalDesglose > 9999999999) {
        throw new InvalidArgumentException("El efectivo contado supera el máximo permitido.");
    }

    $desgloseSeguro[$clave] = $cantidad;
}

if ($contadoCentavos === null || $contadoCentavos !== $totalDesglose) {
    throw new InvalidArgumentException("El total contado no coincide con el desglose de efectivo.");
}

$desgloseJson = json_encode($desgloseSeguro);

if ($desgloseJson === false) {
    throw new RuntimeException("No fue posible preparar el desglose del arqueo.");
}

            //$contadoCentavos = $this->centavosVenta(isset($data["contado"]) ? $data["contado"] : "");

            if ($idCaja <= 0 || $contadoCentavos === null) {
                throw new InvalidArgumentException("Selecciona una caja e ingresa el efectivo contado.");
            }

            if (!$this->conn->begin_transaction()) {
                throw new RuntimeException("No fue posible iniciar la transacción.");
            }
            $transaccion = true;

            $stmt = $this->ejecutarSqlVenta(
    "SELECT id, current_balance
     FROM cash_registers
     WHERE corp_id = ?
       AND id = ?
       AND kind = 'CASH'
       AND is_active = 1
     FOR UPDATE",
    "si",
    [$this->corpClientes(), $idCaja]
);
            $caja = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$caja) {
                throw new InvalidArgumentException("La caja seleccionada no existe o está inactiva.");
            }

            $stmt = $this->ejecutarSqlVenta(
    "SELECT * FROM cash_shifts
     WHERE corp_id = ?
       AND cash_register_id = ?
       AND status = 'ABIERTO'
     LIMIT 1 FOR UPDATE",
    "si",
    [$this->corpClientes(), $idCaja]
);

            $turno = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$turno) {
                throw new InvalidArgumentException("Esta caja no tiene un turno abierto.");
            }

            $totales = $this->resumenMovimientosCaja($idCaja, (int)$turno["opening_flow_id"]);
            $ingresos = $this->centavosVenta($totales["ingresos"]);
            $salidas = $this->centavosVenta($totales["salidas"]);
            $fondo = $this->centavosVenta($turno["opening_balance"]);
            $saldoActual = $this->centavosVenta($caja["current_balance"]);

            if ($ingresos === null || $salidas === null || $fondo === null || $saldoActual === null) {
                throw new RuntimeException("No fue posible verificar los importes de caja.");
            }

            $esperadoCentavos = $fondo + $ingresos - $salidas;

            if ($esperadoCentavos < 0 || $esperadoCentavos !== $saldoActual) {
                throw new RuntimeException("El saldo registrado no coincide con los movimientos de caja.");
            }

            $diferenciaCentavos = $contadoCentavos - $esperadoCentavos;
            $ultimoMovimiento = max((int)$totales["ultimo"], (int)$turno["opening_flow_id"]);
            $fecha = date("Y-m-d H:i:s");

            $ingresosFormato = number_format($ingresos / 100, 2, ".", "");
            $salidasFormato = number_format($salidas / 100, 2, ".", "");
            $esperadoFormato = number_format($esperadoCentavos / 100, 2, ".", "");
            $contadoFormato = number_format($contadoCentavos / 100, 2, ".", "");
            $diferenciaFormato = number_format($diferenciaCentavos / 100, 2, ".", "");

            
$stmt = $this->ejecutarSqlVenta(
    "UPDATE cash_shifts
     SET status = 'CERRADO',
         closed_at = ?,
         closing_flow_id = ?,
         income_cash = ?,
         expense_cash = ?,
         expected_balance = ?,
         counted_balance = ?,
         difference_amount = ?,
         denomination_breakdown = ?,
         updated_at = ?
     WHERE corp_id = ?
       AND id = ?
       AND status = 'ABIERTO'",
    "sissssssssi",
    [
        $fecha,
        $ultimoMovimiento,
        $ingresosFormato,
        $salidasFormato,
        $esperadoFormato,
        $contadoFormato,
        $diferenciaFormato,
        $desgloseJson,
        $fecha,
        $this->corpClientes(),
        (int)$turno["id"]
    ]
);


            if ($stmt->affected_rows !== 1) {
                throw new RuntimeException("No fue posible cerrar el turno.");
            }
            $stmt->close();

            if (!$this->conn->commit()) {
                throw new RuntimeException("No fue posible confirmar el cierre de caja.");
            }
            $transaccion = false;

            $estadoArqueo = "CUADRADO";
            if ($diferenciaCentavos > 0) $estadoArqueo = "SOBRANTE";
            if ($diferenciaCentavos < 0) $estadoArqueo = "FALTANTE";

            $json["status"] = "ok";
            $json["answer"] = "Corte de caja registrado correctamente.";
            $json["results"] = [
                "turno_id" => (int)$turno["id"],
                "caja_id" => $idCaja,
                "fondo_inicial" => $turno["opening_balance"],
                "ingresos" => $ingresosFormato,
                "salidas" => $salidasFormato,
                "esperado" => $esperadoFormato,
                "contado" => $contadoFormato,
                "diferencia" => $diferenciaFormato,
                "arqueo" => $estadoArqueo,
                "fecha_cierre" => $fecha,
                "estado" => "CERRADO"
            ];
            $json["code"] = 200;

        } catch (InvalidArgumentException $e) {
            if ($transaccion) $this->conn->rollback();
            $json["status"] = "warning";
            $json["answer"] = $e->getMessage();
            $json["code"] = 400;
        } catch (Throwable $e) {
            if ($transaccion) $this->conn->rollback();
            
            $json["status"] = "error";
            $json["answer"] = "No fue posible realizar el cierre de caja.";
            $json["code"] = 500;
        }
    }

    return $json;
}

private function categoriasHistoricasEgreso(): array {

    return [
        "PROVEEDORES" => "Proveedores / Materiales",
        "COMBUSTIBLE" => "Combustible",
        "MANTENIMIENTO" => "Reparaciones / Mantenimiento",
        "OPERATIVOS" => "Gastos operativos varios"
    ];
}

private function catalogoCategoriasEgreso(): array {

    $categorias = [];

    $registros = $this->filasCosteo(
        "SELECT id, nombre
         FROM categorias
         WHERE corp_id = ?
           AND tipo = 5
           AND activo = 1
           AND eliminado = 0
         ORDER BY nombre ASC, id ASC",
        [$this->corpClientes()]
    );

    foreach ($registros as $registro) {

        $codigo = "CAT_" . $registro["id"];

        $categorias[$codigo] = $registro["nombre"];
    }

    return $categorias;
}

public function guardarCategoriaEgreso(array $data): array {

    $bloqueo = null;

    if (!$this->conn) {

        return [
            "status" => "error",
            "answer" => "No hay conexión con MySQL.",
            "code" => 500
        ];
    }

    try {

        $corp = $this->corpClientes();

        $nombre = $data["nombre"] ?? "";

        if (
            !is_string($nombre) ||
            strlen($nombre) > 500 ||
            !preg_match('//u', $nombre)
        ) {

            throw new InvalidArgumentException(
                "El nombre de la categoría no es válido."
            );
        }

        $nombre = trim(
            preg_replace('/\s+/u', ' ', $nombre)
        );

        if (
            mb_strlen($nombre, "UTF-8") < 2 ||
            mb_strlen($nombre, "UTF-8") > 60 ||
            preg_match('/\p{C}/u', $nombre)
        ) {

            throw new InvalidArgumentException(
                "Escribe un nombre válido de 2 a 60 caracteres."
            );
        }

        // BLOQUEAR REGISTROS SIMULTÁNEOS

$claveBloqueo = "csm_cat_eg_" . substr(
    hash("sha256", $corp),
    0,
    40
);

$lock = $this->filaCosteo(
    "SELECT GET_LOCK(?, 8) AS obtenido",
    [$claveBloqueo]
);

if ((int)($lock["obtenido"] ?? 0) !== 1) {

    throw new UnexpectedValueException(
        "El catálogo está ocupado. Intenta nuevamente."
    );
}

$bloqueo = $claveBloqueo;

// VERIFICAR SI LA CATEGORÍA YA EXISTE

$registro = $this->filaCosteo(
    "SELECT id, nombre, activo
     FROM categorias
     WHERE corp_id = ?
       AND tipo = 5
       AND nombre = ?
       AND eliminado = 0
     ORDER BY id ASC
     LIMIT 1",
    [
        $corp,
        $nombre
    ]
);

if ($registro) {

    if ((int)$registro["activo"] !== 1) {

        throw new InvalidArgumentException(
            "Ya existe una categoría con ese nombre, pero está inactiva."
        );
    }

    $id = (int)$registro["id"];

} else {

    $stmt = $this->ejecutarSqlVenta(
        "INSERT INTO categorias (
            corp_id,
            tipo,
            nombre,
            descripcion,
            perfil_presentacion,
            imagen,
            activo,
            eliminado,
            fecha_alta
        ) VALUES (
            ?,
            5,
            ?,
            NULL,
            'NORMAL',
            NULL,
            1,
            0,
            NOW()
        )",
        "ss",
        [
            $corp,
            $nombre
        ]
    );

    $id = (int)$this->conn->insert_id;

    $stmt->close();

    if ($id <= 0) {

        throw new RuntimeException(
            "No fue posible obtener el identificador."
        );
    }
}

$codigo = "CAT_" . $id;

        $categorias = $this->catalogoCategoriasEgreso();

        if (!isset($categorias[$codigo])) {

            throw new RuntimeException(
                "No fue posible recuperar la categoría."
            );
        }

        return [
            "status" => "ok",
            "answer" => "Categoría disponible correctamente.",
            "results" => [
                "codigo" => $codigo,
                "nombre" => $categorias[$codigo],
                "categorias" => $categorias
            ],
            "code" => 200
        ];

    } catch (InvalidArgumentException $e) {

        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 400
        ];

    } catch (UnexpectedValueException $e) {

        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 409
        ];

    } catch (Throwable $e) {

        return [
            "status" => "error",
            "answer" => "No fue posible guardar la categoría.",
            "code" => 500
        ];

    } finally {

        $this->valeLiberar($bloqueo);
    }
}

public function getEgresos() {
    $json = [];

    if (!$this->conn) {
        return [
            "status" => "error",
            "answer" => "No hay conexión con MySQL.",
            "code" => 500
        ];
    }

    try {

        $resultadoCajas = $this->getCajasVenta();

        if (($resultadoCajas["status"] ?? "") !== "ok") {
            throw new RuntimeException(
                "No fue posible consultar las cajas."
            );
        }

        $cajas = $resultadoCajas["results"];

        $egresos = $this->filasCosteo(
            "SELECT id, `date`, origin, cash_register_id,
                    user_reference_name, expense_category,
                    reference, amount, ticket_number, note, notes
             FROM account_moves
             WHERE corp_id = ?
               AND `type` = 'SALIDA'
               AND status = 'PAGADO'
               AND (link_type IS NULL OR link_type <> 'CXP')
             ORDER BY `date` DESC, id DESC
             LIMIT 20",
            [$this->corpClientes()]
        );

        $json["status"] = "ok";
        $json["answer"] = "Egresos consultados correctamente.";
        $categorias = $this->catalogoCategoriasEgreso();
        $historicas = $this->categoriasHistoricasEgreso();

foreach ($egresos as &$egreso) {

    $codigo = (string)(
        $egreso["expense_category"] ?? ""
    );

    $nombreHistorico = trim(
        (string)($egreso["note"] ?? "")
    );

    $egreso["categoria_nombre"] = $categorias[$codigo] ?? $historicas[$codigo] ?? $codigo;

    if (
        strpos($codigo, "CAT_") === 0 &&
        $nombreHistorico !== ""
    ) {

        $egreso["categoria_nombre"] = $nombreHistorico;
    }
}

unset($egreso);

$json["results"] = [
    "cajas" => $cajas,
    "egresos" => $egresos,
    "categorias" => $categorias
];
        $json["code"] = 200;

    } catch (Throwable $e) {

        error_log("Consultar egresos: " . $e->getMessage());

        $json = [
            "status" => "error",
            "answer" => "No fue posible consultar los egresos.",
            "code" => 500
        ];

    }

    return $json;
}

public function guardarEgreso($data) {
    $json = [];
    $transaccion = false;
    $token = "";

    if (!$this->conn) {
        $json["status"] = "error";
        $json["answer"] = "No hay conexión con MySQL.";
        $json["code"] = 500;
    } else {
        try {
            $token = $this->textoVenta($data, "solicitud_id", 32);
            $beneficiario = $this->textoVenta($data, "beneficiario", 100);
            $categoria = $this->textoVenta($data, "categoria", 30);
            $metodo = $this->textoVenta($data, "metodo", 20);
            $referencia = $this->textoVenta($data, "referencia", 80);
            $notas = $this->textoVenta($data, "notas", 500);
            $montoCentavos = $this->centavosVenta(isset($data["monto"]) ? $data["monto"] : "");
            $idCaja = isset($data["caja_id"]) ? (int)$data["caja_id"] : 0;

            $categorias = $this->catalogoCategoriasEgreso();

            if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
                throw new InvalidArgumentException("Identificador de solicitud inválido.");
            }
            if ($beneficiario === "") {
                throw new InvalidArgumentException("Indica el beneficiario o proveedor.");
            }
            if (!isset($categorias[$categoria])) {
                throw new InvalidArgumentException("Selecciona una categoría de gasto válida.");
            }
            if (!in_array($metodo, ["EFECTIVO", "TRANSFERENCIA"], true)) {
                throw new InvalidArgumentException("Selecciona una forma de salida válida.");
            }
            if ($montoCentavos === null || $montoCentavos <= 0) {
                throw new InvalidArgumentException("El monto del gasto debe ser mayor que cero.");
            }
            if ($metodo === "EFECTIVO" && $idCaja <= 0) {
                throw new InvalidArgumentException("Selecciona la caja de donde saldrá el efectivo.");
            }

            $stmt = $this->ejecutarSqlVenta(
    "SELECT id, ticket_number
     FROM account_moves
     WHERE corp_id = ?
       AND request_token = ?
     LIMIT 1",
    "ss",
    [$this->corpClientes(), $token]
);

            $anterior = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($anterior) {
                $json["status"] = "ok";
                $json["answer"] = "Este egreso ya estaba registrado; no se duplicó.";
                $json["results"] = [
                    "id" => (int)$anterior["id"],
                    "folio" => $anterior["ticket_number"],
                    "duplicado" => true
                ];
                $json["code"] = 200;
            } else {
                if (!$this->conn->begin_transaction()) {
                    throw new RuntimeException("No fue posible iniciar la transacción.");
                }
                $transaccion = true;

                $fecha = date("Y-m-d H:i:s");
                $monto = number_format($montoCentavos / 100, 2, ".", "");
                $origen = $metodo === "EFECTIVO" ? "CAJA" : "BANCO";
                $idCajaMovimiento = $metodo === "EFECTIVO" ? $idCaja : null;
                $fechaOperacion = $this->fechaOperacion($data, $idCajaMovimiento);

                if ($idCajaMovimiento !== null) {
                    $stmt = $this->ejecutarSqlVenta(
    "SELECT id, current_balance
     FROM cash_registers
     WHERE corp_id = ?
       AND id = ?
       AND kind = 'CASH'
       AND is_active = 1
     FOR UPDATE",
    "si",
    [$this->corpClientes(), $idCaja]
);
                    $caja = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (!$caja) {
                        throw new InvalidArgumentException("La caja no existe o está inactiva.");
                    }

                    $stmt = $this->ejecutarSqlVenta(
    "SELECT id FROM cash_shifts
     WHERE corp_id = ?
       AND cash_register_id = ?
       AND status = 'ABIERTO'
     LIMIT 1",
    "si",
    [$this->corpClientes(), $idCaja]
);
                    $turno = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (!$turno) {
                        throw new InvalidArgumentException("Debes abrir un turno antes de registrar un gasto en efectivo.");
                    }

                    $saldoCaja = $this->centavosVenta($caja["current_balance"]);

                    if ($saldoCaja === null) {
                        throw new RuntimeException("El saldo de caja es inválido.");
                    }
                    if ($saldoCaja < $montoCentavos) {
                        throw new InvalidArgumentException("La caja no tiene efectivo suficiente para registrar este gasto.");
                    }
                }

                $notaMovimiento = $categorias[$categoria];

                $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO account_moves (
        corp_id,
        `date`, `type`, `origin`,
        cash_register_id, user_reference_name,
        reference, amount, user_id,
        link_type, link_id, ticket_number,
        status, note, notes,
        created_at, updated_at,
        expense_category, request_token
    ) VALUES (?, ?, 'SALIDA', ?, ?, ?, ?, ?, ?,
              NULL, NULL, NULL,
              'PAGADO', ?, ?, ?, ?, ?, ?)",
    "sssisssissssss",
    [
        $this->corpClientes(),
        $fechaOperacion,
        $origen,
        $idCajaMovimiento,
        $beneficiario,
        $referencia,
        $monto,
        $this->usuarioOperador,
        $notaMovimiento,
        $notas,
        $fecha,
        $fecha,
        $categoria,
        $token
    ]
);

                $stmt->close();

                $idEgreso = (int)$this->conn->insert_id;
                $folio = "EG-" . str_pad((string)$idEgreso, 8, "0", STR_PAD_LEFT);

                $stmt = $this->ejecutarSqlVenta(
    "UPDATE account_moves
     SET ticket_number = ?
     WHERE corp_id = ?
       AND id = ?",
    "ssi",
    [
        $folio,
        $this->corpClientes(),
        $idEgreso
    ]
);

                $stmt->close();

                if ($idCajaMovimiento !== null) {
                    $descripcion = "Egreso " . $folio . " - " . $beneficiario;

                   $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO cash_flows (
        corp_id,
        cash_register_id,
        user_id,
        amount,
        `type`,
        description,
        reference,
        created_at
    ) VALUES (?, ?, ?, ?, 'OUT', ?, ?, ?)",
    "siissss",
    [
        $this->corpClientes(),
        $idCaja,
        $this->usuarioOperador,
        $monto,
        $descripcion,
        $folio,
        $fechaOperacion
    ]
);

                    $stmt->close();

                    $stmt = $this->ejecutarSqlVenta(
    "UPDATE cash_registers
     SET current_balance = current_balance - ?,
         updated_at = ?
     WHERE corp_id = ?
       AND id = ?
       AND kind = 'CASH'
       AND is_active = 1
       AND current_balance >= ?",
    "sssis",
    [
        $monto,
        $fecha,
        $this->corpClientes(),
        $idCaja,
        $monto
    ]
);

                    if ($stmt->affected_rows !== 1) {
                        throw new RuntimeException("No fue posible descontar el saldo de la caja.");
                    }
                    $stmt->close();
                }

                if (!$this->conn->commit()) {
                    throw new RuntimeException("No fue posible confirmar el egreso.");
                }
                $transaccion = false;

                $json["status"] = "ok";
                $json["answer"] = "Egreso registrado correctamente.";
                $json["results"] = [
                    "id" => $idEgreso,
                    "folio" => $folio,
                    "beneficiario" => $beneficiario,
                    "categoria" => $categoria,
                    "metodo" => $metodo,
                    "monto" => $monto,
                    "caja_id" => $idCajaMovimiento,
                    "fecha" => $fecha,
                    "duplicado" => false
                ];
                $json["code"] = 200;
            }

        } catch (InvalidArgumentException $e) {
            if ($transaccion) $this->conn->rollback();
            $json["status"] = "warning";
            $json["answer"] = $e->getMessage();
            $json["code"] = 400;
        } catch (Throwable $e) {
            if ($transaccion) $this->conn->rollback();
            
            $json["status"] = "error";
            $json["answer"] = "No fue posible registrar el egreso.";
            $json["code"] = 500;

            if ((int)$e->getCode() === 1062 && $token !== "") {
                try {
                    $stmt = $this->ejecutarSqlVenta(
    "SELECT id, ticket_number
     FROM account_moves
     WHERE corp_id = ?
       AND request_token = ?
     LIMIT 1",
    "ss",
    [$this->corpClientes(), $token]
);
                    $repetido = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if ($repetido) {
                        $json["status"] = "ok";
                        $json["answer"] = "Este egreso ya estaba registrado; no se duplicó.";
                        $json["results"] = [
                            "id" => (int)$repetido["id"],
                            "folio" => $repetido["ticket_number"],
                            "duplicado" => true
                        ];
                        $json["code"] = 200;
                    }
                } catch (Throwable $otroError) {
                    
                }
            }
        }
    }

    return $json;
}


private function metaCuenta($tipo) {
    if ($tipo === "COBRAR") return ["tabla"=>"receivables","nombre"=>"client_name","relacion"=>"sale_id"];
    if ($tipo === "PAGAR") return ["tabla"=>"payables","nombre"=>"supplier_name","relacion"=>"purchase_id"];
    throw new InvalidArgumentException("Selecciona un tipo de cuenta válido.");
}


public function getCuentas($data = []) {
    $json = [];
    if (!$this->conn) {
        $json["status"]="error"; $json["answer"]="No hay conexión con MySQL."; $json["code"]=500;
    } else {
        try {
            $tipo = isset($data["tipo"]) ? trim((string)$data["tipo"]) : "";
            $meta = $this->metaCuenta($tipo);

            //$meta = $this->metaCuenta(isset($data["tipo"]) ? $data["tipo"] : "");
            $tabla = $meta["tabla"]; $nombre = $meta["nombre"];
            $buscar = $this->textoVenta($data,"buscar",100);
            $estado = isset($data["estado"]) ? trim((string)$data["estado"]) : "TODAS";
            if (!in_array($estado,["TODAS","PENDIENTE","VENCIDO","PAGADO","CANCELADO","HOY"],true)) throw new InvalidArgumentException("Filtro de estado inválido.");

           
            $corp = $this->corpClientes();

            $where = " WHERE corp_id = ?";
            $tipos = "s";
            $params = [$corp];

            if ($tipo === "COBRAR" && isset($data["cliente_id"])) {
                $clienteIdFiltro = filter_var(
                    $data["cliente_id"],
                    FILTER_VALIDATE_INT,
                    ["options" => ["min_range" => 1]]
                );

                if ($clienteIdFiltro === false) {
                    throw new InvalidArgumentException(
                        "El ID del cliente es inválido."
                    );
                }

                $where .= " AND client_id = ?";
                $tipos .= "i";
                $params[] = $clienteIdFiltro;
            }

            $resumenWhere = " WHERE corp_id = ? AND status <> 'CANCELADO'";
            $resumenTipos = "s";
            $resumenParams = [$corp];

            if ($tipo === "COBRAR" && isset($clienteIdFiltro)) {
                $resumenWhere .= " AND client_id = ?";
                $resumenTipos .= "i";
                $resumenParams[] = $clienteIdFiltro;
            }

            $sqlResumen = "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(
                    CASE WHEN status = 'PENDIENTE'
                    THEN pending_amount ELSE 0 END
                ), 0) AS pendiente,
                COALESCE(SUM(
                    CASE WHEN status = 'PENDIENTE'
                        AND due_date < CURDATE()
                    THEN pending_amount ELSE 0 END
                ), 0) AS vencido,
                COALESCE(SUM(
                    CASE WHEN status = 'PENDIENTE'
                        AND due_date IS NULL
                    THEN 1 ELSE 0 END
                ), 0) AS sin_vencimiento
                FROM `$tabla`" . $resumenWhere;

            $stmt = $this->ejecutarSqlVenta(
                $sqlResumen,
                $resumenTipos,
                $resumenParams
            );

            $resumen = $stmt->get_result()->fetch_assoc();
            $stmt->close();


            if ($buscar !== "") {
                $where .= " AND (`$nombre` LIKE ? OR document_reference LIKE ? OR CAST(id AS CHAR) LIKE ?)";
                $patron = "%" . $buscar . "%";
                $tipos .= "sss";
                array_push($params, $patron, $patron, $patron);
            }
            if ($estado === "PENDIENTE") $where .= " AND status='PENDIENTE' AND pending_amount>0";
            if ($estado === "VENCIDO") $where .= " AND status='PENDIENTE' AND pending_amount>0 AND due_date<CURDATE()";
            if ($estado === "PAGADO") $where .= " AND status='PAGADO'";
            if ($estado === "HOY") $where .= " AND status='PENDIENTE' AND pending_amount>0 AND due_date=CURDATE()";
            if ($estado === "CANCELADO") $where .= " AND status='CANCELADO'";

            
$camposFechas = $tipo === "COBRAR"
    ? ", (SELECT s.created_at
           FROM sales s
           WHERE s.id = `$tabla`.sale_id
           AND s.corp_id = `$tabla`.corp_id
           LIMIT 1) AS fecha_venta,
         (SELECT s.registered_at
           FROM sales s
           WHERE s.id = `$tabla`.sale_id
           AND s.corp_id = `$tabla`.corp_id
           LIMIT 1) AS fecha_registro_utc"
    : ", NULL AS fecha_venta,
         NULL AS fecha_registro_utc";

            $campoCliente = $tipo === "COBRAR"
                ? "client_id AS cliente_id,"
                : "NULL AS cliente_id,";


            $sql = "SELECT id, `$nombre` AS nombre,
                           $campoCliente
                            total_amount, paid_amount,
                            CASE WHEN status='CANCELADO' THEN 0
                                 ELSE pending_amount END AS pending_amount,
                            status, due_date, document_reference,
                           description, created_at
                           $camposFechas
                    FROM `$tabla`" . $where . "
                    ORDER BY
                        CASE WHEN status='PENDIENTE' THEN 0 ELSE 1 END,
                        due_date IS NULL,
                        due_date ASC,
                        id DESC
                    LIMIT 200";



            $stmt = $this->ejecutarSqlVenta($sql,$tipos,$params);
            $cuentas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();


foreach ($cuentas as &$cuenta) {
    $cuenta["fecha_registro"] = null;

    if (!empty($cuenta["fecha_registro_utc"])) {
        $fechaUtc = new DateTimeImmutable(
            $cuenta["fecha_registro_utc"],
            new DateTimeZone("UTC")
        );

        $cuenta["fecha_registro"] = $fechaUtc
            ->setTimezone(new DateTimeZone("America/Mexico_City"))
            ->format("Y-m-d H:i:s");
    }

    unset($cuenta["fecha_registro_utc"]);
}

unset($cuenta);


            $json["status"]="ok"; $json["answer"]="Cuentas consultadas correctamente.";
            $json["results"]=["resumen"=>$resumen,"cuentas"=>$cuentas];
            $json["code"]=200;
        } catch (InvalidArgumentException $e) {
            $json["status"]="warning"; $json["answer"]=$e->getMessage(); $json["code"]=400;
        } catch (Throwable $e) {
           
            $json["status"]="error"; $json["answer"]="No fue posible consultar las cuentas."; $json["code"]=500;
        }
    }
    return $json;
}

public function getDatos(){
    $json = [];

    return $json;
}

public function crearCuenta($data) {
    $json = []; $token = "";
    if (!$this->conn) {
        $json["status"]="error"; $json["answer"]="No hay conexión con MySQL."; $json["code"]=500;
    } else {
        try {
            $tipo = isset($data["tipo"]) ? $data["tipo"] : "";
            $meta = $this->metaCuenta($tipo);
            $tabla = $meta["tabla"]; $nombreCol = $meta["nombre"];
            $corp = $this->corpClientes();
            $token = $this->textoVenta($data,"solicitud_id",32);
            $nombre = $this->textoVenta($data,"nombre",100);
            $referencia = $this->textoVenta($data,"referencia",80);
            $concepto = $this->textoVenta($data,"concepto",255);
            $fechaVence = $this->textoVenta($data,"vencimiento",10);
            $montoCentavos = $this->centavosVenta(isset($data["monto"]) ? $data["monto"] : "");

            $clienteId = null;

            if ($tipo === "COBRAR") {
                $clienteId = filter_var(
                    $data["cliente_id"] ?? null,
                    FILTER_VALIDATE_INT,
                    ["options" => ["min_range" => 1]]
                );

                if ($clienteId === false) {
                    throw new InvalidArgumentException(
                        "Debes seleccionar un cliente registrado."
                    );
                }

                $stmt = $this->ejecutarSqlVenta(
                    "SELECT id, nombre, apellido, tipo
                     FROM clientes
                     WHERE corp_id = ?
                       AND id = ?
                       AND eliminado = 0
                     LIMIT 1",
                    "si",
                    [$this->corpClientes(), $clienteId]
                );

                $registroCliente = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$registroCliente) {
                    throw new InvalidArgumentException(
                        "El cliente seleccionado no existe."
                    );
                }

                if ((int)$registroCliente["tipo"] !== 1) {
                    throw new InvalidArgumentException(
                        "No puedes registrar créditos a prospectos."
                    );
                }

                $nombre = trim(
                    (string)$registroCliente["nombre"] . " " .
                    (string)($registroCliente["apellido"] ?? "")
                );

                if ($nombre === "" || strlen($nombre) > 100) {
                    throw new InvalidArgumentException(
                        "El nombre del cliente no es válido para el crédito."
                    );
                }
            }

            if (!preg_match('/^[a-f0-9]{32}$/D',$token)) throw new InvalidArgumentException("Solicitud inválida.");
            if ($nombre==="") throw new InvalidArgumentException("Indica el cliente o proveedor.");
            if ($concepto==="") throw new InvalidArgumentException("Describe el origen de la deuda.");
            if ($montoCentavos===null || $montoCentavos<=0) throw new InvalidArgumentException("El importe debe ser mayor que cero.");

            if ($fechaVence!=="") {
                $fecha = DateTime::createFromFormat("!Y-m-d",$fechaVence);
                if (!$fecha || $fecha->format("Y-m-d")!==$fechaVence) throw new InvalidArgumentException("Fecha de vencimiento inválida.");
            } else $fechaVence = null;

            $stmt = $this->ejecutarSqlVenta(
                "SELECT id FROM `$tabla`
                 WHERE corp_id = ?
                   AND request_token = ?
                 LIMIT 1",
                "ss",
                [$corp, $token]
            );

            $anterior = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($anterior) {
                $json["status"]="ok"; $json["answer"]="Esta cuenta ya estaba registrada; no se duplicó.";
                $json["results"]=["id"=>(int)$anterior["id"],"duplicado"=>true]; $json["code"]=200;
            } else {
                $ahora = date("Y-m-d H:i:s");
                $fechaOperacion = $this->fechaOperacion($data);
                $monto = number_format($montoCentavos/100,2,".","");
                $relacion = $tipo==="COBRAR" ? "sale_id,client_id" : "purchase_id,supplier_id";
                //$sql = "INSERT INTO `$tabla` ($relacion,`$nombreCol`,user_id,total_amount,paid_amount,pending_amount,status,due_date,created_at,updated_at,description,document_reference,request_token) VALUES (NULL,NULL,?,?,?,0,?,'PENDIENTE',?,?,?,?,?,?)";
                //$stmt = $this->ejecutarSqlVenta($sql,"sissssssss",[$nombre,$this->usuarioOperador,$monto,$monto,$fechaVence,$ahora,$ahora,$concepto,$referencia,$token]);
                

                $idRelacionado = $tipo === "COBRAR"
                    ? $clienteId
                    : null;

                
                $sql = "INSERT INTO `$tabla`
                    (corp_id, $relacion, `$nombreCol`, user_id,
                     total_amount, paid_amount, status, due_date,
                     created_at, updated_at, description,
                     document_reference, request_token)
                    VALUES (?,NULL,?,?,?,?,0,'PENDIENTE',?,?,?,?,?,?)";

                $stmt = $this->ejecutarSqlVenta(
                    $sql,
                    "sisisssssss",
                    [
                        $corp,
                        $idRelacionado,
                        $nombre,
                        $this->usuarioOperador,
                        $monto,
                        $fechaVence,
                        $fechaOperacion,
                        $ahora,
                        $concepto,
                        $referencia,
                        $token
                    ]
                );

                
                $stmt->close();
                $id = (int)$this->conn->insert_id;
                $json["status"]="ok"; $json["answer"]="Cuenta registrada correctamente.";
                $json["results"]=["id"=>$id,"duplicado"=>false]; $json["code"]=200;
            }
        } catch (InvalidArgumentException $e) {
            $json["status"]="warning"; $json["answer"]=$e->getMessage(); $json["code"]=400;
        } catch (Throwable $e) {
            
            $json["status"]="error"; $json["answer"]="No fue posible registrar la cuenta. Si la solicitud se procesó, puedes reintentar con el mismo identificador."; $json["code"]=500;
        }
    }
    return $json;
}


public function getDetalleCuenta($data) {
    $json = [];
    if (!$this->conn) {
        $json["status"]="error"; $json["answer"]="No hay conexión con MySQL."; $json["code"]=500;
    } else {
        try {
            $tipo = isset($data["tipo"]) ? $data["tipo"] : "";
            $meta = $this->metaCuenta($tipo);
            $id = isset($data["id"]) ? (int)$data["id"] : 0;
            if ($id<=0) throw new InvalidArgumentException("Cuenta inválida.");
            $tabla = $meta["tabla"]; $nombre = $meta["nombre"];
            $corp = $this->corpClientes();

            $stmt = $this->ejecutarSqlVenta(
                "SELECT *, `$nombre` AS nombre
                 FROM `$tabla`
                 WHERE corp_id = ?
                   AND id = ?
                 LIMIT 1",
                "si",
                [$corp, $id]
            );

            $cuenta = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$cuenta) {
                throw new InvalidArgumentException(
                    "No se encontró la cuenta."
                );
            }

            $stmt = $this->ejecutarSqlVenta(
                "SELECT id, amount, method, cash_register_id,
                        reference, notes, created_at
                 FROM account_settlements
                 WHERE corp_id = ?
                   AND account_type = ?
                   AND account_id = ?
                 ORDER BY id DESC",
                "ssi",
                [$corp, $tipo, $id]
            );

            $historial = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();


if ($tipo==="COBRAR" && (int)$cuenta["sale_id"]>0) {
       $stmt = $this->ejecutarSqlVenta(
        "SELECT initial_paid, cash_register_id, bank_reference,
       metodo_pago,
                note_folio, created_at, registered_at
         FROM sales
         WHERE corp_id = ?
           AND id = ?
         LIMIT 1",
        "si",
        [$corp, (int)$cuenta["sale_id"]]
    );

    $venta = $stmt->get_result()->fetch_assoc();
    $stmt->close();


            if ($venta) {
                $cuenta["fecha_venta"] = $venta["created_at"];
                $cuenta["fecha_registro"] = null;

                
                $fechaTexto = trim(
                    (string)($venta["registered_at"] ?? "")
                );

                if (
                    $fechaTexto !== "" &&
                    $fechaTexto !== "0000-00-00 00:00:00"
                ) {
                    $zonaUtc = new DateTimeZone("UTC");

                    $fechaUtc = DateTimeImmutable::createFromFormat(
                        "!Y-m-d H:i:s",
                        $fechaTexto,
                        $zonaUtc
                    );

                    if (
                        $fechaUtc !== false &&
                        $fechaUtc->format("Y-m-d H:i:s") === $fechaTexto
                    ) {
                        $cuenta["fecha_registro"] = $fechaUtc
                            ->setTimezone(
                                new DateTimeZone("America/Mexico_City")
                            )
                            ->format("Y-m-d H:i:s");
                    }
                }

            }

    if ($venta && (float)$venta["initial_paid"]>0) {
        $referencia = trim((string)$venta["bank_reference"]);
        if ($referencia==="") $referencia = (string)$venta["note_folio"];
        $historial[] = [
            "id"=>-(int)$cuenta["sale_id"],
            "amount"=>$venta["initial_paid"],
            "method" => $venta["metodo_pago"] ?: ($venta["cash_register_id"] ? "EFECTIVO" : "TRANSFERENCIA"),
            "cash_register_id"=>$venta["cash_register_id"],
            "reference"=>"Anticipo inicial · ".$referencia,
            "notes"=>"Registrado al crear la venta",
            "created_at"=>$venta["created_at"]
        ];
        usort($historial,function($a,$b){return strcmp($b["created_at"],$a["created_at"]);});
    }
}

            if ($cuenta["status"] === "CANCELADO") {
                $cuenta["pending_amount"] = "0.00";
            }
            $json["status"]="ok"; 
            $json["answer"]="Detalle consultado correctamente.";
            $reembolsos = [];

            if ($tipo === "COBRAR" && (int)$cuenta["sale_id"] > 0) {
                $reembolsos = $this->filasCosteo(
                    "SELECT f.id, f.code, f.amount, f.origin,
                            f.cash_register_id, f.bank_reference,
                            f.note, f.created_at
                     FROM refunds f
                     INNER JOIN sales s
                        ON s.corp_id = f.corp_id
                       AND s.id = f.sale_id
                     WHERE f.corp_id = ?
                       AND f.sale_id = ?
                     ORDER BY f.id DESC",
                    [$corp, (int)$cuenta["sale_id"]]
                );
            }

            $json["results"] = [
                "cuenta"=>$cuenta,
                "historial"=>$historial,
                "reembolsos"=>$reembolsos
            ];
            $json["code"] = 200;
        } catch (InvalidArgumentException $e) {
            $json["status"]="warning"; $json["answer"]=$e->getMessage(); $json["code"]=400;
        } catch (Throwable $e) {
           
            $json["status"]="error"; $json["answer"]="No fue posible obtener el historial."; $json["code"]=500;
        }
    }
    return $json;
}


public function registrarAbonoCuenta($data) {
    $json = []; $transaccion = false; $token = "";
    if (!$this->conn) {
        $json["status"]="error"; $json["answer"]="No hay conexión con MySQL."; $json["code"]=500;
    } else {
        try {
            $tipo = isset($data["tipo"]) ? $data["tipo"] : "";
            $meta = $this->metaCuenta($tipo);
            $tabla = $meta["tabla"]; $nombreCol = $meta["nombre"];
            $id = isset($data["id"]) ? (int)$data["id"] : 0;
            $cajaId = isset($data["caja_id"]) ? (int)$data["caja_id"] : 0;
            $token = $this->textoVenta($data,"solicitud_id",32);
            $metodo = $this->textoVenta($data,"metodo",20);
            $referencia = $this->textoVenta($data,"referencia",100);
            $notas = $this->textoVenta($data,"notas",500);
            $centavos = $this->centavosVenta(isset($data["monto"]) ? $data["monto"] : "");

            if ($id<=0 || !preg_match('/^[a-f0-9]{32}$/D',$token)) throw new InvalidArgumentException("Identificador de operación inválido.");
            if (!in_array($metodo,["EFECTIVO","TRANSFERENCIA"],true)) throw new InvalidArgumentException("Método de pago inválido.");
            if ($centavos===null || $centavos<=0) throw new InvalidArgumentException("Captura un importe válido.");
            if ($metodo==="EFECTIVO" && $cajaId<=0) throw new InvalidArgumentException("Selecciona una caja abierta.");
            if ($metodo==="TRANSFERENCIA" && $referencia==="") throw new InvalidArgumentException("Captura la referencia de la transferencia.");

            $stmt = $this->ejecutarSqlVenta(
    "SELECT id, account_type, account_id
     FROM account_settlements
     WHERE corp_id = ?
       AND request_token = ?
     LIMIT 1",
    "ss",
    [$this->corpClientes(), $token]
);
            $anterior = $stmt->get_result()->fetch_assoc(); $stmt->close();

            if ($anterior) {
                if ($anterior["account_type"]!==$tipo || (int)$anterior["account_id"]!==$id) throw new InvalidArgumentException("La solicitud ya pertenece a otra cuenta.");
                $json["status"]="ok"; $json["answer"]="Este pago ya estaba registrado; no se duplicó.";
                $json["results"]=["id"=>(int)$anterior["id"],"duplicado"=>true]; $json["code"]=200;
            } else {
                if (!$this->conn->begin_transaction()) throw new RuntimeException("No fue posible iniciar la transacción.");
                $transaccion = true;

                $relacion = $meta["relacion"];
                $stmt = $this->ejecutarSqlVenta(
    "SELECT id,
            `$nombreCol` AS nombre,
            total_amount,
            paid_amount,
            pending_amount,
            status,
            created_at,
            `$relacion` AS documento_id
     FROM `$tabla`
     WHERE corp_id = ?
       AND id=?
     FOR UPDATE",
    "si",
    [$this->corpClientes(), $id]
);
                $cuenta = $stmt->get_result()->fetch_assoc(); $stmt->close();
                if (!$cuenta) throw new InvalidArgumentException("La cuenta no existe.");
                if ($cuenta["status"]!=="PENDIENTE") throw new InvalidArgumentException("Esta cuenta ya está liquidada o cancelada.");

                $saldoAnterior = $this->centavosVenta($cuenta["pending_amount"]);
                $pagadoAnterior = $this->centavosVenta($cuenta["paid_amount"]);
                $totalCuenta = $this->centavosVenta($cuenta["total_amount"]);
                if ($saldoAnterior===null || $pagadoAnterior===null || $totalCuenta===null || $saldoAnterior+$pagadoAnterior!==$totalCuenta) throw new RuntimeException("Los importes de la cuenta son inconsistentes.");
                if ($centavos>$saldoAnterior) throw new InvalidArgumentException("El abono no puede superar el saldo pendiente.");

                if ($tipo==="COBRAR" && (int)$cuenta["documento_id"]>0) {
                    $stmt = $this->ejecutarSqlVenta("SELECT pending_amount FROM sales WHERE id=? AND corp_id=? AND eliminado=0 AND cancelado=0 FOR UPDATE", "is",[(int)$cuenta["documento_id"],$this->corpClientes()]);
                    $venta = $stmt->get_result()->fetch_assoc(); $stmt->close();
                    if (!$venta || $this->centavosVenta($venta["pending_amount"])!==$saldoAnterior) throw new RuntimeException("El saldo de la venta no coincide con su cuenta por cobrar.");
                }

                $idCajaMovimiento = $metodo==="EFECTIVO" ? $cajaId : null;
                $saldoCaja = null;
                if ($idCajaMovimiento!==null) {
                    $stmt = $this->ejecutarSqlVenta(
    "SELECT current_balance
     FROM cash_registers
     WHERE corp_id = ?
       AND id=?
       AND kind='CASH'
       AND is_active=1
     FOR UPDATE",
    "si",
    [$this->corpClientes(), $cajaId]
);
                    $caja = $stmt->get_result()->fetch_assoc(); $stmt->close();
                    if (!$caja) throw new InvalidArgumentException("La caja no está activa.");

                    $stmt = $this->ejecutarSqlVenta(
    "SELECT id FROM cash_shifts
     WHERE corp_id = ?
       AND cash_register_id=?
       AND status='ABIERTO'
     LIMIT 1 FOR UPDATE",
    "si",
    [$this->corpClientes(), $cajaId]
);
                    $turno = $stmt->get_result()->fetch_assoc(); $stmt->close();
                    if (!$turno) throw new InvalidArgumentException("Debes tener un turno abierto.");

                    $saldoCaja = $this->centavosVenta($caja["current_balance"]);
                    if ($saldoCaja===null) throw new RuntimeException("El saldo de caja es inválido.");
                    if ($tipo==="PAGAR" && $saldoCaja<$centavos) throw new InvalidArgumentException("No hay efectivo suficiente en la caja.");
                }

                $ahora = date("Y-m-d H:i:s");
                $fechaOperacion = $this->fechaOperacion($data, $idCajaMovimiento);
                
                if ($fechaOperacion < $cuenta["created_at"]) {
                    throw new InvalidArgumentException("El pago no puede tener una fecha anterior al registro de la deuda.");
                }

                $monto = number_format($centavos/100,2,".","");
                $saldoNuevo = number_format(($saldoAnterior-$centavos)/100,2,".","");
                $pagadoNuevo = number_format(($pagadoAnterior+$centavos)/100,2,".","");
                $estadoNuevo = $saldoAnterior===$centavos ? "PAGADO" : "PENDIENTE";
                $origen = $metodo==="EFECTIVO" ? "CAJA" : "BANCO";
                $movTipo = $tipo==="COBRAR" ? "ENTRADA" : "SALIDA";
                $notaMovimiento = $tipo==="COBRAR" ? "Abono a cuenta por cobrar" : "Pago de cuenta por pagar";
                $categoria = $tipo==="PAGAR" ? "PROVEEDORES" : null;

                $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO account_settlements (
        corp_id,
        account_type,
        account_id,
        amount,
        method,
        cash_register_id,
        reference,
        notes,
        user_id,
        request_token,
        created_at
    ) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
    "ssissississ",
    [
        $this->corpClientes(),
        $tipo,
        $id,
        $monto,
        $metodo,
        $idCajaMovimiento,
        $referencia,
        $notas,
        $this->usuarioOperador,
        $token,
        $fechaOperacion
    ]
);

                $stmt->close();
                $idAbono = (int)$this->conn->insert_id;
                $folio = ($tipo==="COBRAR" ? "CXC-" : "CXP-").str_pad((string)$idAbono,8,"0",STR_PAD_LEFT);
                $refMovimiento = $referencia!=="" ? $referencia : $folio;

                $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO account_moves (
        corp_id,
        `date`,`type`,`origin`,cash_register_id,
        user_reference_name,reference,amount,user_id,
        link_type,link_id,ticket_number,status,
        note,notes,created_at,updated_at,
        expense_category,request_token
    ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,
              'PAGADO',?,?,?,?,?,?)",
    "ssssisssisisssssss",
    [
        $this->corpClientes(),
        $fechaOperacion,
        $movTipo,
        $origen,
        $idCajaMovimiento,
        $cuenta["nombre"],
        $refMovimiento,
        $monto,
        $this->usuarioOperador,
        $tipo === "COBRAR" ? "CXC" : "CXP",
        $id,
        $folio,
        $notaMovimiento,
        $notas,
        $ahora,
        $ahora,
        $categoria,
        $token
    ]
);

$stmt->close();
                $idMovimiento = (int)$this->conn->insert_id;

               $stmt = $this->ejecutarSqlVenta(
    "UPDATE account_settlements
     SET account_move_id=?
     WHERE corp_id = ?
       AND id=?",
    "isi",
    [
        $idMovimiento,
        $this->corpClientes(),
        $idAbono
    ]
);

$stmt->close();
                //$stmt = $this->ejecutarSqlVenta("UPDATE `$tabla` SET paid_amount=?,pending_amount=?,status=?,updated_at=? WHERE id=?","ssssi",[$pagadoNuevo,$saldoNuevo,$estadoNuevo,$ahora,$id]);
                

                $stmt = $this->ejecutarSqlVenta(
    "UPDATE `$tabla`
     SET paid_amount = ?,
         status = ?,
         updated_at = ?
     WHERE corp_id = ?
       AND id = ?
       AND status = 'PENDIENTE'",
    "ssssi",
    [
        $pagadoNuevo,
        $estadoNuevo,
        $ahora,
        $this->corpClientes(),
        $id
    ]
);

                
                if ($stmt->affected_rows!==1) throw new RuntimeException("No fue posible actualizar la cuenta.");
                $stmt->close();

                if ($tipo==="COBRAR" && (int)$cuenta["documento_id"]>0) {
                    $stmt = $this->ejecutarSqlVenta("UPDATE sales SET pending_amount=?,updated_at=? WHERE id=? AND corp_id=? AND eliminado=0 AND cancelado=0", "ssis",[$saldoNuevo,$ahora,(int)$cuenta["documento_id"], $this->corpClientes()]);
                    if ($stmt->affected_rows!==1) throw new RuntimeException("No se actualizó el saldo de la venta.");
                    $stmt->close();
                }

                if ($idCajaMovimiento!==null) {
                    $flujo = $tipo==="COBRAR" ? "IN" : "OUT";
                    $descripcion = $notaMovimiento." ".$folio;
                    $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO cash_flows (
        corp_id,
        cash_register_id,user_id,amount,`type`,
        description,reference,created_at
    ) VALUES (?,?,?,?,?,?,?,?)",
    "siisssss",
    [
        $this->corpClientes(),
        $cajaId,
        $this->usuarioOperador,
        $monto,
        $flujo,
        $descripcion,
        $folio,
        $fechaOperacion
    ]
);

                    $stmt->close();

                    if ($tipo === "COBRAR") {
    $sqlCaja = "UPDATE cash_registers
                SET current_balance=current_balance+?,
                    updated_at=?
                WHERE corp_id = ?
                  AND id=?
                  AND kind='CASH'
                  AND is_active=1";

    $paramsCaja = [
        $monto,
        $ahora,
        $this->corpClientes(),
        $cajaId
    ];

    $tiposCaja = "sssi";

} else {
    $sqlCaja = "UPDATE cash_registers
                SET current_balance=current_balance-?,
                    updated_at=?
                WHERE corp_id = ?
                  AND id=?
                  AND kind='CASH'
                  AND is_active=1
                  AND current_balance>=?";

    $paramsCaja = [
        $monto,
        $ahora,
        $this->corpClientes(),
        $cajaId,
        $monto
    ];

    $tiposCaja = "sssis";
}
                    $stmt = $this->ejecutarSqlVenta($sqlCaja,$tiposCaja,$paramsCaja);
                    if ($stmt->affected_rows!==1) throw new RuntimeException("No fue posible actualizar la caja.");
                    $stmt->close();
                }

                if (!$this->conn->commit()) throw new RuntimeException("No fue posible confirmar la transacción.");
                $transaccion = false;
                $json["status"]="ok"; $json["answer"]=$tipo==="COBRAR" ? "Abono registrado correctamente." : "Pago registrado correctamente.";
                $json["results"]=["id"=>$idAbono,"folio"=>$folio,"saldo"=>$saldoNuevo,"estado"=>$estadoNuevo,"duplicado"=>false]; $json["code"]=200;
            }
        } catch (InvalidArgumentException $e) {
            if ($transaccion) $this->conn->rollback();
            $json["status"]="warning"; $json["answer"]=$e->getMessage(); $json["code"]=400;
        } catch (Throwable $e) {
    if ($transaccion) $this->conn->rollback();

    $json["status"] = "error";
    $json["answer"] = "No fue posible confirmar el pago. Reintenta con el mismo identificador para evitar duplicados.";
    $json["code"] = 500;

    if ((int)$e->getCode() === 1062 && $token !== "") {
        try {
            $stmt = $this->ejecutarSqlVenta(
    "SELECT id, account_type, account_id
     FROM account_settlements
     WHERE corp_id = ?
       AND request_token = ?
     LIMIT 1",
    "ss",
    [$this->corpClientes(), $token]
);

            $repetido = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($repetido && $repetido["account_type"] === $tipo &&
                (int)$repetido["account_id"] === $id) {
                $json["status"] = "ok";
                $json["answer"] = "El pago ya estaba registrado; no se duplicó.";
                $json["results"] = [
                    "id" => (int)$repetido["id"],
                    "duplicado" => true
                ];
                $json["code"] = 200;
            }
        } catch (Throwable $otroError) {
            // Se conserva la excepción original.
        }
    }

    if ($json["code"] === 500 &&
        defined("DEBUG_ABONOS") && DEBUG_ABONOS &&
        $this->roleId === 1) {

        $json["debug"] = [
            "funcion" => "registrarAbonoCuenta",
            "mensaje" => $e->getMessage(),
            "codigo" => $e->getCode(),
            "excepcion" => get_class($e),
            "archivo" => basename($e->getFile()),
            "linea" => $e->getLine(),
            "cuenta_id" => $id ?? null,
            "solicitud_id" => $token
        ];

        foreach ($e->getTrace() as $paso) {
            if (($paso["function"] ?? "") === "ejecutarSqlVenta") {
                $json["debug"]["linea_consulta"] = $paso["line"] ?? null;
                break;
            }
        }
    }
}
    }
    return $json;
}



    private function carteraAbonoGlobal($clienteId, $bloquear = false) {
        $corpId = $this->corpClientes();

        $stmt = $this->ejecutarSqlVenta(
            "SELECT id, nombre, apellido
             FROM clientes
             WHERE corp_id = ? AND id = ?
               AND tipo = '1' AND eliminado = 0
             LIMIT 1",
            "si",
            [$corpId, $clienteId]
        );

        $cliente = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$cliente) {
            throw new InvalidArgumentException(
                "El cliente no existe o no está activo."
            );
        }

        $nombre = trim(
            $cliente["nombre"] . " " . ($cliente["apellido"] ?? "")
        );

        $sql = "SELECT
                    r.id,
                    r.sale_id,
                    r.client_name,
                    r.created_at,
                    r.due_date,
                    r.total_amount,
                    r.paid_amount,
                    r.pending_amount,
                    COALESCE(
                        s.created_at, r.created_at
                    ) AS fecha_origen
                FROM receivables r
                LEFT JOIN sales s
                    ON s.corp_id = r.corp_id
                   AND s.id = r.sale_id
                WHERE r.corp_id = ?
                  AND r.client_id = ?
                  AND r.status = 'PENDIENTE'
                  AND r.pending_amount > 0
                  AND (
                      r.sale_id IS NULL
                      OR (
                          s.id IS NOT NULL
                          AND s.cliente_id = r.client_id
                          AND s.cancelado = 0
                          AND s.eliminado = 0
                      )
                  )

                
                ORDER BY
                    CASE
                        WHEN r.due_date IS NOT NULL
                             AND r.due_date < CURDATE()
                        THEN 0
                        WHEN r.due_date IS NOT NULL
                        THEN 1
                        ELSE 2
                    END,

                    r.due_date ASC,
                    COALESCE(
                        s.created_at, r.created_at
                    ) ASC,
                    r.id ASC";

        if ($bloquear) {
            $sql .= " FOR UPDATE";
        }

        $stmt = $this->ejecutarSqlVenta(
            $sql,
            "si",
            [$corpId, $clienteId]
        );

        $cuentas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $totalCentavos = 0;
        $datosFirma = [];

        foreach ($cuentas as $cuenta) {
            $saldo = $this->centavosVenta(
                $cuenta["pending_amount"]
            );

            $pagado = $this->centavosVenta(
                $cuenta["paid_amount"]
            );

            $total = $this->centavosVenta(
                $cuenta["total_amount"]
            );

            if (
                $saldo === null ||
                $pagado === null ||
                $total === null ||
                $saldo + $pagado !== $total
            ) {
                throw new RuntimeException(
                    "Hay una cuenta con importes inconsistentes."
                );
            }

            $totalCentavos += $saldo;

            $datosFirma[] = [
                (int)$cuenta["id"],
                (string)$cuenta["pending_amount"],
                (string)$cuenta["due_date"],
                (string)$cuenta["fecha_origen"]
            ];
        }

        return [
            "nombre" => $nombre,
            "cuentas" => $cuentas,
            "centavos" => $totalCentavos,
            "firma" => hash(
                "sha256",
                json_encode($datosFirma)
            )
        ];
    }


    public function getAbonoGlobalCliente($data = []) {
        if (!$this->conn) {
            return [
                "status" => "error",
                "code" => 500,
                "answer" => "No hay conexión con MySQL."
            ];
        }

        try {
            $clienteId = filter_var(
                $data["cliente_id"] ?? null,
                FILTER_VALIDATE_INT,
                ["options" => ["min_range" => 1]]
            );

            if ($clienteId === false) {
                throw new InvalidArgumentException(
                    "Selecciona un cliente válido."
                );
            }

            $cartera = $this->carteraAbonoGlobal($clienteId);
            $filas = [];

            foreach ($cartera["cuentas"] as $cuenta) {
                $filas[] = [
                    "id" => (int)$cuenta["id"],
                    "documento" => $cuenta["sale_id"],
                    "fecha_origen" => $cuenta["fecha_origen"],
                    "vencimiento" => $cuenta["due_date"],
                    "saldo" => $cuenta["pending_amount"]
                ];
            }

            return [
                "status" => "ok",
                "code" => 200,
                "answer" => "Cartera consultada correctamente.",
                "results" => [
                    "cliente_id" => $clienteId,
                    "nombre" => $cartera["nombre"],
                    "saldo_total" => number_format(
                        $cartera["centavos"] / 100,
                        2, ".", ""
                    ),
                    "firma" => $cartera["firma"],
                    "cuentas" => $filas
                ]
            ];

        } catch (InvalidArgumentException $e) {
            return [
                "status" => "warning",
                "code" => 400,
                "answer" => $e->getMessage()
            ];

        } catch (Throwable $e) {
            return [
                "status" => "error",
                "code" => 500,
                "answer" => "No fue posible consultar la cartera."
            ];
        }
    }

    public function registrarAbonoGlobalCliente($data = []) {
        if (!$this->conn) {
            return [
                "status" => "error",
                "code" => 500,
                "answer" => "No hay conexión con MySQL."
            ];
        }

        $transaccion = false;

        try {
            $clienteId = filter_var(
                $data["cliente_id"] ?? null,
                FILTER_VALIDATE_INT,
                ["options" => ["min_range" => 1]]
            );

            $token = $this->textoVenta(
                $data, "solicitud_id", 32
            );

            $firma = $this->textoVenta(
                $data, "firma", 64
            );

            $metodo = $this->textoVenta(
                $data, "metodo", 20
            );

            $referencia = $this->textoVenta(
                $data, "referencia", 100
            );

            $notas = $this->textoVenta(
                $data, "notas", 450
            );

            $centavos = $this->centavosVenta(
                $data["monto"] ?? ""
            );

            $cajaId = isset($data["caja_id"])
                ? (int)$data["caja_id"]
                : 0;

            if (
                $clienteId === false ||
                !preg_match('/^[a-f0-9]{32}$/D', $token) ||
                !preg_match('/^[a-f0-9]{64}$/D', $firma)
            ) {
                throw new InvalidArgumentException(
                    "Identificador de solicitud inválido."
                );
            }

            if ($centavos === null || $centavos <= 0) {
                throw new InvalidArgumentException(
                    "El abono debe ser mayor que cero."
                );
            }

            if (!in_array(
                $metodo,
                ["EFECTIVO", "TRANSFERENCIA"],
                true
            )) {
                throw new InvalidArgumentException(
                    "Método de cobro inválido."
                );
            }

            if ($metodo === "EFECTIVO" && $cajaId <= 0) {
                throw new InvalidArgumentException(
                    "Selecciona una caja abierta."
                );
            }

            if (
                $metodo === "TRANSFERENCIA" &&
                $referencia === ""
            ) {
                throw new InvalidArgumentException(
                    "Captura la referencia bancaria."
                );
            }

            if (!$this->conn->begin_transaction()) {
                throw new RuntimeException(
                    "No se inició la transacción."
                );
            }

            $transaccion = true;

            $stmt = $this->ejecutarSqlVenta(
    "SELECT id, amount, origin,
            cash_register_id, reference, note
     FROM account_moves
     WHERE corp_id = ?
       AND request_token = ?
     LIMIT 1 FOR UPDATE",
    "ss",
    [$this->corpClientes(), $token]
);

            $previo = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($previo) {
                $stmt = $this->ejecutarSqlVenta(
    "SELECT COUNT(*) AS n
     FROM account_settlements a
     INNER JOIN receivables r
         ON r.id = a.account_id
         AND r.corp_id = a.corp_id
     WHERE a.corp_id = ?
       AND a.account_move_id = ?
       AND a.account_type = 'COBRAR'
       AND r.client_id = ?",
    "sii",
    [
        $this->corpClientes(),
        (int)$previo["id"],
        $clienteId
    ]
);

                $coincide = (int)$stmt
                    ->get_result()
                    ->fetch_assoc()["n"];

                $stmt->close();

                if (
                    $coincide === 0 ||
                    $previo["note"] !== "Abono global de cliente" ||
                    $this->centavosVenta(
                        $previo["amount"]
                    ) !== $centavos ||
                    $previo["origin"] !== (
                        $metodo === "EFECTIVO" ? "CAJA" : "BANCO"
                    ) ||
                    (
                        $metodo === "EFECTIVO" &&
                        (int)$previo["cash_register_id"] !== $cajaId
                    ) ||
                    (
                        $metodo === "TRANSFERENCIA" &&
                        $previo["reference"] !== $referencia
                    )
                ) {
                    throw new InvalidArgumentException(
                        "Esta solicitud pertenece a otro cobro."
                    );
                }

                $this->conn->rollback();
                $transaccion = false;

                return [
                    "status" => "ok",
                    "code" => 200,
                    "answer" => "El cobro ya estaba registrado.",
                    "results" => [
                        "duplicado" => true,
                        "movimiento_id" => (int)$previo["id"]
                    ]
                ];
            }

            $cartera = $this->carteraAbonoGlobal(
                $clienteId,
                true
            );

            if (!hash_equals(
                $cartera["firma"],
                $firma
            )) {
                throw new InvalidArgumentException(
                    "Los saldos cambiaron. Revisa nuevamente " .
                    "la distribución del abono."
                );
            }

            if (
                !$cartera["cuentas"] ||
                $centavos > $cartera["centavos"]
            ) {
                throw new InvalidArgumentException(
                    "El abono supera la deuda disponible."
                );
            }

            $idCajaMovimiento = $metodo === "EFECTIVO"
                ? $cajaId
                : null;

            if ($idCajaMovimiento !== null) {
               $stmt = $this->ejecutarSqlVenta(
    "SELECT current_balance
     FROM cash_registers
     WHERE corp_id = ?
       AND id = ?
       AND kind = 'CASH'
       AND is_active = 1
     FOR UPDATE",
    "si",
    [$this->corpClientes(), $cajaId]
);

                $caja = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$caja) {
                    throw new InvalidArgumentException(
                        "La caja no está disponible."
                    );
                }

                $stmt = $this->ejecutarSqlVenta(
    "SELECT id FROM cash_shifts
     WHERE corp_id = ?
       AND cash_register_id = ?
       AND status = 'ABIERTO'
     LIMIT 1 FOR UPDATE",
    "si",
    [$this->corpClientes(), $cajaId]
);

                $turno = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$turno) {
                    throw new InvalidArgumentException(
                        "La caja no tiene turno abierto."
                    );
                }
            }

            $ahora = date("Y-m-d H:i:s");

            $fechaOperacion = $this->fechaOperacion(
                $data,
                $idCajaMovimiento
            );

            $restante = $centavos;
            $aplicaciones = [];

            foreach ($cartera["cuentas"] as $cuenta) {
                if ($restante === 0) {
                    break;
                }

                $saldo = $this->centavosVenta(
                    $cuenta["pending_amount"]
                );

                $aplicar = min($restante, $saldo);

                if (
                    $fechaOperacion < $cuenta["created_at"]
                ) {
                    throw new InvalidArgumentException(
                        "La fecha del cobro es anterior " .
                        "al registro de una de las cuentas."
                    );
                }

                $aplicaciones[] = [
                    "id" => (int)$cuenta["id"],
                    "sale_id" => (int)$cuenta["sale_id"],
                    "anterior" => $saldo,
                    "aplicar" => $aplicar,
                    "pagado" => $this->centavosVenta(
                        $cuenta["paid_amount"]
                    )
                ];

                $restante -= $aplicar;
            }

            if ($restante !== 0) {
                throw new RuntimeException(
                    "No se pudo distribuir el importe."
                );
            }

            $monto = number_format(
                $centavos / 100, 2, ".", ""
            );

            $folio = "CXCG-" . strtoupper(
                substr($token, 0, 10)
            );

            $refMovimiento = $referencia !== ""
                ? $referencia
                : $folio;

            $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO account_moves (
        corp_id,
        `date`, `type`, `origin`,
        cash_register_id, user_reference_name,
        reference, amount, user_id,
        link_type, link_id, ticket_number,
        status, note, notes,
        created_at, updated_at,
        expense_category, request_token
    ) VALUES (
        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
        'PAGADO', ?, ?, ?, ?, ?, ?
    )",
    "ssssisssisisssssss",
    [
        $this->corpClientes(),
        $fechaOperacion,
        "ENTRADA",
        $metodo === "EFECTIVO" ? "CAJA" : "BANCO",
        $idCajaMovimiento,
        $cartera["nombre"],
        $refMovimiento,
        $monto,
        $this->usuarioOperador,
        "CXC",
        $aplicaciones[0]["id"],
        $folio,
        "Abono global de cliente",
        $notas,
        $ahora,
        $ahora,
        null,
        $token
    ]
);

            $stmt->close();

            $movimientoId = (int)$this->conn->insert_id;
            $detalle = [];

            foreach ($aplicaciones as $aplicacion) {
                $abonado = number_format(
                    $aplicacion["aplicar"] / 100,
                    2, ".", ""
                );

                $saldoNuevo = number_format(
                    (
                        $aplicacion["anterior"] -
                        $aplicacion["aplicar"]
                    ) / 100,
                    2, ".", ""
                );

                $pagadoNuevo = number_format(
                    (
                        $aplicacion["pagado"] +
                        $aplicacion["aplicar"]
                    ) / 100,
                    2, ".", ""
                );

                $estadoNuevo = (
                    $aplicacion["aplicar"] ===
                    $aplicacion["anterior"]
                ) ? "PAGADO" : "PENDIENTE";

                $tokenCuenta = substr(
                    hash(
                        "sha256",
                        "CXC-GLOBAL|" . $token . "|" .
                        $aplicacion["id"]
                    ),
                    0,
                    32
                );

                $notaGrupo = "[GLOBAL " . $token . "] " . $notas;

                $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO account_settlements (
        corp_id,
        account_type,
        account_id,
        account_move_id,
        amount,
        method,
        cash_register_id,
        reference,
        notes,
        user_id,
        request_token,
        created_at
    ) VALUES (?,'COBRAR',?,?,?,?,?,?,?,?,?,?)",
    "siissississ",
    [
        $this->corpClientes(),
        $aplicacion["id"],
        $movimientoId,
        $abonado,
        $metodo,
        $idCajaMovimiento,
        $refMovimiento,
        $notaGrupo,
        $this->usuarioOperador,
        $tokenCuenta,
        $fechaOperacion
    ]
);

$stmt->close();

                $stmt = $this->ejecutarSqlVenta(
    "UPDATE receivables
     SET paid_amount = ?,
         status = ?,
         updated_at = ?
     WHERE corp_id = ?
       AND id = ?
       AND client_id = ?
       AND status = 'PENDIENTE'
       AND pending_amount = ?",
    "ssssiis",
    [
        $pagadoNuevo,
        $estadoNuevo,
        $ahora,
        $this->corpClientes(),
        $aplicacion["id"],
        $clienteId,
        number_format(
            $aplicacion["anterior"] / 100,
            2,
            ".",
            ""
        )
    ]
);
                if ($stmt->affected_rows !== 1) {
                    throw new RuntimeException(
                        "Cambió el saldo de un crédito."
                    );
                }

                $stmt->close();

                if ($aplicacion["sale_id"] > 0) {
                    $stmt = $this->ejecutarSqlVenta(
                        "SELECT pending_amount
                         FROM sales
                         WHERE id = ? AND corp_id = ?
                         AND cancelado=0 AND eliminado=0
                         FOR UPDATE",
                        "is",
                        [
                            $aplicacion["sale_id"],
                            $this->corpClientes()
                        ]
                    );

                    $venta = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (
                        !$venta ||
                        $this->centavosVenta(
                            $venta["pending_amount"]
                        ) !== $aplicacion["anterior"]
                    ) {
                        throw new RuntimeException(
                            "El saldo de la venta no coincide " .
                            "con el crédito."
                        );
                    }

                    $stmt = $this->ejecutarSqlVenta(
                        "UPDATE sales
                         SET pending_amount = ?,
                             updated_at = ?
                         WHERE id = ? AND corp_id = ?
                         AND cancelado=0 AND eliminado=0",
                        "ssis",
                        [
                            $saldoNuevo,
                            $ahora,
                            $aplicacion["sale_id"],
                            $this->corpClientes()
                        ]
                    );

                    if ($stmt->affected_rows !== 1) {
                        throw new RuntimeException(
                            "No se actualizó la venta."
                        );
                    }

                    $stmt->close();
                }

                $detalle[] = [
                    "credito_id" => $aplicacion["id"],
                    "aplicado" => $abonado,
                    "saldo" => $saldoNuevo,
                    "estado" => $estadoNuevo
                ];
            }

            if ($idCajaMovimiento !== null) {
                $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO cash_flows (
        corp_id,
        cash_register_id,
        user_id,
        amount,
        `type`,
        description,
        reference,
        created_at
    ) VALUES (?, ?, ?, ?, 'IN', ?, ?, ?)",
    "siissss",
    [
        $this->corpClientes(),
        $cajaId,
        $this->usuarioOperador,
        $monto,
        "Abono global a cliente",
        $folio,
        $fechaOperacion
    ]
);


                $stmt->close();

                $stmt = $this->ejecutarSqlVenta(
    "UPDATE cash_registers
     SET current_balance = current_balance + ?,
         updated_at = ?
     WHERE corp_id = ?
       AND id = ?
       AND kind = 'CASH'
       AND is_active = 1",
    "sssi",
    [
        $monto,
        $ahora,
        $this->corpClientes(),
        $cajaId
    ]
);
                if ($stmt->affected_rows !== 1) {
                    throw new RuntimeException(
                        "No fue posible actualizar la caja."
                    );
                }

                $stmt->close();
            }

            if (!$this->conn->commit()) {
                throw new RuntimeException(
                    "No se pudo confirmar el cobro."
                );
            }

            $transaccion = false;

            return [
                "status" => "ok",
                "code" => 200,
                "answer" => "Abono global registrado correctamente.",
                "results" => [
                    "duplicado" => false,
                    "movimiento_id" => $movimientoId,
                    "folio" => $folio,
                    "aplicaciones" => $detalle,
                    "saldo_total" => number_format(
                        (
                            $cartera["centavos"] -
                            $centavos
                        ) / 100,
                        2, ".", ""
                    )
                ]
            ];

        } catch (InvalidArgumentException $e) {
            if ($transaccion) {
                $this->conn->rollback();
            }

            return [
                "status" => "warning",
                "code" => 400,
                "answer" => $e->getMessage()
            ];

        } catch (Throwable $e) {
    if ($transaccion) {
        $this->conn->rollback();
    }

    $json = [
        "status" => "error",
        "code" => 500,
        "answer" => "No se pudo confirmar el abono global. Reintenta con el mismo identificador para evitar duplicados."
    ];

    if (defined("DEBUG_ABONOS") && DEBUG_ABONOS &&
        $this->roleId === 1) {

        $json["debug"] = [
            "funcion" => "registrarAbonoGlobalCliente",
            "mensaje" => $e->getMessage(),
            "codigo" => $e->getCode(),
            "excepcion" => get_class($e),
            "archivo" => basename($e->getFile()),
            "linea" => $e->getLine(),
            "cliente_id" => $clienteId ?? null,
            "solicitud_id" => $token ?? ""
        ];

        foreach ($e->getTrace() as $paso) {
            if (($paso["function"] ?? "") === "ejecutarSqlVenta") {
                $json["debug"]["linea_consulta"] = $paso["line"] ?? null;
                break;
            }
        }
    }

    return $json;
}
    }



    public function getPersonasCuentas($data = []) {
        if (!$this->conn) {
            return [
                "status" => "error",
                "code" => 500,
                "answer" => "No hay conexión con MySQL."
            ];
        }

        try {
            $tipo = $this->textoVenta($data, "tipo", 10);
            $meta = $this->metaCuenta($tipo);
            $buscar = $this->textoVenta($data, "buscar", 100);

            if ($tipo === "COBRAR") {
                $sql = "
                    SELECT
                        r.client_id AS cliente_id,
                        COALESCE(
                            MAX(NULLIF(
                                TRIM(CONCAT_WS(' ', c.nombre, c.apellido)),
                                ''
                            )),
                            MAX(r.client_name)
                        ) AS nombre,
                        COUNT(*) AS creditos,
                        COALESCE(SUM(r.total_amount), 0) AS total,
                        COALESCE(SUM(r.paid_amount), 0) AS abonado,
                        COALESCE(SUM(r.pending_amount), 0) AS pendiente,
                        SUM(
                            CASE
                                WHEN r.status = 'PENDIENTE'
                                    AND r.pending_amount > 0
                                    AND r.due_date < CURDATE()
                                THEN 1 ELSE 0
                            END
                        ) AS vencidos,
                        MIN(
                            CASE
                                WHEN r.status = 'PENDIENTE'
                                    AND r.pending_amount > 0
                                    AND r.due_date >= CURDATE()
                                THEN r.due_date
                            END
                        ) AS proximo_pago
                    FROM receivables r
                    LEFT JOIN clientes c
                        ON c.corp_id = r.corp_id
                       AND c.id = r.client_id
                    WHERE r.corp_id = ?
                      AND r.status <> 'CANCELADO'
                    GROUP BY
                        r.client_id,
                        CASE
                            WHEN r.client_id IS NULL THEN r.id
                            ELSE 0
                        END
                ";

                $tipos = "s";
                $params = [$this->corpClientes()];

                if ($buscar !== "") {
                    $sql .= "
                        HAVING nombre LIKE ?
                            OR CAST(cliente_id AS CHAR) = ?
                    ";

                    $tipos .= "ss";
                    $params[] = "%" . $buscar . "%";
                    $params[] = $buscar;
                }

            } else {
                $tabla = $meta["tabla"];
                $col = $meta["nombre"];

                $sql = "
                    SELECT
                        NULL AS cliente_id,
                        `$col` AS nombre,
                        COUNT(*) AS creditos,
                        COALESCE(SUM(total_amount), 0) AS total,
                        COALESCE(SUM(paid_amount), 0) AS abonado,
                        COALESCE(SUM(pending_amount), 0) AS pendiente,
                        SUM(
                            CASE
                                WHEN status = 'PENDIENTE'
                                    AND pending_amount > 0
                                    AND due_date < CURDATE()
                                THEN 1 ELSE 0
                            END
                        ) AS vencidos,
                        MIN(
                            CASE
                                WHEN status = 'PENDIENTE'
                                    AND pending_amount > 0
                                    AND due_date >= CURDATE()
                                THEN due_date
                            END
                        ) AS proximo_pago
                    FROM `$tabla`
                    WHERE corp_id = ?
                      AND status <> 'CANCELADO'
                ";

                $tipos = "s";
                $params = [$this->corpClientes()];

                if ($buscar !== "") {
                    $sql .= " AND `$col` LIKE ?";
                    $tipos .= "s";
                    $params[] = "%" . $buscar . "%";
                }

                $sql .= " GROUP BY `$col`";
            }

            $sql .= "
                ORDER BY pendiente DESC, nombre ASC
                LIMIT 200
            ";

            $stmt = $this->ejecutarSqlVenta(
                $sql,
                $tipos,
                $params
            );

            $personas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            return [
                "status" => "ok",
                "code" => 200,
                "answer" => "Personas consultadas.",
                "results" => [
                    "personas" => $personas
                ]
            ];

        } catch (InvalidArgumentException $e) {
            return [
                "status" => "warning",
                "code" => 400,
                "answer" => $e->getMessage()
            ];

        } catch (Throwable $e) {
         

            return [
                "status" => "error",
                "code" => 500,
                "answer" => "No fue posible consultar los deudores o proveedores.",
                'error' => $e->getMessage()
            ];
        }
    }

public function getAbonosCuentas($data = []) {
    $json = [];

    if (!$this->conn) {
        return [
            "status" => "error",
            "answer" => "No hay conexión con MySQL.",
            "code" => 500
        ];
    }

    try {
        $corp = $this->corpClientes();
        $tipo = $data["tipo"] ?? "";
        $meta = $this->metaCuenta($tipo);
        $tabla = $meta["tabla"];
        $col = $meta["nombre"];

        $buscar = $this->textoVenta($data, "buscar", 100);
        $inicio = $this->textoVenta($data, "fecha_inicio", 10);
        $fin = $this->textoVenta($data, "fecha_fin", 10);

        if ($inicio !== "" || $fin !== "") {
            $a = DateTime::createFromFormat("!Y-m-d", $inicio);
            $b = DateTime::createFromFormat("!Y-m-d", $fin);

            if (!$a || !$b ||
                $a->format("Y-m-d") !== $inicio ||
                $b->format("Y-m-d") !== $fin ||
                $inicio > $fin) {

                throw new InvalidArgumentException(
                    "El rango de fechas no es válido."
                );
            }
        }

        // ABONOS Y PAGOS REGISTRADOS

        $sql = "SELECT a.id, a.account_id, r.`$col` AS nombre,
                       a.amount, a.method, a.reference, a.created_at,
                       'REGISTRADO' AS origen
                FROM account_settlements a
                INNER JOIN `$tabla` r
                    ON r.corp_id = a.corp_id
                   AND r.id = a.account_id
                WHERE a.corp_id = ?
                  AND a.account_type = ?";

        $tipos = "ss";
        $params = [$corp, $tipo];

        if ($buscar !== "") {
            $sql .= " AND (
                r.`$col` LIKE ?
                OR COALESCE(a.reference, '') LIKE ?
                OR CAST(a.account_id AS CHAR) LIKE ?
            )";

            $patron = "%" . $buscar . "%";
            $tipos .= "sss";

            array_push($params, $patron, $patron, $patron);
        }

        if ($inicio !== "") {
            $sql .= " AND a.created_at >= ?
                      AND a.created_at < DATE_ADD(?, INTERVAL 1 DAY)";

            $tipos .= "ss";
            array_push($params, $inicio, $fin);
        }

        $sql .= " ORDER BY a.created_at DESC, a.id DESC LIMIT 200";

        $stmt = $this->ejecutarSqlVenta($sql, $tipos, $params);
        $movimientos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // ANTICIPOS INICIALES DE LAS VENTAS

        if ($tipo === "COBRAR") {
            $sql = "SELECT -CAST(s.id AS SIGNED) AS id,
                           r.id AS account_id,
                           r.client_name AS nombre,
                           s.initial_paid AS amount,
                           COALESCE(
    NULLIF(s.metodo_pago, ''),
    CASE
        WHEN s.cash_register_id IS NOT NULL
        THEN 'EFECTIVO'
        ELSE 'TRANSFERENCIA'
    END
) AS method,
                           COALESCE(
                               NULLIF(s.bank_reference, ''),
                               s.note_folio
                           ) AS reference,
                           s.created_at,
                           'INICIAL' AS origen
                    FROM receivables r
                    INNER JOIN sales s
                        ON s.corp_id = r.corp_id
                       AND s.id = r.sale_id
                    WHERE r.corp_id = ?
                      AND s.initial_paid > 0";

            $tipos = "s";
            $params = [$corp];

            if ($buscar !== "") {
                $sql .= " AND (
                    r.client_name LIKE ?
                    OR COALESCE(s.bank_reference, s.note_folio, '') LIKE ?
                    OR CAST(r.id AS CHAR) LIKE ?
                )";

                $patron = "%" . $buscar . "%";
                $tipos .= "sss";

                array_push($params, $patron, $patron, $patron);
            }

            if ($inicio !== "") {
                $sql .= " AND s.created_at >= ?
                          AND s.created_at < DATE_ADD(?, INTERVAL 1 DAY)";

                $tipos .= "ss";
                array_push($params, $inicio, $fin);
            }

            $sql .= " ORDER BY s.created_at DESC, s.id DESC LIMIT 200";

            $stmt = $this->ejecutarSqlVenta($sql, $tipos, $params);
            $iniciales = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            $movimientos = array_merge($movimientos, $iniciales);

            usort($movimientos, function($a, $b) {
                $orden = strcmp($b["created_at"], $a["created_at"]);

                return $orden !== 0
                    ? $orden
                    : ((int)$b["id"] <=> (int)$a["id"]);
            });

            $movimientos = array_slice($movimientos, 0, 200);
        }

        $json = [
            "status" => "ok",
            "answer" => "Abonos y pagos consultados.",
            "results" => [
                "movimientos" => $movimientos
            ],
            "code" => 200
        ];

    } catch (InvalidArgumentException $e) {
        $json = [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 400
        ];

    } catch (Throwable $e) {
        $json = [
            "status" => "error",
            "answer" => "No fue posible consultar los abonos o pagos.",
            "code" => 500
        ];
    }

    return $json;
}

public function generarDocumentosNotaVenta($data) {
    $json=[]; $transaccion=false; $firmaTmp=''; $creados=[];
    if (!$this->conn) return ['status'=>'error','answer'=>'Sin conexión con MySQL.','code'=>500];

    try {
        $id=isset($data['id'])?(int)$data['id']:0;
        $formato=$this->textoVenta($data,'formato',12);
        $fuente=$this->textoVenta($data,'firma_tipo',15);

        if ($id<=0 || !in_array($formato,['COMPACTA','CORPORATIVA','AMBAS'],true)) {
            throw new InvalidArgumentException('Selecciona documentos válidos.');
        }
        if (!in_array($fuente,['PREDEFINIDA','DIBUJADA'],true)) {
            throw new InvalidArgumentException('Selecciona una firma válida.');
        }

        $nombre=$fuente==='PREDEFINIDA'
            ? 'C. HERMINIO PEREZ BERNABE'
            : $this->textoVenta($data,'firmante',100);

        if ($nombre==='') throw new InvalidArgumentException('Indica el nombre de quien firma.');

        if (!$this->conn->begin_transaction()) {
            throw new RuntimeException('No se pudo iniciar la operación.');
        }
        $transaccion=true;

        $corp = $this->corpClientes();

        $stmt = $this->ejecutarSqlVenta(
            "SELECT document_signature_png, document_signer, document_signature_source
             FROM sales
             WHERE id=? AND corp_id=? AND sale_kind='NOTA'
             AND cancelado=0 AND eliminado=0
             FOR UPDATE",
            "is", [$id, $corp]
        );

        $guardada = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$guardada) {
            throw new InvalidArgumentException("La venta ya no existe.");
        }

        $venta = $this->getDatosNotaVentaPdf($id);

        if (!$venta || empty($venta["items"])) {
            throw new InvalidArgumentException("No se encontró la venta o sus conceptos.");
        }

        $firmaExistia=$guardada['document_signature_png']!==null
            && $guardada['document_signature_png']!=='';

        if ($firmaExistia) {
            $png=$guardada['document_signature_png'];
            $nombre=$guardada['document_signer'];
        } else {
            if ($fuente==='PREDEFINIDA') {
                $rutaFirma=__DIR__.'/../recursos/firma.png';
                if (!is_file($rutaFirma)) {
                    throw new RuntimeException('Falta recursos/firma.png.');
                }
                $png=file_get_contents($rutaFirma);
            } else {
                $entrada=isset($data['firma_png'])?(string)$data['firma_png']:'';
                if (strlen($entrada)>480000 ||
                    !preg_match('~^data:image/png;base64,([A-Za-z0-9+/=]+)$~D',$entrada,$m)) {
                    throw new InvalidArgumentException('La firma dibujada no tiene un formato válido.');
                }
                $png=base64_decode($m[1],true);
            }

            if (!is_string($png) || strlen($png)<70 ||
                strlen($png)>($fuente==='PREDEFINIDA'?1500000:350000)) {
                throw new InvalidArgumentException('La firma supera el tamaño permitido o es inválida.');
            }

            $info=@getimagesizefromstring($png);
            if (!$info || $info['mime']!=='image/png' ||
                $info[0]>4000 || $info[1]>1400 ||
                $info[0]<1 || $info[1]<1) {
                throw new InvalidArgumentException('La firma debe ser una imagen PNG válida.');
            }

            $stmt = $this->ejecutarSqlVenta(
                "UPDATE sales SET document_signature_png=?,
                    document_signer=?, document_signature_source=?,
                    document_signed_at=NOW()
                 WHERE id=? AND corp_id=?",
                "sssis", [$png, $nombre, $fuente, $id, $corp]
            );
            $stmt->close();
        }

        if (!$this->conn->commit()) throw new RuntimeException('No se pudo confirmar la firma.');
        $transaccion=false;

        $firmaTmp=tempnam(sys_get_temp_dir(),'firma_nv_');
        if (!$firmaTmp || file_put_contents($firmaTmp,$png)===false) {
            throw new RuntimeException('No se pudo preparar la imagen de la firma.');
        }

        $archivos=[];

        if ($formato==='COMPACTA' || $formato==='AMBAS') {
            $pdf=new notaVenta();
            $archivo=$pdf->generarArchivo($venta,$firmaTmp);
            $creados[]=$archivo['ruta_fisica'];
            $archivos[]=[
                'tipo'=>'COMPACTA',
                'archivo'=>$archivo['ruta_web'],
                'nombre'=>$archivo['nombre']
            ];
        }

        if ($formato==='CORPORATIVA' || $formato==='AMBAS') {
            $pdf=new notaVentaCompleta($venta,$firmaTmp,$nombre);
            $archivo=$pdf->generarArchivo();
            $creados[]=$archivo['ruta_fisica'];
            $archivos[]=[
                'tipo'=>'CORPORATIVA',
                'archivo'=>$archivo['ruta_web'],
                'nombre'=>$archivo['nombre']
            ];
        }

        $json=[
            'status'=>'ok',
            'answer'=>'Documentos generados correctamente.',
            'results'=>[
                'archivos'=>$archivos,
                'folio'=>$venta['note_folio'],
                'firma_reutilizada'=>$firmaExistia
            ],
            'code'=>200
        ];

    } catch (InvalidArgumentException $e) {
        if ($transaccion) $this->conn->rollback();
        $json=['status'=>'warning','answer'=>$e->getMessage(),'code'=>400];

    } catch (Throwable $e) {
        if ($transaccion) $this->conn->rollback();
        foreach ($creados as $ruta) @unlink($ruta);
      
        $json=[
            'status'=>'error',
            'answer'=>'No se pudieron generar los PDF. Los importes de la venta permanecen intactos.',
            'code'=>500
        ];

    } finally {
        if ($firmaTmp && is_file($firmaTmp)) @unlink($firmaTmp);
    }
    return $json;
}


public function generarConcentradoCxc($data) {
    $json = [];
    if (!$this->conn) return ['status'=>'error','answer'=>'Sin conexión a MySQL.','code'=>500];

    try {
        $corp = $this->corpClientes();

        $id = isset($data['id']) ? (int)$data['id'] : 0;
        $agrupar = isset($data['agrupar']) && (string)$data['agrupar']==='1';
        if ($id<=0) throw new InvalidArgumentException('Selecciona una cuenta válida.');

        $stmt = $this->ejecutarSqlVenta(
            "SELECT id, client_id, client_name
             FROM receivables
             WHERE corp_id = ?
               AND id = ?
             LIMIT 1",
            "si",
            [$corp, $id]
        );

        $origen=$stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$origen) throw new InvalidArgumentException('No se encontró la cuenta.');

        $where='r.id=?'; $tipos='i'; $params=[$id];

        if ($agrupar) {
            $clienteId = (int)$origen["client_id"];

            if ($clienteId <= 0) {
                throw new InvalidArgumentException(
                    "Este crédito no tiene un cliente vinculado. " .
                    "Asígnale un cliente antes de generar su concentrado."
                );
            }

            $where = "r.client_id = ?";
            $tipos = "i";
            $params = [$clienteId];
        }

        $sql = "SELECT r.id, r.sale_id, r.description,
                       r.document_reference, r.total_amount,
                       r.paid_amount, r.pending_amount,
                       r.created_at AS fecha_cuenta,
                       s.note_folio, s.created_at AS fecha_venta,
                       s.sale_kind
                FROM receivables r
                LEFT JOIN sales s
                    ON s.corp_id = r.corp_id
                   AND s.id = r.sale_id
                WHERE r.corp_id = ?
                  AND ($where)
                  AND r.status = 'PENDIENTE'
                  AND r.pending_amount > 0
                ORDER BY COALESCE(s.created_at, r.created_at), r.id
                LIMIT 151";

        $stmt = $this->ejecutarSqlVenta(
            $sql,
            "s" . $tipos,
            array_merge([$corp], $params)
        );
        $cuentas=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (!$cuentas) throw new InvalidArgumentException('No hay saldos pendientes para este reporte.');
        if (count($cuentas)>150) throw new InvalidArgumentException('El concentrado supera 150 cuentas. Se necesita dividirlo por periodos.');

        $ids=[]; $indices=[]; $total=0; $abonado=0; $pendiente=0; $fechas=[];

        foreach ($cuentas as $k=>&$c) {
            if ((int)$c['sale_id']>0 && $c['sale_kind']!=='NOTA') {
                throw new RuntimeException('Existe una cuenta vinculada a una venta sin nota.');
            }

            $c['items']=[];
            $c['folio']=$c['note_folio'] ?: ($c['document_reference'] ?: 'CXC-'.$c['id']);
            $c['fecha']=$c['fecha_venta'] ?: $c['fecha_cuenta'];
            $fechas[]=substr($c['fecha'],0,10);

            $original=$this->centavosVenta($c['total_amount']);
            $pagado=$this->centavosVenta($c['paid_amount']);
            $saldo=$this->centavosVenta($c['pending_amount']);
            if ($original===null || $pagado===null || $saldo===null ||
                $original-$pagado!==$saldo) {
                throw new RuntimeException('La cuenta '.$c['id'].' tiene importes inconsistentes.');
            }
            $total+=$original;
            $abonado+=$pagado;
            $pendiente+=$saldo;

            if ((int)$c['sale_id']>0) {
                $idVenta=(int)$c['sale_id'];
                if (isset($indices[$idVenta])) {
                    throw new RuntimeException('Hay cuentas duplicadas para la venta '.$idVenta);
                }
                $ids[]=$idVenta;
                $indices[$idVenta]=$k;
            }
        }
        unset($c);

        if ($ids) {
            $marcas=implode(',',array_fill(0,count($ids),'?'));
            /*$stmt=$this->ejecutarSqlVenta(
                "SELECT sale_id,product_id,manual_name,manual_code,quantity,price,total
                 FROM sale_items WHERE sale_id IN ($marcas) ORDER BY sale_id,id",
                str_repeat('i',count($ids)),$ids
            );*/

            $stmt = $this->ejecutarSqlVenta(
                "SELECT si.sale_id, si.product_id, si.manual_name,
                        si.manual_code, si.quantity, si.price, si.total,
                        COALESCE(
                            NULLIF(TRIM(si.unit_code), ''),
                            NULLIF(TRIM(p_id.unit), ''),
                            p_codigo.unit,
                            '-'
                        ) AS unidad
                 FROM sale_items si
                 INNER JOIN sales s
                    ON s.corp_id = si.corp_id
                   AND s.id = si.sale_id
                   AND s.corp_id = ?
                 LEFT JOIN products p_id
                    ON p_id.id = si.product_id
                    AND p_id.corp_id = s.corp_id
                 LEFT JOIN (
                    SELECT corp_id, code,
                           MAX(NULLIF(TRIM(unit), '')) AS unit
                    FROM products
                    WHERE code IS NOT NULL AND code <> ''
                    GROUP BY corp_id, code
                    HAVING COUNT(*) = 1
                 ) p_codigo
                    ON p_codigo.code = si.manual_code
                    AND p_codigo.corp_id = s.corp_id
                 WHERE si.sale_id IN ($marcas)
                 ORDER BY si.sale_id, si.id",
                's' . str_repeat('i', count($ids)),
                array_merge([$this->corpClientes()], $ids)
            );

            $filas=$stmt->get_result();

            while ($item=$filas->fetch_assoc()) {
                if (!$item['manual_name']) {
                    $item['manual_name']=(int)$item['product_id']>0
                        ? 'Artículo #'.$item['product_id']
                        : 'Artículo sin descripción';
                }
                $cuentas[$indices[(int)$item['sale_id']]]['items'][]=$item;
            }
            $stmt->close();
        }

        foreach ($cuentas as &$c) {
            if (!$c['items']) {
                $c['items'][]=[
                    'manual_name'=>$c['description'] ?: 'Cuenta sin desglose de artículos',
                    'manual_code'=>'',
                    'quantity'=>null,
                    'price'=>null,
                    'total'=>$c['total_amount'],
                    'unidad'=>'-',
                ];
            }
        }
        unset($c);

        sort($fechas);

        $datos=[
            'cliente'=>$origen['client_name'],
            'cuentas'=>$cuentas,
            'desde'=>$fechas[0],
            'hasta'=>$fechas[count($fechas)-1],
            'total'=>$total/100,
            'abonado'=>$abonado/100,
            'pendiente'=>$pendiente/100
        ];

        $pdf=new reporteCxcSanMartinPdf($datos);
        $archivo=$pdf->generarArchivo();

        $json=[
            'status'=>'ok',
            'answer'=>'Concentrado generado correctamente.',
            'code'=>200,
            'results'=>[
                'archivo'=>$archivo['ruta_web'],
                'nombre'=>$archivo['nombre'],
                'cuentas'=>count($cuentas),
                'pendiente'=>$datos['pendiente']
            ]
        ];

    } catch (InvalidArgumentException $e) {
        $json=['status'=>'warning','answer'=>$e->getMessage(),'code'=>400];
    } catch (Throwable $e) {
        
        $json=['status'=>'error','answer'=>'No fue posible generar el concentrado.','code'=>500];
    }
    return $json;
}


public function generarTicketVenta($data) {
    $json = [];

    if (!$this->conn) {
        $json["status"] = "error";
        $json["answer"] = "No hay conexión con MySQL.";
        $json["code"] = 500;
    } else {
        try {
            $idTexto = isset($data["id"]) && is_scalar($data["id"]) ? (string)$data["id"] : "";
            $anchoTexto = isset($data["ancho"]) && is_scalar($data["ancho"]) ? (string)$data["ancho"] : "";

            if (!ctype_digit($idTexto) || (int)$idTexto <= 0 || !in_array($anchoTexto, ["58", "80"], true)) {
                throw new InvalidArgumentException("Selecciona una venta y un ancho de 58 u 80 mm.");
            }

            $id = (int)$idTexto;
            $ancho = (int)$anchoTexto;

            $corp = $this->corpClientes();

            $formato = $data["formato"] ?? "PDF";

            if (!in_array($formato, ["PDF", "DATOS"], true)) {

                throw new InvalidArgumentException(
                    "El formato del ticket no es válido."
                );

            }

            $stmt = $this->ejecutarSqlVenta(
                "SELECT s.id,s.sale_kind,s.note_folio,s.ticket_barcode, s.qr_token,
                        s.client_name,s.client_address,s.client_phone,s.seller_name,
                        s.payment_method,
s.tipo_pago,
s.metodo_pago,
s.bank_reference,
s.total_amount,
                        s.initial_paid,s.pending_amount,s.created_at,
                        (
    SELECT r.pending_amount
    FROM receivables r
    WHERE r.sale_id = s.id
      AND r.corp_id = s.corp_id
    ORDER BY r.id DESC
    LIMIT 1
) AS saldo_cuenta
                FROM sales s
                WHERE s.id=? AND s.corp_id=?
                AND s.sale_kind IN ('NOTA','RAPIDA')
                AND s.cancelado=0 AND s.eliminado=0
                LIMIT 1",
                "is",
                [$id,$corp]
            );

            $venta = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$venta) {
                throw new DomainException("No existe una venta válida con ese ID.");
            }

            $stmt = $this->ejecutarSqlVenta(
                "SELECT si.quantity,si.price,si.total,si.manual_code,
                        COALESCE(
                            NULLIF(TRIM(si.manual_name),''),
                            NULLIF(TRIM(p_id.name),''),
                            'ARTICULO'
                        ) AS descripcion,
                        
COALESCE(
    NULLIF(TRIM(si.unit_code),''),
    NULLIF(TRIM(p_id.unit),''),
    NULLIF(TRIM(pc.unit),''),
    '-'
) AS unidad

                 FROM sale_items si
INNER JOIN sales s
    ON s.id = si.sale_id
    AND s.corp_id = si.corp_id
    AND s.corp_id = ?
                 LEFT JOIN products p_id
                 ON p_id.id=si.product_id AND p_id.corp_id=s.corp_id
                 LEFT JOIN (
                 SELECT corp_id,code,MAX(unit) AS unit
                 FROM products
                 WHERE code IS NOT NULL AND code<>''
                 GROUP BY corp_id,code
                 HAVING COUNT(*)=1
                 ) pc ON pc.code=si.manual_code AND pc.corp_id=s.corp_id
                 WHERE si.sale_id=?
                 ORDER BY si.id",
                 "si",
                 [$corp,$id]
            );

            $articulos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            if (!$articulos) {
                throw new DomainException("La venta no contiene artículos para imprimir.");
            }

            //$venta["saldo_ticket"] = $venta["saldo_cuenta"] !== null ? $venta["saldo_cuenta"] : $venta["pending_amount"];

            $venta["saldo_ticket"] =
    $venta["saldo_cuenta"] !== null

        ? $venta["saldo_cuenta"]
        : $venta["pending_amount"];

// CALCULAR EL IMPORTE TOTAL ABONADO

$totalCentavos = $this->centavosVenta(
    $venta["total_amount"]
);

$saldoCentavos = $this->centavosVenta(
    $venta["saldo_ticket"]
);

$venta["pagado_total"] = (
    $totalCentavos !== null &&
    $saldoCentavos !== null &&
    $saldoCentavos <= $totalCentavos
)
    ? number_format(
        ($totalCentavos - $saldoCentavos) / 100,
        2,
        ".",
        ""
    )
    : null;

// PREPARAR LA INFORMACIÓN DEL PAGO

$venta = $this->prepararPagoDocumentoVenta(
    $venta
);

            $venta["qr_url"] = $this->obtenerUrlQRVenta($venta, $corp);

            unset($venta["qr_token"]);

            // DATOS PARA IMPRESIÓN TÉRMICA DIRECTA

            if ($formato === "DATOS") {

                $fecha = strtotime(
                    (string)$venta["created_at"]
                );

                $venta["fecha_ticket"] = $fecha !== false
                    ? date("d/m/Y H:i", $fecha)
                    : "No disponible";

                $venta["fecha_consulta"] = date("d/m/Y H:i");

                // LOGOTIPO CORPORATIVO

                $logoBase64 = null;

                if (($data["logo"] ?? "") === "1") {

                    $rutaLogo = __DIR__ . "/../recursos/logo.png";

                    if (is_file($rutaLogo) && is_readable($rutaLogo)) {

                        $tamanoLogo = filesize($rutaLogo);

                        if (
                            $tamanoLogo !== false &&
                            $tamanoLogo > 0 &&
                            $tamanoLogo <= 1048576
                        ) {

                            $contenidoLogo = @file_get_contents(
                                $rutaLogo
                            );

                            if (
                                is_string($contenidoLogo) &&
                                $contenidoLogo !== ""
                            ) {

                                $logoBase64 = base64_encode(
                                    $contenidoLogo
                                );

                            }

                        }

                    }

                }

                                // GENERAR EL MISMO QR DEL TICKET PDF

                $qr = new QR();

                $archivoQR = $qr->generarArchivoTemporal(
                    $venta["qr_url"],
                    600,
                    true
                );

                try {

                    $contenidoQR = @file_get_contents(
                        $archivoQR
                    );

                    if (
                        !is_string($contenidoQR) ||
                        $contenidoQR === ""
                    ) {

                        throw new RuntimeException(
                            "No fue posible generar el código QR."
                        );

                    }

                    $qrBase64 = base64_encode(
                        $contenidoQR
                    );

                } finally {

                    @unlink($archivoQR);

                }

                $json["status"] = "ok";
                $json["answer"] = "Datos del ticket disponibles.";
                $json["code"] = 200;

                $json["results"] = [
                    "id" => $id,
                    "ancho" => $ancho,
                    "venta" => $venta,
                    "articulos" => $articulos,
                    "logo_base64" => $logoBase64,
                    "qr_base64" => $qrBase64
                ];

                return $json;

            }

            // GENERACIÓN DEL TICKET PDF

            $pdf = new ticketVentaTermico($venta, $articulos, $ancho);
            $archivo = $pdf->generarArchivo();

            $json["status"] = "ok";
            $json["answer"] = "Ticket generado correctamente.";
            $json["results"] = [
    "id" => $id,
    "ancho" => $ancho,
    "alto_mm" => $archivo["alto_mm"],
    "nombre" => $archivo["nombre"],
    "archivo" => $archivo["ruta_web"]
];
            $json["code"] = 200;

        } catch (InvalidArgumentException $e) {
            $json["status"] = "warning";
            $json["answer"] = $e->getMessage();
            $json["code"] = 400;

        } catch (DomainException $e) {
            $json["status"] = "warning";
            $json["answer"] = $e->getMessage();
            $json["code"] = 404;

        } catch (Throwable $e) {
            

            $json["status"] = "error";
            $json["answer"] = "No fue posible generar el ticket.";
            $json["code"] = 500;
        }
    }

    return $json;
}

//Nuevas funciones
private function enteroCosteo($valor, int $decimales): int {
    if (!is_string($valor) && !is_int($valor)) {
        throw new InvalidArgumentException('Importe numérico inválido.');
    }

    $valor = trim((string)$valor);

    if (!preg_match('/^\d{1,8}(?:\.\d{1,' . $decimales . '})?$/D', $valor)) {
        throw new InvalidArgumentException(
            'Revisa los números; utiliza punto decimal y valores no negativos.'
        );
    }

    $partes = explode('.', $valor, 2);
    $escala = 10 ** $decimales;

    return ((int)$partes[0] * $escala) +
        (int)str_pad($partes[1] ?? '', $decimales, '0');
}


private function corpCosteo(): string {
    return $this->corpClientes();
}

private function filasCosteo(string $sql, array $valores = []): array {
    $stmt = $this->ejecutarSqlVenta($sql, str_repeat('s', count($valores)), $valores);
    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $filas;
}

private function filaCosteo(string $sql, array $valores = []): ?array {
    return $this->filasCosteo($sql, $valores)[0] ?? null;
}

private function idCosteo(array $d, string $campo, bool $aceptaCero = false): int {
    $id = filter_var($d[$campo] ?? null, FILTER_VALIDATE_INT,
        ['options'=>['min_range'=>$aceptaCero ? 0 : 1,'max_range'=>4294967295]]);
    if ($id === false || $id === null) throw new InvalidArgumentException('Selecciona un valor válido: '.$campo.'.');
    return $id;
}

private function precioVigenteCosteo(string $corp, int $material, int $presentacion, int $lista, int $destino): ?array {
    return $this->filaCosteo('SELECT h.* FROM materiales_precios_historial h
        JOIN materiales_costeo m ON m.corp_id=h.corp_id AND m.id=h.material_id
        JOIN materiales_presentaciones p ON p.corp_id=h.corp_id AND p.id=h.presentacion_id AND p.material_id=m.id
        JOIN listas_precios_costeo l ON l.corp_id=h.corp_id AND l.id=h.lista_id
        WHERE h.corp_id=? AND h.material_id=? AND h.presentacion_id=? AND h.lista_id=? AND h.destino_id=?
            AND h.activo=1 AND h.eliminado=0 AND h.fecha_vigencia<=NOW()
            AND m.activo=1 AND m.eliminado=0 AND p.activo=1 AND p.eliminado=0 AND p.permite_venta=1 AND l.activo=1 AND l.eliminado=0
            AND p.factor_numerador=h.factor_numerador AND p.factor_denominador=h.factor_denominador
        ORDER BY h.fecha_vigencia DESC,h.id DESC LIMIT 1',[$corp,$material,$presentacion,$lista,$destino]);
}

private function perfilMaterialCosteo(string $corp, int $material): string {
    $r = $this->filaCosteo(
        "SELECT m.grupo_flete,c.perfil_presentacion
         FROM materiales_costeo m
         LEFT JOIN products p
             ON p.corp_id=m.corp_id AND p.id=m.producto_id
             AND p.eliminado=0
         LEFT JOIN categorias c
             ON c.corp_id=p.corp_id AND c.id=p.categoria_id
             AND c.tipo=1 AND c.eliminado=0
         WHERE m.corp_id=? AND m.id=? AND m.eliminado=0
         LIMIT 1",
        [$corp,$material]
    );

    if (!$r) throw new InvalidArgumentException("Material no disponible.");

    if (!empty($r["perfil_presentacion"])) return $r["perfil_presentacion"];

    // COMPATIBILIDAD CON MATERIALES ANTERIORES
    return match ($r["grupo_flete"]) {
        "PETREO" => "PETREO",
        "BLOCK","BLOCK_PESADO","TABIQUE_LIGERO","LADRILLO" => "MAMPOSTERIA",
        "CEMENTO" => "CEMENTO",
        default => "NORMAL"
    };
}

private function presentacionPermitida(string $perfil, string $codigo): bool {
    return match ($perfil) {
        "PETREO" => (bool)preg_match(
            '/^(BOTE|M3|VOLTEO_[2-7]|TORTON_14|GONDOLA_30)$/D', $codigo
        ),
        "MAMPOSTERIA" => in_array($codigo, ["PZA","MILLAR"],true),
        "CEMENTO" => (bool)preg_match('/^(KG|TON|BULTO_[1-9][0-9]{0,3})$/D',$codigo),
        "VARILLA" => in_array($codigo,["PZA","TON"],true),
        "ALAMBRE" => in_array($codigo,["KG","BOBINA"],true),
        "NORMAL" => true,
        default => false
    };
}

private function calcularAdquisicionMaterial(array $d): array {
    $v = [];

    foreach ([
        "precio_compra", "cantidad_compra",
        "precio_combustible", "litros",
        "casetas", "gastos_operador", "sueldo",
        "flete_base", "utilidad_publico", "utilidad_mayorista"
    ] as $campo) {
        $v[$campo] = $this->enteroCosteo($d[$campo] ?? "0",2);

        if ($v[$campo] > 100000000) {
            throw new InvalidArgumentException("Importe fuera de rango: ".$campo);
        }
    }

    if ($v["cantidad_compra"] <= 0 || $v["precio_compra"] <= 0) {
        throw new InvalidArgumentException(
            "Indica el precio y la cantidad comprada."
        );
    }

    if ($v["utilidad_publico"] > 20000 || $v["utilidad_mayorista"] > 20000) {
        throw new InvalidArgumentException("El incremento máximo permitido es 200%.");
    }

    $factor = $this->enteroCosteo($d["factor_compra"] ?? "1",4) / 10000;

    if ($factor <= 0) {
        throw new InvalidArgumentException("La equivalencia de compra no es válida.");
    }

    $cantidadBase = ($v["cantidad_compra"]/100) * $factor;

    $material = intdiv($v["precio_compra"]*$v["cantidad_compra"]+50,100);
    $combustible = intdiv($v["precio_combustible"]*$v["litros"]+50,100);

    $agregados = $combustible+$v["casetas"]+$v["gastos_operador"]+$v["sueldo"];
    $flete = $v["flete_base"]+$agregados;
    $total = $material+$flete;

    $costo = ($total/100)/$cantidadBase;

    $utilidadPublico = $costo*($v["utilidad_publico"]/10000);
    $utilidadMayorista = $costo*($v["utilidad_mayorista"]/10000);

    $publico = round($costo+$utilidadPublico,2,PHP_ROUND_HALF_UP);
    $mayorista = round($costo+$utilidadMayorista,2,PHP_ROUND_HALF_UP);

    if ($publico <= 0 || $mayorista <= 0 || max($publico,$mayorista)>1000000) {
        throw new InvalidArgumentException("Los precios calculados están fuera de rango.");
    }

    $mxn = static fn($n) => number_format($n,2,".","");

    return [
        "cantidad_base"=>number_format($cantidadBase,8,".",""),
        "total_material"=>$mxn($material/100),
        "total_combustible"=>$mxn($combustible/100),
        "total_agregados"=>$mxn($agregados/100),
        "total_flete"=>$mxn($flete/100),
        "total_inversion"=>$mxn($total/100),
        "costo_unitario"=>number_format($costo,8,".",""),
        "utilidad_publico"=>$mxn($utilidadPublico),
        "utilidad_mayorista"=>$mxn($utilidadMayorista),
        "precio_publico"=>$mxn($publico),
        "precio_mayorista"=>$mxn($mayorista)
    ];
}

private function generarPresentacionesCosteo(string $corp, array $d): void {
    $material = $this->idCosteo($d,'material_id');
                $m = $this->filaCosteo('SELECT unidad,grupo_flete FROM materiales_costeo WHERE corp_id=? AND id=? AND activo=1 AND eliminado=0',[$corp,$material]);
                if (!$m) throw new InvalidArgumentException('Material no disponible.');

                $perfil = $this->perfilMaterialCosteo($corp,$material);

                if ($perfil === 'PETREO' && $m['unidad'] === 'M3') {
                    $pres = [['BOTE','Bote',1,45,0,0,1],['M3','Metro cúbico',1,1,0,0,0]];
                    for ($i=2;$i<=7;$i++) $pres[] = ['VOLTEO_'.$i,'Volteo de '.$i.' m³',$i,1,(int)($i===7),1,1];
                    $pres[] = ['TORTON_14','Torton de 14 m³',14,1,1,1,1];
                    $pres[] = ['GONDOLA_30','Góndola de 30 m³',30,1,1,1,1];
                } elseif ($perfil === 'MAMPOSTERIA' && $m['unidad'] === 'PZA') {
                    $pres = [['PZA','Pieza',1,1,1,0,1],['MILLAR','Millar',1000,1,1,0,0]];
                } elseif ($perfil === 'CEMENTO' && $m['unidad'] === 'KG') {
                    $kg = $this->enteroProducto(
    $d['kg_bulto'] ?? 0,
    'kg_bulto',
    1,
    1000
);
                    
                    
                    $pres = [['KG','Kilogramo',1,1,0,0,0],['BULTO_'.$kg,'Bulto de '.$kg.' kg',$kg,1,1,0,1],['TON','Tonelada',1000,1,1,0,0]];
                } elseif ($perfil === "VARILLA" && $m["unidad"] === "PZA") {

    $peso = $this->filaCosteo(
        "SELECT peso_unitario_kg FROM materiales_costeo
         WHERE corp_id=? AND id=?",
        [$corp,$material]
    );

    $peso10000 = $this->enteroCosteo(
        $peso["peso_unitario_kg"] ?? "0", 4
    );

    if ($peso10000 <= 0) {
        throw new InvalidArgumentException("Configura el peso real de cada varilla.");
    }

    $pres = [
        ["PZA","Pieza",1,1,1,0,1],
        ["TON","Tonelada",10000000,$peso10000,1,0,0]
    ];

} elseif ($perfil === "ALAMBRE" && $m["unidad"] === "KG") {

    $peso = $this->enteroCosteo($d["kg_bobina"] ?? "0",4);

    if ($peso <= 0 || $peso > 100000000) {
        throw new InvalidArgumentException("Indica el peso real de la bobina.");
    }

    $pres = [
        ["KG","Kilogramo",1,1,0,0,0],
        ["BOBINA","Bobina",$peso,10000,1,0,1]
    ];
                } else throw new InvalidArgumentException('Configura manualmente las presentaciones de este grupo.');
                
                $valores = []; $partes = [];
                foreach ($pres as $p) {
    if (!$this->presentacionPermitida($perfil,$p[0])) {
        throw new InvalidArgumentException("Presentación no permitida para esta categoría.");
    }

    $existente = $this->filaCosteo(
        "SELECT factor_numerador,factor_denominador
         FROM materiales_presentaciones
         WHERE corp_id=? AND material_id=? AND codigo=? LIMIT 1",
        [$corp,$material,$p[0]]
    );

    if ($existente &&
        ((float)$existente["factor_numerador"] / $existente["factor_denominador"]) !==
        ((float)$p[2] / $p[3])) {
        throw new UnexpectedValueException(
            "La presentación ".$p[1]." ya existe con otra equivalencia."
        );
    }
}
                foreach ($pres as $p) {
                    $partes[] = '(?,?,?,?,?,?,?,?,?,?)';
                    array_push($valores,$corp,$material,$p[0],$p[1],$p[2],$p[3],$p[4],1,$p[5],$p[6]);
                }
                $stmt = $this->ejecutarSqlVenta('INSERT INTO materiales_presentaciones (corp_id,material_id,codigo,nombre,factor_numerador,factor_denominador,permite_entrada,permite_venta,permite_mezcla,cantidad_entera) VALUES '.implode(',',$partes).' ON DUPLICATE KEY UPDATE id=materiales_presentaciones.id',str_repeat('s',count($valores)),$valores);
                $stmt->close();

}

private function publicarAdquisicionProducto(string $corp, array $d): array {
    $productoId = $this->idCosteo($d, "producto_id");
    $version = $this->idCosteo($d, "version_catalogo");
    $calculo = $this->calcularAdquisicionMaterial($d);

    if (!$this->conn->begin_transaction()) {
        throw new RuntimeException("No fue posible iniciar la transacción.");
    }

    try {
        // CONSULTAR Y BLOQUEAR PRODUCTO
        $producto = $this->filaCosteo(
            "SELECT * FROM products WHERE corp_id=? AND id=?
             AND eliminado=0 LIMIT 1 FOR UPDATE",
            [$corp, $productoId]
        );

        if (!$producto || $producto["tipo_producto"] !== "PRODUCTO" ||
            $producto["modo_precio"] !== "ESPECIAL") {
            throw new InvalidArgumentException("Selecciona un material especial válido.");
        }

        if ((int)$producto["version_catalogo"] !== $version) {
            throw new UnexpectedValueException(
                "El producto fue modificado. Consulta nuevamente su información."
            );
        }

        // CATEGORÍA Y PERFIL
        $categoria = $this->filaCosteo(
            "SELECT * FROM categorias WHERE corp_id=? AND id=?
             AND tipo=1 AND activo=1 AND eliminado=0 LIMIT 1 FOR UPDATE",
            [$corp, $producto["categoria_id"]]
        );

        if (!$categoria || $categoria["perfil_presentacion"] === "NORMAL") {
            throw new InvalidArgumentException(
                "Asigna primero una categoría de material especial."
            );
        }

        $perfil = $categoria["perfil_presentacion"];
        $configuracion = $this->perfilesCategorias()[$perfil] ?? null;

        if (!$configuracion || $configuracion["unidad"] !== $producto["unit"]) {
            throw new InvalidArgumentException(
                "La unidad base no corresponde a la categoría."
            );
        }

        // LISTAS COMERCIALES EXISTENTES
        $listas = $this->filasCosteo(
            "SELECT id,tipo_precio_id FROM listas_precios_costeo
             WHERE corp_id=? AND activo=1 AND eliminado=0
             AND tipo_precio_id IN (1,2) FOR UPDATE",
            [$corp]
        );

        $mapa = [];

        foreach ($listas as $l) {
            $tipo = (int)$l["tipo_precio_id"];

            if (isset($mapa[$tipo])) {
                throw new UnexpectedValueException("Existe una lista comercial duplicada.");
            }

            $mapa[$tipo] = (int)$l["id"];
        }

        if (!isset($mapa[1], $mapa[2])) {
            throw new InvalidArgumentException(
                "Configura las listas Público general y Mayorista."
            );
        }

        // BUSCAR MATERIAL RELACIONADO
        $material = $this->filaCosteo(
            "SELECT * FROM materiales_costeo
             WHERE corp_id=? AND producto_id=? LIMIT 1 FOR UPDATE",
            [$corp, $productoId]
        );

        $costo = $calculo["costo_unitario"];

        if (!$material) {
            // CREAR EL MATERIAL AUTOMÁTICAMENTE
            $grupos = [
                "PETREO"=>"PETREO",
                "CEMENTO"=>"CEMENTO",
                "VARILLA"=>"OTRO",
                "ALAMBRE"=>"OTRO"
            ];

            $grupo = $grupos[$perfil] ?? ($d["grupo_flete"] ?? "");

            if ($perfil === "MAMPOSTERIA" &&
                !in_array($grupo, ["BLOCK","BLOCK_PESADO","TABIQUE_LIGERO","LADRILLO"], true)) {
                throw new InvalidArgumentException(
                    "Selecciona el tipo de mampostería para calcular sus fletes."
                );
            }

            $peso = null;

            if ($perfil === "VARILLA") {
                $peso = $this->enteroCosteo($d["peso_unitario_kg"] ?? "0", 4);

                if ($peso <= 0) {
                    throw new InvalidArgumentException("Indica el peso real por varilla.");
                }

                $peso = number_format($peso / 10000, 4, ".", "");
            }

            $stmt = $this->ejecutarSqlVenta(
                "INSERT INTO materiales_costeo
                 (corp_id,producto_id,codigo,nombre,unidad,
                  costo_unitario,grupo_flete,peso_unitario_kg)
                 VALUES (?,?,?,?,?,?,?,?)",
                "ssssssss",
                [$corp,$productoId,"PROD-".$productoId,$producto["name"],
                 $producto["unit"],$costo,$grupo,$peso]
            );

            $materialId = (int)$this->conn->insert_id;
            $stmt->close();

        } else {
            $materialId = (int)$material["id"];

            if ((int)$material["eliminado"] || !(int)$material["activo"] ||
                $material["unidad"] !== $producto["unit"]) {
                throw new UnexpectedValueException(
                    "Revisa la configuración del material relacionado."
                );
            }

            $this->ejecutarSqlVenta(
                "UPDATE materiales_costeo SET costo_unitario=?
                 WHERE corp_id=? AND id=?",
                "ssi", [$costo,$corp,$materialId]
            )->close();
        }

        // CONSULTAR PRESENTACIONES ACTIVAS
        // CONSULTAR PRESENTACIONES PERMITIDAS PARA LA CATEGORÍA
$sqlPresentaciones = "SELECT * FROM materiales_presentaciones
    WHERE corp_id=? AND material_id=? AND activo=1
    AND eliminado=0 AND permite_venta=1 FOR UPDATE";

$filtrar = fn($p) => $this->presentacionPermitida($perfil, $p["codigo"]);

$presentaciones = array_values(array_filter(
    $this->filasCosteo($sqlPresentaciones, [$corp,$materialId]), $filtrar
));

$existeBase = array_filter($presentaciones, function($p) use ($producto) {
    return $p["codigo"] === $producto["unit"] &&
           (int)$p["factor_numerador"] === 1 &&
           (int)$p["factor_denominador"] === 1 &&
           (float)$p["factor_comercial"] === 1.0;
});

if (!$existeBase) {
    // COMPLETAR EL PESO DE UNA VARILLA EXISTENTE SI NO ESTÁ CONFIGURADO
    if ($perfil === "VARILLA" && $material &&
        (float)$material["peso_unitario_kg"] <= 0) {

        $peso = $this->enteroCosteo($d["peso_unitario_kg"] ?? "0", 4);

        if ($peso <= 0 || $peso > 100000000) {
            throw new InvalidArgumentException("Indica el peso real de cada varilla.");
        }

        $this->ejecutarSqlVenta(
            "UPDATE materiales_costeo SET peso_unitario_kg=?
             WHERE corp_id=? AND id=?",
            "ssi", [number_format($peso/10000,4,".",""),$corp,$materialId]
        )->close();
    }

    $d["material_id"] = $materialId;
    $this->generarPresentacionesCosteo($corp,$d);

    $presentaciones = array_values(array_filter(
        $this->filasCosteo($sqlPresentaciones, [$corp,$materialId]), $filtrar
    ));
}

        if (!$presentaciones) {
            throw new InvalidArgumentException("No existen presentaciones de venta disponibles.");
        }

        // VERIFICAR PRESENTACIÓN BASE
        $base = array_filter($presentaciones, function($p) use ($producto) {
            return $p["codigo"] === $producto["unit"] &&
                   (int)$p["factor_numerador"] === 1 &&
                   (int)$p["factor_denominador"] === 1 &&
                   (float)$p["factor_comercial"] === 1.0;
        });

        if (!$base) {
            throw new UnexpectedValueException(
                "Configura la presentación correspondiente a la unidad base."
            );
        }

        // GUARDAR COSTEO DE ADQUISICIÓN
        $stmt = $this->ejecutarSqlVenta(
            "INSERT INTO materiales_adquisiciones_costeo
             (corp_id,producto_id,material_id,datos,resultados,
              costo_unitario,precio_publico,precio_mayorista,usuario_id)
             VALUES (?,?,?,?,?,?,?,?,?)",
            str_repeat("s",9),
            [$corp,$productoId,$materialId,
             json_encode($d,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
             json_encode($calculo,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
             $costo,$calculo["precio_publico"],$calculo["precio_mayorista"],
             $this->usuarioOperador]
        );

        $adquisicionId = (int)$this->conn->insert_id;
        $stmt->close();

        // PUBLICAR PRECIOS DE PATIO
        $publicados = 0;

        foreach ($presentaciones as $p) {
            $num = (int)$p["factor_numerador"];
            $den = (int)$p["factor_denominador"];
            $comercial = (float)$p["factor_comercial"];

            if ($num <= 0 || $den <= 0 || $comercial <= 0) {
                throw new InvalidArgumentException("Equivalencia de presentación inválida.");
            }

            foreach ([1,2] as $tipo) {
                $recargo = $tipo === 1
                    ? $d["utilidad_publico"] : $d["utilidad_mayorista"];

                $recargo = $this->enteroCosteo($recargo,2)/100;

                $precioBase = $tipo === 1
                    ? $calculo["precio_publico"] : $calculo["precio_mayorista"];

                $precioCalculado = (float)$precioBase * $num / $den * $comercial;
                $precio = round($precioCalculado,2,PHP_ROUND_HALF_UP);

                if ($precio <= 0 || $precio > 1000000) {
                    throw new InvalidArgumentException(
                        "Precio fuera de rango para ".$p["nombre"]
                    );
                }

                $observaciones = "Costeo de adquisición #".$adquisicionId.
                    "; factor comercial ".$p["factor_comercial"];

                $stmt = $this->ejecutarSqlVenta(
                    "INSERT INTO materiales_precios_historial
                     (corp_id,material_id,presentacion_id,lista_id,destino_id,
                      costo_unitario,factor_numerador,factor_denominador,
                      recargo_pct,adicional,precio_calculado,precio,
                      precio_manual,usuario_id,observaciones)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                    str_repeat("s",15),
                    [$corp,$materialId,$p["id"],$mapa[$tipo],0,
                     $costo,$num,$den,number_format($recargo,4,".",""),"0.00",
                     number_format($precioCalculado,8,".",""),
                     number_format($precio,2,".",""),0,
                     $this->usuarioOperador,$observaciones]
                );

                $stmt->close();
                $publicados++;
            }
        }

        // ACTUALIZAR PRECIOS DEL CATÁLOGO GENERAL
        $stmt = $this->ejecutarSqlVenta(
            "UPDATE products
             SET purchase_price=?,public_price=?,precio2=?,
                 version_catalogo=version_catalogo+1
             WHERE corp_id=? AND id=? AND version_catalogo=? AND eliminado=0",
            "ssssii",
            [number_format((float)$costo,2,".",""),
             $calculo["precio_publico"],$calculo["precio_mayorista"],
             $corp,$productoId,$version]
        );

        $afectados = $stmt->affected_rows;
        $stmt->close();

        if ($afectados !== 1) {
            throw new UnexpectedValueException("No se pudo actualizar el producto.");
        }

        if (!$this->conn->commit()) {
            throw new RuntimeException("No se pudo confirmar la publicación.");
        }

        return array_merge($calculo, [
            "producto_id"=>$productoId,
            "material_id"=>$materialId,
            "adquisicion_id"=>$adquisicionId,
            "version_catalogo"=>$version+1,
            "precios_publicados"=>$publicados
        ]);

    } catch (Throwable $e) {
        $this->conn->rollback();
        throw $e;
    }
}
public function operarCosteoComercial(array $data): array {
    try {
        if (!$this->conn) throw new RuntimeException('Conexión no disponible.');
        $corp = $this->corpCosteo();
        $this->exigirAdminClientes();
        $d = json_decode($data['datos'] ?? '{}',true,32,JSON_THROW_ON_ERROR);
        if (!is_array($d)) throw new InvalidArgumentException('Datos inválidos.');
        $op = $data['operacion'] ?? '';
        $mxn = static fn($c) => number_format($c / 100,2,'.','');
        $answer = 'Consulta realizada.';
        $results = [];

        switch ($op) {
            case "calcular_adquisicion":
                $results = $this->calcularAdquisicionMaterial($d);
                $answer = "Costo de adquisición calculado correctamente.";
                break;
            case "publicar_adquisicion":
                $results = $this->publicarAdquisicionProducto($corp,$d);
                $answer = "Costo y precios publicados correctamente.";
                break;
            case 'consultar':
                $results['precios'] = $this->filasCosteo("SELECT h.*,m.nombre AS material,p.nombre AS presentacion,l.nombre AS lista,COALESCE(z.nombre,'Patio') AS destino
                    FROM materiales_precios_historial h
                    JOIN materiales_costeo m ON m.corp_id=h.corp_id AND m.id=h.material_id
                    JOIN materiales_presentaciones p ON p.corp_id=h.corp_id AND p.id=h.presentacion_id AND p.material_id=m.id
                    JOIN listas_precios_costeo l ON l.corp_id=h.corp_id AND l.id=h.lista_id
                    LEFT JOIN destinos_costeo z ON z.corp_id=h.corp_id AND z.id=h.destino_id
                    WHERE h.corp_id=? AND h.activo=1 AND h.eliminado=0 AND h.fecha_vigencia<=NOW()
                    AND m.activo=1 AND m.eliminado=0 AND p.activo=1 AND p.eliminado=0 AND p.permite_venta=1 AND l.activo=1 AND l.eliminado=0
                    AND (h.destino_id=0 OR (z.activo=1 AND z.eliminado=0))
                    AND NOT EXISTS (SELECT 1 FROM materiales_precios_historial n WHERE n.corp_id=h.corp_id AND n.material_id=h.material_id AND n.presentacion_id=h.presentacion_id AND n.lista_id=h.lista_id AND n.destino_id=h.destino_id
                        AND n.activo=1 AND n.eliminado=0 AND n.fecha_vigencia<=NOW() AND (n.fecha_vigencia>h.fecha_vigencia OR (n.fecha_vigencia=h.fecha_vigencia AND n.id>h.id)))
                    ORDER BY m.nombre,p.nombre,l.nombre,destino",[$corp]);
                $results['fletes'] = $this->filasCosteo("SELECT t.*,z.nombre AS destino FROM destinos_tarifas_costeo t
                    JOIN destinos_costeo z ON z.corp_id=t.corp_id AND z.id=t.destino_id
                    WHERE t.corp_id=? AND t.activo=1 AND t.eliminado=0 AND t.fecha_vigencia<=NOW() AND z.activo=1 AND z.eliminado=0
                    AND NOT EXISTS (SELECT 1 FROM destinos_tarifas_costeo n WHERE n.corp_id=t.corp_id AND n.destino_id=t.destino_id AND n.grupo_flete=t.grupo_flete AND n.presentacion=t.presentacion
                        AND n.activo=1 AND n.eliminado=0 AND n.fecha_vigencia<=NOW() AND (n.fecha_vigencia>t.fecha_vigencia OR (n.fecha_vigencia=t.fecha_vigencia AND n.id>t.id)))
                    ORDER BY z.nombre,t.grupo_flete,t.presentacion",[$corp]);
                break;

            case 'historial_precio':
            case 'historial_flete':
                $precio = $op === 'historial_precio';
                $tabla = $precio ? 'materiales_precios_historial' : 'destinos_tarifas_costeo';
                $id = $this->idCosteo($d,'id');
                $r = $this->filaCosteo("SELECT * FROM {$tabla} WHERE corp_id=? AND id=?",[$corp,$id]);
                if (!$r) throw new InvalidArgumentException('Registro no disponible.');
                $claves = $precio ? ['material_id','presentacion_id','lista_id','destino_id'] : ['destino_id','grupo_flete','presentacion'];
                $filtro = implode(' AND ',array_map(static fn($k)=>"{$k}=?",$claves));
                $valores = [$corp];
                foreach ($claves as $k) $valores[] = $r[$k];
                $results = $this->filasCosteo("SELECT * FROM {$tabla} WHERE corp_id=? AND {$filtro} ORDER BY fecha_vigencia DESC,id DESC LIMIT 300",$valores);
                break;

            case 'publicar_precio':
                $material = $this->idCosteo($d,'material_id');
                $presentacion = $this->idCosteo($d,'presentacion_id');
                $lista = $this->idCosteo($d,'lista_id');
                $destino = $this->idCosteo($d,'destino_id',true);
                $r = $this->filaCosteo('SELECT m.costo_unitario,p.codigo,p.factor_numerador,p.factor_denominador FROM materiales_costeo m
                    JOIN materiales_presentaciones p ON p.corp_id=m.corp_id AND p.material_id=m.id AND p.id=?
                    JOIN listas_precios_costeo l ON l.corp_id=m.corp_id AND l.id=? AND l.activo=1 AND l.eliminado=0
                    WHERE m.corp_id=? AND m.id=? AND m.activo=1 AND m.eliminado=0 AND p.activo=1 AND p.eliminado=0 AND p.permite_venta=1',[$presentacion,$lista,$corp,$material]);
                if (!$r || (float)$r['costo_unitario'] <= 0 || (int)$r['factor_denominador'] <= 0 || (int)$r['factor_numerador'] <= 0) throw new InvalidArgumentException('Configura el costo y una presentación válida.');

                $perfil = $this->perfilMaterialCosteo($corp, $material);

if (!$this->presentacionPermitida($perfil, $r["codigo"])) {
    throw new InvalidArgumentException(
        "La presentación no pertenece a la categoría del material."
    );
}
                if ($destino && !$this->filaCosteo('SELECT id FROM destinos_costeo WHERE corp_id=? AND id=? AND activo=1 AND eliminado=0',[$corp,$destino])) throw new InvalidArgumentException('Destino no disponible.');
                $recargo = $this->enteroCosteo($d['recargo_pct'] ?? '0',4) / 10000;
                $adicional = $this->enteroCosteo($d['adicional'] ?? '0',2) / 100;
                if ($recargo > 200) throw new InvalidArgumentException('El incremento no puede superar 200%.');
                $costo = (float)$r['costo_unitario'] * (int)$r['factor_numerador'] / (int)$r['factor_denominador'];
                $calculado = $costo * (1 + $recargo / 100) + $adicional;
                $manual = isset($d['precio_manual']) && $d['precio_manual'] !== '';
                $final = $manual ? $this->enteroCosteo($d['precio_manual'],2) / 100 : round($calculado,2,PHP_ROUND_HALF_UP);
                if ($final <= 0 || $final > 1000000 || $calculado > 1000000) throw new InvalidArgumentException('Precio fuera de rango.');
                $obs = $this->textoVenta($d,'observaciones',255);
                $stmt = $this->ejecutarSqlVenta('INSERT INTO materiales_precios_historial
                    (corp_id,material_id,presentacion_id,lista_id,destino_id,costo_unitario,factor_numerador,factor_denominador,recargo_pct,adicional,precio_calculado,precio,precio_manual,usuario_id,observaciones)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',str_repeat('s',15),[$corp,$material,$presentacion,$lista,$destino,$r['costo_unitario'],$r['factor_numerador'],$r['factor_denominador'],number_format($recargo,4,'.',''),number_format($adicional,2,'.',''),number_format($calculado,8,'.',''),number_format($final,2,'.',''),(int)$manual,$this->usuarioOperador,$obs]);
                $results = ['id'=>(int)$this->conn->insert_id,'precio'=>number_format($final,2,'.','')];
                $stmt->close();
                $answer = 'Precio publicado. Se conservó el historial.';
                break;

            case 'publicar_flete':
                $destino = $this->idCosteo($d,'destino_id');
                if (!$this->filaCosteo('SELECT id FROM destinos_costeo WHERE corp_id=? AND id=? AND activo=1 AND eliminado=0',[$corp,$destino])) throw new InvalidArgumentException('Destino no disponible.');
                $grupo = $d['grupo_flete'] ?? '';
                $presentacion = $d['presentacion'] ?? '';
                $unidad = $d['unidad_cobro'] ?? '';                
                
                if (
                    !in_array($grupo, [
                        'PETREO',
                        'BLOCK',
                        'BLOCK_PESADO',
                        'TABIQUE_LIGERO',
                        'LADRILLO',
                        'CEMENTO',
                        'OTRO'
                    ], true) ||

                    !is_string($presentacion) ||

                    !preg_match('/^[A-Z0-9_]{1,25}$/D', $presentacion) ||

                    !in_array($unidad, [
                        'VIAJE',
                        'M3',
                        'MILLAR',
                        'TON',
                        'PZA',
                        'ENTREGA',
                        'BOTE'
                    ], true)
                ) {

                    throw new InvalidArgumentException(
                        'Selecciona grupo, presentación y unidad de cobro válidos.'
                    );

                }

                // VALIDAR COMPATIBILIDAD DEL COBRO POR BOTE

                if (
                    $unidad === 'BOTE' &&
                    (
                        $grupo !== 'PETREO' ||
                        $presentacion !== 'BOTE'
                    )
                ) {

                    throw new InvalidArgumentException(
                        'El flete por bote debe corresponder a la presentación BOTE de un material pétreo.'
                    );

                }

                // VALIDAR COBRO POR VIAJE

                if (
                    $unidad === 'VIAJE' &&
                    $presentacion === 'TODAS'
                ) {

                    throw new InvalidArgumentException(
                        'Selecciona una presentación específica para el cobro por viaje.'
                    );

                }
                
                if ($presentacion !== 'TODAS' && !$this->filaCosteo('SELECT p.id FROM materiales_presentaciones p JOIN materiales_costeo m ON m.corp_id=p.corp_id AND m.id=p.material_id WHERE p.corp_id=? AND p.codigo=? AND m.grupo_flete=? AND p.activo=1 AND p.eliminado=0 AND p.permite_venta=1 AND m.activo=1 AND m.eliminado=0 LIMIT 1',[$corp,$presentacion,$grupo])) throw new InvalidArgumentException('No existe esa presentación para el grupo seleccionado.');
                if (!is_array($d['conceptos'] ?? null) || count($d['conceptos']) < 1 || count($d['conceptos']) > 30) throw new InvalidArgumentException('Agrega de 1 a 30 conceptos.');
                $conceptos = []; $total = 0;
                foreach ($d['conceptos'] as $g) {
                    if (!is_array($g)) throw new InvalidArgumentException('Concepto inválido.');
                    $nombre = $this->textoVenta($g,'concepto',100);
                    $cantidad = $this->enteroCosteo($g['cantidad'] ?? '',2);
                    $precio = $this->enteroCosteo($g['precio'] ?? '',2);
                    if ($nombre === '' || $cantidad < 1 || $cantidad > 100000 || $precio > 100000000) throw new InvalidArgumentException('Revisa el concepto, cantidad y precio.');
                    $importe = intdiv($cantidad*$precio+50,100);
                    $total += $importe;
                    $conceptos[] = ['concepto'=>$nombre,'cantidad'=>$mxn($cantidad),'precio'=>$mxn($precio),'importe'=>$mxn($importe)];
                }
                if ($total > 100000000) throw new InvalidArgumentException('Tarifa fuera de rango.');
                $obs = $this->textoVenta($d,'observaciones',255);
                if ($total === 0 && $obs === '') throw new InvalidArgumentException('Justifica expresamente una tarifa gratuita.');
                $stmt = $this->ejecutarSqlVenta('INSERT INTO destinos_tarifas_costeo (corp_id,destino_id,grupo_flete,presentacion,unidad_cobro,conceptos,importe,observaciones,usuario_id) VALUES (?,?,?,?,?,?,?,?,?)',str_repeat('s',9),[$corp,$destino,$grupo,$presentacion,$unidad,json_encode($conceptos,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$mxn($total),$obs,$this->usuarioOperador]);
                $results = ['id'=>(int)$this->conn->insert_id,'importe'=>$mxn($total)];
                $stmt->close();
                $answer = 'Tarifa publicada.';
                break;

            case 'generar_presentaciones':
                $this->generarPresentacionesCosteo($corp, $d);
                $answer = 'Presentaciones generadas sin sobrescribir las existentes.';
                break;

            case 'cotizar':
                $results = $this->calcularComercialCosteo($corp,$d);
                $answer = 'Cotización comercial calculada.';
                break;

            default:
                throw new InvalidArgumentException('Operación comercial inválida.');
        }
        return ['status'=>'ok','answer'=>$answer,'results'=>$results,'code'=>200];
    } catch (DomainException $e) {
        return ['status'=>'warning','answer'=>$e->getMessage(),'code'=>403];
    } catch (InvalidArgumentException | JsonException $e) {
        return ['status'=>'warning','answer'=>$e instanceof JsonException ? 'JSON inválido.' : $e->getMessage(),'code'=>400];
    } catch (UnexpectedValueException $e) {
        return ["status"=>"warning","answer"=>$e->getMessage(),"code"=>409];
    } catch (Throwable $e) {
        error_log('Costeo comercial: '.$e->getMessage());
        return ['status'=>'error','answer'=>'No fue posible procesar la operación comercial.','code'=>500];
    }
}

private function planificarVehiculoVenta(
    string $corp,
    int $destino,
    array $p,
    int $cantidad100,
    int $vehiculoManual = 0
): array {

    $resultado = [
        "vehiculo_id" => 0,
        "recomendado_id" => 0,
        "modo" => $vehiculoManual > 0 ? "MANUAL" : "AUTO",
        "viajes" => null,
        "peso_kg" => null,
        "opciones" => [],
        "seleccion" => null,
        "error" => ""
    ];

    $num = (int)$p["factor_numerador"];
    $den = (int)$p["factor_denominador"];
    $unidad = $p["unidad"];

    if ($num <= 0 || $den <= 0 || $cantidad100 <= 0) {
        throw new InvalidArgumentException(
            "La presentación o cantidad del material no es válida."
        );
    }

    // Multiplicación entera protegida contra desbordamientos.

    $multiplicar = static function(int $a, int $b): int {

        if ($a < 0 || $b < 0 ||
            ($b > 0 && $a > intdiv(PHP_INT_MAX, $b))) {

            throw new InvalidArgumentException(
                "La capacidad o cantidad supera el rango permitido."
            );

        }

        return $a * $b;

    };

    // Conversión física del material.
    // Peso expresado en unidades de 0.0001 kg.

    if ($unidad === "KG") {

        $peso4 = 10000;

    } elseif ($unidad === "TON") {

        $peso4 = 10000000;

    } else {

        $peso4 = $this->enteroCosteo(
            $p["peso_unitario_kg"] ?? "0",
            4
        );

    }

    if ($peso4 <= 0) {

        $resultado["error"] =
            "Configura el peso por unidad base del material.";

        return $resultado;

    }

    $base = ($cantidad100 / 100) * ($num / $den);

    $resultado["peso_kg"] = round(
        $base * ($peso4 / 10000),
        4
    );

    // Respetar presentaciones enteras y cargas completas.

    $cargaCompleta = (bool)preg_match(
        '/^(VOLTEO_[2-7]|TORTON_14|GONDOLA_30)$/D',
        $p["codigo"]
    );

    $paso100 = (
        (int)$p["cantidad_entera"] === 1 ||
        $cargaCompleta
    ) ? 100 : 1;

    // Para materiales vendidos por pieza, cada viaje
    // debe representar un número entero de piezas.

    if ($unidad === "PZA") {

        $mcd = static function(int $a, int $b): int {

            while ($b !== 0) {
                $resto = $a % $b;
                $a = $b;
                $b = $resto;
            }

            return $a;

        };

        $divisor = $multiplicar(100, $den);

        $pasoPiezas = intdiv(
            $divisor,
            $mcd($num, $divisor)
        );

        $paso100 = $multiplicar(
            intdiv($paso100, $mcd($paso100, $pasoPiezas)),
            $pasoPiezas
        );

    }

    if ($cantidad100 % $paso100 !== 0) {

        $resultado["error"] =
            "La cantidad no corresponde a una presentación válida.";

        return $resultado;

    }

    // Obtener datos reales del destino.

    $zona = $this->filaCosteo(
        "SELECT distancia_ida_km, casetas_por_viaje
         FROM destinos_costeo
         WHERE corp_id = ?
           AND id = ?
           AND activo = 1
           AND eliminado = 0
         LIMIT 1",
        [$corp, $destino]
    );

    if (!$zona) {

        throw new InvalidArgumentException(
            "El destino de entrega no está disponible."
        );

    }

    $distancia = (float)$zona["distancia_ida_km"];
    $casetas = (float)$zona["casetas_por_viaje"];

    // Consultar únicamente vehículos activos del corporativo.

    $vehiculos = $this->filasCosteo(
        "SELECT
            id,
            nombre,
            tipo,
            unidad_capacidad,
            capacidad,
            carga_util_kg,
            rendimiento_km_litro,
            precio_combustible_litro,
            costo_fijo_viaje,
            combustible
         FROM vehiculos_costeo
         WHERE corp_id = ?
           AND activo = 1
           AND eliminado = 0
           AND tipo_transporte = 'TERRESTRE'
         ORDER BY id",
        [$corp]
    );

    $opciones = [];

    foreach ($vehiculos as $v) {

        $unidadVehiculo = $v["unidad_capacidad"];

        $capacidad2 = $this->enteroCosteo(
            $v["capacidad"] ?? "0",
            2
        );

        $cargaUtil2 = $this->enteroCosteo(
            $v["carga_util_kg"] ?? "0",
            2
        );

        // No recomendar vehículos con capacidades desconocidas.

        if ($capacidad2 <= 0 || $cargaUtil2 <= 0) {
            continue;
        }

        // Capacidad por unidad física del material.

        if ($unidadVehiculo === $unidad) {

            $maxUnidad100 = intdiv(
                $multiplicar($capacidad2, $den),
                $num
            );

        } elseif (
            $unidad === "KG" &&
            $unidadVehiculo === "TON"
        ) {

            $maxUnidad100 = intdiv(
                $multiplicar(
                    $multiplicar($capacidad2, 1000),
                    $den
                ),
                $num
            );

        } elseif (
            $unidad === "TON" &&
            $unidadVehiculo === "KG"
        ) {

            $maxUnidad100 = intdiv(
                $multiplicar($capacidad2, $den),
                $multiplicar($num, 1000)
            );

        } else {

            continue;

        }

        // Capacidad máxima considerando carga útil en kg.

        $maxPeso100 = intdiv(

            $multiplicar(
                $multiplicar($cargaUtil2, 10000),
                $den
            ),

            $multiplicar($num, $peso4)

        );

        $capacidadEfectiva100 = min(
            $maxUnidad100,
            $maxPeso100
        );

        // Redondear hacia abajo para nunca superar la capacidad.

        $maxViaje100 = intdiv(
            $capacidadEfectiva100,
            $paso100
        ) * $paso100;

        if ($maxViaje100 < $paso100) {
            continue;
        }

        // Una presentación de carga completa representa un viaje.

        if ($cargaCompleta) {
            $maxViaje100 = 100;
        }

        $viajes = intdiv(
            $cantidad100 - 1,
            $maxViaje100
        ) + 1;

        if ($viajes > 500) {
            continue;
        }

        $cantidadViaje = min(
            $cantidad100,
            $maxViaje100
        ) / 100;

        $baseViaje = $cantidadViaje * ($num / $den);

        $pesoViaje = $baseViaje * ($peso4 / 10000);

        // ESTIMACIÓN OPERATIVA

        $kmTotales = $distancia > 0
            ? $distancia * 2 * $viajes
            : null;

        $litros = null;
        $costoCombustible = null;
        $costoEstimado = null;

        $rendimiento = (float)$v["rendimiento_km_litro"];
        $precioLitro = (float)$v["precio_combustible_litro"];
        $costoFijo = (float)$v["costo_fijo_viaje"];

        if (
            $v["tipo"] === "PROPIO" &&
            in_array(
                $v["combustible"],
                ["GASOLINA", "DIESEL"],
                true
            ) &&
            $kmTotales !== null &&
            $rendimiento > 0
        ) {

            $litros = $kmTotales / $rendimiento;

            if ($precioLitro > 0) {

                $costoCombustible = round(
                    $litros * $precioLitro,
                    2,
                    PHP_ROUND_HALF_UP
                );

                $costoEstimado = round(
                    $costoCombustible +
                    (($costoFijo + $casetas) * $viajes),
                    2,
                    PHP_ROUND_HALF_UP
                );

            }

        } elseif (
            $v["tipo"] === "CONTRATADO" &&
            $costoFijo > 0
        ) {

            $costoEstimado = round(
                ($costoFijo + $casetas) * $viajes,
                2,
                PHP_ROUND_HALF_UP
            );

        }

        $opciones[] = [

            "id" => (int)$v["id"],

            "nombre" => $v["nombre"],

            "capacidad" => $v["capacidad"],

            "unidad_capacidad" => $unidadVehiculo,

            "carga_util_kg" => $v["carga_util_kg"],

            "capacidad_efectiva100" => $capacidadEfectiva100,

            "cantidad_maxima_viaje" => $maxViaje100 / 100,

            "cantidad_base_viaje" => round($baseViaje, 4),

            "peso_maximo_viaje_kg" => round($pesoViaje, 4),

            "viajes" => $viajes,

            "km_totales" => $kmTotales,

            "combustible" => $v["combustible"],

            "litros_estimados" => $litros === null
                ? null
                : round($litros, 2),

            "costo_combustible" => $costoCombustible,

            "costo_operativo_estimado" => $costoEstimado

        ];

    }

    // Priorizar menos viajes y menor capacidad efectiva.

    usort($opciones, static function($a, $b) {

        return
            ($a["viajes"] <=> $b["viajes"]) ?:
            ($a["capacidad_efectiva100"] <=>
             $b["capacidad_efectiva100"]) ?:
            ($a["id"] <=> $b["id"]);

    });

    $resultado["opciones"] = $opciones;

    if (!$opciones) {

        $resultado["error"] =
            "No existe un vehículo compatible con la carga. " .
            "Revisa las capacidades y pesos registrados.";

        return $resultado;

    }

    $resultado["recomendado_id"] = $opciones[0]["id"];

    $seleccion = $opciones[0];

    // Conservar la elección manual del operador.

    if ($vehiculoManual > 0) {

        $seleccion = null;

        foreach ($opciones as $opcion) {

            if ($opcion["id"] === $vehiculoManual) {
                $seleccion = $opcion;
                break;
            }

        }

        if (!$seleccion) {

            $resultado["error"] =
                "El vehículo seleccionado no admite esta carga. " .
                "Selecciona otro vehículo o utiliza el automático.";

            return $resultado;

        }

    }

    $resultado["seleccion"] = $seleccion;
    $resultado["vehiculo_id"] = $seleccion["id"];
    $resultado["viajes"] = $seleccion["viajes"];

    return $resultado;

}

private function calcularComercialCosteo(string $corp, array $d, ?array $productoVenta = null): array {
    $material = $this->idCosteo($d,'material_id');
    $presentacion = $this->idCosteo($d,'presentacion_id');
    $lista = $this->idCosteo($d,'lista_id');
    $destino = $this->idCosteo($d,'destino_id',true);
    $vehiculo = $this->idCosteo($d,'vehiculo_id',true);
    $cantidad100 = $this->enteroCosteo($d['cantidad'] ?? '',2);
    $cantidad = $cantidad100 / 100;
    if ($cantidad <= 0 || $cantidad > 100000) throw new InvalidArgumentException('Cantidad fuera de rango.');
    $p = $this->filaCosteo('SELECT p.*,m.nombre AS material,m.unidad,m.grupo_flete,m.peso_unitario_kg FROM materiales_presentaciones p JOIN materiales_costeo m ON m.corp_id=p.corp_id AND m.id=p.material_id WHERE p.corp_id=? AND p.id=? AND p.material_id=? AND p.activo=1 AND p.eliminado=0 AND p.permite_venta=1 AND m.activo=1 AND m.eliminado=0',[$corp,$presentacion,$material]);
    if (!$p || (int)$p['factor_denominador'] <= 0 || (int)$p['factor_numerador'] <= 0) throw new InvalidArgumentException('Presentación no disponible.');
    if (!$this->filaCosteo('SELECT id FROM listas_precios_costeo WHERE corp_id=? AND id=? AND activo=1 AND eliminado=0',[$corp,$lista])) throw new InvalidArgumentException('Lista no disponible.');
    
    $perfil = $this->perfilMaterialCosteo($corp,$material);

if (!$this->presentacionPermitida($perfil,$p["codigo"])) {
    throw new InvalidArgumentException(
        "La presentación no corresponde a la categoría del material."
    );
}


    if ($destino && !$this->filaCosteo('SELECT id FROM destinos_costeo WHERE corp_id=? AND id=? AND activo=1 AND eliminado=0',[$corp,$destino])) throw new InvalidArgumentException('Comunidad no disponible.');
    $factor = (int)$p['factor_numerador'] / (int)$p['factor_denominador'];
    $base = $cantidad*$factor;
    if ((int)$p['cantidad_entera'] && $cantidad100%100) throw new InvalidArgumentException('Esta presentación requiere cantidades enteras.');
    if ($p['unidad'] === 'PZA' && ($cantidad100*(int)$p['factor_numerador'])%(100*(int)$p['factor_denominador'])) throw new InvalidArgumentException('La cantidad debe representar piezas enteras.');
    $componentes = $d['componentes'] ?? [];
    if (!is_array($componentes) || count($componentes)>10) throw new InvalidArgumentException('Carga mixta inválida.');
    $detalle = []; $subtotal = 0; $directo = false; $peso = 0.0; $pesoCompleto = true;
    $mxn = static fn($c)=>number_format($c/100,2,'.','');
    if ($componentes) {
        if (!(int)$p['permite_mezcla'] || $p['unidad'] !== 'M3' || $p['grupo_flete'] !== 'PETREO' || $cantidad100%100 || count($componentes)<2) throw new InvalidArgumentException('Selecciona una carga entera que admita mezcla de pétreos.');
        $suma = 0; $vistos = [];
        foreach ($componentes as $c) {
            if (!is_array($c)) throw new InvalidArgumentException('Componente inválido.');
            $id = $this->idCosteo($c,'material_id');
            $vol100 = $this->enteroCosteo($c['cantidad'] ?? '',2);
            if ($vol100 <= 0 || isset($vistos[$id])) throw new InvalidArgumentException('Cada componente requiere volumen positivo y material distinto.');
            $vistos[$id] = true; $suma += $vol100;
            $m = $this->filaCosteo("SELECT m.nombre,m.peso_unitario_kg,p.id FROM materiales_costeo m JOIN materiales_presentaciones p ON p.corp_id=m.corp_id AND p.material_id=m.id AND p.codigo='M3' AND p.factor_numerador=1 AND p.factor_denominador=1 AND p.activo=1 AND p.eliminado=0 AND p.permite_venta=1 WHERE m.corp_id=? AND m.id=? AND m.grupo_flete='PETREO' AND m.unidad='M3' AND m.activo=1 AND m.eliminado=0",[$corp,$id]);
            $h = $m ? $this->precioVigenteCosteo($corp,$id,(int)$m['id'],$lista,0) : null;
            if (!$h) throw new InvalidArgumentException('Falta precio de patio por m³ para un componente.');
            $precio = $this->enteroCosteo($h['precio'],2);
            $importe = intdiv($vol100*$precio+50,100)*(int)$cantidad;
            $subtotal += $importe;
            $detalle[] = ['material_id'=>$id,'material'=>$m['nombre'],'precio_id'=>(int)$h['id'],'cantidad'=>($vol100/100)*$cantidad,'unidad'=>'M3','precio'=>$h['precio'],'importe'=>$mxn($importe)];
            if ((float)$m['peso_unitario_kg']>0) $peso += (float)$m['peso_unitario_kg']*($vol100/100)*$cantidad; else $pesoCompleto=false;
        }
        if (!isset($vistos[$material]) || $suma*(int)$p['factor_denominador'] !== 100*(int)$p['factor_numerador']) throw new InvalidArgumentException('Incluye el material principal y completa exactamente el volumen de una carga.');
    } else {
        $h = $destino ? $this->precioVigenteCosteo($corp,$material,$presentacion,$lista,$destino) : null;
        $directo = $h !== null;
        $h ??= $this->precioVigenteCosteo($corp,$material,$presentacion,$lista,0);

if (!$h && $productoVenta !== null) {
    $basePresentacion = $this->filaCosteo(
        "SELECT id FROM materiales_presentaciones
         WHERE corp_id=? AND material_id=? AND codigo=?
           AND factor_numerador=1 AND factor_denominador=1
           AND activo=1 AND eliminado=0 AND permite_venta=1
         LIMIT 1", [$corp,$material,$p["unidad"]]
    );

    $basePrecio = $basePresentacion
        ? $this->precioVigenteCosteo(
            $corp,$material,(int)$basePresentacion["id"],$lista,0
        ) : null;

    $tipo = (int)$productoVenta["tipo_precio_id"];
    $campo = $tipo === 1 ? "public_price" : "precio".$tipo;

    $centavosBase = $basePrecio
        ? $this->enteroCosteo($basePrecio["precio"],2)
        : $this->centavosVenta($productoVenta["producto"][$campo] ?? "");

    if ($centavosBase === null || $centavosBase <= 0) {
        throw new InvalidArgumentException(
            "Falta configurar el precio base de esta lista."
        );
    }

    $factorComercial = (float)($p["factor_comercial"] ?? 1);

    if ($factorComercial <= 0) {
        throw new InvalidArgumentException("El factor comercial no es válido.");
    }

    $precioDerivado = (int)round(
        $centavosBase * $factor * $factorComercial,
        0, PHP_ROUND_HALF_UP
    );

    if ($precioDerivado <= 0 || $precioDerivado > 100000000) {
        throw new InvalidArgumentException("El precio de la presentación está fuera de rango.");
    }

    $h = [
        "id" => $basePrecio["id"] ?? null,
        "precio" => $mxn($precioDerivado),
        "derivado" => true
    ];
}

if (!$h) {
    throw new InvalidArgumentException(
        "No hay precio vigente para esta presentación y lista."
    );
}

$subtotal = intdiv(
    $cantidad100 * $this->enteroCosteo($h["precio"],2) + 50, 100
);

$detalle[] = [
    "material_id" => $material,
    "material" => $p["material"],
    "precio_id" => isset($h["id"]) ? (int)$h["id"] : null,
    "derivado" => !empty($h["derivado"]),
    "cantidad" => $cantidad,
    "unidad" => $p["codigo"],
    "precio" => $h["precio"],
    "importe" => $mxn($subtotal)
];

if ((float)$p['peso_unitario_kg']>0) $peso=(float)$p['peso_unitario_kg']*$base; else $pesoCompleto=false;
    }
    $flete = 0;
    $tarifa = null;
    $viajes = null;
    $avisos = [];

    $plan = $productoVenta["logistica"] ?? null;
    if ($destino && !$directo) {
        $tarifa = $this->filaCosteo("SELECT * FROM destinos_tarifas_costeo WHERE corp_id=? AND destino_id=? AND grupo_flete=? AND presentacion IN (?, 'TODAS') AND activo=1 AND eliminado=0 AND fecha_vigencia<=NOW() ORDER BY (presentacion=?) DESC,fecha_vigencia DESC,id DESC LIMIT 1",[$corp,$destino,$p['grupo_flete'],$p['codigo'],$p['codigo']]);
        if (!$tarifa) {
    throw new InvalidArgumentException(
        "No hay tarifa de entrega configurada para esta comunidad y material.",
        4601
    );
}

if ($tarifa["unidad_cobro"] === "VIAJE" && !$vehiculo) {
    $cargaCompleta =
        $productoVenta !== null &&
        $p["grupo_flete"] === "PETREO" &&
        $tarifa["presentacion"] === $p["codigo"] &&
        preg_match('/^(VOLTEO_[2-7]|TORTON_14|GONDOLA_30)$/D', $p["codigo"]) &&
        $cantidad100 % 100 === 0;

    if (!$cargaCompleta) {
        throw new InvalidArgumentException(
            "Selecciona el vehículo para calcular los viajes."
        );
    }

    $viajes = (int)$cantidad;
    if ($viajes > 500) {
    throw new InvalidArgumentException(
        "Divide la operación en menos de 500 viajes."
    );
}
}
        
    }
    if ($plan !== null) {

        $viajes = (int)$plan["viajes"];

        if (
            $viajes < 1 ||
            $viajes > 500 ||
            (int)$plan["vehiculo_id"] !== $vehiculo
        ) {

            throw new InvalidArgumentException(
                "La planificación del transporte no es válida."
            );

        }

    } elseif ($destino && $vehiculo) {
        $v = $this->filaCosteo('SELECT unidad_capacidad,capacidad,carga_util_kg FROM vehiculos_costeo WHERE corp_id=? AND id=? AND activo=1 AND eliminado=0',[$corp,$vehiculo]);
        if (!$v || $v['unidad_capacidad'] !== $p['unidad'] || (float)$v['capacidad'] <= 0) throw new InvalidArgumentException('El vehículo debe tener capacidad en la unidad base del material.');
        $cap = (float)$v['capacidad'];
        if ((int)$p['permite_mezcla']) {
            if ($factor > $cap+1e-9) throw new InvalidArgumentException('La presentación supera la capacidad del vehículo.');
            $viajes = (int)$cantidad;
            
        } else $viajes = max(1,(int)ceil($base/$cap-1e-9));
        if ($viajes>500) throw new InvalidArgumentException('Divide la operación en menos de 500 viajes.');
        if ($pesoCompleto && (float)$v['carga_util_kg']>0) {
            $pesoViaje = (int)$p['permite_mezcla'] ? $peso/$viajes : $peso/$base*min($base,$cap);
            if ($pesoViaje > (float)$v['carga_util_kg']+1e-9) throw new InvalidArgumentException('La carga prevista supera el peso útil del vehículo.');
        } else $avisos[] = 'Capacidad por peso pendiente de verificar; el precio no autoriza el despacho.';
    } elseif ($destino) $avisos[] = 'Vehículo y capacidad pendientes de asignar.';
    if ($tarifa) {
        $multiplicador = match ($tarifa['unidad_cobro']) {
            'BOTE' => $p['codigo'] === 'BOTE' ? $cantidad : null,
            'VIAJE' => $viajes,
            'ENTREGA' => 1,
            'M3' => $p['unidad']==='M3' ? $base : null,
            'PZA' => $p['unidad']==='PZA' ? $base : null,
            'MILLAR' => $p['unidad']==='PZA' ? $base/1000 : null,
            'TON' => $p['unidad']==='KG' ? $base/1000 : ($p['unidad']==='TON' ? $base : null),
            default => null
        };
        if ($multiplicador === null || $multiplicador<=0) throw new InvalidArgumentException('Unidad de cobro de flete incompatible con la presentación.');
        $flete = (int)round($this->enteroCosteo($tarifa['importe'],2)*$multiplicador,0,PHP_ROUND_HALF_UP);
    }
    if ($subtotal<=0 || $subtotal+$flete>9999999999) throw new InvalidArgumentException('Total fuera de rango.');
    return ['material'=>$p['material'],'presentacion'=>$p['nombre'],'cantidad'=>$cantidad,'cantidad_base'=>$base,
    
    'unidad_base'=>$p['unidad'],'viajes'=>$viajes,'precio_destino'=>$directo,'tarifa_id'=>$tarifa ? (int)$tarifa['id'] : null,'subtotal'=>$mxn($subtotal),'flete'=>$mxn($flete),'total'=>$mxn($subtotal+$flete),'componentes'=>$detalle,'avisos'=>$avisos];
}

private function cotizarArticuloVenta(array $ctx, array $item): array {
    $corp = $ctx["corp"];
    $id = $this->idCosteo($item, "product_id");

    $producto = $this->filaCosteo(
        "SELECT * FROM products
         WHERE corp_id=? AND id=? AND eliminado=0 LIMIT 1",
        [$corp,$id]
    );

    if (!$producto) {
        throw new InvalidArgumentException("El producto ya no está disponible.");
    }

    $especial = $producto["modo_precio"] === "ESPECIAL";
    $variable = !$especial && (int)$producto["precio_variable"] === 1;
    $mxn = static fn($c) => number_format($c / 100,2,'.','');

    $r = [
        "producto_id" => $id,
        "tipo_producto" => $producto["tipo_producto"],
        "nombre" => $producto["name"],
        "codigo" => $producto["code"] ?? "",
        "unidad" => $producto["unit"] ?? "",
        "unidad_base" => $producto["unit"] ?? "",
        "especial" => $especial,
        "variable" => $variable,
        "presentacion_id" => 0,
        "presentaciones" => [],
        "presentacion" => null,
        "vehiculo_id" => 0,
        "logistica" => null,
        "tipo_precio_id" => $ctx["tipo_precio_id"],
        "destino_id" => $ctx["destino_id"],
        "destino_nombre" => $ctx["destino_nombre"],
        "precio" => "",
        "subtotal" => "",
        "flete" => "0.00",
        "total" => "",
        "error" => ""
    ];

    try {
        //$cantidad100 = $this->centavosVenta($item["cantidad"] ?? "");

        $cantidad1000 = $this->cantidadMilesimasVenta(
            $item["cantidad"] ?? ""
        );

        $cantidad100 =
            $cantidad1000 !== null &&
            $cantidad1000 % 10 === 0
                ? intdiv($cantidad1000, 10)
                : null;

        if ($especial) {
            $m = $this->filaCosteo(
                "SELECT id,unidad,grupo_flete,peso_unitario_kg FROM materiales_costeo
                 WHERE corp_id=? AND producto_id=?
                   AND activo=1 AND eliminado=0 LIMIT 1",
                [$corp,$id]
            );

            if (!$m) {
                throw new InvalidArgumentException("Configura el material relacionado con este producto.");
            }

            if ($m["unidad"] !== $producto["unit"]) {
                throw new InvalidArgumentException("La unidad base del material no coincide con el producto.");
            }

            $opciones = $this->filasCosteo(
                "SELECT id,codigo,nombre,cantidad_entera,
                        factor_numerador,factor_denominador
                 FROM materiales_presentaciones
                 WHERE corp_id=? AND material_id=?
                   AND activo=1 AND eliminado=0 AND permite_venta=1
                   AND factor_numerador>0 AND factor_denominador>0
                 ORDER BY factor_numerador/factor_denominador,id",
                [$corp,$m["id"]]
            );

            $perfil = $this->perfilMaterialCosteo($corp,(int)$m["id"]);
            
            $opciones = array_values(array_filter(
                $opciones,
                fn($p) => $this->presentacionPermitida($perfil,$p["codigo"])
            ));

            $r["presentaciones"] = $opciones;
            $r["unidad_base"] = $m["unidad"];

            if (!$opciones) {
                throw new InvalidArgumentException("El material no tiene presentaciones de venta.");
            }

            $seleccion = $this->idCosteo([
                "id" => $item["presentacion_id"] ?? 0
            ],"id",true);

            $p = null;

            foreach ($opciones as $opcion) {
                if ($seleccion > 0 && (int)$opcion["id"] === $seleccion) {
                    $p = $opcion;
                    break;
                }

                if ($seleccion === 0 && $opcion["codigo"] === $m["unidad"]) {
                    $p = $opcion;
                }
            }

            if ($seleccion > 0 && !$p) {
                throw new InvalidArgumentException("Selecciona una presentación disponible.");
            }

            if ($seleccion === 0 && $m["grupo_flete"] === "CEMENTO") {
                $bultos = array_values(array_filter(
                    $opciones, static fn($o) => str_starts_with($o["codigo"],"BULTO_")
                ));

                if (count($bultos) === 1) $p = $bultos[0];
            }

            $p ??= $opciones[0];

            $r["presentacion_id"] = (int)$p["id"];
            $r["presentacion"] = $p["nombre"];
            $r["unidad"] = $p["codigo"];
            $r["cantidad_entera"] = (int)$p["cantidad_entera"];
            $r["material_id"] = (int)$m["id"];
            $r["grupo_flete"] = $m["grupo_flete"];
            $r["factor_numerador"] = (int)$p["factor_numerador"];
            $r["factor_denominador"] = (int)$p["factor_denominador"];

            if (!$ctx["lista_costeo_id"]) {
                throw new InvalidArgumentException(
                    "La lista de precios del cliente no está vinculada con los materiales."
                );
            }

            if (!$cantidad100 || $cantidad100 > 10000000) {
                throw new InvalidArgumentException("Indica una cantidad válida.");
            }

            $vehiculoId = 0;
            $logistica = null;

            // SOLAMENTE PARA ENTREGAS REGISTRADAS

            if ($ctx["destino_id"] > 0) {

                $vehiculoManual = $this->idCosteo(
                    [
                        "id" => $item["vehiculo_id"] ?? 0
                    ],
                    "id",
                    true
                );

                $presentacionLogistica = array_merge(
                    $p,
                    [
                        "unidad" => $m["unidad"],
                        "peso_unitario_kg" => $m["peso_unitario_kg"]
                    ]
                );

                $logistica = $this->planificarVehiculoVenta(
                    $corp,
                    $ctx["destino_id"],
                    $presentacionLogistica,
                    $cantidad100,
                    $vehiculoManual
                );

                $r["logistica"] = $logistica;

                if ($logistica["error"] !== "") {

                    throw new InvalidArgumentException(
                        $logistica["error"]
                    );

                }

                $vehiculoId = $logistica["vehiculo_id"];

            }

            $r["vehiculo_id"] = $vehiculoId;

            $calculo = $this->calcularComercialCosteo($corp, [
                "material_id" => (int)$m["id"],
                "presentacion_id" => (int)$p["id"],
                "lista_id" => $ctx["lista_costeo_id"],
                "destino_id" => $ctx["destino_id"],
                "vehiculo_id" => $vehiculoId,
                "cantidad" => $mxn($cantidad100)
            ], [
                "producto" => $producto,
                "tipo_precio_id" => $ctx["tipo_precio_id"],
                "logistica" => $logistica
            ]);

            $r["precio"] = $calculo["componentes"][0]["precio"];
            $r["subtotal"] = $calculo["subtotal"];
            $r["flete"] = $calculo["flete"];
            $r["total"] = $calculo["total"];
            $r["tarifa_id"] = $calculo["tarifa_id"];
            $r["precio_historial_id"] = $calculo["componentes"][0]["precio_id"];
            $r["derivado"] = $calculo["componentes"][0]["derivado"] ?? false;
            $r["precio_destino"] = $calculo["precio_destino"];
            $r["cantidad_base"] = $calculo["cantidad_base"];
            $r["cantidad_base_inventario"] = $this->cantidadBaseAlmacen($cantidad100, (int)$p["factor_numerador"], (int)$p["factor_denominador"]);
            $r["avisos"] = $calculo["avisos"];

        } else {
            if (!$cantidad1000 || $cantidad1000 > 100000000) {
                throw new InvalidArgumentException(
                    "Indica una cantidad válida."
                );
            }

            if ($variable) {

                // PERMITIR LA CAPTURA LIBRE DEL PRECIO VARIABLE

                $precio = $this->centavosVenta(
                    $item["precio"] ?? ""
                );

                if (
                    $precio === null ||
                    $precio <= 0 ||
                    $precio > 100000000
                ) {

                    throw new InvalidArgumentException(
                        "Captura un precio mayor a $0.00 y válido."
                    );

                }

            } else {

                $resultado = $this->precioCatalogoVenta(
                    $producto,
                    $ctx["tipo_precio_id"],
                    $cantidad1000,
                    $ctx["precio_por_cantidad"]
                );

                $precio = $resultado["centavos"];

                $r["tipo_precio_id"] = $resultado["tipo_precio_id"];

                // VALIDAR PRECIO AUTOMÁTICO DEL CATÁLOGO

                if (
                    $precio === null ||
                    $precio <= 0 ||
                    $precio > 100000000
                ) {

                    throw new InvalidArgumentException(
                        "El producto no tiene un precio válido."
                    );

                }

                $r["precio_catalogo"] = $mxn($precio);
                $r["precio_editado"] = false;

                // PRECIO MANUAL EXCLUSIVO DE LA VENTA

                if (
                    array_key_exists("precio_manual_venta", $item) &&
                    $item["precio_manual_venta"] !== null
                ) {

                    $precioManual = $this->centavosVenta(
                        $item["precio_manual_venta"]
                    );

                    $minimo = $this->centavosVenta(
                        $producto["min_price"] ?? ""
                    ) ?? 0;

                    if (
                        $precioManual === null ||
                        $precioManual <= 0 ||
                        $precioManual < $minimo ||
                        $precioManual > 100000000
                    ) {

                        throw new InvalidArgumentException(
                            "El precio manual no es válido o es menor al permitido."
                        );

                    }

                    $r["precio_editado"] = $precioManual !== $precio;

                    $precio = $precioManual;

                }

            }

            if ($r["unidad"] === "") {
                throw new InvalidArgumentException("El producto no tiene unidad configurada.");
            }

            $importe = intdiv($cantidad1000 * $precio + 500, 1000);

            $r["precio"] = $mxn($precio);
            $r["subtotal"] = $mxn($importe);
            $r["total"] = $mxn($importe);
        }

    } catch (InvalidArgumentException $e) {
        $r["error"] = $e->getMessage();
        $r["error_clave"] = $e->getCode() === 4601
        ? "FLETE_NO_CONFIGURADO" : "ARTICULO_INVALIDO";
    }

    return $r;
}

public function calcularPreciosVenta(array $data): array {
    $json = [];

    try {
        $venta = json_decode($data["venta"] ?? "{}",true,32,JSON_THROW_ON_ERROR);

        if (!is_array($venta) || !in_array($venta["tipo"] ?? "", ["nota","rapida","cotizacion"], true)) {
            throw new InvalidArgumentException("Modalidad de venta inválida.");
        }

        $items = $venta["items"] ?? [];

        if (!is_array($items) || count($items) > 100) {
            throw new InvalidArgumentException("Revisa los artículos de la venta.");
        }

        $ctx = $this->contextoComercialVenta($venta, $venta["tipo"] === "rapida", $venta["tipo"] === "cotizacion");
        $resultados = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException("Artículo inválido.");
            }

            $idFila = $this->idCosteo($item,"id");

            try {
                $r = $this->cotizarArticuloVenta($ctx,$item);
            } catch (InvalidArgumentException $e) {
                $r = ["error" => $e->getMessage()];
            }

            $r["id"] = $idFila;
            $resultados[] = $r;
        }

        $json["results"] = [
            "items" => $resultados,
            "lista_nombre" => $ctx["lista_nombre"],
            "tipo_precio_id" => $ctx["tipo_precio_id"],
            "destino_nombre" => $ctx["destino_nombre"]
        ];
        $json["status"] = "ok";
        $json["answer"] = "Precios calculados correctamente.";
        $json["code"] = 200;

    } catch (DomainException $e) {
        $json = ["status"=>"warning","answer"=>$e->getMessage(),"code"=>403];

    } catch (InvalidArgumentException | JsonException $e) {
        $json = ["status"=>"warning","answer"=>$e->getMessage(),"code"=>400];

    } catch (Throwable $e) {
        error_log("Precios de venta: ".$e->getMessage());
        $json = ["status"=>"error","answer"=>"No fue posible calcular los precios.","code"=>500];
    }

    return $json;
}

private function prepararArticulosVenta(array $venta, array $ctx): array {
    $items = [];
    $totalCentavos = 0;
    $mxn = static fn($c) => number_format($c / 100,2,'.','');

    foreach ($venta["items"] as $i => $item) {
        if (!is_array($item)) {
            throw new InvalidArgumentException("Artículo inválido.");
        }

        $cantidad1000 = $this->cantidadMilesimasVenta(
            $item["cantidad"] ?? ""
        );

        if (!$cantidad1000 || $cantidad1000 > 100000000) {
            throw new InvalidArgumentException(
                "Revisa la cantidad del artículo ".($i+1)."."
            );
        }

        $productoId = $this->idCosteo([
            "id" => $item["product_id"] ?? 0
        ],"id",true);

        $detalle = null;
        $flete = 0;

        if ($productoId > 0) {
            
            try {
    $r = $this->cotizarArticuloVenta($ctx,$item);
} catch (InvalidArgumentException $e) {
    throw new InvalidArgumentException($e->getMessage(),409);
}

            if ($r["error"] !== "") {
                throw new InvalidArgumentException(
                    $r["nombre"].": ".$r["error"],409
                );
            }

            $precio = $this->centavosVenta($r["precio"]);
            $importe = $this->centavosVenta($r["subtotal"]);
            $flete = $this->centavosVenta($r["flete"]);

            // COMPROBAR LA PLANIFICACIÓN ACEPTADA POR EL OPERADOR

            if (!empty($r["logistica"])) {

                $vehiculoCotizado = $this->idCosteo(
                    [
                        "id" => $item["vehiculo_cotizado_id"] ?? 0
                    ],
                    "id",
                    true
                );

                $viajesCotizados = $this->enteroProducto(
                    $item["viajes_cotizados"] ?? 0,
                    "viajes_cotizados",
                    0,
                    500
                );

                if (

                    $vehiculoCotizado !== (int)$r["vehiculo_id"] ||

                    $viajesCotizados !== (int)$r["logistica"]["viajes"]

                ) {

                    throw new InvalidArgumentException(

                        "Cambió la planificación del transporte de " .
                        $r["nombre"] .
                        ". Revisa el vehículo y los importes.",

                        409

                    );

                }

            }

            // Comprobar exactamente el precio aceptado por el vendedor.
            if (
                $this->centavosVenta($item["precio"] ?? "") !== $precio ||
                $this->centavosVenta($item["total_cotizado"] ?? "") !== $importe + $flete ||
                (int)($item["presentacion_id"] ?? 0) !== $r["presentacion_id"] ||
                (int)($item["tipo_precio_aplicado"] ?? 0) !== $r["tipo_precio_id"]
            ) {
                throw new InvalidArgumentException(
                    "Cambió el precio de ".$r["nombre"].". Revisa los importes antes de continuar.",
                    409
                );
            }

            $nombre = $r["nombre"];
            $codigo = $r["codigo"];
            $unidad = $r["unidad"];

            if ($r["especial"]) {
                $nombre .= " - ".$r["presentacion"];
            }

            if (strlen($nombre) > 200 || strlen($codigo) > 80 ||
                strlen($unidad) > 40 || $unidad === "") {
                throw new InvalidArgumentException("Revisa la descripción o unidad del producto.");
            }

            $detalle = $r;

            unset(
                $detalle["presentaciones"],
                $detalle["error"]
            );

            // No necesitamos guardar todas las alternativas evaluadas.

            if (isset($detalle["logistica"]["opciones"])) {

                unset(
                    $detalle["logistica"]["opciones"]
                );

            }

           $detalle["cantidad"] = number_format($cantidad1000 / 1000, 3, ".", "");

        } else {
            if (($item["origen"] ?? "") !== "MANUAL") {
                throw new InvalidArgumentException("Selecciona el producto del catálogo.");
            }

            $nombre = $this->textoVenta($item,"nombre",200);
            $codigo = $this->textoVenta($item,"codigo",80);

            // Evitar registrar un producto existente como manual
            // para omitir sus precios comerciales.
            $existente = $this->filaCosteo(
                "SELECT id FROM products
                 WHERE corp_id=? AND eliminado=0
                   AND (name=? OR (?<>'' AND (code=? OR barcode=?)))
                 LIMIT 1",
                [$ctx["corp"],$nombre,$codigo,$codigo,$codigo]
            );

            if ($existente) {
                throw new InvalidArgumentException(
                    "Selecciona ".$nombre." desde el catálogo de productos."
                );
            }

            $unidad = $this->unidadVenta($item,$codigo);
            $precio = $this->centavosVenta($item["precio"] ?? "");

            if ($nombre === "" || $precio === null || $precio > 100000000) {
                throw new InvalidArgumentException("Revisa el artículo ".($i+1).".");
            }

            $importe = intdiv(
                $cantidad1000 * $precio + 500,
                1000
            );
        }

        $totalCentavos += $importe + $flete;

        if ($totalCentavos > 9999999999) {
            throw new InvalidArgumentException("El total supera el máximo permitido.");
        }

        $items[] = [
            "producto_id" => $productoId ?: null,
            "nombre" => $nombre,
            "codigo" => $codigo,
            "unidad" => $unidad,
            "cantidad" => number_format($cantidad1000 / 1000, 3, ".", ""),
            "precio" => $mxn($precio),
            "importe" => $mxn($importe),
            "detalle_comercial" => $detalle,
            "es_flete" => 0
        ];

        if ($flete > 0) {
            $items[] = [
                "producto_id" => null,
                "nombre" => "Flete del artículo ".($i+1),
                "codigo" => "",
                "unidad" => "SERV",
                "cantidad" => "1.00",
                "precio" => $mxn($flete),
                "importe" => $mxn($flete),
                "detalle_comercial" => $detalle,
                "es_flete" => 1
            ];
        }
    }

    if ($totalCentavos <= 0) {
        throw new InvalidArgumentException("El total de la venta debe ser mayor que cero.");
    }

    return ["items"=>$items,"totalCentavos"=>$totalCentavos];
}

private function insertarArticulosVenta(int $idVenta, array $items): void {
    $corp = $this->corpClientes();

    $stmt = $this->conn->prepare(
        "INSERT INTO sale_items
         (corp_id, sale_id, product_id, quantity, price, total,
          item_origin, manual_name, manual_code, unit_code,
          detalle_comercial, es_flete)
         VALUES (?,?,?,?,?,?,'MANUAL',?,?,?,?,?)"
    );

    if (!$stmt) {
        throw new RuntimeException($this->conn->error, (int)$this->conn->errno);
    }

    $productoId = null;
    $cantidad = $precio = $importe = "";
    $nombre = $codigo = $unidad = "";
    $detalle = null;
    $esFlete = 0;

    try {
        if (!$stmt->bind_param(
            "siisssssssi",
            $corp, $idVenta, $productoId, $cantidad, $precio,
            $importe, $nombre, $codigo, $unidad, $detalle, $esFlete
        )) {
            throw new RuntimeException($stmt->error, (int)$stmt->errno);
        }

        foreach ($items as $item) {
            $productoId = $item["producto_id"];
            $cantidad = $item["cantidad"];
            $precio = $item["precio"];
            $importe = $item["importe"];
            $nombre = $item["nombre"];
            $codigo = $item["codigo"];
            $unidad = $item["unidad"];
            $esFlete = $item["es_flete"];

            $detalle = $item["detalle_comercial"] === null
                ? null
                : json_encode(
                    $item["detalle_comercial"],
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                );

            if (!$stmt->execute()) {
                throw new RuntimeException($stmt->error);
            }
        }

    } finally {
        $stmt->close();
    }
}

private function ventaRegistradaComercial(
    string $token, string $tipo, string $hash
): ?array {
    $r = $this->filaCosteo(
        "SELECT id,sale_kind,note_folio,ticket_barcode,
                total_amount,payment_method,solicitud_hash,inventario_estado,cancelado,eliminado
         FROM sales WHERE corp_id=? AND request_token=? LIMIT 1",
        [$this->corpClientes(),$token]
    );

    if (!$r) return null;

    if ((int)$r["cancelado"] === 1 || (int)$r["eliminado"] === 1) {
        return [
            "status"=>"warning",
            "answer"=>"La solicitud pertenece a una venta que ya no está vigente.",
            "code"=>409
        ];
    }

    if ($r["sale_kind"] !== $tipo || !$r["solicitud_hash"] ||
        !hash_equals($r["solicitud_hash"],$hash)) {
        return [
            "status"=>"warning",
            "answer"=>"La solicitud ya corresponde a otra operación. Verifica el historial.",
            "code"=>409
        ];
    }

    $pendiente = (int)$r["inventario_estado"] === 1 &&
        !$this->recuperarInventarioVentas($this->corpClientes());

    return [
        "status"=>"ok",
        "answer"=>$pendiente
            ? "Venta registrada; inventario pendiente. No repitas la operación."
            : "La venta ya estaba registrada; no se duplicó.",
        "results"=>[
            "id"=>(int)$r["id"],
            "folio"=>$r["note_folio"],
            "referencia"=>$r["ticket_barcode"],
            "total"=>$r["total_amount"],
            "forma_pago"=>$r["payment_method"],
            "inventario_pendiente"=>$pendiente,
            "duplicada"=>true
        ],
        "code"=>200
    ];
}

private function guardarContextoVenta(
    int $idVenta,
    array $ctx,
    string $hash,
    ?int $comisionId = null
): void {

    $stmt = $this->ejecutarSqlVenta(
        "UPDATE sales
         SET destino_id = ?,
             destino_nombre = ?,
             tipo_precio_id = ?,
             solicitud_hash = ?,
             comision_id = ?
         WHERE corp_id = ?
           AND id = ?",
        "isisisi",
        [
            $ctx["destino_id"] ?: null,
            $ctx["destino_nombre"],
            $ctx["tipo_precio_id"],
            $hash,
            $comisionId,
            $ctx["corp"],
            $idVenta
        ]
    );

    $stmt->close();

}

public function getCatalogosCosteo(array $data = []): array {
    $json = [];

    try {
        if (!$this->conn) {
            throw new RuntimeException('Conexión no disponible.');
        }
        $corp = $this->corpCosteo();

        $stmt = $this->ejecutarSqlVenta(
        "SELECT role_id FROM users
         WHERE corp_id = ?
           AND id = ?
           AND is_active = 1
         LIMIT 1",
        "si", [$this->corpOrigenId, $this->usuarioOperador]
    );
        $operador = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$operador || (int)$operador['role_id'] !== 1) {
            throw new DomainException(
                'Solo administración puede consultar costos y utilidades.'
            );
        }

        
$incluirEliminados = ($data['incluir_eliminados'] ?? '0') === '1';
$filtro = $incluirEliminados ? '' : ' AND eliminado=0';
$filtroTarifa = $incluirEliminados ? '' :
    ' AND t.eliminado=0 AND m.activo=1 AND m.eliminado=0 AND l.activo=1 AND l.eliminado=0';

$sqls = [
    'materiales' => "SELECT id,producto_id,codigo,nombre,unidad,costo_unitario,grupo_flete,peso_unitario_kg,activo,eliminado
        FROM materiales_costeo WHERE corp_id=? AND activo=1 {$filtro} ORDER BY nombre",

    'listas' => "SELECT
        id,
        nombre,
        tipo_precio_id,
        activo,
        eliminado

    FROM listas_precios_costeo

    WHERE corp_id = ?
      AND activo = 1 {$filtro}

    ORDER BY
        tipo_precio_id IS NULL,
        tipo_precio_id,
        nombre",

    'vehiculos' => "SELECT id,nombre,tipo,unidad_capacidad,capacidad,
        rendimiento_km_litro,precio_combustible_litro,
costo_fijo_viaje,vin,tipo_transporte,
        configuracion_vehicular,peso_bruto_kg,carga_util_kg,
        tanque_litros,combustible,activo,eliminado
        FROM vehiculos_costeo WHERE corp_id=? AND activo=1 {$filtro} ORDER BY nombre",

    'destinos' => "SELECT
    id, nombre, distancia_ida_km, casetas_por_viaje,
    calle, numero_exterior, numero_interior, colonia,
    municipio, estado, codigo_postal, referencias,
    latitud, longitud, activo, eliminado
    FROM destinos_costeo
    WHERE corp_id=? AND activo=1 {$filtro}
    ORDER BY nombre",

    'tarifas' => "SELECT t.material_id,t.lista_id,t.recargo_pct,t.activo,t.eliminado,
        COALESCE(m.nombre,'Material no disponible') AS material_nombre,
        COALESCE(l.nombre,'Lista no disponible') AS lista_nombre
        FROM tarifas_material_costeo t
        LEFT JOIN materiales_costeo m ON m.corp_id=t.corp_id AND m.id=t.material_id
        LEFT JOIN listas_precios_costeo l ON l.corp_id=t.corp_id AND l.id=t.lista_id
        WHERE t.corp_id=? AND t.activo=1 {$filtroTarifa}
        ORDER BY material_nombre,lista_nombre",
    'presentaciones' => "SELECT p.*,m.nombre AS material_nombre FROM materiales_presentaciones p
        JOIN materiales_costeo m ON m.corp_id=p.corp_id AND m.id=p.material_id
        WHERE p.corp_id=? AND p.activo=1 AND p.eliminado=0 AND m.activo=1 AND m.eliminado=0
        ORDER BY m.nombre,p.factor_numerador/p.factor_denominador,p.id"
];


        $resultados = [];

        foreach ($sqls as $clave => $sql) {
            $stmt = $this->ejecutarSqlVenta($sql, "s", [$corp]);
            $resultados[$clave] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        $perfiles = [];

foreach ($resultados["materiales"] as $m) {
    $perfiles[(int)$m["id"]] = $this->perfilMaterialCosteo($corp,(int)$m["id"]);
}

$resultados["presentaciones"] = array_values(array_filter(
    $resultados["presentaciones"],
    fn($p) => $this->presentacionPermitida(
        $perfiles[(int)$p["material_id"]] ?? "NORMAL",
        $p["codigo"]
    )
));

        $json = [
            'status' => 'ok',
            'answer' => 'Catálogos consultados.',
            'results' => $resultados,
            'code' => 200
        ];

    } catch (DomainException $e) {
        $json = [
            'status' => 'warning',
            'answer' => $e->getMessage(),
            'code' => 403
        ];

    } catch (Throwable $e) {
        error_log($e->getMessage());
        

        $json = [
            'status' => 'error',
            'answer' => 'No fue posible consultar los catálogos.',
            'code' => 500
        ];
    }

    return $json;
}


public function cotizarMaterial(array $data, bool $guardar = false): array {
    $json = [];

    try {
        if (!$this->conn) {
            throw new RuntimeException('Conexión no disponible.');
        }
        $corp = $this->corpCosteo();

        if (!isset($data['datos']) || !is_string($data['datos'])) {
            throw new InvalidArgumentException('Faltan los datos de la cotización.');
        }

        $d = json_decode($data['datos'], true, 32, JSON_THROW_ON_ERROR);

        if (!is_array($d)) {
            throw new InvalidArgumentException('Los datos deben ser un objeto JSON.');
        }

        // 1. VALIDAR IDENTIFICADORES
        $ids = [];

        foreach (['material_id','vehiculo_id','destino_id','lista_id'] as $clave) {
            $id = filter_var(
                $d[$clave] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($id === false || $id === null) {
                throw new InvalidArgumentException(
                    'Selecciona material, vehículo, destino y lista válidos.'
                );
            }

            $ids[$clave] = (int)$id;
        }

        $cantidad = $this->enteroCosteo($d['cantidad'] ?? '', 2);

        if ($cantidad < 1 || $cantidad > 10000000) {
            throw new InvalidArgumentException(
                'Cantidad permitida: 0.01 a 100,000.00.'
            );
        }

        $cliente = $d['cliente'] ?? '';

        if (!is_string($cliente)) {
            throw new InvalidArgumentException('El nombre del cliente es inválido.');
        }

        $cliente = trim($cliente);

        if (strlen($cliente) > 400 ||
            preg_match_all('/./us', $cliente) > 100 ||
            str_contains($cliente, "\0")) {
            throw new InvalidArgumentException('Nombre de cliente inválido.');
        }

        $solicitud = $d['solicitud_id'] ?? '';

        if (!is_string($solicitud)) {
            throw new InvalidArgumentException('Identificador de solicitud inválido.');
        }

        if ($guardar && ($cliente === '' ||
            !preg_match('/^[a-f0-9]{32}$/D', $solicitud))) {
            throw new InvalidArgumentException(
                'Para guardar, indica cliente y solicitud_id hexadecimal de 32 caracteres.'
            );
        }

        // 2. VALIDAR GASTOS CAPTURADOS
        $entradas = [];

        foreach ([
            'precio_diesel_litro',
            'chofer_por_viaje',
            'carga_por_viaje',
            'descarga_por_viaje',
            'flete_contratado_por_viaje',
            'otros_gastos_total'
        ] as $clave) {
            $entradas[$clave] = $this->enteroCosteo($d[$clave] ?? '0', 2);

            if ($entradas[$clave] > 100000000) {
                throw new InvalidArgumentException(
                    'Hay un gasto por encima del máximo permitido.'
                );
            }
        }

        $normalizado = array_merge(
            $ids,
            ['cantidad' => $cantidad, 'cliente' => $cliente],
            $entradas
        );

        $huella = hash(
            'sha256',
            json_encode($normalizado, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
        );

        // 3. VALIDAR PERMISOS
            $stmt = $this->ejecutarSqlVenta(
        "SELECT role_id FROM users
         WHERE corp_id = ?
           AND id = ?
           AND is_active = 1
         LIMIT 1",
        "si", [$this->corpOrigenId, $this->usuarioOperador]
    );

        $operador = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$operador || (int)$operador['role_id'] !== 1) {
            throw new DomainException(
                'Solo administración puede calcular y guardar costos.'
            );
        }

        // 4. EVITAR SOLICITUDES DUPLICADAS
        if ($guardar) {
            $stmt = $this->ejecutarSqlVenta(
                'SELECT id,huella,precio_unitario,total_venta,utilidad
                 FROM cotizaciones_costeo
                 WHERE corp_id=? AND solicitud_id=? LIMIT 1',
                'ss',
                [$corp,$solicitud]
            );

            $anterior = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        } else {
            $anterior = null;
        }

        if ($anterior) {
            if (!hash_equals($anterior['huella'], $huella)) {
                throw new InvalidArgumentException(
                    'Este identificador ya se utilizó con datos distintos.'
                );
            }

            $json = [
                'status' => 'ok',
                'answer' => 'La cotización ya estaba guardada.',
                'results' => [
                    'id' => (int)$anterior['id'],
                    'precio_unitario' => $anterior['precio_unitario'],
                    'total_venta' => $anterior['total_venta'],
                    'utilidad' => $anterior['utilidad'],
                    'duplicada' => true
                ],
                'code' => 200
            ];
        } else {
            // 5. OBTENER DATOS REALES DESDE MYSQL
            
$stmt = $this->ejecutarSqlVenta(
    "SELECT
        m.nombre AS material,m.unidad,m.costo_unitario,
        v.nombre AS vehiculo,v.tipo,v.tipo_transporte,
        v.combustible,v.unidad_capacidad,v.capacidad,
        v.rendimiento_km_litro,v.costo_fijo_viaje,
        z.nombre AS destino,z.distancia_ida_km,
        z.casetas_por_viaje,
        l.nombre AS lista,t.recargo_pct
    FROM materiales_costeo m
    INNER JOIN tarifas_material_costeo t
        ON t.corp_id=m.corp_id AND t.material_id=m.id
        AND t.lista_id=?
        AND t.activo=1 AND t.eliminado=0
    INNER JOIN listas_precios_costeo l
        ON l.corp_id=m.corp_id AND l.id=t.lista_id
        AND l.activo=1 AND l.eliminado=0
    INNER JOIN vehiculos_costeo v
        ON v.corp_id=m.corp_id AND v.id=?
        AND v.activo=1 AND v.eliminado=0
    INNER JOIN destinos_costeo z
        ON z.corp_id=m.corp_id AND z.id=?
        AND z.activo=1 AND z.eliminado=0
    WHERE m.corp_id=? AND m.id=?
        AND m.activo=1 AND m.eliminado=0
    LIMIT 1",
    "iiisi",
    [
        $ids['lista_id'],
        $ids['vehiculo_id'],
        $ids['destino_id'],
        $corp,$ids['material_id']
    ]
);


            $cat = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$cat) {
                throw new InvalidArgumentException(
                    'Material, lista, vehículo o destino no disponibles.'
                );
            }


if ($cat['tipo_transporte'] !== 'TERRESTRE') {
    throw new InvalidArgumentException(
        'El cálculo actual está disponible para transporte terrestre.'
    );
}

if ($cat['tipo'] === 'PROPIO' &&
    $cat['combustible'] !== null &&
    $cat['combustible'] !== 'DIESEL') {
    throw new InvalidArgumentException(
        'Este combustible requiere configurar su método de costeo antes de cotizar.'
    );
}


            if ($cat['unidad'] !== $cat['unidad_capacidad']) {
                throw new InvalidArgumentException(
                    'Material y vehículo deben usar la misma unidad de capacidad.'
                );
            }

            // 6. CALCULAR CANTIDAD DE VIAJES
            $cap = $this->enteroCosteo($cat['capacidad'], 2);
            $costo8 = $this->enteroCosteo($cat['costo_unitario'], 8);
            $recargo100 = $this->enteroCosteo($cat['recargo_pct'], 2);

            if ($cap <= 0 || $costo8 > 10000000000000 || $recargo100 > 20000) {
                throw new InvalidArgumentException(
                    'Revisa capacidad, costo del material o porcentaje de utilidad.'
                );
            }

            $viajes = intdiv($cantidad + $cap - 1, $cap);

            if ($viajes > 500) {
                throw new InvalidArgumentException(
                    'Se requieren más de 500 viajes; divide la operación.'
                );
            }

            // Importe del material en centavos.
            $costoMaterial = (int)round(($costo8 / 100000000) * $cantidad, 0, PHP_ROUND_HALF_UP);

            // 7. CALCULAR GASTOS LOGÍSTICOS
            $costoFijo = $this->enteroCosteo($cat['costo_fijo_viaje'], 2);
            $casetas = $this->enteroCosteo($cat['casetas_por_viaje'], 2);
            $distancia = $this->enteroCosteo($cat['distancia_ida_km'], 2);
            $rendimiento = $this->enteroCosteo($cat['rendimiento_km_litro'], 2);

            if ($distancia > 500000) {
                throw new InvalidArgumentException(
                    'Distancia superior a 5,000 km por trayecto.'
                );
            }

            $costos = [
                'COMBUSTIBLE' => 0,
                'CASETAS' => 0,
                'CHOFER' => 0,
                'CARGA' => $entradas['carga_por_viaje'] * $viajes,
                'DESCARGA' => $entradas['descarga_por_viaje'] * $viajes,
                'VEHICULO' => 0,
                'FLETE_CONTRATADO' => 0,
                'OTROS' => $entradas['otros_gastos_total']
            ];

            if ($cat['tipo'] === 'PROPIO') {
                if ($rendimiento <= 0 ||
                    $entradas['precio_diesel_litro'] <= 0 ||
                    $distancia <= 0) {
                    throw new InvalidArgumentException(
                        'Configura distancia, rendimiento y precio del combustible para vehículo propio.'
                    );
                }

                if ($entradas['flete_contratado_por_viaje'] > 0) {
                    throw new InvalidArgumentException(
                        'No agregues flete contratado a un vehículo propio.'
                    );
                }

                $numerador = $distancia * 2 * $viajes *
                    $entradas['precio_diesel_litro'];

                $costos['COMBUSTIBLE'] = intdiv(
                    $numerador + intdiv($rendimiento, 2),
                    $rendimiento
                );

                $costos['CASETAS'] = $casetas * $viajes;
                $costos['CHOFER'] = $entradas['chofer_por_viaje'] * $viajes;
                $costos['VEHICULO'] = $costoFijo * $viajes;
            } else {
                if ($entradas['flete_contratado_por_viaje'] <= 0) {
                    throw new InvalidArgumentException(
                        'Indica el costo del flete contratado.'
                    );
                }

                if ($entradas['precio_diesel_litro'] ||
                    $entradas['chofer_por_viaje']) {
                    throw new InvalidArgumentException(
                        'No dupliques chofer ni combustible incluidos en el flete contratado.'
                    );
                }

                $costos['FLETE_CONTRATADO'] =
                    $entradas['flete_contratado_por_viaje'] * $viajes;
            }

            // 8. COSTO TOTAL, PRECIO Y UTILIDAD
            $costoEntrega = array_sum($costos);
            $costoTotal = $costoMaterial + $costoEntrega;

            if ($costoTotal <= 0 || $costoTotal > 9999999999) {
                throw new InvalidArgumentException(
                    'Costo total fuera del rango permitido.'
                );
            }

            // Incremento sobre costo, no margen sobre venta.
            $objetivo = intdiv(
                $costoTotal * (10000 + $recargo100) + 5000,
                10000
            );

            // Redondeo hacia arriba al centavo por unidad.
            $precioUnitario = intdiv(
                $objetivo * 100 + $cantidad - 1,
                $cantidad
            );

            $ventaTotal = intdiv(
                $precioUnitario * $cantidad + 50,
                100
            );

            if ($ventaTotal > 9999999999 ||
                $precioUnitario > 9999999999) {
                throw new InvalidArgumentException(
                    'Precio final fuera del rango permitido.'
                );
            }

            $utilidad = $ventaTotal - $costoTotal;
            $ajuste = $ventaTotal - $objetivo;

            $mxn = static fn(int $centavos): string =>
                number_format($centavos / 100, 2, '.', '');

            $resultado = [
                'material' => $cat['material'],
                'vehiculo' => $cat['vehiculo'],
                'destino' => $cat['destino'],
                'lista' => $cat['lista'],
                'unidad' => $cat['unidad'],
                'cantidad' => number_format($cantidad / 100, 2, '.', ''),
                'viajes' => $viajes,
                'costo_unitario_material' => $cat['costo_unitario'],
                'recargo_porcentaje' => $cat['recargo_pct'],
                'costo_material' => $mxn($costoMaterial),
                'costos_entrega' => $mxn($costoEntrega),
                'costo_total' => $mxn($costoTotal),
                'precio_unitario' => $mxn($precioUnitario),
                'total_venta' => $mxn($ventaTotal),
                'utilidad' => $mxn($utilidad),
                'ajuste_redondeo' => $mxn($ajuste),
                'costos' => array_map($mxn, $costos)
            ];

            // 9. GUARDAR SOLO CUANDO SE SOLICITE
            if ($guardar) {
                if ($this->enteroCosteo($d['total_esperado'] ?? '',2) !== $ventaTotal) {
                    throw new InvalidArgumentException('El total cambió. Calcula nuevamente antes de guardar.');
                }
                $valores = [
                    $corp, json_encode($resultado, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    $solicitud,
                    $huella,
                    $ids['material_id'],
                    $ids['vehiculo_id'],
                    $ids['destino_id'],
                    $ids['lista_id'],
                    $cliente,
                    $cat['material'],
                    $cat['vehiculo'],
                    $cat['destino'],
                    $cat['lista'],
                    $cat['unidad'],
                    $resultado['cantidad'],
                    $viajes,
                    $cat['costo_unitario'],
                    $cat['recargo_pct'],
                    $resultado['costo_material'],
                    $resultado['costos_entrega'],
                    $resultado['costo_total'],
                    $resultado['precio_unitario'],
                    $resultado['total_venta'],
                    $resultado['utilidad'],
                    $resultado['ajuste_redondeo']
                ];

                $columnas = [
                    'corp_id','detalle_json','solicitud_id','huella','material_id',
                    'vehiculo_id','destino_id','lista_id','cliente',
                    'nombre_material','nombre_vehiculo','nombre_destino',
                    'nombre_lista','unidad','cantidad','viajes',
                    'costo_unitario_material','recargo_porcentaje',
                    'costo_material','costos_entrega','costo_total',
                    'precio_unitario','total_venta','utilidad',
                    'ajuste_redondeo'
                ];

                $sql = 'INSERT INTO cotizaciones_costeo (`' .
                    implode('`,`', $columnas) . '`) VALUES (' .
                    implode(',', array_fill(0, count($columnas), '?')) .
                    ')';

                try {
                    $stmt = $this->ejecutarSqlVenta($sql,str_repeat('s',count($valores)),$valores);
                    $cotizacionId = (int)$this->conn->insert_id;
                    $stmt->close();
                    $nuevo = true;
                } catch (Throwable $e) {
        error_log($e->getMessage());
                    if ((int)$e->getCode() !== 1062) throw $e;
                    $nuevo = false;
                }

                if (!$nuevo) {
                    $stmt = $this->ejecutarSqlVenta(
                        'SELECT id,huella,precio_unitario,total_venta,utilidad
                         FROM cotizaciones_costeo WHERE corp_id=? AND solicitud_id=? LIMIT 1',
                        'ss',
                        [$corp,$solicitud]
                    );

                    $anterior = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (!$anterior ||
                        !hash_equals($anterior['huella'], $huella)) {
                        throw new InvalidArgumentException(
                            'Identificador reutilizado con datos distintos.'
                        );
                    }

                    $resultado = [
                        'id' => (int)$anterior['id'],
                        'precio_unitario' => $anterior['precio_unitario'],
                        'total_venta' => $anterior['total_venta'],
                        'utilidad' => $anterior['utilidad'],
                        'duplicada' => true
                    ];
                } else {
                    $resultado['id'] = $cotizacionId;
                    $resultado['duplicada'] = false;
                }
            }

            $json = [
                'status' => 'ok',
                'answer' => $guardar
                    ? 'Cotización guardada.'
                    : 'Costeo calculado.',
                'results' => $resultado,
                'code' => 200
            ];
        }



    } catch (DomainException $e) {

        $json = [
            'status' => 'warning',
            'answer' => $e->getMessage(),
            'code' => 403
        ];

    } catch (InvalidArgumentException | JsonException $e) {

        $json = [
            'status' => 'warning',
            'answer' => $e instanceof JsonException
                ? 'JSON de cotización inválido.'
                : $e->getMessage(),
            'code' => 400
        ];

    } catch (Throwable $e) {
        error_log($e->getMessage());

        

        $json = [
            'status' => 'error',
            'answer' => 'No fue posible calcular o guardar la cotización.',
            'code' => 500
        ];
    }

    return $json;
}


public function guardarCatalogoCosteo(array $data): array {
    $json = [];

    try {
        if (!$this->conn) {
            throw new RuntimeException('Conexión no disponible.');
        }
        $corp = $this->corpCosteo();

        // PERMISOS DE ADMINISTRACIÓN
           $stmt = $this->ejecutarSqlVenta(
        "SELECT role_id FROM users
         WHERE corp_id = ?
           AND id = ?
           AND is_active = 1
         LIMIT 1",
        "si", [$this->corpOrigenId, $this->usuarioOperador]
    );

        $usuario = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$usuario || (int)$usuario['role_id'] !== 1) {
            throw new DomainException(
                'No tienes permiso para modificar los catálogos.'
            );
        }

        $tipo = $data['tipo'] ?? '';

        $tablas = [
            'material' => 'materiales_costeo',
            'vehiculo' => 'vehiculos_costeo',
            'destino' => 'destinos_costeo',
            'lista' => 'listas_precios_costeo',
            'presentacion' => 'materiales_presentaciones'
        ];

        if (!is_string($tipo) ||
            (!isset($tablas[$tipo]) && $tipo !== 'tarifa')) {
            throw new InvalidArgumentException('Tipo de catálogo inválido.');
        }

        $id = filter_var(
            $data['id'] ?? 0,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0]]
        );

        if ($id === false) {
            throw new InvalidArgumentException('Identificador inválido.');
        }

        $leer = static function(string $campo, int $maximo = 150) use ($data): string {
            $valor = $data[$campo] ?? '';

            if (!is_string($valor) && !is_int($valor)) {
                throw new InvalidArgumentException("Campo {$campo} inválido.");
            }

            $valor = trim((string)$valor);

            if ($valor === '' || strlen($valor) > $maximo ||
                preg_match('/[\x00-\x1F]/', $valor)) {
                throw new InvalidArgumentException(
                    "Revisa el campo {$campo}."
                );
            }

            return $valor;
        };

        $decimal = static function(int $valor, int $decimales): string {
            $escala = 10 ** $decimales;

            return sprintf(
                '%d.%0' . $decimales . 'd',
                intdiv($valor, $escala),
                $valor % $escala
            );
        };

        $campos = [];
        $valores = [];

        switch ($tipo) {
            case 'material':
                $codigo = strtoupper($leer('codigo', 50));
                $nombre = $leer('nombre');
                $unidad = strtoupper($leer('unidad', 12));
                $costo = $this->enteroCosteo($data['costo_unitario'] ?? '', 8);

                if (!preg_match('/^[A-Z0-9_-]{2,50}$/D', $codigo) ||
                    !preg_match('/^[A-Z0-9_]{1,12}$/D', $unidad)) {
                    throw new InvalidArgumentException(
                        'Código o unidad de medida inválidos.'
                    );
                }

                $grupo = strtoupper($leer('grupo_flete',25));
                if (!in_array($grupo,['PETREO','BLOCK','BLOCK_PESADO','TABIQUE_LIGERO','LADRILLO','CEMENTO','OTRO'],true)) {
                    throw new InvalidArgumentException('Grupo de flete inválido.');
                }
                if (($grupo === 'PETREO' && $unidad !== 'M3') || (in_array($grupo,['BLOCK','BLOCK_PESADO','TABIQUE_LIGERO','LADRILLO'],true) && $unidad !== 'PZA') || ($grupo === 'CEMENTO' && $unidad !== 'KG')) {
                    throw new InvalidArgumentException('Usa M3 para pétreos, PZA para blocks y KG para cementos.');
                }
                $producto = trim((string)($data['producto_id'] ?? ''));
                $productoId = $producto === '' ? null : filter_var($producto,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if ($productoId === false) {

    throw new InvalidArgumentException(
        'El identificador del producto no es válido.'
    );

}

if ($productoId !== null) {

    $productoRelacionado = $this->filaCosteo(

        "SELECT id, unit, modo_precio, tipo_producto
         FROM products
         WHERE corp_id = ?
           AND id = ?
           AND eliminado = 0
         LIMIT 1",

        [
            $corp,
            $productoId
        ]

    );

    if (!$productoRelacionado) {

        throw new InvalidArgumentException(
            'El producto relacionado no existe.'
        );

    }

    if (
        $productoRelacionado['tipo_producto'] !==
        'PRODUCTO'
    ) {

        throw new InvalidArgumentException(
            'No puedes relacionar un servicio con un material.'
        );

    }

    if (
        $productoRelacionado['modo_precio'] === 'ESPECIAL' &&
        $productoRelacionado['unit'] !== $unidad
    ) {

        throw new InvalidArgumentException(
            'La unidad base del producto y del material ' .
            'deben coincidir.'
        );

    }

}
                $peso = trim((string)($data['peso_unitario_kg'] ?? ''));
                $peso = $peso === '' ? null : $decimal($this->enteroCosteo($peso,4),4);
                if ($id && $this->filaCosteo('SELECT p.id FROM materiales_presentaciones p JOIN materiales_costeo m ON m.corp_id=p.corp_id AND m.id=p.material_id WHERE m.corp_id=? AND m.id=? AND m.unidad<>? LIMIT 1',[$corp,$id,$unidad])) {
                    throw new InvalidArgumentException('No cambies la unidad base de un material con presentaciones.');
                }
                $campos = ['codigo','nombre','unidad','costo_unitario','grupo_flete','producto_id','peso_unitario_kg'];
                $valores = [
                    $codigo,$nombre,$unidad,$decimal($costo, 8),$grupo,$productoId,$peso
                ];
                break;

            
case 'vehiculo':
    $nombre = $leer('nombre');
    $tipoVehiculo = strtoupper($leer('tipo_vehiculo', 15));
    $unidad = strtoupper($leer('unidad_capacidad', 12));

    if (!in_array($tipoVehiculo, ['PROPIO', 'CONTRATADO'], true) ||
        !in_array($unidad, ['PZA', 'BULTO', 'M3', 'TON', 'KG', 'VIAJE'], true)) {
        throw new InvalidArgumentException(
            'Tipo de vehículo o unidad de capacidad inválidos.'
        );
    }

    $capacidad = $this->enteroCosteo($data['capacidad'] ?? '', 2);
    $rendimiento = $this->enteroCosteo($data['rendimiento_km_litro'] ?? '0', 2);
    $costoFijo = $this->enteroCosteo($data['costo_fijo_viaje'] ?? '0', 2);

    if ($capacidad <= 0 ||
        ($tipoVehiculo === 'PROPIO' && $rendimiento <= 0)) {
        throw new InvalidArgumentException(
            'Configura una capacidad válida y el rendimiento del vehículo propio.'
        );
    }

    $campos = [
        'nombre', 'tipo', 'unidad_capacidad', 'capacidad',
        'rendimiento_km_litro', 'costo_fijo_viaje'
    ];

    $valores = [
        $nombre, $tipoVehiculo, $unidad,
        $decimal($capacidad, 2),
        $decimal($rendimiento, 2),
        $decimal($costoFijo, 2)
    ];

    $configuraciones = [
        'Motocicleta', 'VL', 'C2', 'C3', 'C2R2', 'C3R2',
        'C2R3', 'C3R3', 'T2S1', 'T2S2', 'T2S3',
        'T3S1', 'T3S2', 'T3S3', 'T2S1R2', 'T2S2R2',
        'T2S1R3', 'T3S1R2', 'T3S1R3', 'T3S2R2',
        'T3S2R3', 'T3S2R4', 'T2S2S2', 'T3S2S2',
        'T3S3S2', 'OTROEVGP', 'OTROSG', 'GPLUTA',
        'GPLUTB', 'GPLUTC', 'GPLUTD', 'GPLATA',
        'GPLATB', 'GPLATC', 'GPLATD'
    ];

    $adicionales = [
        'vin',
        'tipo_transporte',
        'configuracion_vehicular',
        'peso_bruto_kg',
        'carga_util_kg',
        'tanque_litros',
        'combustible',
        'precio_combustible_litro'
    ];

    $extras = [];

    foreach ($adicionales as $campo) {
        if (!array_key_exists($campo, $data)) continue;

        if (!is_string($data[$campo]) && !is_int($data[$campo])) {
            throw new InvalidArgumentException("Dato inválido: {$campo}.");
        }

        $valor = trim((string)$data[$campo]);
        $valor = $valor === '' ? null : $valor;

        if ($campo === 'vin' && $valor !== null) {
            $valor = strtoupper($valor);

            if (!preg_match('/^[A-HJ-NPR-Z0-9]{17}$/D', $valor)) {
                throw new InvalidArgumentException(
                    'El VIN debe tener 17 caracteres válidos, sin I, O ni Q.'
                );
            }
        }

        
if ($campo === 'tipo_transporte') {
    if ($valor === null && $id > 0) continue;

    $valor = $valor === null ? 'TERRESTRE' : strtoupper($valor);

    if (!in_array($valor, ['TERRESTRE', 'MARITIMO', 'AEREO'], true)) {
        throw new InvalidArgumentException(
            'Selecciona un tipo de transporte válido.'
        );
    }
}


        if ($campo === 'configuracion_vehicular' && $valor !== null) {
            $valor = strtoupper($valor);
            if ($valor === 'MOTOCICLETA') $valor = 'Motocicleta';

            if (!in_array($valor, $configuraciones, true)) {
                throw new InvalidArgumentException(
                    'Configuración vehicular no permitida.'
                );
            }
        }

        if ($campo === 'combustible' && $valor !== null) {
            $valor = strtoupper($valor);

            if (!in_array($valor, [
                'GASOLINA', 'DIESEL', 'GAS_LP', 'ELECTRICO', 'OTRO'
            ], true)) {
                throw new InvalidArgumentException(
                    'Tipo de combustible inválido.'
                );
            }
        }

        if (in_array($campo, [
            'peso_bruto_kg',
            'carga_util_kg',
            'tanque_litros',
            'precio_combustible_litro'
        ], true) && $valor !== null) {
            $numero = $this->enteroCosteo($valor, 2);

            if ($campo === 'precio_combustible_litro' && $numero > 99999999) {
                throw new InvalidArgumentException("El precio del combustible está fuera de rango.");
             }

            if ($numero <= 0) {
                throw new InvalidArgumentException(
                    "El campo {$campo} debe ser mayor que cero."
                );
            }

            $valor = $decimal($numero, 2);
        }

        $campos[] = $campo;
        $valores[] = $valor;
        $extras[$campo] = $valor;
    }

    
$anteriores = [];

if ($id > 0 && (
    array_key_exists('peso_bruto_kg', $extras) ||
    array_key_exists('carga_util_kg', $extras)
)) {
    $stmt = $this->ejecutarSqlVenta(
        "SELECT peso_bruto_kg, carga_util_kg
         FROM vehiculos_costeo
         WHERE corp_id = ?
           AND id = ?
           AND eliminado = 0
         LIMIT 1",
        'si',
        [$corp, $id]
    );

    $anteriores = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
}

$pesoBruto = array_key_exists('peso_bruto_kg', $extras)
    ? $extras['peso_bruto_kg']
    : ($anteriores['peso_bruto_kg'] ?? null);

$cargaUtil = array_key_exists('carga_util_kg', $extras)
    ? $extras['carga_util_kg']
    : ($anteriores['carga_util_kg'] ?? null);

if ($pesoBruto !== null && $cargaUtil !== null &&
    $this->enteroCosteo($cargaUtil, 2) >
    $this->enteroCosteo($pesoBruto, 2)) {
    throw new InvalidArgumentException(
        'La carga útil no puede superar el peso bruto del vehículo.'
    );
}


    break;


                        case 'destino':
                $nombre = $leer('nombre');
                $distancia = $this->enteroCosteo($data['distancia_ida_km'] ?? '', 2);
                $casetas = $this->enteroCosteo($data['casetas_por_viaje'] ?? '0', 2);

                if ($distancia > 500000) {
                    throw new InvalidArgumentException('La distancia no puede superar 5,000 km.');
                }

                $campos = ['nombre', 'distancia_ida_km', 'casetas_por_viaje'];
                $valores = [$nombre, $decimal($distancia, 2), $decimal($casetas, 2)];

                $opcionales = [
                    'calle' => 150,
                    'numero_exterior' => 20,
                    'numero_interior' => 20,
                    'colonia' => 120,
                    'municipio' => 120,
                    'estado' => 100,
                    'codigo_postal' => 10,
                    'referencias' => 255
                ];

                foreach ($opcionales as $campo => $maximo) {
                    $valor = $data[$campo] ?? '';

                    if (!is_string($valor) && !is_numeric($valor)) {
                        throw new InvalidArgumentException("Dato inválido: {$campo}.");
                    }

                    $valor = trim((string)$valor);

                    if (strlen($valor) > $maximo || preg_match('/[\x00-\x1F\x7F]/', $valor)) {
                        throw new InvalidArgumentException("Revisa el campo {$campo}.");
                    }

                    $campos[] = $campo;
                    $valores[] = $valor === '' ? null : $valor;
                }

                $latitud = trim((string)($data['latitud'] ?? ''));
                $longitud = trim((string)($data['longitud'] ?? ''));

                if (($latitud === '') !== ($longitud === '')) {
                    throw new InvalidArgumentException(
                        'Captura ambas coordenadas o deja las dos vacías.'
                    );
                }

                if ($latitud !== '') {
                    $patron = '/^-?\d{1,3}(?:\.\d{1,7})?$/D';

                    if (!preg_match($patron, $latitud) ||
                        !preg_match($patron, $longitud) ||
                        (float)$latitud < -90 || (float)$latitud > 90 ||
                        (float)$longitud < -180 || (float)$longitud > 180) {
                        throw new InvalidArgumentException(
                            'Las coordenadas geográficas no son válidas.'
                        );
                    }
                }

                $campos[] = 'latitud';
                $campos[] = 'longitud';
                $valores[] = $latitud === '' ? null : $latitud;
                $valores[] = $longitud === '' ? null : $longitud;
                break;

            case 'lista':

    $nombre = $leer('nombre', 80);

    if ($nombre === '') {

        throw new InvalidArgumentException(
            'Indica el nombre de la lista de precios.'
        );

    }

    $campos = ['nombre'];
    $valores = [$nombre];

    if (array_key_exists('tipo_precio_id', $data)) {

        $tipoPrecio = $data['tipo_precio_id'];

        $tipoPrecio = $tipoPrecio === '' ||
                      $tipoPrecio === null
            ? null
            : $this->enteroProducto(
                $tipoPrecio,
                'tipo_precio_id',
                1,
                10
            );

        if ($tipoPrecio !== null) {

            $ocupada = $this->filaCosteo(

                "SELECT id, nombre
                 FROM listas_precios_costeo
                 WHERE corp_id = ?
                   AND tipo_precio_id = ?
                   AND id <> ?
                 LIMIT 1",

                [
                    $corp,
                    $tipoPrecio,
                    $id
                ]

            );

            if ($ocupada) {

                throw new InvalidArgumentException(
                    'Este tipo de precio ya está relacionado ' .
                    'con otra lista.'
                );

            }

        }

        $campos[] = 'tipo_precio_id';
        $valores[] = $tipoPrecio;

    }

    break;

            case 'presentacion':
                $materialId = $this->idCosteo($data,'material_id');
                $m = $this->filaCosteo('SELECT unidad,grupo_flete FROM materiales_costeo WHERE corp_id=? AND id=? AND activo=1 AND eliminado=0',[$corp,$materialId]);
                if (!$m) throw new InvalidArgumentException('Material no disponible.');
                $codigo = strtoupper($leer('codigo',25));
                $perfil = $this->perfilMaterialCosteo($corp,$materialId);

if (!$this->presentacionPermitida($perfil,$codigo)) {
    throw new InvalidArgumentException(
        "Esta presentación no pertenece a la categoría seleccionada."
    );
}
                $nombre = $leer('nombre',100);
                if (!preg_match('/^[A-Z0-9_]{1,25}$/D',$codigo)) throw new InvalidArgumentException('Código de presentación inválido.');
                $num = $this->idCosteo($data,'factor_numerador');
                $den = $this->idCosteo($data,'factor_denominador');
                if ($num > 1000000 || $den > 1000000) throw new InvalidArgumentException('Factor fuera de rango.');
                $campos = ['material_id','codigo','nombre','factor_numerador','factor_denominador','permite_entrada','permite_venta','permite_mezcla','cantidad_entera'];
                $valores = [$materialId,$codigo,$nombre,$num,$den];
                foreach (array_slice($campos,5) as $flag) {
                    if (!in_array((string)($data[$flag] ?? ''),['0','1'],true)) throw new InvalidArgumentException('Indicador inválido.');
                    $valores[] = (int)$data[$flag];
                }
                if ($valores[7] && ($m['unidad'] !== 'M3' || $m['grupo_flete'] !== 'PETREO' || $den !== 1 || $num < 2 || !$valores[8])) throw new InvalidArgumentException('La mezcla requiere una carga entera de pétreos.');
                if ($id && $this->filaCosteo('SELECT id FROM materiales_precios_historial WHERE corp_id=? AND presentacion_id=? LIMIT 1',[$corp,$id])) {
                    $anterior = $this->filaCosteo('SELECT material_id,codigo,factor_numerador,factor_denominador FROM materiales_presentaciones WHERE corp_id=? AND id=?',[$corp,$id]);
                    if (!$anterior || (int)$anterior['material_id'] !== $materialId || $anterior['codigo'] !== $codigo || (int)$anterior['factor_numerador'] !== $num || (int)$anterior['factor_denominador'] !== $den) throw new InvalidArgumentException('La equivalencia publicada no se modifica: crea otra presentación.');
                }
                // FACTOR COMERCIAL DE LA PRESENTACIÓN

if (array_key_exists('factor_comercial', $data)) {

    $factor = $this->decimalProducto(
        $data['factor_comercial'],
        'factor_comercial',
        6,
        6
    );

    if (
        $factor === null ||
        (float)$factor <= 0
    ) {

        throw new InvalidArgumentException(
            'El factor comercial debe ser mayor que cero.'
        );

    }

    $campos[] = 'factor_comercial';

    $valores[] = $factor;

}
                break;

            case 'tarifa':
                $materialId = filter_var(
                    $data['material_id'] ?? null,
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 1]]
                );
                $listaId = filter_var(
                    $data['lista_id'] ?? null,
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 1]]
                );

                if (!$materialId || !$listaId) {
                    throw new InvalidArgumentException(
                        'Selecciona material y lista de precios.'
                    );
                }

                $recargo = $this->enteroCosteo(
                    $data['recargo_pct'] ?? '', 2
                );

                if ($recargo > 20000) {
                    throw new InvalidArgumentException(
                        'El incremento no puede superar el 200%.'
                    );
                }

                $stmt = $this->ejecutarSqlVenta(
                    'SELECT m.id
                     FROM materiales_costeo m
                     JOIN listas_precios_costeo l ON l.corp_id=m.corp_id AND l.id=?
                     WHERE m.corp_id=? AND m.id=? AND m.activo=1 AND m.eliminado=0
                     AND l.activo=1 AND l.eliminado=0 LIMIT 1',
                    'isi',
                    [$listaId,$corp,$materialId]
                );

                $existen = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$existen) {
                    throw new InvalidArgumentException(
                        'Material o lista de precios no disponibles.'
                    );
                }


$stmt = $this->ejecutarSqlVenta(
    "SELECT eliminado FROM tarifas_material_costeo
     WHERE corp_id=? AND material_id=? AND lista_id=? LIMIT 1",
    "sii",
    [$corp,$materialId,$listaId]
);

$tarifaExistente = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($tarifaExistente && (int)$tarifaExistente['eliminado'] === 1) {
    throw new InvalidArgumentException(
        'Esta tarifa fue eliminada. Debes restaurarla antes de modificarla.'
    );
}


                $sql = 'INSERT INTO tarifas_material_costeo
                    (corp_id,material_id,lista_id,recargo_pct,activo)
                    VALUES (?,?,?,?,1)
                    ON DUPLICATE KEY UPDATE
                    recargo_pct=VALUES(recargo_pct),activo=1';

                $stmt = $this->ejecutarSqlVenta(
                    $sql,
                    'siis',
                    [$corp,$materialId,$listaId,$decimal($recargo,2)]
                );

                $stmt->close();

                $json = [
                    'status' => 'ok',
                    'answer' => 'Tarifa guardada correctamente.',
                    'results' => [
                        'material_id' => $materialId,
                        'lista_id' => $listaId
                    ],
                    'code' => 200
                ];
                break;
        }

        if ($tipo !== 'tarifa') {
            $tabla = $tablas[$tipo];

            if ($id > 0) {
                $stmt = $this->ejecutarSqlVenta(
                    "SELECT id FROM {$tabla} WHERE corp_id=? AND id = ? AND eliminado = 0 LIMIT 1",
                    'si',
                    [$corp,$id]
                );

                $existe = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$existe) {
                    throw new InvalidArgumentException(
                        'El registro que intentas editar no existe.'
                    );
                }

                $asignaciones = implode(',', array_map(
                    static fn($col) => "`{$col}`=?",
                    $campos
                ));

                $sql = "UPDATE {$tabla} SET {$asignaciones} WHERE corp_id=? AND id = ? AND eliminado = 0";
                $valores[] = $corp;
                $valores[] = $id;
            } else {
                $campos[] = 'corp_id';
                $valores[] = $corp;
                $columnas = '`' . implode('`,`', $campos) . '`,`activo`';

                $sql = "INSERT INTO {$tabla} ({$columnas}) VALUES (" .
                    implode(',', array_fill(0, count($campos), '?')) .
                    ',1)';
            }

            $stmt = $this->ejecutarSqlVenta(
                $sql,
                str_repeat('s', count($valores)),
                $valores
            );

            $registroId = $id > 0 ? $id : (int)$this->conn->insert_id;
            $stmt->close();

            $json = [
                'status' => 'ok',
                'answer' => $id > 0
                    ? 'Registro actualizado correctamente.'
                    : 'Registro creado correctamente.',
                'results' => [
                    'id' => $registroId,
                    'tipo' => $tipo
                ],
                'code' => 200
            ];
        }

    } catch (DomainException $e) {
        $json = [
            'status' => 'warning',
            'answer' => $e->getMessage(),
            'code' => 403
        ];

    } catch (InvalidArgumentException $e) {
        $json = [
            'status' => 'warning',
            'answer' => $e->getMessage(),
            'code' => 400
        ];

    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        

        $json = [
            'status' => 'error',
            'answer' => $e->getCode() == 1062
                ? 'Ya existe un registro con esos datos.'
                : 'No fue posible guardar el catálogo.',
            'code' => $e->getCode() == 1062 ? 409 : 500
        ];

    } catch (Throwable $e) {
        error_log($e->getMessage());
        

        $json = [
            'status' => 'error',
            'answer' => 'Ocurrió un error al guardar el catálogo.',
            'code' => 500
        ];
    }

    return $json;
}

public function cambiarEstadoCatalogoCosteo(array $data): array {
    $json = [];

    try {
        if (!$this->conn) {
            throw new RuntimeException('Conexión no disponible.');
        }
        $corp = $this->corpCosteo();

        $stmt = $this->ejecutarSqlVenta(
            "SELECT role_id FROM users
             WHERE corp_id = ?
               AND id = ?
               AND is_active = 1
             LIMIT 1",
            "si",
            [$this->corpOrigenId, $this->usuarioOperador]
        );
        $usuario = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$usuario || (int)$usuario['role_id'] !== 1) {
            throw new DomainException('No tienes permisos para esta operación.');
        }

        $tablas = [
            'material' => 'materiales_costeo',
            'vehiculo' => 'vehiculos_costeo',
            'destino' => 'destinos_costeo',
            'lista' => 'listas_precios_costeo',
            'tarifa' => 'tarifas_material_costeo',
            'presentacion' => 'materiales_presentaciones'
        ];

        $tipo = $data['tipo'] ?? '';
        $accion = $data['operacion'] ?? '';

        if (!is_string($tipo) || !isset($tablas[$tipo])) {
            throw new InvalidArgumentException('Catálogo inválido.');
        }

        if (!in_array($accion, ['eliminar', 'restaurar'], true)) {
            throw new InvalidArgumentException('Operación no permitida.');
        }

        $tabla = $tablas[$tipo];
        $eliminado = $accion === 'eliminar' ? 1 : 0;

        if ($tipo === 'tarifa') {
            $materialId = filter_var(
                $data['material_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            $listaId = filter_var(
                $data['lista_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if (!$materialId || !$listaId) {
                throw new InvalidArgumentException('Tarifa inválida.');
            }

            $condicion = 'material_id=? AND lista_id=?';
            $tipos = 'ii';
            $valores = [$materialId, $listaId];
        } else {
            $id = filter_var(
                $data['id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if (!$id) {
                throw new InvalidArgumentException('ID inválido.');
            }

            $condicion = 'id=?';
            $tipos = 'i';
            $valores = [$id];
        }

        $condicion = 'corp_id=? AND ' . $condicion;
        $tipos = 's' . $tipos;
        array_unshift($valores,$corp);

        $stmt = $this->ejecutarSqlVenta(
            "SELECT eliminado FROM {$tabla}
             WHERE {$condicion} LIMIT 1",
            $tipos,
            $valores
        );

        $registro = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$registro) {
            throw new InvalidArgumentException('El registro no existe.');
        }

        $cambio = (int)$registro['eliminado'] !== $eliminado;

        if ($cambio) {
            $stmt = $this->ejecutarSqlVenta(
                "UPDATE {$tabla} SET eliminado=?
                 WHERE {$condicion}",
                'i' . $tipos,
                array_merge([$eliminado], $valores)
            );
            $stmt->close();
        }

        $json['status'] = 'ok';
        $json['answer'] = $eliminado ? 'Registro eliminado correctamente.' : 'Registro restaurado correctamente.';
        $json['results'] = [
            'tipo' => $tipo,
            'eliminado' => $eliminado,
            'actualizado' => $cambio
        ];
        $json['code'] = 200;

    } catch (DomainException $e) {
        $json = ['status'=>'warning','answer'=>$e->getMessage(),'code'=>403];

    } catch (InvalidArgumentException $e) {
    $json["status"] = "warning";
    $json["answer"] = $e->getMessage();
    $json["code"] = 400;

    } catch (Throwable $e) {
        error_log($e->getMessage());
       
        $json = [
            'status'=>'error',
            'answer'=>'No fue posible actualizar el estado del registro.',
            'code'=>500
        ];
    }

    return $json;
}

    private function corpClientes(): string {
        if ($this->corpId === '' || strlen($this->corpId) > 80) {
            throw new RuntimeException(
                'No existe un corporativo operativo válido.'
            );
        }

        return $this->corpId;
    }

    private function exigirAdminClientes(): void {
        $usuario = $this->filaCosteo(
            "SELECT role_id FROM users
             WHERE corp_id = ?
               AND id = ?
               AND is_active = 1
             LIMIT 1",
            [
                $this->corpOrigenId,
                $this->usuarioOperador
            ]
        );

        if (!$usuario || (int)$usuario["role_id"] !== 1) {
            throw new DomainException(
                "Esta operación requiere permisos de administrador."
            );
        }
    }

    private function corpMatrizSucursales(): string {
        if (!$this->conn) {
            throw new RuntimeException('Sin conexión con MySQL.');
        }

        $corp = $this->corpClientes();

        if (
            !preg_match('/^[1-9][0-9]*$/D', $corp) ||
            $this->usuarioOperador <= 0
        ) {
            throw new DomainException(
                'Esta operación únicamente está disponible desde la matriz.'
            );
        }

        $matriz = $this->filaCosteo(
            "SELECT c.corp_id
             FROM corporativos c
             INNER JOIN users u
                 ON u.corp_id = c.corp_id
                AND u.id = ?
                AND u.role_id = 1
                AND u.is_active = 1
             WHERE c.corp_id = ?
               AND c.id = 1
               AND c.activo = 1
               AND c.eliminado = 0
               AND (
                   c.corp_padre_id IS NULL
                   OR c.corp_padre_id = ''
               )
             LIMIT 1",
            [$this->usuarioOperador, $corp]
        );

        if (!$matriz) {
            throw new DomainException(
                'No tienes permisos para administrar sucursales.'
            );
        }

        return $corp;
    }

    private function errorSucursal(Throwable $e): array {
        if ($e instanceof InvalidArgumentException) {
            return [
                'status' => 'warning',
                'answer' => $e->getMessage(),
                'code' => 400
            ];
        }

        if ($e instanceof DomainException) {
            return [
                'status' => 'warning',
                'answer' => $e->getMessage(),
                'code' => 403
            ];
        }

        if ($e instanceof UnexpectedValueException) {
            return [
                'status' => 'warning',
                'answer' => $e->getMessage(),
                'code' => 409
            ];
        }

        if ((int)$e->getCode() === 1062) {
            return [
                'status' => 'warning',
                'answer' => 'Ya existe una sucursal o un registro con esa clave.',
                'code' => 409
            ];
        }

        error_log(
            '[SUCURSALES] Error interno: ' . (int)$e->getCode()
        );

        return [
            'status' => 'error',
            'answer' => 'No fue posible completar la operación.',
            'code' => 500
        ];
    }

    public function getSucursales(): array {
        try {

            $corp = $this->corpMatrizSucursales();

            $sucursales = $this->filasCosteo(
                "SELECT
                    c.corp_id,
                    c.nombre,
                    c.clave_acceso,
                    c.activo,
                    c.fecha_alta,

                    (
                        SELECT COUNT(*)
                        FROM users u
                        WHERE u.corp_id = c.corp_id
                          AND u.is_active = 1
                    ) AS usuarios,

                    (
                        SELECT COUNT(*)
                        FROM sales s
                        WHERE s.corp_id = c.corp_id
                          AND s.eliminado = 0
                          AND s.cancelado = 0
                    ) AS ventas

                 FROM corporativos c
                 WHERE c.corp_padre_id = ?
                   AND c.id = 1
                   AND c.eliminado = 0
                 ORDER BY c.nombre ASC",
                [$corp]
            );

            foreach ($sucursales as &$sucursal) {
                $sucursal['activo'] = (int)$sucursal['activo'];
                $sucursal['usuarios'] = (int)$sucursal['usuarios'];
                $sucursal['ventas'] = (int)$sucursal['ventas'];
            }

            unset($sucursal);

            return [
                'status' => 'ok',
                'answer' => 'Sucursales consultadas correctamente.',
                'results' => $sucursales,
                'code' => 200
            ];

        } catch (Throwable $e) {
            return $this->errorSucursal($e);
        }
    }

        public function guardarSucursal(array $data = []): array {

        $creada = false;
        $nuevoCorp = '';
        $corp = '';

        try {

            $corp = $this->corpMatrizSucursales();

            $nombre = $this->textoVenta($data, 'nombre', 120);
            $password = $data['password'] ?? null;

            // VALIDAR NOMBRE DE LA SUCURSAL.

            if (
                $nombre === '' ||
                !preg_match(
                    '/^[\p{L}\p{N}][\p{L}\p{N} ._-]*$/uD',
                    $nombre
                )
            ) {
                throw new InvalidArgumentException(
                    'Introduce un nombre válido para la sucursal.'
                );
            }

            // VALIDAR CONTRASEÑA.

            if (
                !is_string($password) ||
                !preg_match('//u', $password) ||
                preg_match_all('/./us', $password) < 12 ||
                strlen($password) > 72 ||
                strpos($password, "\0") !== false
            ) {
                throw new InvalidArgumentException(
                    'Introduce una contraseña de al menos 12 caracteres '
                    . 'y máximo 72 bytes.'
                );
            }

            // OPCIONES DE COPIA.

            $copiar = [];

            foreach ([
                'productos',
                'proveedores',
                'clientes',
                'prospectos'
            ] as $catalogo) {

                $valor = $data['copiar_' . $catalogo] ?? '0';

                if (!in_array(
                    $valor,
                    [0, 1, '0', '1', true, false, 'true', 'false'],
                    true
                )) {
                    throw new InvalidArgumentException(
                        'Selección de catálogos no válida.'
                    );
                }

                $copiar[$catalogo] = in_array(
                    $valor,
                    [1, '1', true, 'true'],
                    true
                );
            }

            // GENERAR CORP_ID DE LA SUCURSAL.

            $slug = strtr($nombre, [
                'Á' => 'a', 'É' => 'e', 'Í' => 'i',
                'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u',
                'Ñ' => 'n',
                'á' => 'a', 'é' => 'e', 'í' => 'i',
                'ó' => 'o', 'ú' => 'u', 'ü' => 'u',
                'ñ' => 'n'
            ]);

            $slug = strtolower($slug);
            $slug = trim(
                preg_replace('/[^a-z0-9]+/', '-', $slug),
                '-'
            );

            $nuevoCorp = $corp . ',' . $slug;

            if ($slug === '' || strlen($nuevoCorp) > 80) {
                throw new InvalidArgumentException(
                    'El nombre no permite generar una clave válida.'
                );
            }

            // VALIDAR QUE NO EXISTA.

            $existente = $this->filaCosteo(
                "SELECT corp_id
                 FROM corporativos
                 WHERE corp_id = ?
                   AND id = 1
                 LIMIT 1",
                [$nuevoCorp]
            );

            if ($existente) {
                throw new UnexpectedValueException(
                    'Ya existe una sucursal con ese identificador.'
                );
            }

            $passwordHash = password_hash(
                $password,
                PASSWORD_BCRYPT,
                ['cost' => 12]
            );

            $ip = filter_var(
                $_SERVER['REMOTE_ADDR'] ?? '',
                FILTER_VALIDATE_IP
            ) ?: null;

            // CREAR LA SUCURSAL.

            $stmt = $this->ejecutarSqlVenta(
                "INSERT INTO corporativos (
                    corp_id,
                    id,
                    corp_padre_id,
                    clave_acceso,
                    nombre,
                    `user`,
                    `password`,
                    pais,
                    moneda_principal,
                    monedas_adicionales,
                    idioma,
                    zona_horaria,
                    color_institucional,
                    ambiente,
                    configuracion,
                    activo,
                    eliminado,
                    fecha_alta,
                    ip_alta,
                    origen_alta
                )
                SELECT
                    ?,
                    1,
                    corp_id,
                    ?,
                    ?,
                    'admin',
                    ?,
                    pais,
                    moneda_principal,
                    monedas_adicionales,
                    idioma,
                    zona_horaria,
                    color_institucional,
                    ambiente,
                    JSON_OBJECT(
                        'alta_sucursal',
                        JSON_OBJECT('estado', 'COPIANDO')
                    ),
                    0,
                    0,
                    UTC_TIMESTAMP(),
                    ?,
                    'WEB'
                FROM corporativos
                WHERE corp_id = ?
                  AND id = 1
                  AND activo = 1
                  AND eliminado = 0",
                'ssssss',
                [
                    $nuevoCorp,
                    $nuevoCorp,
                    $nombre,
                    $passwordHash,
                    $ip,
                    $corp
                ]
            );

            $afectadas = $stmt->affected_rows;
            $stmt->close();

            if ($afectadas !== 1) {
                throw new RuntimeException(
                    'No fue posible crear la sucursal.'
                );
            }

            $creada = true;

            // COPIAR PRODUCTOS, SERVICIOS Y PROVEEDORES.

            $copiados = $this->copiarCatalogosSucursal(
                $corp,
                $nuevoCorp,
                $copiar
            );

            // INICIALIZAR CATEGORÍAS DE EGRESOS

$stmt = $this->ejecutarSqlVenta(
    "INSERT INTO categorias (
        corp_id,
        tipo,
        nombre,
        descripcion,
        perfil_presentacion,
        imagen,
        activo,
        eliminado,
        fecha_alta
    )
    SELECT
        ?,
        5,
        nombre,
        descripcion,
        'NORMAL',
        NULL,
        1,
        0,
        NOW()
    FROM categorias
    WHERE corp_id = ?
      AND tipo = 5
      AND activo = 1
      AND eliminado = 0",
    "ss",
    [
        $nuevoCorp,
        $corp
    ]
);

$stmt->close();

            // COPIAR CLIENTES Y PROSPECTOS.

            $personas = $this->copiarPersonasSucursal(
                $corp,
                $nuevoCorp,
                $copiar['clientes'],
                $copiar['prospectos']
            );

            $copiados['clientes'] = $personas['clientes'];
            $copiados['prospectos'] = $personas['prospectos'];

            // CREAR ALMACÉN PRINCIPAL DE LA SUCURSAL.

            $stmt = $this->ejecutarSqlVenta(
                "INSERT INTO almacenes (
                    corp_id,
                    sucursal_id,
                    nombre,
                    descripcion,
                    principal,
                    activo,
                    eliminado,
                    fecha_alta
                ) VALUES (
                    ?,
                    NULL,
                    'Almacén principal',
                    ?,
                    1,
                    1,
                    0,
                    NOW()
                )",
                'ss',
                [
                    $nuevoCorp,
                    'Almacén principal de ' . $nombre
                ]
            );

            $afectadas = $stmt->affected_rows;
            $stmt->close();

            if ($afectadas !== 1) {
                throw new RuntimeException(
                    'No fue posible crear el almacén principal.'
                );
            }

            $almacenId = $this->almacenPrincipal($nuevoCorp);

            // INICIALIZAR EXISTENCIAS DE LOS PRODUCTOS COPIADOS.

            $existenciasCreadas = 0;

            if ($copiar['productos']) {

                $stmt = $this->ejecutarSqlVenta(
                    "INSERT INTO almacen_existencias (
                        corp_id,
                        almacen_id,
                        producto_id,
                        stock,
                        stock_minimo,
                        stock_maximo,
                        fecha_alta,
                        fecha_actualizacion
                    )
                    SELECT
                        p.corp_id,
                        ?,
                        p.id,
                        0,
                        COALESCE(p.min_stock, 0),
                        COALESCE(p.max_stock, 0),
                        NOW(),
                        NOW()
                    FROM products p
                    WHERE p.corp_id = ?
                      AND p.eliminado = 0
                      AND p.tipo_producto = 'PRODUCTO'
                    ORDER BY p.id ASC",
                    'is',
                    [$almacenId, $nuevoCorp]
                );

                $existenciasCreadas = $stmt->affected_rows;
                $stmt->close();
            }

            // FINALIZAR LA PREPARACIÓN.

            $stmt = $this->ejecutarSqlVenta(
                "UPDATE corporativos
                 SET configuracion = JSON_SET(
                        configuracion,
                        '$.alta_sucursal.estado',
                        'LISTA'
                     ),
                     fecha_modificacion = UTC_TIMESTAMP()
                 WHERE corp_id = ?
                   AND corp_padre_id = ?
                   AND id = 1
                   AND activo = 0
                   AND eliminado = 0
                   AND JSON_UNQUOTE(
                       JSON_EXTRACT(
                           configuracion,
                           '$.alta_sucursal.estado'
                       )
                   ) = 'COPIANDO'",
                'ss',
                [$nuevoCorp, $corp]
            );

            $afectadas = $stmt->affected_rows;
            $stmt->close();

            if ($afectadas !== 1) {
                throw new RuntimeException(
                    'No fue posible confirmar el alta de la sucursal.'
                );
            }

            return [
                'status' => 'ok',
                'answer' => 'Sucursal creada correctamente.',
                'results' => [
                    'corp_id' => $nuevoCorp,
                    'nombre' => $nombre,
                    'activo' => 0,
                    'almacen_id' => $almacenId,
                    'existencias_creadas' => $existenciasCreadas,
                    'copiados' => $copiados
                ],
                'code' => 201
            ];

        } catch (Throwable $e) {

            if ($creada) {

                try {

                    $stmt = $this->ejecutarSqlVenta(
                        "UPDATE corporativos
                         SET configuracion = JSON_SET(
                                configuracion,
                                '$.alta_sucursal.estado',
                                'ERROR'
                             ),
                             fecha_modificacion = UTC_TIMESTAMP()
                         WHERE corp_id = ?
                           AND corp_padre_id = ?
                           AND id = 1
                           AND activo = 0
                           AND eliminado = 0
                           AND JSON_UNQUOTE(
                               JSON_EXTRACT(
                                   configuracion,
                                   '$.alta_sucursal.estado'
                               )
                           ) = 'COPIANDO'",
                        'ss',
                        [$nuevoCorp, $corp]
                    );

                    $stmt->close();

                } catch (Throwable $errorEstado) {

                    error_log(
                        '[SUCURSALES] Error al registrar estado: '
                        . $nuevoCorp
                    );
                }

                error_log(
                    '[SUCURSALES] ' . $nuevoCorp . ': '
                    . $e->getMessage()
                );

                return [
                    'status' => 'error',
                    'answer' => 'La preparación de la sucursal no terminó. '
                        . 'Permanece inactiva y requiere revisión.',
                    'results' => [
                        'corp_id' => $nuevoCorp,
                        'activo' => 0
                    ],
                    'code' => 500
                ];
            }

            return $this->errorSucursal($e);
        }
    }

    private function copiarCatalogosSucursal(
        string $origen,
        string $destino,
        array $copiar
    ): array {

        $resultados = [
            'productos' => 0,
            'proveedores' => 0,
            'categorias' => 0,
            'materiales' => 0,
            'presentaciones' => 0,
            'listas_precios' => 0,
            'tarifas' => 0,
            'precios' => 0
        ];

        // VERIFICAR QUE LA SUCURSAL ESTÉ INACTIVA.

        $sucursal = $this->filaCosteo(
            "SELECT corp_id
             FROM corporativos
             WHERE corp_id = ?
               AND corp_padre_id = ?
               AND id = 1
               AND activo = 0
               AND eliminado = 0
             LIMIT 1",
            [$destino, $origen]
        );

        if (!$sucursal || $origen === $destino) {
            throw new DomainException(
                'La sucursal de destino no es válida.'
            );
        }

        // EVITAR COPIAR SOBRE CATÁLOGOS PREEXISTENTES.

        $tablas = [];

        if ($copiar['proveedores']) {
            $tablas[] = 'suppliers';
        }

        if ($copiar['productos']) {
            $tablas = array_merge($tablas, [
                'categorias',
                'products',
                'materiales_costeo',
                'materiales_presentaciones',
                'listas_precios_costeo',
                'tarifas_material_costeo',
                'materiales_precios_historial'
            ]);
        }

        if ($copiar['clientes'] || $copiar['prospectos']) {
            $tablas[] = 'clientes';
            $tablas[] = 'clientes_grupos';
        }

        foreach ($tablas as $tabla) {

            $filtroTipo = $tabla === "categorias"
    ? " AND tipo <> 5 "
    : "";

$registro = $this->filaCosteo(
    "SELECT COUNT(*) AS total
     FROM `{$tabla}`
     WHERE corp_id = ?
     {$filtroTipo}",
    [$destino]
);

            if ((int)$registro['total'] !== 0) {
                throw new UnexpectedValueException(
                    'La sucursal ya contiene registros en ' . $tabla
                );
            }
        }

        // INSERTAR REGISTRO Y OBTENER EL NUEVO ID.

        $insertar = function (
            string $tabla,
            array $registro
        ) use ($destino): int {

            $registro['corp_id'] = $destino;

            $columnas = '`' .
                implode('`,`', array_keys($registro)) . '`';

            $marcas = implode(
                ',',
                array_fill(0, count($registro), '?')
            );

            $stmt = $this->ejecutarSqlVenta(
                "INSERT INTO `{$tabla}` ({$columnas})
                 VALUES ({$marcas})",
                str_repeat('s', count($registro)),
                array_values($registro)
            );

            $id = (int)$this->conn->insert_id;
            $afectadas = $stmt->affected_rows;

            $stmt->close();

            if ($afectadas !== 1 || $id <= 0) {
                throw new RuntimeException(
                    'No fue posible insertar un registro en ' . $tabla
                );
            }

            return $id;
        };

        // COPIAR UNA TABLA Y CONSTRUIR SU MAPA DE IDS.

        $copiarTabla = function (
            string $tabla,
            array $columnas,
            ?callable $adaptar = null
        ) use ($origen, $insertar): array {

            $campos = '`' . implode('`,`', $columnas) . '`';

            $filtroTipo = $tabla === "categorias"
    ? " AND tipo <> 5 "
    : "";

            $registros = $this->filasCosteo(
                "SELECT id, {$campos}
                 FROM `{$tabla}`
                 WHERE corp_id = ?
                   AND eliminado = 0
                    {$filtroTipo}
                 ORDER BY id ASC",
                [$origen]
            );

            $mapa = [];

            foreach ($registros as $registro) {

                $anterior = (int)$registro['id'];

                unset($registro['id']);

                if ($adaptar !== null) {
                    $registro = $adaptar($registro);
                }

                $mapa[$anterior] = $insertar(
                    $tabla,
                    $registro
                );
            }

            return $mapa;
        };

        // RELACIONAR IDS OBLIGATORIOS.

        $relacionar = static function (
            array $mapa,
            $anterior,
            string $campo,
            bool $opcional = false
        ) {

            if ($anterior === null || (int)$anterior === 0) {
                if ($opcional) {
                    return null;
                }

                throw new UnexpectedValueException(
                    'Relación no válida: ' . $campo
                );
            }

            $anterior = (int)$anterior;

            if (!isset($mapa[$anterior])) {
                throw new UnexpectedValueException(
                    'No se encontró la relación de ' . $campo
                );
            }

            return $mapa[$anterior];
        };

        // PROVEEDORES.

        $proveedores = [];

        if ($copiar['proveedores']) {

            $proveedores = $copiarTabla(
                'suppliers',
                [
                    'name',
                    'contact_name',
                    'phone_number',
                    'mobile_number',
                    'email',
                    'address',
                    'company',
                    'rfc',
                    'legal_name',
                    'postal_code',
                    'bank',
                    'interbank_key',
                    'branch',
                    'account_number',
                    'account_holder'
                ]
            );

            $resultados['proveedores'] = count($proveedores);
        }

        if (!$copiar['productos']) {
            return $resultados;
        }

        // CATEGORÍAS.

        $categorias = $copiarTabla(
            'categorias',
            [
                'tipo',
                'nombre',
                'descripcion',
                'perfil_presentacion',
                'imagen',
                'activo'
            ]
        );

        $resultados['categorias'] = count($categorias);

        // PRODUCTOS Y SERVICIOS.

        $columnasProductos = [
            'code',
            'name',
            'tipo_producto',
            'modo_precio',
            'description',
            'ficha_tecnica',
            'unit',
            'purchase_price',
            'min_price',
            'profit_margin',
            'tipo_margen',
            'public_price',
            'precio_variable',
            'competitor_price',
            'barcode',
            'image_path',
            'min_stock',
            'max_stock',
            'classification',
            'categoria_id',
            'supplier_id',
            'presentation',
            'brand',
            'content',
            'clave_prod_serv_sat',
            'clave_unidad_sat',
            'objeto_impuesto_sat',
            'tipo_iva',
            'tasa_iva',
            'tipo_ieps',
            'valor_ieps',
            'precios_incluyen_impuestos',
            'dias_garantia',
            'terminos_garantia'
        ];

        for ($i = 2; $i <= 10; $i++) {
            $columnasProductos[] = 'precio' . $i;
            $columnasProductos[] = 'desde' . $i;
        }

        $productos = $copiarTabla(
            'products',
            $columnasProductos,
            function (array $producto) use (
                $categorias,
                $proveedores,
                $relacionar
            ): array {

                $producto['categoria_id'] = $relacionar(
                    $categorias,
                    $producto['categoria_id'],
                    'categoria_id',
                    true
                );

                $proveedorAnterior = (int)($producto['supplier_id'] ?? 0);

                $producto['supplier_id'] =
                    $proveedores[$proveedorAnterior] ?? null;

                // LA SUCURSAL EMPIEZA SIN INVENTARIO.

                $producto['stock'] = 0;
                $producto['last_purchase'] = null;
                $producto['version_catalogo'] = 1;

                return $producto;
            }
        );

        $resultados['productos'] = count($productos);

        // LISTAS DE PRECIOS.

        $listas = $copiarTabla(
            'listas_precios_costeo',
            ['nombre', 'tipo_precio_id', 'activo']
        );

        $resultados['listas_precios'] = count($listas);

        // MATERIALES DE COSTEO.

        $materiales = $copiarTabla(
            'materiales_costeo',
            [
                'producto_id',
                'codigo',
                'nombre',
                'unidad',
                'costo_unitario',
                'activo',
                'grupo_flete',
                'peso_unitario_kg'
            ],
            function (array $material) use (
                $productos,
                $relacionar
            ): array {

                $material['producto_id'] = $relacionar(
                    $productos,
                    $material['producto_id'],
                    'producto_id',
                    true
                );

                return $material;
            }
        );

        $resultados['materiales'] = count($materiales);

        // PRESENTACIONES.

        $presentaciones = $copiarTabla(
            'materiales_presentaciones',
            [
                'material_id',
                'codigo',
                'nombre',
                'factor_numerador',
                'factor_denominador',
                'factor_comercial',
                'permite_entrada',
                'permite_venta',
                'permite_mezcla',
                'cantidad_entera',
                'activo'
            ],
            function (array $presentacion) use (
                $materiales,
                $relacionar
            ): array {

                $presentacion['material_id'] = $relacionar(
                    $materiales,
                    $presentacion['material_id'],
                    'material_id'
                );

                return $presentacion;
            }
        );

        $resultados['presentaciones'] = count($presentaciones);

        // TARIFAS COMERCIALES DE MATERIALES.

        $tarifas = $copiarTabla(
            'tarifas_material_costeo',
            [
                'material_id',
                'lista_id',
                'recargo_pct',
                'activo'
            ],
            function (array $tarifa) use (
                $materiales,
                $listas,
                $relacionar
            ): array {

                $tarifa['material_id'] = $relacionar(
                    $materiales,
                    $tarifa['material_id'],
                    'material_id'
                );

                $tarifa['lista_id'] = $relacionar(
                    $listas,
                    $tarifa['lista_id'],
                    'lista_id'
                );

                return $tarifa;
            }
        );

        $resultados['tarifas'] = count($tarifas);

        // COPIAR ÚNICAMENTE LOS PRECIOS BASE VIGENTES.

        $precios = $this->filasCosteo(
            "SELECT
                h.material_id,
                h.presentacion_id,
                h.lista_id,
                h.costo_unitario,
                h.factor_numerador,
                h.factor_denominador,
                h.recargo_pct,
                h.adicional,
                h.precio_calculado,
                h.precio,
                h.precio_manual
             FROM materiales_precios_historial h
             INNER JOIN materiales_costeo m
                ON m.corp_id = h.corp_id
                AND m.id = h.material_id
             INNER JOIN materiales_presentaciones p
                ON p.corp_id = h.corp_id
                AND p.id = h.presentacion_id
                AND p.material_id = m.id
             INNER JOIN listas_precios_costeo l
                ON l.corp_id = h.corp_id
                AND l.id = h.lista_id
             WHERE h.corp_id = ?
               AND h.destino_id = 0
               AND h.activo = 1
               AND h.eliminado = 0
               AND h.fecha_vigencia <= NOW()
               AND m.activo = 1
               AND m.eliminado = 0
               AND p.activo = 1
               AND p.eliminado = 0
               AND p.permite_venta = 1
               AND l.activo = 1
               AND l.eliminado = 0
               AND p.factor_numerador = h.factor_numerador
               AND p.factor_denominador = h.factor_denominador
             ORDER BY h.fecha_vigencia DESC, h.id DESC",
            [$origen]
        );

        $vigentes = [];

        foreach ($precios as $precio) {

            $clave = $precio['material_id'] . ':' .
                $precio['presentacion_id'] . ':' .
                $precio['lista_id'];

            if (isset($vigentes[$clave])) {
                continue;
            }

            $vigentes[$clave] = true;

            $precio['material_id'] = $relacionar(
                $materiales,
                $precio['material_id'],
                'material_id'
            );

            $precio['presentacion_id'] = $relacionar(
                $presentaciones,
                $precio['presentacion_id'],
                'presentacion_id'
            );

            $precio['lista_id'] = $relacionar(
                $listas,
                $precio['lista_id'],
                'lista_id'
            );

            $precio['destino_id'] = 0;
            $precio['entrada_id'] = null;
            $precio['adquisicion_id'] = null;
            $precio['usuario_id'] = $this->usuarioOperador;
            $precio['observaciones'] =
                'Precio inicial copiado desde la matriz';

            $insertar(
                'materiales_precios_historial',
                $precio
            );

            $resultados['precios']++;
        }

        return $resultados;
    }

    private function copiarPersonasSucursal(
        string $origen,
        string $destino,
        bool $copiarClientes,
        bool $copiarProspectos
    ): array {

        $resultados = [
            'clientes' => 0,
            'prospectos' => 0
        ];

        if (!$copiarClientes && !$copiarProspectos) {
            return $resultados;
        }

        $tipos = [];

        if ($copiarClientes) {
            $tipos[] = '1';
        }

        if ($copiarProspectos) {
            $tipos[] = '0';
        }

        $marcas = implode(
            ',',
            array_fill(0, count($tipos), '?')
        );

        // CONSULTAR ÚNICAMENTE DATOS COMERCIALES

        $columnas = [
            'nombre',
            'apellido',
            'razon_social',
            'rfc',
            'alias',
            'correo',
            'correo_empresarial',
            'numero',
            'movil',
            'domicilio',
            'calle',
            'numext',
            'numint',
            'colonia',
            'municipio',
            'cp',
            'estado',
            'pais',
            'latitud',
            'longitud',
            'tipo',
            'grupo_id',
            'tipo_precio_id',
            'formAlta'
        ];

        $campos = '`' . implode('`,`', $columnas) . '`';

        $personas = $this->filasCosteo(
            "SELECT {$campos}
             FROM clientes
             WHERE corp_id = ?
               AND eliminado = 0
               AND tipo IN ({$marcas})
             ORDER BY id ASC",
            array_merge([$origen], $tipos)
        );

        $gruposNuevos = [];

        foreach ($personas as $persona) {

            // RELACIONAR GRUPO CON LA NUEVA SUCURSAL

            $grupoAnterior = (int)($persona['grupo_id'] ?? 0);

            $persona['grupo_id'] = null;

            if ($grupoAnterior > 0) {

                if (!isset($gruposNuevos[$grupoAnterior])) {

                    $grupo = $this->filaCosteo(
                        "SELECT nombre
                         FROM clientes_grupos
                         WHERE corp_id = ?
                           AND id = ?
                           AND eliminado = 0
                         LIMIT 1",
                        [$origen, $grupoAnterior]
                    );

                    if (!$grupo) {
                        throw new UnexpectedValueException(
                            'Se encontró un cliente relacionado '
                            . 'con un grupo que ya no está disponible.'
                        );
                    }

                    $stmtGrupo = $this->ejecutarSqlVenta(
                        "INSERT INTO clientes_grupos (
                            corp_id,
                            nombre,
                            eliminado,
                            fechaAlta
                        ) VALUES (?, ?, 0, NOW())",
                        'ss',
                        [$destino, $grupo['nombre']]
                    );

                    $grupoNuevo = (int)$this->conn->insert_id;
                    $stmtGrupo->close();

                    if ($grupoNuevo <= 0) {
                        throw new RuntimeException(
                            'No fue posible obtener el nuevo ID del grupo.'
                        );
                    }

                    $gruposNuevos[$grupoAnterior] = $grupoNuevo;
                }

                $persona['grupo_id'] = $gruposNuevos[$grupoAnterior];
            }

            // CREAR UN NUEVO REGISTRO INDEPENDIENTE

            $persona['corp_id'] = $destino;
            $persona['limite_credito'] = '0.00';
            $persona['eliminado'] = 0;

            $columnasInsert = '`' .
                implode('`,`', array_keys($persona)) . '`';

            $marcasInsert = implode(
                ',',
                array_fill(0, count($persona), '?')
            );

            $stmt = $this->ejecutarSqlVenta(
                "INSERT INTO clientes (
                    {$columnasInsert},
                    fechaAlta
                 ) VALUES (
                    {$marcasInsert},
                    NOW()
                 )",
                str_repeat('s', count($persona)),
                array_values($persona)
            );

            $afectadas = $stmt->affected_rows;
            $stmt->close();

            if ($afectadas !== 1) {
                throw new RuntimeException(
                    'No fue posible copiar un contacto.'
                );
            }

            if ((string)$persona['tipo'] === '1') {
                $resultados['clientes']++;
            } else {
                $resultados['prospectos']++;
            }
        }

        return $resultados;
    }

    public function eliminarSucursal(array $data = []): array {
        try {

            $corp = $this->corpMatrizSucursales();

            $sucursal = $this->textoVenta(
                $data,
                'corp_id',
                80
            );

            if ($sucursal === '' || $sucursal === $corp) {
                throw new InvalidArgumentException(
                    'Selecciona una sucursal válida.'
                );
            }

            $registro = $this->filaCosteo(
                "SELECT corp_id, activo
                 FROM corporativos
                 WHERE corp_id = ?
                   AND corp_padre_id = ?
                   AND id = 1
                   AND eliminado = 0
                 LIMIT 1",
                [$sucursal, $corp]
            );

            if (!$registro) {
                return [
                    'status' => 'warning',
                    'answer' => 'No se encontró la sucursal.',
                    'code' => 404
                ];
            }

            if ((int)$registro['activo'] === 1) {
                throw new UnexpectedValueException(
                    'La sucursal está operando y requiere '
                    . 'un procedimiento de cierre administrativo.'
                );
            }

            $ip = filter_var(
                $_SERVER['REMOTE_ADDR'] ?? '',
                FILTER_VALIDATE_IP
            ) ?: null;

            $stmt = $this->ejecutarSqlVenta(
                "UPDATE corporativos
                 SET eliminado = 1,
                     activo = 0,
                     `password` = NULL,
                     fecha_baja = UTC_TIMESTAMP(),
                     fecha_modificacion = UTC_TIMESTAMP(),
                     ip_modificacion = ?
                 WHERE corp_id = ?
                   AND corp_padre_id = ?
                   AND id = 1
                   AND eliminado = 0
                   AND activo = 0
                   AND COALESCE(
                       JSON_UNQUOTE(
                           JSON_EXTRACT(
                               CASE
                                   WHEN JSON_VALID(configuracion)
                                   THEN configuracion
                                   ELSE '{}'
                               END,
                               '$.alta_sucursal.estado'
                           )
                       ),
                       ''
                   ) <> 'COPIANDO'",
                'sss',
                [$ip, $sucursal, $corp]
            );

            $afectadas = $stmt->affected_rows;
            $stmt->close();

            if ($afectadas !== 1) {
                throw new UnexpectedValueException(
                    'La sucursal cambió de estado. Actualiza el listado.'
                );
            }

            return [
                'status' => 'ok',
                'answer' => 'Sucursal eliminada correctamente.',
                'code' => 200
            ];

        } catch (Throwable $e) {
            return $this->errorSucursal($e);
        }
    }

    public function getDatosEmpresa(): array {
        try {
            if (!$this->conn) {
                throw new RuntimeException("Sin conexión.");
            }

            $this->exigirAdminClientes();
            $corp = $this->corpClientes();

            $stmt = $this->ejecutarSqlVenta(
                "SELECT
                    corp_id,
                    nombre,
                    razon_social,
                    rfc,
                    regimen_fiscal,
                    tipo_sociedad,
                    descripcion,
                    telefono,
                    whatsapp,
                    correo,
                    sitio_web,
                    direccion,
                    colonia,
                    municipio,
                    estado,
                    codigo_postal,
                    pais,
                    latitud,
                    longitud,
                    img_empresa,
                    color_institucional,
                    moneda_principal,
                    monedas_adicionales,
                    idioma,
                    zona_horaria,
                    copias_ticket,
                    copias_nota,
                    color_nota_cliente,
                    color_nota_empresa,
                    copias_pedido,
                    copias_abono,
                    mostrar_img_ticket,
                    mostrar_img_nota,
                    mostrar_iva,
                    mostrar_precio_unitario_ticket,
                    mostrar_subtotales_documentos,
                    ocultar_contacto_cliente,
                    mensaje_debajo_total,
                    pie_ticket,
                    pie_nota,
                    permitir_venta_sin_stock,
                    permitir_pedido_sin_stock,
                    permitir_cotizacion_sin_stock,
                    fecha_modificacion
                 FROM corporativos
                 WHERE corp_id = ?
                   AND id = 1
                   AND activo = 1
                   AND eliminado = 0
                 LIMIT 1",
                "s",
                [$corp]
            );

            $empresa = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$empresa) {
                return [
                    "status" => "warning",
                    "answer" => "No se encontró la empresa activa.",
                    "code" => 404
                ];
            }

            $empresa["version"] = hash(
                "sha256",
                json_encode(
                    $empresa,
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                )
            );

            return [
                "status" => "ok",
                "answer" => "Datos de la empresa consultados.",
                "results" => $empresa,
                "code" => 200
            ];

        } catch (DomainException $e) {
            return [
                "status" => "warning",
                "answer" => $e->getMessage(),
                "code" => 403
            ];

        } catch (Throwable $e) {
            error_log("getDatosEmpresa: " . $e->getMessage());

            return [
                "status" => "error",
                "answer" => "No fue posible consultar los datos de la empresa.",
                "code" => 500
            ];
        }
    }

        public function guardarDatosEmpresa(
        array $data,
        ?array $archivo = null
    ): array {
        try {
            $consulta = $this->getDatosEmpresa();

            if ($consulta["status"] !== "ok") {
                return $consulta;
            }

            $original = $consulta["results"];
            $corp = $this->corpClientes();

            // VALIDAR VERSIÓN DE LOS DATOS
            if (
                !is_string($data["version"] ?? null) ||
                !hash_equals($original["version"], $data["version"])
            ) {
                return [
                    "status" => "warning",
                    "answer" => "Los datos cambiaron. Cierra y vuelve a abrir el formulario.",
                    "code" => 409
                ];
            }

            // CAMPOS EDITABLES Y LONGITUDES PERMITIDAS
            $longitudes = [
                "nombre" => 150,
                "razon_social" => 200,
                "rfc" => 13,
                "regimen_fiscal" => 50,
                "tipo_sociedad" => 100,
                "descripcion" => 255,
                "telefono" => 30,
                "whatsapp" => 30,
                "correo" => 150,
                "sitio_web" => 255,
                "direccion" => 255,
                "colonia" => 120,
                "municipio" => 120,
                "estado" => 120,
                "codigo_postal" => 10,
                "pais" => 2,
                "color_institucional" => 7,
                "idioma" => 10,
                "zona_horaria" => 64,
                "mensaje_debajo_total" => 500,
                "pie_ticket" => 500,
                "pie_nota" => 500
            ];

            $valores = [];

            foreach ($longitudes as $campo => $maximo) {
                if (!is_string($data[$campo] ?? null)) {
                    throw new InvalidArgumentException(
                        "Falta un valor válido para: " . $campo
                    );
                }

                $valor = trim($data[$campo]);

                if (
                    !preg_match('//u', $valor) ||
                    strpos($valor, "\0") !== false ||
                    preg_match_all('/./us', $valor) > $maximo
                ) {
                    throw new InvalidArgumentException(
                        "Revisa el contenido de: " . $campo
                    );
                }

                $valores[$campo] = $valor === "" ? null : $valor;
            }

            if ($valores["nombre"] === null) {
                throw new InvalidArgumentException(
                    "El nombre de la empresa es obligatorio."
                );
            }

            if ($valores["rfc"] !== null) {
                $valores["rfc"] = strtoupper($valores["rfc"]);
            }

            // CORREO ELECTRÓNICO
            if (
                $valores["correo"] !== null &&
                !filter_var($valores["correo"], FILTER_VALIDATE_EMAIL)
            ) {
                throw new InvalidArgumentException(
                    "Introduce un correo electrónico válido."
                );
            }

            // SITIO WEB
            if ($valores["sitio_web"] !== null) {
                if (
                    !filter_var($valores["sitio_web"], FILTER_VALIDATE_URL) ||
                    !in_array(
                        strtolower((string)parse_url(
                            $valores["sitio_web"],
                            PHP_URL_SCHEME
                        )),
                        ["http", "https"],
                        true
                    )
                ) {
                    throw new InvalidArgumentException(
                        "Introduce una dirección web válida."
                    );
                }
            }

            // COLOR INSTITUCIONAL
            $valores["color_institucional"] = strtoupper(
                $valores["color_institucional"] ?? ""
            );

            if (!preg_match(
                '/^#[0-9A-F]{6}$/D',
                $valores["color_institucional"]
            )) {
                throw new InvalidArgumentException(
                    "El color institucional no es válido."
                );
            }

            // PAÍS, IDIOMA Y ZONA HORARIA
            $valores["pais"] = strtoupper($valores["pais"] ?? "");

            if (!preg_match('/^[A-Z]{2}$/D', $valores["pais"])) {
                throw new InvalidArgumentException(
                    "El código de país no es válido."
                );
            }

            if (!preg_match(
                '/^[a-z]{2}(?:-[A-Z]{2})?$/D',
                $valores["idioma"] ?? ""
            )) {
                throw new InvalidArgumentException("Idioma no válido.");
            }

            if (!in_array(
                $valores["zona_horaria"],
                DateTimeZone::listIdentifiers(),
                true
            )) {
                throw new InvalidArgumentException("Zona horaria no válida.");
            }

            // COORDENADAS GEOGRÁFICAS
            foreach (["latitud" => 90, "longitud" => 180] as $campo => $limite) {
                if (!is_string($data[$campo] ?? null)) {
                    throw new InvalidArgumentException(
                        "Coordenada no válida: " . $campo
                    );
                }

                $valor = trim($data[$campo]);

                if ($valor === "") {
                    $valores[$campo] = null;
                    continue;
                }

                if (
                    !preg_match('/^-?\d{1,3}(?:\.\d{1,6})?$/D', $valor) ||
                    abs((float)$valor) > $limite
                ) {
                    throw new InvalidArgumentException(
                        "Coordenada no válida: " . $campo
                    );
                }

                $valores[$campo] = number_format((float)$valor, 6, ".", "");
            }

            if (
                ($valores["latitud"] === null) !==
                ($valores["longitud"] === null)
            ) {
                throw new InvalidArgumentException(
                    "Introduce ambas coordenadas o deja ambas vacías."
                );
            }

            // MONEDAS ADICIONALES
             // VALIDAR MONEDAS CONTRA EL CATÁLOGO CENTRAL
            $catalogoMonedas = (new utils())->getMonedas();

            $monedasPermitidas = array_column(
                $catalogoMonedas["results"],
                "moneda",
                "code"
            );

            $monedaPrincipal = $data["moneda_principal"] ?? null;

            if (
                !is_string($monedaPrincipal) ||
                !isset($monedasPermitidas[$monedaPrincipal])
            ) {
                throw new InvalidArgumentException(
                    "Selecciona una moneda principal válida."
                );
            }

            // CONSERVAR LA MONEDA BASE DE EMPRESAS EXISTENTES
            if ($monedaPrincipal !== $original["moneda_principal"]) {
                throw new InvalidArgumentException(
                    "No se puede cambiar la moneda principal hasta habilitar la migración monetaria."
                );
            }

            $monedasJson = $data["monedas_adicionales"] ?? null;

            if (
                !is_string($monedasJson) ||
                strlen($monedasJson) > 4096
            ) {
                throw new InvalidArgumentException(
                    "Selecciona las divisas adicionales correctamente."
                );
            }

            try {
                $monedas = json_decode(
                    $monedasJson,
                    false,
                    32,
                    JSON_THROW_ON_ERROR
                );
            } catch (JsonException $e) {
                throw new InvalidArgumentException(
                    "El formato de las divisas no es válido."
                );
            }

            if (
                !is_array($monedas) ||
                !array_is_list($monedas) ||
                count($monedas) > count($monedasPermitidas)
            ) {
                throw new InvalidArgumentException(
                    "La selección de divisas no es válida."
                );
            }

            $divisas = [];

            foreach ($monedas as $moneda) {
                if (
                    !is_string($moneda) ||
                    !isset($monedasPermitidas[$moneda])
                ) {
                    throw new InvalidArgumentException(
                        "Se seleccionó una moneda que no existe en el catálogo."
                    );
                }

                if ($moneda === $monedaPrincipal) {
                    throw new InvalidArgumentException(
                        "La moneda principal no puede ser una divisa adicional."
                    );
                }

                $divisas[] = $moneda;
            }

            $divisas = array_values(array_unique($divisas));
            sort($divisas, SORT_STRING);

            $valores["monedas_adicionales"] = $divisas
                ? json_encode($divisas, JSON_THROW_ON_ERROR)
                : null;

            // CANTIDAD DE IMPRESIONES
            foreach ([
                "copias_ticket",
                "copias_nota",
                "copias_pedido",
                "copias_abono"
            ] as $campo) {
                if (!in_array($data[$campo] ?? null, ["1", "2"], true)) {
                    throw new InvalidArgumentException(
                        "Número de copias no válido: " . $campo
                    );
                }

                $valores[$campo] = (int)$data[$campo];
            }

            // COLORES DE IMPRESIÓN DE NOTAS

            foreach ([
                "color_nota_cliente",
                "color_nota_empresa"
            ] as $campo) {

                if (!in_array(
                    $data[$campo] ?? null,
                    self::COLORES_NOTA,
                    true
                )) {
                    throw new InvalidArgumentException(
                        "Configuración de color no válida: " . $campo
                    );
                }

                $valores[$campo] = $data[$campo];
            }

            // CONFIGURACIONES DE IMPRESIÓN E INVENTARIO
            foreach ([
                "mostrar_img_ticket",
                "mostrar_img_nota",
                "mostrar_iva",
                "mostrar_precio_unitario_ticket",
                "mostrar_subtotales_documentos",
                "ocultar_contacto_cliente",
                "permitir_venta_sin_stock",
                "permitir_pedido_sin_stock",
                "permitir_cotizacion_sin_stock"
            ] as $campo) {
                if (!in_array($data[$campo] ?? null, ["0", "1"], true)) {
                    throw new InvalidArgumentException(
                        "Configuración no válida: " . $campo
                    );
                }

                $valores[$campo] = (int)$data[$campo];
            }

            // PROCESAR NUEVA IMAGEN, SI FUE SELECCIONADA
            $archivoNuevo = null;

            if (
                $archivo !== null &&
                ($archivo["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
            ) {
                if (
                    ($archivo["error"] ?? null) !== UPLOAD_ERR_OK ||
                    !is_string($archivo["tmp_name"] ?? null) ||
                    !is_uploaded_file($archivo["tmp_name"])
                ) {
                    throw new InvalidArgumentException(
                        "No fue posible recibir la imagen."
                    );
                }

                $tamano = filesize($archivo["tmp_name"]);

                if ($tamano === false || $tamano < 1 || $tamano > 2 * 1024 * 1024) {
                    throw new InvalidArgumentException(
                        "La imagen debe pesar como máximo 2 MB."
                    );
                }

                $contenido = file_get_contents($archivo["tmp_name"]);

                if ($contenido === false) {
                    throw new RuntimeException("No se pudo leer la imagen.");
                }

                // REUTILIZAR EL PROCESAMIENTO EXISTENTE
                $imagen = $this->prepararImagenProducto($contenido);

                $directorio = dirname(__DIR__) . "/uploads/empresas";

                if (!is_dir($directorio) || !is_writable($directorio)) {
                    throw new RuntimeException(
                        "El directorio de imágenes no está disponible."
                    );
                }

                $nombreArchivo = bin2hex(random_bytes(16)) . ".jpg";
                $archivoNuevo = $directorio . "/" . $nombreArchivo;

                if (
                    @file_put_contents($archivoNuevo, $imagen, LOCK_EX)
                    !== strlen($imagen)
                ) {
                    @unlink($archivoNuevo);
                    throw new RuntimeException("No se pudo guardar la imagen.");
                }

                $valores["img_empresa"] = "uploads/empresas/" . $nombreArchivo;
            }

            // ACTUALIZAR ÚNICAMENTE LOS CAMPOS MODIFICADOS
            $set = [];
            $parametros = [];

            foreach ($valores as $campo => $valor) {
                if (
                    $original[$campo] === $valor ||
                    (
                        $original[$campo] !== null &&
                        $valor !== null &&
                        (string)$original[$campo] === (string)$valor
                    )
                ) {
                    continue;
                }

                $set[] = "`" . $campo . "` = ?";
                $parametros[] = $valor;
            }

            if (!$set) {
                return [
                    "status" => "ok",
                    "answer" => "No hay cambios pendientes.",
                    "code" => 200
                ];
            }

            // AUDITORÍA
            $ip = filter_var(
                $_SERVER["REMOTE_ADDR"] ?? "",
                FILTER_VALIDATE_IP
            ) ?: null;

            $set[] = "fecha_modificacion = UTC_TIMESTAMP()";
            $set[] = "ip_modificacion = ?";
            $parametros[] = $ip;

            $sql = "UPDATE corporativos
                    SET " . implode(", ", $set) . "
                    WHERE corp_id = ?
                      AND id = 1
                      AND activo = 1
                      AND eliminado = 0";

            $parametros[] = $corp;

            // EVITAR SOBREESCRIBIR MODIFICACIONES CONCURRENTES
            unset($original["corp_id"], $original["version"]);

            foreach ($original as $campo => $valor) {
                $sql .= " AND CAST(`" . $campo . "` AS BINARY)
                          <=> CAST(? AS BINARY)";
                $parametros[] = $valor;
            }

            $stmt = $this->ejecutarSqlVenta(
                $sql,
                str_repeat("s", count($parametros)),
                $parametros
            );

            $afectadas = $stmt->affected_rows;
            $stmt->close();

            if ($afectadas === 0) {
                if ($archivoNuevo !== null) {
                    @unlink($archivoNuevo);
                }

                $actual = $this->getDatosEmpresa();

                if (
                    $actual["status"] === "ok" &&
                    hash_equals(
                        $consulta["results"]["version"],
                        $actual["results"]["version"]
                    )
                ) {
                    return [
                        "status" => "ok",
                        "answer" => "No hay cambios pendientes.",
                        "code" => 200
                    ];
                }

                return [
                    "status" => "warning",
                    "answer" => "La empresa fue modificada. Vuelve a consultar los datos.",
                    "code" => 409
                ];
            }

            return [
                "status" => "ok",
                "answer" => "Datos de la empresa actualizados correctamente.",
                "code" => 200
            ];

        } catch (InvalidArgumentException $e) {
            return [
                "status" => "warning",
                "answer" => $e->getMessage(),
                "code" => 400
            ];

        } catch (Throwable $e) {
            error_log("guardarDatosEmpresa: " . $e->getMessage());

            return [
                "status" => "error",
                "answer" => "No fue posible actualizar los datos de la empresa.",
                "code" => 500
            ];
        }
    }

    public function getClientes(array $data = []): array {
        try {
            if (!$this->conn) throw new RuntimeException('Sin conexión.');

            
$stmt = $this->ejecutarSqlVenta(
    "SELECT
        corp_id,
        id,
        nombre,
        apellido,
        razon_social,
        rfc,
        alias,
        correo,
        correo_empresarial,
        numero,
        movil,
        domicilio,
        calle,
        numext,
        numint,
        colonia,
        municipio,
        cp,
        estado,
        pais,
        latitud,
        longitud,
        tipo,
        grupo_id,
        tipo_precio_id,
        limite_credito,
        notas,
        formAlta,
        fechaAlta,
        fechaEditado
     FROM clientes
     WHERE corp_id = ?
       AND eliminado = 0
     ORDER BY nombre ASC, apellido ASC, id ASC",
    "s",
    [$this->corpClientes()]
);


            $clientes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            return [
                'status'=>'ok',
                'code'=>200,
                'answer'=>'Clientes consultados.',
                'results'=>$clientes
            ];
        } catch (Throwable $e) {
            
            return [
                'status'=>'error',
                'code'=>500,
                'answer'=>'No fue posible consultar clientes.'
            ];
        }
    }

    public function guardarCliente(array $data = []): array {
        try {
            if (!$this->conn) throw new RuntimeException('Sin conexión.');

            $this->exigirAdminClientes();
            $corp = $this->corpClientes();

            $id = filter_var(
                $data['id'] ?? 0,
                FILTER_VALIDATE_INT,
                ['options'=>['min_range'=>0]]
            );

            if ($id === false) {
                throw new InvalidArgumentException('ID inválido.');
            }

            
$longitudes = [
    'nombre' => 100,
    'apellido' => 150,
    'razon_social' => 200,
    'rfc' => 13,
    'alias' => 150,
    'correo' => 190,
    'correo_empresarial' => 190,
    'numero' => 30,
    'movil' => 30,
    'domicilio' => 255,
    'calle' => 150,
    'numext' => 20,
    'numint' => 20,
    'colonia' => 150,
    'municipio' => 120,
    'cp' => 10,
    'estado' => 100,
    'pais' => 100
];


            $valores = [];

            foreach ($longitudes as $campo=>$maximo) {
                $texto = $this->textoVenta($data, $campo, $maximo);
                $valores[$campo] = $texto === '' ? null : $texto;
            }


$notas = $this->textoVenta($data, 'notas', 3000);
$valores['notas'] = $notas === '' ? null : $notas;

if ($valores['rfc'] !== null) {
    $rfc = strtoupper($valores['rfc']);
    $rfc = str_replace('ñ', 'Ñ', $rfc);

    if (!preg_match(
        '/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/u',
        $rfc
    )) {
        throw new InvalidArgumentException(
            'El RFC debe contener 12 o 13 caracteres válidos.'
        );
    }

    $valores['rfc'] = $rfc;
}

if (
    $valores['correo_empresarial'] !== null &&
    !filter_var(
        $valores['correo_empresarial'],
        FILTER_VALIDATE_EMAIL
    )
) {
    throw new InvalidArgumentException(
        'El correo empresarial no es válido.'
    );
}


            if ($valores['nombre'] === null) {
                throw new InvalidArgumentException(
                    'Escribe el nombre del cliente.'
                );
            }

            if ($valores['correo'] !== null &&
                !filter_var($valores['correo'], FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('El correo no es válido.');
            }

            $tipo = (string)($data['tipo'] ?? '1');

            if (!in_array($tipo, ['0','1'], true)) {
                throw new InvalidArgumentException(
                    'Tipo de cliente inválido.'
                );
            }

            $valores['tipo'] = $tipo;

            $credito = trim((string)($data['limite_credito'] ?? '0'));

            if ($credito === '') $credito = '0';

            if (!preg_match(
                '/^\d{1,13}(?:\.\d{1,2})?$/D',
                $credito
            )) {
                throw new InvalidArgumentException(
                    'Límite de crédito inválido.'
                );
            }

            $valores['limite_credito'] = $credito;


if (
    isset($data['grupo_id']) &&
    !is_scalar($data['grupo_id'])
) {
    throw new InvalidArgumentException(
        'El grupo seleccionado no es válido.'
    );
}

$grupo = trim((string)($data['grupo_id'] ?? ''));

$valores['grupo_id'] = null;

if ($grupo !== '') {
    if (!ctype_digit($grupo) || (int)$grupo <= 0) {
        throw new InvalidArgumentException(
            'Selecciona un grupo válido.'
        );
    }

    $grupoId = (int)$grupo;

    $stmt = $this->ejecutarSqlVenta(
        "SELECT id
         FROM clientes_grupos
         WHERE corp_id = ?
           AND id = ?
           AND eliminado = 0
         LIMIT 1",
        "si",
        [$corp, $grupoId]
    );

    $grupoExiste = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$grupoExiste) {
        throw new InvalidArgumentException(
            'El grupo seleccionado no existe o fue eliminado.'
        );
    }

    $valores['grupo_id'] = $grupoId;
}

if (
    isset($data['tipo_precio_id']) &&
    !is_scalar($data['tipo_precio_id'])
) {
    throw new InvalidArgumentException(
        'El tipo de precio no es válido.'
    );
}

$tipoPrecio = trim(
    (string)($data['tipo_precio_id'] ?? '1')
);

if ($tipoPrecio === '') {
    $tipoPrecio = '1';
}

if (!preg_match('/^(10|[1-9])$/D', $tipoPrecio)) {
    throw new InvalidArgumentException(
        'El tipo de precio debe estar entre 1 y 10.'
    );
}

$valores['tipo_precio_id'] = (int)$tipoPrecio;


            $coordenadas = [];

            foreach (['latitud'=>90, 'longitud'=>180] as $campo=>$limite) {
                $valor = trim((string)($data[$campo] ?? ''));

                if ($valor === '') {
                    $coordenadas[$campo] = null;
                } elseif (
                    !is_numeric($valor) ||
                    !is_finite((float)$valor) ||
                    abs((float)$valor) > $limite
                ) {
                    throw new InvalidArgumentException(
                        'Coordenadas inválidas.'
                    );
                } else {
                    $coordenadas[$campo] = number_format(
                        (float)$valor, 8, '.', ''
                    );
                }
            }

            if (
                ($coordenadas['latitud'] === null) !==
                ($coordenadas['longitud'] === null)
            ) {
                throw new InvalidArgumentException(
                    'Indica ambas coordenadas o ninguna.'
                );
            }

            $valores = array_merge($valores, $coordenadas);

            $nombreCompleto = trim(
                $valores['nombre'] . ' ' . ($valores['apellido'] ?? '')
            );

            $stmt = $this->ejecutarSqlVenta(
                "SELECT id FROM clientes
                 WHERE corp_id=? AND eliminado=0 AND id<>?
                   AND TRIM(CONCAT_WS(' ',nombre,apellido))
                       COLLATE utf8mb4_general_ci
                       = ? COLLATE utf8mb4_general_ci
                 LIMIT 1",
                'sis', [$corp, $id, $nombreCompleto]
            );

            $duplicado = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($duplicado) {
                return [
                    'status'=>'warning',
                    'code'=>409,
                    'answer'=>'Ya existe un cliente activo con ese nombre completo.'
                ];
            }

            $columnas = array_keys($valores);
            $parametros = array_values($valores);

            if ($id === 0) {
                $sql = 'INSERT INTO clientes (`corp_id`,`formAlta`,`' .
                    implode('`,`', $columnas) .
                    '`) VALUES (?,\'ORGANICO\',' .
                    implode(',', array_fill(0, count($columnas), '?')) .
                    ')';

                $stmt = $this->ejecutarSqlVenta(
                    $sql,
                    str_repeat('s', count($columnas) + 1),
                    array_merge([$corp], $parametros)
                );

                $stmt->close();
                $id = (int)$this->conn->insert_id;
            } else {
                $stmt = $this->ejecutarSqlVenta(
                    'SELECT id FROM clientes
                     WHERE corp_id=? AND id=? AND eliminado=0 LIMIT 1',
                    'si', [$corp, $id]
                );

                $existe = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$existe) {
                    return [
                        'status'=>'warning',
                        'code'=>404,
                        'answer'=>'El cliente ya no está disponible.'
                    ];
                }

                $asignaciones = [];

                foreach ($columnas as $columna) {
                    $asignaciones[] = '`' . $columna . '`=?';
                }

                $sql = 'UPDATE clientes SET ' .
    implode(', ', $asignaciones) .
    ', fechaEditado=NOW()
     WHERE corp_id=? AND id=? AND eliminado=0';

                $stmt = $this->ejecutarSqlVenta(
                    $sql,
                    str_repeat('s', count($columnas)) . 'si',
                    array_merge($parametros, [$corp, $id])
                );

                $stmt->close();
            }

            return [
                'status'=>'ok',
                'code'=>200,
                'answer'=>'Cliente guardado correctamente.',
                'results'=>['id'=>$id]
            ];
        } catch (DomainException $e) {
            return [
                'status'=>'warning',
                'code'=>403,
                'answer'=>$e->getMessage()
            ];
        } catch (InvalidArgumentException $e) {
            return [
                'status'=>'warning',
                'code'=>400,
                'answer'=>$e->getMessage()
            ];
        } catch (Throwable $e) {
            
            return [
                'status'=>'error',
                'code'=>500,
                'answer'=>'No fue posible guardar el cliente.'
            ];
        }
    }

    public function eliminarCliente(array $data = []): array {
        try {
            if (!$this->conn) throw new RuntimeException('Sin conexión.');

            $this->exigirAdminClientes();

            $id = filter_var(
                $data['id'] ?? 0,
                FILTER_VALIDATE_INT,
                ['options'=>['min_range'=>1]]
            );

            if ($id === false) {
                throw new InvalidArgumentException('ID inválido.');
            }

            
$stmt = $this->ejecutarSqlVenta(
    "UPDATE clientes
     SET eliminado = 1,
         fechaEliminado = NOW(),
         fechaEditado = NOW()
     WHERE corp_id = ?
       AND id = ?
       AND eliminado = 0",
    "si",
    [$this->corpClientes(), $id]
);


            $cambiados = $stmt->affected_rows;
            $stmt->close();

            if ($cambiados === 0) {
                return [
                    'status'=>'warning',
                    'code'=>404,
                    'answer'=>'El cliente ya no está disponible.'
                ];
            }

            return [
                'status'=>'ok',
                'code'=>200,
                'answer'=>'Cliente eliminado del catálogo.'
            ];
        } catch (DomainException $e) {
            return [
                'status'=>'warning',
                'code'=>403,
                'answer'=>$e->getMessage()
            ];
        } catch (InvalidArgumentException $e) {
            return [
                'status'=>'warning',
                'code'=>400,
                'answer'=>$e->getMessage()
            ];
        } catch (Throwable $e) {
            
            return [
                'status'=>'error',
                'code'=>500,
                'answer'=>'No fue posible eliminar el cliente.'
            ];
        }
    }


    public function getCatalogosClientes(): array {
        try {
            if (!$this->conn) {
                throw new RuntimeException('Sin conexión con MySQL.');
            }

            $corp = $this->corpClientes();

            $stmt = $this->ejecutarSqlVenta(
                "SELECT id, nombre
                 FROM clientes_grupos
                 WHERE corp_id = ?
                   AND eliminado = 0
                 ORDER BY nombre ASC, id ASC",
                "s",
                [$corp]
            );

            $grupos = $stmt->get_result()
                ->fetch_all(MYSQLI_ASSOC);

            $stmt->close();

            $precios = $this->listasProducto($corp);

            return [
                'status' => 'ok',
                'code' => 200,
                'answer' => 'Catálogos consultados correctamente.',
                'results' => [
                    'grupos' => $grupos,
                    'precios' => $precios
                ]
            ];

        } catch (Throwable $e) {
           

            return [
                'status' => 'error',
                'code' => 500,
                'answer' => 'No fue posible consultar los catálogos.'
            ];
        }
    }


    public function guardarCatalogoCliente(array $data = []): array {
        try {
            if (!$this->conn) {
                throw new RuntimeException('Sin conexión con MySQL.');
            }

            $this->exigirAdminClientes();

            $tipo = $this->textoVenta(
                $data,
                'tipo_catalogo',
                20
            );

            if ($tipo !== 'grupo') {
                throw new InvalidArgumentException(
                    'Solo se permite crear grupos de clientes.'
                );
            }

            $nombre = $this->textoVenta(
                $data,
                'nombre',
                80
            );

            if ($nombre === '') {
                throw new InvalidArgumentException(
                    'Escribe el nombre del grupo.'
                );
            }

            $corp = $this->corpClientes();

            $stmt = $this->ejecutarSqlVenta(
                "SELECT id
                 FROM clientes_grupos
                 WHERE corp_id = ?
                   AND nombre = ?
                   AND eliminado = 0
                 LIMIT 1",
                "ss",
                [$corp, $nombre]
            );

            $existe = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($existe) {
                return [
                    'status' => 'warning',
                    'code' => 409,
                    'answer' => 'Ya existe un grupo con ese nombre.'
                ];
            }

            $stmt = $this->ejecutarSqlVenta(
                "INSERT INTO clientes_grupos (
                    corp_id,
                    nombre,
                    eliminado,
                    fechaAlta
                ) VALUES (?, ?, 0, NOW())",
                "ss",
                [$corp, $nombre]
            );

            $stmt->close();

            $id = (int)$this->conn->insert_id;

            return [
                'status' => 'ok',
                'code' => 200,
                'answer' => 'Grupo creado correctamente.',
                'results' => [
                    'id' => $id,
                    'nombre' => $nombre
                ]
            ];

        } catch (DomainException $e) {
            return [
                'status' => 'warning',
                'code' => 403,
                'answer' => $e->getMessage()
            ];

        } catch (InvalidArgumentException $e) {
            return [
                'status' => 'warning',
                'code' => 400,
                'answer' => $e->getMessage()
            ];

        } catch (Throwable $e) {
          

            return [
                'status' => 'error',
                'code' => 500,
                'answer' => 'No fue posible crear el grupo.'
            ];
        }
    }



public function getColaboradores(array $data = []): array {
    $json = [];

    try {
        if (!$this->conn) throw new RuntimeException('No hay conexión con MySQL.');
        $this->exigirAdminClientes();
        $corp = $this->corpClientes();
        $buscar = $this->textoVenta($data, 'buscar', 100);
        $pagina = filter_var($data['pagina'] ?? 1, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($pagina === false || $pagina > 100000) throw new InvalidArgumentException('Página inválida.');

        $limite = 12;
        $where = 'WHERE corp_id=? AND eliminado=0';
        $tipos = 's';
        $params = [$corp];

        if ($buscar !== '') {
            $patron = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $buscar) . '%';
            $where .= " AND (nombre LIKE ? ESCAPE '!' OR apellidos LIKE ? ESCAPE '!'
                         OR CONCAT_WS(' ', nombre, apellidos) LIKE ? ESCAPE '!'
                         OR correo LIKE ? ESCAPE '!' OR correo_empresarial LIKE ? ESCAPE '!'
                         OR telefono LIKE ? ESCAPE '!' OR movil LIKE ? ESCAPE '!'
                         OR area LIKE ? ESCAPE '!' OR cargo LIKE ? ESCAPE '!')";
            $tipos .= str_repeat('s', 9);
            $params = array_merge($params, array_fill(0, 9, $patron));
        }

        $stmt = $this->ejecutarSqlVenta("SELECT COUNT(*) AS total FROM colaboradores $where", $tipos, $params);
        $total = (int)$stmt->get_result()->fetch_assoc()['total'];
        $stmt->close();

        $paginas = max(1, (int)ceil($total / $limite));
        $pagina = min($pagina, $paginas);
        $offset = ($pagina - 1) * $limite;

        $stmt = $this->ejecutarSqlVenta(
            "SELECT corp_id, id, usuario_id, nombre, apellidos, correo, correo_empresarial,
                    telefono, movil, curp, rfc, nss, area, cargo, fecha_ingreso,
                    sindicalizado, horas_semanales, dias_trabajo, tipo_pago, salario_mensual,
                    direccion, colonia, municipio, codigo_postal, estado, pais, foto_ruta,
                    observaciones, fechaAlta, fechaEditado
             FROM colaboradores $where ORDER BY id DESC LIMIT ? OFFSET ?",
            $tipos . 'ii', array_merge($params, [$limite, $offset])
        );

        $colaboradores = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($colaboradores as &$colaborador) {
            $colaborador['id'] = (int)$colaborador['id'];
            $colaborador['usuario_id'] = $colaborador['usuario_id'] === null ? null : (int)$colaborador['usuario_id'];
            $colaborador['sindicalizado'] = (int)$colaborador['sindicalizado'];
        }
        unset($colaborador);

        $json['status'] = 'ok';
        $json['answer'] = 'Colaboradores consultados correctamente.';
        $json['results'] = compact('colaboradores', 'total', 'pagina', 'paginas');
        $json['code'] = 200;
    } catch (DomainException $e) {
        $json = ['status'=>'warning', 'answer'=>$e->getMessage(), 'code'=>403];
    } catch (InvalidArgumentException $e) {
        $json = ['status'=>'warning', 'answer'=>$e->getMessage(), 'code'=>400];
    } catch (Throwable $e) {
        $json = ['status'=>'error', 'answer'=>'No fue posible consultar colaboradores.', 'code'=>500];
    }

    return $json;
}



public function guardarColaborador(array $data = []): array {
    $json = [];

    try {
        if (!$this->conn) throw new RuntimeException('No hay conexión con MySQL.');
        $this->exigirAdminClientes();
        $corp = $this->corpClientes();
        $id = filter_var($data['id'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
        if ($id === false) throw new InvalidArgumentException('Identificador del colaborador inválido.');

        $limites = [
            'nombre'=>100, 'apellidos'=>150, 'correo'=>190, 'correo_empresarial'=>190,
            'telefono'=>30, 'movil'=>30, 'curp'=>18, 'rfc'=>13, 'nss'=>11,
            'area'=>100, 'cargo'=>100, 'direccion'=>255, 'colonia'=>150,
            'municipio'=>120, 'codigo_postal'=>10, 'estado'=>100, 'pais'=>100,
            'observaciones'=>3000
        ];

        $campos = [];
        foreach ($limites as $campo => $maximo) {
            $valor = $this->textoVenta($data, $campo, $maximo);
            $campos[$campo] = $valor === '' ? null : $valor;
        }

        if ($campos['nombre'] === null || $campos['apellidos'] === null) {
            throw new InvalidArgumentException('Escribe el nombre y los apellidos del colaborador.');
        }

        if ($campos['pais'] === null) $campos['pais'] = 'México';

        foreach (['correo', 'correo_empresarial'] as $campo) {
            if ($campos[$campo] !== null && !filter_var($campos[$campo], FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Revisa el formato de ' . $campo . '.');
            }
        }

        foreach (['curp', 'rfc', 'nss'] as $campo) {
            if ($campos[$campo] !== null) $campos[$campo] = strtoupper($campos[$campo]);
        }

        if ($campos['curp'] !== null && !preg_match('/^[A-Z0-9]{18}$/D', $campos['curp'])) {
            throw new InvalidArgumentException('La CURP debe tener 18 caracteres válidos.');
        }

        if ($campos['rfc'] !== null && !preg_match('/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/uD', $campos['rfc'])) {
            throw new InvalidArgumentException('El RFC no es válido.');
        }

        if ($campos['nss'] !== null && !preg_match('/^\d{11}$/D', $campos['nss'])) {
            throw new InvalidArgumentException('El NSS debe tener 11 dígitos.');
        }

        $fecha = $this->textoVenta($data, 'fecha_ingreso', 10);
        if ($fecha !== '') {
            $fechaValida = DateTime::createFromFormat('!Y-m-d', $fecha);
            if (!$fechaValida || $fechaValida->format('Y-m-d') !== $fecha) {
                throw new InvalidArgumentException('La fecha de ingreso no es válida.');
            }
        }
        $campos['fecha_ingreso'] = $fecha === '' ? null : $fecha;

        $sindicalizado = $this->textoVenta($data, 'sindicalizado', 1);
        if ($sindicalizado === '') $sindicalizado = '0';
        if (!in_array($sindicalizado, ['0', '1'], true)) {
            throw new InvalidArgumentException('El valor de sindicalizado no es válido.');
        }
        $campos['sindicalizado'] = (int)$sindicalizado;

        $horas = $this->textoVenta($data, 'horas_semanales', 6);
        if ($horas !== '' && (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $horas) || (float)$horas > 168)) {
            throw new InvalidArgumentException('Las horas semanales deben estar entre 0 y 168.');
        }
        $campos['horas_semanales'] = $horas === '' ? null : $horas;

        $salario = $this->textoVenta($data, 'salario_mensual', 15);
        if ($salario !== '' && !preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $salario)) {
            throw new InvalidArgumentException('Indica un salario mensual válido.');
        }
        $campos['salario_mensual'] = $salario === '' ? null : $salario;

        $tipoPago = $this->textoVenta($data, 'tipo_pago', 10);
        if ($tipoPago !== '' && !in_array($tipoPago, ['SEMANAL', 'QUINCENAL', 'MENSUAL'], true)) {
            throw new InvalidArgumentException('Selecciona un tipo de pago válido.');
        }
        $campos['tipo_pago'] = $tipoPago === '' ? null : $tipoPago;

        $dias = $data['dias_trabajo'] ?? [];
        if (is_string($dias)) $dias = $dias === '' ? [] : explode(',', $dias);
        if (!is_array($dias)) throw new InvalidArgumentException('Los días de trabajo son inválidos.');

        $seleccion = [];
        foreach ($dias as $dia) {
            if (!is_scalar($dia) || !preg_match('/^[1-7]$/D', trim((string)$dia))) {
                throw new InvalidArgumentException('Selecciona días de trabajo válidos.');
            }
            $seleccion[(int)$dia] = true;
        }

        ksort($seleccion);
        $campos['dias_trabajo'] = $seleccion ? implode(',', array_keys($seleccion)) : null;

        // usuario_id y foto_ruta se conservan; no se aceptan desde POST.
        $columnas = array_keys($campos);
        $parametros = array_values($campos);

        if ($id === 0) {
            $sql = 'INSERT INTO colaboradores (`corp_id`,`' . implode('`,`', $columnas) . '`)
                    VALUES (?,' . implode(',', array_fill(0, count($columnas), '?')) . ')';

            $stmt = $this->ejecutarSqlVenta(
                $sql, 's' . str_repeat('s', count($columnas)),
                array_merge([$corp], $parametros)
            );
            $stmt->close();

            $id = (int)$this->conn->insert_id;
            $mensaje = 'Colaborador registrado correctamente.';
        } else {
            $stmt = $this->ejecutarSqlVenta(
                'SELECT id FROM colaboradores WHERE corp_id=? AND id=? AND eliminado=0 LIMIT 1',
                'si', [$corp, $id]
            );

            $existe = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$existe) throw new OutOfBoundsException('El colaborador no existe o fue eliminado.');

            $asignaciones = array_map(static fn($columna) => '`' . $columna . '`=?', $columnas);
            $sql = 'UPDATE colaboradores SET ' . implode(', ', $asignaciones) . ', fechaEditado=NOW()
                    WHERE corp_id=? AND id=? AND eliminado=0';

            $stmt = $this->ejecutarSqlVenta(
                $sql, str_repeat('s', count($columnas)) . 'si',
                array_merge($parametros, [$corp, $id])
            );
            $stmt->close();

            $mensaje = 'Colaborador actualizado correctamente.';
        }

        $json['status'] = 'ok';
        $json['answer'] = $mensaje;
        $json['results'] = ['id'=>$id, 'corp_id'=>$corp];
        $json['code'] = 200;
    } catch (DomainException $e) {
        $json = ['status'=>'warning', 'answer'=>$e->getMessage(), 'code'=>403];
    } catch (OutOfBoundsException $e) {
        $json = ['status'=>'warning', 'answer'=>$e->getMessage(), 'code'=>404];
    } catch (InvalidArgumentException $e) {
        $json = ['status'=>'warning', 'answer'=>$e->getMessage(), 'code'=>400];
    } catch (Throwable $e) {
       
        $json = ['status'=>'error', 'answer'=>'No fue posible guardar el colaborador.', 'code'=>500];
    }

    return $json;
}



public function eliminarColaborador(array $data = []): array {
    $json = [];

    try {
        if (!$this->conn) throw new RuntimeException('No hay conexión con MySQL.');
        $this->exigirAdminClientes();
        $corp = $this->corpClientes();
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);

        if ($id === false || $id === null) {
            throw new InvalidArgumentException('Identificador inválido.');
        }

        $stmt = $this->ejecutarSqlVenta(
            'SELECT usuario_id FROM colaboradores WHERE corp_id=? AND id=? AND eliminado=0 LIMIT 1',
            'si', [$corp, $id]
        );

        $colaborador = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$colaborador) {
            throw new OutOfBoundsException('El colaborador ya no está disponible.');
        }

        if ($colaborador['usuario_id'] !== null) {
            throw new DomainException('Desactiva primero la cuenta de acceso vinculada al colaborador.');
        }

        $stmt = $this->ejecutarSqlVenta(
            'UPDATE colaboradores SET eliminado=1, fechaEliminado=NOW(), fechaEditado=NOW()
             WHERE corp_id=? AND id=? AND eliminado=0',
            'si', [$corp, $id]
        );

        $afectados = $stmt->affected_rows;
        $stmt->close();

        if ($afectados !== 1) {
            throw new OutOfBoundsException('El colaborador ya no está disponible.');
        }

        $json['status'] = 'ok';
        $json['answer'] = 'Colaborador eliminado correctamente.';
        $json['results'] = ['id'=>$id];
        $json['code'] = 200;
    } catch (DomainException $e) {
        $json = ['status'=>'warning', 'answer'=>$e->getMessage(), 'code'=>403];
    } catch (OutOfBoundsException $e) {
        $json = ['status'=>'warning', 'answer'=>$e->getMessage(), 'code'=>404];
    } catch (InvalidArgumentException $e) {
        $json = ['status'=>'warning', 'answer'=>$e->getMessage(), 'code'=>400];
    } catch (Throwable $e) {
       
        $json = ['status'=>'error', 'answer'=>'No fue posible eliminar el colaborador.', 'code'=>500];
    }

    return $json;
}


//auxiliare


private function valeId($data, string $campo, bool $obligatorio = true): ?int {
    $valor = $data[$campo] ?? null;

    if (($valor === null || $valor === '') && !$obligatorio) {
        return null;
    }

    $id = filter_var(
        $valor,
        FILTER_VALIDATE_INT,
        ['options'=>['min_range'=>1]]
    );

    if ($id === false || $id === null) {
        throw new InvalidArgumentException(
            'Identificador inválido: ' . $campo . '.'
        );
    }

    return $id;
}

private function valeCantidad4($valor, bool $permitirCero = false): int {
    if (!is_string($valor) && !is_int($valor)) {
        throw new InvalidArgumentException('Cantidad inválida.');
    }

    $texto = trim((string)$valor);

    if (!preg_match('/^\d{1,10}(?:\.\d{1,4})?$/D', $texto)) {
        throw new InvalidArgumentException(
            'La cantidad admite hasta cuatro decimales.'
        );
    }

    $partes = explode('.', $texto, 2);

    $numero = (int)$partes[0] * 10000 +
        (int)str_pad($partes[1] ?? '', 4, '0');

    if ($numero <= 0 && !$permitirCero) {
        throw new InvalidArgumentException(
            'La cantidad debe ser mayor que cero.'
        );
    }

    return $numero;
}

private function valeBloquear(string $corp): string {
    $nombre = 'csm_vales_' . substr(
        hash('sha256', $corp),
        0,
        40
    );

    $stmt = $this->ejecutarSqlVenta(
        'SELECT GET_LOCK(?, 8) AS obtenido',
        's',
        [$nombre]
    );

    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ((int)($fila['obtenido'] ?? 0) !== 1) {
        throw new RuntimeException(
            'Otra operación está procesando vales. Intenta nuevamente.'
        );
    }

    return $nombre;
}

private function valeLiberar(?string $nombre): void {
    if ($nombre === null) return;

    try {
        $stmt = $this->ejecutarSqlVenta(
            'SELECT RELEASE_LOCK(?)',
            's',
            [$nombre]
        );

        $stmt->close();
    } catch (Throwable $e) {
        
    }
}

public function getPreparacionValesMaterial(array $data = []): array {
    $json = [];
    $etapa = 'inicio';

    try {
        if (!$this->conn) {
            throw new RuntimeException('Sin conexión con MySQL.');
        }

        $this->exigirAdminClientes();

        $corp = $this->corpClientes();
        $ventaId = $this->valeId($data, 'venta_id');

        $etapa = 'consultar_venta';

        $stmt = $this->ejecutarSqlVenta(
            "SELECT id, note_folio, sale_kind, cliente_id,
       client_name, created_at, client_address,
       destino_id, destino_nombre
             FROM sales
             WHERE corp_id=?
               AND id=?
               AND sale_kind='NOTA'
               AND cancelado=0 AND eliminado=0
             LIMIT 1",
            'si',
            [$corp, $ventaId]
        );

        $venta = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$venta) {
            throw new OutOfBoundsException(
                'La nota no existe en este corporativo.'
            );
        }

        $stmt = $this->ejecutarSqlVenta(
            "SELECT
                si.id AS venta_item_id,
                si.product_id AS producto_id,
                COALESCE(
                    NULLIF(si.manual_name, ''),
                    p.name,
                    'Artículo'
                ) AS descripcion_producto,
                COALESCE(
                    NULLIF(si.manual_code, ''),
                    p.code
                ) AS codigo_producto,
                COALESCE(
                    NULLIF(si.unit_code, ''),
                    p.unit
                ) AS unidad,
                si.quantity AS cantidad_vendida,
                COALESCE(v.cantidad_asignada, 0) AS cantidad_asignada,
                GREATEST(
                    si.quantity - COALESCE(v.cantidad_asignada, 0),
                    0
                ) AS cantidad_disponible
             FROM sale_items si
             LEFT JOIN products p
                ON p.id=si.product_id
                AND p.corp_id=?
             LEFT JOIN (
                SELECT venta_item_id,
                       SUM(cantidad) AS cantidad_asignada
                FROM vales_material
                WHERE corp_id=?
                  AND venta_id=?
                  AND tipo='CARGA'
                  AND estado<>'ANULADO'
                  AND eliminado=0
                GROUP BY venta_item_id
             ) v ON v.venta_item_id=si.id
            WHERE si.sale_id=?
               AND si.corp_id=?
               AND si.es_flete=0
             ORDER BY si.id",
            'ssiis',
            [$corp, $corp, $ventaId, $ventaId, $corp]
        );

        $articulos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $stmt = $this->ejecutarSqlVenta(
            "SELECT
                v.id, v.tipo, v.origen, v.venta_id,
                v.venta_item_id, v.producto_id,
                v.cliente_id, v.colaborador_id,
                v.vehiculo_id, v.carga_id,
                v.codigo_embarque, v.descripcion_producto,
                v.codigo_producto, v.cantidad, v.unidad,
                v.indicaciones, v.estado, v.fechaAlta,
                v.fechaRealizado,
                CONCAT_WS(' ', co.nombre, co.apellidos) AS colaborador,
                CONCAT_WS(' ', cl.nombre, cl.apellido) AS destinatario,
                cl.domicilio, cl.colonia, cl.municipio,
                cl.estado AS estado_cliente,
                cl.cp AS codigo_postal_cliente,
                ve.nombre AS vehiculo
             FROM vales_material v
             LEFT JOIN colaboradores co
                ON co.corp_id=v.corp_id
                AND co.id=v.colaborador_id
             LEFT JOIN clientes cl
                ON cl.corp_id=v.corp_id
                AND cl.id=v.cliente_id
             LEFT JOIN vales_material carga
                ON carga.corp_id=v.corp_id
                AND carga.id=v.carga_id
                LEFT JOIN vehiculos_costeo ve
                ON ve.corp_id=v.corp_id
                AND ve.id=COALESCE(
                    v.vehiculo_id,
                    carga.vehiculo_id
                )
             WHERE v.corp_id=?
               AND v.venta_id=?
               AND v.eliminado=0
             ORDER BY v.id DESC",
            'si',
            [$corp, $ventaId]
        );

        $vales = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($vales as &$vale) {
            $prefijo = $vale['tipo'] === 'CARGA'
                ? 'VC-' : 'VD-';

            $vale['folio'] = $prefijo .
                str_pad((string)$vale['id'], 6, '0', STR_PAD_LEFT);
        }

        unset($vale);

        $stmt = $this->ejecutarSqlVenta(
            "SELECT id, nombre, apellidos
             FROM colaboradores
             WHERE corp_id=?
               AND eliminado=0
             ORDER BY nombre, apellidos, id",
            's',
            [$corp]
        );

        $colaboradores = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $stmt = $this->ejecutarSqlVenta(
            "SELECT id, nombre, tipo, unidad_capacidad, capacidad
             FROM vehiculos_costeo
             WHERE activo=1
               AND eliminado=0
             ORDER BY nombre"
        );

        $vehiculos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $json = [
            'status'=>'ok',
            'code'=>200,
            'answer'=>'Información de la nota y vales consultada.',
            'results'=>[
                'venta'=>$venta,
                'articulos'=>$articulos,
                'vales'=>$vales,
                'colaboradores'=>$colaboradores,
                'vehiculos'=>$vehiculos
            ]
        ];

    } catch (DomainException $e) {
        $json = [
            'status'=>'warning',
            'code'=>403,
            'answer'=>$e->getMessage()
        ];
    } catch (OutOfBoundsException $e) {
        $json = [
            'status'=>'warning',
            'code'=>404,
            'answer'=>$e->getMessage()
        ];
    } catch (InvalidArgumentException $e) {
        $json = [
            'status'=>'warning',
            'code'=>400,
            'answer'=>$e->getMessage()
        ];
    } catch (Throwable $e) {
        $json = [
            'status'=>'error',
            'code'=>500,
            'answer'=>'No fue posible consultar los vales.',
            'error' => $e->getMessage()
        ];
    }

    return $json;
}



public function guardarValeMaterial(array $data = []): array {
    $json = [];
    $bloqueo = null;

    try {
        if (!$this->conn) {
            throw new RuntimeException('Sin conexión con MySQL.');
        }

        $this->exigirAdminClientes();

        $corp = $this->corpClientes();

        $id = filter_var(
            $data['id'] ?? 0,
            FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>0]]
        );

        if ($id === false) {
            throw new InvalidArgumentException('ID de vale inválido.');
        }

        $ventaId = $this->valeId($data, 'venta_id');
        $itemId = $this->valeId($data, 'venta_item_id');
        $colaboradorId = $this->valeId($data, 'colaborador_id');
        $clienteId = $this->valeId($data, 'cliente_id', false);
        $vehiculoId = $this->valeId($data, 'vehiculo_id', false);
        $cargaId = $this->valeId($data, 'carga_id', false);

        $tipo = strtoupper(
            $this->textoVenta($data, 'tipo', 8)
        );

        $cantidad = $this->valeCantidad4(
            $data['cantidad'] ?? ''
        );

        $cantidadSql = number_format(
            $cantidad / 10000, 4, '.', ''
        );

        $indicaciones = $this->textoVenta(
            $data, 'indicaciones', 500
        );

        $embarque = $this->textoVenta(
            $data, 'codigo_embarque', 40
        );

        $solicitud = $id === 0
            ? strtolower($this->textoVenta($data, 'solicitud_id', 32))
            : null;

        if (!in_array($tipo, ['CARGA', 'DESCARGA'], true)) {
            throw new InvalidArgumentException(
                'Selecciona CARGA o DESCARGA.'
            );
        }

        if ($tipo === 'CARGA' && $cargaId !== null) {
            throw new InvalidArgumentException(
                'Una carga no debe tener carga_id.'
            );
        }

        if ($tipo === 'DESCARGA' &&
            ($cargaId === null || $vehiculoId !== null)) {
            throw new InvalidArgumentException(
                'La descarga necesita una carga de origen y no debe indicar vehículo propio.'
            );
        }

        if ($id === 0 &&
            !preg_match('/^[a-f0-9]{32}$/D', $solicitud)) {
            throw new InvalidArgumentException(
                'Identificador de solicitud inválido.'
            );
        }

        $bloqueo = $this->valeBloquear($corp);

        // Obtener el artículo desde la venta real.
        $stmt = $this->ejecutarSqlVenta(
            "SELECT
                si.id,
                si.product_id,
                si.quantity,
                COALESCE(
                    NULLIF(si.manual_name, ''),
                    p.name
                ) AS descripcion_producto,
                COALESCE(
                    NULLIF(si.manual_code, ''),
                    p.code
                ) AS codigo_producto,
                COALESCE(
                    NULLIF(si.unit_code, ''),
                    p.unit
                ) AS unidad,
                s.cliente_id
             FROM sale_items si
             INNER JOIN sales s
                ON s.id=si.sale_id
                AND s.corp_id=si.corp_id
             LEFT JOIN products p
                ON p.id=si.product_id
                AND p.corp_id=s.corp_id
             WHERE s.corp_id=?
               AND s.id=?
               AND si.id=?
               AND si.es_flete=0
               AND s.sale_kind='NOTA'
               AND s.cancelado=0 AND s.eliminado=0
             LIMIT 1",
            'sii',
            [$corp, $ventaId, $itemId]
        );

        $articulo = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$articulo) {
            throw new OutOfBoundsException(
                'El artículo no pertenece a esa nota.'
            );
        }

        if (!$articulo['cliente_id']) {
            throw new InvalidArgumentException(
                'La nota no tiene cliente registrado.'
            );
        }

        if (!trim((string)$articulo['descripcion_producto']) ||
            !trim((string)$articulo['unidad'])) {
            throw new InvalidArgumentException(
                'El artículo necesita nombre y unidad.'
            );
        }

        // Comprobar que el colaborador pertenezca al corporativo.
        $stmt = $this->ejecutarSqlVenta(
            "SELECT id
             FROM colaboradores
             WHERE corp_id=?
               AND id=?
               AND eliminado=0
             LIMIT 1",
            'si',
            [$corp, $colaboradorId]
        );

        $colaborador = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$colaborador) {
            throw new InvalidArgumentException(
                'El colaborador seleccionado no está disponible.'
            );
        }

        // El cliente predeterminado es el de la nota.
        if ($clienteId === null) {
            $clienteId = (int)$articulo['cliente_id'];
        }

        $stmt = $this->ejecutarSqlVenta(
            "SELECT id
             FROM clientes
             WHERE corp_id=?
               AND id=?
               AND tipo=1
               AND eliminado=0
             LIMIT 1",
            'si',
            [$corp, $clienteId]
        );

        $cliente = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$cliente) {
            throw new InvalidArgumentException(
                'El cliente o destinatario no está disponible.'
            );
        }

        // El vehículo solo se asigna directamente a una carga.
        if ($tipo === 'CARGA' && $vehiculoId !== null) {
            $stmt = $this->ejecutarSqlVenta(
                "SELECT id
                 FROM vehiculos_costeo
                 WHERE corp_id=?
                   AND id=?
                   AND activo=1
                   AND eliminado=0
                 LIMIT 1",
                'si',
                [$corp, $vehiculoId]
            );

            $vehiculo = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$vehiculo) {
                throw new InvalidArgumentException(
                    'El vehículo seleccionado no está disponible.'
                );
            }
        }

        // Una descarga hereda el embarque y vehículo de la carga.
        if ($tipo === 'DESCARGA') {
            $stmt = $this->ejecutarSqlVenta(
                "SELECT id, cantidad, codigo_embarque, estado
                 FROM vales_material
                 WHERE corp_id=?
                   AND id=?
                   AND venta_id=?
                   AND venta_item_id=?
                   AND tipo='CARGA'
                   AND estado<>'ANULADO'
                   AND eliminado=0
                 LIMIT 1",
                'siii',
                [$corp, $cargaId, $ventaId, $itemId]
            );

            $carga = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$carga) {
                throw new InvalidArgumentException(
                    'La carga de origen no es válida.'
                );
            }

            $embarque = (string)($carga['codigo_embarque'] ?? '');
            $vehiculoId = null;
        }

        // Al editar, mantener la identidad original del vale.
        if ($id > 0) {
            $stmt = $this->ejecutarSqlVenta(
                "SELECT tipo, venta_id, venta_item_id,
                        carga_id, estado, vehiculo_id,
                        codigo_embarque
                 FROM vales_material
                 WHERE corp_id=?
                   AND id=?
                   AND eliminado=0
                 LIMIT 1",
                'si',
                [$corp, $id]
            );

            $actual = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$actual) {
                throw new OutOfBoundsException(
                    'Vale no encontrado.'
                );
            }

            if ($actual['estado'] !== 'PENDIENTE') {
                throw new InvalidArgumentException(
                    'Solo puedes editar vales pendientes.'
                );
            }

            if ($actual['tipo'] !== $tipo ||
                (int)$actual['venta_id'] !== $ventaId ||
                (int)$actual['venta_item_id'] !== $itemId ||
                (int)($actual['carga_id'] ?? 0) !== (int)($cargaId ?? 0)) {
                throw new InvalidArgumentException(
                    'No puedes cambiar el tipo, venta, artículo o carga. Anula y crea otro vale.'
                );
            }
        }

        // Evitar crear dos veces la misma solicitud.
        if ($id === 0) {
            $stmt = $this->ejecutarSqlVenta(
                "SELECT id, venta_id, venta_item_id, tipo,
                        cantidad, colaborador_id, cliente_id,
                        vehiculo_id, carga_id, codigo_embarque,
                        indicaciones, estado
                 FROM vales_material
                 WHERE corp_id=?
                   AND solicitud_id=?
                 LIMIT 1",
                'ss',
                [$corp, $solicitud]
            );

            $anterior = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($anterior) {
                if ((int)$anterior['venta_id'] !== $ventaId ||
                    (int)$anterior['venta_item_id'] !== $itemId ||
                    $anterior['tipo'] !== $tipo ||
                    (int)$anterior['colaborador_id'] !== $colaboradorId ||
                    (int)$anterior['cliente_id'] !== $clienteId ||
                    (int)($anterior['vehiculo_id'] ?? 0) !== (int)($vehiculoId ?? 0) ||
                    (int)($anterior['carga_id'] ?? 0) !== (int)($cargaId ?? 0) ||
                    (string)($anterior['codigo_embarque'] ?? '') !== $embarque ||
                    (string)($anterior['indicaciones'] ?? '') !== $indicaciones ||
                    $this->valeCantidad4((string)$anterior['cantidad']) !== $cantidad) {
                    throw new InvalidArgumentException(
                        'La solicitud ya se utilizó con datos diferentes.'
                    );
                }

                $json = [
                    'status'=>'ok',
                    'code'=>200,
                    'answer'=>'Esta solicitud ya estaba registrada.',
                    'results'=>[
                        'id'=>(int)$anterior['id'],
                        'estado'=>$anterior['estado'],
                        'duplicada'=>true
                    ]
                ];

                return $json;
            }
        }

        if ($tipo === 'CARGA') {
            // Sumar todas las cargas vigentes del mismo artículo.
            $stmt = $this->ejecutarSqlVenta(
                "SELECT COALESCE(SUM(cantidad), 0) AS suma
                 FROM vales_material
                 WHERE corp_id=?
                   AND venta_id=?
                   AND venta_item_id=?
                   AND tipo='CARGA'
                   AND estado<>'ANULADO'
                   AND eliminado=0
                   AND id<>?",
                'siii',
                [$corp, $ventaId, $itemId, $id]
            );

            $sumaTexto = (string)$stmt->get_result()
                ->fetch_assoc()['suma'];

            $stmt->close();

            $totalCargas = $this->valeCantidad4(
                $sumaTexto, true
            );

            $vendido = $this->valeCantidad4(
                (string)$articulo['quantity']
            );

            if ($totalCargas + $cantidad > $vendido) {
                throw new InvalidArgumentException(
                    'La suma de cargas supera la cantidad vendida.'
                );
            }

            if ($id > 0) {
                $stmt = $this->ejecutarSqlVenta(
                    "SELECT COALESCE(SUM(cantidad), 0) AS suma
                     FROM vales_material
                     WHERE corp_id=?
                       AND carga_id=?
                       AND tipo='DESCARGA'
                       AND estado<>'ANULADO'
                       AND eliminado=0",
                    'si',
                    [$corp, $id]
                );

                $descargado = (string)$stmt->get_result()
                    ->fetch_assoc()['suma'];

                $stmt->close();

                $totalDescargas = $this->valeCantidad4(
                    $descargado, true
                );

                if ($cantidad < $totalDescargas) {
                    throw new InvalidArgumentException(
                        'La carga no puede ser menor que sus descargas asignadas.'
                    );
                }

                if ($totalDescargas > 0 &&
                    ((int)($actual['vehiculo_id'] ?? 0) !== (int)($vehiculoId ?? 0) ||
                     (string)($actual['codigo_embarque'] ?? '') !== $embarque)) {
                    throw new InvalidArgumentException(
                        'Con descargas asignadas no puedes cambiar el vehículo ni el embarque.'
                    );
                }
            }

            // Todas las cargas de un embarque usan el mismo vehículo.
            if ($embarque !== '') {
                $stmt = $this->ejecutarSqlVenta(
                    "SELECT id
                     FROM vales_material
                     WHERE corp_id=?
                       AND venta_id=?
                       AND tipo='CARGA'
                       AND codigo_embarque=?
                       AND estado<>'ANULADO'
                       AND eliminado=0
                       AND id<>?
                       AND NOT (vehiculo_id <=> ?)
                     LIMIT 1",
                    'sisii',
                    [$corp, $ventaId, $embarque, $id, $vehiculoId]
                );

                $otroVehiculo = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($otroVehiculo) {
                    throw new InvalidArgumentException(
                        'Todas las cargas del embarque deben utilizar el mismo vehículo.'
                    );
                }
            }

        } else {
            // La suma de descargas no puede superar su carga de origen.
            $stmt = $this->ejecutarSqlVenta(
                "SELECT COALESCE(SUM(cantidad), 0) AS suma
                 FROM vales_material
                 WHERE corp_id=?
                   AND carga_id=?
                   AND tipo='DESCARGA'
                   AND estado<>'ANULADO'
                   AND eliminado=0
                   AND id<>?",
                'sii',
                [$corp, $cargaId, $id]
            );

            $suma = (string)$stmt->get_result()
                ->fetch_assoc()['suma'];

            $stmt->close();

            if ($this->valeCantidad4($suma, true) + $cantidad >
                $this->valeCantidad4((string)$carga['cantidad'])) {
                throw new InvalidArgumentException(
                    'La suma de descargas supera la cantidad de la carga.'
                );
            }
        }

        if ($id === 0) {
            $campos = [
                'corp_id'=>$corp,
                'solicitud_id'=>$solicitud,
                'tipo'=>$tipo,
                'origen'=>'VENTA',
                'venta_id'=>$ventaId,
                'venta_item_id'=>$itemId,
                'producto_id'=>$articulo['product_id'],
                'cliente_id'=>$clienteId,
                'colaborador_id'=>$colaboradorId,
                'vehiculo_id'=>$vehiculoId,
                'carga_id'=>$cargaId,
                'codigo_embarque'=>$embarque === '' ? null : $embarque,
                'descripcion_producto'=>$articulo['descripcion_producto'],
                'codigo_producto'=>$articulo['codigo_producto'],
                'cantidad'=>$cantidadSql,
                'unidad'=>$articulo['unidad'],
                'indicaciones'=>$indicaciones === '' ? null : $indicaciones,
                'registrado_por'=>$this->usuarioOperador
            ];

            $columnas = array_keys($campos);

            $sql = 'INSERT INTO vales_material (`' .
                implode('`,`', $columnas) . '`) VALUES (' .
                implode(',', array_fill(0, count($columnas), '?')) .
                ')';

            $stmt = $this->ejecutarSqlVenta(
                $sql,
                str_repeat('s', count($columnas)),
                array_values($campos)
            );

            $id = (int)$this->conn->insert_id;
            $stmt->close();

        } else {
            $stmt = $this->ejecutarSqlVenta(
                "UPDATE vales_material
                 SET cliente_id=?,
                     colaborador_id=?,
                     vehiculo_id=?,
                     codigo_embarque=?,
                     cantidad=?,
                     indicaciones=?,
                     fechaEditado=NOW()
                 WHERE corp_id=?
                   AND id=?
                   AND estado='PENDIENTE'
                   AND eliminado=0",
                'sssssssi',
                [
                    $clienteId,
                    $colaboradorId,
                    $vehiculoId,
                    $embarque === '' ? null : $embarque,
                    $cantidadSql,
                    $indicaciones === '' ? null : $indicaciones,
                    $corp,
                    $id
                ]
            );

            $stmt->close();
        }

        $json = [
            'status'=>'ok',
            'code'=>200,
            'answer'=>'Vale guardado correctamente.',
            'results'=>[
                'id'=>$id,
                'duplicada'=>false
            ]
        ];

    } catch (DomainException $e) {
        $json = [
            'status'=>'warning',
            'code'=>403,
            'answer'=>$e->getMessage()
        ];
    } catch (OutOfBoundsException $e) {
        $json = [
            'status'=>'warning',
            'code'=>404,
            'answer'=>$e->getMessage()
        ];
    } catch (InvalidArgumentException $e) {
        $json = [
            'status'=>'warning',
            'code'=>400,
            'answer'=>$e->getMessage()
        ];
    } catch (Throwable $e) {
        $json = [
            'status'=>'error',
            'code'=>500,
            'answer'=>'No fue posible guardar el vale.',
            'error' => $e->getMessage()
        ];
    } finally {
        $this->valeLiberar($bloqueo);
    }

    return $json;
}

public function confirmarValeMaterial(array $data = []): array {
    $json = [];
    $bloqueo = null;

    try {
        if (!$this->conn) {
            throw new RuntimeException('Sin conexión con MySQL.');
        }

        $this->exigirAdminClientes();

        $corp = $this->corpClientes();
        $id = $this->valeId($data, 'id');

        $bloqueo = $this->valeBloquear($corp);

        $stmt = $this->ejecutarSqlVenta(
            "SELECT id, tipo, venta_id, venta_item_id,
                    carga_id, estado, eliminado
             FROM vales_material
             WHERE corp_id=?
               AND id=?
             LIMIT 1",
            'si',
            [$corp, $id]
        );

        $vale = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$vale ||
            (int)$vale['eliminado'] === 1 ||
            $vale['estado'] === 'ANULADO') {
            throw new OutOfBoundsException(
                'El vale no está disponible.'
            );
        }

        if ($vale['estado'] !== 'REALIZADO') {
            if ($vale['tipo'] === 'DESCARGA') {
                $stmt = $this->ejecutarSqlVenta(
                    "SELECT id
                     FROM vales_material
                     WHERE corp_id=?
                       AND id=?
                       AND tipo='CARGA'
                       AND venta_id=?
                       AND venta_item_id=?
                       AND estado='REALIZADO'
                       AND eliminado=0
                     LIMIT 1",
                    'siii',
                    [
                        $corp,
                        $vale['carga_id'],
                        $vale['venta_id'],
                        $vale['venta_item_id']
                    ]
                );

                $cargaConfirmada = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$cargaConfirmada) {
                    throw new InvalidArgumentException(
                        'Primero debes confirmar la carga del material.'
                    );
                }
            }

            $stmt = $this->ejecutarSqlVenta(
                "UPDATE vales_material
                 SET estado='REALIZADO',
                     realizado_por=?,
                     fechaRealizado=NOW(),
                     fechaEditado=NOW()
                 WHERE corp_id=?
                   AND id=?
                   AND estado='PENDIENTE'
                   AND eliminado=0",
                'isi',
                [$this->usuarioOperador, $corp, $id]
            );

            $afectados = $stmt->affected_rows;
            $stmt->close();

            if ($afectados !== 1) {
                throw new RuntimeException(
                    'No se confirmó la operación.'
                );
            }
        }

        $json = [
            'status'=>'ok',
            'code'=>200,
            'answer'=>$vale['estado'] === 'REALIZADO'
                ? 'El vale ya estaba confirmado.'
                : 'Operación confirmada correctamente.',
            'results'=>[
                'id'=>$id,
                'estado'=>'REALIZADO'
            ]
        ];

    } catch (DomainException $e) {
        $json = [
            'status'=>'warning',
            'code'=>403,
            'answer'=>$e->getMessage()
        ];
    } catch (OutOfBoundsException $e) {
        $json = [
            'status'=>'warning',
            'code'=>404,
            'answer'=>$e->getMessage()
        ];
    } catch (InvalidArgumentException $e) {
        $json = [
            'status'=>'warning',
            'code'=>400,
            'answer'=>$e->getMessage()
        ];
    } catch (Throwable $e) {

        $json = [
            'status'=>'error',
            'code'=>500,
            'answer'=>'No fue posible confirmar el vale.',
            'error' => $e->getMessage()
        ];
    } finally {
        $this->valeLiberar($bloqueo);
    }

    return $json;
}



public function anularValeMaterial(array $data = []): array {
    $json = [];
    $bloqueo = null;

    try {
        if (!$this->conn) {
            throw new RuntimeException('Sin conexión con MySQL.');
        }

        $this->exigirAdminClientes();

        $corp = $this->corpClientes();
        $id = $this->valeId($data, 'id');
        $motivo = $this->textoVenta($data, 'motivo', 300);

        if (strlen($motivo) < 5) {
            throw new InvalidArgumentException(
                'Indica el motivo de la anulación.'
            );
        }

        $bloqueo = $this->valeBloquear($corp);

        $stmt = $this->ejecutarSqlVenta(
            "SELECT tipo, estado, eliminado
             FROM vales_material
             WHERE corp_id=?
               AND id=?
             LIMIT 1",
            'si',
            [$corp, $id]
        );

        $vale = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$vale || (int)$vale['eliminado'] === 1) {
            throw new OutOfBoundsException(
                'El vale no está disponible.'
            );
        }

        if ($vale['estado'] !== 'PENDIENTE') {
            throw new InvalidArgumentException(
                'Solo es posible anular vales pendientes.'
            );
        }

        if ($vale['tipo'] === 'CARGA') {
            $stmt = $this->ejecutarSqlVenta(
                "SELECT id
                 FROM vales_material
                 WHERE corp_id=?
                   AND carga_id=?
                   AND tipo='DESCARGA'
                   AND estado<>'ANULADO'
                   AND eliminado=0
                 LIMIT 1",
                'si',
                [$corp, $id]
            );

            $descarga = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($descarga) {
                throw new InvalidArgumentException(
                    'Anula primero las descargas relacionadas con esta carga.'
                );
            }
        }

        $stmt = $this->ejecutarSqlVenta(
            "UPDATE vales_material
             SET estado='ANULADO',
                 anulado_por=?,
                 fechaAnulado=NOW(),
                 motivo_anulacion=?,
                 fechaEditado=NOW()
             WHERE corp_id=?
               AND id=?
               AND estado='PENDIENTE'
               AND eliminado=0",
            'issi',
            [
                $this->usuarioOperador,
                $motivo,
                $corp,
                $id
            ]
        );

        $afectados = $stmt->affected_rows;
        $stmt->close();

        if ($afectados !== 1) {
            throw new RuntimeException(
                'No se pudo anular el vale.'
            );
        }

        $json = [
            'status'=>'ok',
            'code'=>200,
            'answer'=>'Vale anulado; se conserva en el historial.',
            'results'=>[
                'id'=>$id,
                'estado'=>'ANULADO'
            ]
        ];

    } catch (DomainException $e) {
        $json = [
            'status'=>'warning',
            'code'=>403,
            'answer'=>$e->getMessage()
        ];
    } catch (OutOfBoundsException $e) {
        $json = [
            'status'=>'warning',
            'code'=>404,
            'answer'=>$e->getMessage()
        ];
    } catch (InvalidArgumentException $e) {
        $json = [
            'status'=>'warning',
            'code'=>400,
            'answer'=>$e->getMessage()
        ];
    } catch (Throwable $e) {
        $json = [
            'status'=>'error',
            'code'=>500,
            'answer'=>'No fue posible anular el vale.',
            'error' => $e->getMessage()
        ];
    } finally {
        $this->valeLiberar($bloqueo);
    }

    return $json;
}


private function datoEnteroTasa(
    array $data,
    string $campo,
    int $defecto,
    int $minimo,
    int $maximo
): int {
    $valor = $data[$campo] ?? $defecto;

    if (
        !is_scalar($valor) ||
        !preg_match('/^\d+$/D', trim((string)$valor))
    ) {
        throw new InvalidArgumentException(
            'Valor inválido: ' . $campo . '.'
        );
    }

    $numero = filter_var(
        trim((string)$valor),
        FILTER_VALIDATE_INT
    );

    if (
        $numero === false ||
        $numero < $minimo ||
        $numero > $maximo
    ) {
        throw new InvalidArgumentException(
            'El campo ' . $campo . ' está fuera de rango.'
        );
    }

    return (int)$numero;
}


private function datoDecimalTasa(
    array $data,
    string $campo,
    string $defecto,
    int $escala,
    float $maximo
): string {
    $valor = $data[$campo] ?? $defecto;

    if (!is_scalar($valor)) {
        throw new InvalidArgumentException(
            'Valor inválido: ' . $campo . '.'
        );
    }

    $texto = trim((string)$valor);

    if (
        !preg_match(
            '/^\d{1,11}(?:\.\d{1,' . $escala . '})?$/D',
            $texto
        ) ||
        (float)$texto > $maximo
    ) {
        throw new InvalidArgumentException(
            'Importe o porcentaje inválido: ' . $campo . '.'
        );
    }

    return number_format(
        (float)$texto,
        $escala,
        '.',
        ''
    );
}


private function datoEnumTasa(
    array $data,
    string $campo,
    ?string $defecto,
    array $permitidos
): ?string {
    $valor = $data[$campo] ?? $defecto;

    if ($valor === null || $valor === '') {
        return $defecto;
    }

    if (!is_string($valor)) {
        throw new InvalidArgumentException(
            'Valor inválido: ' . $campo . '.'
        );
    }

    $valor = strtoupper(trim($valor));

    if (!in_array($valor, $permitidos, true)) {
        throw new InvalidArgumentException(
            'Opción inválida: ' . $campo . '.'
        );
    }

    return $valor;
}


private function datoFechaTasa(
    array $data,
    string $campo
): ?string {
    $valor = $data[$campo] ?? '';

    if ($valor === null || $valor === '') {
        return null;
    }

    if (!is_string($valor)) {
        throw new InvalidArgumentException(
            'Fecha inválida: ' . $campo . '.'
        );
    }

    $fecha = DateTime::createFromFormat(
        '!Y-m-d',
        trim($valor)
    );

    if (
        !$fecha ||
        $fecha->format('Y-m-d') !== trim($valor)
    ) {
        throw new InvalidArgumentException(
            'Fecha inválida: ' . $campo . '.'
        );
    }

    return trim($valor);
}


private function normalizarTasaFinanciamiento(
    array $data,
    string $corp
): array {
    $v = [];

    $decimales = [
        'monto_limite_inferior' => ['0', 2, 99999999.99],
        'monto_limite_superior' => ['0', 2, 99999999.99],
        'tasa_interes' => ['0', 4, 1000],
        'tasa_interes_moratorio' => ['0', 4, 1000],
        'comision_apertura' => ['0', 4, 99999999.99],
        'porcentaje_capital_inicial' => ['0', 4, 100],
        'porcentaje_capital_final' => ['0', 4, 100],
        'porcentaje_pago_inicial' => ['0', 4, 100],
        'bono_apertura' => ['0', 4, 99999999.99],
        'bono_pago_puntual' => ['0', 4, 99999999.99],
        'bono_pago_normal' => ['0', 4, 99999999.99]
    ];

    foreach ($decimales as $campo => $regla) {
        $v[$campo] = $this->datoDecimalTasa(
            $data,
            $campo,
            $regla[0],
            $regla[1],
            $regla[2]
        );
    }

    if (
        (float)$v['monto_limite_inferior'] <= 0 ||
        (float)$v['monto_limite_superior'] <
        (float)$v['monto_limite_inferior']
    ) {
        throw new InvalidArgumentException(
            'El rango de montos no es válido.'
        );
    }

    $enteros = [
        'numero_pagos' => [1, 1, 1000],
        'numero_dias' => [0, 0, 3650],
        'cuotas_gracia' => [0, 0, 1000],
        'renovacion_numero_pagos' => [0, 0, 1000],
        'ciclos_limite_inferior' => [0, 0, 999999],
        'ciclos_limite_superior' => [99999, 0, 999999],
        'semaforo_amarillo_mora' => [3, 0, 1000],
        'requiere_aval' => [0, 0, 1],
        'requiere_beneficiario' => [0, 0, 1],
        'aplica_todos_grupos' => [1, 0, 1],
        'permite_creditos_activos' => [1, 0, 1],
        'activo' => [1, 0, 1]
    ];

    foreach ($enteros as $campo => $regla) {
        $v[$campo] = $this->datoEnteroTasa(
            $data,
            $campo,
            $regla[0],
            $regla[1],
            $regla[2]
        );
    }

    if (
        $v['cuotas_gracia'] >= $v['numero_pagos'] ||
        $v['renovacion_numero_pagos'] > $v['numero_pagos']
    ) {
        throw new InvalidArgumentException(
            'Revisa el número de pagos, gracia y renovación.'
        );
    }

    if (
        $v['ciclos_limite_superior'] <
        $v['ciclos_limite_inferior']
    ) {
        throw new InvalidArgumentException(
            'El rango de ciclos no es válido.'
        );
    }

    $opciones = [
        'periodicidad_pago' => [
            'MENSUAL',
            [
                'DIARIO', 'SEMANAL', 'CATORCENAL',
                'QUINCENAL', 'MENSUAL', 'PERSONALIZADO'
            ]
        ],
        'base_tasa_interes' => [
            null,
            ['TOTAL', 'ANUAL', 'MENSUAL', 'POR_PAGO']
        ],
        'base_tasa_moratoria' => [
            null,
            ['DIARIA', 'MENSUAL', 'ANUAL', 'POR_PAGO']
        ],
        'tipo_interes_moratorio' => [
            'SIMPLE',
            ['SIMPLE', 'COMPUESTO']
        ],
        'tipo_comision_apertura' => [
            'MONTO',
            ['MONTO', 'PORCENTAJE']
        ],
        'tipo_amortizacion' => [
            'FLAT',
            ['FLAT', 'AMERICANA', 'FRANCESA', 'DECRECIENTE']
        ],
        'tipo_bono_apertura' => [
            'MONTO',
            ['MONTO', 'PORCENTAJE']
        ],
        'tipo_bono_puntual' => [
            'MONTO',
            ['MONTO', 'PORCENTAJE']
        ],
        'tipo_bono_pago_normal' => [
            'MONTO',
            ['MONTO', 'PORCENTAJE']
        ]
    ];

    foreach ($opciones as $campo => $regla) {
        $v[$campo] = $this->datoEnumTasa(
            $data,
            $campo,
            $regla[0],
            $regla[1]
        );
    }

    if (
        $v['periodicidad_pago'] === 'PERSONALIZADO' &&
        $v['numero_dias'] < 1
    ) {
        throw new InvalidArgumentException(
            'Indica los días de la periodicidad personalizada.'
        );
    }

    if (
        $v['periodicidad_pago'] !== 'PERSONALIZADO' &&
        $v['numero_dias'] !== 0
    ) {
        throw new InvalidArgumentException(
            'Los días personalizados solo aplican a ' .
            'periodicidad personalizada.'
        );
    }

    if (
        (float)$v['tasa_interes'] > 0 &&
        $v['base_tasa_interes'] === null
    ) {
        throw new InvalidArgumentException(
            'Selecciona la base del interés ordinario.'
        );
    }

    if (
        (float)$v['tasa_interes_moratorio'] > 0 &&
        $v['base_tasa_moratoria'] === null
    ) {
        throw new InvalidArgumentException(
            'Selecciona la base del interés moratorio.'
        );
    }

    $tiposImportes = [
        'comision_apertura' => 'tipo_comision_apertura',
        'bono_apertura' => 'tipo_bono_apertura',
        'bono_pago_puntual' => 'tipo_bono_puntual',
        'bono_pago_normal' => 'tipo_bono_pago_normal'
    ];

    foreach ($tiposImportes as $importe => $tipo) {
        if (
            $v[$tipo] === 'PORCENTAJE' &&
            (float)$v[$importe] > 100
        ) {
            throw new InvalidArgumentException(
                'El porcentaje de ' . $importe . ' supera el 100%.'
            );
        }
    }

    // Un grupo concreto o todos los grupos.
    $v['grupo_cliente_id'] = null;

    if ($v['aplica_todos_grupos'] === 0) {
        $idGrupo = $this->datoEnteroTasa(
            $data,
            'grupo_cliente_id',
            0,
            1,
            2147483647
        );

        $stmt = $this->ejecutarSqlVenta(
            "SELECT id
             FROM clientes_grupos
             WHERE corp_id = ?
               AND id = ?
               AND eliminado = 0
             LIMIT 1",
            "si",
            [$corp, $idGrupo]
        );

        $grupo = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$grupo) {
            throw new InvalidArgumentException(
                'El grupo de clientes no existe o fue eliminado.'
            );
        }

        $v['grupo_cliente_id'] = $idGrupo;
    }

    $v['vigente_desde'] = $this->datoFechaTasa(
        $data,
        'vigente_desde'
    );

    $v['vigente_hasta'] = $this->datoFechaTasa(
        $data,
        'vigente_hasta'
    );

    if (
        $v['vigente_desde'] !== null &&
        $v['vigente_hasta'] !== null &&
        $v['vigente_desde'] > $v['vigente_hasta']
    ) {
        throw new InvalidArgumentException(
            'La fecha de vigencia inicial supera la final.'
        );
    }

    $v['titulo_contrato'] = $this->textoVenta(
        $data,
        'titulo_contrato',
        255
    );

    if ($v['titulo_contrato'] === '') {
        $v['titulo_contrato'] = null;
    }

    $contrato = $data['contrato_perfil'] ?? '';

    if (
        !is_string($contrato) ||
        strlen($contrato) > 100000 ||
        strpos($contrato, "\0") !== false
    ) {
        throw new InvalidArgumentException(
            'El texto del contrato no es válido o supera 100 KB.'
        );
    }

    $v['contrato_perfil'] = trim($contrato) === ''
        ? null
        : trim($contrato);

    // Nombre automático si no se recibe uno.
    $nombre = $this->textoVenta(
        $data,
        'nombre',
        255
    );

    if ($nombre === '') {
        $periodos = [
            'DIARIO' => 'días',
            'SEMANAL' => 'semanas',
            'CATORCENAL' => 'catorcenas',
            'QUINCENAL' => 'quincenas',
            'MENSUAL' => 'meses'
        ];

        if ($v['periodicidad_pago'] === 'PERSONALIZADO') {
            $plazo = $v['numero_pagos'] === 1
                ? 'a ' . $v['numero_dias'] . ' días'
                : 'en ' . $v['numero_pagos'] .
                  ' pagos cada ' . $v['numero_dias'] . ' días';
        } else {
            $plazo = 'en ' . $v['numero_pagos'] . ' ' .
                $periodos[$v['periodicidad_pago']];
        }

        $interes = (float)$v['tasa_interes'] > 0
            ? 'al ' .
              rtrim(rtrim($v['tasa_interes'], '0'), '.') .
              '% de interés (' . $v['base_tasa_interes'] . ')'
            : 'sin intereses';

        $nombre =
            '$' . number_format(
                (float)$v['monto_limite_inferior'],
                2, '.', ','
            ) .
            ' a $' . number_format(
                (float)$v['monto_limite_superior'],
                2, '.', ','
            ) .
            ' ' . $plazo .
            ' ' . $interes .
            ' | ' .
            ucfirst(strtolower($v['tipo_amortizacion']));

        if (strlen($nombre) > 255) {
            throw new InvalidArgumentException(
                'El nombre generado supera 255 caracteres.'
            );
        }
    }

    $v['nombre'] = $nombre;

    return $v;
}

public function getTasasFinanciamiento(array $data = []): array {
    try {
        if (!$this->conn) {
            throw new RuntimeException('Sin conexión.');
        }

        $this->exigirAdminClientes();
        $corp = $this->corpClientes();

        $id = $this->datoEnteroTasa(
            $data, 'id', 0, 0, PHP_INT_MAX
        );

        // Consulta individual para editar.
        if ($id > 0) {
            $stmt = $this->ejecutarSqlVenta(
                "SELECT *
                 FROM tasas_financiamiento
                 WHERE corp_id = ?
                   AND id = ?
                   AND eliminado = 0
                 LIMIT 1",
                "si",
                [$corp, $id]
            );

            $tasa = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$tasa) {
                throw new OutOfBoundsException(
                    'La tasa no existe o fue eliminada.'
                );
            }

            return [
                'status' => 'ok',
                'code' => 200,
                'answer' => 'Tasa consultada.',
                'results' => [
                    'tasa' => $tasa
                ]
            ];
        }

        $buscar = $this->textoVenta(
            $data, 'buscar', 100
        );

        $filtroActivo = $this->datoEnumTasa(
            $data,
            'filtro_activo',
            'TODOS',
            ['TODOS', 'ACTIVOS', 'INACTIVOS']
        );

        $pagina = $this->datoEnteroTasa(
            $data, 'pagina', 1, 1, 100000
        );

        $limite = 12;

        $where = " WHERE corp_id = ?
                   AND eliminado = 0";

        $tipos = "s";
        $params = [$corp];

        if ($filtroActivo !== 'TODOS') {
            $where .= " AND activo = ?";
            $tipos .= "i";
            $params[] = $filtroActivo === 'ACTIVOS' ? 1 : 0;
        }

        if ($buscar !== '') {
            $patron = '%' . str_replace(
                ['!', '%', '_'],
                ['!!', '!%', '!_'],
                $buscar
            ) . '%';

            $where .= " AND nombre LIKE ? ESCAPE '!'";
            $tipos .= "s";
            $params[] = $patron;
        }

        $stmt = $this->ejecutarSqlVenta(
            "SELECT COUNT(*) AS total
             FROM tasas_financiamiento" . $where,
            $tipos,
            $params
        );

        $total = (int)$stmt->get_result()
            ->fetch_assoc()['total'];

        $stmt->close();

        $paginas = max(
            1,
            (int)ceil($total / $limite)
        );

        $pagina = min($pagina, $paginas);
        $offset = ($pagina - 1) * $limite;

        $stmt = $this->ejecutarSqlVenta(
            "SELECT
                id,
                nombre,
                monto_limite_inferior,
                monto_limite_superior,
                numero_pagos,
                periodicidad_pago,
                numero_dias,
                tasa_interes,
                base_tasa_interes,
                tipo_amortizacion,

                requiere_aval,
                requiere_beneficiario,
                tipo_comision_apertura,
                comision_apertura,
                tipo_bono_apertura,
                bono_apertura,
                tipo_bono_puntual,
                bono_pago_puntual,
                tipo_bono_pago_normal,
                bono_pago_normal,
                semaforo_amarillo_mora,

                grupo_cliente_id,
                aplica_todos_grupos,
                activo,
                vigente_desde,
                vigente_hasta,
                fecha_alta,
                fecha_actualizacion
             FROM tasas_financiamiento" .
             $where .
             " ORDER BY id DESC
               LIMIT ? OFFSET ?",
            $tipos . "ii",
            array_merge(
                $params,
                [$limite, $offset]
            )
        );

        $tasas = $stmt->get_result()
            ->fetch_all(MYSQLI_ASSOC);

        $stmt->close();

        return [
            'status' => 'ok',
            'code' => 200,
            'answer' => 'Tasas consultadas.',
            'results' => [
                'tasas' => $tasas,
                'total' => $total,
                'pagina' => $pagina,
                'paginas' => $paginas
            ]
        ];

    } catch (DomainException $e) {
        return [
            'status' => 'warning',
            'code' => 403,
            'answer' => $e->getMessage()
        ];
    } catch (OutOfBoundsException $e) {
        return [
            'status' => 'warning',
            'code' => 404,
            'answer' => $e->getMessage()
        ];
    } catch (InvalidArgumentException $e) {
        return [
            'status' => 'warning',
            'code' => 400,
            'answer' => $e->getMessage()
        ];
    } catch (Throwable $e) {
        return [
            'status' => 'error',
            'code' => 500,
            'answer' => 'No fue posible consultar las tasas.'
        ];
    }
}

public function getComisiones(array $data = []): array {

    try {

        if (!$this->conn) {
            throw new RuntimeException("Sin conexión con MySQL.");
        }

        $this->exigirAdminClientes();

        $corp = $this->corpClientes();

        $id = $this->enteroProducto(
            $data["id"] ?? 0,
            "id",
            0,
            4294967295
        );

        $campos = "id, nombre, porcentaje, monto_extra, tipo_aplicacion, fecha_alta";

        $where = " WHERE corp_id = ?
                   AND tipo = 1
                   AND eliminado = 0";

        // CONSULTA INDIVIDUAL

        if ($id > 0) {

            $comision = $this->filaCosteo(
                "SELECT " . $campos . "
                 FROM comisiones" . $where . "
                 AND id = ?
                 LIMIT 1",
                [$corp, $id]
            );

            if (!$comision) {

                throw new OutOfBoundsException(
                    "La comisión no existe o fue eliminada."
                );

            }

            $results = [
                "comision" => $comision
            ];

        } else {

            // LISTADO Y BÚSQUEDA

            $buscar = $this->textoProducto(
                $data, "buscar", 120
            );

            $params = [$corp];

            if ($buscar !== null) {

                $where .= " AND nombre LIKE ? ESCAPE '!'";

                $params[] = "%" . str_replace(
                    ["!", "%", "_"],
                    ["!!", "!%", "!_"],
                    $buscar
                ) . "%";

            }

            $results = [
                "comisiones" => $this->filasCosteo(
                    "SELECT " . $campos . "
                     FROM comisiones" . $where . "
                     ORDER BY nombre ASC, id ASC",
                    $params
                )
            ];

        }

        return [
            "status" => "ok",
            "answer" => "Comisiones consultadas correctamente.",
            "results" => $results,
            "code" => 200
        ];

    } catch (DomainException $e) {

        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 403
        ];

    } catch (InvalidArgumentException $e) {

        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 400
        ];

    } catch (OutOfBoundsException $e) {

        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 404
        ];

    } catch (Throwable $e) {

        error_log("Consultar comisiones: " . $e->getMessage());

        return [
            "status" => "error",
            "answer" => "No fue posible consultar las comisiones.",
            "code" => 500
        ];

    }

}

public function guardarComision(array $data = []): array {

    try {

        if (!$this->conn) {
            throw new RuntimeException("Sin conexión con MySQL.");
        }

        $this->exigirAdminClientes();

        $corp = $this->corpClientes();

        // VALIDAR DATOS

        $id = $this->enteroProducto(
            $data["id"] ?? 0,
            "id",
            0,
            4294967295
        );

        $nombre = $this->textoProducto(
            $data,
            "nombre",
            120,
            true
        );

        $nombre = preg_replace('/\s+/u', ' ', $nombre);

        $porcentaje = $this->decimalProducto(
            $data["porcentaje"] ?? null,
            "porcentaje",
            3,
            4
        );

        $tipoAplicacion = $data["tipo_aplicacion"] ?? "";
        
        if (!in_array($tipoAplicacion, ["RECARGO", "GASTO"], true)) {
            throw new InvalidArgumentException("Selecciona un tipo de aplicación válido.");
        }

        $montoExtra = $this->decimalProducto(
            $data["monto_extra"] ?? "",
            "monto_extra",
            8,
            4
        ) ?? "0.0000";

        if ($porcentaje === null || (float)$porcentaje > 100) {

            throw new InvalidArgumentException(
                "El porcentaje debe estar entre 0 y 100."
            );

        }

        // VALIDAR REGISTRO EXISTENTE AL EDITAR

        if ($id > 0) {

            $comision = $this->filaCosteo(
                "SELECT id
                 FROM comisiones
                 WHERE corp_id = ?
                   AND id = ?
                   AND tipo = 1
                   AND eliminado = 0
                 LIMIT 1",
                [$corp, $id]
            );

            if (!$comision) {

                throw new OutOfBoundsException(
                    "La comisión no existe o fue eliminada."
                );

            }

        }

        // VALIDAR NOMBRE DUPLICADO

        $duplicado = $this->filaCosteo(
            "SELECT id
             FROM comisiones
             WHERE corp_id = ?
               AND tipo = 1
               AND nombre = ?
               AND eliminado = 0
               AND id <> ?
             LIMIT 1",
            [$corp, $nombre, $id]
        );

        if ($duplicado) {

            throw new UnexpectedValueException(
                "Ya existe una comisión con ese nombre."
            );

        }

        // EDITAR COMISIÓN

        if ($id > 0) {

           $stmt = $this->ejecutarSqlVenta(
    "UPDATE comisiones
     SET nombre = ?,
         porcentaje = ?,
         monto_extra = ?,
         tipo_aplicacion = ?
     WHERE corp_id = ?
       AND id = ?
       AND tipo = 1
       AND eliminado = 0",
    "sssssi",
    [
        $nombre,
        $porcentaje,
        $montoExtra,
        $tipoAplicacion,
        $corp,
        $id
    ]
);

            $afectadas = $stmt->affected_rows;
            $stmt->close();

            // PERMITIR GUARDAR SIN MODIFICAR LOS VALORES

            if ($afectadas === 0 && !$this->filaCosteo(
                "SELECT id
                 FROM comisiones
                 WHERE corp_id = ?
                   AND id = ?
                   AND tipo = 1
                   AND eliminado = 0
                 LIMIT 1",
                [$corp, $id]
            )) {

                throw new OutOfBoundsException(
                    "La comisión ya no está disponible."
                );

            }

            $mensaje = "Comisión actualizada correctamente.";

        } else {

            // CREAR COMISIÓN

            $stmt = $this->ejecutarSqlVenta(
    "INSERT INTO comisiones (
        corp_id,
        tipo,
        nombre,
        porcentaje,
        monto_extra,
        tipo_aplicacion,
        fecha_alta,
        eliminado
     ) VALUES (?, 1, ?, ?, ?, ?, NOW(), 0)",
    "sssss",
    [
        $corp,
        $nombre,
        $porcentaje,
        $montoExtra,
        $tipoAplicacion
    ]
);

            $id = (int)$this->conn->insert_id;

            $stmt->close();

            $mensaje = "Comisión registrada correctamente.";

        }

        return [
            "status" => "ok",
            "answer" => $mensaje,
            "results" => [
                "id" => $id
            ],
            "code" => 200
        ];

    } catch (DomainException $e) {

        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 403
        ];

    } catch (InvalidArgumentException $e) {

        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 400
        ];

    } catch (OutOfBoundsException $e) {

        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 404
        ];

    } catch (UnexpectedValueException $e) {

        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 409
        ];

    } catch (Throwable $e) {

        error_log("Guardar comisión: " . $e->getMessage());

        return [
            "status" => "error",
            "answer" => "No fue posible guardar la comisión.",
            "code" => 500
        ];

    }

}

public function eliminarComision(array $data = []): array {

    try {

        if (!$this->conn) {
            throw new RuntimeException("Sin conexión con MySQL.");
        }

        $this->exigirAdminClientes();

        $corp = $this->corpClientes();

        $id = $this->enteroProducto(
            $data["id"] ?? 0,
            "id",
            1,
            4294967295
        );

        $stmt = $this->ejecutarSqlVenta(
            "UPDATE comisiones
             SET eliminado = 1
             WHERE corp_id = ?
               AND id = ?
               AND tipo = 1
               AND eliminado = 0",
            "si",
            [$corp, $id]
        );

        $afectadas = $stmt->affected_rows;

        $stmt->close();

        if ($afectadas !== 1) {

            return [
                "status" => "warning",
                "answer" => "La comisión no existe o ya fue eliminada.",
                "code" => 404
            ];

        }

        return [
            "status" => "ok",
            "answer" => "Comisión eliminada correctamente.",
            "results" => [
                "id" => $id,
                "eliminado" => 1
            ],
            "code" => 200
        ];

    } catch (DomainException $e) {

        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 403
        ];

    } catch (InvalidArgumentException $e) {

        return [
            "status" => "warning",
            "answer" => $e->getMessage(),
            "code" => 400
        ];

    } catch (Throwable $e) {

        error_log("Eliminar comisión: " . $e->getMessage());

        return [
            "status" => "error",
            "answer" => "No fue posible eliminar la comisión.",
            "code" => 500
        ];

    }

}

public function guardarTasaFinanciamiento(
    array $data = []
): array {
    $lockAdquirido = false;
    $lockNombre = '';

    try {
        if (!$this->conn) {
            throw new RuntimeException('Sin conexión.');
        }

        $this->exigirAdminClientes();

        $corp = $this->corpClientes();

        $id = $this->datoEnteroTasa(
            $data,
            'id',
            0,
            0,
            PHP_INT_MAX
        );

        $valores = $this->normalizarTasaFinanciamiento(
            $data,
            $corp
        );

        $token = '';

        if ($id === 0) {
            $token = $this->textoVenta(
                $data,
                'solicitud_id',
                32
            );

            if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
                throw new InvalidArgumentException(
                    'Identificador de solicitud inválido.'
                );
            }
        }

        // Evitar creaciones simultáneas desde la aplicación.
        $lockNombre = 'csm_tasa_' . sha1($corp);

        $stmt = $this->ejecutarSqlVenta(
            "SELECT GET_LOCK(?, 5) AS adquirido",
            "s",
            [$lockNombre]
        );

        $adquirido = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (
            !$adquirido ||
            (int)$adquirido['adquirido'] !== 1
        ) {
            throw new RuntimeException(
                'No fue posible bloquear el catálogo de tasas.'
            );
        }

        $lockAdquirido = true;

        if ($id === 0) {
            // Una misma solicitud no crea dos tasas.
            $stmt = $this->ejecutarSqlVenta(
                "SELECT id
                 FROM tasas_financiamiento
                 WHERE corp_id = ?
                   AND request_token = ?
                 LIMIT 1",
                "ss",
                [$corp, $token]
            );

            $anterior = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($anterior) {
                return [
                    'status' => 'warning',
                    'code' => 409,
                    'answer' => 'Esta solicitud ya creó una tasa; no se duplicó.',
                    'results' => [
                        'id' => (int)$anterior['id'],
                        'duplicada' => true
                    ]
                ];
            }
        } else {
            // Comprobar que la tasa existe y sigue disponible.
            $stmt = $this->ejecutarSqlVenta(
                "SELECT fecha_actualizacion
                 FROM tasas_financiamiento
                 WHERE corp_id = ?
                   AND id = ?
                   AND eliminado = 0
                 LIMIT 1",
                "si",
                [$corp, $id]
            );

            $anterior = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$anterior) {
                throw new OutOfBoundsException(
                    'La tasa no existe o fue eliminada.'
                );
            }

            // Evitar guardar un formulario desactualizado.
            $version = $this->textoVenta(
                $data,
                'version',
                19
            );

            if (
                $version === '' ||
                $version !== (string)$anterior['fecha_actualizacion']
            ) {
                return [
                    'status' => 'warning',
                    'code' => 409,
                    'answer' =>
                        'La tasa cambió o el formulario está ' .
                        'desactualizado. Vuelve a consultarla.'
                ];
            }
        }

        // No repetir nombres dentro del mismo corporativo.
        $stmt = $this->ejecutarSqlVenta(
            "SELECT id
             FROM tasas_financiamiento
             WHERE corp_id = ?
               AND nombre = ?
               AND eliminado = 0
               AND id <> ?
             LIMIT 1",
            "ssi",
            [$corp, $valores['nombre'], $id]
        );

        $nombreExiste = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($nombreExiste) {
            return [
                'status' => 'warning',
                'code' => 409,
                'answer' => 'Ya existe una tasa con ese nombre.'
            ];
        }

        $columnas = array_keys($valores);
        $params = array_values($valores);

        if ($id === 0) {
            // Crear una sola fila en MyISAM.
            $cols =
                '`corp_id`,`request_token`,' .
                '`creado_por`,`actualizado_por`,`' .
                implode('`,`', $columnas) . '`';

            $sql = 'INSERT INTO tasas_financiamiento (' .
                $cols . ') VALUES (' .
                implode(
                    ',',
                    array_fill(
                        0,
                        count($columnas) + 4,
                        '?'
                    )
                ) . ')';

            $stmt = $this->ejecutarSqlVenta(
                $sql,
                'ssii' . str_repeat('s', count($columnas)),
                array_merge(
                    [
                        $corp,
                        $token,
                        $this->usuarioOperador,
                        $this->usuarioOperador
                    ],
                    $params
                )
            );

            $stmt->close();

            $id = (int)$this->conn->insert_id;

            $mensaje =
                'Tasa de financiamiento creada correctamente.';

        } else {
            // Editar únicamente columnas autorizadas.
            $asignaciones = [];

            foreach ($columnas as $columna) {
                $asignaciones[] = '`' . $columna . '`=?';
            }

            $sql =
                'UPDATE tasas_financiamiento SET ' .
                implode(',', $asignaciones) .
                ', actualizado_por=?, fecha_actualizacion=NOW()
                 WHERE corp_id=?
                   AND id=?
                   AND eliminado=0
                   AND fecha_actualizacion=?';

            $stmt = $this->ejecutarSqlVenta(
                $sql,
                str_repeat('s', count($columnas)) . 'isis',
                array_merge(
                    $params,
                    [
                        $this->usuarioOperador,
                        $corp,
                        $id,
                        $version
                    ]
                )
            );

            $stmt->close();

            $mensaje =
                'Tasa de financiamiento actualizada correctamente.';
        }

        return [
            'status' => 'ok',
            'code' => 200,
            'answer' => $mensaje,
            'results' => [
                'id' => $id
            ]
        ];

    } catch (DomainException $e) {
        return [
            'status' => 'warning',
            'code' => 403,
            'answer' => $e->getMessage()
        ];
    } catch (OutOfBoundsException $e) {
        return [
            'status' => 'warning',
            'code' => 404,
            'answer' => $e->getMessage()
        ];
    } catch (InvalidArgumentException $e) {
        return [
            'status' => 'warning',
            'code' => 400,
            'answer' => $e->getMessage()
        ];
    } catch (Throwable $e) {
        if ((int)$e->getCode() === 1062) {
            return [
                'status' => 'warning',
                'code' => 409,
                'answer' =>
                    'Identificador o nombre duplicado. ' .
                    'Consulta el catálogo.'
            ];
        }

        return [
            'status' => 'error',
            'code' => 500,
            'answer' => 'No fue posible guardar la tasa.'
        ];

    } finally {
        // Liberar el bloqueo incluso si hubo un error.
        if ($lockAdquirido && $this->conn) {
            try {
                $stmt = $this->ejecutarSqlVenta(
                    "SELECT RELEASE_LOCK(?)",
                    "s",
                    [$lockNombre]
                );

                $stmt->close();

            } catch (Throwable $ignorado) {
            }
        }
    }
}



public function cambiarEstadoTasaFinanciamiento(
    array $data = []
): array {
    try {
        if (!$this->conn) {
            throw new RuntimeException('Sin conexión.');
        }

        $this->exigirAdminClientes();

        $id = $this->datoEnteroTasa(
            $data, 'id', 0, 1, PHP_INT_MAX
        );

        $activo = $this->datoEnteroTasa(
            $data, 'activo', -1, 0, 1
        );

        $stmt = $this->ejecutarSqlVenta(
            "UPDATE tasas_financiamiento
             SET activo = ?,
                 actualizado_por = ?,
                 fecha_actualizacion = NOW()
             WHERE corp_id = ?
               AND id = ?
               AND eliminado = 0
               AND activo <> ?",
            "iisii",
            [
                $activo,
                $this->usuarioOperador,
                $this->corpClientes(),
                $id,
                $activo
            ]
        );

        $afectadas = $stmt->affected_rows;
        $stmt->close();

        if ($afectadas !== 1) {
            return [
                'status' => 'warning',
                'code' => 409,
                'answer' =>
                    'La tasa no existe, fue eliminada ' .
                    'o ya tiene ese estado.'
            ];
        }

        return [
            'status' => 'ok',
            'code' => 200,
            'answer' => $activo
                ? 'Tasa activada.'
                : 'Tasa desactivada.',
            'results' => [
                'id' => $id,
                'activo' => $activo
            ]
        ];

    } catch (DomainException $e) {
        return [
            'status' => 'warning',
            'code' => 403,
            'answer' => $e->getMessage()
        ];

    } catch (InvalidArgumentException $e) {
        return [
            'status' => 'warning',
            'code' => 400,
            'answer' => $e->getMessage()
        ];

    } catch (Throwable $e) {
        return [
            'status' => 'error',
            'code' => 500,
            'answer' =>
                'No fue posible cambiar el estado de la tasa.'
        ];
    }
}



public function eliminarTasaFinanciamiento(
    array $data = []
): array {
    try {
        if (!$this->conn) {
            throw new RuntimeException('Sin conexión.');
        }

        $this->exigirAdminClientes();

        $id = $this->datoEnteroTasa(
            $data, 'id', 0, 1, PHP_INT_MAX
        );

        $stmt = $this->ejecutarSqlVenta(
            "UPDATE tasas_financiamiento
             SET eliminado = 1,
                 activo = 0,
                 eliminado_por = ?,
                 fecha_eliminacion = NOW(),
                 actualizado_por = ?,
                 fecha_actualizacion = NOW()
             WHERE corp_id = ?
               AND id = ?
               AND eliminado = 0",
            "iisi",
            [
                $this->usuarioOperador,
                $this->usuarioOperador,
                $this->corpClientes(),
                $id
            ]
        );

        $afectadas = $stmt->affected_rows;
        $stmt->close();

        if ($afectadas !== 1) {
            return [
                'status' => 'warning',
                'code' => 404,
                'answer' => 'La tasa ya no está disponible.'
            ];
        }

        return [
            'status' => 'ok',
            'code' => 200,
            'answer' => 'Tasa eliminada lógicamente.',
            'results' => [
                'id' => $id,
                'eliminado' => 1
            ]
        ];

    } catch (DomainException $e) {
        return [
            'status' => 'warning',
            'code' => 403,
            'answer' => $e->getMessage()
        ];

    } catch (InvalidArgumentException $e) {
        return [
            'status' => 'warning',
            'code' => 400,
            'answer' => $e->getMessage()
        ];

    } catch (Throwable $e) {
        return [
            'status' => 'error',
            'code' => 500,
            'answer' => 'No fue posible eliminar la tasa.'
        ];
    }
}

//productos:

private function operacionProducto(
    callable $operacion,
    string $mensaje,
    bool $bloquearAlmacen = false,
    bool $requiereAdmin = true,
    string $modulo = "Productos"
): array {

    $json = [];

    $debugAutorizado = false;

    try {

        if (!$this->conn) {
            throw new RuntimeException(
                "No existe conexión con MySQL."
            );
        }

        $corp = $this->corpClientes();

        if ($requiereAdmin) {
            $this->exigirAdminClientes();
            $debugAutorizado = true;
        } else {
            $usuario = $this->filaCosteo(
                "SELECT id FROM users
                 WHERE corp_id = ?
                   AND id = ?
                   AND is_active = 1
                 LIMIT 1",
                [
                    $this->corpOrigenId,
                    $this->usuarioOperador
                ]
            );

            if (!$usuario) {
                throw new DomainException("No tienes acceso a este corporativo.");
            }
        }

        $json["results"] = $bloquearAlmacen
    ? $this->conBloqueoAlmacen(fn() => $operacion($corp))
    : $operacion($corp);
        $json["status"] = "ok";
        $json["answer"] = $mensaje;
        $json["code"] = 200;

    } catch (DomainException $e) {

        $json["status"] = "warning";
        $json["answer"] = $e->getMessage();
        $json["code"] = 403;

    } catch (InvalidArgumentException | JsonException $e) {

        $json["status"] = "warning";

$json["answer"] = $e instanceof JsonException
    ? "Los datos recibidos no son válidos."
    : $e->getMessage();

$json["code"] = (int)$e->getCode() === 409 ? 409 : 400;

    } catch (OutOfBoundsException $e) {

        $json["status"] = "warning";
        $json["answer"] = $e->getMessage();
        $json["code"] = 404;

    } catch (UnexpectedValueException $e) {

        $json["status"] = "warning";
        $json["answer"] = $e->getMessage();
        $json["code"] = 409;

    } catch (Throwable $e) {

       error_log($modulo . ": " . $e->getMessage());

        if ((int)$e->getCode() === 1062) {

            $json["status"] = "warning";
            $json["answer"] =
                "Ya existe un registro con esos datos.";
            $json["code"] = 409;

        } else {

            $json["status"] = "error";
$json["answer"] = "No fue posible completar la operación.";
$json["code"] = 500;

// DIAGNÓSTICO TEMPORAL PARA ADMINISTRADORES

if (
    $debugAutorizado &&
    defined("DEBUG_PRODUCTOS") &&
    DEBUG_PRODUCTOS === true
) {

    $json["answer"] = $e->getMessage();

    $json["diagnostico"] = [
        "error" => $e->getMessage(),
        "tipo" => get_class($e),
        "archivo" => basename($e->getFile()),
        "linea" => $e->getLine(),
        "codigo" => $e->getCode()
    ];

}

        }

    }

    return $json;
}


private function textoProducto(
    array $data,
    string $campo,
    int $maximo,
    bool $obligatorio = false
): ?string {

    $valor = $data[$campo] ?? "";

    if (!is_string($valor) && !is_int($valor)) {
        throw new InvalidArgumentException(
            "Dato inválido: " . $campo
        );
    }

    $valor = trim((string)$valor);

    if (
        strlen($valor) > $maximo ||
        strpos($valor, "\0") !== false ||
        !preg_match('//u', $valor)
    ) {

        throw new InvalidArgumentException(
            "Revisa la longitud o contenido de " . $campo . "."
        );

    }

    if ($obligatorio && $valor === "") {

        throw new InvalidArgumentException(
            "El campo " . $campo . " es obligatorio."
        );

    }

    return $valor === "" ? null : $valor;
}


private function decimalProducto(
    $valor,
    string $campo,
    int $enteros = 8,
    int $decimales = 2
): ?string {

    if ($valor === null || $valor === "") {
        return null;
    }

    if (!is_string($valor) && !is_int($valor)) {

        throw new InvalidArgumentException(
            "Valor numérico inválido: " . $campo
        );

    }

    $valor = trim((string)$valor);

    $patron = '/^\d{1,' . $enteros .
        '}(?:\.\d{1,' . $decimales . '})?$/D';

    if (!preg_match($patron, $valor)) {

        throw new InvalidArgumentException(
            "Revisa el valor de " . $campo .
            ". Utiliza punto decimal y valores no negativos."
        );

    }

    $partes = explode(".", $valor, 2);

    return (string)(int)$partes[0] . "." .
        str_pad(
            $partes[1] ?? "",
            $decimales,
            "0"
        );
}


private function enteroProducto(
    $valor,
    string $campo,
    int $minimo = 0,
    int $maximo = 2147483647
): int {

    if (!is_string($valor) && !is_int($valor)) {

        throw new InvalidArgumentException(
            "Valor inválido: " . $campo
        );

    }

    $numero = filter_var(
        $valor,
        FILTER_VALIDATE_INT,
        [
            "options" => [
                "min_range" => $minimo,
                "max_range" => $maximo
            ]
        ]
    );

    if ($numero === false) {

        throw new InvalidArgumentException(
            "Revisa el valor de " . $campo . "."
        );

    }

    return $numero;
}

private function unidadesProducto(): array {

    return [

        "Conteo y empaque" => [
            "PZA" => "Pieza",
            "UND" => "Unidad",
            "PAR" => "Par",
            "PAQ" => "Paquete",
            "CAJA" => "Caja",
            "LOTE" => "Lote",
            "JGO" => "Juego",
            "SET" => "Set",
            "MILLAR" => "Millar",
            "BULTO" => "Bulto",
            "SACO" => "Saco",
            "ROLLO" => "Rollo",
            "BOBINA" => "Bobina",
            "CUBETA" => "Cubeta",
            "BOTE" => "Bote",
            "VAR" => "Variedad"
        ],

        "Peso" => [
            "MG" => "Miligramo",
            "G" => "Gramo",
            "KG" => "Kilogramo",
            "TON" => "Tonelada"
        ],

        "Longitud" => [
            "MM" => "Milímetro",
            "CM" => "Centímetro",
            "M" => "Metro",
            "M2" => "Metro cuadrado"
        ],

        "Volumen" => [
            "ML" => "Mililitro",
            "L" => "Litro",
            "GAL" => "Galón",
            "M3" => "Metro cúbico"
        ],

        "Tiempo y servicios" => [
            "SEG" => "Segundo",
            "MIN" => "Minuto",
            "HORA" => "Hora",
            "DIA" => "Día",
            "SEMANA" => "Semana",
            "MES" => "Mes",
            "ANIO" => "Año",
            "SERV" => "Servicio",
            "VIAJE" => "Viaje"
        ]

    ];
}

private function listasProducto(string $corp): array {

    $registros = $this->filasCosteo(
        "SELECT id, nombre, tipo_precio_id
         FROM listas_precios_costeo
         WHERE corp_id = ?
           AND activo = 1
           AND eliminado = 0
           AND tipo_precio_id BETWEEN 1 AND 10
         ORDER BY tipo_precio_id",
        [$corp]
    );

    $relaciones = [];

    foreach ($registros as $registro) {

        $relaciones[
            (int)$registro["tipo_precio_id"]
        ] = $registro;

    }

    $listas = [];

    for ($i = 1; $i <= 10; $i++) {

        $relacion = $relaciones[$i] ?? null;

        $listas[] = [
            "id" => $i,

            "nombre" => $relacion
                ? $relacion["nombre"]
                : (
                    $i === 1
                        ? "Público general"
                        : "Tipo de precio " . $i
                ),

            "campo" => "precio" . $i,

            "campo_desde" => $i === 1
                ? null
                : "desde" . $i,

            "lista_costeo_id" => $relacion
                ? (int)$relacion["id"]
                : null
        ];

    }

    return $listas;
}

private function perfilesCategorias(): array {
    return [
        "NORMAL" => ["nombre"=>"Unidad libre", "unidad"=>null, "presentaciones"=>[]],
        "PETREO" => ["nombre"=>"Pétreos", "unidad"=>"M3", "presentaciones"=>[
            "Bote", "Metro cúbico", "Volteo 2 m³", "Volteo 3 m³",
            "Volteo 4 m³", "Volteo 5 m³", "Volteo 6 m³", "Volteo 7 m³",
            "Torton 14 m³", "Góndola 30 m³"
        ]],
        "MAMPOSTERIA" => ["nombre"=>"Mampostería", "unidad"=>"PZA", "presentaciones"=>["Pieza","Millar"]],
        "CEMENTO" => ["nombre"=>"Cemento y acabados", "unidad"=>"KG", "presentaciones"=>["Kilogramo","Bulto","Tonelada"]],
        "VARILLA" => ["nombre"=>"Varillas", "unidad"=>"PZA", "presentaciones"=>["Pieza","Tonelada"]],
        "ALAMBRE" => ["nombre"=>"Alambre y alambrón", "unidad"=>"KG", "presentaciones"=>["Kilogramo","Bobina"]]
    ];
}

private function categoriasProducto(string $corp, bool $soloActivas = true): array {
    $filtro = $soloActivas ? " AND activo = 1" : "";

    return $this->filasCosteo(
        "SELECT id, nombre, descripcion, perfil_presentacion, activo, fecha_alta
         FROM categorias
         WHERE corp_id = ? AND tipo = 1 AND eliminado = 0 $filtro
         ORDER BY nombre",
        [$corp]
    );
}

public function getCategoriasProductos(): array {
    $json = [];

    $json = $this->operacionProducto(function(string $corp): array {
        return [
            "categorias"=>$this->categoriasProducto($corp, false),
            "perfiles"=>$this->perfilesCategorias()
        ];
    }, "Categorías consultadas correctamente.");

    return $json;
}

public function guardarCategoriaProducto(array $data = []): array {
    $json = [];

    $json = $this->operacionProducto(function(string $corp) use ($data): array {
        $id = $this->enteroProducto($data["id"] ?? 0, "id");
        $nombre = $this->textoProducto($data, "nombre", 120, true);
        $descripcion = $this->textoProducto($data, "descripcion", 5000);
        $perfil = $this->textoProducto($data, "perfil_presentacion", 25, true);
        $activo = $this->enteroProducto($data["activo"] ?? 1, "activo", 0, 1);

        if (!isset($this->perfilesCategorias()[$perfil])) {
            throw new InvalidArgumentException("Selecciona un perfil válido.");
        }

        $duplicado = $this->filaCosteo(
            "SELECT id FROM categorias
             WHERE corp_id=? AND tipo=1 AND nombre=? AND eliminado=0 AND id<>?
             LIMIT 1", [$corp,$nombre,$id]
        );

        if ($duplicado) {
            throw new UnexpectedValueException("Ya existe una categoría con ese nombre.");
        }

        if ($id > 0) {
            $anterior = $this->filaCosteo(
                "SELECT * FROM categorias
                 WHERE corp_id=? AND id=? AND tipo=1 AND eliminado=0 LIMIT 1",
                [$corp,$id]
            );

            if (!$anterior) {
                throw new OutOfBoundsException("La categoría no está disponible.");
            }

            $enUso = $this->filaCosteo(
                "SELECT id FROM products
                 WHERE corp_id=? AND categoria_id=? AND eliminado=0 LIMIT 1",
                [$corp,$id]
            );

            if ($enUso && ($perfil !== $anterior["perfil_presentacion"] ||
                $nombre !== $anterior["nombre"] || !$activo)) {
                throw new UnexpectedValueException(
                    "La categoría tiene productos relacionados. Reasígnalos antes de cambiar su nombre, perfil o estado."
                );
            }

            $stmt = $this->ejecutarSqlVenta(
                "UPDATE categorias SET nombre=?, descripcion=?, perfil_presentacion=?, activo=?
                 WHERE corp_id=? AND id=? AND tipo=1 AND eliminado=0",
                "sssisi", [$nombre,$descripcion,$perfil,$activo,$corp,$id]
            );
        } else {
            $stmt = $this->ejecutarSqlVenta(
                "INSERT INTO categorias
                 (corp_id,tipo,nombre,descripcion,perfil_presentacion,activo,eliminado,fecha_alta)
                 VALUES (?,1,?,?,?,?,0,NOW())",
                "ssssi", [$corp,$nombre,$descripcion,$perfil,$activo]
            );

            $id = (int)$this->conn->insert_id;
        }

        $stmt->close();
        return ["id"=>$id];

    }, "Categoría guardada correctamente.");

    return $json;
}

public function getCatalogosProductos(): array {

    $json = [];

    $json = $this->operacionProducto(

        function (string $corp): array {

            $clasificaciones = $this->filasCosteo(
                "SELECT DISTINCT classification AS nombre
                 FROM products
                 WHERE corp_id = ?
                   AND eliminado = 0
                   AND classification IS NOT NULL
                   AND TRIM(classification) <> ''
                 ORDER BY classification",
                [$corp]
            );

            return [

                "unidades" => $this->unidadesProducto(),

                "listas" => $this->listasProducto($corp),

                "clasificaciones" => $clasificaciones,
                "categorias" => $this->categoriasProducto($corp),
                "perfiles_presentacion" => $this->perfilesCategorias(),

                "tipos_producto" => [

                    [
                        "id" => "PRODUCTO",
                        "nombre" => "Producto"
                    ],

                    [
                        "id" => "SERVICIO",
                        "nombre" => "Servicio"
                    ]

                ],

                "modos_precio" => [

                    [
                        "id" => "NORMAL",
                        "nombre" => "Precio normal"
                    ],

                    [
                        "id" => "ESPECIAL",
                        "nombre" => "Material especial"
                    ]

                ],

                "grupos_flete" => [

                    [
                        "id" => "PETREO",
                        "nombre" => "Materiales pétreos"
                    ],

                    [
                        "id" => "BLOCK",
                        "nombre" => "Block"
                    ],

                    [
                        "id" => "BLOCK_PESADO",
                        "nombre" => "Block pesado"
                    ],

                    [
                        "id" => "TABIQUE_LIGERO",
                        "nombre" => "Tabique ligero"
                    ],

                    [
                        "id" => "LADRILLO",
                        "nombre" => "Ladrillo"
                    ],

                    [
                        "id" => "CEMENTO",
                        "nombre" => "Cementos y acabados"
                    ],

                    [
                        "id" => "OTRO",
                        "nombre" => "Otros materiales"
                    ]

                ],

                "tipos_iva" => [
                    ["id" => "TASA", "nombre" => "Tasa"],
                    ["id" => "EXENTO", "nombre" => "Exento"]
                ],

                "tipos_ieps" => [
                    ["id" => "TASA", "nombre" => "Tasa"],
                    ["id" => "CUOTA", "nombre" => "Cuota"]
                ]

            ];

        },

        "Catálogos consultados correctamente."

    );

    return $json;
}

public function getProductos(array $data = []): array {

    $json = [];

    $json = $this->operacionProducto(

        function (string $corp) use ($data): array {

            $buscar = $this->textoProducto(
                $data,
                "buscar",
                100
            ) ?? "";

            $tipo = $data["tipo"] ?? "TODOS";
            $modo = $data["modo"] ?? "TODOS";

            $clasificacion = $this->textoProducto(
                $data,
                "clasificacion",
                255
            );

            if (!in_array(
                $tipo,
                ["TODOS", "PRODUCTO", "SERVICIO"],
                true
            )) {

                throw new InvalidArgumentException(
                    "Tipo de producto inválido."
                );

            }

            if (!in_array(
                $modo,
                ["TODOS", "NORMAL", "ESPECIAL"],
                true
            )) {

                throw new InvalidArgumentException(
                    "Modalidad de precio inválida."
                );

            }

            $pagina = $this->enteroProducto(
                $data["pagina"] ?? 1,
                "pagina",
                1,
                100000
            );

            $limite = 25;

            $where = " WHERE p.corp_id = ?
                       AND p.eliminado = 0";

            $tipos = "s";
            $params = [$corp];

            if ($buscar !== "") {

                $patron = "%" . str_replace(
                    ["!", "%", "_"],
                    ["!!", "!%", "!_"],
                    $buscar
                ) . "%";

                $where .= " AND (
                    p.name LIKE ? ESCAPE '!'
                    OR p.code LIKE ? ESCAPE '!'
                    OR p.barcode LIKE ? ESCAPE '!'
                    OR p.brand LIKE ? ESCAPE '!'
                    OR p.classification LIKE ? ESCAPE '!'
                )";

                $tipos .= "sssss";

                array_push(
                    $params,
                    $patron,
                    $patron,
                    $patron,
                    $patron,
                    $patron
                );

            }

            if ($tipo !== "TODOS") {

                $where .= " AND p.tipo_producto = ?";
                $tipos .= "s";
                $params[] = $tipo;

            }

            if ($modo !== "TODOS") {

                $where .= " AND p.modo_precio = ?";
                $tipos .= "s";
                $params[] = $modo;

            }

            if ($clasificacion !== null) {

                $where .= " AND p.classification = ?";
                $tipos .= "s";
                $params[] = $clasificacion;

            }


            // TOTAL DE REGISTROS

            $stmt = $this->ejecutarSqlVenta(
                "SELECT COUNT(*) AS total
                 FROM products p" . $where,
                $tipos,
                $params
            );

            $total = (int)$stmt->get_result()
                ->fetch_assoc()["total"];

            $stmt->close();

            $paginas = max(
                1,
                (int)ceil($total / $limite)
            );

            $pagina = min($pagina, $paginas);

            $offset = ($pagina - 1) * $limite;


            // CONSULTAR PRODUCTOS

            $columnasPrecios = [];

            for ($i = 1; $i <= 10; $i++) {
                $columnasPrecios[] = "p.precio" . $i;
            }

            $sql = "SELECT
                        p.id,
                        p.code,
                        p.name,
                        p.unit,
                        p.tipo_producto,
                        p.modo_precio,
                        p.precio_variable,
                        p.classification,
                        p.categoria_id,
                        p.brand,
                        p.barcode,
                        p.presentation,
                        p.public_price,
                        p.purchase_price,
                        (
    SELECT COALESCE(SUM(am.cantidad),0)
    FROM almacen_movimientos am
    WHERE am.corp_id=p.corp_id
    AND am.producto_id=p.id
) AS stock,
                        p.image_path,
                        p.version_catalogo,
                        p.updated_at,

                        " . implode(",", $columnasPrecios) . ",

                        m.id AS material_id,
                        m.grupo_flete,
                        m.activo AS material_activo

                    FROM products p

                    LEFT JOIN materiales_costeo m
                        ON m.corp_id = p.corp_id
                       AND m.producto_id = p.id
                       AND m.eliminado = 0

                    " . $where . "

                    ORDER BY p.name ASC, p.id ASC

                    LIMIT ? OFFSET ?";

            $stmt = $this->ejecutarSqlVenta(
                $sql,
                $tipos . "ii",
                array_merge(
                    $params,
                    [$limite, $offset]
                )
            );

            $productos = $stmt->get_result()
                ->fetch_all(MYSQLI_ASSOC);

            $stmt->close();


            // NORMALIZAR RESULTADOS

            foreach ($productos as &$producto) {

                $producto["id"] = (int)$producto["id"];

                $producto["version_catalogo"] =
                    (int)$producto["version_catalogo"];

                $producto["precio_variable"] =
                    (int)$producto["precio_variable"];

                $producto["material_id"] =
                    $producto["material_id"] === null
                        ? null
                        : (int)$producto["material_id"];

                $producto["requiere_configuracion"] =
                    $producto["modo_precio"] === "ESPECIAL" &&
                    (
                        $producto["material_id"] === null ||
                        (int)$producto["material_activo"] !== 1
                    );

            }

            unset($producto);

            return [
                "productos" => $productos,
                "total" => $total,
                "pagina" => $pagina,
                "paginas" => $paginas,
                "limite" => $limite
            ];

        },

        "Productos consultados correctamente."

    );

    return $json;
}

//auxiliares busqueda
private function esGTINProducto(string $codigo): bool {

    if (!preg_match(
        '/^(?:[0-9]{8}|[0-9]{12}|[0-9]{13}|[0-9]{14})$/D',
        $codigo
    )) {

        return false;

    }

    $suma = 0;

    $factor = 3;

    for ($i = strlen($codigo) - 2; $i >= 0; $i--) {

        $suma += (int)$codigo[$i] * $factor;

        $factor = $factor === 3 ? 1 : 3;

    }

    $verificador = (10 - ($suma % 10)) % 10;

    return $verificador ===
        (int)$codigo[strlen($codigo) - 1];

}

private function textoExternoProducto(
    $valor,
    int $maximo
): string {

    if (!is_string($valor)) {

        return "";

    }

    $valor = html_entity_decode(

        strip_tags($valor),

        ENT_QUOTES | ENT_HTML5,

        "UTF-8"

    );

    $valor = str_replace("\0", "", $valor);

    $valor = trim($valor);

    if (!preg_match('//u', $valor)) {

        return "";

    }

    if (strlen($valor) <= $maximo) {

        return $valor;

    }

    $valor = substr($valor, 0, $maximo);

    while (
        $valor !== "" &&
        !preg_match('//u', $valor)
    ) {

        $valor = substr($valor, 0, -1);

    }

    return trim($valor);

}

private function prepararImagenProducto(string $contenido): string {

    if (!function_exists("imagecreatefromstring")) {
        throw new RuntimeException(
            "La extensión GD no está disponible."
        );
    }

    if ($contenido === "" || strlen($contenido) > 4 * 1024 * 1024) {
        throw new InvalidArgumentException(
            "La imagen supera el tamaño permitido."
        );
    }

    $info = @getimagesizefromstring($contenido);

    if (!$info || !in_array($info["mime"], [
        "image/jpeg",
        "image/png",
        "image/webp"
    ], true)) {

        throw new InvalidArgumentException(
            "Selecciona una imagen JPG, PNG o WEBP válida."
        );

    }

    $ancho = (int)$info[0];
    $alto = (int)$info[1];

    if (
        $ancho < 1 ||
        $alto < 1 ||
        $ancho > 6000 ||
        $alto > 6000 ||
        $ancho * $alto > 12000000
    ) {
        throw new InvalidArgumentException(
            "La resolución de la imagen es demasiado grande."
        );
    }

    $original = @imagecreatefromstring($contenido);

    if (!$original) {
        throw new InvalidArgumentException(
            "No fue posible procesar la imagen."
        );
    }

    // CONSERVAR PROPORCIONES Y EVITAR AMPLIACIONES

    $escala = min(1, 1200 / max($ancho, $alto));

    $nuevoAncho = max(1, (int)round($ancho * $escala));
    $nuevoAlto = max(1, (int)round($alto * $escala));

    $imagen = imagecreatetruecolor(
        $nuevoAncho,
        $nuevoAlto
    );

    if (!$imagen) {
        imagedestroy($original);
        throw new RuntimeException("No se pudo preparar la imagen.");
    }

    // FONDO BLANCO PARA IMÁGENES TRANSPARENTES

    $blanco = imagecolorallocate($imagen, 255, 255, 255);
    imagefill($imagen, 0, 0, $blanco);

    try {

        if (!imagecopyresampled(
            $imagen,
            $original,
            0, 0, 0, 0,
            $nuevoAncho,
            $nuevoAlto,
            $ancho,
            $alto
        )) {
            throw new RuntimeException("No se pudo redimensionar.");
        }

        ob_start();

        try {

            $correcto = imagejpeg($imagen, null, 85);
            $jpeg = ob_get_contents();

        } finally {
            ob_end_clean();
        }

        if (!$correcto || !$jpeg || strlen($jpeg) > 2 * 1024 * 1024) {
            throw new InvalidArgumentException(
                "No fue posible optimizar la imagen."
            );
        }

        return $jpeg;

    } finally {

        imagedestroy($original);
        imagedestroy($imagen);

    }
}

private function recuperarImagenExternaProducto(string $url): ?string {

    if (
        strlen($url) > 2048 ||
        preg_match('/[\x00-\x20\x7f\\\\]/', $url)
    ) return null;

    $partes = parse_url($url);

    if (
        !$partes ||
        strtolower($partes["scheme"] ?? "") !== "https" ||
        empty($partes["host"]) ||
        isset($partes["user"]) ||
        isset($partes["pass"]) ||
        (int)($partes["port"] ?? 443) !== 443
    ) return null;

    $host = strtolower($partes["host"]);

    if (!preg_match(
        '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/D',
        $host
    )) return null;

    $direcciones = @gethostbynamel($host);

    if (!$direcciones) return null;

    $ip = null;

    foreach ($direcciones as $direccion) {

        // PHP 8.2+: ACEPTAR ÚNICAMENTE IP GLOBALMENTE ENRUTABLE

        if (defined("FILTER_FLAG_GLOBAL_RANGE")) {

            if (filter_var(
                $direccion,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE
            )) {
                $ip = $direccion;
                break;
            }

        }

    }

    // SI NO SE PUEDE VERIFICAR UNA IP PÚBLICA, NO DESCARGAR

    if ($ip === null) return null;

    $contenido = "";
    $limite = 4 * 1024 * 1024;

    $curl = curl_init($url);

    if (!$curl) return null;

    try {

        $configurado = curl_setopt_array($curl, [

            CURLOPT_HTTPGET => true,

            CURLOPT_FOLLOWLOCATION => false,

            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,

            CURLOPT_PROXY => "",

            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,

            CURLOPT_RESOLVE => [
                $host . ":443:" . $ip
            ],

            CURLOPT_SSL_VERIFYPEER => true,

            CURLOPT_SSL_VERIFYHOST => 2,

            CURLOPT_CONNECTTIMEOUT => 2,

            CURLOPT_TIMEOUT => 4,

            CURLOPT_HTTPHEADER => [
                "Accept: image/jpeg, image/png, image/webp"
            ],

            CURLOPT_WRITEFUNCTION => function($ch, $fragmento)
                use (&$contenido, $limite) {

                if (
                    strlen($contenido) + strlen($fragmento) > $limite
                ) {
                    return 0;
                }

                $contenido .= $fragmento;

                return strlen($fragmento);

            }

        ]);

        if (!$configurado) return null;

        $resultado = curl_exec($curl);

        $http = (int)curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );

        if ($resultado === false || $http !== 200) {
            return null;
        }

    } finally {

        curl_close($curl);

    }

    try {

        $jpeg = $this->prepararImagenProducto($contenido);

        return "data:image/jpeg;base64," . base64_encode($jpeg);

    } catch (Throwable $e) {

        return null;

    }
}

private function guardarImagenProducto(string $imagen): string {

    $prefijo = "data:image/jpeg;base64,";

    if (
        strlen($imagen) > 2800000 ||
        strpos($imagen, $prefijo) !== 0
    ) {

        throw new InvalidArgumentException(
            "El formato de la fotografía no es válido."
        );

    }

    $contenido = base64_decode(
        substr($imagen, strlen($prefijo)),
        true
    );

    if ($contenido === false) {

        throw new InvalidArgumentException(
            "No fue posible interpretar la fotografía."
        );

    }

    // VALIDAR NUEVAMENTE EN EL SERVIDOR

    $jpeg = $this->prepararImagenProducto($contenido);

   // DIRECTORIO COMPARTIDO DE PRODUCTOS

$directorio = dirname(__DIR__, 2) . "/backend/uploads/products";

clearstatcache(true, $directorio);


// VALIDAR QUE EXISTA LA CARPETA

if (!is_dir($directorio)) {

    throw new RuntimeException(
        "No existe el directorio de imágenes: " . $directorio
    );

}


// VALIDAR PERMISOS DE ESCRITURA

if (!is_writable($directorio)) {

    throw new RuntimeException(
        "PHP no tiene permisos de escritura en: " . $directorio
    );

}

    $nombre = bin2hex(random_bytes(16)) . ".jpg";

    $archivo = $directorio . "/" . $nombre;

    error_clear_last();

$escritos = @file_put_contents(
    $archivo,
    $jpeg,
    LOCK_EX
);

if ($escritos !== strlen($jpeg)) {

    $error = error_get_last();

    if (is_file($archivo)) {
        @unlink($archivo);
    }

    throw new RuntimeException(
        "No fue posible guardar la imagen. " .
        ($error["message"] ?? "Escritura incompleta del archivo.")
    );

}

    return "uploads/products/" . $nombre;
}

private function eliminarImagenProductoSinUso($ruta): void {

    if (
        !is_string($ruta) ||
        !preg_match(
            '~^uploads/(?:products|productos)/[a-f0-9]{32}\.jpg$~D',
            $ruta
        )
    ) return;

    try {

        $referencia = $this->filaCosteo(

            "SELECT id
             FROM products
             WHERE image_path = ?
             LIMIT 1",

            [$ruta]

        );

        if (!$referencia) {

            $archivo = strpos($ruta, "uploads/products/") === 0

    ? dirname(__DIR__, 2) . "/backend/" . $ruta

    : dirname(__DIR__) . "/" . $ruta;

            if (is_file($archivo)) {
                @unlink($archivo);
            }

        }

    } catch (Throwable $e) {

        error_log(
            "Limpieza de imagen de producto: " .
            $e->getMessage()
        );

    }
}

private function consultarUPCExterno(
    string $barcode
): array {

    if (!function_exists("curl_init")) {

        return [

            "estado" => "NO_DISPONIBLE",

            "mensaje" =>
                "El servidor no tiene habilitado cURL."

        ];

    }

    $url =
        "https://api.upcitemdb.com/prod/trial/lookup?upc=" .
        rawurlencode($barcode);

    $headers = [

        "Accept: application/json"

    ];


    // OPCIONAL:
    // UTILIZAR EL PLAN COMERCIAL CUANDO SE CONFIGURE

    $apiKey = getenv("CSM_UPCITEMDB_KEY");

    if (is_string($apiKey) && trim($apiKey) !== "") {

        $url =
            "https://api.upcitemdb.com/prod/v1/lookup?upc=" .
            rawurlencode($barcode);

        $headers[] = "user_key: " . trim($apiKey);

        $headers[] = "key_type: 3scale";

    }

    $curl = curl_init($url);

    curl_setopt_array($curl, [

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_HTTPGET => true,

        CURLOPT_HTTPHEADER => $headers,

        CURLOPT_CONNECTTIMEOUT => 3,

        CURLOPT_TIMEOUT => 7,

        CURLOPT_FOLLOWLOCATION => false,

        CURLOPT_SSL_VERIFYPEER => true,

        CURLOPT_SSL_VERIFYHOST => 2,

        CURLOPT_ENCODING => ""

    ]);

    $respuesta = curl_exec($curl);

    $http = (int)curl_getinfo(

        $curl,

        CURLINFO_HTTP_CODE

    );

    $error = curl_errno($curl);

    curl_close($curl);


    // ERROR DE COMUNICACIÓN

    if ($respuesta === false || $error !== 0) {

        return [

            "estado" => "NO_DISPONIBLE",

            "mensaje" =>
                "El buscador externo no está disponible. " .
                "Puedes continuar el registro manualmente."

        ];

    }


    // LÍMITE DE PETICIONES

    if ($http === 429) {

        return [

            "estado" => "LIMITE",

            "mensaje" =>
                "El proveedor alcanzó su límite de consultas. " .
                "Intenta más tarde o continúa manualmente."

        ];

    }


    // PRODUCTO NO ENCONTRADO

    if ($http === 404) {

        return [

            "estado" => "NO_ENCONTRADO",

            "mensaje" =>
                "No encontramos información comercial " .
                "para este código."

        ];

    }


    // VALIDAR RESPUESTA

    if ($http !== 200) {

        error_log(
            "UPCitemdb: respuesta HTTP " . $http
        );

        return [

            "estado" => "NO_DISPONIBLE",

            "mensaje" =>
                "No fue posible consultar la información externa."

        ];

    }

    $datos = json_decode($respuesta, true);

    if (
        !is_array($datos) ||
        !isset($datos["items"]) ||
        !is_array($datos["items"])
    ) {

        return [

            "estado" => "NO_DISPONIBLE",

            "mensaje" =>
                "El proveedor devolvió una respuesta incompatible."

        ];

    }


    // VALIDAR COINCIDENCIA EXACTA DEL GTIN

    $gtin = str_pad(

        $barcode,

        14,

        "0",

        STR_PAD_LEFT

    );

    $coincidencias = [];

    foreach ($datos["items"] as $item) {

        if (!is_array($item)) continue;

        foreach (["ean", "upc", "gtin"] as $campo) {

            $codigo = $item[$campo] ?? "";

            if (
                !is_string($codigo) ||
                !$this->esGTINProducto($codigo)
            ) {

                continue;

            }

            $normalizado = str_pad(

                $codigo,

                14,

                "0",

                STR_PAD_LEFT

            );

            if ($normalizado === $gtin) {

                $coincidencias[] = $item;

                break;

            }

        }

    }

    if (count($coincidencias) !== 1) {

        return [

            "estado" => "NO_ENCONTRADO",

            "mensaje" =>
                "No se encontró una coincidencia inequívoca " .
                "para este código."

        ];

    }

    $item = $coincidencias[0];


    // NORMALIZAR CLASIFICACIÓN EXTERNA

    $categoria = is_string($item["category"] ?? null)

        ? $item["category"]

        : "";

    $categorias = explode(">", $categoria);

    $clasificacion = trim(
        (string)end($categorias)
    );


    // PRESENTACIÓN COMERCIAL
    // SOLO CUANDO EXISTE UNA MEDIDA EXPLÍCITA

    $medida = $this->textoExternoProducto(

        $item["size"] ?? "",

        100

    );

    $presentacion = "";

    if (preg_match(
        '/\d\s*(?:kg|g|gr|ml|l|oz|lb|cm|mm|m|litros?|pzas?|pcs)\b/iu',
        $medida
    )) {

        $presentacion = $medida;

    }


    // DEVOLVER FORMATO INTERNO DE SAN MARTÍN

    $producto = [

        "name" => $this->textoExternoProducto(

            $item["title"] ?? "",

            100

        ),

        "brand" => $this->textoExternoProducto(

            $item["brand"] ?? "",

            50

        ),

        "classification" => $this->textoExternoProducto(

            $clasificacion,

            255

        ),

        "presentation" => $presentacion,

        "description" => $this->textoExternoProducto(

            $item["description"] ?? "",

            5000

        )

    ];

    // RECUPERAR IMAGEN DEL PRODUCTO

$producto["imagen_nueva"] = "";

$imagenes = $item["images"] ?? [];

if (is_array($imagenes)) {

    // LIMITAR LOS INTENTOS PARA NO RETRASAR LA CONSULTA

    $intentos = 0;

    foreach ($imagenes as $urlImagen) {

        if (!is_string($urlImagen)) continue;

        if (stripos($urlImagen, "https://") !== 0) continue;

        if ($intentos >= 2) break;

        $intentos++;

        try {

            $imagen = $this->recuperarImagenExternaProducto(
                $urlImagen
            );

            if ($imagen !== null) {

                $producto["imagen_nueva"] = $imagen;

                break;

            }

        } catch (Throwable $e) {

            error_log(
                "Imagen UPCitemdb: " . $e->getMessage()
            );

        }

    }

}

    return [

        "estado" => "ENCONTRADO",

        "fuente" => "UPCitemdb",

        "producto" => $producto

    ];

}

public function buscarProductoPorBarcode(
    array $data = []
): array {

    return $this->operacionProducto(

        function(string $corp) use ($data): array {

            $barcode = $this->textoProducto(

                $data,

                "barcode",

                50,

                true

            );

            $id = $this->enteroProducto(

                $data["id"] ?? 0,

                "id"

            );


            // BUSCAR PRIMERO EN EL CATÁLOGO LOCAL

            $producto = $this->filaCosteo(

                "SELECT
                    id,
                    name,
                    barcode

                 FROM products

                 WHERE corp_id = ?
                   AND barcode = ?
                   AND eliminado = 0
                   AND id <> ?

                 ORDER BY id ASC

                 LIMIT 1",

                [

                    $corp,

                    $barcode,

                    $id

                ]

            );

            if ($producto) {

                return [

                    "estado" => "EXISTENTE",

                    "fuente" => "CATALOGO_LOCAL",

                    "barcode" => $barcode,

                    "producto" => [

                        "id" => (int)$producto["id"],

                        "name" => $producto["name"]

                    ],

                    "mensaje" =>
                        "Este código ya está registrado en el catálogo."

                ];

            }


            // NO TODOS LOS CÓDIGOS SON GTIN COMERCIALES

            if (!$this->esGTINProducto($barcode)) {

                return [

                    "estado" => "CODIGO_INTERNO",

                    "barcode" => $barcode,

                    "mensaje" =>
                        "Código capturado. No corresponde a un " .
                        "GTIN comercial válido para búsqueda externa."

                ];

            }


            // CONSULTAR PROVEEDOR EXTERNO

            $resultado = $this->consultarUPCExterno(

                $barcode

            );

            $resultado["barcode"] = $barcode;

            return $resultado;

        },

        "Consulta de código realizada."

    );

}

public function getProducto(array $data = []): array {

    $json = [];

    $json = $this->operacionProducto(

        function (string $corp) use ($data): array {

            $id = $this->enteroProducto(
                $data["id"] ?? 0,
                "id",
                1
            );

            $producto = $this->filaCosteo(

                "SELECT *
                 FROM products
                 WHERE corp_id = ?
                   AND id = ?
                   AND eliminado = 0
                 LIMIT 1",

                [$corp, $id]

            );

            if (!$producto) {

                throw new OutOfBoundsException(
                    "El producto no existe o fue eliminado."
                );

            }

            unset($producto["corp_id"], $producto["qr_token"]);

            $producto["id"] = (int)$producto["id"];
            $producto["precio1"] = $producto["public_price"];
            $producto["stock"] = $this->stockAlmacen($corp,$id);

            $producto["version_catalogo"] =
                (int)$producto["version_catalogo"];


            // MATERIAL ESPECIAL RELACIONADO

            $material = $this->filaCosteo(

                "SELECT
                    id,
                    producto_id,
                    codigo,
                    nombre,
                    unidad,
                    costo_unitario,
                    grupo_flete,
                    peso_unitario_kg,
                    activo

                 FROM materiales_costeo

                 WHERE corp_id = ?
                   AND producto_id = ?
                   AND eliminado = 0

                 LIMIT 1",

                [$corp, $id]

            );

            $presentaciones = [];

            if ($material) {

                $presentaciones = $this->filasCosteo(

                    "SELECT
                        id,
                        codigo,
                        nombre,
                        factor_numerador,
                        factor_denominador,
                        factor_comercial,
                        permite_entrada,
                        permite_venta,
                        permite_mezcla,
                        cantidad_entera,
                        activo

                     FROM materiales_presentaciones

                     WHERE corp_id = ?
                       AND material_id = ?
                       AND eliminado = 0

                     ORDER BY
                        factor_numerador /
                        NULLIF(factor_denominador, 0),
                        id",

                    [
                        $corp,
                        $material["id"]
                    ]

                );

                $perfil = $this->perfilMaterialCosteo($corp, (int)$material["id"]);

$presentaciones = array_values(array_filter(
    $presentaciones,
    fn($p) => $this->presentacionPermitida($perfil, $p["codigo"])
));

            }

            return [
                "producto" => $producto,
                "material" => $material,
                "presentaciones" => $presentaciones
            ];

        },

        "Producto consultado correctamente."

    );

    return $json;
}

    // GENERAR CÓDIGO QR DEL PRODUCTO

    public function compartirProducto(
        array $data = [],
        bool $generarQR = false
    ): array {

        $json = [];

        $json = $this->operacionProducto(

            function (string $corp) use ($data, $generarQR): array {

                $id = $this->enteroProducto(
                    $data["id"] ?? 0,
                    "id",
                    1
                );

                // CONSULTAR PRODUCTO DEL CORPORATIVO

                $sql = "SELECT
                            id,
                            name,
                            code,
                            unit,
                            tipo_producto,
                            modo_precio,
                            qr_token

                        FROM products

                        WHERE corp_id = ?
                          AND id = ?
                          AND eliminado = 0

                        LIMIT 1";

                $producto = $this->filaCosteo(
                    $sql,
                    [$corp, $id]
                );

                if (!$producto) {

                    throw new OutOfBoundsException(
                        "El producto no existe o fue eliminado."
                    );
                }

                $token = $producto["qr_token"];

                // GENERAR TOKEN ÚNICAMENTE SI NO EXISTE

                if ($token === null || $token === "") {

                    $nuevoToken = $this->generarTokenQRProducto(
                        $id,
                        $corp
                    );

                    $stmt = $this->ejecutarSqlVenta(

                        "UPDATE products

                         SET qr_token = ?

                         WHERE corp_id = ?
                           AND id = ?
                           AND eliminado = 0
                           AND (
                               qr_token IS NULL OR qr_token = ''
                           )",

                        "ssi",

                        [
                            $nuevoToken,
                            $corp,
                            $id
                        ]
                    );

                    $stmt->close();

                    // RECUPERAR EL TOKEN DEFINITIVO

                    $producto = $this->filaCosteo(
                        $sql,
                        [$corp, $id]
                    );

                    if (!$producto) {

                        throw new OutOfBoundsException(
                            "El producto ya no está disponible."
                        );
                    }

                    $token = $producto["qr_token"];
                }

                // VALIDAR TOKEN DE CONSULTA

                if (
                    !is_string($token) ||
                    !preg_match('/\A[A-Za-z0-9_-]{22}\z/', $token)
                ) {

                    throw new RuntimeException(
                        "No fue posible obtener el código QR del producto."
                    );
                }

                                // CONSTRUIR ENLACE DE CONSULTA

                $url = self::URL_CONSULTA_QR
                    . '?item='
                    . rawurlencode($token);

                // PREPARAR INFORMACIÓN DEL PRODUCTO

                $resultado = [
                    "id" => (int)$producto["id"],
                    "name" => $producto["name"],
                    "code" => $producto["code"],
                    "unit" => $producto["unit"],
                    "tipo_producto" => $producto["tipo_producto"],
                    "modo_precio" => $producto["modo_precio"],
                    "qr_url" => $url
                ];

                // GENERAR IMAGEN QR ÚNICAMENTE CUANDO SE SOLICITE

                if ($generarQR) {

                    require_once __DIR__ . '/qr.php';

                    $qr = new QR();

                    $resultado["qr_data_uri"] = $qr->generarDataUri(
                        $url,
                        600,
                        true
                    );
                }

                return $resultado;

            },

            $generarQR
                ? "Código QR generado correctamente."
                : "Enlace del producto generado correctamente."

        );

        return $json;
    }

private function preciosProducto(
    array $data,
    string $modo,
    int $variable
): array {

    $campos = [];

    // PRECIO 1: SE GUARDA EN PUBLIC_PRICE

    $campos["public_price"] = $this->decimalProducto(
        $data["precio1"] ?? null,
        "precio1"
    );

    $precioPublico = $campos["public_price"] === null
        ? null
        : $this->centavosVenta(
            $campos["public_price"]
        );

    if (
        $modo === "NORMAL" &&
        $variable === 0 &&
        ($precioPublico === null || $precioPublico <= 0)
    ) {

        throw new InvalidArgumentException(
            "Indica el precio de venta al público."
        );

    }

    if ($precioPublico !== null && $precioPublico > 100000000) {

        throw new InvalidArgumentException(
            "El precio público supera el máximo permitido."
        );

    }

    $cantidadAnterior = 0;


    // PRECIOS 2 A 10

    for ($i = 2; $i <= 10; $i++) {

        $clavePrecio = "precio" . $i;
        $claveDesde = "desde" . $i;

        $precio = $this->decimalProducto(
            $data[$clavePrecio] ?? null,
            $clavePrecio
        );

        $desde = $this->decimalProducto(
            $data[$claveDesde] ?? null,
            $claveDesde,
            6,
            2
        );

        $precioCentavos = $precio === null
            ? null
            : $this->centavosVenta($precio);

        $cantidad100 = $desde === null
            ? 0
            : $this->centavosVenta($desde);


        // CERO EN UN PRECIO ADICIONAL SIGNIFICA
        // QUE NO SE HA CONFIGURADO ESA LISTA.

        if ($precioCentavos === 0) {

            $precio = null;
            $precioCentavos = null;

        }

        if (
            $precioCentavos !== null &&
            $precioCentavos > 100000000
        ) {

            throw new InvalidArgumentException(
                "El precio " . $i .
                " supera el máximo permitido."
            );

        }


        // CERO EN DESDE SIGNIFICA SIN PRECIO
        // AUTOMÁTICO POR CANTIDAD.

        if ($cantidad100 === 0) {
            $desde = null;
        }

        if ($desde !== null) {

            if ($precioCentavos === null) {

                throw new InvalidArgumentException(
                    "Configura un importe para el precio " . $i .
                    " antes de indicar una cantidad mínima."
                );

            }

            if (
                $cantidad100 <= $cantidadAnterior ||
                $cantidad100 > 10000000
            ) {

                throw new InvalidArgumentException(
                    "Las cantidades mínimas deben ser progresivas " .
                    "y no superar las 100,000 unidades. " .
                    "Revisa el precio " . $i . "."
                );

            }

            $cantidadAnterior = $cantidad100;

        }

        $campos[$clavePrecio] = $precio;
        $campos[$claveDesde] = $desde;

    }

    return $campos;
}

private function fiscalProducto(array $data): array {

    $campos = [];

    $campos["clave_prod_serv_sat"] =
        $this->textoProducto(
            $data,
            "clave_prod_serv_sat",
            8
        );

    $campos["clave_unidad_sat"] =
        $this->textoProducto(
            $data,
            "clave_unidad_sat",
            3
        );

    $campos["objeto_impuesto_sat"] =
        $this->textoProducto(
            $data,
            "objeto_impuesto_sat",
            2
        );


    // CLAVE DE PRODUCTO O SERVICIO SAT

    if (
        $campos["clave_prod_serv_sat"] !== null &&
        !preg_match(
            '/^\d{8}$/D',
            $campos["clave_prod_serv_sat"]
        )
    ) {

        throw new InvalidArgumentException(
            "La clave de producto SAT debe tener ocho dígitos."
        );

    }


    // CLAVE DE UNIDAD SAT

    if ($campos["clave_unidad_sat"] !== null) {

        $campos["clave_unidad_sat"] = strtoupper(
            $campos["clave_unidad_sat"]
        );

        if (!preg_match(
            '/^[A-Z0-9]{1,3}$/D',
            $campos["clave_unidad_sat"]
        )) {

            throw new InvalidArgumentException(
                "La clave de unidad SAT no es válida."
            );

        }

    }


    // OBJETO DE IMPUESTO

    if (
        $campos["objeto_impuesto_sat"] !== null &&
        !preg_match(
            '/^\d{2}$/D',
            $campos["objeto_impuesto_sat"]
        )
    ) {

        throw new InvalidArgumentException(
            "El objeto de impuesto no es válido."
        );

    }


    // IVA

    $tipoIva = $this->textoProducto(
        $data,
        "tipo_iva",
        10
    );

    if (!in_array(
        $tipoIva,
        [null, "TASA", "EXENTO"],
        true
    )) {

        throw new InvalidArgumentException(
            "Selecciona un tipo de IVA válido."
        );

    }

    $tasaIva = $this->decimalProducto(
        $data["tasa_iva"] ?? null,
        "tasa_iva",
        3,
        4
    );

    if ($tipoIva === "TASA") {

        if ($tasaIva === null || (float)$tasaIva > 100) {

            throw new InvalidArgumentException(
                "Indica una tasa de IVA válida."
            );

        }

    } else {

        $tasaIva = null;

    }

    $campos["tipo_iva"] = $tipoIva;
    $campos["tasa_iva"] = $tasaIva;


    // IEPS

    $tipoIeps = $this->textoProducto(
        $data,
        "tipo_ieps",
        10
    );

    if (!in_array(
        $tipoIeps,
        [null, "TASA", "CUOTA"],
        true
    )) {

        throw new InvalidArgumentException(
            "Selecciona un tipo de IEPS válido."
        );

    }

    $valorIeps = $this->decimalProducto(
        $data["valor_ieps"] ?? null,
        "valor_ieps",
        6,
        6
    );

    if ($tipoIeps !== null && $valorIeps === null) {

        throw new InvalidArgumentException(
            "Indica el valor del IEPS."
        );

    }

    $campos["tipo_ieps"] = $tipoIeps;

    $campos["valor_ieps"] = $tipoIeps === null
        ? null
        : $valorIeps;


    // PRECIOS CON IMPUESTOS INCLUIDOS

    $incluye = $data["precios_incluyen_impuestos"] ?? null;

    $campos["precios_incluyen_impuestos"] =
        $incluye === null || $incluye === ""
            ? null
            : $this->enteroProducto(
                $incluye,
                "precios_incluyen_impuestos",
                0,
                1
            );

    return $campos;
}

public function guardarProducto(array $data = []): array {

    $json = [];

    $json = $this->operacionProducto(

        function (string $corp) use ($data): array {

            if (
                !isset($data["datos"]) ||
                !is_string($data["datos"])
            ) {

                throw new InvalidArgumentException(
                    "No se recibieron los datos del producto."
                );

            }

            $datos = json_decode(
                $data["datos"],
                true,
                32,
                JSON_THROW_ON_ERROR
            );

            if (
                !is_array($datos) ||
                array_is_list($datos)
            ) {

                throw new InvalidArgumentException(
                    "Formato de producto inválido."
                );

            }

            $id = $this->enteroProducto(
                $datos["id"] ?? 0,
                "id"
            );

            $anterior = null;
            $rutaNueva = null;

$intentoCommit = false;

            if (!$this->conn->begin_transaction()) {

                throw new RuntimeException(
                    "No fue posible iniciar la transacción."
                );

            }

            try {

                // CONSULTAR PRODUCTO SI ES UNA EDICIÓN

                if ($id > 0) {

                    $anterior = $this->filaCosteo(

                        "SELECT *
                         FROM products
                         WHERE corp_id = ?
                           AND id = ?
                           AND eliminado = 0
                         LIMIT 1 FOR UPDATE",

                        [$corp, $id]

                    );

                    if (!$anterior) {

                        throw new OutOfBoundsException(
                            "El producto ya no está disponible."
                        );

                    }

                    $version = $this->enteroProducto(
                        $datos["version_catalogo"] ?? 0,
                        "version_catalogo",
                        1,
                        4294967295
                    );

                    if (
                        $version !==
                        (int)$anterior["version_catalogo"]
                    ) {

                        throw new UnexpectedValueException(
                            "Otro usuario modificó este producto. " .
                            "Consulta nuevamente su información."
                        );

                    }

                }


                // CONSERVAR DATOS NO MODIFICADOS

                $d = array_replace(
                    $anterior ?? [],
                    $datos
                );

                if (!array_key_exists("precio1", $datos) && $anterior) {
                    $d["precio1"] = $anterior["public_price"];
                }


                // VALIDAR TIPO Y MODALIDAD

                $tipo = $d["tipo_producto"] ?? "PRODUCTO";

                $modo = $d["modo_precio"] ?? "NORMAL";

                if (!in_array(
                    $tipo,
                    ["PRODUCTO", "SERVICIO"],
                    true
                )) {

                    throw new InvalidArgumentException(
                        "Selecciona un tipo de producto válido."
                    );

                }

                if (!in_array(
                    $modo,
                    ["NORMAL", "ESPECIAL"],
                    true
                )) {

                    throw new InvalidArgumentException(
                        "Selecciona una modalidad de precio válida."
                    );

                }

                if (
                    $tipo === "SERVICIO" &&
                    $modo === "ESPECIAL"
                ) {

                    throw new InvalidArgumentException(
                        "Un servicio no puede configurarse " .
                        "como material especial."
                    );

                }


                /* ===========================
                   INFORMACIÓN GENERAL
                =========================== */

                $campos = [];

                $campos["name"] = $this->textoProducto(
                    $d, "name", 100, true
                );

                $campos["code"] = $this->textoProducto(
                    $d, "code", 100
                );

                if (
                    strlen($campos["code"] ?? "") > 80 &&
                    (
                        !$anterior ||
                        $campos["code"] !== $anterior["code"]
                    )
                ) {

                    throw new InvalidArgumentException(
                        "El código interno admite hasta 80 caracteres."
                    );

                }

                $campos["description"] = $this->textoProducto(
                    $d, "description", 5000
                );

                $campos["tipo_producto"] = $tipo;

                $campos["modo_precio"] = $modo;

                $campos["unit"] = $this->textoProducto(
                    $d, "unit", 20, true
                );

                $campos["brand"] = $this->textoProducto(
                    $d, "brand", 50
                );

                $campos["barcode"] = $this->textoProducto(
                    $d, "barcode", 50
                );

                // VALIDAR CÓDIGO DE BARRAS DUPLICADO
if ($campos["barcode"] !== null && (!$anterior || $campos["barcode"] !== $anterior["barcode"])) {
    $duplicado = $this->filaCosteo(
        "SELECT id, name FROM products
         WHERE corp_id = ? AND barcode = ? AND eliminado = 0 AND id <> ?
         LIMIT 1",
        [$corp, $campos["barcode"], $id]
    );

    if ($duplicado) {
        throw new UnexpectedValueException("El código de barras ya pertenece al producto: " . $duplicado["name"]);
    }
}

                $campos["classification"] =
                    $this->textoProducto(
                        $d,
                        "classification",
                        255
                    );

                $categoriaId = $this->enteroProducto(
    $d["categoria_id"] ?? 0, "categoria_id"
);

if ($tipo === "PRODUCTO" && !$categoriaId &&
    (!$anterior || array_key_exists("categoria_id", $datos))) {
    throw new InvalidArgumentException("Selecciona la categoría del producto.");
}

if ($categoriaId > 0) {
    $categoria = $this->filaCosteo(
        "SELECT id,nombre,perfil_presentacion FROM categorias
         WHERE corp_id=? AND id=? AND tipo=1 AND activo=1 AND eliminado=0
         LIMIT 1",
        [$corp,$categoriaId]
    );

    if (!$categoria) {
        throw new InvalidArgumentException("La categoría seleccionada no está disponible.");
    }

    $perfil = $this->perfilesCategorias()[$categoria["perfil_presentacion"]];

    if ($tipo === "PRODUCTO" && $perfil["unidad"] !== null) {
        if ($modo !== "ESPECIAL" || $campos["unit"] !== $perfil["unidad"]) {
            throw new InvalidArgumentException(
                "Esta categoría requiere material especial con unidad base ".$perfil["unidad"]."."
            );
        }
    }

    if ($anterior && !empty($anterior["categoria_id"]) &&
        (int)$anterior["categoria_id"] !== $categoriaId) {
        $materialRelacionado = $this->filaCosteo(
            "SELECT id FROM materiales_costeo
             WHERE corp_id=? AND producto_id=? AND eliminado=0 LIMIT 1",
            [$corp,$id]
        );

        if ($materialRelacionado) {
            throw new UnexpectedValueException(
                "Revisa las presentaciones del material antes de cambiar su categoría."
            );
        }
    }

    $campos["categoria_id"] = $categoriaId;
    $campos["classification"] = $categoria["nombre"];
} else {
    $campos["categoria_id"] = null;
}

                $campos["presentation"] =
                    $this->textoProducto(
                        $d,
                        "presentation",
                        100
                    );

                $campos["content"] = $this->textoProducto(
                    $d, "content", 100
                );

                $campos["ficha_tecnica"] =
                    $this->textoProducto(
                        $d,
                        "ficha_tecnica",
                        5000
                    );


                /* ===========================
                   VALIDAR UNIDAD DE MEDIDA
                =========================== */

                $unidades = [];

                foreach ($this->unidadesProducto() as $grupo) {

                    $unidades = array_merge(
                        $unidades,
                        array_keys($grupo)
                    );

                }

                if (
                    !in_array(
                        $campos["unit"],
                        $unidades,
                        true
                    ) &&
                    (
                        !$anterior ||
                        $campos["unit"] !== $anterior["unit"]
                    )
                ) {

                    throw new InvalidArgumentException(
                        "Selecciona una unidad de medida válida."
                    );

                }

                if (
                    $modo === "ESPECIAL" &&
                    !in_array(
                        $campos["unit"],
                        ["KG", "PZA", "M3"],
                        true
                    )
                ) {

                    throw new InvalidArgumentException(
                        "Los materiales especiales deben utilizar " .
                        "KG, PZA o M3 como unidad base."
                    );

                }


                /* ===========================
                   COSTOS Y PRECIOS
                =========================== */

                foreach ([
                    "purchase_price",
                    "min_price",
                    "competitor_price"
                ] as $campo) {

                    $campos[$campo] =
                        $this->decimalProducto(
                            $d[$campo] ?? null,
                            $campo
                        );

                }

                $campos["precio_variable"] =
                    $this->enteroProducto(
                        $d["precio_variable"] ?? 0,
                        "precio_variable",
                        0,
                        1
                    );

                if ($modo === "ESPECIAL") {

                    $campos["precio_variable"] = 0;

                }

                $campos = array_merge(
                    $campos,
                    $this->preciosProducto(
                        $d,
                        $modo,
                        $campos["precio_variable"]
                    )
                );

                // CALCULAR MARGEN DE GANANCIA

                $tipoMargen = $d["tipo_margen"] ?? "COSTO";

                if (!in_array($tipoMargen, ["COSTO", "VENTA"], true)) {

                    throw new InvalidArgumentException(
                        "Selecciona un método de cálculo de ganancia válido."
                    );

                }

                $campos["tipo_margen"] = $tipoMargen;
                $campos["profit_margin"] = null;

                // CALCULAR MARGEN O INCREMENTO

                if ($modo === "NORMAL") {

                    $costo = $this->centavosVenta(
                        $campos["purchase_price"]
                    );

                    $publico = $this->centavosVenta(
                        $campos["public_price"]
                    );

                    if ($costo !== null && $costo > 0 &&
                        $publico !== null && $publico > 0) {

                        $base = $tipoMargen === "COSTO"
                            ? $costo
                            : $publico;

                        $margen100 = round(
                            ($publico - $costo) * 10000 / $base,
                            0,
                            PHP_ROUND_HALF_UP
                        );

                        if (abs($margen100) <= 99999999) {

                            $campos["profit_margin"] = number_format(
                                $margen100 / 10000,
                                4,
                                ".",
                                ""
                            );

                        }

                    }

                }

                if (
                    $modo === "NORMAL" &&
                    $campos["public_price"] !== null &&
                    $campos["min_price"] !== null
                ) {

                    $minimo = $this->centavosVenta(
                        $campos["min_price"]
                    );

                    $publico = $this->centavosVenta(
                        $campos["public_price"]
                    );

                    if (
                        $publico > 0 &&
                        $minimo > $publico
                    ) {

                        throw new InvalidArgumentException(
                            "El precio mínimo no puede superar " .
                            "el precio público."
                        );

                    }

                }


                /* ===========================
                   CONTROL DE INVENTARIO
                =========================== */

                $campos["min_stock"] =
                    $this->enteroProducto(
                        $d["min_stock"] ?? 0,
                        "min_stock"
                    );

                $campos["max_stock"] =
                    $this->enteroProducto(
                        $d["max_stock"] ?? 0,
                        "max_stock"
                    );

                if (
                    $campos["max_stock"] > 0 &&
                    $campos["min_stock"] >
                    $campos["max_stock"]
                ) {

                    throw new InvalidArgumentException(
                        "El stock mínimo no puede superar " .
                        "el stock máximo."
                    );

                }

                if ($tipo === "SERVICIO") {

                    $campos["min_stock"] = 0;
                    $campos["max_stock"] = 0;

                }


                /* ===========================
                   INFORMACIÓN FISCAL
                =========================== */

                $campos = array_merge(
                    $campos,
                    $this->fiscalProducto($d)
                );


                /* ===========================
                   GARANTÍA
                =========================== */

                $campos["dias_garantia"] =
                    $this->enteroProducto(
                        $d["dias_garantia"] ?? 0,
                        "dias_garantia",
                        0,
                        36500
                    );

                $campos["terminos_garantia"] =
                    $this->textoProducto(
                        $d,
                        "terminos_garantia",
                        5000
                    );


                /* ===========================
                   MATERIAL RELACIONADO
                =========================== */

                $material = null;

                if ($id > 0) {

                    $material = $this->filaCosteo(

                        "SELECT id, unidad, activo
                         FROM materiales_costeo
                         WHERE corp_id = ?
                           AND producto_id = ?
                           AND eliminado = 0
                         LIMIT 1",

                        [$corp, $id]

                    );

                }

                if ($material) {

                    if (
                        $campos["unit"] !==
                        $anterior["unit"]
                    ) {

                        throw new UnexpectedValueException(
                            "No puedes modificar la unidad base " .
                            "de un producto con material relacionado."
                        );

                    }

                    if (
                        $tipo === "SERVICIO" ||
                        (
                            $anterior["modo_precio"] === "ESPECIAL" &&
                            $modo === "NORMAL"
                        )
                    ) {

                        throw new UnexpectedValueException(
                            "Revisa primero la configuración " .
                            "del material relacionado."
                        );

                    }

                    if (
                        $modo === "ESPECIAL" &&
                        $campos["unit"] !== $material["unidad"]
                    ) {

                        throw new UnexpectedValueException(
                            "La unidad base del producto no coincide " .
                            "con la unidad del material."
                        );

                    }

                }

                if ($anterior && (
                    $tipo !== $anterior["tipo_producto"] ||
                    $modo !== $anterior["modo_precio"] ||
                    $campos["unit"] !== $anterior["unit"]
                ) && (
                    $this->productoTieneExistencias($corp,$id) ||
                    $this->filaCosteo(
                        "SELECT id FROM almacen_movimientos
                         WHERE corp_id=? AND producto_id=? LIMIT 1",
                        [$corp,$id]
                    ) !== null
                )) {
                    throw new UnexpectedValueException(
                        "No puedes cambiar el tipo, modalidad o unidad ".
                        "de un producto con historial de inventario."
                    );
                }

                /* ===========================
   IMAGEN DEL PRODUCTO
=========================== */

$imagenNueva = $datos["imagen_nueva"] ?? "";

$quitarImagen = $datos["imagen_quitar"] ?? "0";

if (!is_string($imagenNueva)) {

    throw new InvalidArgumentException(
        "Imagen de producto inválida."
    );

}

if (!in_array($quitarImagen, [0, 1, "0", "1"], true)) {

    throw new InvalidArgumentException(
        "Configuración de imagen inválida."
    );

}

$quitarImagen = (int)$quitarImagen === 1;

if ($imagenNueva !== "" && $quitarImagen) {

    throw new InvalidArgumentException(
        "No puedes reemplazar y quitar la imagen al mismo tiempo."
    );

}

if ($imagenNueva !== "") {

    // GUARDAR NUEVA FOTOGRAFÍA

    $rutaNueva = $this->guardarImagenProducto(
        $imagenNueva
    );

    $campos["image_path"] = $rutaNueva;

} elseif ($quitarImagen) {

    // QUITAR FOTOGRAFÍA ACTUAL

    $campos["image_path"] = "";

}


                /* ===========================
                   GUARDAR EN MYSQL
                =========================== */

                if ($id > 0) {

                    // ACTUALIZAR PRODUCTO

                    $asignaciones = [];

                    foreach (array_keys($campos) as $campo) {

                        $asignaciones[] =
                            "`" . $campo . "` = ?";

                    }

                    $sql = "UPDATE products SET " .

                        implode(", ", $asignaciones) .

                        ", version_catalogo =
                            version_catalogo + 1

                         WHERE corp_id = ?
                           AND id = ?
                           AND eliminado = 0
                           AND version_catalogo = ?";

                    $valores = array_values($campos);

                    $valores[] = $corp;
                    $valores[] = $id;
                    $valores[] = $version;

                    $stmt = $this->ejecutarSqlVenta(

                        $sql,

                        str_repeat(
                            "s",
                            count($valores)
                        ),

                        $valores

                    );

                    $afectados = $stmt->affected_rows;

                    $stmt->close();

                    if ($afectados !== 1) {

                        throw new UnexpectedValueException(
                            "No fue posible actualizar el producto."
                        );

                    }

                    $versionFinal = $version + 1;

                } else {

                    // CREAR PRODUCTO

                    $campos["corp_id"] = $corp;

                    $columnas = "`" .
                        implode(
                            "`,`",
                            array_keys($campos)
                        ) .
                        "`";

                    $marcas = implode(
                        ",",
                        array_fill(
                            0,
                            count($campos),
                            "?"
                        )
                    );

                    $stmt = $this->ejecutarSqlVenta(

                        "INSERT INTO products (
                            {$columnas}
                         ) VALUES (
                            {$marcas}
                         )",

                        str_repeat(
                            "s",
                            count($campos)
                        ),

                        array_values($campos)

                    );

                    $id = (int)$this->conn->insert_id;

                    $stmt->close();

                    if ($id <= 0) {

                        throw new RuntimeException(
                            "No fue posible obtener el ID del producto."
                        );

                    }

                    $versionFinal = 1;

                }


               // CONFIRMAR TRANSACCIÓN

$intentoCommit = true;

if (!$this->conn->commit()) {

    throw new RuntimeException(
        "No fue posible guardar el producto."
    );

}


// LIMPIAR FOTOGRAFÍA ANTERIOR

if (
    $anterior &&
    array_key_exists("image_path", $campos) &&
    ($anterior["image_path"] ?? "") !== $campos["image_path"]
) {

    $this->eliminarImagenProductoSinUso(
        $anterior["image_path"] ?? null
    );

}

                return [

                    "id" => $id,

                    "version_catalogo" => $versionFinal,

                    "tipo_producto" => $tipo,

                    "modo_precio" => $modo,

                    "material_id" => $material
                        ? (int)$material["id"]
                        : null,

                    "requiere_configuracion" =>
                        $modo === "ESPECIAL" &&
                        (
                            !$material ||
                            (int)$material["activo"] !== 1
                        )

                ];

            } catch (Throwable $e) {

                $this->conn->rollback();

                if ($rutaNueva !== null && !$intentoCommit) {

        $this->eliminarImagenProductoSinUso(
            $rutaNueva
        );

    }

                throw $e;

            }

        },

       "Producto guardado correctamente.",true

    );

    return $json;
}

public function eliminarProducto(array $data = []): array {

    $json = [];

    $json = $this->operacionProducto(

        function (string $corp) use ($data): array {

            $id = $this->enteroProducto(
                $data["id"] ?? 0,
                "id",
                1
            );

            $version = $this->enteroProducto(
                $data["version_catalogo"] ?? 0,
                "version_catalogo",
                1,
                4294967295
            );

            $producto = $this->filaCosteo(

                "SELECT id, name, stock, version_catalogo
                 FROM products
                 WHERE corp_id = ?
                   AND id = ?
                   AND eliminado = 0
                 LIMIT 1",

                [$corp, $id]

            );

            if (!$producto) {

                throw new OutOfBoundsException(
                    "El producto no existe o ya fue eliminado."
                );

            }

            if (
                (int)$producto["version_catalogo"] !==
                $version
            ) {

                throw new UnexpectedValueException(
                    "El producto fue modificado por otro usuario."
                );

            }

            if ($this->productoTieneExistencias($corp,$id)) {
                    throw new UnexpectedValueException(
                        "No puedes eliminar un producto con existencias."
                    );
                }

                if ($this->filaCosteo(
                    "SELECT operacion_id FROM almacen_movimientos
                     WHERE corp_id=? AND producto_id=? AND operacion_tipo=?
                     GROUP BY operacion_id,almacen_id,unidad
                     HAVING SUM(cantidad)<0 LIMIT 1",
                    [$corp,$id,self::OPERACION_INVENTARIO_VENTA]
                )) {
                    throw new UnexpectedValueException(
                        "El producto tiene salidas de venta que podrían requerir devolución."
                    );
                }

                // ELIMINACIÓN LÓGICA

            $stmt = $this->ejecutarSqlVenta(

                "UPDATE products

                 SET eliminado = 1,
                     version_catalogo = version_catalogo + 1

                 WHERE corp_id = ?
                   AND id = ?
                   AND version_catalogo = ?
                   AND eliminado = 0
                   AND NOT EXISTS (
    SELECT 1
    FROM almacen_movimientos am
    WHERE am.corp_id=products.corp_id
    AND am.producto_id=products.id
    GROUP BY am.almacen_id
    HAVING SUM(am.cantidad)<>0
)

                   AND NOT EXISTS (

                       SELECT 1
                       FROM materiales_costeo m

                       WHERE m.corp_id = products.corp_id
                         AND m.producto_id = products.id
                         AND m.eliminado = 0

                   )",

                "sii",

                [
                    $corp,
                    $id,
                    $version
                ]

            );

            $afectados = $stmt->affected_rows;

            $stmt->close();

            if ($afectados !== 1) {

                throw new UnexpectedValueException(
                    "El producto tiene un material relacionado, " .
                    "existencias o fue modificado."
                );

            }

            return [
                "id" => $id
            ];

        },

       "Producto eliminado correctamente.",true

    );

    return $json;
}

//almacen

private function bloquearAlmacen(bool $venta = false): string {
    if (!$this->conn) {
        throw new RuntimeException("No existe conexión con MySQL.");
    }

    if ($venta) {
        $tablas = [
            "sales","sale_items","receivables","account_moves",
            "cash_registers","cash_flows","cash_shifts",
            "account_settlements","refunds","refund_requests"
        ];
        $marcas = implode(",",array_fill(0,count($tablas),"?"));

        $motores = $this->filasCosteo(
            "SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($marcas)",
            $tablas
        );

        $encontradas = array_column($motores,"ENGINE","TABLE_NAME");

        foreach ($tablas as $tabla) {
            if (strcasecmp($encontradas[$tabla] ?? "","InnoDB") !== 0) {
                throw new RuntimeException(
                    "La tabla ".$tabla." requiere adaptar el guardado contable."
                );
            }
        }
    }

    $clave = "csm_almacen_v1";
    $r = $this->filaCosteo(
        "SELECT GET_LOCK(?,10) AS adquirido",[$clave]
    );

    if ((int)($r["adquirido"] ?? 0) !== 1) {
        throw new InvalidArgumentException(
            "El inventario está ocupado. Intenta nuevamente."
        );
    }

    return $clave;
}

private function conBloqueoAlmacen(callable $operacion) {
    $clave = $this->bloquearAlmacen();

    try {
        if (!$this->recuperarInventarioVentas($this->corpClientes())) {
            throw new UnexpectedValueException(
                "Hay movimientos de ventas pendientes de recuperar."
            );
        }

        return $operacion();
    } finally {
        $this->valeLiberar($clave);
    }
}

private function decimalAlmacen($valor): string {
    if (!is_string($valor) && !is_int($valor)) {
        throw new InvalidArgumentException("Cantidad de inventario inválida.");
    }

    $valor = trim((string)$valor);

    if (!preg_match('/^-?\d{1,12}(?:\.\d{1,8})?$/D',$valor)) {
        throw new InvalidArgumentException(
            "La cantidad de inventario está fuera del rango permitido."
        );
    }

    $negativo = substr($valor,0,1) === "-";
    $partes = explode(".",ltrim($valor,"-"),2);

    $entero = ltrim($partes[0],"0");
    $entero = $entero === "" ? "0" : $entero;

    $decimal = str_pad($partes[1] ?? "",8,"0");

    $cantidad = $entero.".".$decimal;

    return $negativo && $cantidad !== "0.00000000"
        ? "-".$cantidad : $cantidad;
}



private function cantidadBaseAlmacen(
    int $cantidad100,
    int $numerador,
    int $denominador
): string {

    if ($cantidad100 <= 0 || $cantidad100 > 10000000 ||
        $numerador <= 0 || $numerador > 4294967295 ||
        $denominador <= 0 || $denominador > 4294967295) {
        throw new InvalidArgumentException(
            "La equivalencia del material no es válida."
        );
    }

    $dividendo = $cantidad100 * $numerador;
    $divisor = 100 * $denominador;

    $entero = intdiv($dividendo,$divisor);
    $resto = $dividendo % $divisor;
    $decimal = 0;

    for ($i = 0; $i < 8; $i++) {
        $resto *= 10;
        $decimal = $decimal * 10 + intdiv($resto,$divisor);
        $resto %= $divisor;
    }

    if ($resto * 2 >= $divisor) $decimal++;

    if ($decimal === 100000000) {
        $entero++;
        $decimal = 0;
    }

    return $this->decimalAlmacen(
        $entero.".".str_pad((string)$decimal,8,"0",STR_PAD_LEFT)
    );
}

private function almacenPrincipal(string $corp): int {
    $almacenes = $this->filasCosteo(
        "SELECT id
         FROM almacenes
         WHERE corp_id=? AND principal=1
         AND activo=1 AND eliminado=0
         LIMIT 2",
        [$corp]
    );

    if (count($almacenes) !== 1) {
        throw new InvalidArgumentException(
            "Debe existir un único almacén principal activo."
        );
    }

    return (int)$almacenes[0]["id"];
}

private function validarAlmacen(string $corp, int $id): array {
    $almacen = $this->filaCosteo(
        "SELECT id,nombre,principal,sucursal_id
         FROM almacenes
         WHERE corp_id=? AND id=?
         AND activo=1 AND eliminado=0
         LIMIT 1",
        [$corp,$id]
    );

    if (!$almacen) {
        throw new OutOfBoundsException(
            "El almacén seleccionado no está disponible."
        );
    }

    return $almacen;
}

private function productoAlmacen(string $corp, int $id): array {
    $producto = $this->filaCosteo(
        "SELECT id,code,name,unit,tipo_producto,modo_precio
         FROM products
         WHERE corp_id=? AND id=? AND eliminado=0
         LIMIT 1",
        [$corp,$id]
    );

    if (!$producto) {
        throw new OutOfBoundsException("El producto no está disponible.");
    }

    if ($producto["tipo_producto"] !== "PRODUCTO") {
        throw new InvalidArgumentException(
            "Los servicios no manejan inventario."
        );
    }

    if (trim((string)$producto["unit"]) === "") {
        throw new InvalidArgumentException(
            "El producto no tiene una unidad configurada."
        );
    }

    return $producto;
}

private function stockAlmacen(
    string $corp,
    int $productoId,
    ?int $almacenId = null
): string {

    $sql = "SELECT COALESCE(SUM(cantidad),0) AS stock
            FROM almacen_movimientos
            WHERE corp_id=? AND producto_id=?";

    $params = [$corp,$productoId];

    if ($almacenId !== null) {
        $sql .= " AND almacen_id=?";
        $params[] = $almacenId;
    }

    $r = $this->filaCosteo($sql,$params);

    return (string)($r["stock"] ?? "0.00000000");
}

private function productoTieneExistencias(
    string $corp,
    int $productoId
): bool {

    return $this->filaCosteo(
        "SELECT almacen_id
         FROM almacen_movimientos
         WHERE corp_id=? AND producto_id=?
         GROUP BY almacen_id
         HAVING SUM(cantidad)<>0
         LIMIT 1",
        [$corp,$productoId]
    ) !== null;
}

private function sincronizarExistenciasAlmacen(
    string $corp,
    int $almacenId,
    int $productoId
): string {

    $stock = $this->decimalAlmacen(
        $this->stockAlmacen($corp,$productoId,$almacenId)
    );

    $this->ejecutarSqlVenta(
        "INSERT INTO almacen_existencias
         (corp_id,almacen_id,producto_id,stock)
         VALUES (?,?,?,?)
         ON DUPLICATE KEY UPDATE stock=VALUES(stock)",
        "siis",
        [$corp,$almacenId,$productoId,$stock]
    )->close();

    return $stock;
}

private function registrarMovimientoAlmacen(
    string $corp,
    int $almacenId,
    int $productoId,
    int $tipo,
    int $operacionTipo,
    ?int $operacionId,
    ?int $detalleId,
    string $cantidad,
    string $unidad,
    string $solicitud,
    int $usuarioId,
    string $observaciones = ""
): array {

    $cantidad = $this->decimalAlmacen($cantidad);
    $negativo = substr($cantidad,0,1) === "-";

    $bloqueo = $this->filaCosteo("SELECT IS_USED_LOCK(?) = CONNECTION_ID() AS adquirido", ["csm_almacen_v1"]);

    if ((int)($bloqueo["adquirido"] ?? 0) !== 1) {
        throw new RuntimeException("El movimiento requiere el bloqueo de almacén.");
    }

    if ($almacenId <= 0 || $productoId <= 0 ||
        !in_array($tipo,[1,2,3,4,5,6,7,8,9],true) ||
        $operacionTipo < 1 || $operacionTipo > 255 ||
        $cantidad === "0.00000000") {
        throw new InvalidArgumentException(
            "Movimiento de inventario inválido."
        );
    }

    if ((in_array($tipo,[1,2,6,7],true) && $negativo) ||
        (in_array($tipo,[3,5,8,9],true) && !$negativo)) {
        throw new InvalidArgumentException(
            "La cantidad no corresponde al tipo de movimiento."
        );
    }

    if (!preg_match('/^[a-f0-9]{32}$/D',$solicitud) ||
        $unidad === "" || strlen($unidad) > 40 ||
        strlen($observaciones) > 255) {
        throw new InvalidArgumentException(
            "Los datos del movimiento no son válidos."
        );
    }

    // VERIFICAR SOLICITUD DUPLICADA

    $anterior = $this->filaCosteo(
        "SELECT *
         FROM almacen_movimientos
         WHERE corp_id=? AND solicitud_id=?
         LIMIT 1",
        [$corp,$solicitud]
    );

    if ($anterior) {

        if ((int)$anterior["almacen_id"] !== $almacenId ||
            (int)$anterior["producto_id"] !== $productoId ||
            (int)$anterior["tipo"] !== $tipo ||
            (int)$anterior["operacion_tipo"] !== $operacionTipo ||
            (string)$anterior["operacion_id"] !== (string)$operacionId ||
            (string)$anterior["operacion_detalle_id"] !== (string)$detalleId ||
            $this->decimalAlmacen($anterior["cantidad"]) !== $cantidad ||
            $anterior["unidad"] !== $unidad ||
            (string)$anterior["observaciones"] !== $observaciones) {

            throw new UnexpectedValueException(
                "La solicitud corresponde a otro movimiento."
            );
        }

        $stock = $this->sincronizarExistenciasAlmacen(
            $corp,$almacenId,$productoId
        );

        return [
            "id"=>(int)$anterior["id"],
            "stock_anterior"=>$anterior["stock_anterior"],
            "cantidad"=>$cantidad,
            "stock"=>$stock,
            "duplicado"=>true
        ];
    }

    // CALCULAR EL SALDO

    $calculo = $this->filaCosteo(
        "SELECT COALESCE(SUM(cantidad),0) AS anterior,
                COALESCE(SUM(cantidad),0)
                + CAST(? AS DECIMAL(20,8)) AS nuevo
         FROM almacen_movimientos
         WHERE corp_id=? AND almacen_id=? AND producto_id=?",
        [$cantidad,$corp,$almacenId,$productoId]
    );

    $stockAnterior = $this->decimalAlmacen(
        (string)$calculo["anterior"]
    );

    $stockNuevo = $this->decimalAlmacen(
        (string)$calculo["nuevo"]
    );

    if ($operacionTipo === self::OPERACION_INVENTARIO_VENTA &&
        $negativo && substr($stockNuevo,0,1) === "-") {
        throw new InvalidArgumentException(
            "Las existencias disponibles no son suficientes."
        );
    }

    // REGISTRAR MOVIMIENTO

    $stmt = $this->ejecutarSqlVenta(
        "INSERT INTO almacen_movimientos
         (corp_id,almacen_id,producto_id,tipo,
          operacion_tipo,operacion_id,operacion_detalle_id,
          cantidad,stock_anterior,stock_resultante,
          unidad,solicitud_id,observaciones,usuario_id)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
        str_repeat("s",14),
        [
            $corp,$almacenId,$productoId,$tipo,
            $operacionTipo,$operacionId,$detalleId,
            $cantidad,$stockAnterior,$stockNuevo,
            $unidad,$solicitud,$observaciones,$usuarioId
        ]
    );

    $movimientoId = (int)$this->conn->insert_id;
    $stmt->close();

    // SINCRONIZAR EXISTENCIAS

    $stock = $this->sincronizarExistenciasAlmacen(
        $corp,$almacenId,$productoId
    );

    return [
        "id"=>$movimientoId,
        "stock_anterior"=>$stockAnterior,
        "cantidad"=>$cantidad,
        "stock"=>$stock,
        "duplicado"=>false
    ];
}

private function calcularDecimalAlmacen(
    string $a, string $b, bool $restar = false
): string {
    $operador = $restar ? "-" : "+";

    $r = $this->filaCosteo(
        "SELECT CAST(? AS DECIMAL(30,8)) ".$operador."
                CAST(? AS DECIMAL(30,8)) AS cantidad",
        [$this->decimalAlmacen($a), $this->decimalAlmacen($b)]
    );

    return $this->decimalAlmacen((string)$r["cantidad"]);
}

private function prepararInventarioVenta(
    string $corp, array $items, ?array $anterior = null
): array {
    $cero = "0.00000000";
    $productos = [];
    $previos = $anterior["productos"] ?? [];
    $almacenId = (int)($anterior["almacen_id"] ?? 0);

    // AGRUPAR PRODUCTOS EN SU UNIDAD BASE

    foreach ($items as $item) {
        $productoId = (int)($item["producto_id"] ?? 0);

        if ($productoId <= 0 || (int)$item["es_flete"] === 1) continue;

        $detalle = $item["detalle_comercial"];

        if (($detalle["tipo_producto"] ?? "") === "SERVICIO") continue;

        $producto = $this->productoAlmacen($corp,$productoId);
        $unidad = trim((string)$producto["unit"]);

        if ($unidad !== ($detalle["unidad_base"] ?? "")) {
            throw new InvalidArgumentException(
                "Cambió la unidad de inventario de ".$producto["name"]."."
            );
        }

        $cantidad = !empty($detalle["especial"])
            ? $this->decimalAlmacen(
                $detalle["cantidad_base_inventario"] ?? ""
            )
            : $this->decimalAlmacen(
                $item["cantidad"]
            );

        if ($cantidad === $cero || substr($cantidad,0,1) === "-") {
            throw new InvalidArgumentException(
                "Cantidad de inventario inválida para ".$producto["name"]."."
            );
        }

        if (isset($productos[$productoId])) {
            $cantidad = $this->calcularDecimalAlmacen(
                $productos[$productoId]["cantidad"],$cantidad
            );
        }

        $productos[$productoId] = [
            "unidad"=>$unidad,
            "cantidad"=>$cantidad
        ];
    }

    // UTILIZAR EL ALMACÉN ORIGINAL O EL PRINCIPAL

    if ($almacenId === 0 && $productos) {
        $almacenId = $this->almacenPrincipal($corp);
    }

    if ($productos || $previos) {
        $this->validarAlmacen($corp,$almacenId);
    }

    $ids = array_unique(
        array_merge(array_keys($previos),array_keys($productos))
    );

    sort($ids,SORT_NUMERIC);
    $movimientos = [];

    // CALCULAR LA DIFERENCIA DE EXISTENCIAS

    foreach ($ids as $productoId) {
        $previo = $previos[$productoId] ?? null;
        $nuevo = $productos[$productoId] ?? null;

        $producto = $this->productoAlmacen($corp,(int)$productoId);
        $unidad = trim((string)$producto["unit"]);

        if (($previo && $previo["unidad"] !== $unidad) ||
            ($nuevo && $nuevo["unidad"] !== $unidad)) {
            throw new InvalidArgumentException(
                "Cambió la unidad de ".$producto["name"]."."
            );
        }

        $diferencia = $this->calcularDecimalAlmacen(
            $previo["cantidad"] ?? $cero,
            $nuevo["cantidad"] ?? $cero,
            true
        );

        if ($diferencia === $cero) continue;

        $stock = $this->decimalAlmacen(
            $this->stockAlmacen($corp,(int)$productoId,$almacenId)
        );

        $stockNuevo = $this->calcularDecimalAlmacen(
            $stock,$diferencia
        );

        if (substr($diferencia,0,1) === "-" &&
            substr($stockNuevo,0,1) === "-") {
            throw new InvalidArgumentException(
                "Stock insuficiente de ".$producto["name"].
                ". Disponible: ".$stock." ".$unidad."."
            );
        }

        $movimientos[] = [
            "producto_id"=>(int)$productoId,
            "tipo"=>$anterior === null ? 3 : 4,
            "cantidad"=>$diferencia,
            "unidad"=>$unidad,
            "solicitud_id"=>bin2hex(random_bytes(16))
        ];
    }

    return [
        "version"=>1,
        "almacen_id"=>$almacenId,
        "usuario_id"=>$this->usuarioOperador,
        "edicion"=>$anterior !== null,
        "productos"=>$productos,
        "movimientos"=>$movimientos
    ];
}

private function verificarInventarioVenta(
    string $corp, int $idVenta, array $plan
): void {
    $productos = $plan["productos"];
    $almacenId = (int)$plan["almacen_id"];

    $movimientos = $this->filasCosteo(
        "SELECT almacen_id,producto_id,unidad,SUM(cantidad) AS neto
         FROM almacen_movimientos
         WHERE corp_id=? AND operacion_tipo=? AND operacion_id=?
         GROUP BY almacen_id,producto_id,unidad
         HAVING SUM(cantidad)<>0",
        [$corp,self::OPERACION_INVENTARIO_VENTA,$idVenta]
    );

    $verificados = [];

    foreach ($movimientos as $m) {
        $productoId = (int)$m["producto_id"];
        $producto = $productos[$productoId] ?? null;

        if (!$producto || isset($verificados[$productoId]) ||
            (int)$m["almacen_id"] !== $almacenId ||
            $m["unidad"] !== $producto["unidad"] ||
            $this->decimalAlmacen($m["neto"]) !==
                "-".$this->decimalAlmacen($producto["cantidad"])) {
            throw new RuntimeException(
                "El historial de inventario no coincide con la venta ".$idVenta."."
            );
        }

        $verificados[$productoId] = true;
    }

    if (count($verificados) !== count($productos)) {
        throw new RuntimeException(
            "Faltan movimientos de inventario de la venta ".$idVenta."."
        );
    }
}

private function guardarPlanInventarioVenta(
    string $corp, int $idVenta, array $plan
): void {
    $json = json_encode(
        $plan,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );

    $stmt = $this->ejecutarSqlVenta(
       "UPDATE sales
 SET inventario_estado=1,
     inventario_plan=?
 WHERE corp_id=?
   AND id=?
   AND inventario_omitido=0",
        "ssi",[$json,$corp,$idVenta]
    );

    $afectados = $stmt->affected_rows;
    $stmt->close();

    if ($afectados !== 1) {
        throw new RuntimeException("No fue posible guardar el plan de inventario.");
    }
}

private function recuperarInventarioVentas(string $corp): bool {
    try {
    $ventas = $this->filasCosteo(
        "SELECT id,
        ticket_barcode,
        inventario_plan,
        inventario_omitido
 FROM sales
 WHERE corp_id=?
   AND inventario_estado=1
 ORDER BY id ASC",
        [$corp]
    );

    foreach ($ventas as $venta) {
        $idVenta = (int)$venta["id"];
            if ((int)$venta["inventario_omitido"] === 1) {

        throw new RuntimeException(
            "La venta histórica " .
            $idVenta .
            " tiene un estado de inventario inconsistente."
        );

    }
        $plan = json_decode($venta["inventario_plan"] ?? "",true);

        if (!is_array($plan) ||
            ($plan["version"] ?? 0) !== 1 ||
            !isset($plan["almacen_id"],$plan["productos"],
                   $plan["movimientos"],$plan["usuario_id"],$plan["edicion"]) ||
            !is_array($plan["productos"]) ||
            !is_array($plan["movimientos"])) {
            throw new RuntimeException(
                "Plan de inventario inválido en la venta ".$idVenta."."
            );
        }

        $almacenId = (int)$plan["almacen_id"];
        $observaciones = !empty($plan["cancelacion"]) ? "Cancelación de venta " : (!empty($plan["edicion"]) ? "Edición de venta " : "Venta ");
        $observaciones .= $venta["ticket_barcode"];

        foreach ($plan["movimientos"] as $m) {
            $this->registrarMovimientoAlmacen(
                $corp,
                $almacenId,
                (int)$m["producto_id"],
                (int)$m["tipo"],
                self::OPERACION_INVENTARIO_VENTA,
                $idVenta,
                null,
                $m["cantidad"],
                $m["unidad"],
                $m["solicitud_id"],
                (int)$plan["usuario_id"],
                $observaciones
            );
        }

        $this->verificarInventarioVenta($corp,$idVenta,$plan);

        $stmt = $this->ejecutarSqlVenta(
            "UPDATE sales SET inventario_estado=2
             WHERE corp_id=? AND id=? AND inventario_estado=1",
            "si",[$corp,$idVenta]
        );

        $afectados = $stmt->affected_rows;
        $stmt->close();

        if ($afectados !== 1) {
            throw new RuntimeException(
                "No fue posible confirmar el inventario de la venta ".$idVenta."."
            );
        }
    }

    return true;

    } catch (Throwable $e) {
        error_log("Inventario pendiente: ".$e->getMessage());
        return false;
    }
}

public function getAlmacenes(array $data = []): array {

    return $this->operacionProducto(function(string $corp): array {

        return $this->filasCosteo(
            "SELECT id,nombre,descripcion,sucursal_id,principal,activo
             FROM almacenes
             WHERE corp_id=? AND eliminado=0 AND activo=1
             ORDER BY principal DESC,nombre,id",
            [$corp]
        );

    },"Almacenes consultados correctamente.");

}

public function getInventarioAlmacen(array $data = []): array {

    return $this->operacionProducto(function(string $corp) use ($data): array {

        $id = $this->idCosteo(
            $data + ["almacen_id"=>0],"almacen_id",true
        );

        $id = $id ?: $this->almacenPrincipal($corp);
        $almacen = $this->validarAlmacen($corp,$id);
        $buscar = $this->textoVenta($data,"buscar",100);

        $pagina = $this->enteroProducto(
            $data["pagina"] ?? 1,"pagina",1,100000
        );

        $limite = $this->enteroProducto(
            $data["limite"] ?? 25,"limite",1,100
        );

        $categoriaId = $this->idCosteo(
            $data + ["categoria_id"=>0],"categoria_id",true
        );

        $where = " WHERE p.corp_id=?
            AND p.eliminado=0
            AND p.tipo_producto='PRODUCTO'";

        $params = [$corp];

        if ($buscar !== "") {

            $patron = "%".str_replace(
                ["!","%","_"],["!!","!%","!_"],$buscar
            )."%";

            $where .= " AND (
                p.name LIKE ? ESCAPE '!'
                OR p.code LIKE ? ESCAPE '!'
                OR p.barcode LIKE ? ESCAPE '!'
            )";

            array_push($params,$patron,$patron,$patron);
        }

        if ($categoriaId > 0) {
            $where .= " AND p.categoria_id=?";
            $params[] = $categoriaId;
        }

        $total = (int)$this->filaCosteo(
            "SELECT COUNT(*) AS total
             FROM products p".$where,
            $params
        )["total"];

        $paginas = max(1,(int)ceil($total/$limite));
        $pagina = min($pagina,$paginas);
        $offset = ($pagina-1)*$limite;

        $stmt = $this->ejecutarSqlVenta(
            "SELECT
                p.id,p.code,p.name,p.unit,p.barcode,
                p.image_path,p.categoria_id,p.modo_precio,

                COALESCE(c.nombre,p.classification) AS categoria_nombre,

                (
                    SELECT COALESCE(SUM(m.cantidad),0)
                    FROM almacen_movimientos m
                    WHERE m.corp_id=p.corp_id
                    AND m.producto_id=p.id
                    AND m.almacen_id=?
                ) AS stock,

                COALESCE(e.stock_minimo,p.min_stock,0) AS stock_minimo,
                COALESCE(e.stock_maximo,p.max_stock,0) AS stock_maximo

             FROM products p

             LEFT JOIN categorias c
                ON c.corp_id=p.corp_id
                AND c.id=p.categoria_id
                AND c.tipo=1 AND c.eliminado=0

             LEFT JOIN almacen_existencias e
                ON e.corp_id=p.corp_id
                AND e.producto_id=p.id
                AND e.almacen_id=?

             ".$where."

             ORDER BY p.name,p.id
             LIMIT ? OFFSET ?",

            "ii".str_repeat("s",count($params))."ii",

            array_merge(
                [$id,$id],$params,[$limite,$offset]
            )
        );

        $productos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return [
            "almacen"=>$almacen,
            "productos"=>$productos,
            "total"=>$total,
            "pagina"=>$pagina,
            "paginas"=>$paginas,
            "limite"=>$limite
        ];

    },"Inventario consultado correctamente.");

}

public function getMovimientosAlmacen(array $data = []): array {

    return $this->operacionProducto(function(string $corp) use ($data): array {

        $almacenId = $this->idCosteo(
            $data + ["almacen_id"=>0],"almacen_id",true
        );

        $productoId = $this->idCosteo(
            $data + ["producto_id"=>0],"producto_id",true
        );

        $tipo = $this->enteroProducto(
            $data["tipo"] ?? 0,"tipo",0,255
        );

        $pagina = $this->enteroProducto(
            $data["pagina"] ?? 1,"pagina",1,100000
        );

        $limite = $this->enteroProducto(
            $data["limite"] ?? 25,"limite",1,100
        );

        $where = " WHERE m.corp_id=?";
        $params = [$corp];

        if ($almacenId > 0) {
            $where .= " AND m.almacen_id=?";
            $params[] = $almacenId;
        }

        if ($productoId > 0) {
            $where .= " AND m.producto_id=?";
            $params[] = $productoId;
        }

        if ($tipo > 0) {
            $where .= " AND m.tipo=?";
            $params[] = $tipo;
        }

        $total = (int)$this->filaCosteo(
            "SELECT COUNT(*) AS total
             FROM almacen_movimientos m".$where,
            $params
        )["total"];

        $paginas = max(1,(int)ceil($total/$limite));
        $pagina = min($pagina,$paginas);
        $offset = ($pagina-1)*$limite;

        $stmt = $this->ejecutarSqlVenta(
            "SELECT
                m.id,m.almacen_id,m.producto_id,
                m.tipo,m.operacion_tipo,
                m.operacion_id,m.operacion_detalle_id,
                m.cantidad,m.stock_anterior,m.stock_resultante,
                m.unidad,m.observaciones,m.usuario_id,m.fecha_alta,
                p.code,p.name AS producto,p.image_path,
                a.nombre AS almacen

             FROM almacen_movimientos m

             LEFT JOIN products p
                ON p.corp_id=m.corp_id
                AND p.id=m.producto_id

             LEFT JOIN almacenes a
                ON a.corp_id=m.corp_id
                AND a.id=m.almacen_id

             ".$where."

             ORDER BY m.id DESC
             LIMIT ? OFFSET ?",

            str_repeat("s",count($params))."ii",
            array_merge($params,[$limite,$offset])
        );

        $movimientos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return [
            "movimientos"=>$movimientos,
            "total"=>$total,
            "pagina"=>$pagina,
            "paginas"=>$paginas,
            "limite"=>$limite
        ];

    },"Movimientos consultados correctamente.");

}

public function guardarMovimientoAlmacen(array $data = []): array {

    return $this->operacionProducto(
        fn(string $corp): array => $this->aplicarMovimientoAlmacen($corp,$data),
        "Movimiento de inventario registrado correctamente.",
        true
    );

}

private function aplicarMovimientoAlmacen(string $corp, array $data): array {

    $productoId = $this->idCosteo($data,"producto_id");
    $almacenId = $this->idCosteo($data,"almacen_id");
    $modo = $this->textoVenta($data,"modo",20);
    $unidad = $this->textoVenta($data,"unidad",40);
    $solicitud = $this->textoVenta($data,"solicitud_id",32);

    if (!preg_match('/^[a-f0-9]{32}$/D',$solicitud)) {
        throw new InvalidArgumentException(
            "Identificador de solicitud inválido."
        );
    }

    $operacionTipo = 6;

    switch ($modo) {

        case "ENTRADA":
            $tipo = 2;
            break;

        case "AJUSTE":
            $tipo = 4;
            break;

        case "MERMA":
            $tipo = 9;
            $operacionTipo = 9;
            break;

        default:
            throw new InvalidArgumentException(
                "Operación de almacén no permitida."
            );
    }

    $observaciones = $this->textoProducto($data,"observaciones",255);

    if ($observaciones === null) {
        throw new InvalidArgumentException(
            "Indica el motivo del movimiento."
        );
    }

    $stockEsperado = array_key_exists("stock_esperado",$data)
        ? $this->decimalAlmacen($data["stock_esperado"])
        : null;

    if ($modo === "AJUSTE") {

        if ($stockEsperado === null) {
            throw new InvalidArgumentException(
                "No se recibió la existencia original."
            );
        }

        $stockNuevo = $this->decimalAlmacen($data["stock_nuevo"] ?? "");

        if (substr($stockNuevo,0,1) === "-") {
            throw new InvalidArgumentException(
                "El nuevo inventario no puede ser negativo."
            );
        }

        $cantidad = $this->calcularDecimalAlmacen(
            $stockNuevo,$stockEsperado,true
        );

        if ($cantidad === "0.00000000") {
            throw new InvalidArgumentException(
                "No existen cambios en el inventario."
            );
        }

    } else {

        $cantidad = $this->decimalAlmacen($data["cantidad"] ?? "");
    }

    // VERIFICAR SOLICITUD PREVIA

    $anterior = $this->filaCosteo(
        "SELECT id,stock_anterior,stock_resultante
         FROM almacen_movimientos
         WHERE corp_id=? AND solicitud_id=?
         LIMIT 1",
        [$corp,$solicitud]
    );

    if ($anterior && $modo === "AJUSTE") {

        if ($this->decimalAlmacen($anterior["stock_anterior"]) !== $stockEsperado ||
            $this->decimalAlmacen($anterior["stock_resultante"]) !== $stockNuevo) {

            throw new UnexpectedValueException(
                "La solicitud corresponde a otro ajuste de inventario."
            );
        }
    }

    // VALIDAR EXISTENCIAS ACTUALES

    if (!$anterior) {

        $this->validarAlmacen($corp,$almacenId);

        $producto = $this->productoAlmacen($corp,$productoId);

        if ($unidad !== trim((string)$producto["unit"])) {
            throw new UnexpectedValueException(
                "La unidad del producto cambió. Actualiza su información."
            );
        }

        if ($stockEsperado !== null &&
            $stockEsperado !== $this->decimalAlmacen(
                $this->stockAlmacen($corp,$productoId,$almacenId)
            )) {

            throw new UnexpectedValueException(
                "Las existencias cambiaron. Consulta nuevamente el producto."
            );
        }
    }

    return $this->registrarMovimientoAlmacen(
        $corp,$almacenId,$productoId,$tipo,
        $operacionTipo,null,null,$cantidad,$unidad,
        $solicitud,$this->usuarioOperador,$observaciones
    );

}

public function guardarAjustesAlmacen(array $data = []): array {

    return $this->operacionProducto(function(string $corp) use ($data): array {

        $almacenId = $this->idCosteo($data,"almacen_id");
        $motivo = $this->textoProducto($data,"observaciones",255);

        if ($motivo === null) {
            throw new InvalidArgumentException(
                "Indica el motivo de los ajustes."
            );
        }

        $json = $data["items"] ?? "";

        if (!is_string($json) || strlen($json) > 65536) {
            throw new InvalidArgumentException(
                "Los ajustes recibidos no son válidos."
            );
        }

        $items = json_decode($json,true,16,JSON_THROW_ON_ERROR);

        if (!is_array($items) || !array_is_list($items) ||
            count($items) < 1 || count($items) > 25) {

            throw new InvalidArgumentException(
                "Debes enviar entre 1 y 25 ajustes por solicitud."
            );
        }

        $productos = [];
        $solicitudes = [];
        $movimientos = [];

        // VALIDAR ESTRUCTURA DEL BLOQUE

        foreach ($items as $item) {

            if (!is_array($item)) {
                throw new InvalidArgumentException("Ajuste inválido.");
            }

            $id = $this->idCosteo($item,"producto_id");
            $solicitud = $this->textoVenta($item,"solicitud_id",32);

            if (isset($productos[$id]) || isset($solicitudes[$solicitud]) ||
                !preg_match('/^[a-f0-9]{32}$/D',$solicitud)) {

                throw new InvalidArgumentException(
                    "Existen productos o solicitudes duplicadas o inválidas."
                );
            }

            $productos[$id] = true;
            $solicitudes[$solicitud] = true;

            $movimientos[] = [
                "almacen_id"=>$almacenId,
                "producto_id"=>$id,
                "modo"=>"AJUSTE",
                "unidad"=>$item["unidad"] ?? "",
                "stock_esperado"=>$item["stock_esperado"] ?? "",
                "stock_nuevo"=>$item["stock_nuevo"] ?? "",
                "solicitud_id"=>$solicitud,
                "observaciones"=>$motivo
            ];

        }

        // APLICAR LOS AJUSTES

        $resultados = [];

        foreach ($movimientos as $movimiento) {

            $resultado = [
                "producto_id"=>$movimiento["producto_id"],
                "solicitud_id"=>$movimiento["solicitud_id"]
            ];

            try {

                $r = $this->aplicarMovimientoAlmacen($corp,$movimiento);

                $resultado["ok"] = true;
                $resultado["id"] = $r["id"];
                $resultado["stock"] = $r["stock"];
                $resultado["duplicado"] = $r["duplicado"];

            } catch (InvalidArgumentException |
                     OutOfBoundsException |
                     UnexpectedValueException $e) {

                $resultado["ok"] = false;
                $resultado["mensaje"] = $e->getMessage();

            }

            $resultados[] = $resultado;

        }

        return ["movimientos"=>$resultados];

    },"Ajustes de inventario procesados correctamente.",true);

}

private function cargarCotizacion(string $corp, int $id): array {
    $fila = $this->filaCosteo(
        "SELECT q.*,
                CONCAT_WS(' ',c.nombre,c.apellido) AS cliente,
                c.razon_social, c.rfc,
                CONCAT_WS(' ',v.nombre,v.apellidos) AS vendedor
         FROM cotizaciones q
         LEFT JOIN clientes c
            ON c.corp_id=q.corp_id AND c.id=q.cliente_id
         LEFT JOIN colaboradores v
            ON v.corp_id=q.corp_id AND v.id=q.vendedor_id
         WHERE q.corp_id=? AND q.id=? AND q.eliminado=0
         LIMIT 1",
        [$corp, $id]
    );

    if (!$fila) {
        throw new OutOfBoundsException("No se encontró la cotización.");
    }

    $items = [];
    $cantidad = null;

    foreach ([
        "id_producto", "origen_producto", "codigo_producto",
        "producto", "descripcion_producto", "tipo_producto",
        "modo_precio", "tipos_precio", "id_presentacion",
        "cantidad", "unidad", "cantidad_base", "unidad_base",
        "costo_unitario", "precio", "monto_descuento_producto",
        "concepto_descuento", "importe_producto",
        "clave_prod_serv_sat", "clave_unidad_sat",
        "objeto_impuesto_sat", "porcentaje_iva",
        "monto_iva_producto", "iva_incluido",
        "detalle_comercial", "es_flete"
    ] as $campo) {
        if (!array_key_exists($campo, $fila)) {
            throw new RuntimeException("Falta la columna " . $campo . ".");
        }

        $valores = str_getcsv((string)$fila[$campo], ",", '"', "");

        $cantidad ??= count($valores);

        if (count($valores) !== $cantidad || $cantidad < 1 || $cantidad > 200) {
            throw new RuntimeException("Las partidas de la cotización no son válidas.");
        }

        foreach ($valores as $i => $valor) {
            if ($campo === "detalle_comercial") {
                $valor = json_decode((string)$valor, true, 32, JSON_THROW_ON_ERROR);

                if (!is_array($valor)) {
                    throw new RuntimeException("Detalle comercial inválido.");
                }
            } elseif (in_array($campo, [
                "id_producto", "id_presentacion", "tipos_precio", "es_flete"
            ], true)) {
                $valor = $valor === "" || $valor === null ? null : (int)$valor;
            } else {
                $valor = (string)$valor;
            }

            $items[$i][$campo] = $valor;
        }

        unset($fila[$campo]);
    }

    $fila["items_edicion"] = [];

    foreach ($items as &$item) {
        $item["product_id"] = $item["id_producto"];
        $item["nombre"] = $item["producto"];
        $item["codigo"] = $item["codigo_producto"];

        if (!$item["es_flete"]) {
            $fila["items_edicion"][] = $item["detalle_comercial"]["entrada"];
        }
    }

    unset($item);

    $contexto = $items[0]["detalle_comercial"]["contexto_cotizacion"] ?? [];

    $fila["items"] = $items;
    $fila["tipo_precio_manual"] = (int)($contexto["tipo_precio_manual"] ?? 0);
    $fila["entrega_libre"] = (int)($contexto["entrega_libre"] ?? 0);
    $fila["id"] = (int)$fila["id"];
    $fila["version"] = (int)$fila["version"];
    $fila["folio"] = "COT-" . str_pad((string)$id, 8, "0", STR_PAD_LEFT);

    $fila["estado_visual"] = $fila["estado"] === "PENDIENTE" &&
        $fila["fecha_vencimiento"] < date("Y-m-d")
        ? "VENCIDA" : $fila["estado"];

    $fila["puede_editar"] = in_array(
        $fila["estado"], ["BORRADOR", "PENDIENTE"], true
    ) && $fila["pedido_id"] === null && $fila["venta_id"] === null;

    unset($fila["huella"], $fila["solicitud_id"]);

    return $fila;
}

public function getCotizaciones(array $data = []): array {
    return $this->operacionProducto(function (string $corp) use ($data): array {
        $buscar = $this->textoProducto($data, "buscar", 100) ?? "";
        $estado = $this->textoProducto($data, "estado", 20) ?? "TODAS";
        $inicio = $this->datoFechaTasa($data, "inicio");
        $fin = $this->datoFechaTasa($data, "fin");

        $cliente = $this->enteroProducto($data["cliente_id"] ?? 0, "cliente_id");
        $pagina = $this->enteroProducto($data["pagina"] ?? 1, "pagina", 1, 100000);
        $limite = $this->enteroProducto($data["limite"] ?? 25, "limite", 1, 100);

        if (!in_array($estado, [
            "TODAS", "BORRADOR", "PENDIENTE", "ACEPTADA",
            "RECHAZADA", "CANCELADA", "CONVERTIDA", "VENCIDA"
        ], true)) {
            throw new InvalidArgumentException("Selecciona un estado válido.");
        }

        if ($inicio && $fin && $inicio > $fin) {
            throw new InvalidArgumentException("Revisa el periodo seleccionado.");
        }

        $hoy = date("Y-m-d");

        $from = " FROM cotizaciones q
                  LEFT JOIN clientes c
                    ON c.corp_id=q.corp_id AND c.id=q.cliente_id
                  LEFT JOIN colaboradores v
                    ON v.corp_id=q.corp_id AND v.id=q.vendedor_id";

        $where = " WHERE q.corp_id=? AND q.eliminado=0";
        $params = [$corp];

        if ($estado === "VENCIDA") {
            $where .= " AND q.estado='PENDIENTE' AND q.fecha_vencimiento<?";
            $params[] = $hoy;
        } elseif ($estado !== "TODAS") {
            $where .= " AND q.estado=?";
            $params[] = $estado;

            if ($estado === "PENDIENTE") {
                $where .= " AND q.fecha_vencimiento>=?";
                $params[] = $hoy;
            }
        }

        if ($cliente > 0) {
            $where .= " AND q.cliente_id=?";
            $params[] = $cliente;
        }

        if ($inicio) {
            $where .= " AND q.fecha_alta>=?";
            $params[] = $inicio . " 00:00:00";
        }

        if ($fin) {
            $where .= " AND q.fecha_alta<=?";
            $params[] = $fin . " 23:59:59";
        }

        if ($buscar !== "") {
            $patron = "%" . str_replace(
                ["!", "%", "_"], ["!!", "!%", "!_"], $buscar
            ) . "%";

            $where .= " AND (
                CONCAT('COT-',LPAD(q.id,8,'0')) LIKE ? ESCAPE '!'
                OR CAST(q.id AS CHAR) LIKE ? ESCAPE '!'
                OR CONCAT_WS(' ',c.nombre,c.apellido) LIKE ? ESCAPE '!'
                OR c.razon_social LIKE ? ESCAPE '!'
                OR q.titulo LIKE ? ESCAPE '!'
                OR q.referencia LIKE ? ESCAPE '!'
                OR CONCAT_WS(' ',v.nombre,v.apellidos) LIKE ? ESCAPE '!'
            )";

            $params = array_merge($params, array_fill(0, 7, $patron));
        }

        $total = (int)$this->filaCosteo(
            "SELECT COUNT(*) AS total" . $from . $where, $params
        )["total"];

        $paginas = max(1, (int)ceil($total / $limite));
        $pagina = min($pagina, $paginas);
        $offset = ($pagina - 1) * $limite;

        $stmt = $this->ejecutarSqlVenta(
            "SELECT q.id, q.cliente_id, q.vendedor_id, q.titulo,
                    q.referencia, q.moneda, q.total, q.estado,
                    q.pedido_id, q.venta_id, q.version,
                    q.fecha_alta, q.fecha_edicion, q.fecha_emision,
                    q.fecha_vencimiento,
                    CONCAT_WS(' ',c.nombre,c.apellido) AS cliente,
                    CONCAT_WS(' ',v.nombre,v.apellidos) AS vendedor" .
            $from . $where .
            " ORDER BY q.fecha_alta DESC, q.id DESC LIMIT ? OFFSET ?",
            str_repeat("s", count($params)) . "ii",
            array_merge($params, [$limite, $offset])
        );

        $cotizaciones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($cotizaciones as &$fila) {
            $fila["id"] = (int)$fila["id"];
            $fila["version"] = (int)$fila["version"];
            $fila["folio"] = "COT-" . str_pad((string)$fila["id"], 8, "0", STR_PAD_LEFT);

            $fila["estado_visual"] = $fila["estado"] === "PENDIENTE" &&
                $fila["fecha_vencimiento"] < $hoy
                ? "VENCIDA" : $fila["estado"];
        }

        unset($fila);

        return compact("cotizaciones", "total", "pagina", "paginas", "limite");

    }, "Cotizaciones consultadas correctamente.",
        requiereAdmin: false, modulo: "Cotizaciones"
    );
}

public function getCotizacion(array $data = []): array {
    return $this->operacionProducto(function (string $corp) use ($data): array {
        $id = $this->enteroProducto($data["id"] ?? 0, "id", 1);

        return $this->cargarCotizacion($corp, $id);

    }, "Cotización consultada correctamente.",
        requiereAdmin: false, modulo: "Cotizaciones"
    );
}

private function prepararCotizacion(string $corp, array $datos): array {
    $cliente = $this->enteroProducto($datos["cliente_id"] ?? 0, "cliente_id");
    $vendedor = $this->enteroProducto($datos["vendedor_id"] ?? 0, "vendedor_id");
    $almacen = $this->enteroProducto($datos["almacen_id"] ?? 0, "almacen_id");

    if ($vendedor > 0 && !$this->filaCosteo(
        "SELECT id FROM colaboradores
         WHERE corp_id=? AND id=? AND eliminado=0 LIMIT 1",
        [$corp, $vendedor]
    )) {
        throw new InvalidArgumentException("El vendedor no está disponible.");
    }

    if ($almacen > 0) {
        $this->validarAlmacen($corp, $almacen);
    }

    $moneda = strtoupper($this->textoProducto($datos, "moneda", 3) ?? "MXN");
    $tipoCambio = $this->decimalProducto($datos["tipo_cambio"] ?? "1", "tipo_cambio", 8, 6);

    if ($moneda !== "MXN" || $tipoCambio !== "1.000000") {
        throw new InvalidArgumentException(
            "Por el momento las cotizaciones se calculan en MXN."
        );
    }

    $vencimiento = $this->datoFechaTasa($datos, "fecha_vencimiento");
    $entrega = $this->datoFechaTasa($datos, "fecha_entrega_estimada");
    $hoy = date("Y-m-d");

    if (!$vencimiento || $vencimiento < $hoy || ($entrega && $entrega < $hoy)) {
        throw new InvalidArgumentException("Revisa la vigencia y la fecha de entrega.");
    }

    $condicion = $this->textoProducto($datos, "condicion_pago", 10);
    $forma = $this->textoProducto($datos, "forma_pago", 25);

    if (!in_array($condicion, [null, "CONTADO", "CREDITO"], true)) {
        throw new InvalidArgumentException("Selecciona una condición de pago válida.");
    }

    $dias = $condicion === "CREDITO"
        ? $this->enteroProducto($datos["dias_credito"] ?? 0, "dias_credito", 0, 32767)
        : null;

    $entradas = $datos["items"] ?? [];

    if (!is_array($entradas) || !array_is_list($entradas) ||
        !$entradas || count($entradas) > 100) {
        throw new InvalidArgumentException("Agrega de 1 a 100 artículos.");
    }

    // REUTILIZAR LA LÓGICA COMERCIAL DE VENTAS

    $datos["cliente_id"] = $cliente;
    $datos["cliente"] = "";

    $ctx = $this->contextoComercialVenta($datos, false, true);
    $preparados = $this->prepararArticulosVenta($datos, $ctx);

    $items = [];
    $subtotal = $descuentos = $iva = $total = 0;
    $indice = -1;

    $mxn = static fn(int $n): string => number_format($n / 100, 2, ".", "");

    foreach ($preparados["items"] as $articulo) {
        $flete = (int)$articulo["es_flete"] === 1;

        if (!$flete) {
            $indice++;
        }

        $entrada = $entradas[$indice];
        $productoId = (int)($articulo["producto_id"] ?? 0);
        $detalle = $articulo["detalle_comercial"] ?? [];
        $especial = !$flete && !empty($detalle["especial"]);

        $producto = $productoId > 0 ? $this->filaCosteo(
            "SELECT id, name, unit, tipo_producto, modo_precio,
                    purchase_price, min_price, clave_prod_serv_sat,
                    clave_unidad_sat, objeto_impuesto_sat, tipo_iva,
                    tasa_iva, tipo_ieps, valor_ieps, precios_incluyen_impuestos
             FROM products
             WHERE corp_id=? AND id=? AND eliminado=0 LIMIT 1",
            [$corp, $productoId]
        ) : null;

        if ($productoId > 0 && (
            !$producto ||
            $producto["name"] !== $detalle["nombre"] ||
            $producto["unit"] !== $detalle["unidad_base"] ||
            $producto["tipo_producto"] !== $detalle["tipo_producto"] ||
            $producto["modo_precio"] !== ($especial ? "ESPECIAL" : "NORMAL")
        )) {
            throw new UnexpectedValueException("El catálogo cambió. Actualiza los artículos.");
        }

        // INFORMACIÓN FISCAL

        $fiscalEntrada = $flete
            ? ($entrada["fiscal_flete"] ?? [])
            : ($entrada["fiscal"] ?? []);

        if (!is_array($fiscalEntrada)) {
            throw new InvalidArgumentException("Información fiscal inválida.");
        }

        $fiscal = $this->fiscalProducto($producto ?? $fiscalEntrada);

        if ($especial && $articulo["unidad"] !== $producto["unit"]) {
            $fiscal["clave_unidad_sat"] = null;
        }

        if ($fiscal["tipo_ieps"] !== null && (float)$fiscal["valor_ieps"] > 0) {
            throw new InvalidArgumentException(
                "El artículo " . $articulo["nombre"] . " requiere cálculo de IEPS."
            );
        }

        $bruto = $this->centavosVenta($articulo["importe"]);
        $cantidad1000 = $this->cantidadMilesimasVenta($articulo["cantidad"]);
        $descuento = $flete ? 0 : $this->centavosVenta($entrada["descuento"] ?? "0");

        if ($bruto === null || !$cantidad1000 ||
            $descuento === null || $descuento > $bruto) {
            throw new InvalidArgumentException(
                "Revisa el descuento de " . $articulo["nombre"] . "."
            );
        }

        if ($producto && !$especial && $descuento > 0) {
            $minimo = $this->centavosVenta($producto["min_price"] ?? "0") ?? 0;

            if (($bruto - $descuento) * 1000 < $cantidad1000 * $minimo) {
                throw new InvalidArgumentException(
                    "El descuento deja el producto por debajo de su precio mínimo."
                );
            }
        }

        $concepto = $flete ? "" :
            ($this->textoProducto($entrada, "concepto_descuento", 255) ?? "");

        // CALCULAR IMPORTES E IVA

        $baseBruta = $bruto;
        $baseNeta = $bruto - $descuento;
        $ivaPartida = 0;

        $incluido = $fiscal["precios_incluyen_impuestos"];
        $tasa = $fiscal["tipo_iva"] === "TASA" ? $fiscal["tasa_iva"] : null;

        if ($tasa !== null && (float)$tasa > 0) {
            if ($incluido === null) {
                throw new InvalidArgumentException(
                    "Configura si el precio incluye IVA: " . $articulo["nombre"]
                );
            }

            $factor = (int)str_replace(".", "", $tasa);
            $divisor = 1000000;

            if ($incluido === 1) {
                $denominador = $divisor + $factor;
                $neto = $baseNeta;

                $baseBruta = intdiv(
                    $bruto * $divisor + intdiv($denominador, 2), $denominador
                );

                $baseNeta = intdiv(
                    $neto * $divisor + intdiv($denominador, 2), $denominador
                );

                $ivaPartida = $neto - $baseNeta;
            } else {
                $ivaPartida = intdiv($baseNeta * $factor + 500000, $divisor);
            }
        }

        $descuentoBase = $baseBruta - $baseNeta;

        $subtotal += $baseBruta;
        $descuentos += $descuentoBase;
        $iva += $ivaPartida;
        $total += $baseNeta + $ivaPartida;

        if ($total > 9999999999 || $subtotal > 9999999999) {
            throw new InvalidArgumentException("El importe supera el máximo permitido.");
        }

        $tipoProducto = $flete ? "SERVICIO" : ($producto["tipo_producto"] ??
            $this->textoProducto($entrada, "tipo_producto", 10) ?? "SERVICIO");

        if (!in_array($tipoProducto, ["PRODUCTO", "SERVICIO"], true)) {
            throw new InvalidArgumentException("Tipo de producto inválido.");
        }

        $cantidadBase = $flete ? "1.00000000" :
            ($detalle["cantidad_base_inventario"] ??
                $this->decimalAlmacen($articulo["cantidad"]));

        // CONSERVAR LA INFORMACIÓN NECESARIA PARA VOLVER A EDITAR

        $detalle["fiscal"] = $fiscal;
        $detalle["descuento_capturado"] = $mxn($descuento);
        $detalle["total_partida"] = $mxn($baseNeta + $ivaPartida);

        $detalle["contexto_cotizacion"] = [
            "tipo_precio_manual" => (int)($datos["tipo_precio_manual"] ?? 0),
            "entrega_libre" => (int)$ctx["entrega_libre"]
        ];

        $descripcion = $flete ? "" :
            ($this->textoProducto($entrada, "descripcion", 3000) ?? "");

        if (!$flete) {
            $detalle["entrada"] = [
                "product_id" => $productoId,
                "origen" => $productoId ? "CATALOGO" : "MANUAL",
                "nombre" => $articulo["nombre"],
                "codigo" => $articulo["codigo"],
                "unidad" => $articulo["unidad"],
                "cantidad" => $articulo["cantidad"],
                "precio" => $articulo["precio"],
                "total_cotizado" => $detalle["total"] ?? $articulo["importe"],
                "tipo_producto" => $tipoProducto,
                "presentacion_id" => (int)($detalle["presentacion_id"] ?? 0),
                "tipo_precio_aplicado" => (int)($detalle["tipo_precio_id"] ?? $ctx["tipo_precio_id"]),
                "vehiculo_id" => (int)($entrada["vehiculo_id"] ?? 0),
                "vehiculo_cotizado_id" => (int)($detalle["vehiculo_id"] ?? 0),
                "viajes_cotizados" => (int)($detalle["logistica"]["viajes"] ?? 0),
                "precio_manual_venta" => $entrada["precio_manual_venta"] ?? null,
                "descuento" => $mxn($descuento),
                "concepto_descuento" => $concepto,
                "descripcion" => $descripcion,
                "fiscal" => $producto ? [] : $fiscal,
                "fiscal_flete" => $entrada["fiscal_flete"] ?? []
            ];
        }

        $items[] = [
            "id_producto" => $productoId ?: null,
            "origen_producto" => $flete ? "FLETE" : ($productoId ? "CATALOGO" : "MANUAL"),
            "codigo_producto" => $articulo["codigo"],
            "producto" => $articulo["nombre"],
            "descripcion_producto" => $descripcion,
            "tipo_producto" => $tipoProducto,
            "modo_precio" => $especial ? "ESPECIAL" : "NORMAL",
            "tipos_precio" => $flete ? null : ($detalle["tipo_precio_id"] ?? $ctx["tipo_precio_id"]),
            "id_presentacion" => $flete ? null : ($detalle["presentacion_id"] ?? null),
            "cantidad" => $articulo["cantidad"],
            "unidad" => $articulo["unidad"],
            "cantidad_base" => $cantidadBase,
            "unidad_base" => $flete ? "SERV" : ($detalle["unidad_base"] ?? $articulo["unidad"]),
            "costo_unitario" => $producto && !$especial ? $producto["purchase_price"] : "",
            "precio" => $articulo["precio"],
            "monto_descuento_producto" => $mxn($descuentoBase),
            "concepto_descuento" => $concepto,
            "importe_producto" => $mxn($baseNeta),
            "clave_prod_serv_sat" => $fiscal["clave_prod_serv_sat"],
            "clave_unidad_sat" => $fiscal["clave_unidad_sat"],
            "objeto_impuesto_sat" => $fiscal["objeto_impuesto_sat"],
            "porcentaje_iva" => $tasa,
            "monto_iva_producto" => $mxn($ivaPartida),
            "iva_incluido" => $incluido,
            "detalle_comercial" => $detalle,
            "es_flete" => (int)$flete
        ];
    }

    // VALIDAR EXISTENCIAS SEGÚN LA CONFIGURACIÓN DE LA EMPRESA

    $empresa = $this->filaCosteo(
        "SELECT permitir_cotizacion_sin_stock
         FROM corporativos
         WHERE corp_id=? AND id=1 AND activo=1 AND eliminado=0 LIMIT 1",
        [$corp]
    );

    if (!$empresa) {
        throw new OutOfBoundsException("No se encontró la configuración de la empresa.");
    }

    if ((int)$empresa["permitir_cotizacion_sin_stock"] !== 1) {
        $inventario = $this->prepararInventarioVenta(
            $corp,
            $preparados["items"],
            $almacen > 0 ? ["almacen_id" => $almacen] : null
        );

        $almacen = (int)$inventario["almacen_id"];
    }

    $comision = $this->calcularComisionVenta($datos, $total, $corp, false);
    $total += $comision["recargo_centavos"];

    if ($total <= 0 || $total > 9999999999) {
        throw new InvalidArgumentException("El total de la cotización no es válido.");
    }

    // INFORMACIÓN GENERAL

    $campos = [
        "cliente_id" => $cliente ?: null,
        "vendedor_id" => $vendedor ?: null,
        "titulo" => $this->textoProducto($datos, "titulo", 200),
        "referencia" => $this->textoProducto($datos, "referencia", 100),
        "tipo_precio" => $ctx["tipo_precio_id"],
        "moneda" => $moneda,
        "tipo_cambio" => $tipoCambio,
        "subtotal" => $mxn($subtotal),
        "total_descuento" => $mxn($descuentos),
        "iva" => $mxn($iva),
        "total" => $mxn($total),
        "comision_id" => $comision["id"],
        "total_comision" => $mxn($comision["recargo_centavos"]),
        "condicion_pago" => $condicion,
        "forma_pago" => $forma,
        "dias_credito" => $dias,
        "destino_id" => $ctx["destino_id"] ?: null,
        "almacen_id" => $almacen ?: null,
        "domicilio_entrega" => $this->textoProducto($datos, "domicilio_entrega", 3000)
            ?? ($ctx["destino_direccion"] ?: null),
        "fecha_entrega_estimada" => $entrega,
        "fecha_vencimiento" => $vencimiento,
        "terminos_condiciones" => $this->textoProducto($datos, "terminos_condiciones", 12000),
        "observaciones" => $this->textoProducto($datos, "observaciones", 6000),
        "notas_internas" => $this->textoProducto($datos, "notas_internas", 6000)
    ];

    // CONCATENAR LAS PARTIDAS SIN PERDER COMAS NI COMILLAS

    $archivo = fopen("php://temp", "w+");

    if (!$archivo) {
        throw new RuntimeException("No fue posible preparar las partidas.");
    }

    try {
        foreach (array_keys($items[0]) as $campo) {
            $valores = [];

            foreach ($items as $item) {
                $valor = $item[$campo] ?? "";

                if ($campo === "detalle_comercial") {
                    $valor = json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                }

                $valores[] = (string)$valor;
            }

            rewind($archivo);
            ftruncate($archivo, 0);

            if (fputcsv($archivo, $valores, ",", '"', "", "\n") === false) {
                throw new RuntimeException("No fue posible codificar las partidas.");
            }

            rewind($archivo);

            $csv = stream_get_contents($archivo);

            if ($csv === false) {
                throw new RuntimeException("No fue posible recuperar las partidas.");
            }

            $campos[$campo] = substr($csv, 0, -1);
        }
    } finally {
        fclose($archivo);
    }

    return [
        "campos" => $campos,
        "items" => $items,
        "total_centavos" => $total,
        "huella_calculo" => hash(
            "sha256",
            json_encode($campos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        )
    ];
}

public function guardarCotizacion(array $data = [], bool $guardar = true): array {
    $respuesta = $this->operacionProducto(function (string $corp) use ($data, $guardar): array {
        $entrada = $data["cotizacion"] ?? "";

        if (!is_string($entrada)) {
            throw new InvalidArgumentException("Datos de cotización inválidos.");
        }

        $datos = json_decode($entrada, true, 32, JSON_THROW_ON_ERROR);

        if (!is_array($datos)) {
            throw new InvalidArgumentException("Datos de cotización inválidos.");
        }

        $id = $this->enteroProducto($datos["id"] ?? 0, "id");
        $edicion = $id > 0;
        $ahora = date("Y-m-d H:i:s");
        $anterior = null;
        $duplicada = false;

        // EVITAR QUE UNA SOLICITUD REPETIDA GENERE OTRA COTIZACIÓN

        if ($guardar && !$edicion) {
            $token = $this->textoProducto($datos, "solicitud_id", 32) ?? "";

            if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
                throw new InvalidArgumentException("Identificador de solicitud inválido.");
            }

            $huella = hash("sha256", $entrada);

            $registro = $this->filaCosteo(
                "SELECT id, huella, eliminado FROM cotizaciones
                 WHERE corp_id=? AND solicitud_id=? LIMIT 1",
                [$corp, $token]
            );

            if ($registro) {
                if ((int)$registro["eliminado"] ||
                    !hash_equals($registro["huella"], $huella)) {
                    throw new UnexpectedValueException("La solicitud pertenece a otra operación.");
                }

                $resultado = $this->cargarCotizacion($corp, (int)$registro["id"]);
                $resultado["duplicada"] = true;
                $resultado["creada"] = false;

                return $resultado;
            }
        }

        if ($edicion) {
            $anterior = $this->cargarCotizacion($corp, $id);
            $version = $this->enteroProducto($datos["version"] ?? 0, "version", 1);

            if (!$anterior["puede_editar"] || $version !== $anterior["version"]) {
                throw new UnexpectedValueException("La cotización cambió o ya no puede editarse.");
            }
        }

        $estado = $this->textoProducto($datos, "estado", 20)
            ?? ($anterior["estado"] ?? "PENDIENTE");

        if (!in_array($estado, ["BORRADOR", "PENDIENTE"], true) ||
            ($anterior && $anterior["estado"] === "PENDIENTE" && $estado === "BORRADOR")) {
            throw new InvalidArgumentException("El estado de guardado no es válido.");
        }

        $calculo = $this->prepararCotizacion($corp, $datos);
        $campos = $calculo["campos"];

        if ($estado === "PENDIENTE" && !$campos["cliente_id"]) {
            throw new InvalidArgumentException(
                "Selecciona un cliente o prospecto para emitir la cotización."
            );
        }

        // SOLAMENTE CALCULAR, SIN GUARDAR

        if (!$guardar) {
            return [
                "items" => $calculo["items"],
                "tipo_precio" => $campos["tipo_precio"],
                "subtotal" => $campos["subtotal"],
                "total_descuento" => $campos["total_descuento"],
                "iva" => $campos["iva"],
                "total_comision" => $campos["total_comision"],
                "total" => $campos["total"],
                "huella_calculo" => $calculo["huella_calculo"]
            ];
        }

        // VALIDAR LOS IMPORTES CONFIRMADOS

        $confirmado = $this->centavosVenta($datos["total_confirmado"] ?? "");
        $huellaCalculo = $this->textoProducto($datos, "huella_calculo", 64) ?? "";

        if ($confirmado !== $calculo["total_centavos"] ||
            !hash_equals($calculo["huella_calculo"], $huellaCalculo)) {
            throw new UnexpectedValueException(
                "La cotización cambió. Revisa los importes antes de guardar."
            );
        }

        $campos["estado"] = $estado;

        if ($edicion) {
            // ACTUALIZAR SIN CAMBIAR EL FOLIO ORIGINAL

            $campos["fecha_edicion"] = $ahora;
            $campos["usuario_edicion_id"] = $this->usuarioOperador;

            if ($anterior["estado"] === "BORRADOR" && $estado === "PENDIENTE") {
                $campos["fecha_emision"] = $ahora;
            }

            $asignaciones = implode(",", array_map(
                static fn($campo) => $campo . "=?", array_keys($campos)
            ));

            $stmt = $this->ejecutarSqlVenta(
                "UPDATE cotizaciones
                 SET " . $asignaciones . ",version=version+1
                 WHERE corp_id=? AND id=? AND version=? AND eliminado=0
                   AND estado IN ('BORRADOR','PENDIENTE')
                   AND pedido_id IS NULL AND venta_id IS NULL",
                str_repeat("s", count($campos)) . "sii",
                array_merge(array_values($campos), [$corp, $id, $version])
            );

            $afectadas = $stmt->affected_rows;
            $stmt->close();

            if ($afectadas !== 1) {
                throw new UnexpectedValueException(
                    "La cotización fue modificada por otro usuario."
                );
            }

        } else {
            // REGISTRAR NUEVA COTIZACIÓN

            $campos["corp_id"] = $corp;
            $campos["usuario_id"] = $this->usuarioOperador;
            $campos["fecha_alta"] = $ahora;
            $campos["fecha_emision"] = $estado === "PENDIENTE" ? $ahora : null;
            $campos["solicitud_id"] = $token;
            $campos["huella"] = $huella;

            $columnas = implode(",", array_keys($campos));
            $marcas = implode(",", array_fill(0, count($campos), "?"));

            try {
                $stmt = $this->ejecutarSqlVenta(
                    "INSERT INTO cotizaciones (" . $columnas . ")
                     VALUES (" . $marcas . ")",
                    str_repeat("s", count($campos)),
                    array_values($campos)
                );

                $stmt->close();

            } catch (Throwable $e) {
                if ((int)$e->getCode() !== 1062) {
                    throw $e;
                }

                $duplicada = true;
            }

            $registro = $this->filaCosteo(
                "SELECT id, huella, eliminado FROM cotizaciones
                 WHERE corp_id=? AND solicitud_id=? LIMIT 1",
                [$corp, $token]
            );

            if (!$registro || (int)$registro["eliminado"] ||
                !hash_equals($registro["huella"], $huella)) {
                throw new UnexpectedValueException("La solicitud pertenece a otra cotización.");
            }

            $id = (int)$registro["id"];
        }

        $resultado = $this->cargarCotizacion($corp, $id);
        $resultado["editada"] = $edicion;
        $resultado["duplicada"] = $duplicada;
        $resultado["creada"] = !$edicion && !$duplicada;

        return $resultado;

    }, $guardar ? "Cotización guardada correctamente." : "Cotización calculada correctamente.",
        requiereAdmin: false, modulo: "Cotizaciones"
    );

    if ($guardar && $respuesta["status"] === "ok") {
        if (!empty($respuesta["results"]["duplicada"])) {
            $respuesta["answer"] = "La cotización ya estaba registrada.";
        } elseif (!empty($respuesta["results"]["editada"])) {
            $respuesta["answer"] = "Cotización actualizada correctamente.";
        } else {
            $respuesta["answer"] = "Cotización registrada correctamente.";
            $respuesta["code"] = 201;
        }
    }

    return $respuesta;
}

public function cambiarEstadoCotizacion(array $data = []): array {
    return $this->operacionProducto(function (string $corp) use ($data): array {
        $id = $this->enteroProducto($data["id"] ?? 0, "id", 1);
        $version = $this->enteroProducto($data["version"] ?? 0, "version", 1);
        $estado = $this->textoProducto($data, "estado", 20, true);

        $cotizacion = $this->cargarCotizacion($corp, $id);

        $transiciones = [
            "BORRADOR" => ["CANCELADA"],
            "PENDIENTE" => ["ACEPTADA", "RECHAZADA", "CANCELADA"],
            "ACEPTADA" => ["CANCELADA"],
            "RECHAZADA" => [],
            "CANCELADA" => [],
            "CONVERTIDA" => []
        ];

        if ($version !== $cotizacion["version"] ||
            $cotizacion["pedido_id"] !== null ||
            $cotizacion["venta_id"] !== null ||
            !in_array($estado, $transiciones[$cotizacion["estado"]] ?? [], true)) {
            throw new UnexpectedValueException("No se puede realizar este cambio de estado.");
        }

        if ($estado === "ACEPTADA") {
            if (!$cotizacion["cliente_id"] || $cotizacion["fecha_vencimiento"] < date("Y-m-d") || !$this->filaCosteo("SELECT id FROM clientes WHERE corp_id=? AND id=? AND eliminado=0 LIMIT 1", [$corp, $cotizacion["cliente_id"]])) {
                throw new UnexpectedValueException(
                    "La cotización requiere un cliente disponible y una vigencia válida."
                );
            }
        }

        $ahora = date("Y-m-d H:i:s");

        $campos = [
            "estado" => $estado,
            "fecha_edicion" => $ahora,
            "usuario_edicion_id" => $this->usuarioOperador
        ];

        if ($estado === "ACEPTADA") {
            $campos["fecha_aceptacion"] = $ahora;
        } elseif ($estado === "RECHAZADA") {
            $campos["fecha_rechazo"] = $ahora;
        } elseif ($estado === "CANCELADA") {
            $campos["motivo_cancelacion"] = $this->textoProducto($data, "motivo_cancelacion", 255, true);

            $campos["fecha_cancelacion"] = $ahora;
            $campos["usuario_cancelacion_id"] = $this->usuarioOperador;
        }

        $asignaciones = implode(",", array_map(
            static fn($campo) => $campo . "=?", array_keys($campos)
        ));

        $stmt = $this->ejecutarSqlVenta(
            "UPDATE cotizaciones
             SET " . $asignaciones . ",version=version+1
             WHERE corp_id=? AND id=? AND version=? AND estado=?
               AND eliminado=0 AND pedido_id IS NULL AND venta_id IS NULL",
            str_repeat("s", count($campos)) . "siis",
            array_merge(array_values($campos), [
                $corp, $id, $version, $cotizacion["estado"]
            ])
        );

        $afectadas = $stmt->affected_rows;
        $stmt->close();

        if ($afectadas !== 1) {
            throw new UnexpectedValueException("La cotización fue modificada por otro usuario.");
        }

        return $this->cargarCotizacion($corp, $id);

    }, "Estado de cotización actualizado correctamente.",
        requiereAdmin: false, modulo: "Cotizaciones"
    );
}

    public function generarPdfCotizacion(array $data = []): array {
        return $this->operacionProducto(function (string $corp) use ($data): array {
            $id = $this->enteroProducto($data["id"] ?? 0, "id", 1);

            $formato = $data["formato"] ?? "CARTA";

            if (!in_array($formato, ["CARTA", "TICKET80", "TICKET58"], true)) {
                throw new InvalidArgumentException(
                    "Selecciona un formato de cotización válido."
                );
            }

            $cotizacion = $this->cargarCotizacion($corp, $id);

            // RECUPERAR LA INFORMACIÓN DE LA EMPRESA

            $empresa = $this->filaCosteo(
                "SELECT nombre, razon_social, rfc, telefono, correo,
                        direccion, colonia, municipio, estado, codigo_postal,
                        img_empresa, color_institucional, mostrar_img_ticket
                 FROM corporativos
                 WHERE corp_id=? AND id=1 AND activo=1 AND eliminado=0
                 LIMIT 1",
                [$corp]
            );

            if (!$empresa) {
                throw new OutOfBoundsException("No se encontraron los datos de la empresa.");
            }

            // GENERAR EL DOCUMENTO PDF

            $contenido = cotizacionVenta::generarDocumento($empresa, $cotizacion, $formato);

            if (!str_starts_with($contenido, "%PDF-")) {
                throw new RuntimeException(
                    "El documento generado no es válido."
                );
            }

            $nombre = $cotizacion["folio"];

            if ($formato !== "CARTA") {
                $nombre .= $formato === "TICKET80" ? "_80mm" : "_58mm";
            }

            return [
                "id" => $id,
                "folio" => $cotizacion["folio"],
                "formato" => $formato,
                "nombre" => $nombre . ".pdf",
                "contenido" => base64_encode($contenido),
                "codificacion" => "base64"
            ];

        }, "Cotización PDF generada correctamente.",
            requiereAdmin: false, modulo: "Cotizaciones"
        );
    }

        // CONSULTAR VENTA PÚBLICA MEDIANTE CÓDIGO QR

    public function consultarVentaQR(array $data = []): array {

        $json = [];

        $transaccion = false;
        $etapa = "validar_token";

        $token = is_string($data["token"] ?? null)
            ? $data["token"]
            : "";

        try {

            // VALIDAR TOKEN DE CONSULTA

            if (!preg_match('/\A[A-Za-z0-9_-]{22}\z/', $token)) {

                throw new InvalidArgumentException(
                    "El código de consulta no es válido."
                );
            }

            if (!$this->conn) {

                throw new RuntimeException(
                    "No existe conexión con MySQL."
                );
            }

            // INICIAR LECTURA CONSISTENTE

            $etapa = "iniciar_consulta";

            if (!$this->conn->query(
                "SET TRANSACTION ISOLATION LEVEL REPEATABLE READ"
            )) {

                throw new RuntimeException(
                    "No fue posible configurar la consulta."
                );
            }

            if (!$this->conn->begin_transaction(
                MYSQLI_TRANS_START_READ_ONLY |
                MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT
            )) {

                throw new RuntimeException(
                    "No fue posible iniciar la consulta."
                );
            }

            $transaccion = true;

            // LOCALIZAR VENTA MEDIANTE TOKEN QR

            $etapa = "consultar_venta";

            $ventas = $this->filasCosteo(
                "SELECT
                    s.id,
                    s.corp_id,
                    s.sale_kind,
                    s.note_folio,
                    s.ticket_barcode,
                    s.client_name,
                    s.created_at,
                    s.payment_method,
s.tipo_pago,
s.metodo_pago,
s.cash_register_id,
                    s.total_amount,
                    s.initial_paid,
                    s.pending_amount,
                    s.cancelado,
                    c.moneda_principal

                 FROM sales s

                 INNER JOIN corporativos c
                    ON c.corp_id = s.corp_id
                   AND c.id = 1
                   AND c.activo = 1
                   AND c.eliminado = 0

                 WHERE s.qr_token = ?
                   AND BINARY s.qr_token = BINARY ?
                   AND s.eliminado = 0
                   AND s.sale_kind IN ('NOTA', 'RAPIDA')

                 LIMIT 2",
                [
                    $token,
                    $token
                ]
            );

            if (count($ventas) !== 1) {

                throw new DomainException(
                    "No encontramos una venta disponible para este código QR."
                );
            }

            $venta = $ventas[0];

            $corp = (string)$venta["corp_id"];
            $idVenta = (int)$venta["id"];

            $moneda = strtoupper(
                trim((string)$venta["moneda_principal"])
            );

            if (!preg_match('/\A[A-Z]{3}\z/', $moneda)) {

                throw new UnexpectedValueException(
                    "Moneda de venta no válida."
                );
            }

            // PREPARAR INFORMACIÓN GENERAL

            $datos = [

                "tipo" => $venta["sale_kind"] === "NOTA"
                    ? "Nota de venta"
                    : "Ticket de venta",

                "folio" => trim((string)$venta["note_folio"])
                    ?: (string)$venta["ticket_barcode"],

                "fecha" => $venta["created_at"],

                "moneda" => $moneda
            ];

            // VALIDAR ESTADO DE CANCELACIÓN

            if ((int)$venta["cancelado"] === 1) {

                $datos["estado"] = "CANCELADA";

            } else {

                // PREPARAR SALUDO PERSONALIZADO

                $nombreCliente = trim(
                    (string)($venta["client_name"] ?? "")
                );

                $clientesGenericos = [
                    "MOSTRADOR",
                    "PUBLICO GENERAL",
                    "PÚBLICO GENERAL",
                    "CLIENTE GENERAL",
                    "CONSUMIDOR FINAL",
                    "CLIENTE MOSTRADOR",
                    "VENTA MOSTRADOR",
                    "SIN CLIENTE"
                ];

                $datos["nombre_cliente"] = "";

                if (
                    $nombreCliente !== "" &&
                    !in_array(
                        mb_strtoupper($nombreCliente, "UTF-8"),
                        $clientesGenericos,
                        true
                    )
                ) {

                    // ELIMINAR TRATAMIENTOS Y TÍTULOS DEL CLIENTE

$nombreSinTitulo = preg_replace(
    '/\A(?:(?:SR|SRA|SRTA|SRITA|SEÑOR|SEÑORA|SEÑORITA|DON|DOÑA|ING|LIC|ARQ|DR|DRA|PROF|PROFA)(?:[.,:;]\s*|\s+|\z))+/iu',
    '',
    $nombreCliente
);

// OBTENER EL PRIMER NOMBRE

$partesNombre = preg_split(
    '/\s+/u',
    trim($nombreSinTitulo ?? ""),
    2,
    PREG_SPLIT_NO_EMPTY
);

$datos["nombre_cliente"] = mb_convert_case(
    mb_substr(
        $partesNombre[0] ?? "",
        0,
        40,
        "UTF-8"
    ),
    MB_CASE_TITLE,
    "UTF-8"
);
                }

                // VALIDAR IMPORTES DE LA VENTA

                $etapa = "validar_importes";

                $total = $this->centavosVenta(
                    $venta["total_amount"]
                );

                $inicial = $this->centavosVenta(
                    $venta["initial_paid"]
                );

                $saldo = $this->centavosVenta(
                    $venta["pending_amount"]
                );

                if (
                    $total === null ||
                    $inicial === null ||
                    $saldo === null ||
                    $total <= 0 ||
                    $saldo > $total ||
                    $inicial > ($total - $saldo)
                ) {

                    throw new UnexpectedValueException(
                        "Los importes de la venta son inconsistentes."
                    );
                }

                $pagado = $total - $saldo;

                $forma = strtoupper(
                    trim((string)$venta["payment_method"])
                );

                $credito = in_array(
                    $forma,
                    ["CREDITO", "PARCIALIDADES"],
                    true
                );

                // CONSULTAR CUENTA POR COBRAR

                $etapa = "consultar_cuenta";

                $cuentas = $this->filasCosteo(
                    "SELECT
                        id,
                        total_amount,
                        paid_amount,
                        pending_amount,
                        status

                     FROM receivables

                     WHERE corp_id = ?
                       AND sale_id = ?

                     LIMIT 2",
                    [
                        $corp,
                        $idVenta
                    ]
                );

                $pagos = [];
                $sumaAbonos = 0;

                if ($credito) {

                    if (count($cuentas) !== 1) {

                        throw new UnexpectedValueException(
                            "No existe una cuenta por cobrar válida."
                        );
                    }

                    $cuenta = $cuentas[0];

                    if (
                        $this->centavosVenta(
                            $cuenta["total_amount"]
                        ) !== $total ||

                        $this->centavosVenta(
                            $cuenta["paid_amount"]
                        ) !== $pagado ||

                        $this->centavosVenta(
                            $cuenta["pending_amount"]
                        ) !== $saldo ||

                        $cuenta["status"] !== (
                            $saldo === 0 ? "PAGADO" : "PENDIENTE"
                        )
                    ) {

                        throw new UnexpectedValueException(
                            "Los saldos de la cuenta no coinciden."
                        );
                    }

                    // CONSULTAR ABONOS REGISTRADOS

                    $etapa = "consultar_abonos";

                    $abonos = $this->filasCosteo(
                        "SELECT
                            amount AS importe,
                            method AS metodo,
                            created_at AS fecha

                         FROM account_settlements

                         WHERE corp_id = ?
                           AND account_type = 'COBRAR'
                           AND account_id = ?

                         ORDER BY created_at DESC, id DESC",
                        [
                            $corp,
                            $cuenta["id"]
                        ]
                    );

                    foreach ($abonos as $abono) {

                        $importe = $this->centavosVenta(
                            $abono["importe"]
                        );

                        if (
                            $importe === null ||
                            $importe <= 0
                        ) {

                            throw new UnexpectedValueException(
                                "Existe un abono no válido."
                            );
                        }

                        $sumaAbonos += $importe;

                        $pagos[] = [

                            "tipo" => "ABONO",
                            "importe" => $abono["importe"],
                            "metodo" => $abono["metodo"],
                            "fecha" => $abono["fecha"]
                        ];
                    }

                } elseif (
                    $cuentas ||
                    $saldo !== 0 ||
                    $inicial !== $total ||
                    !in_array(
                        $forma,
                        ["EFECTIVO", "TRANSFERENCIA"],
                        true
                    )
                ) {

                    throw new UnexpectedValueException(
                        "La información del cobro no coincide."
                    );
                }

                // VALIDAR HISTORIAL DE PAGOS

                $etapa = "validar_pagos";

                if ($inicial + $sumaAbonos !== $pagado) {

                    throw new UnexpectedValueException(
                        "El historial de pagos no coincide."
                    );
                }

                // INCORPORAR PAGO INICIAL

                if ($inicial > 0) {

                    $pagos[] = [

                        "tipo" => $credito
                            ? "INICIAL"
                            : "PAGO",

                        "importe" => $venta["initial_paid"],

                        "metodo" => $venta["metodo_pago"] ?: (
    (int)$venta["cash_register_id"] > 0
        ? "EFECTIVO"
        : "TRANSFERENCIA"
),

                        "fecha" => $venta["created_at"]
                    ];
                }

                // CONSULTAR PRODUCTOS Y SERVICIOS

                $etapa = "consultar_articulos";

                $articulos = $this->filasCosteo(
                    "SELECT

                        COALESCE(
                            NULLIF(TRIM(si.manual_name), ''),
                            NULLIF(TRIM(p.name), ''),
                            'Artículo'
                        ) AS nombre,

                        si.quantity AS cantidad,
                        si.price AS precio,
                        si.total AS importe,

                        COALESCE(
                            NULLIF(TRIM(si.unit_code), ''),
                            NULLIF(TRIM(p.unit), ''),
                            ''
                        ) AS unidad,

                        COALESCE(
                            NULLIF(TRIM(si.manual_code), ''),
                            p.code,
                            ''
                        ) AS codigo,

                        COALESCE(p.brand, '') AS marca,
                        COALESCE(p.barcode, '') AS barcode,
                        COALESCE(p.description, '') AS descripcion,
                        COALESCE(p.image_path, '') AS image_path

                     FROM sale_items si

                     LEFT JOIN products p
                        ON p.id = si.product_id
                       AND p.corp_id = si.corp_id
                       AND p.eliminado = 0

                     WHERE si.corp_id = ?
                       AND si.sale_id = ?

                     ORDER BY si.id ASC",
                    [
                        $corp,
                        $idVenta
                    ]
                );

                if (!$articulos) {

                    throw new UnexpectedValueException(
                        "La venta no contiene artículos."
                    );
                }

                // DETERMINAR ESTADO ACTUAL

                $estado = "PENDIENTE";

                if ($saldo === 0) {

                    $estado = "PAGADA";

                } elseif ($pagado > 0) {

                    $estado = "PARCIAL";
                }

                // PREPARAR RESULTADOS

               // PREPARAR RESULTADOS

$datos["estado"] = $estado;
$datos["modalidad"] = $forma;

// PREPARAR INFORMACIÓN DEL PAGO

$pagoDocumento = $this->prepararPagoDocumentoVenta(
    $venta
);

$datos["pago_condicion"] =
    $pagoDocumento["pago_condicion"];

$datos["pago_forma"] =
    $pagoDocumento["pago_forma"];

$datos["pago_tipo"] =
    $pagoDocumento["pago_tipo"];

                $datos["total"] = number_format(
                    $total / 100,
                    2,
                    ".",
                    ""
                );

                $datos["pagado"] = number_format(
                    $pagado / 100,
                    2,
                    ".",
                    ""
                );

                $datos["saldo"] = number_format(
                    $saldo / 100,
                    2,
                    ".",
                    ""
                );

                $datos["articulos"] = $articulos;
                $datos["pagos"] = $pagos;
            }

            // FINALIZAR CONSULTA

            $etapa = "finalizar_consulta";

            if (!$this->conn->commit()) {

                throw new RuntimeException(
                    "No fue posible finalizar la consulta."
                );
            }

            $transaccion = false;

            $json = [

                "status" => "ok",
                "answer" => "Venta consultada correctamente.",
                "results" => $datos,
                "code" => 200
            ];

        } catch (InvalidArgumentException $e) {

            $json = [

                "status" => "warning",
                "answer" => $e->getMessage(),
                "code" => 400
            ];

        } catch (DomainException $e) {

            $json = [

                "status" => "warning",
                "answer" => $e->getMessage(),
                "code" => 404
            ];

        } catch (UnexpectedValueException $e) {

            error_log(
                "[SM CORP QR] " .
                "Etapa: " . $etapa .
                " | Error: " . $e->getMessage()
            );

            $json = [

                "status" => "warning",
                "answer" => "No fue posible verificar la información de esta venta.",
                "code" => 409
            ];

        } catch (Throwable $e) {

            $mensaje = str_replace(
                $token,
                "[TOKEN]",
                $e->getMessage()
            );

            $mensaje = str_replace(
                ["\r", "\n"],
                " ",
                $mensaje
            );

            error_log(
                "[SM CORP QR] " .
                "Etapa: " . $etapa .
                " | Error: " . $mensaje .
                " | Línea: " . $e->getLine()
            );

            $json = [

                "status" => "error",
                "answer" => "No fue posible consultar la venta.",
                "code" => 500
            ];

        } finally {

            if ($transaccion && $this->conn) {

                try {

                    $this->conn->rollback();

                } catch (Throwable $e) {

                    error_log(
                        "[SM CORP QR] No fue posible finalizar la lectura."
                    );
                }
            }
        }

        return $json;
    }

    // CONSULTAR PRODUCTO MEDIANTE CÓDIGO QR

    public function consultarProductoQR(array $data = []): array {

        $json = [];

        $token = is_string($data["token"] ?? null)
            ? $data["token"]
            : "";

        try {

            // VALIDAR TOKEN

            if (!preg_match('/\A[A-Za-z0-9_-]{22}\z/', $token)) {

                throw new InvalidArgumentException(
                    "El código de consulta no es válido."
                );
            }

            if (!$this->conn) {

                throw new RuntimeException(
                    "No existe conexión con MySQL."
                );
            }

            // LOCALIZAR PRODUCTO MEDIANTE QR

            $productos = $this->filasCosteo(
                "SELECT

                    p.id,
                    p.corp_id,
                    p.code AS codigo,
                    p.name AS nombre,
                    p.unit AS unidad,
                    p.barcode,
                    p.brand AS marca,
                    p.description AS descripcion,
                    p.image_path,
                    p.public_price,
                    p.modo_precio,
                    p.precio_variable,
                    p.tipo_producto,

                    c.moneda_principal

                 FROM products p

                 INNER JOIN corporativos c
                    ON c.corp_id = p.corp_id
                   AND c.id = 1
                   AND c.activo = 1
                   AND c.eliminado = 0

                 WHERE p.qr_token = ?
                   AND BINARY p.qr_token = BINARY ?
                   AND p.eliminado = 0

                 LIMIT 2",
                [
                    $token,
                    $token
                ]
            );

            if (count($productos) !== 1) {

                throw new DomainException(
                    "No encontramos un producto disponible para este código QR."
                );
            }

            $producto = $productos[0];

            $corp = (string)$producto["corp_id"];

            // VALIDAR MONEDA

            $moneda = strtoupper(
                trim((string)$producto["moneda_principal"])
            );

            if (!preg_match('/\A[A-Z]{3}\z/', $moneda)) {

                throw new UnexpectedValueException(
                    "Moneda del producto no válida."
                );
            }

            // DETERMINAR PRECIO PÚBLICO

            $precio = $this->centavosVenta(
                $producto["public_price"]
            );

            $precioFijo =
                $producto["modo_precio"] === "NORMAL" &&
                (int)$producto["precio_variable"] === 0 &&
                $precio !== null &&
                $precio > 0 &&
                $precio <= 100000000;

            // CONSULTAR DISPONIBILIDAD

            $disponibilidad = "Servicio";

            if ($producto["tipo_producto"] === "PRODUCTO") {

                $stock = $this->stockAlmacen(
                    $corp,
                    (int)$producto["id"]
                );

                $disponibilidad = (float)$stock > 0
                    ? "Disponible"
                    : "Consultar disponibilidad";
            }

            // PREPARAR INFORMACIÓN PÚBLICA

            $datos = [

                "nombre" => (string)$producto["nombre"],

                "codigo" => (string)$producto["codigo"],

                "marca" => (string)$producto["marca"],

                "unidad" => (string)$producto["unidad"],

                "barcode" => (string)$producto["barcode"],

                "descripcion" => (string)$producto["descripcion"],

                "image_path" => (string)$producto["image_path"],

                "tipo_producto" => (string)$producto["tipo_producto"],

                "precio" => $precioFijo
                    ? number_format($precio / 100, 2, ".", "")
                    : null,

                "moneda" => $moneda,

                "disponibilidad" => $disponibilidad,

                "fecha_consulta" => date("d/m/Y H:i")
            ];

            $json = [

                "status" => "ok",
                "answer" => "Producto consultado correctamente.",
                "results" => $datos,
                "code" => 200
            ];

        } catch (InvalidArgumentException $e) {

            $json = [

                "status" => "warning",
                "answer" => $e->getMessage(),
                "code" => 400
            ];

        } catch (DomainException $e) {

            $json = [

                "status" => "warning",
                "answer" => $e->getMessage(),
                "code" => 404
            ];

        } catch (Throwable $e) {

            error_log(
                "[SM CORP QR PRODUCTO] " .
                get_class($e) .
                " | Código: " . $e->getCode() .
                " | Línea: " . $e->getLine()
            );

            $json = [

                "status" => "error",
                "answer" => "No fue posible consultar el producto.",
                "code" => 500
            ];
        }

        return $json;
    }
    
    // GENERAR TOKEN QR DE LA VENTA

    private function generarTokenQR(
        string $tipo,
        int $id,
        string $corp
    ): string {

        require_once '/etc/smcorp/config.php';

        if ($id <= 0 || $corp === '') {

            throw new InvalidArgumentException(
                "Datos no válidos para generar el código QR."
            );
        }

        $contexto = match ($tipo) {

            "venta" => "smcorp:qr:venta:v1",

            "producto" => "smcorp:qr:producto:v1",

            default => throw new InvalidArgumentException(
                "Tipo de código QR no válido."
            )
        };

        $clave = csmEnv('QR_HASH_SECRET');

        if (
            !is_string($clave) ||
            !preg_match('/\A[a-fA-F0-9]{64}\z/', $clave)
        ) {

            throw new RuntimeException(
                "Clave de generación QR no configurada correctamente."
            );
        }

        $contenido = json_encode(
            [
                $contexto,
                $corp,
                $id
            ],
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_THROW_ON_ERROR
        );

        $hash = hash_hmac(
            'sha256',
            $contenido,
            hex2bin($clave),
            true
        );

        return rtrim(
            strtr(
                base64_encode(substr($hash, 0, 16)),
                '+/',
                '-_'
            ),
            '='
        );
    }

    // GENERAR TOKEN QR DE LA VENTA

    private function generarTokenQRVenta(
        int $id,
        string $corp
    ): string {

        return $this->generarTokenQR(
            "venta",
            $id,
            $corp
        );
    }

    // GENERAR TOKEN QR DEL PRODUCTO

    private function generarTokenQRProducto(
        int $id,
        string $corp
    ): string {

        return $this->generarTokenQR(
            "producto",
            $id,
            $corp
        );
    }

    // OBTENER ENLACE DE CONSULTA DE LA VENTA

    private function obtenerUrlQRVenta(
        array $venta,
        string $corp
    ): string {

        $id = (int)($venta["id"] ?? 0);
        $token = $venta["qr_token"] ?? null;

        if ($id <= 0 || $corp === '') {

            throw new InvalidArgumentException(
                "La venta no es válida para generar el código QR."
            );
        }

        // GENERAR TOKEN ÚNICAMENTE SI NO EXISTE

        if ($token === null || $token === '') {

            $nuevoToken = $this->generarTokenQRVenta(
                $id,
                $corp
            );

            $stmt = $this->ejecutarSqlVenta(
                "UPDATE sales
                 SET qr_token = ?
                 WHERE id = ?
                   AND corp_id = ?
                   AND sale_kind IN ('NOTA', 'RAPIDA')
                   AND cancelado = 0
                   AND eliminado = 0
                   AND (
                       qr_token IS NULL OR qr_token = ''
                   )",
                "sis",
                [
                    $nuevoToken,
                    $id,
                    $corp
                ]
            );

            $stmt->close();

            // RECUPERAR TOKEN DEFINITIVO DE LA VENTA

            $stmt = $this->ejecutarSqlVenta(
                "SELECT qr_token
                 FROM sales
                 WHERE id = ?
                   AND corp_id = ?
                   AND sale_kind IN ('NOTA', 'RAPIDA')
                   AND cancelado = 0
                   AND eliminado = 0
                 LIMIT 1",
                "is",
                [
                    $id,
                    $corp
                ]
            );

            $resultado = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            $token = $resultado["qr_token"] ?? null;
        }

        // VALIDAR TOKEN DE CONSULTA

        if (
            !is_string($token) ||
            !preg_match('/\A[A-Za-z0-9_-]{22}\z/', $token)
        ) {

            throw new RuntimeException(
                "No fue posible obtener el código QR de la venta."
            );
        }

        return self::URL_CONSULTA_QR . '?ticket=' . rawurlencode($token);
    }

    //entregas
    private function textoCantidadEntrega(int $cantidad): string {

        return intdiv($cantidad, 10000) . "." .
            str_pad(
                (string)($cantidad % 10000),
                4,
                "0",
                STR_PAD_LEFT
            );
    }

    private function cantidadEntregaBD($cantidad): int {

        $cantidad = trim((string)$cantidad);

        if (strpos($cantidad, ".") !== false) {

            $cantidad = rtrim(
                rtrim($cantidad, "0"),
                "."
            );
        }

        return $this->valeCantidad4($cantidad, true);
    }

    private function cargarEntregasVentas(
        string $corp,
        array $ids
    ): array {

        $resultados = [];
        $cantidades = [];

        if (!$ids) {
            return $resultados;
        }

        foreach ($ids as $id) {

            $id = (int)$id;

            $resultados[$id] = [
                "estado" => "NO_APLICA",
                "partidas" => 0,
                "completas" => 0,
                "items" => [],
                "historial" => [],
                "inconsistente" => false,
                "tiene_entregas" => false
            ];

            $cantidades[$id] = [];
        }

        $marcas = implode(
            ",",
            array_fill(0, count($ids), "?")
        );

        $parametros = array_merge([$corp], $ids);

        // CONSULTAR ENTREGAS REGISTRADAS

        $entregas = $this->filasCosteo(
            "SELECT
                id,
                origen_id,
                detalle,
                observaciones,
                usuario_id,
                fechaAlta

             FROM entregas

             WHERE corp_id = ?
               AND origen_tipo = 'VENTA'
               AND origen_id IN ($marcas)

             ORDER BY origen_id, id",

            $parametros
        );

        foreach ($entregas as $entrega) {

            $ventaId = (int)$entrega["origen_id"];

            $resultados[$ventaId]["tiene_entregas"] = true;

            $detalle = json_decode(
                $entrega["detalle"],
                true
            );

            if (
                !is_array($detalle) ||
                ($detalle["version"] ?? 0) !== 1 ||
                empty($detalle["items"]) ||
                !is_array($detalle["items"])
            ) {

                $resultados[$ventaId]["inconsistente"] = true;

                continue;
            }

            $partidas = [];

            try {

                foreach ($detalle["items"] as $item) {

                    if (!is_array($item)) {

                        throw new InvalidArgumentException(
                            "Partida de entrega inválida."
                        );
                    }

                    $itemId = $this->idCosteo([
                        "id" => $item["origen_item_id"] ?? null
                    ], "id");

                    $cantidad = $this->valeCantidad4(
                        $item["cantidad_origen"] ?? ""
                    );

                    if (isset($partidas[$itemId])) {

                        throw new InvalidArgumentException(
                            "Partida duplicada."
                        );
                    }

                    $anterior = $cantidades[$ventaId][$itemId] ?? 0;

                    if ($anterior > PHP_INT_MAX - $cantidad) {

                        throw new InvalidArgumentException(
                            "Cantidad fuera del rango permitido."
                        );
                    }

                    $partidas[$itemId] = $anterior + $cantidad;
                }

            } catch (InvalidArgumentException $e) {

                $resultados[$ventaId]["inconsistente"] = true;

                continue;
            }

            foreach ($partidas as $itemId => $cantidad) {

                $cantidades[$ventaId][$itemId] = $cantidad;
            }

            $entrega["id"] = (int)$entrega["id"];

            $entrega["folio"] = "EN-" . str_pad(
                (string)$entrega["id"],
                6,
                "0",
                STR_PAD_LEFT
            );

            $entrega["detalle"] = $detalle;

            $resultados[$ventaId]["historial"][] = $entrega;
        }

        // CONSULTAR ARTÍCULOS VENDIDOS

        $items = $this->filasCosteo(
            "SELECT
                si.id,
                si.sale_id,
                si.product_id,
                si.quantity,
                si.detalle_comercial,

                COALESCE(
                    NULLIF(si.manual_name, ''),
                    p.name,
                    'Artículo'
                ) AS nombre,

                COALESCE(
                    NULLIF(si.manual_code, ''),
                    p.code,
                    ''
                ) AS codigo,

                COALESCE(
                    NULLIF(si.unit_code, ''),
                    p.unit,
                    ''
                ) AS unidad,

                p.tipo_producto

             FROM sale_items si

             LEFT JOIN products p
                ON p.corp_id = si.corp_id
               AND p.id = si.product_id

             WHERE si.corp_id = ?
               AND si.sale_id IN ($marcas)
               AND si.es_flete = 0

             ORDER BY si.sale_id, si.id",

            $parametros
        );

        // CALCULAR CANTIDADES ENTREGADAS Y PENDIENTES

        foreach ($items as $item) {

            $ventaId = (int)$item["sale_id"];
            $itemId = (int)$item["id"];

            $detalle = json_decode(
                $item["detalle_comercial"] ?? "",
                true
            );

            $detalle = is_array($detalle)
                ? $detalle
                : [];

            $tipo = $detalle["tipo_producto"]
                ?? $detalle["entrada"]["tipo_producto"]
                ?? $item["tipo_producto"]
                ?? "";

            // EXCLUIR SERVICIOS

            if (
                strtoupper($tipo) === "SERVICIO" ||
                in_array(
                    strtoupper($item["unidad"]),
                    ["SERV", "SERVICIO"],
                    true
                )
            ) {

                continue;
            }

            $vendido = $this->cantidadEntregaBD(
                $item["quantity"]
            );

            $entregado = $cantidades[$ventaId][$itemId] ?? 0;

            $pendiente = max(
                0,
                $vendido - $entregado
            );

            $estado = "PENDIENTE";

            if ($vendido <= 0 || $entregado > $vendido) {

                $estado = "REVISION";

                $resultados[$ventaId]["inconsistente"] = true;

            } elseif ($pendiente === 0) {

                $estado = "ENTREGADA";

                $resultados[$ventaId]["completas"]++;

            } elseif ($entregado > 0) {

                $estado = "PARCIAL";
            }

            $resultados[$ventaId]["partidas"]++;

            $resultados[$ventaId]["items"][$itemId] = [

                "venta_item_id" => $itemId,

                "producto_id" => (int)$item["product_id"],

                "nombre" => $item["nombre"],

                "codigo" => $item["codigo"],

                "unidad" => $item["unidad"],

                "cantidad_vendida" =>
                    $this->textoCantidadEntrega($vendido),

                "cantidad_entregada" =>
                    $this->textoCantidadEntrega($entregado),

                "cantidad_pendiente" =>
                    $this->textoCantidadEntrega($pendiente),

                "estado" => $estado,

                "detalle_comercial" => $detalle
            ];
        }

        // CALCULAR ESTADO GENERAL DE LA VENTA

        foreach ($resultados as $ventaId => &$resultado) {

            foreach ($cantidades[$ventaId] as $itemId => $cantidad) {

                if (!isset($resultado["items"][$itemId])) {

                    $resultado["inconsistente"] = true;
                }
            }

            if ($resultado["inconsistente"]) {

                $resultado["estado"] = "REVISION";

            } elseif ($resultado["partidas"] === 0) {

                $resultado["estado"] = "NO_APLICA";

            } elseif (
                $resultado["completas"] === $resultado["partidas"]
            ) {

                $resultado["estado"] = "ENTREGADA";

            } elseif ($resultado["tiene_entregas"]) {

                $resultado["estado"] = "PARCIAL";

            } else {

                $resultado["estado"] = "PENDIENTE";
            }
        }

        unset($resultado);

        return $resultados;
    }

    private function presentacionesEntrega(
        string $corp,
        array $item
    ): array {

        $detalle = $item["detalle_comercial"];

        $materialId = (int)($detalle["material_id"] ?? 0);

        $unidadBase = $detalle["unidad_base"] ?? "";

        if ($materialId <= 0 || $unidadBase === "") {

            return [];
        }

        return $this->filasCosteo(
            "SELECT
                p.id,
                p.codigo,
                p.nombre,
                p.cantidad_entera,
                p.factor_numerador,
                p.factor_denominador

             FROM materiales_presentaciones p

             INNER JOIN materiales_costeo m
                ON m.corp_id = p.corp_id
               AND m.id = p.material_id

             WHERE p.corp_id = ?
               AND p.material_id = ?
               AND m.unidad = ?
               AND m.producto_id = ?
               AND p.id <> ?
               AND p.activo = 1
               AND p.eliminado = 0
               AND p.permite_venta = 1
               AND m.activo = 1
               AND m.eliminado = 0
               AND p.factor_numerador > 0
               AND p.factor_denominador > 0

             ORDER BY
                p.factor_numerador / p.factor_denominador,
                p.id",

            [
                $corp,
                $materialId,
                $unidadBase,
                $item["producto_id"],
                (int)($detalle["presentacion_id"] ?? 0)
            ]
        );
    }

        private function normalizarEntregaArticulo(
        string $corp,
        array $item,
        array $entrada
    ): array {

        $cantidad = $this->valeCantidad4(
            $entrada["cantidad"] ?? ""
        );

        $presentacionId = $this->idCosteo([
            "id" => $entrada["presentacion_id"] ?? 0
        ], "id", true);

        $detalle = $item["detalle_comercial"];

        // UTILIZAR LA UNIDAD ORIGINAL DE LA VENTA

        if ($presentacionId === 0) {

            if (
                !empty($detalle["cantidad_entera"]) &&
                $cantidad % 10000 !== 0
            ) {

                throw new InvalidArgumentException(
                    "La presentación requiere cantidades enteras."
                );
            }

            return [
                "cantidad_origen" => $cantidad,
                "cantidad" => $cantidad,
                "unidad" => $item["unidad"],
                "presentacion_id" => 0
            ];
        }

        // VALIDAR PRESENTACIÓN ALTERNATIVA

        $presentacion = null;

                foreach ($item["presentaciones"] as $opcion) {

            if ((int)$opcion["id"] === $presentacionId) {

                $presentacion = $opcion;

                break;
            }
        }

        if (!$presentacion) {

            throw new InvalidArgumentException(
                "La presentación seleccionada no está disponible."
            );
        }

        if (
            (int)$presentacion["cantidad_entera"] === 1 &&
            $cantidad % 10000 !== 0
        ) {

            throw new InvalidArgumentException(
                "Captura una cantidad entera para esta presentación."
            );
        }

        $numerador = (int)($detalle["factor_numerador"] ?? 0);

        $denominador = (int)($detalle["factor_denominador"] ?? 0);

        if ($numerador > 0 && $denominador > 0) {

            // EQUIVALENCIA ORIGINAL CONSERVADA EN LA VENTA

            $equivalencia = $this->filaCosteo(
                "SELECT CASE

                    WHEN d > 0
                     AND MOD(n, d) = 0
                     AND n / NULLIF(d, 0)
                         BETWEEN 1 AND 99999999999999

                    THEN CAST(
                        n / NULLIF(d, 0)
                        AS DECIMAL(14, 0)
                    )

                    ELSE NULL

                 END AS cantidad

                 FROM (
                    SELECT

                        CAST(? AS DECIMAL(30, 0)) *
                        CAST(? AS DECIMAL(30, 0)) *
                        CAST(? AS DECIMAL(30, 0)) AS n,

                        CAST(? AS DECIMAL(30, 0)) *
                        CAST(? AS DECIMAL(30, 0)) AS d

                 ) conversion",

                [
                    $cantidad,
                    $presentacion["factor_numerador"],
                    $denominador,
                    $presentacion["factor_denominador"],
                    $numerador
                ]
            );

        } else {

            // COMPATIBILIDAD CON VENTAS ANTERIORES

            $base = $this->decimalAlmacen(
                $detalle["cantidad_base_inventario"] ?? ""
            );

            $vendido = $this->cantidadEntregaBD(
                $item["cantidad_vendida"]
            );

            $equivalencia = $this->filaCosteo(
                "SELECT CASE

                    WHEN d > 0
                     AND MOD(n, d) = 0
                     AND n / NULLIF(d, 0)
                         BETWEEN 1 AND 99999999999999

                    THEN CAST(
                        n / NULLIF(d, 0)
                        AS DECIMAL(14, 0)
                    )

                    ELSE NULL

                 END AS cantidad

                 FROM (
                    SELECT

                        CAST(? AS DECIMAL(30, 0)) *
                        CAST(? AS DECIMAL(30, 0)) *
                        CAST(? AS DECIMAL(30, 0)) *
                        10000 AS n,

                        CAST(? AS DECIMAL(30, 0)) *
                        CAST(
                            CAST(? AS DECIMAL(20, 8)) *
                            100000000 AS DECIMAL(30, 0)
                        ) AS d

                 ) conversion",

                [
                    $cantidad,
                    $presentacion["factor_numerador"],
                    $vendido,
                    $presentacion["factor_denominador"],
                    $base
                ]
            );
        }

        $convertida = (int)($equivalencia["cantidad"] ?? 0);

        if ($convertida <= 0) {

            throw new InvalidArgumentException(
                "La equivalencia no puede registrarse exactamente " .
                "con cuatro decimales. Revisa la cantidad."
            );
        }

        return [
            "cantidad_origen" => $convertida,
            "cantidad" => $cantidad,
            "unidad" => $presentacion["codigo"],
            "presentacion_id" => $presentacionId
        ];
    }

        private function cargarVentaEntrega(
        string $corp,
        int $id
    ): array {

        $venta = $this->filaCosteo(
            "SELECT
                id,
                sale_kind,
                note_folio,
                ticket_barcode,
                client_name,
                created_at,
                fecha_edicion,
                cancelado,
                inventario_estado

             FROM sales

             WHERE corp_id = ?
               AND id = ?
               AND eliminado = 0
               AND sale_kind IN ('NOTA', 'RAPIDA')

             LIMIT 1",

            [$corp, $id]
        );

        if (!$venta) {

            throw new OutOfBoundsException(
                "La venta no está disponible."
            );
        }

        $resultados = $this->cargarEntregasVentas(
            $corp,
            [$id]
        );

        $entrega = $resultados[$id];

        foreach ($entrega["items"] as &$item) {

            $item["presentaciones"] =
                $this->presentacionesEntrega($corp, $item);
        }

        unset($item);

        if ((int)$venta["cancelado"] === 1) {

            $entrega["estado"] = "CANCELADA";
        }

        $venta["id"] = (int)$venta["id"];

        $venta["folio"] = $venta["sale_kind"] === "NOTA"
            ? $venta["note_folio"]
            : $venta["ticket_barcode"];

        // VALIDAR DEVOLUCIONES

        $tieneDevoluciones = (bool)$this->filaCosteo(
            "SELECT id
             FROM refunds
             WHERE corp_id = ?
               AND sale_id = ?
             LIMIT 1",

            [$corp, $id]
        );

        $tieneSolicitudes = (bool)$this->filaCosteo(
            "SELECT id
             FROM refund_requests
             WHERE corp_id = ?
               AND sale_id = ?
               AND status <> 'RECHAZADO'
             LIMIT 1",

            [$corp, $id]
        );

        $puedeEntregar =

            in_array(
                $entrega["estado"],
                ["PENDIENTE", "PARCIAL"],
                true
            ) &&

            in_array(
                (int)$venta["inventario_estado"],
                [0, 2],
                true
            ) &&

            !$tieneDevoluciones &&
            !$tieneSolicitudes;

        // GENERAR VERSIÓN PARA EVITAR OPERACIONES OBSOLETAS

        $version = hash(
            "sha256",
            json_encode(
                [
                    $venta["id"],
                    $venta["fecha_edicion"],
                    $venta["cancelado"],
                    $venta["inventario_estado"],
                    $entrega["items"],
                    $entrega["estado"],
                    $tieneDevoluciones,
                    $tieneSolicitudes
                ],
                JSON_UNESCAPED_UNICODE |
                JSON_THROW_ON_ERROR
            )
        );

        return [
            "venta" => $venta,
            "entrega" => $entrega,
            "version" => $version,
            "puede_entregar" => $puedeEntregar,
            "tiene_devoluciones" =>
                $tieneDevoluciones || $tieneSolicitudes
        ];
    }

        private function errorEntrega(Throwable $e): array {

        if ($e instanceof DomainException) {

            return [
                "status" => "warning",
                "answer" => $e->getMessage(),
                "code" => 403
            ];
        }

        if ($e instanceof OutOfBoundsException) {

            return [
                "status" => "warning",
                "answer" => $e->getMessage(),
                "code" => 404
            ];
        }

        if ($e instanceof InvalidArgumentException) {

            return [
                "status" => "warning",
                "answer" => $e->getMessage(),
                "code" => $e->getCode() === 409 ? 409 : 400
            ];
        }

        error_log(
            "Error en entregas SM Corp: " .
            get_class($e) . " - " . $e->getCode()
        );

        return [
            "status" => "error",
            "answer" => "No fue posible procesar la entrega.",
            "code" => 500
        ];
    }

        public function getEntregasVenta(array $data = []): array {

        $json = [];

        $bloqueo = null;

        try {

            if (!$this->conn) {

                throw new RuntimeException(
                    "No existe conexión con MySQL."
                );
            }

            $this->exigirAdminClientes();

            $corp = $this->corpClientes();

            $id = $this->idCosteo(
                $data,
                "venta_id"
            );

            $bloqueo = $this->bloquearAlmacen();

            $resultado = $this->cargarVentaEntrega(
                $corp,
                $id
            );

            // RECUPERAR PRESENTACIONES POR ARTÍCULO

                        // PREPARAR INFORMACIÓN PARA LA INTERFAZ

            foreach ($resultado["entrega"]["items"] as &$item) {

                $detalle = $item["detalle_comercial"];

                $item["cantidad_entera"] = (int)(
                    $detalle["cantidad_entera"] ?? 0
                );

                $item["equivalencia"] = [

                    "numerador" => (string)(
                        $detalle["factor_numerador"] ?? 0
                    ),

                    "denominador" => (string)(
                        $detalle["factor_denominador"] ?? 0
                    ),

                    "cantidad_base" =>
                        $detalle["cantidad_base_inventario"] ?? null
                ];

                unset($item["detalle_comercial"]);
            }

            unset($item);

            $resultado["entrega"]["items"] = array_values(
                $resultado["entrega"]["items"]
            );

            // CONSULTAR DESCARGAS CONFIRMADAS

            $json = [
                "status" => "ok",
                "answer" => "Entregas consultadas correctamente.",
                "code" => 200,
                "results" => $resultado
            ];

        } catch (Throwable $e) {

            $json = $this->errorEntrega($e);

        } finally {

            $this->valeLiberar($bloqueo);
        }

        return $json;
    }

        public function registrarEntregaVenta(array $data = []): array {

        $json = [];

        $bloqueo = null;

        try {

            if (!$this->conn) {

                throw new RuntimeException(
                    "No existe conexión con MySQL."
                );
            }

            $this->exigirAdminClientes();

            $corp = $this->corpClientes();

            $ventaId = $this->idCosteo(
                $data,
                "venta_id"
            );

            $modo = strtoupper(
                $this->textoVenta($data, "modo", 10)
            );

            $solicitud = strtolower(
                $this->textoVenta($data, "solicitud_id", 32)
            );

            $version = $this->textoVenta(
                $data,
                "version",
                64
            );

            $observaciones = $this->textoVenta(
                $data,
                "observaciones",
                500
            );

            // VALIDAR SOLICITUD

            if (!in_array($modo, ["PARCIAL", "TOTAL"], true)) {

                throw new InvalidArgumentException(
                    "Selecciona una modalidad de entrega válida."
                );
            }

            if (!preg_match('/^[a-f0-9]{32}$/D', $solicitud)) {

                throw new InvalidArgumentException(
                    "Identificador de solicitud inválido."
                );
            }

            if (!preg_match('/^[a-f0-9]{64}$/D', $version)) {

                throw new InvalidArgumentException(
                    "La versión de la venta no es válida."
                );
            }

            $entrada = $data["items"] ?? "[]";

            if (
                !is_string($entrada) ||
                strlen($entrada) > 100000
            ) {

                throw new InvalidArgumentException(
                    "Los artículos de la entrega no son válidos."
                );
            }

            $entrada = json_decode($entrada, true);

            if (
                !is_array($entrada) ||
                array_values($entrada) !== $entrada ||
                count($entrada) > 100
            ) {

                throw new InvalidArgumentException(
                    "Revisa los artículos seleccionados."
                );
            }

            if (
                $modo === "PARCIAL" &&
                !$entrada
            ) {

                throw new InvalidArgumentException(
                    "Selecciona al menos un artículo para entregar."
                );
            }

            if (
                $modo === "TOTAL" &&
                $entrada
            ) {

                throw new InvalidArgumentException(
                    "La entrega total se calcula automáticamente."
                );
            }

            // NORMALIZAR SOLICITUD

            $seleccion = [];

            foreach ($entrada as $item) {

                if (!is_array($item)) {

                    throw new InvalidArgumentException(
                        "Artículo inválido."
                    );
                }

                $itemId = $this->idCosteo(
                    $item,
                    "venta_item_id"
                );

                if (isset($seleccion[$itemId])) {

                    throw new InvalidArgumentException(
                        "No puedes seleccionar dos veces el mismo artículo."
                    );
                }

                $cantidad = $this->valeCantidad4(
                    $item["cantidad"] ?? ""
                );

                $presentacionId = $this->idCosteo([
                    "id" => $item["presentacion_id"] ?? 0
                ], "id", true);

                $seleccion[$itemId] = [
                    "venta_item_id" => $itemId,
                    "cantidad" => $this->textoCantidadEntrega($cantidad),
                    "presentacion_id" => $presentacionId
                ];
            }

            ksort($seleccion);

            // IDENTIFICAR SOLICITUD DE FORMA ÚNICA

            $hash = hash(
                "sha256",
                json_encode(
                    [
                        "origen_tipo" => "VENTA",
                        "origen_id" => $ventaId,
                        "modo" => $modo,
                        "version" => $version,
                        "items" => array_values($seleccion),
                        "observaciones" => $observaciones
                    ],
                    JSON_UNESCAPED_UNICODE |
                    JSON_THROW_ON_ERROR
                )
            );

            $bloqueo = $this->bloquearAlmacen();

            // EVITAR REGISTROS DUPLICADOS

            $anterior = $this->filaCosteo(
                "SELECT
                    id,
                    origen_tipo,
                    origen_id,
                    solicitud_hash

                 FROM entregas

                 WHERE corp_id = ?
                   AND solicitud_id = ?

                 LIMIT 1",

                [$corp, $solicitud]
            );

            if ($anterior) {

                if (
                    $anterior["origen_tipo"] !== "VENTA" ||
                    (int)$anterior["origen_id"] !== $ventaId ||
                    !hash_equals(
                        $anterior["solicitud_hash"],
                        $hash
                    )
                ) {

                    throw new InvalidArgumentException(
                        "La solicitud ya fue utilizada con otros datos.",
                        409
                    );
                }

                $json = [
                    "status" => "ok",
                    "answer" => "La entrega ya estaba registrada.",
                    "code" => 200,

                    "results" => [
                        "id" => (int)$anterior["id"],
                        "venta_id" => $ventaId,
                        "duplicada" => true
                    ]
                ];

                return $json;
            }

            // RECUPERAR INFORMACIÓN ACTUALIZADA

            $resultado = $this->cargarVentaEntrega(
                $corp,
                $ventaId
            );

            if (!hash_equals($resultado["version"], $version)) {

                throw new InvalidArgumentException(
                    "La información de la venta cambió. " .
                    "Actualiza los datos antes de continuar.",
                    409
                );
            }

            if (!$resultado["puede_entregar"]) {

                throw new InvalidArgumentException(
                    "La venta no está disponible para registrar entregas.",
                    409
                );
            }

            $items = $resultado["entrega"]["items"];

            $partidas = [];

            // PREPARAR ENTREGA TOTAL

            if ($modo === "TOTAL") {

                foreach ($items as $itemId => $item) {

                    $pendiente = $this->cantidadEntregaBD(
                        $item["cantidad_pendiente"]
                    );

                    if ($pendiente === 0) {
                        continue;
                    }

                    

                    $partidas[] = [

                        "origen_item_id" => $itemId,

                        "producto_id" => $item["producto_id"],

                        "nombre" => $item["nombre"],

                        "cantidad_origen" =>
                            $this->textoCantidadEntrega($pendiente),

                        "unidad_origen" => $item["unidad"],

                        "cantidad" =>
                            $this->textoCantidadEntrega($pendiente),

                        "unidad" => $item["unidad"],

                        "presentacion_id" => 0
                    ];
                }

            } else {

                // PREPARAR ENTREGA PARCIAL

                foreach ($seleccion as $itemId => $entrada) {

                    if (!isset($items[$itemId])) {

                        throw new InvalidArgumentException(
                            "El artículo no pertenece a esta venta."
                        );
                    }

                    $item = $items[$itemId];

                    $normalizado = $this->normalizarEntregaArticulo(
                        $corp,
                        $item,
                        $entrada
                    );

                                        $pendiente = $this->cantidadEntregaBD(
                        $item["cantidad_pendiente"]
                    );

                    if (
                        $normalizado["cantidad_origen"] >
                        $pendiente
                    ) {

                        throw new InvalidArgumentException(
                            "La cantidad de " . $item["nombre"] .
                            " supera el material pendiente de entregar.",
                            409
                        );
                    }

                    $partidas[] = [

                        "origen_item_id" => $itemId,

                        "producto_id" => $item["producto_id"],

                        "nombre" => $item["nombre"],

                        "cantidad_origen" =>
                            $this->textoCantidadEntrega(
                                $normalizado["cantidad_origen"]
                            ),

                        "unidad_origen" => $item["unidad"],

                        "cantidad" =>
                            $this->textoCantidadEntrega(
                                $normalizado["cantidad"]
                            ),

                        "unidad" => $normalizado["unidad"],

                        "presentacion_id" =>
                            $normalizado["presentacion_id"]
                    ];
                }
            }

            if (!$partidas) {

                throw new InvalidArgumentException(
                    "No hay material pendiente para entregar."
                );
            }

            // GENERAR DETALLE DE LA ENTREGA

            $detalle = json_encode(

                [
                    "version" => 1,
                    "modo" => $modo,
                    "items" => $partidas
                ],

                JSON_UNESCAPED_UNICODE |
                JSON_THROW_ON_ERROR
            );

            // REGISTRAR ENTREGA

            $stmt = $this->ejecutarSqlVenta(
                "INSERT INTO entregas (

                    corp_id,
                    origen_tipo,
                    origen_id,
                    solicitud_id,
                    solicitud_hash,
                    detalle,
                    observaciones,
                    usuario_id

                 ) VALUES (?, 'VENTA', ?, ?, ?, ?, ?, ?)",

                "sissssi",

                [
                    $corp,
                    $ventaId,
                    $solicitud,
                    $hash,
                    $detalle,
                    $observaciones,
                    $this->usuarioOperador
                ]
            );

            $id = (int)$stmt->insert_id;

            $stmt->close();

            $json = [
                "status" => "ok",
                "answer" => "Entrega registrada correctamente.",
                "code" => 200,

                "results" => [
                    "id" => $id,

                    "folio" => "EN-" . str_pad(
                        (string)$id,
                        6,
                        "0",
                        STR_PAD_LEFT
                    ),

                    "venta_id" => $ventaId,

                    "duplicada" => false
                ]
            ];

        } catch (Throwable $e) {

            $json = $this->errorEntrega($e);

        } finally {

            $this->valeLiberar($bloqueo);
        }

        return $json;
    }

        // REPORTES FINANCIEROS

    private function errorReporteFinanciero(Throwable $e): array {

        $code = 500;
        $answer = "No fue posible generar el reporte financiero.";

        if ($e instanceof InvalidArgumentException) {
            $code = 400;
            $answer = $e->getMessage();
        } elseif ($e instanceof DomainException) {
            $code = 403;
            $answer = $e->getMessage();
        }

        return [
            "status" => $code === 500 ? "error" : "warning",
            "answer" => $answer,
            "code" => $code
        ];
    }

    private function contextoReporteFinanciero(): array {

        if (!$this->conn) {
            throw new RuntimeException("Sin conexión con MySQL.");
        }

        $this->exigirAdminClientes();

        $corp = $this->corpClientes();

        $empresa = $this->filaCosteo(
            "SELECT nombre, razon_social, rfc,
                    direccion, colonia, municipio,
                    estado, codigo_postal, img_empresa
             FROM corporativos
             WHERE corp_id = ?
               AND id = 1
               AND activo = 1
               AND eliminado = 0
             LIMIT 1",
            [$corp]
        );

        if (!$empresa) {
            throw new RuntimeException(
                "No se encontró la información de la sucursal."
            );
        }

        $cajas = $this->filasCosteo(
            "SELECT id, name AS nombre, is_active AS activo
             FROM cash_registers
             WHERE corp_id = ?
               AND kind = 'CASH'
             ORDER BY is_active DESC, name ASC",
            [$corp]
        );

        $usuarios = $this->filasCosteo(
            "SELECT u.usuario_id AS id,
                    COALESCE(
                        NULLIF(MAX(TRIM(CONCAT_WS(
                            ' ', c.nombre, c.apellidos
                        ))), ''),
                        CONCAT('Usuario #', u.usuario_id)
                    ) AS nombre
             FROM (
                 SELECT user_id AS usuario_id
                 FROM cash_flows
                 WHERE corp_id = ?

                 UNION

                 SELECT user_id
                 FROM account_moves
                 WHERE corp_id = ?

                 UNION

                 SELECT user_id
                 FROM sales
                 WHERE corp_id = ?
             ) u
             LEFT JOIN colaboradores c
                ON c.corp_id = ?
               AND c.usuario_id = u.usuario_id
             WHERE u.usuario_id > 0
             GROUP BY u.usuario_id
             ORDER BY nombre ASC",
            [$corp, $corp, $corp, $corp]
        );

        foreach ($usuarios as &$usuario) {

    if (
        (int)$usuario["id"] === $this->usuarioOperador &&
        $this->nombreOperador !== ""
    ) {

        $usuario["nombre"] = $this->nombreOperador;
    }
}

unset($usuario);

        return [
            "hoy" => date("Y-m-d"),
            "sucursal" => $this->nombreSucursal,
            "empresa" => $empresa,
            "cajas" => $cajas,
            "usuarios" => $usuarios
        ];
    }

    public function getContextoReportes(): array {

        try {

            return [
                "status" => "ok",
                "results" => $this->contextoReporteFinanciero(),
                "code" => 200
            ];

        } catch (Throwable $e) {

            return $this->errorReporteFinanciero($e);

        }
    }

    private function centavosReporte($valor): int {

        $valor = (string)$valor;

        if (!preg_match(
            '/^(-?)(\d{1,13})(?:\.(\d{1,2})0*)?$/D',
            $valor,
            $partes
        )) {
            throw new RuntimeException(
                "Se encontró un importe monetario inválido."
            );
        }

        $centavos = ((int)$partes[2] * 100)
            + (int)str_pad($partes[3] ?? "", 2, "0");

        return $partes[1] === "-"
            ? -$centavos
            : $centavos;
    }

        private function analizarTendenciaReporte(
        array $tendencia,
        string $inicio,
        string $fin
    ): array {

        $desde = new DateTimeImmutable($inicio);
        $hasta = new DateTimeImmutable($fin);

        $mensual = $desde->diff($hasta)->days > 31;

        $formato = $mensual ? "Y-m" : "Y-m-d";

        $cursor = $mensual
            ? $desde->modify("first day of this month")
            : $desde;

        $registros = array_column(
            $tendencia,
            null,
            "periodo"
        );

        $serie = [];
        $ingresos = 0;
        $egresos = 0;

        while ($cursor <= $hasta) {

            $periodo = $cursor->format($formato);

            $fila = $registros[$periodo] ?? [];

            $entradas = (int)($fila["entradas"] ?? 0);
            $salidas = (int)($fila["salidas"] ?? 0);

            $ingresos += $entradas;
            $egresos += $salidas;

            $serie[] = [
                "periodo" => $periodo,
                "entradas" => $entradas,
                "salidas" => $salidas,
                "ingresos_acumulados" => $ingresos,
                "egresos_acumulados" => $egresos,
                "flujo_acumulado" => $ingresos - $egresos
            ];

            $cursor = $cursor->modify(
                $mensual ? "+1 month" : "+1 day"
            );
        }

        $estado = "SIN_MOVIMIENTOS";

        if ($ingresos > 0 || $egresos > 0) {

            if ($egresos === 0) {
                $estado = "SIN_EGRESOS";
            } else {
                $estado = $ingresos >= $egresos
                    ? "CUBIERTO"
                    : "DEFICIT";
            }
        }

        return [
            "agrupacion" => $mensual ? "MES" : "DIA",
            "ingresos" => $ingresos,
            "egresos" => $egresos,
            "neto" => $ingresos - $egresos,
            "cobertura" => $egresos > 0
                ? round(($ingresos / $egresos) * 100, 1)
                : null,
            "faltante" => max(0, $egresos - $ingresos),
            "excedente" => max(0, $ingresos - $egresos),
            "estado" => $estado,
            "serie" => $serie
        ];
    }

    private function tendenciaResumenFinanciero(
        string $corp,
        string $inicio,
        string $fin
    ): array {

        $desde = new DateTimeImmutable($inicio);
        $hasta = new DateTimeImmutable($fin);

        $finExclusivo = $hasta
            ->modify("+1 day")
            ->format("Y-m-d");

        $formato = $desde->diff($hasta)->days > 31
            ? "%Y-%m"
            : "%Y-%m-%d";

        $filas = $this->filasCosteo(
            "SELECT
                DATE_FORMAT(t.fecha, '$formato') AS periodo,

                COALESCE(SUM(
                    CASE
                        WHEN t.sentido = 'IN' THEN t.importe
                        ELSE 0
                    END
                ), 0) AS entradas,

                COALESCE(SUM(
                    CASE
                        WHEN t.sentido = 'OUT' THEN t.importe
                        ELSE 0
                    END
                ), 0) AS salidas

             FROM (

                 SELECT
                     f.created_at AS fecha,
                     f.type AS sentido,
                     f.amount AS importe

                 FROM cash_flows f

                 INNER JOIN cash_registers r
                    ON r.corp_id = f.corp_id
                   AND r.id = f.cash_register_id
                   AND r.kind = 'CASH'

                 WHERE f.corp_id = ?
                   AND f.created_at >= ?
                   AND f.created_at < ?
                   AND f.type IN ('IN', 'OUT')
                   AND COALESCE(f.reference, '') <> 'AJUSTE_APERTURA'

                 UNION ALL

                 SELECT
                     m.date AS fecha,

                     CASE
                         WHEN m.type = 'SALIDA' THEN 'OUT'
                         ELSE 'IN'
                     END AS sentido,

                     m.amount AS importe

                 FROM account_moves m

                 WHERE m.corp_id = ?
                   AND m.origin = 'BANCO'
                   AND m.status = 'PAGADO'
                   AND m.type IN ('VENTA', 'ENTRADA', 'SALIDA')
                   AND m.date >= ?
                   AND m.date < ?

             ) t

             GROUP BY periodo
             ORDER BY periodo ASC",

            [
                $corp, $inicio, $finExclusivo,
                $corp, $inicio, $finExclusivo
            ]
        );

        foreach ($filas as &$fila) {

            $fila["entradas"] = $this->centavosReporte(
                $fila["entradas"]
            );

            $fila["salidas"] = $this->centavosReporte(
                $fila["salidas"]
            );
        }

        unset($fila);

        return $this->analizarTendenciaReporte(
            $filas,
            $inicio,
            $fin
        );
    }

        private function carteraReporteFinanciero(
        string $corp,
        string $inicio,
        string $finExclusivo
    ): array {

        $resultado = [
            "consultado" => date("Y-m-d H:i:s"),
            "cobrar" => [],
            "pagar" => []
        ];

        foreach ([
            "cobrar" => "receivables",
            "pagar" => "payables"
        ] as $tipo => $tabla) {

            $filas = $this->filasCosteo(
                "SELECT
                    CASE
                        WHEN created_at < ? THEN 'anteriores'
                        ELSE 'periodo'
                    END AS grupo,

                    COUNT(*) AS cantidad,

                    COALESCE(
                        SUM(pending_amount), 0
                    ) AS saldo

                 FROM `$tabla`
                 WHERE corp_id = ?
                   AND status <> 'CANCELADO'
                   AND pending_amount > 0
                   AND created_at < ?

                 GROUP BY grupo",

                [$inicio, $corp, $finExclusivo]
            );

            $resultado[$tipo] = [
                "periodo" => [
                    "cantidad" => 0,
                    "saldo" => 0
                ],
                "anteriores" => [
                    "cantidad" => 0,
                    "saldo" => 0
                ],
                "total" => 0
            ];

            foreach ($filas as $fila) {

                $saldo = $this->centavosReporte(
                    $fila["saldo"]
                );

                $resultado[$tipo][$fila["grupo"]] = [
                    "cantidad" => (int)$fila["cantidad"],
                    "saldo" => $saldo
                ];

                $resultado[$tipo]["total"] += $saldo;
            }
        }

        return $resultado;
    }

    private function cuentasReporteFinanciero(
        string $corp,
        string $inicio,
        string $finExclusivo,
        string $caja,
        string $usuario,
        array $movimientos
    ): array {

        $cuentas = [];

        if ($caja !== "BANCO") {

            $sql = "
                SELECT
                    r.id,
                    r.name AS nombre,
                    r.current_balance AS saldo_actual,
                    r.is_active AS activo,

                    COALESCE(SUM(
                        CASE
                            WHEN f.type = 'IN' THEN f.amount
                            WHEN f.type = 'OUT' THEN -f.amount
                            ELSE 0
                        END
                    ), 0) AS posteriores_inicio,

                    COALESCE(SUM(
                        CASE
                            WHEN f.created_at >= ? THEN
                                CASE
                                    WHEN f.type = 'IN' THEN f.amount
                                    WHEN f.type = 'OUT' THEN -f.amount
                                    ELSE 0
                                END
                            ELSE 0
                        END
                    ), 0) AS posteriores_fin

                FROM cash_registers r

                LEFT JOIN cash_flows f
                    ON f.corp_id = r.corp_id
                   AND f.cash_register_id = r.id
                   AND f.created_at >= ?

                WHERE r.corp_id = ?
                  AND r.kind = 'CASH'
            ";

            $parametros = [
                $finExclusivo,
                $inicio,
                $corp
            ];

            if ($caja !== "TODAS") {

                $sql .= " AND r.id = ?";
                $parametros[] = $caja;
            }

            $sql .= "
                GROUP BY r.id,
                         r.name,
                         r.current_balance,
                         r.is_active

                ORDER BY r.is_active DESC, r.name ASC
            ";

            $filas = $this->filasCosteo(
                $sql,
                $parametros
            );

            foreach ($filas as $fila) {

                $saldoActual = $this->centavosReporte(
                    $fila["saldo_actual"]
                );

                $clave = "CAJA:" . $fila["id"];

                $cuentas[$clave] = [
                    "nombre" => $fila["nombre"],
                    "activo" => (int)$fila["activo"],
                    "origen" => "CAJA",

                    "saldo_inicial" => $usuario === "0"
                        ? $saldoActual - $this->centavosReporte(
                            $fila["posteriores_inicio"]
                        )
                        : null,

                    "entradas" => 0,
                    "salidas" => 0,

                    "saldo_final" => $usuario === "0"
                        ? $saldoActual - $this->centavosReporte(
                            $fila["posteriores_fin"]
                        )
                        : null
                ];
            }
        }

        if (in_array($caja, ["TODAS", "BANCO"], true)) {

            $cuentas["BANCO"] = [
                "nombre" => "Banco (sin cuenta identificada)",
                "activo" => null,
                "origen" => "BANCO",
                "saldo_inicial" => null,
                "entradas" => 0,
                "salidas" => 0,
                "saldo_final" => null
            ];
        }

        foreach ($movimientos as $m) {

            $clave = $m["origen"] === "CAJA"
                ? "CAJA:" . $m["cuenta_id"]
                : "BANCO";

            if (!isset($cuentas[$clave])) {
                continue;
            }

            $cuentas[$clave]["entradas"] += $m["entrada"];
            $cuentas[$clave]["salidas"] += $m["salida"];
        }

        return array_values($cuentas);
    }

    private function grupoMovimientoReporte(array $m): string {

        if (
            $m["origen"] === "CAJA" &&
            $m["folio"] === "AJUSTE_APERTURA"
        ) {
            return "Ajustes de apertura";
        }

        $tipo = (string)($m["tipo_contable"] ?? "");
        $vinculo = (string)($m["vinculo"] ?? "");
        $categoria = (string)($m["categoria"] ?? "");

        if ($tipo === "VENTA" && $m["sentido"] === "IN") {
            return "Cobros de ventas";
        }

        if ($vinculo === "CXC" && $m["sentido"] === "IN") {
            return "Abonos de clientes";
        }

        if ($vinculo === "CXP" && $m["sentido"] === "OUT") {
            return "Pagos a proveedores";
        }

        if ($vinculo === "VENTA" && $m["sentido"] === "OUT") {
            return "Reembolsos de ventas";
        }

        $categorias = $this->categoriasHistoricasEgreso();

        if (
    $m["sentido"] === "OUT" &&
    isset($categorias[$categoria])
) {

    return "Gasto: " . $categorias[$categoria];
}

        if (
    $m["sentido"] === "OUT" &&
    preg_match('/^CAT_[0-9]+$/D', $categoria)
) {

    $nombre = trim(
        (string)($m["categoria_nombre"] ?? "")
    );

    if ($nombre !== "") {

        return "Gasto: " . $nombre;
    }
}

        if ($tipo === "") {
            return "Movimientos sin clasificar";
        }

        return $m["sentido"] === "IN"
            ? "Otros ingresos"
            : "Otros egresos";
    }

    public function getReporteFinanciero(array $data): array {

        $transaccion = false;

        try {

            $contexto = $this->contextoReporteFinanciero();
            $corp = $this->corpClientes();

            $inicio = $data["fecha_inicio"] ?? "";
            $fin = $data["fecha_fin"] ?? "";

            if (!is_string($inicio) || !is_string($fin)) {
                throw new InvalidArgumentException(
                    "Selecciona un periodo válido."
                );
            }

            $desde = DateTimeImmutable::createFromFormat(
                "!Y-m-d", $inicio
            );

            $hasta = DateTimeImmutable::createFromFormat(
                "!Y-m-d", $fin
            );

            if (
                !$desde ||
                !$hasta ||
                $desde->format("Y-m-d") !== $inicio ||
                $hasta->format("Y-m-d") !== $fin ||
                $inicio > $fin ||
                $fin > $contexto["hoy"]
            ) {
                throw new InvalidArgumentException(
                    "Selecciona un rango de fechas válido."
                );
            }

            if ($desde->diff($hasta)->days > 365) {
                throw new InvalidArgumentException(
                    "Selecciona un periodo máximo de 366 días."
                );
            }

            $finExclusivo = $hasta
                ->modify("+1 day")->format("Y-m-d");

            // VALIDAR CAJA Y USUARIO

            $caja = $data["caja"] ?? "TODAS";
            $usuario = $data["usuario"] ?? "0";

            if (!is_string($caja) || !is_string($usuario)) {
                throw new InvalidArgumentException(
                    "Los filtros seleccionados no son válidos."
                );
            }

            $cajas = array_column(
                $contexto["cajas"], "nombre", "id"
            );

            $usuarios = array_column(
                $contexto["usuarios"], "nombre", "id"
            );

            if (
                !in_array($caja, ["TODAS", "BANCO"], true) &&
                !isset($cajas[$caja])
            ) {
                throw new InvalidArgumentException(
                    "La caja seleccionada no está disponible."
                );
            }

            if ($usuario !== "0" && !isset($usuarios[$usuario])) {
                throw new InvalidArgumentException(
                    "El usuario seleccionado no es válido."
                );
            }

            $tipoReporte = $data["tipo_reporte"] ?? "GENERAL";

            if (!in_array(
                $tipoReporte,
                ["GENERAL", "PRODUCTOS", "CLIENTES", "MOVIMIENTOS"],
                true
            )) {

                throw new InvalidArgumentException(
                    "El tipo de reporte no es válido."
                );
            }

            if (
    $caja === "BANCO" &&
    in_array($tipoReporte, ["PRODUCTOS", "CLIENTES"], true)
) {

    throw new InvalidArgumentException(
        "El ranking no está disponible con el filtro bancario."
    );
}

            // MANTENER UNA LECTURA CONSISTENTE EN INNODB

            if (!$this->conn->begin_transaction(
                MYSQLI_TRANS_START_READ_ONLY |
                MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT
            )) {
                throw new RuntimeException(
                    "No se pudo iniciar la consulta."
                );
            }

            $transaccion = true;
            $movimientos = [];

            // MOVIMIENTOS REALES DE EFECTIVO

            if ($caja !== "BANCO") {

                $sql = "
                    SELECT
                        f.id,
                        f.created_at AS fecha,
                        'CAJA' AS origen,
                        r.name AS cuenta,
                        f.cash_register_id AS cuenta_id,
                        m.reference AS referencia_externa,
                        m.id AS movimiento_contable_id,
                        f.user_id,
                        f.type AS sentido,
                        f.amount AS importe,
                        f.reference AS folio,
                        f.description AS concepto,
                        m.type AS tipo_contable,
                        m.link_type AS vinculo,
                        m.expense_category AS categoria,
m.note AS categoria_nombre
                    FROM cash_flows f

                    INNER JOIN cash_registers r
                        ON r.corp_id = f.corp_id
                       AND r.id = f.cash_register_id
                       AND r.kind = 'CASH'

                    LEFT JOIN account_moves m
                        ON m.corp_id = f.corp_id
                       AND m.id = (
                           SELECT IF(
                               COUNT(*) = 1,
                               MIN(a.id),
                               NULL
                           )
                           FROM account_moves a
                           WHERE a.corp_id = f.corp_id
                             AND a.ticket_number = f.reference
                             AND a.cash_register_id = f.cash_register_id
                             AND a.user_id = f.user_id
                             AND a.amount = f.amount
                             AND a.origin = 'CAJA'
                             AND a.status = 'PAGADO'
                             AND (
                                 (
                                     f.type = 'IN' AND
                                     a.type IN ('VENTA', 'ENTRADA')
                                 )
                                 OR
                                 (
                                     f.type = 'OUT' AND
                                     a.type = 'SALIDA'
                                 )
                             )
                       )

                    WHERE f.corp_id = ?
                      AND f.created_at >= ?
                      AND f.created_at < ?
                      AND f.type IN ('IN', 'OUT')
                ";

                $parametros = [$corp, $inicio, $finExclusivo];

                if ($caja !== "TODAS") {
                    $sql .= " AND f.cash_register_id = ?";
                    $parametros[] = $caja;
                }

                if ($usuario !== "0") {
                    $sql .= " AND f.user_id = ?";
                    $parametros[] = $usuario;
                }

                $sql .= "
                    ORDER BY f.created_at, f.id
                    LIMIT 5001
                ";

                $movimientos = $this->filasCosteo(
                    $sql, $parametros
                );
            }

            // MOVIMIENTOS BANCARIOS

            if (in_array($caja, ["TODAS", "BANCO"], true)) {

                $sql = "
                    SELECT
                        m.id,
                        m.date AS fecha,
                        'BANCO' AS origen,
                        'Banco' AS cuenta,
                        NULL AS cuenta_id,
                        m.reference AS referencia_externa,
                        m.id AS movimiento_contable_id,
                        m.user_id,
                        CASE
                            WHEN m.type = 'SALIDA' THEN 'OUT'
                            ELSE 'IN'
                        END AS sentido,
                        m.amount AS importe,
                        m.ticket_number AS folio,
                        COALESCE(
                            NULLIF(m.note, ''),
                            m.reference,
                            ''
                        ) AS concepto,
                        m.type AS tipo_contable,
                        m.link_type AS vinculo,
                       m.expense_category AS categoria,
m.note AS categoria_nombre

                    FROM account_moves m

                    WHERE m.corp_id = ?
                      AND m.origin = 'BANCO'
                      AND m.status = 'PAGADO'
                      AND m.type IN ('VENTA', 'ENTRADA', 'SALIDA')
                      AND m.date >= ?
                      AND m.date < ?
                ";

                $parametros = [$corp, $inicio, $finExclusivo];

                if ($usuario !== "0") {
                    $sql .= " AND m.user_id = ?";
                    $parametros[] = $usuario;
                }

                $sql .= "
                    ORDER BY m.date, m.id
                    LIMIT 5001
                ";

                $movimientos = array_merge(
                    $movimientos,
                    $this->filasCosteo($sql, $parametros)
                );
            }

            if (count($movimientos) > 5000) {
                throw new InvalidArgumentException(
                    "El reporte supera los 5,000 movimientos. " .
                    "Selecciona un periodo más corto."
                );
            }

            usort($movimientos, function ($a, $b) {

                return strcmp($a["fecha"], $b["fecha"])
                    ?: strcmp($a["origen"], $b["origen"])
                    ?: ((int)$a["id"] <=> (int)$b["id"]);

            });

            // CONCENTRAR LOS MOVIMIENTOS EN CENTAVOS

            $resumen = [
                "saldo_inicial" => null,
                "saldo_final" => null,
                "caja_ingresos" => 0,
                "caja_egresos" => 0,
                "banco_ingresos" => 0,
                "banco_egresos" => 0,
                "ajustes_entrada" => 0,
                "ajustes_salida" => 0,
                "ingresos" => 0,
                "egresos" => 0,
                "flujo_neto" => 0,
                "conciliado" => null
            ];

            $concentrado = [];
            $porCuenta = [];
            $porUsuario = [];
            $tendencia = [];

            foreach ($movimientos as &$m) {

                $importe = $this->centavosReporte($m["importe"]);

                if ($importe < 0) {
                    throw new RuntimeException(
                        "Se encontró un movimiento negativo."
                    );
                }

                $grupo = $this->grupoMovimientoReporte($m);
                $entrada = $m["sentido"] === "IN";
                $ajuste = $grupo === "Ajustes de apertura";

                $cuenta = (string)$m["cuenta"];

                $nombreUsuario = $usuarios[$m["user_id"]]
                    ?? "Sin usuario";

                $m["importe"] = $importe;
                $m["entrada"] = $entrada ? $importe : 0;
                $m["salida"] = $entrada ? 0 : $importe;
                $m["grupo"] = $grupo;
                $m["usuario"] = $nombreUsuario;

                $m["identificador"] = (
                    $m["origen"] === "CAJA" ? "CF-" : "AM-"
                ) . $m["id"];

                $m["referencia_externa"] = (string)(
                    $m["referencia_externa"] ?? ""
                );

                $m["folio"] = (string)($m["folio"] ?? "");

                if ($ajuste) {

                    $campo = $entrada
                        ? "ajustes_entrada"
                        : "ajustes_salida";

                    $resumen[$campo] += $importe;

                } else {

                    $campo = strtolower($m["origen"])
                        . ($entrada ? "_ingresos" : "_egresos");

                    $resumen[$campo] += $importe;

                    $resumen[
                        $entrada ? "ingresos" : "egresos"
                    ] += $importe;
                }

                // AGRUPAR POR CONCEPTO, CAJA Y USUARIO

                foreach ([
                    "concepto" => $grupo,
                    "cuenta" => $cuenta,
                    "usuario" => (string)($m["user_id"] ?? "0")
                ] as $tipo => $clave) {

                    if ($tipo === "concepto") {
                        $lista = &$concentrado;
                        $nombre = $grupo;
                    } elseif ($tipo === "cuenta") {
                        $lista = &$porCuenta;
                        $nombre = $cuenta;
                        $clave = $m["origen"] === "CAJA" ? "CAJA:" . $m["cuenta_id"] : "BANCO";
                    } else {
                        $lista = &$porUsuario;
                        $nombre = $nombreUsuario;
                    }

                    if (!isset($lista[$clave])) {
                        $lista[$clave] = [
                            "nombre" => $nombre,
                            "entradas" => 0,
                            "salidas" => 0,
                            "cantidad" => 0
                        ];
                    }

                    $lista[$clave][
                        $entrada ? "entradas" : "salidas"
                    ] += $importe;

                    $lista[$clave]["cantidad"]++;

                    unset($lista);
                }

                // EVOLUCIÓN DEL FLUJO SIN AJUSTES DE APERTURA

                if (!$ajuste) {

                    $clave = substr(
                        $m["fecha"],
                        0,
                        $desde->diff($hasta)->days > 31 ? 7 : 10
                    );

                    if (!isset($tendencia[$clave])) {

                        $tendencia[$clave] = [
                            "periodo" => $clave,
                            "entradas" => 0,
                            "salidas" => 0
                        ];
                    }

                    $tendencia[$clave][
                        $entrada ? "entradas" : "salidas"
                    ] += $importe;
                }
            }

            unset($m);

            $resumen["flujo_neto"] =
                $resumen["ingresos"] - $resumen["egresos"];

            // RECONSTRUIR SALDOS DEL EFECTIVO

            // No existe un saldo individual por cada usuario.
            // Tampoco tenemos un libro de saldos bancarios.

            if ($usuario === "0" && $caja !== "BANCO") {

                $sql = "
                    SELECT COALESCE(SUM(current_balance), 0) saldo
                    FROM cash_registers
                    WHERE corp_id = ?
                      AND kind = 'CASH'
                ";

                $parametros = [$corp];

                if ($caja !== "TODAS") {
                    $sql .= " AND id = ?";
                    $parametros[] = $caja;
                }

                $saldo = $this->filaCosteo($sql, $parametros);

                $saldoActual = $this->centavosReporte(
                    $saldo["saldo"]
                );

                $sql = "
                    SELECT
                        COALESCE(SUM(
                            CASE
                                WHEN f.type = 'IN' THEN f.amount
                                WHEN f.type = 'OUT' THEN -f.amount
                                ELSE 0
                            END
                        ), 0) desde_inicio,

                        COALESCE(SUM(
                            CASE
                                WHEN f.created_at >= ? THEN
                                    CASE
                                        WHEN f.type = 'IN' THEN f.amount
                                        WHEN f.type = 'OUT' THEN -f.amount
                                        ELSE 0
                                    END
                                ELSE 0
                            END
                        ), 0) desde_fin

                    FROM cash_flows f

                    INNER JOIN cash_registers r
                        ON r.corp_id = f.corp_id
                       AND r.id = f.cash_register_id
                       AND r.kind = 'CASH'

                    WHERE f.corp_id = ?
                      AND f.created_at >= ?
                ";

                $parametros = [$finExclusivo, $corp, $inicio];

                if ($caja !== "TODAS") {
                    $sql .= " AND f.cash_register_id = ?";
                    $parametros[] = $caja;
                }

                $posteriores = $this->filaCosteo(
                    $sql, $parametros
                );

                $resumen["saldo_inicial"] =
                    $saldoActual - $this->centavosReporte(
                        $posteriores["desde_inicio"]
                    );

                $resumen["saldo_final"] =
                    $saldoActual - $this->centavosReporte(
                        $posteriores["desde_fin"]
                    );

                $reconstruido =
                    $resumen["saldo_inicial"]
                    + $resumen["caja_ingresos"]
                    - $resumen["caja_egresos"]
                    + $resumen["ajustes_entrada"]
                    - $resumen["ajustes_salida"];

                $resumen["conciliado"] =
                    $reconstruido === $resumen["saldo_final"];
            }

            // VENTAS REGISTRADAS Y PRODUCTOS MÁS VENDIDOS

            $ventas = null;
            $productos = [];
            $clientes = [];
            
            $limiteProductos = $tipoReporte === "PRODUCTOS" ? 5001 : 10;
            $limiteClientes = $tipoReporte === "CLIENTES" ? 5001 : 10;

            if ($caja !== "BANCO") {

                $where = "
                    WHERE s.corp_id = ?
                      AND s.eliminado = 0
                      AND s.cancelado = 0
                      AND s.created_at >= ?
                      AND s.created_at < ?
                ";

                $parametros = [$corp, $inicio, $finExclusivo];

                if ($usuario !== "0") {
                    $where .= " AND s.user_id = ?";
                    $parametros[] = $usuario;
                }

                if ($caja !== "TODAS") {
                    $where .= " AND s.cash_register_id = ?";
                    $parametros[] = $caja;
                }

                $ventas = $this->filaCosteo(
                    "SELECT COUNT(*) AS cantidad,
                            COALESCE(SUM(s.total_amount), 0) AS importe
                     FROM sales s" . $where,
                    $parametros
                );

                $ventas["importe"] = $this->centavosReporte(
                    $ventas["importe"]
                );

                $productos = $this->filasCosteo(
                    "SELECT
                        COALESCE(
                            NULLIF(TRIM(si.manual_name), ''),
                            'Artículo sin descripción'
                        ) AS nombre,
                        si.manual_code AS codigo,
                        si.unit_code AS unidad,
                        SUM(si.quantity) AS cantidad,
                        SUM(si.total) AS importe

                     FROM sales s

                     INNER JOIN sale_items si
                        ON si.corp_id = s.corp_id
                       AND si.sale_id = s.id

                     " . $where . "

                     AND COALESCE(si.es_flete, 0) = 0

                     GROUP BY si.product_id,
                              si.manual_name,
                              si.manual_code,
                              si.unit_code

                     ORDER BY importe DESC, nombre ASC
                     LIMIT " . $limiteProductos,

                    $parametros
                );

                foreach ($productos as &$p) {
                    $p["importe"] = $this->centavosReporte(
                        $p["importe"]
                    );
                }

                $clientes = $this->filasCosteo(
                    "SELECT
                        s.cliente_id AS id,

                        COALESCE(
                            NULLIF(MAX(TRIM(s.client_name)), ''),
                            CONCAT('Cliente #', s.cliente_id)
                        ) AS nombre,

                        COUNT(*) AS cantidad,

                        COALESCE(
                            SUM(s.total_amount), 0
                        ) AS importe

                     FROM sales s" . $where . "

                     AND s.cliente_id IS NOT NULL
                     AND s.cliente_id > 0

                     GROUP BY s.cliente_id

                     ORDER BY importe DESC,
                              nombre ASC,
                              s.cliente_id ASC

                     LIMIT " . $limiteClientes,

                    $parametros
                );

                foreach ($clientes as &$cliente) {

                    $cliente["cantidad"] = (int)$cliente["cantidad"];

                    $cliente["importe"] = $this->centavosReporte(
                        $cliente["importe"]
                    );
                }

                unset($cliente);

                if (count($productos) > 5000 || count($clientes) > 5000) {

                    throw new InvalidArgumentException(
                        "El ranking supera los 5,000 registros. " .
                        "Selecciona un periodo más corto."
                    );
                }

                unset($p);
            }

            $estadoCuentas = $this->cuentasReporteFinanciero(
                $corp,
                $inicio,
                $finExclusivo,
                $caja,
                $usuario,
                $movimientos
            );

            $cartera = null;

            if ($caja === "TODAS" && $usuario === "0") {

                $cartera = $this->carteraReporteFinanciero(
                    $corp,
                    $inicio,
                    $finExclusivo
                );
            }

            // TERMINAR LA LECTURA

            $this->conn->commit();
            $transaccion = false;

            // ANÁLISIS AUTOMÁTICO DEL FLUJO DEL PERIODO

            $analitica = $this->analizarTendenciaReporte(
                array_values($tendencia),
                $inicio,
                $fin
            );

            return [
                "status" => "ok",
                "code" => 200,
                "results" => [
                    "empresa" => $contexto["empresa"],
                    "sucursal" => $contexto["sucursal"],
                    "generado" => date("Y-m-d H:i:s"),
                    "operador" => $this->nombreOperador,
                    "periodo" => [
                        "inicio" => $inicio,
                        "fin" => $fin
                    ],
                    "filtros" => [
                        "caja" => $caja === "TODAS"
                            ? "Todas las cajas y bancos"
                            : ($caja === "BANCO"
                                ? "Banco"
                                : $cajas[$caja]),

                        "usuario" => $usuario === "0"
                            ? "Todos los usuarios"
                            : $usuarios[$usuario]
                    ],
                    "resumen" => $resumen,
                    "ventas" => $ventas,
                    "tipo_reporte" => $tipoReporte,
"productos" => $productos,
"clientes" => $clientes,
"estado_cuentas" => $estadoCuentas,
"cartera" => $cartera,
                    "concentrado" => array_values($concentrado),
                    "por_cuenta" => array_values($porCuenta),
                    "por_usuario" => array_values($porUsuario),
                    "tendencia" => array_values($tendencia),
                    "movimientos" => $movimientos,
                    "equilibrio" => null,
                    "analitica" => $analitica
                ]
            ];

        } catch (Throwable $e) {

            if ($transaccion) {
                $this->conn->rollback();
            }

            return $this->errorReporteFinanciero($e);
        }
    }

        private function calcularEquilibrioReporte(
        array $data,
        string $caja,
        string $usuario
    ): ?array {

        if ($caja !== "TODAS" || $usuario !== "0") {
            return null;
        }

        $fijos = $data["costos_fijos"] ?? "";
        $margen = $data["margen_contribucion"] ?? "";
        $ventas = $data["ventas_netas"] ?? "";

        if ($fijos === "" && $margen === "" && $ventas === "") {
            return null;
        }

        if (
            !is_string($fijos) ||
            !is_string($margen) ||
            !is_string($ventas) ||
            !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $fijos) ||
            !preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $margen)
        ) {
            throw new InvalidArgumentException(
                "Ingresa los costos fijos y un margen válido."
            );
        }

        $porcentaje = (float)$margen;

        if ($porcentaje <= 0 || $porcentaje > 100) {
            throw new InvalidArgumentException(
                "El margen de contribución debe ser mayor a 0 y máximo 100%."
            );
        }

        $costosFijos = $this->centavosReporte($fijos);

        $objetivo = (int)ceil(
            $costosFijos / ($porcentaje / 100)
        );

        $ventasNetas = null;
        $resultadoEstimado = null;
        $faltante = null;

        if ($ventas !== "") {

            if (!preg_match(
                '/^\d{1,10}(?:\.\d{1,2})?$/D',
                $ventas
            )) {
                throw new InvalidArgumentException(
                    "El importe de ventas netas no es válido."
                );
            }

            $ventasNetas = $this->centavosReporte($ventas);

            $resultadoEstimado = (int)round(
                $ventasNetas * ($porcentaje / 100)
            ) - $costosFijos;

            $faltante = max(
                0, $objetivo - $ventasNetas
            );
        }

        return [
            "costos_fijos" => $costosFijos,
            "margen" => $porcentaje,
            "objetivo" => $objetivo,
            "ventas_netas" => $ventasNetas,
            "resultado_estimado" => $resultadoEstimado,
            "faltante" => $faltante
        ];
    }

        public function generarPdfReporteFinanciero(
        array $data
    ): array {

        try {

            $respuesta = $this->getReporteFinanciero($data);

            if ($respuesta["status"] !== "ok") {
                return $respuesta;
            }

            require_once __DIR__ . "/reporteFinanciero.php";

            $pdf = reporteFinanciero::generar(
                $respuesta["results"]
            );

            return [
                "status" => "ok",
                "code" => 200,
                "results" => [
                    "pdf" => $pdf
                ]
            ];

        } catch (Throwable $e) {

            return $this->errorReporteFinanciero($e);

        }
    }

}
?>