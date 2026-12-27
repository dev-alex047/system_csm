<?php

class ordenCompraPdf {

    public static function generarDocumento(
        array $empresa,
        array $orden
    ): string {

        // CARGAR LA LIBRERÍA PDF EXISTENTE

        if (!class_exists("FPDF")) {

            require_once dirname(__DIR__, 3) .
                "/php/cotizacionVenta.php";

        }

        if (!class_exists("FPDF")) {

            throw new RuntimeException(
                "No se encontró la librería FPDF."
            );

        }

        if (empty($orden["items"])) {

            throw new InvalidArgumentException(
                "La orden de compra no contiene partidas."
            );

        }

        $logo = self::resolverLogo(
            $empresa["img_empresa"] ?? ""
        );

        $pdf = new class($empresa, $orden, $logo) extends FPDF {

            private array $empresaDatos;
            private array $ordenDatos;

            private ?array $logoEmpresa;

            private array $colorInstitucional = [8, 107, 71];

            private array $anchos = [
                9,
                60,
                17,
                17,
                23,
                20,
                18,
                26
            ];

            public function __construct(
                array $empresa,
                array $orden,
                ?array $logo
            ) {

                parent::__construct(
                    "P",
                    "mm",
                    "Letter"
                );

                $this->empresaDatos = $empresa;
                $this->ordenDatos = $orden;
                $this->logoEmpresa = $logo;

                $this->SetMargins(12, 12, 12);
                $this->SetAutoPageBreak(true, 18);

                $this->AliasNbPages();

                $color = (string)(
                    $empresa["color_institucional"] ?? ""
                );

                if (preg_match('/^#[a-fA-F0-9]{6}$/D', $color)) {

                    $rgb = [

                        hexdec(substr($color, 1, 2)),
                        hexdec(substr($color, 3, 2)),
                        hexdec(substr($color, 5, 2))

                    ];

                    $luminosidad =
                        $rgb[0] * 0.2126 +
                        $rgb[1] * 0.7152 +
                        $rgb[2] * 0.0722;

                    if ($luminosidad < 175) {

                        $this->colorInstitucional = $rgb;

                    }

                }

            }

            // =================================================
            // FUNCIONES AUXILIARES
            // =================================================

            public function texto($valor): string {

                return mb_convert_encoding(
                    (string)($valor ?? ""),
                    "Windows-1252",
                    "UTF-8"
                );

            }

            public function dinero($valor): string {

                return number_format(
                    (float)$valor,
                    2,
                    ".",
                    ","
                );

            }

            private function decimalVisible($valor): string {

                $valor = (string)$valor;

                if (!str_contains($valor, ".")) {
                    return $valor;
                }

                return rtrim(
                    rtrim($valor, "0"),
                    "."
                );

            }

            public function fechaVisible($valor): string {

                if (empty($valor)) {
                    return "";
                }

                $fecha = DateTime::createFromFormat(
                    "!Y-m-d",
                    substr((string)$valor, 0, 10)
                );

                return $fecha
                    ? $fecha->format("d/m/Y")
                    : (string)$valor;

            }

            private function comprobarEspacio(
                float $altura
            ): void {

                if ($this->GetY() + $altura > $this->h - 20) {

                    $this->AddPage();

                }

            }

            // =================================================
            // ENCABEZADO DEL DOCUMENTO
            // =================================================

            public function Header() {

                $empresa = $this->empresaDatos;
                $orden = $this->ordenDatos;

                $this->SetXY(12, 12);

                $this->SetFillColor(
                    ...$this->colorInstitucional
                );

                $this->SetTextColor(255, 255, 255);
                $this->SetFont("Helvetica", "B", 13);

                $this->Cell(
                    110,
                    11,
                    $this->texto("ORDEN DE COMPRA"),
                    0,
                    0,
                    "L",
                    true
                );

                $this->SetFont("Helvetica", "B", 11);

                $this->Cell(
                    0,
                    11,
                    $this->texto($orden["folio"]),
                    0,
                    1,
                    "R",
                    true
                );

                $this->Ln(4);

                // LOGOTIPO CORPORATIVO

                $y = $this->GetY();

                $xTexto = 12;
                $alturaLogo = 0;

                if ($this->logoEmpresa !== null) {

                    $logo = $this->logoEmpresa;

                    $ancho = min(
                        30,
                        20 * $logo["ancho"] / $logo["alto"]
                    );

                    $alto = $ancho *
                        $logo["alto"] / $logo["ancho"];

                    try {

                        $this->Image(
                            $logo["ruta"],
                            12,
                            $y,
                            $ancho,
                            $alto,
                            $logo["tipo"]
                        );

                        $xTexto = 46;
                        $alturaLogo = $alto;

                    } catch (Throwable $e) {

                        error_log(
                            "[ORDEN_COMPRA_PDF] No fue posible cargar el logotipo."
                        );

                    }

                }

                // INFORMACIÓN DE LA EMPRESA

                $anchoTexto = $this->w - 12 - $xTexto;

                $this->SetXY($xTexto, $y);

                $this->SetTextColor(
                    ...$this->colorInstitucional
                );

                $this->SetFont("Helvetica", "B", 15);

                $this->MultiCell(
                    $anchoTexto,
                    6,
                    $this->texto(
                        $empresa["nombre"] ?? "SM Corp"
                    )
                );

                $this->SetX($xTexto);

                $this->SetTextColor(55, 60, 57);
                $this->SetFont("Helvetica", "", 8.5);

                $datos = array_filter([

                    $empresa["razon_social"] ?? null,

                    !empty($empresa["rfc"])
                        ? "RFC: " . $empresa["rfc"]
                        : null,

                    $empresa["telefono"] ?? null,
                    $empresa["correo"] ?? null

                ]);

                if ($datos) {

                    $this->MultiCell(
                        $anchoTexto,
                        4.5,
                        $this->texto(
                            implode(" | ", $datos)
                        )
                    );

                }

                $direccion = array_filter([

                    $empresa["direccion"] ?? null,
                    $empresa["colonia"] ?? null,
                    $empresa["municipio"] ?? null,
                    $empresa["estado"] ?? null,
                    $empresa["codigo_postal"] ?? null

                ]);

                if ($direccion) {

                    $this->SetX($xTexto);

                    $this->MultiCell(
                        $anchoTexto,
                        4.5,
                        $this->texto(
                            implode(", ", $direccion)
                        )
                    );

                }

                $this->SetY(
                    max(
                        $this->GetY(),
                        $y + $alturaLogo
                    ) + 3
                );

                // ESTADO DE LA ORDEN

                $estado = $orden["estado"] ?? "";

                $this->SetFont("Helvetica", "B", 8.5);

                if (in_array($estado, [

                    "BORRADOR",
                    "PENDIENTE",
                    "CANCELADA",
                    "RECHAZADA"

                ], true)) {

                    $this->SetTextColor(180, 42, 42);

                    $mensaje = $estado .
                        " - DOCUMENTO NO VÁLIDO PARA COMPRA";

                } else {

                    $this->SetTextColor(
                        ...$this->colorInstitucional
                    );

                    $mensaje = "ESTADO: " . $estado;

                }

                $this->MultiCell(
                    0,
                    4.5,
                    $this->texto($mensaje)
                );

                $this->Ln(2);

                $this->SetDrawColor(
                    ...$this->colorInstitucional
                );

                $this->SetLineWidth(0.4);

                $this->Line(
                    12,
                    $this->GetY(),
                    $this->w - 12,
                    $this->GetY()
                );

                $this->SetLineWidth(0.2);

                $this->Ln(5);

                $this->SetTextColor(40, 45, 42);

            }

            // =================================================
            // PIE DE PÁGINA
            // =================================================

            public function Footer() {

                $this->SetY(-14);

                $this->SetDrawColor(215, 222, 218);

                $this->Line(
                    12,
                    $this->GetY(),
                    $this->w - 12,
                    $this->GetY()
                );

                $this->Ln(2);

                $this->SetFont("Helvetica", "", 8);
                $this->SetTextColor(105, 115, 110);

                $this->Cell(
                    120,
                    5,
                    $this->texto(
                        "Orden de compra | " .
                        $this->ordenDatos["folio"]
                    )
                );

                $this->Cell(
                    0,
                    5,
                    $this->texto(
                        "Página " . $this->PageNo() . " de {nb}"
                    ),
                    0,
                    0,
                    "R"
                );

            }

            // =================================================
            // DIVIDIR TEXTOS EN LÍNEAS
            // =================================================

            private function lineas(
                string $texto,
                float $ancho
            ): array {

                $resultado = [];

                $parrafos = preg_split(
                    '/\r\n|\n|\r/',
                    $this->texto($texto)
                );

                foreach ($parrafos as $parrafo) {

                    $restante = trim($parrafo);

                    if ($restante === "") {

                        $resultado[] = "";

                        continue;

                    }

                    while ($restante !== "") {

                        $largo = strlen($restante);

                        $cantidad = 0;

                        while (
                            $cantidad < $largo &&
                            $this->GetStringWidth(
                                substr(
                                    $restante,
                                    0,
                                    $cantidad + 1
                                )
                            ) <= $ancho
                        ) {

                            $cantidad++;

                        }

                        if ($cantidad >= $largo) {

                            $resultado[] = $restante;

                            break;

                        }

                        $cantidad = max(1, $cantidad);

                        $corte = strrpos(
                            substr($restante, 0, $cantidad),
                            " "
                        );

                        if ($corte !== false && $corte > 0) {

                            $cantidad = $corte;

                        }

                        $resultado[] = substr(
                            $restante,
                            0,
                            $cantidad
                        );

                        $restante = ltrim(
                            substr(
                                $restante,
                                $cantidad
                            )
                        );

                    }

                }

                return $resultado ?: [""];

            }

            // =================================================
            // BLOQUES DE INFORMACIÓN
            // =================================================

            public function seccion(
                string $titulo,
                string $contenido
            ): void {

                if (trim($contenido) === "") {
                    return;
                }

                $this->comprobarEspacio(16);

                $this->SetFont("Helvetica", "B", 9);

                $this->SetTextColor(
                    ...$this->colorInstitucional
                );

                $this->Cell(
                    0,
                    6,
                    $this->texto($titulo),
                    0,
                    1
                );

                $this->SetFont("Helvetica", "", 9);
                $this->SetTextColor(45, 50, 47);

                $this->MultiCell(
                    0,
                    4.8,
                    $this->texto($contenido)
                );

                $this->Ln(3);

            }

            public function dosColumnas(
                string $tituloIzquierda,
                string $contenidoIzquierda,
                string $tituloDerecha,
                string $contenidoDerecha
            ): void {

                $ancho = 93;
                $separacion = 4;
                $alturaLinea = 4.5;

                $this->SetFont("Helvetica", "", 8.5);

                $izquierda = $this->lineas(
                    $contenidoIzquierda,
                    $ancho - 6
                );

                $derecha = $this->lineas(
                    $contenidoDerecha,
                    $ancho - 6
                );

                $altura = 11 + max(
                    count($izquierda),
                    count($derecha)
                ) * $alturaLinea;

                $this->comprobarEspacio($altura + 4);

                if ($this->GetY() + $altura > $this->h - 20) {

                    $this->seccion(
                        $tituloIzquierda,
                        $contenidoIzquierda
                    );

                    $this->seccion(
                        $tituloDerecha,
                        $contenidoDerecha
                    );

                    return;

                }

                $y = $this->GetY();

                $bloques = [

                    [
                        "x" => 12,
                        "titulo" => $tituloIzquierda,
                        "lineas" => $izquierda
                    ],

                    [
                        "x" => 12 + $ancho + $separacion,
                        "titulo" => $tituloDerecha,
                        "lineas" => $derecha
                    ]

                ];

                foreach ($bloques as $bloque) {

                    $x = $bloque["x"];

                    $this->SetFillColor(245, 248, 246);
                    $this->SetDrawColor(220, 225, 222);

                    $this->Rect(
                        $x,
                        $y,
                        $ancho,
                        $altura,
                        "DF"
                    );

                    $this->SetXY($x + 2, $y + 2);

                    $this->SetFont("Helvetica", "B", 8.5);

                    $this->SetTextColor(
                        ...$this->colorInstitucional
                    );

                    $this->Cell(
                        $ancho - 4,
                        6,
                        $this->texto($bloque["titulo"])
                    );

                    $this->SetFont("Helvetica", "", 8.5);
                    $this->SetTextColor(45, 50, 47);

                    foreach ($bloque["lineas"] as $i => $linea) {

                        $this->SetXY(
                            $x + 2,
                            $y + 8 + $i * $alturaLinea
                        );

                        $this->Cell(
                            $ancho - 4,
                            $alturaLinea,
                            $linea
                        );

                    }

                }

                $this->SetXY(
                    12,
                    $y + $altura + 4
                );

            }

            // =================================================
            // ENCABEZADO DE LA TABLA DE PRODUCTOS
            // =================================================

            public function encabezadoProductos(): void {

                $this->comprobarEspacio(15);

                $this->SetX(12);

                $this->SetFillColor(
                    ...$this->colorInstitucional
                );

                $this->SetTextColor(255, 255, 255);
                $this->SetFont("Helvetica", "B", 7.5);

                $columnas = [

                    "#",
                    "PRODUCTO / DESCRIPCIÓN",
                    "CANT.",
                    "UNIDAD",
                    "COSTO UNIT.",
                    "DESC.",
                    "IVA",
                    "IMPORTE NETO"

                ];

                foreach ($columnas as $i => $columna) {

                    $this->Cell(
                        $this->anchos[$i],
                        8,
                        $this->texto($columna),
                        0,
                        0,
                        $i === 1 ? "L" : "C",
                        true
                    );

                }

                $this->Ln();

                $this->SetFont("Helvetica", "", 8);
                $this->SetTextColor(40, 45, 42);

            }

            // =================================================
            // PARTIDAS CON ALTURA DINÁMICA Y PAGINACIÓN
            // =================================================

            public function partida(array $item): void {

                $descripcion = trim(
                    ($item["codigo_producto"] ?? "") . " " .
                    ($item["producto"] ?? "")
                );

                if (!empty($item["codigo_proveedor"])) {

                    $descripcion .= "\nClave proveedor: " .
                        $item["codigo_proveedor"];

                }

                if (!empty($item["descripcion_producto"])) {

                    $descripcion .= "\n" .
                        $item["descripcion_producto"];

                }

                $valores = [

                    (string)$item["partida"],

                    $descripcion,

                    $this->decimalVisible(
                        $item["cantidad"]
                    ),

                    (string)$item["unidad"],

                    $this->decimalVisible(
                        $item["costo_unitario"]
                    ),

                    $this->dinero(
                        $item["monto_descuento_producto"]
                    ),

                    $this->dinero(
                        $item["monto_iva_producto"]
                    ),

                    $this->dinero(
                        $item["importe_producto"]
                    )

                ];

                $this->SetFont("Helvetica", "", 8);

                $lineas = [];

                foreach ($valores as $i => $valor) {

                    $lineas[$i] = $this->lineas(
                        $valor,
                        $this->anchos[$i] - 3
                    );

                }

                $cantidadLineas = max(
                    array_map("count", $lineas)
                );

                $inicio = 0;
                $alturaLinea = 4.8;

                while ($inicio < $cantidadLineas) {

                    $disponibles = (int)floor(
                        (
                            $this->h - 20 - $this->GetY()
                        ) / $alturaLinea
                    );

                    if ($disponibles < 1) {

                        $this->AddPage();

                        $this->encabezadoProductos();

                        $disponibles = (int)floor(
                            (
                                $this->h - 20 - $this->GetY()
                            ) / $alturaLinea
                        );

                        if ($disponibles < 1) {

                            throw new RuntimeException(
                                "No hay espacio suficiente para las partidas."
                            );

                        }

                    }

                    $cantidad = min(
                        $disponibles,
                        $cantidadLineas - $inicio
                    );

                    $altura = $cantidad * $alturaLinea;

                    $x = 12;
                    $y = $this->GetY();

                    $this->SetDrawColor(220, 225, 222);

                    $relleno = (int)$item["partida"] % 2 === 0;

                    if ($relleno) {

                        $this->SetFillColor(247, 249, 248);

                    }

                    foreach ($this->anchos as $i => $ancho) {

                        $this->Rect(
                            $x,
                            $y,
                            $ancho,
                            $altura,
                            $relleno ? "DF" : "D"
                        );

                        for ($j = 0; $j < $cantidad; $j++) {

                            $this->SetXY(
                                $x,
                                $y + $j * $alturaLinea
                            );

                            $alineacion = $i === 1

                                ? "L"

                                : (
                                    in_array($i, [0, 3], true)
                                        ? "C"
                                        : "R"
                                );

                            $this->Cell(
                                $ancho,
                                $alturaLinea,
                                $lineas[$i][$inicio + $j] ?? "",
                                0,
                                0,
                                $alineacion
                            );

                        }

                        $x += $ancho;

                    }

                    $this->SetXY(
                        12,
                        $y + $altura
                    );

                    $inicio += $cantidad;

                }

            }

            // =================================================
            // IMPORTES Y TOTAL DE LA ORDEN
            // =================================================

            public function totales(): void {

                $orden = $this->ordenDatos;

                $filas = [

                    ["Subtotal", $orden["subtotal"]],

                    ["Descuento (-)", $orden["total_descuento"]],

                    ["IVA", $orden["iva"]]

                ];

                if ((float)($orden["ieps"] ?? 0) > 0) {

                    $filas[] = [
                        "IEPS",
                        $orden["ieps"]
                    ];

                }

                if ((float)($orden["retencion_iva"] ?? 0) > 0) {

                    $filas[] = [
                        "Retención IVA (-)",
                        $orden["retencion_iva"]
                    ];

                }

                if ((float)($orden["retencion_isr"] ?? 0) > 0) {

                    $filas[] = [
                        "Retención ISR (-)",
                        $orden["retencion_isr"]
                    ];

                }

                $altura = count($filas) * 6 + 18;

                $this->comprobarEspacio($altura);

                $this->Ln(3);

                $this->SetFont("Helvetica", "", 9);
                $this->SetTextColor(45, 50, 47);

                foreach ($filas as [$nombre, $valor]) {

                    $this->SetX(112);

                    $this->Cell(
                        45,
                        6,
                        $this->texto($nombre)
                    );

                    $this->Cell(
                        45,
                        6,
                        $this->dinero($valor),
                        0,
                        1,
                        "R"
                    );

                }

                // TOTAL DESTACADO

                $this->SetFillColor(
                    ...$this->colorInstitucional
                );

                $this->SetTextColor(255, 255, 255);

                $this->SetFont("Helvetica", "B", 11);

                $this->SetX(112);

                $this->Cell(
                    42,
                    11,
                    $this->texto(
                        "TOTAL " . $orden["moneda"]
                    ),
                    0,
                    0,
                    "L",
                    true
                );

                $this->Cell(
                    48,
                    11,
                    $this->dinero($orden["total"]),
                    0,
                    1,
                    "R",
                    true
                );

                $this->SetTextColor(45, 50, 47);

                $this->Ln(4);

            }

        };

        // =====================================================
        // GENERAR EL DOCUMENTO
        // =====================================================

        $pdf->SetTitle(
            $pdf->texto(
                "Orden de compra " . $orden["folio"]
            )
        );

        $pdf->SetAuthor(
            $pdf->texto(
                $empresa["nombre"] ?? "SM Corp"
            )
        );

        $pdf->SetCreator("Sistema SM Corp");

        $pdf->AddPage();

        // INFORMACIÓN DEL PROVEEDOR

        $proveedor = array_filter([

            $orden["proveedor"] ?? null,

            $orden["proveedor_razon_social"] ?? null,

            !empty($orden["proveedor_rfc"])
                ? "RFC: " . $orden["proveedor_rfc"]
                : null,

            $orden["proveedor_direccion"] ?? null,

            !empty($orden["proveedor_contacto"])
                ? "Contacto: " . $orden["proveedor_contacto"]
                : null,

            $orden["proveedor_telefono"] ?? null,

            $orden["proveedor_correo"] ?? null

        ]);

        // INFORMACIÓN COMERCIAL DE LA ORDEN

        $datosCompra = [

            "Fecha: " . $pdf->fechaVisible(
                $orden["fecha_emision"] ??
                $orden["fecha_alta"]
            ),

            "Condición de pago: " .
                $orden["condicion_pago"],

            "Moneda: " . $orden["moneda"],

            "Almacén: " . ($orden["almacen"] ?? "")

        ];

        // FORMA Y MÉTODO DE PAGO

if (!empty($orden["forma_pago"])) {

    $datosCompra[] = "Forma de pago: " .
        ($orden["forma_pago_nombre"] ?? $orden["forma_pago"]);

}

if (!empty($orden["tipo_pago"])) {

    $datosCompra[] =
        "Método de pago: " . $orden["tipo_pago"];

}

        if ((int)($orden["dias_credito"] ?? 0) > 0) {

            $datosCompra[] =
                "Días de crédito: " . $orden["dias_credito"];

        }

        if (!empty($orden["comprador"])) {

            $datosCompra[] =
                "Comprador: " . $orden["comprador"];

        }

        if (!empty($orden["fecha_entrega_estimada"])) {

            $datosCompra[] = "Entrega estimada: " .
                $pdf->fechaVisible(
                    $orden["fecha_entrega_estimada"]
                );

        }

        if (!empty($orden["fecha_vencimiento"])) {

            $datosCompra[] = "Vigencia: " .
                $pdf->fechaVisible(
                    $orden["fecha_vencimiento"]
                );

        }

        $pdf->dosColumnas(

            "INFORMACIÓN DEL PROVEEDOR",

            implode("\n", array_unique($proveedor)),

            "INFORMACIÓN DE LA COMPRA",

            implode("\n", $datosCompra)

        );

        // DOMICILIO DE ENTREGA

        $pdf->seccion(
            "DOMICILIO DE ENTREGA",
            (string)($orden["domicilio_entrega"] ?? "")
        );

        // REFERENCIAS DE LA ORDEN

        $referencias = array_filter([

            $orden["titulo"] ?? null,

            !empty($orden["referencia"])
                ? "Referencia: " . $orden["referencia"]
                : null,

            !empty($orden["referencia_proveedor"])
                ? "Referencia proveedor: " .
                    $orden["referencia_proveedor"]
                : null

        ]);

        $pdf->seccion(
            "CONCEPTO Y REFERENCIAS",
            implode("\n", $referencias)
        );

        // TABLA DE PRODUCTOS

        $pdf->encabezadoProductos();

        foreach ($orden["items"] as $item) {

            $pdf->partida($item);

        }

        // RESUMEN DE IMPORTES

        $pdf->totales();

        // OBSERVACIONES

        $pdf->seccion(
            "OBSERVACIONES",
            (string)($orden["observaciones"] ?? "")
        );

        // TÉRMINOS Y CONDICIONES

        $pdf->seccion(
            "TÉRMINOS Y CONDICIONES",
            (string)($orden["terminos_condiciones"] ?? "")
        );

        // INFORMACIÓN DE AUTORIZACIÓN

        if (
            !empty($orden["fecha_autorizacion"]) &&
            in_array($orden["estado"], [

                "AUTORIZADA",
                "ENVIADA",
                "CERRADA"

            ], true)
        ) {

            $pdf->seccion(

                "AUTORIZACIÓN DE COMPRA",

                "Fecha de autorización: " .
                $orden["fecha_autorizacion"]

            );

        }

        // NO INCLUIR NOTAS INTERNAS EN EL PDF DEL PROVEEDOR

        return $pdf->Output("S");

    }

    // =========================================================
    // RESOLVER LOGOTIPO CORPORATIVO LOCAL
    // =========================================================

    private static function resolverLogo(
        string $ruta
    ): ?array {

        $ruta = trim($ruta);

        if ($ruta === "") {
            return null;
        }

        $raiz = realpath(
            dirname(__DIR__, 3)
        );

        if (!$raiz) {
            return null;
        }

        $partes = parse_url($ruta);

        if ($partes === false) {
            return null;
        }

        // NO DESCARGAR IMÁGENES DESDE INTERNET

        if (isset($partes["host"])) {

            $hostActual = parse_url(
                "http://" . ($_SERVER["HTTP_HOST"] ?? ""),
                PHP_URL_HOST
            );

            if (
                !$hostActual ||
                strcasecmp(
                    $hostActual,
                    $partes["host"]
                ) !== 0
            ) {
                return null;
            }

        }

        if (
            isset($partes["scheme"]) &&
            !in_array(
                strtolower($partes["scheme"]),
                ["http", "https"],
                true
            )
        ) {
            return null;
        }

        $ruta = rawurldecode(
            $partes["path"] ?? ""
        );

        if (
            $ruta === "" ||
            str_contains($ruta, "\0")
        ) {
            return null;
        }

        $prefijo = "/" . basename($raiz) . "/";

        if (str_starts_with($ruta, $prefijo)) {

            $ruta = substr(
                $ruta,
                strlen($prefijo)
            );

        }

        $ruta = ltrim($ruta, "/");

        $candidatos = [

            $raiz . "/" . $ruta,
            $raiz . "/php/" . $ruta

        ];

        foreach ($candidatos as $candidato) {

            $real = realpath($candidato);

            if (
                !$real ||
                !str_starts_with(
                    $real,
                    $raiz . DIRECTORY_SEPARATOR
                ) ||
                !is_file($real) ||
                !is_readable($real)
            ) {
                continue;
            }

            if (filesize($real) > 5242880) {

                continue;

            }

            $info = @getimagesize($real);

            if (
                !$info ||
                $info[0] <= 0 ||
                $info[1] <= 0 ||
                $info[0] > 5000 ||
                $info[1] > 5000
            ) {
                continue;
            }

            $tipo = match ($info[2]) {

                IMAGETYPE_JPEG => "JPG",
                IMAGETYPE_PNG => "PNG",
                default => null

            };

            if ($tipo !== null) {

                return [

                    "ruta" => $real,
                    "ancho" => $info[0],
                    "alto" => $info[1],
                    "tipo" => $tipo

                ];

            }

        }

        return null;

    }

}