<?php

class consultas {

    private $conn;

    private string $corpId = '';
    private string $corpOrigenId = '';

    private int $usuarioOperador = 0;
    private int $roleId = 0;

    private const MAX_TOTAL_CENTAVOS = 9999999999;

    private const FORMAS_PAGO = [
    "99" => "Por definir",
    "01" => "Efectivo",
    "02" => "Cheque nominativo",
    "03" => "Transferencia electrónica",
    "04" => "Tarjeta de crédito",
    "28" => "Tarjeta de débito",
    "05" => "Monedero electrónico",
    "06" => "Dinero electrónico",
    "29" => "Tarjeta de servicios",
    "31" => "Intermediario de pago"
];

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

    private const CAMPOS_PARTIDAS_COMPRA = [
        "partida_orden",
        "afecta_inventario",
        "costo_adicional_producto",
        "costo_total_inventariable",
        "costo_unitario_base"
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

    private function folioOrden(
        int $id,
        bool $inventario = false
    ): string {

        $prefijo = $inventario ? "CI-" : "OC-";

        return $prefijo . str_pad(
            (string)$id,
            $inventario ? 6 : 8,
            "0",
            STR_PAD_LEFT
        );

    }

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

            $categorias = $this->filas(
    "SELECT id, nombre
     FROM categorias
     WHERE corp_id = ?
       AND tipo = 1
       AND eliminado = 0
       AND activo = 1
     ORDER BY nombre, id",
    [$this->corpId]
);

        
            return [
    "proveedores" => $proveedores,
    "almacenes" => $almacenes,
    "categorias" => $categorias,
    "formas_pago" => array_map(
        static fn($clave, $nombre) => [
            "id" => (string)$clave,
            "nombre" => $nombre
        ],
        array_keys(self::FORMAS_PAGO),
        array_values(self::FORMAS_PAGO)
    ),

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

        $modo = $this->texto(
            $data,
            "modo",
            20
        ) ?? "BUSCAR";

        if (!in_array($modo, ["BUSCAR", "BARCODE"], true)) {

            throw new InvalidArgumentException(
                "Modo de búsqueda inválido."
            );

        }

        $almacenId = $this->entero(
            $data["almacen_id"] ?? 0,
            "almacen_id",
            1,
            4294967295
        );

        $this->validarAlmacen($almacenId);

        $categoriaId = $this->entero(
            $data["categoria_id"] ?? 0,
            "categoria_id",
            0,
            4294967295
        );

        $masVendidos = $this->entero(
            $data["mas_vendidos"] ?? 0,
            "mas_vendidos",
            0,
            1
        );

        $stockBajo = $this->entero(
            $data["stock_bajo"] ?? 0,
            "stock_bajo",
            0,
            1
        );

        $pagina = $this->entero(
            $data["pagina"] ?? 1,
            "pagina",
            1,
            100000
        );

        $limite = 24;

        // VENTAS DE LOS ÚLTIMOS 30 DÍAS

        $inicio = date(
            "Y-m-d 00:00:00",
            strtotime("-29 days")
        );

        $fin = date(
            "Y-m-d 00:00:00",
            strtotime("+1 day")
        );

        $from = "
            FROM products p

            LEFT JOIN categorias c
                ON c.corp_id = p.corp_id
               AND c.id = p.categoria_id
               AND c.tipo = 1
               AND c.eliminado = 0

            LEFT JOIN almacen_existencias e
                ON e.corp_id = p.corp_id
               AND e.producto_id = p.id
               AND e.almacen_id = ?

            LEFT JOIN (

                SELECT producto_id,
                       SUM(cantidad) AS stock

                FROM almacen_movimientos

                WHERE corp_id = ?
                  AND almacen_id = ?

                GROUP BY producto_id

            ) ex ON ex.producto_id = p.id

            LEFT JOIN (

                SELECT m.producto_id,

                       GREATEST(
                           0,
                           -SUM(m.cantidad)
                       ) AS vendidos

                FROM almacen_movimientos m

                INNER JOIN sales s
                    ON s.corp_id = m.corp_id
                   AND s.id = m.operacion_id

                WHERE m.corp_id = ?
                  AND m.almacen_id = ?
                  AND m.operacion_tipo = 2

                  AND s.eliminado = 0
                  AND s.cancelado = 0
                  AND s.inventario_estado = 2
                  AND s.sale_kind IN ('NOTA', 'RAPIDA')

                  AND s.created_at >= ?
                  AND s.created_at < ?

                GROUP BY m.producto_id

            ) v ON v.producto_id = p.id

            WHERE p.corp_id = ?
              AND p.eliminado = 0
              AND p.tipo_producto = 'PRODUCTO'
        ";

        $params = [
            $almacenId,

            $this->corpId,
            $almacenId,

            $this->corpId,
            $almacenId,
            $inicio,
            $fin,

            $this->corpId
        ];

        // BÚSQUEDA EXACTA POR CÓDIGO DE BARRAS

        if ($modo === "BARCODE") {

            if ($buscar === "") {

                return [
                    "productos" => [],
                    "total" => 0,
                    "pagina" => 1,
                    "paginas" => 1
                ];

            }

            $alternativo = $buscar;

            if (preg_match('/^\d{12}$/D', $buscar)) {

                $alternativo = "0" . $buscar;

            } elseif (preg_match('/^0\d{12}$/D', $buscar)) {

                $alternativo = substr($buscar, 1);

            }

            $from .= "
                AND (
                    p.barcode = ?
                    OR p.barcode = ?
                )
            ";

            $params[] = $buscar;
            $params[] = $alternativo;

        } else {

            // BÚSQUEDA GENERAL

            if ($buscar !== "") {

                $patron = $this->buscarPatron($buscar);

                $from .= "
                    AND (
                        p.name LIKE ? ESCAPE '!'
                        OR p.code LIKE ? ESCAPE '!'
                        OR p.barcode LIKE ? ESCAPE '!'
                    )
                ";

                array_push(
                    $params,
                    $patron,
                    $patron,
                    $patron
                );

            }

            // FILTRAR CATEGORÍA

            if ($categoriaId > 0) {

                $from .= " AND p.categoria_id = ?";
                $params[] = $categoriaId;

            }

            // FILTRAR PRODUCTOS CON VENTAS

            if ($masVendidos === 1) {

                $from .= "
                    AND COALESCE(v.vendidos, 0) > 0
                ";

            }

            // FILTRAR PRODUCTOS POR STOCK MÍNIMO

            if ($stockBajo === 1) {

                $from .= "
                    AND COALESCE(ex.stock, 0) <=
                        COALESCE(
                            e.stock_minimo,
                            p.min_stock,
                            0
                        )
                ";

            }

        }

        // PAGINACIÓN

        $registro = $this->fila(
            "SELECT COUNT(*) AS total " . $from,
            $params
        );

        $total = (int)($registro["total"] ?? 0);

        $paginas = max(
            1,
            (int)ceil($total / $limite)
        );

        $pagina = min($pagina, $paginas);

        $offset = ($pagina - 1) * $limite;

        // PRIORIZAR RESULTADOS

        $orden = "p.name ASC, p.id ASC";

        if ($modo !== "BARCODE") {

            if ($masVendidos === 1) {

                $orden = "
                    COALESCE(v.vendidos, 0) DESC,
                    p.name ASC,
                    p.id ASC
                ";

            } elseif ($stockBajo === 1) {

                $orden = "
                    (
                        COALESCE(e.stock_minimo, p.min_stock, 0)
                        - COALESCE(ex.stock, 0)
                    ) DESC,
                    p.name ASC,
                    p.id ASC
                ";

            }

        }

        $sql = "
            SELECT
                p.id,
                p.code,
                p.name,
                p.barcode,
                p.description,
                p.unit,
                p.image_path,

                p.categoria_id,
                c.nombre AS categoria_nombre,

                p.tipo_producto,
                p.modo_precio,
                p.public_price,

                p.public_price AS precio_venta_referencia,

                p.tipo_iva,
                p.tasa_iva,
                p.tipo_ieps,
                p.valor_ieps,
                p.precios_incluyen_impuestos,

                1 AS precio_variable,

                COALESCE(ex.stock, 0) AS stock,

                COALESCE(
                    e.stock_minimo,
                    p.min_stock,
                    0
                ) AS stock_minimo,

                COALESCE(v.vendidos, 0) AS vendidos,

                CASE

                    WHEN COALESCE(ex.stock, 0) <= 0
                        THEN 'AGOTADO'

                    WHEN COALESCE(ex.stock, 0) <=
                        COALESCE(e.stock_minimo, p.min_stock, 0)
                        THEN 'BAJO'

                    ELSE 'DISPONIBLE'

                END AS estado_stock,

                CASE

                    WHEN p.modo_precio = 'ESPECIAL'
                        THEN NULL

                    WHEN p.public_price IS NULL
                        OR p.public_price <= 0
                        THEN NULL

                    WHEN COALESCE(p.valor_ieps, 0) > 0
                        THEN NULL

                    WHEN p.tipo_iva = 'EXENTO'
                        THEN p.public_price

                    WHEN p.tipo_iva = 'TASA'
                        AND p.tasa_iva = 0
                        THEN p.public_price

                    WHEN p.tipo_iva = 'TASA'
                        AND p.tasa_iva BETWEEN 0 AND 100
                        AND p.precios_incluyen_impuestos = 0
                        THEN p.public_price

                    WHEN p.tipo_iva = 'TASA'
                        AND p.tasa_iva BETWEEN 0 AND 100
                        AND p.precios_incluyen_impuestos = 1
                        THEN ROUND(
                            CAST(p.public_price AS DECIMAL(20,8))
                            / (1 + p.tasa_iva / 100),
                            8
                        )

                    ELSE NULL

                END AS costo_sugerido

            " . $from . "

            ORDER BY " . $orden . "

            LIMIT " . $limite . "
            OFFSET " . $offset;

        return [
            "productos" => $this->filas($sql, $params),
            "total" => $total,
            "pagina" => $pagina,
            "paginas" => $paginas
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

    private function codificarPartidas(array $items, bool $inventario = false): array {

        $campos = [];

        $archivo = fopen("php://temp", "w+");

        if (!$archivo) {

            throw new RuntimeException(
                "No fue posible preparar las partidas."
            );

        }

        try {

            $columnas = $inventario

                ? array_merge(
                    self::CAMPOS_PARTIDAS,
                    self::CAMPOS_PARTIDAS_COMPRA
                )

                : self::CAMPOS_PARTIDAS;

            foreach ($columnas as $campo) {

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

    private function prepararPartidasInventario(
        array $items,
        bool $desdeOrden = false
    ): array {

        foreach ($items as &$item) {

            $afecta = (
                (int)$item["id_producto"] > 0 &&
                $item["tipo_producto"] === "PRODUCTO" &&
                (int)$item["es_flete"] === 0
            );

            $item["partida_orden"] = $desdeOrden
                ? $item["partida"]
                : "";

            $item["afecta_inventario"] = (int)$afecta;

            $item["costo_adicional_producto"] = "0.00";

            $item["costo_total_inventariable"] = $afecta
                ? $item["importe_producto"]
                : "0.00";

            $item["costo_unitario_base"] = "0.00000000";

            if (!$afecta) {
                continue;
            }

            $cantidad = $this->decimal(
                $item["cantidad_base"],
                "cantidad base"
            );

            if ($cantidad === "0.00000000") {

                throw new InvalidArgumentException(
                    "La cantidad base del producto no es válida."
                );

            }

            $resultado = $this->fila(
                "SELECT CAST(
                    CAST(? AS DECIMAL(30,16)) /
                    CAST(? AS DECIMAL(20,8))
                    AS DECIMAL(30,8)
                ) AS costo",

                [
                    $item["costo_total_inventariable"],
                    $cantidad
                ]
            );

            $item["costo_unitario_base"] =
                (string)$resultado["costo"];

        }

        unset($item);

        return $items;

    }

        private function finalizarVinculoCompra(
        array $compra
    ): void {

        $compraId = (int)$compra["id"];

        $ordenId = (int)$compra["orden_compra_id"];

        $version = (int)$compra["version_orden"];

        if (
            $compraId <= 0 ||
            $ordenId <= 0 ||
            $version <= 0
        ) {

            throw new UnexpectedValueException(
                "La vinculación de la compra no es válida."
            );

        }

        // CERRAR LA ORDEN ORIGINAL

        $this->ejecutar(
            "UPDATE ordenes_compra o

             INNER JOIN compras_inventario ci
                ON ci.corp_id = o.corp_id
               AND ci.orden_compra_id = o.id
               AND ci.version_orden = o.version

             SET o.estado = 'CERRADA',
                 o.usuario_cierre_id = ci.usuario_id,
                 o.fecha_cierre = NOW(),
                 o.motivo_cierre = ?,
                 o.version = o.version + 1

             WHERE o.corp_id = ?
               AND o.id = ?
               AND o.version = ?
               AND o.eliminado = 0
               AND ci.id = ?
               AND ci.estado = 'VINCULANDO'
               AND ci.eliminado = 0
               AND o.estado IN (
                   'REGISTRADA',
                   'AUTORIZADA',
                   'ENVIADA'
               )",

            [
                "Generación de compra de inventario.",
                $this->corpId,
                $ordenId,
                $version,
                $compraId
            ]

        )->close();

        // VERIFICAR EL CIERRE DE LA ORDEN

        $orden = $this->fila(
            "SELECT estado, version
             FROM ordenes_compra
             WHERE corp_id = ?
               AND id = ?
               AND eliminado = 0
             LIMIT 1",

            [
                $this->corpId,
                $ordenId
            ]
        );

        if (
            !$orden ||
            $orden["estado"] !== "CERRADA" ||
            (int)$orden["version"] !== $version + 1
        ) {

            throw new UnexpectedValueException(
                "No fue posible finalizar la orden vinculada."
            );

        }

        // GENERAR FOLIO DE LA COMPRA

        $folio = "CI-" . str_pad(
            (string)$compraId,
            6,
            "0",
            STR_PAD_LEFT
        );

        // FINALIZAR LA COMPRA EN TRÁNSITO

        $this->ejecutar(
            "UPDATE compras_inventario
             SET estado = 'EN_TRANSITO',
                 folio = ?,
                 error_operacion = NULL
             WHERE corp_id = ?
               AND id = ?
               AND orden_compra_id = ?
               AND estado = 'VINCULANDO'
               AND eliminado = 0",

            [
                $folio,
                $this->corpId,
                $compraId,
                $ordenId
            ]

        )->close();

    }

    private function compraVinculadaOrden(
        int $ordenId
    ): ?array {

        $sql = "SELECT id,
                       folio,
                       estado,
                       orden_compra_id,
                       version_orden,
                       usuario_id
                FROM compras_inventario
                WHERE corp_id = ?
                  AND orden_compra_id = ?
                  AND eliminado = 0
                LIMIT 1";

        $parametros = [
            $this->corpId,
            $ordenId
        ];

        $compra = $this->fila(
            $sql,
            $parametros
        );

        if (!$compra) {

            return null;

        }

        // RECUPERAR UNA VINCULACIÓN INTERRUMPIDA

        if ($compra["estado"] === "VINCULANDO") {

            $this->finalizarVinculoCompra(
                $compra
            );

            $compra = $this->fila(
                $sql,
                $parametros
            );

            if (
                !$compra ||
                $compra["estado"] === "VINCULANDO"
            ) {

                throw new UnexpectedValueException(
                    "La compra todavía está pendiente de vinculación."
                );

            }

        }

        return $compra;

    }

    public function cerrarOrdenCompra(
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

            // VERIFICAR COMPRA EXISTENTE

            $compra = $this->compraVinculadaOrden($id);

            $duplicada = $compra !== null;

            if (!$compra) {

                // CARGAR ORDEN ORIGINAL

                $orden = $this->cargarOrden($id);

                if (
                    (int)$orden["version"] !== $version ||
                    !in_array(
                        $orden["estado"],
                        [
                            "REGISTRADA",
                            "AUTORIZADA",
                            "ENVIADA"
                        ],
                        true
                    )
                ) {

                    throw new UnexpectedValueException(
                        "La orden cambió o no puede cerrarse."
                    );

                }

                $this->validarAlmacen(
                    (int)$orden["almacen_id"]
                );

                // CONSERVAR INFORMACIÓN COMERCIAL

                $columnas = [

                    "proveedor_id",
                    "sucursal_id",
                    "almacen_id",
                    "comprador_id",
                    "titulo",
                    "referencia",
                    "referencia_proveedor",
                    "moneda",
                    "moneda_base",
                    "tipo_cambio",
                    "subtotal",
                    "total_descuento",
                    "iva",
                    "ieps",
                    "retencion_iva",
                    "retencion_isr",
                    "total",
                    "presupuesto",
                    "condicion_pago",
                    "tipo_pago",
                    "forma_pago",
                    "dias_credito",
                    "fecha_vencimiento",
                    "domicilio_entrega",
                    "fecha_entrega_estimada",
                    "terminos_condiciones",
                    "observaciones",
                    "notas_internas"

                ];

                $campos = [];

                foreach ($columnas as $columna) {

                    $campos[$columna] = $orden[$columna];

                }

                // PREPARAR PARTIDAS DE INVENTARIO

                $items = $this->prepararPartidasInventario(
                    $orden["items"],
                    true
                );

                $campos = array_merge(
                    $campos,
                    $this->codificarPartidas($items, true)
                );

                // INFORMACIÓN DE LA NUEVA COMPRA

                $campos["corp_id"] = $this->corpId;

                $campos["orden_compra_id"] = $id;

                $campos["version_orden"] = $version;

                $campos["destino"] = "TRANSITO";

                $campos["estado"] = "VINCULANDO";

                $campos["usuario_id"] =
                    $this->usuarioOperador;

                $campos["solicitud_id"] = substr(
                    hash(
                        "sha256",
                        "orden-compra:" .
                        $this->corpId . ":" . $id
                    ),
                    0,
                    32
                );

                $campos["huella"] = hash(
                    "sha256",
                    json_encode(
                        $campos,
                        JSON_UNESCAPED_UNICODE |
                        JSON_THROW_ON_ERROR
                    )
                );

                // PREPARAR COLUMNAS

                $nombres = implode(
                    ",",
                    array_map(
                        static fn($campo) =>
                            "`" . $campo . "`",
                        array_keys($campos)
                    )
                );

                $marcas = implode(
                    ",",
                    array_fill(
                        0,
                        count($campos),
                        "?"
                    )
                );

                // REGISTRAR COMPRA SI LA ORDEN NO HA CAMBIADO

                try {

                    $stmt = $this->ejecutar(
                        "INSERT INTO compras_inventario (
                            " . $nombres . "
                         )

                         SELECT " . $marcas . "

                         FROM ordenes_compra o

                         WHERE o.corp_id = ?
                           AND o.id = ?
                           AND o.version = ?
                           AND o.eliminado = 0
                           AND o.estado IN (
                               'REGISTRADA',
                               'AUTORIZADA',
                               'ENVIADA'
                           )",

                        array_merge(
                            array_values($campos),
                            [
                                $this->corpId,
                                $id,
                                $version
                            ]
                        )
                    );

                    $duplicada = $stmt->affected_rows !== 1;

                    $stmt->close();

                } catch (mysqli_sql_exception $e) {

                    if ((int)$e->getCode() !== 1062) {

                        throw $e;

                    }

                    $duplicada = true;

                }

                // RECUPERAR Y FINALIZAR LA COMPRA

                $compra = $this->compraVinculadaOrden($id);

                if (!$compra) {

                    throw new UnexpectedValueException(
                        "La orden cambió o no fue posible generar la compra."
                    );

                }

            }

            return [

                "orden_id" => $id,

                "compra_id" => (int)$compra["id"],

                "folio" => $compra["folio"],

                "estado" => $compra["estado"],

                "duplicada" => $duplicada

            ];

        }, "Compra de inventario generada correctamente.");

    }

    // ========================================================
    // PREPARAR LA ORDEN DE COMPRA
    // ========================================================

    private function prepararOrden(
        array $data,
        bool $guardar = true,
        bool $inventario = false
    ): array {

        $proveedor = $this->entero(
    $data["proveedor_id"] ?? 0,
    "proveedor_id",
    $guardar ? 1 : 0
);

$almacen = $this->entero(
    $data["almacen_id"] ?? 0,
    "almacen_id",
    1,
    4294967295
);

if ($proveedor > 0) {

    $this->validarProveedor($proveedor);

}

$almacenDatos = $this->validarAlmacen($almacen);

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

       // VALIDAR CONDICIONES DE PAGO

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

// DETERMINAR EL MÉTODO DE PAGO

$tipoPago = $condicion === "CREDITO"
    ? "PPD"
    : "PUE";

if (
    array_key_exists("tipo_pago", $data) &&
    $this->texto($data, "tipo_pago", 3) !== $tipoPago
) {

    throw new InvalidArgumentException(
        "El método de pago no coincide con la condición seleccionada."
    );

}

// VALIDAR LA FORMA DE PAGO

$formaPago = $this->texto(
    $data,
    "forma_pago",
    25
) ?? "99";

if (!array_key_exists($formaPago, self::FORMAS_PAGO)) {

    throw new InvalidArgumentException(
        "Selecciona una forma de pago válida."
    );

}

// VALIDAR PLAZO DE CRÉDITO

$diasCredito = $condicion === "CREDITO"

    ? $this->entero(
        $data["dias_credito"] ?? 0,
        "dias_credito",
        1,
        365
    )

    : 0;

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

        // PRESUPUESTO OPCIONAL DE LA COMPRA

$presupuesto = null;

$presupuestoEntrada = $this->texto(
    $data,
    "presupuesto",
    11
);

if ($presupuestoEntrada !== null) {

    $presupuestoCentavos = $this->centavos(
        $presupuestoEntrada
    );

    if ($presupuestoCentavos <= 0) {

        throw new InvalidArgumentException(
            "El presupuesto debe ser mayor que cero."
        );

    }

    $presupuesto = $this->importe(
        $presupuestoCentavos
    );

}

        $campos = [

            "proveedor_id" => $proveedor,
            "sucursal_id" => $almacenDatos["sucursal_id"],
            "almacen_id" => $almacen,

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
            "presupuesto" => $presupuesto,

            "condicion_pago" => $condicion,
"tipo_pago" => $tipoPago,
"forma_pago" => $formaPago,
"dias_credito" => $diasCredito,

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

        if ($inventario) {

            $items = $this->prepararPartidasInventario(
                $items
            );

        }

        $campos = array_merge(
            $campos,
            $this->codificarPartidas(
                $items,
                $inventario
            )
        );

        return [
            "campos" => $campos,
            "items" => $items,
            "total_centavos" => $total
        ];

    }

    private function cargarOrden(
        int $id,
        bool $inventario = false
    ): array {

        $tabla = $inventario
            ? "compras_inventario"
            : "ordenes_compra";

        $camposVinculo = $inventario

            ? "NULL AS compra_id,
               NULL AS compra_folio,
               NULL AS compra_estado,
               0 AS tiene_compras,
               0 AS tiene_compras_activas"

            : "ci.id AS compra_id,
               ci.folio AS compra_folio,
               ci.estado AS compra_estado,
               (ci.id IS NOT NULL) AS tiene_compras,
               (
                   ci.id IS NOT NULL
                   AND ci.estado <> 'CANCELADA'
               ) AS tiene_compras_activas";

        $joinVinculo = $inventario

            ? ""

            : " LEFT JOIN compras_inventario ci
                   ON ci.corp_id = o.corp_id
                  AND ci.orden_compra_id = o.id ";

        $orden = $this->fila(

            "SELECT o.*,

                    s.name AS proveedor,
                    s.legal_name AS proveedor_razon_social,
                    s.company AS proveedor_empresa,
                    s.rfc AS proveedor_rfc,
                    s.address AS proveedor_direccion,
                    s.contact_name AS proveedor_contacto,
                    s.phone_number AS proveedor_telefono,
                    s.mobile_number AS proveedor_movil,
                    s.email AS proveedor_correo,

                    a.nombre AS almacen,

                    CONCAT_WS(
                        ' ',
                        c.nombre,
                        c.apellidos
                    ) AS comprador,

                    " . $camposVinculo . "

             FROM " . $tabla . " o

             LEFT JOIN suppliers s
                ON s.corp_id = o.corp_id
               AND s.id = o.proveedor_id

             LEFT JOIN almacenes a
                ON a.corp_id = o.corp_id
               AND a.id = o.almacen_id

             LEFT JOIN colaboradores c
                ON c.corp_id = o.corp_id
               AND c.id = o.comprador_id

             " . $joinVinculo . "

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

        $columnas = $inventario

            ? array_merge(
                self::CAMPOS_PARTIDAS,
                self::CAMPOS_PARTIDAS_COMPRA
            )

            : self::CAMPOS_PARTIDAS;

        foreach ($columnas as $campo) {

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
                    "ieps_incluido",
                    "partida_orden",
                    "afecta_inventario",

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
        // INFORMACIÓN DE PAGO

$formaPago = (string)($orden["forma_pago"] ?? "99");

$orden["forma_pago_nombre"] =
    self::FORMAS_PAGO[$formaPago] ?? match ($formaPago) {
        "TARJETA" => "Tarjeta (sin especificar)",
        "OTRA" => "Otra forma de pago",
        default => $formaPago
    };

$orden["tipo_pago_nombre"] =
    $orden["tipo_pago"] === "PPD"
        ? "Pago en parcialidades o diferido"
        : "Pago en una sola exhibición";

        $orden["folio"] = $orden["folio"]
            ?: $this->folioOrden($id, $inventario);

        $orden["items"] = $items;

        $orden["items_edicion"] = array_map(
            static fn($item) => $item["detalle_comercial"]["entrada"],
            $items
        );

        $orden["puede_editar"] = in_array(
    $orden["estado"],
    ["REGISTRADA", "BORRADOR", "PENDIENTE"],
    true
) && !(int)$orden["tiene_compras"];

       $orden["puede_cancelar"] = in_array(
    $orden["estado"],
    [
        "REGISTRADA",
        "BORRADOR",
        "PENDIENTE",
        "AUTORIZADA",
        "ENVIADA"
    ],
    true
) && !(int)$orden["tiene_compras_activas"];


        $orden["puede_cerrar"] = (

            $orden["compra_estado"] === "VINCULANDO"

            ||

            (
                in_array(
                    $orden["estado"],
                    [
                        "REGISTRADA",
                        "AUTORIZADA",
                        "ENVIADA"
                    ],
                    true
                ) &&
                !(int)$orden["tiene_compras"]
            )

        );

                $orden["tipo_operacion"] = $inventario
            ? "compras_inventario"
            : "ordenes_compra";

        $orden["puede_recibir"] = false;

        if ($inventario) {

            $orden["fecha_emision"] =
                $orden["fecha_alta"];

            $orden["puede_editar"] = false;

            $orden["puede_cancelar"] = false;

            $orden["puede_cerrar"] = false;

            $orden["puede_recibir"] = in_array(
                $orden["estado"],
                ["EN_TRANSITO", "PARCIAL"],
                true
            );

        }

        $orden["compra_id"] = $orden["compra_id"] !== null

            ? (int)$orden["compra_id"]

            : null;
        unset(
            $orden["solicitud_id"],
            $orden["huella"]
        );

        return $orden;

    }

    public function getOrdenCompra(
        array $data = [],
        bool $inventario = false
    ): array {

        return $this->operacion(
            function () use ($data, $inventario): array {

                $id = $this->entero(
                    $data["id"] ?? 0,
                    "id",
                    1
                );

                return $this->cargarOrden(
                    $id,
                    $inventario
                );

            },

            $inventario
                ? "Compra de inventario consultada correctamente."
                : "Orden de compra consultada correctamente."

        );

    }

    public function getOrdenesCompra(
        array $data = [],
        bool $inventario = false
    ): array {

        return $this->operacion(function () use (
            $data,
            $inventario
        ): array {

            $tabla = $inventario
                ? "compras_inventario"
                : "ordenes_compra";

            $buscar = $this->texto($data, "buscar", 100) ?? "";
            $estado = $this->texto($data, "estado", 20) ?? "TODAS";

                        $estados = $inventario

                ? [
                    "TODAS",
                    "BORRADOR",
                    "PENDIENTE",
                    "VINCULANDO",
                    "EN_TRANSITO",
                    "PARCIAL",
                    "APLICANDO",
                    "APLICADA",
                    "CANCELANDO",
                    "CANCELADA"
                ]

                : [
                    "TODAS",
                    "REGISTRADA",
                    "BORRADOR",
                    "PENDIENTE",
                    "AUTORIZADA",
                    "ENVIADA",
                    "RECHAZADA",
                    "CERRADA",
                    "CANCELADA"
                ];

            if (!in_array($estado, $estados, true)) {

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

            $from = " FROM " . $tabla . " o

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

                        $camposOperacion = $inventario

                ? "o.fecha_alta AS fecha_emision,
                   o.destino,
                   o.orden_compra_id,
                   0 AS puede_editar"

                : "o.fecha_emision,
                   NULL AS destino,
                   NULL AS orden_compra_id,

                   (
                       o.estado IN (
                           'REGISTRADA',
                           'BORRADOR',
                           'PENDIENTE'
                       )

                       AND NOT EXISTS (

                           SELECT 1
                           FROM compras_inventario ci
                           WHERE ci.corp_id = o.corp_id
                             AND ci.orden_compra_id = o.id

                       )

                   ) AS puede_editar";

            $ordenes = $this->filas(

                "SELECT o.id,
                        o.folio,
                        o.proveedor_id,
                        o.almacen_id,
                        o.titulo,
                        o.referencia,
                        o.moneda,
                        o.subtotal,
                        o.total,
                        o.estado,
                        o.version,
                        o.fecha_alta,
                        o.fecha_edicion,
                        o.fecha_entrega_estimada,

                        s.name AS proveedor,
                        a.nombre AS almacen,

                        " . $camposOperacion .

                $from . $where .

                " ORDER BY o.fecha_alta DESC, o.id DESC
                  LIMIT ? OFFSET ?",

                array_merge(
                    $params,
                    [$limite, $offset]
                ),

                str_repeat("s", count($params)) . "ii"

            );

            foreach ($ordenes as &$orden) {

                $orden["id"] = (int)$orden["id"];
                $orden["version"] = (int)$orden["version"];

                $orden["folio"] = $orden["folio"]

                    ?: $this->folioOrden(
                        $orden["id"],
                        $inventario
                    );

            }

            unset($orden);

            return compact(
                "ordenes",
                "total",
                "pagina",
                "paginas",
                "limite"
            );

        }, $inventario
            ? "Compras de inventario consultadas correctamente."
            : "Órdenes de compra consultadas correctamente."
        );

    }

    private function recuperarSolicitud(
        string $token,
        string $huella,
        bool $inventario = false
    ): ?array {

        $tabla = $inventario
            ? "compras_inventario"
            : "ordenes_compra";

        $registro = $this->fila(
            "SELECT id,
                    folio,
                    huella,
                    eliminado
             FROM " . $tabla . "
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
                "La solicitud pertenece a otra operación."
            );

        }

        $id = (int)$registro["id"];

        if ($registro["folio"] === null) {

            $this->ejecutar(
                "UPDATE " . $tabla . "
                 SET folio = ?
                 WHERE corp_id = ?
                   AND id = ?
                   AND eliminado = 0
                   AND folio IS NULL",

                [
                    $this->folioOrden(
                        $id,
                        $inventario
                    ),
                    $this->corpId,
                    $id
                ]

            )->close();

        }

        return $this->cargarOrden(
            $id,
            $inventario
        );

    }

    // ========================================================
    // REGISTRAR O EDITAR UNA ORDEN
    // ========================================================

    public function guardarOrdenCompra(
        array $data = [],
        bool $guardar = true,
        bool $inventario = false
    ): array {

        $documento = $inventario
            ? "Compra de inventario"
            : "Orden de compra";

        $json = $this->operacion(function () use (
            $data,
            $guardar,
            $inventario
        ): array {

            $tabla = $inventario
                ? "compras_inventario"
                : "ordenes_compra";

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
            if ($inventario && $edicion) {

                throw new UnexpectedValueException(
                    "La compra registrada todavía no admite edición."
                );

            }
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
                    $huella,
                    $inventario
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

            // DETERMINAR ESTADO DE LA OPERACIÓN

            $estadoEntrada = $this->texto(
                $datos,
                "estado",
                20
            ) ?? "REGISTRADA";

            $destino = null;

            if ($inventario) {

                $destino = $this->texto(
                    $datos,
                    "destino",
                    10
                ) ?? "TRANSITO";

                if (!in_array(
                    $destino,
                    ["TRANSITO", "ALMACEN"],
                    true
                )) {

                    throw new InvalidArgumentException(
                        "Selecciona un destino válido."
                    );

                }

                if ($destino === "ALMACEN") {

                    throw new UnexpectedValueException(
                        "La recepción directa en almacén aún no está disponible."
                    );

                }

                if (!in_array(
                    $estadoEntrada,
                    ["REGISTRADA", "EN_TRANSITO"],
                    true
                )) {

                    throw new InvalidArgumentException(
                        "El estado de la compra no es válido."
                    );

                }

                $estado = "EN_TRANSITO";

            } else {

                if ($estadoEntrada !== "REGISTRADA") {

                    throw new InvalidArgumentException(
                        "El estado de registro no es válido."
                    );

                }

                $estado = "REGISTRADA";

            }

            // PREPARAR CÁLCULO Y PARTIDAS

            $calculo = $this->prepararOrden(
                $datos,
                $guardar,
                $inventario
            );

            $campos = $calculo["campos"];

            $campos["estado"] = $estado;

            if ($inventario) {

                $campos["destino"] = $destino;

                $campos["orden_compra_id"] = null;

            }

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
                    "presupuesto" => $campos["presupuesto"],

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

            // CONFIRMAR EXCESO DE PRESUPUESTO

if (
    $campos["presupuesto"] !== null &&
    $calculo["total_centavos"] >
        $this->centavos($campos["presupuesto"]) &&
    ($datos["confirmar_exceso"] ?? 0) !== 1
) {

    throw new InvalidArgumentException(
        "El total supera el presupuesto. " .
        "Confirma el exceso antes de continuar."
    );

}

            if ($edicion) {

                // ACTUALIZAR ORDEN EXISTENTE

                $campos["usuario_edicion_id"] =
                    $this->usuarioOperador;

                $campos["fecha_edicion"] = $ahora;

                                if (empty($anterior["fecha_emision"])) {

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
                       AND estado IN ('REGISTRADA','BORRADOR','PENDIENTE')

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
                $campos["comprador_id"] = null;

                $campos["fecha_alta"] = $ahora;

                if (!$inventario) {

                    $campos["fecha_emision"] = $ahora;

                }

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
                        "INSERT INTO " . $tabla . " (" .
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
                    $huella,
                    $inventario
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

            ? $documento . " guardada correctamente."

            : $documento . " calculada correctamente."

        );

        if ($guardar && $json["status"] === "ok") {

            if (!empty($json["results"]["duplicada"])) {

                $json["answer"] =
                    "El registro ya existía.";

            } elseif (!empty($json["results"]["editada"])) {

                $json["answer"] =
                    $documento . " actualizada correctamente.";

            } else {

                $json["answer"] =
                    $documento . " registrada correctamente.";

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

    "REGISTRADA" => [
        //"ENVIADA",
        "CANCELADA"
    ],

    "ENVIADA" => [
        "CANCELADA"
    ],

    // COMPATIBILIDAD CON REGISTROS ANTERIORES

    "BORRADOR" => ["CANCELADA"],
    "PENDIENTE" => ["CANCELADA"],

    "AUTORIZADA" => [
        //"ENVIADA",
        "CANCELADA"
    ],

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

            // REGISTRAR ENVÍO AL PROVEEDOR

if ($estado === "ENVIADA") {

    $campos["usuario_envio_id"] =
        $this->usuarioOperador;

    $campos["fecha_envio"] = $ahora;

// CANCELAR ORDEN DE COMPRA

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