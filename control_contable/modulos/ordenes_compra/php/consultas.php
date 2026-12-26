<?php

class consultas {

    private $conn;

    private string $corpId = '';
    private string $corpOrigenId = '';

    private int $usuarioOperador = 0;
    private int $roleId = 0;

    private const MAX_TOTAL_CENTAVOS = 9999999999;

    private const CAMPOS_PARTIDAS = [
        "partida",
        "id_producto",
        "id_producto_proveedor",
        "codigo_producto",
        "codigo_proveedor",
        "codigo_barras",
        "producto",
        "descripcion_producto",
        "tipo_producto",
        "modo_precio",
        "id_presentacion",
        "cantidad",
        "unidad",
        "cantidad_base",
        "unidad_base",
        "costo_unitario",
        "monto_descuento_producto",
        "concepto_descuento",
        "importe_producto",
        "clave_prod_serv_sat",
        "clave_unidad_sat",
        "objeto_impuesto_sat",
        "tipo_iva",
        "porcentaje_iva",
        "base_iva_producto",
        "monto_iva_producto",
        "tipo_ieps",
        "valor_ieps",
        "base_ieps_producto",
        "unidad_ieps",
        "monto_ieps_producto",
        "iva_incluido",
        "ieps_incluido",
        "monto_retencion_iva_producto",
        "monto_retencion_isr_producto",
        "es_flete",
        "detalle_comercial"
    ];

    public function __construct(
        ?string $tokenColaborador = null
    ) {

        $contexto = csmExigirSesion($tokenColaborador);

        $this->corpId = (string)$contexto["csm_corp_id"];
        $this->corpOrigenId = (string)$contexto["csm_corp_origen_id"];

        $this->usuarioOperador = (int)$contexto["csm_user_id"];
        $this->roleId = (int)$contexto["csm_role_id"];

        if (
            $this->corpId === "" ||
            strlen($this->corpId) > 80 ||
            $this->usuarioOperador <= 0
        ) {

            throw new DomainException(
                "No existe un contexto corporativo válido."
            );

        }

        $this->connectToDatabase();

        $usuario = $this->fila(
            "SELECT id, role_id
             FROM users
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
                "No tienes permisos para administrar órdenes de compra."
            );

        }

        $this->roleId = (int)$usuario["role_id"];

    }

    // ========================================================
    // CONEXIÓN Y CONSULTAS
    // ========================================================

    private function connectToDatabase(): void {

        mysqli_report(
            MYSQLI_REPORT_ERROR |
            MYSQLI_REPORT_STRICT
        );

        $conexion = new conexion();

        $this->conn = $conexion->getConnection();

        if (!$this->conn || $this->conn->connect_error) {

            throw new RuntimeException(
                "No existe conexión con MySQL."
            );

        }

        $this->conn->set_charset("utf8mb4");

        $this->conn->query(
            "SET SESSION collation_connection = 'utf8mb4_general_ci'"
        );

    }

    private function ejecutar(
        string $sql,
        array $params = [],
        ?string $tipos = null
    ): mysqli_stmt {

        $stmt = $this->conn->prepare($sql);

        try {

            if ($params) {

                $params = array_values($params);

                $stmt->bind_param(
                    $tipos ?? str_repeat("s", count($params)),
                    ...$params
                );

            }

            $stmt->execute();

            return $stmt;

        } catch (Throwable $e) {

            $stmt->close();

            throw $e;

        }

    }

    private function filas(
        string $sql,
        array $params = [],
        ?string $tipos = null
    ): array {

        $stmt = $this->ejecutar($sql, $params, $tipos);

        try {

            return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        } finally {

            $stmt->close();

        }

    }

    private function fila(
        string $sql,
        array $params = []
    ): ?array {

        return $this->filas($sql, $params)[0] ?? null;

    }

    private function operacion(
        callable $funcion,
        string $mensaje
    ): array {

        $json = [];

        try {

            $json["results"] = $funcion();
            $json["status"] = "ok";
            $json["answer"] = $mensaje;
            $json["code"] = 200;

        } catch (Throwable $e) {

            $json = self::respuestaError($e);

        }

        return $json;

    }

    public static function respuestaError(
        Throwable $e
    ): array {

        $json = [];

        $json["status"] = "warning";

        if ($e instanceof DomainException) {

            $json["answer"] = $e->getMessage();
            $json["code"] = 403;

        } elseif ($e instanceof JsonException) {

            $json["answer"] = "Los datos recibidos no son válidos.";
            $json["code"] = 400;

        } elseif ($e instanceof InvalidArgumentException) {

            $json["answer"] = $e->getMessage();
            $json["code"] = 400;

        } elseif ($e instanceof OutOfBoundsException) {

            $json["answer"] = $e->getMessage();
            $json["code"] = 404;

        } elseif ($e instanceof UnexpectedValueException) {

            $json["answer"] = $e->getMessage();
            $json["code"] = 409;

        } elseif ((int)$e->getCode() === 1062) {

            $json["answer"] = "Ya existe un registro con esos datos.";
            $json["code"] = 409;

        } else {

            error_log(
                "[ORDENES_COMPRA] " . $e->getMessage()
            );

            $json["status"] = "error";
            $json["answer"] = "No fue posible completar la operación.";
            $json["code"] = 500;

        }

        return $json;

    }

    // ========================================================
    // VALIDACIONES
    // ========================================================

    private function texto(
        array $data,
        string $campo,
        int $maximo = 255,
        bool $requerido = false
    ): ?string {

        $valor = $data[$campo] ?? "";

        if (!is_string($valor)) {

            throw new InvalidArgumentException(
                "Valor inválido: " . $campo . "."
            );

        }

        $valor = trim($valor);

        if ($valor === "") {

            if ($requerido) {
                throw new InvalidArgumentException(
                    "Completa el campo " . $campo . "."
                );
            }

            return null;

        }

        if (mb_strlen($valor, "UTF-8") > $maximo) {

            throw new InvalidArgumentException(
                "El campo " . $campo . " es demasiado largo."
            );

        }

        return $valor;

    }

    private function entero(
        $valor,
        string $campo,
        int $minimo = 0,
        int $maximo = 2147483647
    ): int {

        if (!is_string($valor) && !is_int($valor)) {

            throw new InvalidArgumentException(
                "Valor inválido: " . $campo . "."
            );

        }

        $resultado = filter_var(
            $valor,
            FILTER_VALIDATE_INT,
            [
                "options" => [
                    "min_range" => $minimo,
                    "max_range" => $maximo
                ]
            ]
        );

        if ($resultado === false) {

            throw new InvalidArgumentException(
                "Valor inválido: " . $campo . "."
            );

        }

        return $resultado;

    }

    private function decimal(
        $valor,
        string $campo,
        int $enteros = 12,
        int $escala = 8
    ): string {

        if (!is_string($valor) && !is_int($valor)) {

            throw new InvalidArgumentException(
                "Valor decimal inválido: " . $campo . "."
            );

        }

        $valor = trim((string)$valor);

        $patron = '/^\d{1,' . $enteros .
            '}(?:\.\d{1,' . $escala . '})?$/D';

        if (!preg_match($patron, $valor)) {

            throw new InvalidArgumentException(
                "Revisa el importe o cantidad de " . $campo . "."
            );

        }

        $partes = explode(".", $valor, 2);

        $entero = ltrim($partes[0], "0");

        return ($entero === "" ? "0" : $entero) .
            "." .
            str_pad($partes[1] ?? "", $escala, "0");

    }

    private function centavos($valor): int {

        $partes = explode(
            ".",
            $this->decimal($valor, "importe", 8, 2),
            2
        );

        return ((int)$partes[0] * 100) + (int)$partes[1];

    }

    private function importe(int $centavos): string {

        return intdiv($centavos, 100) . "." .
            str_pad(
                (string)($centavos % 100),
                2,
                "0",
                STR_PAD_LEFT
            );

    }

    private function fecha(
        array $data,
        string $campo
    ): ?string {

        $valor = $this->texto($data, $campo, 10);

        if ($valor === null) {
            return null;
        }

        $fecha = DateTime::createFromFormat("!Y-m-d", $valor);

        if (!$fecha || $fecha->format("Y-m-d") !== $valor) {

            throw new InvalidArgumentException(
                "Fecha inválida: " . $campo . "."
            );

        }

        return $valor;

    }

    private function buscarPatron(
        string $buscar
    ): string {

        return "%" . str_replace(
            ["!", "%", "_"],
            ["!!", "!%", "!_"],
            $buscar
        ) . "%";

    }

    private function folioOrden(int $id): string {

        return "OC-" . str_pad(
            (string)$id,
            8,
            "0",
            STR_PAD_LEFT
        );

    }

    // ========================================================
    // INFORMACIÓN DEL CORPORATIVO
    // ========================================================

    private function empresa(): array {

        $empresa = $this->fila(
            "SELECT nombre, razon_social, rfc,
                    telefono, correo, direccion,
                    colonia, municipio, estado,
                    codigo_postal, img_empresa,
                    color_institucional, moneda_principal
             FROM corporativos
             WHERE corp_id = ?
               AND id = 1
               AND activo = 1
               AND eliminado = 0
             LIMIT 1",
            [$this->corpId]
        );

        if (!$empresa) {

            throw new OutOfBoundsException(
                "No se encontró la información de la empresa."
            );

        }

        return $empresa;

    }

    private function validarProveedor(int $id): void {

        if (!$this->fila(
            "SELECT id
             FROM suppliers
             WHERE corp_id = ?
               AND id = ?
               AND eliminado = 0
             LIMIT 1",
            [$this->corpId, $id]
        )) {

            throw new InvalidArgumentException(
                "El proveedor no está disponible."
            );

        }

    }

    private function validarAlmacen(int $id): array {

        $almacen = $this->fila(
            "SELECT id, nombre, sucursal_id
             FROM almacenes
             WHERE corp_id = ?
               AND id = ?
               AND activo = 1
               AND eliminado = 0
             LIMIT 1",
            [$this->corpId, $id]
        );

        if (!$almacen) {

            throw new InvalidArgumentException(
                "El almacén no está disponible."
            );

        }

        return $almacen;

    }

    private function validarComprador(int $id): void {

        if ($id === 0) {
            return;
        }

        if (!$this->fila(
            "SELECT id
             FROM colaboradores
             WHERE corp_id = ?
               AND id = ?
               AND eliminado = 0
             LIMIT 1",
            [$this->corpId, $id]
        )) {

            throw new InvalidArgumentException(
                "El comprador no está disponible."
            );

        }

    }

    // ========================================================
    // CONTEXTO GENERAL DE ÓRDENES DE COMPRA
    // ========================================================

    public function getContextoOrdenCompra(): array {

        return $this->operacion(function (): array {

            $empresa = $this->empresa();

            $proveedores = $this->filas(
                "SELECT id, name, company, legal_name, rfc
                 FROM suppliers
                 WHERE corp_id = ?
                   AND eliminado = 0
                 ORDER BY name, id",
                [$this->corpId]
            );

            $almacenes = $this->filas(
                "SELECT id, nombre, principal, sucursal_id
                 FROM almacenes
                 WHERE corp_id = ?
                   AND activo = 1
                   AND eliminado = 0
                 ORDER BY principal DESC, nombre",
                [$this->corpId]
            );

            $compradores = $this->filas(
                "SELECT id, nombre, apellidos
                 FROM colaboradores
                 WHERE corp_id = ?
                   AND eliminado = 0
                 ORDER BY nombre, apellidos",
                [$this->corpId]
            );

            return [
                "proveedores" => $proveedores,
                "almacenes" => $almacenes,
                "compradores" => $compradores,

                "empresa" => $empresa["nombre"],
                "moneda" => $empresa["moneda_principal"],
                "tipo_cambio" => "1.000000",

                "fecha_actual" => date("Y-m-d"),
                "fecha_vencimiento" => date(
                    "Y-m-d",
                    strtotime("+15 days")
                ),

                "precio_variable" => true,
                "puede_autorizar" => $this->roleId === 1
            ];

        }, "Información de compras consultada correctamente.");

    }

    // ========================================================
    // BÚSQUEDA DE PRODUCTOS
    // ========================================================

    public function buscarProductosOrdenCompra(
        array $data = []
    ): array {

        return $this->operacion(function () use ($data): array {

            $buscar = $this->texto($data, "buscar", 100) ?? "";
            $modo = $this->texto($data, "modo", 20) ?? "BUSCAR";

            if (!in_array($modo, ["BUSCAR", "BARCODE"], true)) {

                throw new InvalidArgumentException(
                    "Modo de búsqueda inválido."
                );

            }

            if (
                $buscar === "" ||
                ($modo !== "BARCODE" && mb_strlen($buscar) < 2)
            ) {
                return ["productos" => []];
            }

            $sql = "SELECT id, code, name, barcode,
                           description, unit, image_path,
                           categoria_id, tipo_producto,
                           modo_precio, public_price,

                           public_price AS precio_venta_referencia,

                           tipo_iva, tasa_iva,
                           tipo_ieps, valor_ieps,
                           precios_incluyen_impuestos,

                           1 AS precio_variable,

                           CASE

                               WHEN modo_precio = 'ESPECIAL'
                                   THEN NULL

                               WHEN public_price IS NULL
                                   OR public_price <= 0
                                   THEN NULL

                               WHEN COALESCE(valor_ieps, 0) > 0
                                   THEN NULL

                               WHEN tipo_iva = 'EXENTO'
                                   THEN public_price

                               WHEN tipo_iva = 'TASA'
                                   AND tasa_iva = 0
                                   THEN public_price

                               WHEN tipo_iva = 'TASA'
                                   AND tasa_iva BETWEEN 0 AND 100
                                   AND precios_incluyen_impuestos = 0
                                   THEN public_price

                               WHEN tipo_iva = 'TASA'
                                   AND tasa_iva BETWEEN 0 AND 100
                                   AND precios_incluyen_impuestos = 1
                                   THEN ROUND(
                                       CAST(public_price AS DECIMAL(20,8)) /
                                       (1 + tasa_iva / 100),
                                       8
                                   )

                               ELSE NULL

                           END AS costo_sugerido

                    FROM products

                    WHERE corp_id = ?
                      AND eliminado = 0";

            $params = [$this->corpId];

            if ($modo === "BARCODE") {

                $alternativo = $buscar;

                if (preg_match('/^\d{12}$/D', $buscar)) {

                    $alternativo = "0" . $buscar;

                } elseif (preg_match('/^0\d{12}$/D', $buscar)) {

                    $alternativo = substr($buscar, 1);

                }

                $sql .= " AND (barcode = ? OR barcode = ?)";

                $params[] = $buscar;
                $params[] = $alternativo;

            } else {

                $patron = $this->buscarPatron($buscar);

                $sql .= " AND (
                    name LIKE ? ESCAPE '!'
                    OR code LIKE ? ESCAPE '!'
                    OR barcode LIKE ? ESCAPE '!'
                )";

                array_push(
                    $params,
                    $patron,
                    $patron,
                    $patron
                );

            }

            $sql .= " ORDER BY name, id LIMIT 50";

            return [
                "productos" => $this->filas($sql, $params)
            ];

        }, "Productos consultados correctamente.");

    }

    private function producto(int $id): array {

        $producto = $this->fila(
            "SELECT id, code, name, barcode,
                    description, unit, tipo_producto,
                    modo_precio, public_price,
                    clave_prod_serv_sat, clave_unidad_sat,
                    objeto_impuesto_sat,
                    tipo_iva, tasa_iva,
                    tipo_ieps, valor_ieps,
                    precios_incluyen_impuestos
             FROM products
             WHERE corp_id = ?
               AND id = ?
               AND eliminado = 0
             LIMIT 1",
            [$this->corpId, $id]
        );

        if (!$producto) {

            throw new OutOfBoundsException(
                "El producto no está disponible."
            );

        }

        if (trim((string)$producto["unit"]) === "") {

            throw new InvalidArgumentException(
                "El producto no tiene una unidad configurada."
            );

        }

        return $producto;

    }

    // ========================================================
    // PRESENTACIONES DE PRODUCTOS ESPECIALES
    // ========================================================

    private function presentaciones(array $producto): array {

        $opciones = [
            [
                "id" => 0,
                "codigo" => $producto["unit"],
                "nombre" => $producto["unit"],
                "cantidad_entera" => 0,
                "factor_numerador" => 1,
                "factor_denominador" => 1
            ]
        ];

        if ($producto["modo_precio"] !== "ESPECIAL") {

            return $opciones;

        }

        $presentaciones = $this->filas(
            "SELECT p.id, p.codigo, p.nombre,
                    p.cantidad_entera,
                    p.factor_numerador,
                    p.factor_denominador

             FROM materiales_presentaciones p

             INNER JOIN materiales_costeo m
                ON m.corp_id = p.corp_id
               AND m.id = p.material_id

             WHERE m.corp_id = ?
               AND m.producto_id = ?
               AND m.unidad = ?
               AND m.activo = 1
               AND m.eliminado = 0
               AND p.activo = 1
               AND p.eliminado = 0
               AND p.permite_venta = 1
               AND p.factor_numerador > 0
               AND p.factor_denominador > 0

             ORDER BY p.factor_numerador /
                      p.factor_denominador, p.id",
            [
                $this->corpId,
                $producto["id"],
                $producto["unit"]
            ]
        );

        return array_merge($opciones, $presentaciones);

    }

    public function getPresentacionesCompra(
        array $data = []
    ): array {

        return $this->operacion(function () use ($data): array {

            $id = $this->entero(
                $data["product_id"] ?? 0,
                "product_id",
                1
            );

            $producto = $this->producto($id);

            return [
                "producto_id" => $id,
                "unidad_base" => $producto["unit"],
                "presentaciones" => $this->presentaciones($producto)
            ];

        }, "Presentaciones consultadas correctamente.");

    }

    // ========================================================
    // PREPARAR UNA PARTIDA
    // ========================================================

    private function prepararPartida(
        array $entrada,
        int $numero
    ): array {

        $flete = $this->entero(
            $entrada["es_flete"] ?? 0,
            "es_flete",
            0,
            1
        ) === 1;

        $productoId = $this->entero(
            $entrada["product_id"] ?? 0,
            "product_id"
        );

        if ((!$flete && !$productoId) || ($flete && $productoId)) {

            throw new InvalidArgumentException(
                "Revisa el producto de la partida " . $numero . "."
            );

        }

        $producto = $flete
            ? []
            : $this->producto($productoId);

        $nombre = $flete
            ? ($this->texto($entrada, "nombre", 200) ?? "FLETE")
            : $producto["name"];

        $cantidad = $this->decimal(
            $entrada["cantidad"] ?? "",
            "cantidad"
        );

        $costo = $this->decimal(
            $entrada["costo_unitario"] ?? "",
            "costo_unitario"
        );

        $descuento = $this->decimal(
            $entrada["descuento"] ?? "0",
            "descuento",
            8,
            2
        );

        if ($cantidad === "0.00000000") {

            throw new InvalidArgumentException(
                "La cantidad de " . $nombre . " debe ser mayor que cero."
            );

        }

        // VALIDAR PRESENTACIÓN

        $presentacionId = $this->entero(
            $entrada["presentacion_id"] ?? 0,
            "presentacion_id",
            0,
            4294967295
        );

        $unidadBase = $flete ? "SERV" : $producto["unit"];

        $unidad = $unidadBase;
        $numerador = 1;
        $denominador = 1;

        if ($flete && $presentacionId > 0) {

            throw new InvalidArgumentException(
                "El flete no admite presentaciones."
            );

        }

        if (!$flete && $presentacionId > 0) {

            $presentacion = null;

            foreach ($this->presentaciones($producto) as $opcion) {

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
                explode(".", $cantidad)[1] !== "00000000"
            ) {

                throw new InvalidArgumentException(
                    "La presentación requiere cantidades enteras."
                );

            }

            $unidad = $presentacion["codigo"];

            $numerador = $this->entero(
                $presentacion["factor_numerador"],
                "factor_numerador",
                1,
                4294967295
            );

            $denominador = $this->entero(
                $presentacion["factor_denominador"],
                "factor_denominador",
                1,
                4294967295
            );

        }

        // CONVERSIÓN A UNIDAD BASE

        $conversion = $this->fila(
            "SELECT ROUND(
                CAST(? AS DECIMAL(28,16)) *
                CAST(? AS DECIMAL(10,0)) /
                CAST(? AS DECIMAL(10,0)),
                8
             ) AS cantidad_base",
            [$cantidad, $numerador, $denominador]
        );

        $cantidadBase = $this->decimal(
            $conversion["cantidad_base"],
            "cantidad_base"
        );

        if (
            $cantidadBase === "0.00000000" ||
            (
                strtoupper($unidadBase) === "PZA" &&
                explode(".", $cantidadBase)[1] !== "00000000"
            )
        ) {

            throw new InvalidArgumentException(
                "La cantidad base de " . $nombre . " no es válida."
            );

        }

        // IMPUESTOS

        if (
            !empty($producto["tipo_ieps"]) &&
            (
                $producto["valor_ieps"] === null ||
                (float)$producto["valor_ieps"] > 0
            )
        ) {

            throw new InvalidArgumentException(
                "El producto " . $nombre .
                " requiere un cálculo especial de IEPS."
            );

        }

        foreach ([
            "valor_ieps",
            "monto_ieps_producto",
            "monto_retencion_iva_producto",
            "monto_retencion_isr_producto"
        ] as $campo) {

            if (
                isset($entrada[$campo]) &&
                $this->decimal($entrada[$campo], $campo) !== "0.00000000"
            ) {

                throw new InvalidArgumentException(
                    "La partida requiere un cálculo especial de impuestos."
                );

            }

        }

        $tipoIva = $this->texto(
            $entrada,
            "tipo_iva",
            10
        ) ?? ($producto["tipo_iva"] ?? null);

        if (!in_array(
            $tipoIva,
            ["TASA", "EXENTO", "NO_OBJETO"],
            true
        )) {

            throw new InvalidArgumentException(
                "Configura el tratamiento de IVA de " . $nombre . "."
            );

        }

        $tasaIva = $tipoIva === "TASA"
            ? $this->decimal(
                $entrada["porcentaje_iva"] ??
                $producto["tasa_iva"] ??
                "",
                "porcentaje_iva",
                3,
                4
            )
            : "0.0000";

        if ((float)$tasaIva > 100) {

            throw new InvalidArgumentException(
                "La tasa de IVA no es válida."
            );

        }

        // CALCULAR IMPORTES CON DECIMALES EXACTOS

        $calculo = $this->fila(
            "SELECT bruto,
                    descuento,
                    bruto - descuento AS neto,

                    ROUND(
                        (bruto - descuento) * tasa / 100,
                        2
                    ) AS iva

             FROM (
                SELECT
                    ROUND(
                        CAST(? AS DECIMAL(20,8)) *
                        CAST(? AS DECIMAL(20,8)),
                        2
                    ) AS bruto,

                    CAST(? AS DECIMAL(18,2)) AS descuento,

                    CAST(? AS DECIMAL(7,4)) AS tasa
             ) AS calculo",

            [
                $cantidad,
                $costo,
                $descuento,
                $tasaIva
            ]
        );

        $bruto = $this->centavos($calculo["bruto"]);
        $descuentoCentavos = $this->centavos($calculo["descuento"]);

        if ($descuentoCentavos > $bruto) {

            throw new InvalidArgumentException(
                "El descuento supera el importe de " . $nombre . "."
            );

        }

        $neto = $this->centavos($calculo["neto"]);
        $iva = $this->centavos($calculo["iva"]);

        $descripcion = array_key_exists("descripcion", $entrada)

            ? ($this->texto($entrada, "descripcion", 3000) ?? "")

            : mb_substr(
                (string)($producto["description"] ?? ""),
                0,
                3000
            );

        $concepto = $this->texto(
            $entrada,
            "concepto_descuento",
            255
        ) ?? "";

        $codigoProveedor = $this->texto(
            $entrada,
            "codigo_proveedor",
            100
        ) ?? "";

        $claveProducto = $producto["clave_prod_serv_sat"]
            ?? $this->texto($entrada, "clave_prod_serv_sat", 8);

        $claveUnidad = $presentacionId > 0

            ? $this->texto($entrada, "clave_unidad_sat", 3)

            : ($producto["clave_unidad_sat"] ??
                $this->texto($entrada, "clave_unidad_sat", 3));

        $objetoImpuesto = $this->texto(
            $entrada,
            "objeto_impuesto_sat",
            2
        ) ?? ($producto["objeto_impuesto_sat"] ?? null);

        // INFORMACIÓN NECESARIA PARA VOLVER A EDITAR

        $detalle = [

            "entrada" => [

                "product_id" => $productoId,
                "presentacion_id" => $presentacionId,
                "nombre" => $nombre,
                "cantidad" => $cantidad,
                "costo_unitario" => $costo,
                "descuento" => $descuento,
                "descripcion" => $descripcion,
                "codigo_proveedor" => $codigoProveedor,
                "concepto_descuento" => $concepto,
                "tipo_iva" => $tipoIva,
                "porcentaje_iva" => $tasaIva,
                "clave_prod_serv_sat" => $claveProducto,
                "clave_unidad_sat" => $claveUnidad,
                "objeto_impuesto_sat" => $objetoImpuesto,
                "es_flete" => (int)$flete

            ],

            "factor_numerador" => $numerador,
            "factor_denominador" => $denominador,

            "precio_origen" => "MANUAL",

            "subtotal_bruto" => $this->importe($bruto),
            "total_partida" => $this->importe($neto + $iva)

        ];

        return [

            "partida" => $numero,

            "id_producto" => $productoId ?: null,
            "id_producto_proveedor" => null,

            "codigo_producto" => $producto["code"] ?? "",
            "codigo_proveedor" => $codigoProveedor,
            "codigo_barras" => $producto["barcode"] ?? "",

            "producto" => $nombre,
            "descripcion_producto" => $descripcion,

            "tipo_producto" => $producto["tipo_producto"] ?? "SERVICIO",
            "modo_precio" => $producto["modo_precio"] ?? "NORMAL",

            "id_presentacion" => $presentacionId,

            "cantidad" => $cantidad,
            "unidad" => $unidad,

            "cantidad_base" => $cantidadBase,
            "unidad_base" => $unidadBase,

            "costo_unitario" => $costo,

            "monto_descuento_producto" =>
                $this->importe($descuentoCentavos),

            "concepto_descuento" => $concepto,
            "importe_producto" => $this->importe($neto),

            "clave_prod_serv_sat" => $claveProducto,
            "clave_unidad_sat" => $claveUnidad,
            "objeto_impuesto_sat" => $objetoImpuesto,

            "tipo_iva" => $tipoIva,

            "porcentaje_iva" => $tipoIva === "TASA"
                ? $tasaIva : null,

            "base_iva_producto" => $tipoIva === "TASA"
                ? $this->importe($neto) : "0.00",

            "monto_iva_producto" => $this->importe($iva),

            "tipo_ieps" => null,
            "valor_ieps" => "0.000000",
            "base_ieps_producto" => "0.00",
            "unidad_ieps" => null,
            "monto_ieps_producto" => "0.00",

            "iva_incluido" => 0,
            "ieps_incluido" => 0,

            "monto_retencion_iva_producto" => "0.00",
            "monto_retencion_isr_producto" => "0.00",

            "es_flete" => (int)$flete,

            "detalle_comercial" => $detalle

        ];

    }

    // ========================================================
    // CONCATENAR PARTIDAS COMO EN COTIZACIONES
    // ========================================================

    private function codificarPartidas(array $items): array {

        $campos = [];

        $archivo = fopen("php://temp", "w+");

        if (!$archivo) {

            throw new RuntimeException(
                "No fue posible preparar las partidas."
            );

        }

        try {

            foreach (self::CAMPOS_PARTIDAS as $campo) {

                $valores = [];

                foreach ($items as $item) {

                    $valor = $item[$campo] ?? "";

                    if ($campo === "detalle_comercial") {

                        $valor = json_encode(
                            $valor,
                            JSON_UNESCAPED_UNICODE |
                            JSON_THROW_ON_ERROR
                        );

                    }

                    $valores[] = (string)$valor;

                }

                rewind($archivo);
                ftruncate($archivo, 0);

                if (fputcsv(
                    $archivo,
                    $valores,
                    ",",
                    '"',
                    "",
                    "\n"
                ) === false) {

                    throw new RuntimeException(
                        "No fue posible codificar las partidas."
                    );

                }

                rewind($archivo);

                $csv = stream_get_contents($archivo);

                if ($csv === false) {

                    throw new RuntimeException(
                        "No fue posible recuperar las partidas."
                    );

                }

                $campos[$campo] = substr($csv, 0, -1);

            }

        } finally {

            fclose($archivo);

        }

        return $campos;

    }

    // ========================================================
    // PREPARAR LA ORDEN DE COMPRA
    // ========================================================

    private function prepararOrden(array $data): array {

        $proveedor = $this->entero(
            $data["proveedor_id"] ?? 0,
            "proveedor_id",
            1
        );

        $almacen = $this->entero(
            $data["almacen_id"] ?? 0,
            "almacen_id",
            1,
            4294967295
        );

        $comprador = $this->entero(
            $data["comprador_id"] ?? 0,
            "comprador_id",
            0,
            4294967295
        );

        $this->validarProveedor($proveedor);

        $almacenDatos = $this->validarAlmacen($almacen);

        $this->validarComprador($comprador);

        $empresa = $this->empresa();

        $monedaBase = strtoupper($empresa["moneda_principal"]);

        $moneda = strtoupper(
            $this->texto($data, "moneda", 3) ?? $monedaBase
        );

        $tipoCambio = $this->decimal(
            $data["tipo_cambio"] ?? "1",
            "tipo_cambio",
            12,
            6
        );

        if (
            $moneda !== $monedaBase ||
            $tipoCambio !== "1.000000"
        ) {

            throw new InvalidArgumentException(
                "Por el momento utiliza la moneda principal de la empresa."
            );

        }

        $condicion = $this->texto(
            $data,
            "condicion_pago",
            10
        ) ?? "CONTADO";

        if (!in_array($condicion, ["CONTADO", "CREDITO"], true)) {

            throw new InvalidArgumentException(
                "Selecciona una condición de pago válida."
            );

        }

        foreach (["ieps", "retencion_iva", "retencion_isr"] as $campo) {

            if (
                isset($data[$campo]) &&
                $this->decimal($data[$campo], $campo) !== "0.00000000"
            ) {

                throw new InvalidArgumentException(
                    "La orden requiere un cálculo especial de impuestos."
                );

            }

        }

        $entradas = $data["items"] ?? [];

        if (
            !is_array($entradas) ||
            !array_is_list($entradas) ||
            !$entradas ||
            count($entradas) > 100
        ) {

            throw new InvalidArgumentException(
                "Agrega entre 1 y 100 partidas."
            );

        }

        $items = [];

        $subtotal = 0;
        $descuentos = 0;
        $iva = 0;
        $total = 0;

        foreach ($entradas as $i => $entrada) {

            if (!is_array($entrada)) {

                throw new InvalidArgumentException(
                    "Partida de compra inválida."
                );

            }

            $item = $this->prepararPartida($entrada, $i + 1);

            $subtotal += $this->centavos(
                $item["detalle_comercial"]["subtotal_bruto"]
            );

            $descuentos += $this->centavos(
                $item["monto_descuento_producto"]
            );

            $iva += $this->centavos(
                $item["monto_iva_producto"]
            );

            $total += $this->centavos(
                $item["detalle_comercial"]["total_partida"]
            );

            if (
                $subtotal > self::MAX_TOTAL_CENTAVOS ||
                $total > self::MAX_TOTAL_CENTAVOS
            ) {

                throw new InvalidArgumentException(
                    "La orden supera el importe máximo permitido."
                );

            }

            $items[] = $item;

        }

        if ($total <= 0) {

            throw new InvalidArgumentException(
                "El total de la orden no es válido."
            );

        }

        $campos = [

            "proveedor_id" => $proveedor,
            "sucursal_id" => $almacenDatos["sucursal_id"],
            "almacen_id" => $almacen,
            "comprador_id" => $comprador ?: null,

            "titulo" => $this->texto($data, "titulo", 200),
            "referencia" => $this->texto($data, "referencia", 100),

            "referencia_proveedor" => $this->texto(
                $data,
                "referencia_proveedor",
                100
            ),

            "moneda" => $moneda,
            "moneda_base" => $monedaBase,
            "tipo_cambio" => $tipoCambio,

            "subtotal" => $this->importe($subtotal),
            "total_descuento" => $this->importe($descuentos),

            "iva" => $this->importe($iva),
            "ieps" => "0.00",

            "retencion_iva" => "0.00",
            "retencion_isr" => "0.00",

            "total" => $this->importe($total),

            "condicion_pago" => $condicion,

            "forma_pago" => $this->texto(
                $data,
                "forma_pago",
                25
            ),

            "dias_credito" => $condicion === "CREDITO"

                ? $this->entero(
                    $data["dias_credito"] ?? 0,
                    "dias_credito",
                    0,
                    65535
                )

                : 0,

            "domicilio_entrega" => $this->texto(
                $data,
                "domicilio_entrega",
                3000
            ),

            "fecha_entrega_estimada" => $this->fecha(
                $data,
                "fecha_entrega_estimada"
            ),

            "fecha_vencimiento" => $this->fecha(
                $data,
                "fecha_vencimiento"
            ),

            "terminos_condiciones" => $this->texto(
                $data,
                "terminos_condiciones",
                12000
            ),

            "observaciones" => $this->texto(
                $data,
                "observaciones",
                6000
            ),

            "notas_internas" => $this->texto(
                $data,
                "notas_internas",
                6000
            )

        ];

        $campos = array_merge(
            $campos,
            $this->codificarPartidas($items)
        );

        return [
            "campos" => $campos,
            "items" => $items,
            "total_centavos" => $total
        ];

    }

    // ========================================================
    // CARGAR UNA ORDEN Y SUS PARTIDAS
    // ========================================================

    private function cargarOrden(int $id): array {

        $orden = $this->fila(
            "SELECT o.*,

                    s.name AS proveedor,
                    s.legal_name AS proveedor_razon_social,
                    s.company AS proveedor_empresa,
                    s.rfc AS proveedor_rfc,
                    s.address AS proveedor_direccion,
                    s.contact_name AS proveedor_contacto,
                    s.phone_number AS proveedor_telefono,
                    s.email AS proveedor_correo,

                    a.nombre AS almacen,

                    CONCAT_WS(
                        ' ',
                        c.nombre,
                        c.apellidos
                    ) AS comprador,

                                        EXISTS (
                        SELECT 1
                        FROM compras_inventario ci
                        WHERE ci.corp_id = o.corp_id
                          AND ci.orden_compra_id = o.id
                    ) AS tiene_compras,

                    EXISTS (
                        SELECT 1
                        FROM compras_inventario ci
                        WHERE ci.corp_id = o.corp_id
                          AND ci.orden_compra_id = o.id
                          AND ci.estado <> 'CANCELADA'
                    ) AS tiene_compras_activas

             FROM ordenes_compra o

             LEFT JOIN suppliers s
                ON s.corp_id = o.corp_id
               AND s.id = o.proveedor_id

             LEFT JOIN almacenes a
                ON a.corp_id = o.corp_id
               AND a.id = o.almacen_id

             LEFT JOIN colaboradores c
                ON c.corp_id = o.corp_id
               AND c.id = o.comprador_id

             WHERE o.corp_id = ?
               AND o.id = ?
               AND o.eliminado = 0

             LIMIT 1",

            [$this->corpId, $id]
        );

        if (!$orden) {

            throw new OutOfBoundsException(
                "No se encontró la orden de compra."
            );

        }

        $items = [];
        $cantidad = null;

        foreach (self::CAMPOS_PARTIDAS as $campo) {

            if (!array_key_exists($campo, $orden)) {

                throw new RuntimeException(
                    "Falta la columna " . $campo . "."
                );

            }

            $valores = str_getcsv(
                (string)$orden[$campo],
                ",",
                '"',
                ""
            );

            $cantidad ??= count($valores);

            if (
                count($valores) !== $cantidad ||
                $cantidad < 1 ||
                $cantidad > 100
            ) {

                throw new RuntimeException(
                    "Las partidas de la orden no son válidas."
                );

            }

            foreach ($valores as $i => $valor) {

                if ($campo === "detalle_comercial") {

                    try {

                        $valor = json_decode(
                            (string)$valor,
                            true,
                            32,
                            JSON_THROW_ON_ERROR
                        );

                    } catch (JsonException $e) {

                        throw new RuntimeException(
                            "Detalle comercial almacenado inválido."
                        );

                    }

                    if (
                        !is_array($valor) ||
                        !is_array($valor["entrada"] ?? null)
                    ) {

                        throw new RuntimeException(
                            "Detalle comercial almacenado inválido."
                        );

                    }

                } elseif (in_array($campo, [

                    "partida",
                    "id_producto",
                    "id_producto_proveedor",
                    "id_presentacion",
                    "es_flete",
                    "iva_incluido",
                    "ieps_incluido"

                ], true)) {

                    $valor = $valor === "" || $valor === null
                        ? null
                        : (int)$valor;

                } else {

                    $valor = (string)$valor;

                }

                $items[$i][$campo] = $valor;

            }

            unset($orden[$campo]);

        }

        $orden["id"] = (int)$orden["id"];
        $orden["version"] = (int)$orden["version"];

        $orden["folio"] = $orden["folio"]
            ?: $this->folioOrden($id);

        $orden["items"] = $items;

        $orden["items_edicion"] = array_map(
            static fn($item) => $item["detalle_comercial"]["entrada"],
            $items
        );

        $orden["puede_editar"] = in_array(
            $orden["estado"],
            ["BORRADOR", "PENDIENTE"],
            true
        ) && !(int)$orden["tiene_compras"];

        $orden["puede_cancelar"] = in_array(
            $orden["estado"],
            [
                "BORRADOR",
                "PENDIENTE",
                "AUTORIZADA",
                "ENVIADA"
            ],
            true
        ) && !(int)$orden["tiene_compras_activas"];

        unset(
            $orden["solicitud_id"],
            $orden["huella"]
        );

        return $orden;

    }

    public function getOrdenCompra(
        array $data = []
    ): array {

        return $this->operacion(function () use ($data): array {

            $id = $this->entero(
                $data["id"] ?? 0,
                "id",
                1
            );

            return $this->cargarOrden($id);

        }, "Orden de compra consultada correctamente.");

    }

    // ========================================================
    // LISTADO DE ÓRDENES DE COMPRA
    // ========================================================

    public function getOrdenesCompra(
        array $data = []
    ): array {

        return $this->operacion(function () use ($data): array {

            $buscar = $this->texto($data, "buscar", 100) ?? "";
            $estado = $this->texto($data, "estado", 20) ?? "TODAS";

            if (!in_array($estado, [

                "TODAS",
                "BORRADOR",
                "PENDIENTE",
                "AUTORIZADA",
                "ENVIADA",
                "RECHAZADA",
                "CERRADA",
                "CANCELADA"

            ], true)) {

                throw new InvalidArgumentException(
                    "Selecciona un estado válido."
                );

            }

            $pagina = $this->entero(
                $data["pagina"] ?? 1,
                "pagina",
                1,
                100000
            );

            $limite = $this->entero(
                $data["limite"] ?? 25,
                "limite",
                1,
                100
            );

            $proveedor = $this->entero(
    ($data["proveedor_id"] ?? "") === ""
        ? 0
        : $data["proveedor_id"],
    "proveedor_id"
);

            $inicio = $this->fecha($data, "inicio");
            $fin = $this->fecha($data, "fin");

            if ($inicio && $fin && $inicio > $fin) {

                throw new InvalidArgumentException(
                    "Revisa el periodo seleccionado."
                );

            }

            $from = " FROM ordenes_compra o

                      LEFT JOIN suppliers s
                        ON s.corp_id = o.corp_id
                       AND s.id = o.proveedor_id

                      LEFT JOIN almacenes a
                        ON a.corp_id = o.corp_id
                       AND a.id = o.almacen_id";

            $where = " WHERE o.corp_id = ?
                         AND o.eliminado = 0";

            $params = [$this->corpId];

            if ($estado !== "TODAS") {

                $where .= " AND o.estado = ?";
                $params[] = $estado;

            }

            if ($proveedor > 0) {

                $where .= " AND o.proveedor_id = ?";
                $params[] = $proveedor;

            }

            if ($inicio) {

                $where .= " AND o.fecha_alta >= ?";
                $params[] = $inicio . " 00:00:00";

            }

            if ($fin) {

                $where .= " AND o.fecha_alta <= ?";
                $params[] = $fin . " 23:59:59";

            }

            if ($buscar !== "") {

                $patron = $this->buscarPatron($buscar);

                $where .= " AND (
                    o.folio LIKE ? ESCAPE '!'
                    OR CAST(o.id AS CHAR) LIKE ? ESCAPE '!'
                    OR s.name LIKE ? ESCAPE '!'
                    OR s.legal_name LIKE ? ESCAPE '!'
                    OR o.titulo LIKE ? ESCAPE '!'
                    OR o.referencia LIKE ? ESCAPE '!'
                )";

                $params = array_merge(
                    $params,
                    array_fill(0, 6, $patron)
                );

            }

            $total = (int)$this->fila(
                "SELECT COUNT(*) AS total" . $from . $where,
                $params
            )["total"];

            $paginas = max(1, (int)ceil($total / $limite));

            $pagina = min($pagina, $paginas);

            $offset = ($pagina - 1) * $limite;

            $ordenes = $this->filas(

                "SELECT o.id, o.folio,
                        o.proveedor_id,
                        o.almacen_id,
                        o.titulo, o.referencia,
                        o.moneda, o.subtotal,
                        o.total, o.estado,
                        o.version,
                        o.fecha_alta,
                        o.fecha_edicion,
                        o.fecha_emision,
                        o.fecha_entrega_estimada,

                                                s.name AS proveedor,
                        a.nombre AS almacen,

                        (
                            o.estado IN ('BORRADOR', 'PENDIENTE')

                            AND NOT EXISTS (
                                SELECT 1
                                FROM compras_inventario ci
                                WHERE ci.corp_id = o.corp_id
                                  AND ci.orden_compra_id = o.id
                            )

                        ) AS puede_editar" .

                $from . $where .

                " ORDER BY o.fecha_alta DESC, o.id DESC
                  LIMIT ? OFFSET ?",

                array_merge($params, [$limite, $offset]),

                str_repeat("s", count($params)) . "ii"

            );

            foreach ($ordenes as &$orden) {

                $orden["id"] = (int)$orden["id"];
                $orden["version"] = (int)$orden["version"];

                $orden["folio"] = $orden["folio"]
                    ?: $this->folioOrden($orden["id"]);

            }

            unset($orden);

            return compact(
                "ordenes",
                "total",
                "pagina",
                "paginas",
                "limite"
            );

        }, "Órdenes de compra consultadas correctamente.");

    }

    // ========================================================
    // RECUPERAR UNA SOLICITUD PARA EVITAR DUPLICIDADES
    // ========================================================

    private function recuperarSolicitud(
        string $token,
        string $huella
    ): ?array {

        $registro = $this->fila(
            "SELECT id, folio, huella, eliminado
             FROM ordenes_compra
             WHERE corp_id = ?
               AND solicitud_id = ?
             LIMIT 1",
            [$this->corpId, $token]
        );

        if (!$registro) {
            return null;
        }

        if (
            (int)$registro["eliminado"] ||
            !hash_equals($registro["huella"], $huella)
        ) {

            throw new UnexpectedValueException(
                "La solicitud pertenece a otra orden."
            );

        }

        $id = (int)$registro["id"];

        if ($registro["folio"] === null) {

            $stmt = $this->ejecutar(
                "UPDATE ordenes_compra
                 SET folio = ?
                 WHERE corp_id = ?
                   AND id = ?
                   AND eliminado = 0
                   AND folio IS NULL",
                [
                    $this->folioOrden($id),
                    $this->corpId,
                    $id
                ]
            );

            $stmt->close();

        }

        return $this->cargarOrden($id);

    }

    // ========================================================
    // REGISTRAR O EDITAR UNA ORDEN
    // ========================================================

    public function guardarOrdenCompra(
        array $data = [],
        bool $guardar = true
    ): array {

        $json = $this->operacion(function () use (
            $data,
            $guardar
        ): array {

            $entrada = $data["orden"] ?? "";

            if (!is_string($entrada)) {

                throw new InvalidArgumentException(
                    "Los datos de la orden no son válidos."
                );

            }

            $datos = json_decode(
                $entrada,
                true,
                32,
                JSON_THROW_ON_ERROR
            );

            if (!is_array($datos)) {

                throw new InvalidArgumentException(
                    "Datos de orden de compra inválidos."
                );

            }

            $id = $this->entero($datos["id"] ?? 0, "id");

            $edicion = $id > 0;
            $anterior = null;
            $duplicada = false;

            $ahora = date("Y-m-d H:i:s");

            // CONTROL DE SOLICITUDES DUPLICADAS

            if ($guardar && !$edicion) {

                $token = $this->texto(
                    $datos,
                    "solicitud_id",
                    32,
                    true
                );

                if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {

                    throw new InvalidArgumentException(
                        "Identificador de solicitud inválido."
                    );

                }

                $huella = hash("sha256", $entrada);

                $registro = $this->recuperarSolicitud(
                    $token,
                    $huella
                );

                if ($registro) {

                    $registro["duplicada"] = true;
                    $registro["creada"] = false;
                    $registro["editada"] = false;

                    return $registro;

                }

            }

            // VALIDAR LA EDICIÓN

            if ($edicion) {

                $anterior = $this->cargarOrden($id);

                $version = $this->entero(
                    $datos["version"] ?? 0,
                    "version",
                    1
                );

                if (
                    !$anterior["puede_editar"] ||
                    $version !== $anterior["version"]
                ) {

                    throw new UnexpectedValueException(
                        "La orden cambió o ya no puede editarse."
                    );

                }

            }

            $estado = $this->texto($datos, "estado", 20)
                ?? ($anterior["estado"] ?? "BORRADOR");

            if (
                !in_array($estado, ["BORRADOR", "PENDIENTE"], true) ||
                (
                    $anterior &&
                    $anterior["estado"] === "PENDIENTE" &&
                    $estado === "BORRADOR"
                )
            ) {

                throw new InvalidArgumentException(
                    "Estado de guardado inválido."
                );

            }

            $calculo = $this->prepararOrden($datos);

            $campos = $calculo["campos"];

            $campos["estado"] = $estado;

            $huellaCalculo = hash(
                "sha256",
                json_encode(
                    $campos,
                    JSON_UNESCAPED_UNICODE |
                    JSON_THROW_ON_ERROR
                )
            );

            // CALCULAR SIN REGISTRAR

            if (!$guardar) {

                return [

                    "items" => $calculo["items"],

                    "estado" => $estado,
                    "moneda" => $campos["moneda"],

                    "subtotal" => $campos["subtotal"],
                    "total_descuento" => $campos["total_descuento"],

                    "iva" => $campos["iva"],
                    "ieps" => $campos["ieps"],

                    "retencion_iva" => $campos["retencion_iva"],
                    "retencion_isr" => $campos["retencion_isr"],

                    "total" => $campos["total"],

                    "huella_calculo" => $huellaCalculo

                ];

            }

            // CONFIRMAR IMPORTES

            if (
                $this->centavos(
                    $datos["total_confirmado"] ?? ""
                ) !== $calculo["total_centavos"] ||

                !hash_equals(
                    $huellaCalculo,
                    $this->texto(
                        $datos,
                        "huella_calculo",
                        64
                    ) ?? ""
                )
            ) {

                throw new UnexpectedValueException(
                    "La orden cambió. Revisa los importes antes de guardar."
                );

            }

            if ($edicion) {

                // ACTUALIZAR ORDEN EXISTENTE

                $campos["usuario_edicion_id"] =
                    $this->usuarioOperador;

                $campos["fecha_edicion"] = $ahora;

                if (
                    $anterior["estado"] === "BORRADOR" &&
                    $estado === "PENDIENTE"
                ) {

                    $campos["fecha_emision"] = $ahora;

                }

                $asignaciones = implode(
                    ",",
                    array_map(
                        static fn($campo) => "`" . $campo . "`=?",
                        array_keys($campos)
                    )
                );

                $stmt = $this->ejecutar(
                    "UPDATE ordenes_compra

                     SET " . $asignaciones . ",
                         version = version + 1

                     WHERE corp_id = ?
                       AND id = ?
                       AND version = ?
                       AND eliminado = 0
                       AND estado IN ('BORRADOR','PENDIENTE')

                       AND NOT EXISTS (
                            SELECT 1
                            FROM compras_inventario ci
                            WHERE ci.corp_id = ordenes_compra.corp_id
                              AND ci.orden_compra_id = ordenes_compra.id
                       )",

                    array_merge(
                        array_values($campos),
                        [$this->corpId, $id, $version]
                    )
                );

                $afectadas = $stmt->affected_rows;

                $stmt->close();

                if ($afectadas !== 1) {

                    throw new UnexpectedValueException(
                        "La orden fue modificada por otro usuario."
                    );

                }

                $resultado = $this->cargarOrden($id);

            } else {

                // REGISTRAR NUEVA ORDEN

                $campos["corp_id"] = $this->corpId;
                $campos["usuario_id"] = $this->usuarioOperador;

                $campos["fecha_alta"] = $ahora;

                $campos["fecha_emision"] =
                    $estado === "PENDIENTE" ? $ahora : null;

                $campos["solicitud_id"] = $token;
                $campos["huella"] = $huella;

                $columnas = implode(
                    ",",
                    array_map(
                        static fn($campo) => "`" . $campo . "`",
                        array_keys($campos)
                    )
                );

                $marcas = implode(
                    ",",
                    array_fill(0, count($campos), "?")
                );

                try {

                    $stmt = $this->ejecutar(
                        "INSERT INTO ordenes_compra (" .
                            $columnas .
                        ") VALUES (" . $marcas . ")",

                        array_values($campos)
                    );

                    $stmt->close();

                } catch (Throwable $e) {

                    if ((int)$e->getCode() !== 1062) {
                        throw $e;
                    }

                    $duplicada = true;

                }

                $resultado = $this->recuperarSolicitud(
                    $token,
                    $huella
                );

                if (!$resultado) {

                    throw new UnexpectedValueException(
                        "No fue posible recuperar la orden registrada."
                    );

                }

            }

            $resultado["editada"] = $edicion;
            $resultado["duplicada"] = $duplicada;
            $resultado["creada"] = !$edicion && !$duplicada;

            return $resultado;

        }, $guardar
            ? "Orden de compra guardada correctamente."
            : "Orden de compra calculada correctamente."
        );

        if ($guardar && $json["status"] === "ok") {

            if (!empty($json["results"]["duplicada"])) {

                $json["answer"] = "La orden ya estaba registrada.";

            } elseif (!empty($json["results"]["editada"])) {

                $json["answer"] = "Orden de compra actualizada correctamente.";

            } else {

                $json["answer"] = "Orden de compra registrada correctamente.";
                $json["code"] = 201;

            }

        }

        return $json;

    }

    // ========================================================
    // CAMBIAR ESTADO DE LA ORDEN
    // ========================================================

    public function cambiarEstadoOrdenCompra(
        array $data = []
    ): array {

        return $this->operacion(function () use ($data): array {

            $id = $this->entero(
                $data["id"] ?? 0,
                "id",
                1
            );

            $version = $this->entero(
                $data["version"] ?? 0,
                "version",
                1
            );

            $estado = $this->texto(
                $data,
                "estado",
                20,
                true
            );

            $orden = $this->cargarOrden($id);

            $transiciones = [

                "BORRADOR" => ["CANCELADA"],

                "PENDIENTE" => [
                    "AUTORIZADA",
                    "RECHAZADA",
                    "CANCELADA"
                ],

                "AUTORIZADA" => [
                    "ENVIADA",
                    "CANCELADA"
                ],

                "ENVIADA" => ["CANCELADA"],

                "RECHAZADA" => [],
                "CERRADA" => [],
                "CANCELADA" => []

            ];

            if (
                $version !== $orden["version"] ||
                !in_array(
                    $estado,
                    $transiciones[$orden["estado"]] ?? [],
                    true
                )
            ) {

                throw new UnexpectedValueException(
                    "No se puede realizar este cambio de estado."
                );

            }

            if (
                $estado === "CANCELADA" &&
                !$orden["puede_cancelar"]
            ) {

                throw new UnexpectedValueException(
                    "No puedes cancelar esta orden porque tiene compras asociadas."
                );

            }

            $ahora = date("Y-m-d H:i:s");

            $campos = [

                "estado" => $estado,
                "usuario_edicion_id" => $this->usuarioOperador,
                "fecha_edicion" => $ahora

            ];

            if ($estado === "AUTORIZADA") {

                $this->validarProveedor((int)$orden["proveedor_id"]);
                $this->validarAlmacen((int)$orden["almacen_id"]);
                $this->validarComprador((int)$orden["comprador_id"]);

                if (
                    $orden["fecha_vencimiento"] &&
                    $orden["fecha_vencimiento"] < date("Y-m-d")
                ) {

                    throw new UnexpectedValueException(
                        "La orden de compra ha vencido."
                    );

                }

                $campos["usuario_autorizacion_id"] =
                    $this->usuarioOperador;

                $campos["fecha_autorizacion"] = $ahora;

            } elseif ($estado === "ENVIADA") {

                $campos["usuario_envio_id"] =
                    $this->usuarioOperador;

                $campos["fecha_envio"] = $ahora;

            } elseif ($estado === "RECHAZADA") {

                $campos["usuario_rechazo_id"] =
                    $this->usuarioOperador;

                $campos["fecha_rechazo"] = $ahora;

                $campos["motivo_rechazo"] = $this->texto(
                    $data,
                    "motivo_rechazo",
                    255,
                    true
                );

            } elseif ($estado === "CANCELADA") {

                $campos["usuario_cancelacion_id"] =
                    $this->usuarioOperador;

                $campos["fecha_cancelacion"] = $ahora;

                $campos["motivo_cancelacion"] = $this->texto(
                    $data,
                    "motivo_cancelacion",
                    255,
                    true
                );

            }

            $asignaciones = implode(
                ",",
                array_map(
                    static fn($campo) => "`" . $campo . "`=?",
                    array_keys($campos)
                )
            );

            $sql = "UPDATE ordenes_compra

                    SET " . $asignaciones . ",
                        version = version + 1

                    WHERE corp_id = ?
                      AND id = ?
                      AND version = ?
                      AND estado = ?
                      AND eliminado = 0";

            if ($estado === "CANCELADA") {

                $sql .= " AND NOT EXISTS (

                    SELECT 1

                    FROM compras_inventario ci

                    WHERE ci.corp_id = ordenes_compra.corp_id
                      AND ci.orden_compra_id = ordenes_compra.id
                      AND ci.estado <> 'CANCELADA'

                )";

            }

            $stmt = $this->ejecutar(
                $sql,
                array_merge(
                    array_values($campos),
                    [
                        $this->corpId,
                        $id,
                        $version,
                        $orden["estado"]
                    ]
                )
            );

            $afectadas = $stmt->affected_rows;

            $stmt->close();

            if ($afectadas !== 1) {

                throw new UnexpectedValueException(
                    "La orden cambió o tiene compras asociadas."
                );

            }

            return $this->cargarOrden($id);

        }, "Estado de orden de compra actualizado correctamente.");

    }

    // ========================================================
    // GENERAR PDF DE ORDEN DE COMPRA
    // ========================================================

    public function generarPdfOrdenCompra(
        array $data = []
    ): array {

        $json = [];

        if (!is_file(__DIR__ . "/ordenCompraPdf.php")) {

            $json["status"] = "warning";
            $json["answer"] = "El generador PDF aún no está disponible.";
            $json["code"] = 501;

            return $json;

        }

        return $this->operacion(function () use ($data): array {

            $id = $this->entero(
                $data["id"] ?? 0,
                "id",
                1
            );

            $orden = $this->cargarOrden($id);

            $empresa = $this->empresa();

            require_once __DIR__ . "/ordenCompraPdf.php";

            $contenido = ordenCompraPdf::generarDocumento(
                $empresa,
                $orden
            );

            if (!str_starts_with($contenido, "%PDF-")) {

                throw new RuntimeException(
                    "El documento PDF generado no es válido."
                );

            }

            return [

                "id" => $id,
                "folio" => $orden["folio"],
                "formato" => "CARTA",
                "nombre" => $orden["folio"] . ".pdf",
                "contenido" => base64_encode($contenido),
                "codificacion" => "base64"

            ];

        }, "Orden de compra PDF generada correctamente.");

    }

}