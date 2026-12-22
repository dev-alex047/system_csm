<?php

require_once __DIR__ . "/libs/fpdf/fpdf.php";

class cotizacionVenta extends FPDF
{
    private $empresa = [];
    private $cotizacion = [];
    private $formatoDocumento = "CARTA";
    private $termico = false;
    private $margenDocumento = 15;
    private $anchoUtil = 185.9;
    private $verde = [8, 107, 71];
    private $logo = "";
    private $margenInferior = 18;

    public function __construct(
        array $empresa,
        array $cotizacion,
        string $formato = "CARTA",
        float $altoTicket = 280
    ) {
        if (!in_array($formato, ["CARTA", "TICKET80", "TICKET58"], true)) {
            throw new InvalidArgumentException("Formato de documento inválido.");
        }

        $this->empresa = $empresa;
        $this->cotizacion = $cotizacion;
        $this->formatoDocumento = $formato;
        $this->termico = $formato !== "CARTA";

        if ($this->termico) {
            $ancho = $formato === "TICKET58" ? 58 : 80;
            $this->margenDocumento = 3;

            parent::__construct("P", "mm", [$ancho, $altoTicket]);

            $this->verde = [0, 0, 0];
        } else {
            parent::__construct("P", "mm", "Letter");

            $color = $empresa["color_institucional"] ?? "";

            if (preg_match('/^#[0-9A-Fa-f]{6}$/D', $color)) {
                $rgb = [
                    hexdec(substr($color, 1, 2)),
                    hexdec(substr($color, 3, 2)),
                    hexdec(substr($color, 5, 2))
                ];

                // EVITAR COLORES DEMASIADO CLAROS EN EL DOCUMENTO

                if (($rgb[0] * .299 + $rgb[1] * .587 + $rgb[2] * .114) < 155) {
                    $this->verde = $rgb;
                }
            }
        }

        $this->anchoUtil = $this->GetPageWidth() - $this->margenDocumento * 2;

        $this->SetMargins(
            $this->margenDocumento,
            12,
            $this->margenDocumento
        );

        $this->SetAutoPageBreak(true, $this->margenInferior);
        $this->SetDisplayMode("fullwidth");
        $this->AliasNbPages();

        $this->SetTitle($this->texto(
            "Cotización " . ($cotizacion["folio"] ?? "")
        ));

        $this->SetAuthor($this->texto($empresa["nombre"] ?? ""));
        $this->SetCreator("SM Corp");

        $this->logo = $this->rutaLogo();
    }

    private function texto($valor): string {
        $resultado = iconv(
            "UTF-8",
            "Windows-1252//TRANSLIT//IGNORE",
            (string)$valor
        );

        return $resultado === false ? "" : $resultado;
    }

    private function dinero($valor): string {
        $valor = (float)$valor;

        return ($valor < 0 ? "-$" : "$") .
            number_format(abs($valor), 2, ".", ",");
    }

    private function cantidad($valor): string {
        return rtrim(rtrim(number_format((float)$valor, 8, ".", ""), "0"), ".");
    }

    private function fecha($valor): string {
        if (!$valor) return "Por definir";

        $tiempo = strtotime((string)$valor);

        return $tiempo === false
            ? (string)$valor
            : date("d/m/Y", $tiempo);
    }

    private function rutaLogo(): string {
        if ($this->termico && empty($this->empresa["mostrar_img_ticket"])) {
            return "";
        }

        $relativa = trim((string)($this->empresa["img_empresa"] ?? ""));

        if ($relativa === "") return "";

        $directorio = realpath(dirname(__DIR__) . "/uploads/empresas");
        $ruta = realpath(dirname(__DIR__) . "/" . $relativa);

        if (!$directorio || !$ruta ||
            !str_starts_with($ruta, $directorio . DIRECTORY_SEPARATOR) ||
            !is_file($ruta)) {
            return "";
        }

        $info = @getimagesize($ruta);

        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            return "";
        }

        return $ruta;
    }

    private function dibujarLogo($x, $y, $ancho, $alto): void {
        if ($this->logo === "") return;

        $info = getimagesize($this->logo);

        if (!$info || !$info[0] || !$info[1]) return;

        $escala = min($ancho / $info[0], $alto / $info[1]);

        $w = $info[0] * $escala;
        $h = $info[1] * $escala;

        $this->Image(
            $this->logo,
            $x + ($ancho - $w) / 2,
            $y + ($alto - $h) / 2,
            $w,
            $h,
            $info[2] === IMAGETYPE_PNG ? "PNG" : "JPG"
        );
    }

    private function espacio(float $alto): void {
        if ($this->GetY() + $alto >
            $this->GetPageHeight() - $this->margenInferior) {
            $this->AddPage();
        }
    }

    // ENCABEZADO GENERAL DEL DOCUMENTO

    public function Header() {
        $nombre = $this->empresa["nombre"] ?: $this->empresa["razon_social"];
        $folio = $this->cotizacion["folio"] ?? "";
        $margen = $this->margenDocumento;

        if ($this->termico) {
            $this->SetY(5);

            if ($this->logo !== "" && $this->PageNo() === 1) {
                $this->dibujarLogo(
                    ($this->GetPageWidth() - 28) / 2,
                    5, 28, 18
                );

                $this->SetY(25);
            }

            $this->SetTextColor(0, 0, 0);
            $this->SetFont("Arial", "B", 10);
            $this->MultiCell(0, 5, $this->texto($nombre), 0, "C");

            $this->SetFont("Arial", "B", 12);
            $this->Cell(0, 7, $this->texto("COTIZACIÓN"), 0, 1, "C");

            $this->SetFont("Arial", "", 9);
            $this->Cell(0, 5, $this->texto($folio), 0, 1, "C");

            $this->Ln(2);

        } else {
            $this->SetFillColor(...$this->verde);
            $this->Rect(0, 0, $this->GetPageWidth(), 3, "F");

            $xEmpresa = $margen;

            if ($this->logo !== "") {
                $this->dibujarLogo($margen, 11, 24, 24);
                $xEmpresa += 28;
            }

            $anchoEmpresa = $this->anchoUtil -
                ($xEmpresa - $margen) - 65;

            $this->SetXY($xEmpresa, 12);
            $this->SetFont("Arial", "B", 14);
            $this->SetTextColor(...$this->verde);

            $this->MultiCell(
                $anchoEmpresa, 6,
                $this->texto($nombre)
            );

            $yEmpresa = $this->GetY();

            $xDocumento = $this->GetPageWidth() - $margen - 60;

            $this->SetXY($xDocumento, 12);
            $this->SetFont("Arial", "B", 19);
            $this->Cell(60, 9, $this->texto("COTIZACIÓN"), 0, 1, "R");

            $this->SetX($xDocumento);
            $this->SetFont("Arial", "", 11);
            $this->SetTextColor(75, 88, 80);
            $this->Cell(60, 6, $this->texto($folio), 0, 1, "R");

            $this->SetY(max(37, $yEmpresa + 4, $this->GetY() + 4));
        }

        $this->SetDrawColor(...$this->verde);
        $this->SetLineWidth(.35);

        $this->Line(
            $margen,
            $this->GetY(),
            $this->GetPageWidth() - $margen,
            $this->GetY()
        );

        $this->Ln(4);
        $this->SetTextColor(35, 45, 40);
    }

    public function Footer() {
        $this->SetY(-14);
        $this->SetDrawColor(...$this->verde);
        $this->SetLineWidth(.25);

        $this->Line(
            $this->margenDocumento,
            $this->GetY(),
            $this->GetPageWidth() - $this->margenDocumento,
            $this->GetY()
        );

        $this->Ln(2);
        $this->SetTextColor(85, 95, 90);
        $this->SetFont("Arial", "", 7);

        if ($this->termico) {
            $this->Cell(
                0, 4,
                $this->texto("No es comprobante de pago"),
                0, 1, "C"
            );

            $this->Cell(
                0, 4,
                $this->texto("Pág. " . $this->PageNo() . "/{nb}"),
                0, 1, "C"
            );
        } else {
            $this->Cell(
                $this->anchoUtil - 28, 5,
                $this->texto("Cotización comercial. No es un comprobante de pago."),
                0, 0, "L"
            );

            $this->Cell(
                28, 5,
                $this->texto("Pág. " . $this->PageNo() . "/{nb}"),
                0, 1, "R"
            );
        }
    }

    // AJUSTAR DESCRIPCIONES A LA ANCHURA DISPONIBLE

    private function lineas($valor, float $ancho): array {
        $ancho = max(1, $ancho - 2);
        $resultado = [];

        $parrafos = preg_split(
            '/\r\n|\r|\n/',
            $this->texto($valor)
        );

        foreach ($parrafos as $parrafo) {
            $actual = "";
            $palabras = preg_split('/[ \t]+/', trim($parrafo));

            foreach ($palabras as $palabra) {
                $prueba = $actual === ""
                    ? $palabra
                    : $actual . " " . $palabra;

                if ($this->GetStringWidth($prueba) <= $ancho) {
                    $actual = $prueba;
                    continue;
                }

                if ($actual !== "") {
                    $resultado[] = $actual;
                    $actual = "";
                }

                while ($this->GetStringWidth($palabra) > $ancho &&
                    strlen($palabra) > 1) {

                    $corte = 1;

                    while ($corte < strlen($palabra) &&
                        $this->GetStringWidth(substr($palabra, 0, $corte + 1)) <= $ancho) {
                        $corte++;
                    }

                    $resultado[] = substr($palabra, 0, $corte);
                    $palabra = substr($palabra, $corte);
                }

                $actual = $palabra;
            }

            $resultado[] = $actual;
        }

        return $resultado ?: [""];
    }

    private function seccion(string $titulo): void {
        $this->espacio(14);

        $this->SetFont("Arial", "B", 10);
        $this->SetTextColor(...$this->verde);

        if ($this->termico) {
            $this->Cell(0, 6, $this->texto($titulo), 0, 1);
        } else {
            $this->SetFillColor(236, 244, 239);
            $this->Cell(0, 7, $this->texto($titulo), 0, 1, "L", true);
            $this->Ln(2);
        }

        $this->SetTextColor(35, 45, 40);
    }

    private function campo(string $etiqueta, $valor): void {
        $valor = trim((string)$valor);

        if ($valor === "") return;

        $this->espacio(11);

        $this->SetFont("Arial", "B", $this->termico ? 8 : 9);
        $this->SetTextColor(...$this->verde);
        $this->Cell(0, 5, $this->texto($etiqueta), 0, 1);

        $this->SetFont("Arial", "", $this->termico ? 8 : 10);
        $this->SetTextColor(35, 45, 40);
        $this->MultiCell(0, 4.5, $this->texto($valor));

        $this->Ln(1.5);
    }

    // INFORMACIÓN COMERCIAL EN DOS COLUMNAS

    private function ficha(array $izquierda, array $derecha): void {
        $ancho = ($this->anchoUtil - 4) / 2;

        $this->SetFont("Arial", "", 9.5);

        $izq = $this->lineas($izquierda[1], $ancho - 4);
        $der = $this->lineas($derecha[1], $ancho - 4);

        $alto = 9 + max(count($izq), count($der)) * 4.5;

        $this->espacio($alto + 3);

        $y = $this->GetY();
        $x = $this->margenDocumento;
        $xDerecha = $x + $ancho + 4;

        foreach ([
            [$x, $izquierda[0], $izq],
            [$xDerecha, $derecha[0], $der]
        ] as $bloque) {
            $this->SetFillColor(245, 248, 246);
            $this->Rect($bloque[0], $y, $ancho, $alto, "F");

            $this->SetXY($bloque[0] + 2, $y + 1);
            $this->SetFont("Arial", "B", 8);
            $this->SetTextColor(85, 105, 94);

            $this->Cell(
                $ancho - 4, 5,
                $this->texto($bloque[1])
            );

            $this->SetFont("Arial", "", 9.5);
            $this->SetTextColor(35, 45, 40);

            foreach ($bloque[2] as $i => $linea) {
                $this->SetXY($bloque[0] + 2, $y + 7 + $i * 4.5);
                $this->Cell($ancho - 4, 4.5, $linea);
            }
        }

        $this->SetY($y + $alto + 3);
    }

    private function datosComerciales(): void {
        $q = $this->cotizacion;
        $e = $this->empresa;

        $direccion = implode(", ", array_filter([
            $e["direccion"] ?? "",
            $e["colonia"] ?? "",
            $e["municipio"] ?? "",
            $e["estado"] ?? "",
            $e["codigo_postal"] ?? ""
        ]));

        $contacto = array_filter([
            $e["razon_social"] !== $e["nombre"] ? $e["razon_social"] : "",
            !empty($e["rfc"]) ? "RFC: " . $e["rfc"] : "",
            $direccion,
            !empty($e["telefono"]) ? "Tel. " . $e["telefono"] : "",
            $e["correo"] ?? ""
        ]);

        $this->SetFont("Arial", "", $this->termico ? 8 : 9);
        $this->SetTextColor(85, 95, 90);

        $this->MultiCell(
            0, 4.5,
            $this->texto(implode($this->termico ? "\n" : " | ", $contacto)),
            0, $this->termico ? "C" : "L"
        );

        $this->Ln(4);

        $cliente = trim((string)($q["cliente"] ?? "")) ?: "Por definir";
        $razonSocial = trim((string)($q["razon_social"] ?? ""));

        if ($razonSocial !== "" && $razonSocial !== $cliente) {
            $cliente .= "\n" . $razonSocial;
        }

        $fecha = $this->fecha($q["fecha_emision"] ?: $q["fecha_alta"]);

        $datos = [
            ["CLIENTE", $cliente],
            ["ESTADO", $q["estado_visual"] ?? $q["estado"]],
            ["FECHA DE COTIZACIÓN", $fecha],
            ["VÁLIDA HASTA", $this->fecha($q["fecha_vencimiento"])],
            ["VENDEDOR", $q["vendedor"] ?: "Sin asignar"],
            ["CONDICIÓN DE PAGO", $q["condicion_pago"] ?: "Por definir"]
        ];

        if ($this->termico) {
            foreach ($datos as $dato) {
                $this->campo($dato[0], $dato[1]);
            }
        } else {
            for ($i = 0; $i < count($datos); $i += 2) {
                $this->ficha($datos[$i], $datos[$i + 1]);
            }
        }

        $this->campo("Proyecto", $q["titulo"] ?? "");
        $this->campo("Referencia", $q["referencia"] ?? "");
        $this->campo("RFC del cliente", $q["rfc"] ?? "");
        $this->campo("Forma de pago propuesta", $q["forma_pago"] ?? "");

        if (($q["condicion_pago"] ?? "") === "CREDITO") {
            $this->campo("Días de crédito", $q["dias_credito"] ?? 0);
        }

        if (!empty($q["fecha_entrega_estimada"])) {
            $this->campo(
                "Entrega estimada",
                $this->fecha($q["fecha_entrega_estimada"])
            );
        }

        $this->campo("Domicilio de entrega", $q["domicilio_entrega"] ?? "");

        $this->Ln(3);
    }

    // TABLA DE CONCEPTOS PARA TAMAÑO CARTA

    private function anchosTabla(): array {
        return [
            18,
            $this->anchoUtil - 110,
            18,
            16,
            27,
            31
        ];
    }

    private function encabezadoTabla(): void {
        $this->SetX($this->margenDocumento);
        $this->SetFillColor(...$this->verde);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont("Arial", "B", 8.5);

        $titulos = [
            "Código", "Descripción del producto",
            "Cant.", "Unidad", "P. unitario", "Importe"
        ];

        $anchos = $this->anchosTabla();

        foreach ($titulos as $i => $titulo) {
            $this->Cell(
                $anchos[$i], 8,
                $this->texto($titulo),
                0,
                $i === count($titulos) - 1 ? 1 : 0,
                $i < 2 ? "L" : "C",
                true
            );
        }

        $this->SetTextColor(35, 45, 40);
    }

    private function descripcionPartida(array $item): string {
        $texto = $item["producto"];

        if (!empty($item["descripcion_producto"])) {
            $texto .= "\n" . $item["descripcion_producto"];
        }

        if ((float)$item["monto_descuento_producto"] > 0) {
            $texto .= "\nDescuento antes de IVA: " .
                $this->dinero($item["monto_descuento_producto"]);
        }

        if (!empty($item["concepto_descuento"])) {
            $texto .= "\n" . $item["concepto_descuento"];
        }

        if ((int)$item["iva_incluido"] === 1) {
            $texto .= "\nPrecio unitario con IVA incluido";
        }

        return $texto;
    }

    private function importePartida(array $item): float {
        return (float)($item["detalle_comercial"]["total_partida"] ??
            ((float)$item["importe_producto"] + (float)$item["monto_iva_producto"]));
    }

    private function filaTabla(array $item, int $indice): void {
        $anchos = $this->anchosTabla();
        $alineaciones = ["L", "L", "C", "C", "R", "R"];

        $valores = [
            $item["codigo_producto"] ?: "-",
            $this->descripcionPartida($item),
            $this->cantidad($item["cantidad"]),
            $item["unidad"],
            $this->dinero($item["precio"]),
            $this->dinero($this->importePartida($item))
        ];

        $this->SetFont("Arial", "", 8.5);

        $celdas = [];
        $numeroLineas = 1;

        foreach ($valores as $i => $valor) {
            $celdas[$i] = $this->lineas($valor, $anchos[$i]);

            $numeroLineas = max(
                $numeroLineas,
                count($celdas[$i])
            );
        }

        $offset = 0;
        $altoLinea = 4.5;

        while ($offset < $numeroLineas) {
            $limite = $this->GetPageHeight() - $this->margenInferior;

            if ($this->GetY() + 9 > $limite) {
                $this->AddPage();
                $this->encabezadoTabla();
            }

            $this->SetFont("Arial", "", 8.5);
            $this->SetTextColor(35, 45, 40);

            $disponibles = (int)floor(
                ($limite - $this->GetY() - 3) / $altoLinea
            );

            $fragmento = min(
                max(1, $disponibles),
                $numeroLineas - $offset
            );

            $alto = $fragmento * $altoLinea + 3;
            $y = $this->GetY();
            $x = $this->margenDocumento;

            if ($indice % 2 === 0) {
                $this->SetFillColor(246, 249, 247);
            } else {
                $this->SetFillColor(255, 255, 255);
            }

            $this->Rect($x, $y, $this->anchoUtil, $alto, "F");

            foreach ($celdas as $i => $lineas) {
                for ($j = 0; $j < $fragmento; $j++) {
                    $this->SetXY($x, $y + 1.5 + $j * $altoLinea);

                    $this->Cell(
                        $anchos[$i],
                        $altoLinea,
                        $lineas[$offset + $j] ?? "",
                        0, 0, $alineaciones[$i]
                    );
                }

                $x += $anchos[$i];
            }

            $this->SetDrawColor(220, 228, 223);

            $this->Line(
                $this->margenDocumento,
                $y + $alto,
                $this->margenDocumento + $this->anchoUtil,
                $y + $alto
            );

            $this->SetY($y + $alto);

            $offset += $fragmento;

            if ($offset < $numeroLineas) {
                $this->AddPage();
                $this->encabezadoTabla();
            }
        }
    }

    // ARTÍCULOS PARA IMPRESIONES TÉRMICAS

    private function partidaTicket(array $item): void {
        $this->espacio(20);

        $this->SetFont("Arial", "B", 9);

        $this->MultiCell(
            0, 4.5,
            $this->texto($this->descripcionPartida($item))
        );

        $this->SetFont("Arial", "", 8);

        if (!empty($item["codigo_producto"])) {
            $this->MultiCell(
                0, 4,
                $this->texto("Código: " . $item["codigo_producto"])
            );
        }

        $this->MultiCell(
            0, 4,
            $this->texto(
                $this->cantidad($item["cantidad"]) . " " .
                $item["unidad"] . " x " .
                $this->dinero($item["precio"])
            )
        );

        $this->SetFont("Arial", "B", 10);

        $this->Cell(
            0, 5,
            $this->texto($this->dinero($this->importePartida($item))),
            0, 1, "R"
        );

        $this->SetDrawColor(180, 180, 180);

        $this->Line(
            $this->margenDocumento,
            $this->GetY(),
            $this->margenDocumento + $this->anchoUtil,
            $this->GetY()
        );

        $this->Ln(2);
    }

    // RESUMEN ECONÓMICO

    private function totales(): void {
        $q = $this->cotizacion;

        $this->Ln(4);
        $this->espacio(49);

        $ancho = $this->termico ? $this->anchoUtil : 78;
        $x = $this->GetPageWidth() - $this->margenDocumento - $ancho;

        $totales = [
            "Subtotal" => $q["subtotal"],
            "Descuentos" => -(float)$q["total_descuento"],
            "IVA" => $q["iva"]
        ];

        if ((float)$q["total_comision"] > 0) {
            $totales["Recargos"] = $q["total_comision"];
        }

        $this->SetFont("Arial", "", $this->termico ? 9 : 10);
        $this->SetTextColor(55, 65, 60);

        foreach ($totales as $nombre => $importe) {
            $this->SetX($x);

            $this->Cell(
                $ancho * .45, 6,
                $this->texto($nombre)
            );

            $this->Cell(
                $ancho * .55, 6,
                $this->texto($this->dinero($importe)),
                0, 1, "R"
            );
        }

        $this->Ln(2);

        if ($this->termico) {
            $this->SetFillColor(235, 235, 235);
        } else {
            $this->SetFillColor(227, 242, 232);
        }

        $y = $this->GetY();
        $this->Rect($x, $y, $ancho, 17, "F");

        $this->SetXY($x + 2, $y + 1);
        $this->SetFont("Arial", "B", 9);
        $this->SetTextColor(...$this->verde);

        $this->Cell(
            $ancho - 4, 5,
            $this->texto("TOTAL COTIZADO · " . $q["moneda"]),
            0, 1, "R"
        );

        $this->SetX($x + 2);
        $this->SetFont("Arial", "B", $this->termico ? 14 : 18);

        $this->Cell(
            $ancho - 4, 10,
            $this->texto($this->dinero($q["total"])),
            0, 1, "R"
        );

        $this->SetY($y + 21);
        $this->SetTextColor(35, 45, 40);
    }

    // GENERACIÓN DEL CONTENIDO

    private function dibujarDocumento(): void {
        $this->AddPage();

        $this->datosComerciales();

        $this->seccion("CONCEPTOS COTIZADOS");

        if (!$this->termico) {
            $this->espacio(18);
            $this->encabezadoTabla();
        }

        foreach ($this->cotizacion["items"] as $i => $item) {
            if ($this->termico) {
                $this->partidaTicket($item);
            } else {
                $this->filaTabla($item, $i);
            }
        }

        $this->Ln(2);
        $this->SetFont("Arial", "", 7.5);
        $this->SetTextColor(85, 95, 90);

        $this->MultiCell(
            0, 4,
            $this->texto("Los importes incluyen el IVA de cada partida cuando corresponde.")
        );

        $this->totales();

        $this->campo(
            "TÉRMINOS Y CONDICIONES",
            $this->cotizacion["terminos_condiciones"] ?? ""
        );

        $this->campo(
            "OBSERVACIONES",
            $this->cotizacion["observaciones"] ?? ""
        );

        $this->espacio(15);

        $this->SetFont("Arial", "I", $this->termico ? 7.5 : 8.5);
        $this->SetTextColor(85, 95, 90);

        $this->MultiCell(
            0, 4.5,
            $this->texto(
                "Cotización comercial. Este documento no acredita " .
                "un pago, una venta ni autoriza la entrega de mercancía."
            )
        );
    }

    public static function generarDocumento(
        array $empresa,
        array $cotizacion,
        string $formato = "CARTA"
    ): string {
        $pdf = new self($empresa, $cotizacion, $formato);

        $pdf->dibujarDocumento();

        // AJUSTAR EL ALTO DE LOS TICKETS CORTOS

        if ($formato !== "CARTA" && $pdf->PageNo() === 1) {
            $alto = max(90, ceil($pdf->GetY() + 20));

            if ($alto < 280) {
                $pdf = new self($empresa, $cotizacion, $formato, $alto);
                $pdf->dibujarDocumento();
            }
        }

        return $pdf->Output("S");
    }
}