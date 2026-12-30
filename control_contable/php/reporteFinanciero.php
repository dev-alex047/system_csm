<?php

require_once __DIR__ . "/libs/fpdf/fpdf.php";

class reporteFinanciero extends FPDF {

    private array $datos = [];

    public static function generar(array $datos): string {

        $pdf = new self("P", "mm", "Letter");

        $pdf->datos = $datos;

        $pdf->SetMargins(15, 12, 15);
        $pdf->SetAutoPageBreak(false);
        $pdf->AliasNbPages();

        $pdf->SetTitle("Reporte financiero SM Corp");
        $pdf->SetAuthor("SM Corp");

        $pdf->AddPage();
        $pdf->contenido();

        return $pdf->Output("S");
    }

    private function texto($valor): string {

        $texto = (string)($valor ?? "");

        $convertido = iconv(
            "UTF-8",
            "Windows-1252//TRANSLIT//IGNORE",
            $texto
        );

        return $convertido === false
            ? ""
            : $convertido;
    }

    private function dinero($valor): string {

        return $valor === null
            ? "No aplica"
            : "$" . number_format($valor / 100, 2, ".", ",");
    }

    private function fecha(string $fecha): string {

        $time = strtotime($fecha);

        return $time
            ? date("d/m/Y", $time)
            : $fecha;
    }

    private function recortar(string $texto, float $ancho): string {

        if ($this->GetStringWidth($texto) <= $ancho) {
            return $texto;
        }

        while (
            strlen($texto) > 0 &&
            $this->GetStringWidth($texto . "...") > $ancho
        ) {
            $texto = substr($texto, 0, -1);
        }

        return $texto . "...";
    }

    public function Header() {

        $empresa = $this->datos["empresa"];

        $logo = __DIR__ . "/../recursos/logo.png";

        $ruta = (string)($empresa["img_empresa"] ?? "");

        if (
            preg_match(
                '/^uploads\/empresas\/[a-f0-9]{32}\.jpg$/D',
                $ruta
            ) &&
            is_file(__DIR__ . "/../" . $ruta)
        ) {
            $logo = __DIR__ . "/../" . $ruta;
        }

        $info = is_file($logo)
            ? @getimagesize($logo)
            : false;

        if ($info && $info[0] > 0 && $info[1] > 0) {

            $escala = min(
                20 / $info[0],
                20 / $info[1]
            );

            $this->Image(
                $logo,
                15,
                11,
                $info[0] * $escala,
                $info[1] * $escala
            );
        }

        $this->SetTextColor(10, 105, 73);
        $this->SetFont("Arial", "B", 14);

        $this->SetXY(40, 13);

        $this->Cell(
            0,
            7,
            $this->recortar(
                $this->texto(
                    $empresa["razon_social"]
                    ?: $empresa["nombre"]
                ),
                158
            )
        );

        $this->SetXY(40, 21);
        $this->SetFont("Arial", "", 9);
        $this->SetTextColor(85, 98, 91);

        $this->Cell(
            0,
            5,
            $this->recortar(
                $this->texto(
                    "Sucursal: " . $this->datos["sucursal"]
                ),
                158
            )
        );

        $this->SetDrawColor(10, 105, 73);
        $this->SetLineWidth(0.7);

        $this->Line(15, 35, 200, 35);

        $this->SetLineWidth(0.2);
        $this->SetY(41);
    }

    public function Footer() {

        $this->SetY(-14);
        $this->SetFont("Arial", "", 8);
        $this->SetTextColor(100, 110, 105);

        $this->Cell(
            0,
            5,
            $this->texto(
                "SM Corp | Control Contable | Página "
                . $this->PageNo() . " de {nb}"
            ),
            0,
            0,
            "C"
        );
    }

    private function espacio(float $alto): void {

        if ($this->GetY() + $alto > 259) {
            $this->AddPage();
        }
    }

    private function seccion(string $titulo): void {

        $this->espacio(21);

        $this->Ln(5);

        $this->SetFont("Arial", "B", 11);
        $this->SetTextColor(10, 105, 73);

        $this->Cell(
            0,
            7,
            $this->texto($titulo),
            0,
            1
        );
    }

    private function parrafo(string $texto): void {

        $this->SetFont("Arial", "", 9);
        $this->SetTextColor(65, 75, 69);

        $lineas = $this->envolver(
            $this->texto($texto),
            183
        );

        foreach ($lineas as $linea) {

            $this->espacio(5);
            $this->SetX(15);
            $this->Cell(185, 5, $linea, 0, 1);
        }
    }

    private function envolver(
        string $texto,
        float $ancho
    ): array {

        $palabras = preg_split('/\s+/', trim($texto));

        $lineas = [];
        $linea = "";

        foreach ($palabras as $palabra) {

            $prueba = $linea === ""
                ? $palabra
                : $linea . " " . $palabra;

            if (
                $this->GetStringWidth($prueba) <= $ancho
            ) {

                $linea = $prueba;
                continue;
            }

            if ($linea !== "") {

                $lineas[] = $linea;
                $linea = "";
            }

            // DIVIDIR PALABRAS MUY LARGAS

            foreach (str_split($palabra) as $caracter) {

                if (
                    $this->GetStringWidth(
                        $linea . $caracter
                    ) > $ancho &&
                    $linea !== ""
                ) {

                    $lineas[] = $linea;
                    $linea = "";
                }

                $linea .= $caracter;
            }
        }

        $lineas[] = $linea;

        return $lineas;
    }

    private function cabeceraTabla(
        array $titulos,
        array $anchos
    ): void {

        $this->SetX(15);

        $this->SetFillColor(16, 105, 75);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont("Arial", "B", 8);

        foreach ($titulos as $i => $titulo) {

            $this->Cell(
                $anchos[$i],
                7,
                $this->recortar(
                    $this->texto($titulo),
                    $anchos[$i] - 3
                ),
                0,
                0,
                "L",
                true
            );
        }

        $this->Ln(7);
    }

    private function tabla(
        array $titulos,
        array $anchos,
        array $filas,
        array $derecha = []
    ): void {

        $this->espacio(16);
        $this->cabeceraTabla($titulos, $anchos);

        $this->SetFont("Arial", "", 8);

        if (!$filas) {

            $this->SetTextColor(100, 110, 105);
            $this->Cell(
                array_sum($anchos),
                8,
                $this->texto("Sin registros en el periodo."),
                0,
                1
            );

            return;
        }

        foreach ($filas as $indice => $fila) {

            $this->SetFont("Arial", "", 8);

            $celdas = [];
            $maxLineas = 1;

            foreach ($fila as $i => $valor) {

                $celdas[$i] = $this->envolver(
                    $this->texto($valor),
                    $anchos[$i] - 4
                );

                $maxLineas = max(
                    $maxLineas,
                    count($celdas[$i])
                );
            }

            $alto = max(7, $maxLineas * 4 + 3);

            if ($alto > 200) {
                throw new RuntimeException(
                    "Un movimiento excede el tamaño permitido."
                );
            }

            if ($this->GetY() + $alto > 259) {

                $this->AddPage();

                $this->cabeceraTabla($titulos, $anchos);
            }

            $this->SetFont("Arial", "", 8);
            $this->SetTextColor(35, 50, 42);

            $x = 15;
            $y = $this->GetY();

            if ($indice % 2 === 0) {

                $this->SetFillColor(242, 247, 244);

                $this->Rect(
                    $x,
                    $y,
                    array_sum($anchos),
                    $alto,
                    "F"
                );
            }

            foreach ($celdas as $i => $lineas) {

                foreach ($lineas as $j => $linea) {

                    $this->SetXY(
                        $x + 1,
                        $y + 1 + $j * 4
                    );

                    $this->Cell(
                        $anchos[$i] - 2,
                        4,
                        $linea,
                        0,
                        0,
                        in_array($i, $derecha, true)
                            ? "R"
                            : "L"
                    );
                }

                $x += $anchos[$i];
            }

            $this->SetDrawColor(220, 229, 224);
            $this->Line(
                15,
                $y + $alto,
                15 + array_sum($anchos),
                $y + $alto
            );

            $this->SetXY(15, $y + $alto);
        }
    }

    private function filasConcentrado(array $datos): array {

        $filas = [];

        foreach ($datos as $r) {

            $filas[] = [
                $r["nombre"],
                $r["cantidad"],
                $this->dinero($r["entradas"]),
                $this->dinero($r["salidas"])
            ];
        }

        return $filas;
    }

    private function graficaFlujo(array $r): void {

        $this->espacio(35);

        $maximo = max(
            1,
            $r["ingresos"],
            $r["egresos"]
        );

        foreach ([
            ["Ingresos", $r["ingresos"], [24, 132, 87]],
            ["Egresos", $r["egresos"], [184, 83, 69]]
        ] as $barra) {

            $this->SetFont("Arial", "", 9);
            $this->SetTextColor(35, 50, 42);

            $this->Cell(
                0,
                6,
                $this->texto(
                    $barra[0] . ": " . $this->dinero($barra[1])
                ),
                0,
                1
            );

            $y = $this->GetY();

            $this->SetFillColor(235, 239, 236);
            $this->Rect(15, $y, 185, 5, "F");

            $this->SetFillColor(...$barra[2]);

            $this->Rect(
                15,
                $y,
                185 * ($barra[1] / $maximo),
                5,
                "F"
            );

            $this->SetY($y + 8);
        }
    }

    private function graficaEquilibrio(array $e): void {

        $this->espacio(65);

        $maxX = max(
            100,
            $e["objetivo"],
            $e["ventas_netas"] ?? 0
        ) * 1.25;

        $margen = $e["margen"] / 100;

        $maxY = max(
            $maxX,
            $e["costos_fijos"] + (1 - $margen) * $maxX
        );

        $x = 20;
        $y = $this->GetY() + 3;
        $w = 170;
        $h = 40;

        $this->SetDrawColor(175, 190, 180);

        $this->Line($x, $y, $x, $y + $h);
        $this->Line($x, $y + $h, $x + $w, $y + $h);

        $this->SetDrawColor(24, 132, 87);

        $this->Line(
            $x,
            $y + $h,
            $x + $w,
            $y + $h - $h * $maxX / $maxY
        );

        $this->SetDrawColor(184, 83, 69);

        $this->Line(
            $x,
            $y + $h - $h * $e["costos_fijos"] / $maxY,
            $x + $w,
            $y + $h - $h * (
                $e["costos_fijos"] + (1 - $margen) * $maxX
            ) / $maxY
        );

        $puntoX = $x + $w * $e["objetivo"] / $maxX;
        $puntoY = $y + $h - $h * $e["objetivo"] / $maxY;

        $this->SetFillColor(10, 105, 73);

        $this->Rect(
            $puntoX - 1,
            $puntoY - 1,
            2,
            2,
            "F"
        );

        $this->SetY($y + $h + 3);

        $this->parrafo(
            "Verde: ventas netas. Rojo: costos totales estimados."
        );

        $this->parrafo(
            "Intersección: " . $this->dinero($e["objetivo"])
        );
    }

    private function contenido(): void {

        $d = $this->datos;
        $r = $d["resumen"];

        $this->SetFont("Arial", "B", 17);
        $this->SetTextColor(25, 45, 34);

        $this->Cell(
            0,
            10,
            $this->texto("Reporte financiero"),
            0,
            1
        );

        $direccion = implode(", ", array_filter([
            $d["empresa"]["direccion"],
            $d["empresa"]["colonia"],
            $d["empresa"]["municipio"],
            $d["empresa"]["estado"],
            $d["empresa"]["codigo_postal"]
        ]));

        $this->parrafo(
            $direccion !== ""
                ? $direccion
                : "Domicilio de sucursal no configurado."
        );

        $this->parrafo(
            "RFC: " . ($d["empresa"]["rfc"] ?: "No registrado")
        );

        $this->parrafo(
            "Periodo: "
            . $this->fecha($d["periodo"]["inicio"])
            . " al "
            . $this->fecha($d["periodo"]["fin"])
        );

        $this->parrafo("Caja: " . $d["filtros"]["caja"]);
        $this->parrafo("Usuario: " . $d["filtros"]["usuario"]);
        $this->parrafo("Generado por: " . $d["operador"]);

        $this->parrafo(
            "Emisión: " . $d["generado"] . " | Moneda: MXN"
        );

        $this->seccion("Resumen de movimientos");

        $this->tabla(
            ["Concepto", "Importe"],
            [135, 50],
            [
                [
                    "Saldo inicial de efectivo",
                    $this->dinero($r["saldo_inicial"])
                ],
                [
                    "Ingresos en efectivo",
                    $this->dinero($r["caja_ingresos"])
                ],
                [
                    "Ingresos bancarios",
                    $this->dinero($r["banco_ingresos"])
                ],
                [
                    "Egresos en efectivo",
                    $this->dinero($r["caja_egresos"])
                ],
                [
                    "Egresos bancarios",
                    $this->dinero($r["banco_egresos"])
                ],
                [
                    "Flujo neto del periodo",
                    $this->dinero($r["flujo_neto"])
                ],
                [
                    "Ajustes de apertura: entradas",
                    $this->dinero($r["ajustes_entrada"])
                ],
                [
                    "Ajustes de apertura: salidas",
                    $this->dinero($r["ajustes_salida"])
                ],
                [
                    "Saldo de efectivo al corte",
                    $this->dinero($r["saldo_final"])
                ]
            ],
            [1]
        );

        $this->parrafo(
            "Saldos de efectivo reconstruidos. No incluyen saldos " .
            "bancarios ni representan utilidad contable."
        );

        if ($r["conciliado"] === false) {
            $this->parrafo(
                "Advertencia: los movimientos no concilian con el saldo."
            );
        }

        if ($d["ventas"] !== null) {

            $this->parrafo(
                "Ventas registradas: "
                . $this->dinero($d["ventas"]["importe"])
                . " | Operaciones: "
                . $d["ventas"]["cantidad"]
            );

            $this->parrafo(
                "Las ventas se atribuyen por fecha de registro, " .
                "usuario que registró la venta y caja original, " .
                "cuando corresponda."
            );
        }

        $this->seccion("Comparativo de ingresos y egresos");
        $this->graficaFlujo($r);

        $this->seccion("Concentrado por concepto");

        $this->tabla(
            ["Concepto", "Movs.", "Entradas", "Salidas"],
            [88, 19, 39, 39],
            $this->filasConcentrado($d["concentrado"]),
            [1, 2, 3]
        );

        $this->seccion("Concentrado por caja y medio");

        $this->tabla(
            ["Cuenta", "Movs.", "Entradas", "Salidas"],
            [88, 19, 39, 39],
            $this->filasConcentrado($d["por_cuenta"]),
            [1, 2, 3]
        );

        $this->seccion("Concentrado por usuario");

        $this->tabla(
            ["Usuario", "Movs.", "Entradas", "Salidas"],
            [88, 19, 39, 39],
            $this->filasConcentrado($d["por_usuario"]),
            [1, 2, 3]
        );

        $this->seccion("Evolución del flujo de dinero");

        $filas = [];

        foreach ($d["tendencia"] as $t) {

            $filas[] = [
                $t["periodo"],
                $this->dinero($t["entradas"]),
                $this->dinero($t["salidas"]),
                $this->dinero(
                    $t["entradas"] - $t["salidas"]
                )
            ];
        }

        $this->tabla(
            ["Periodo", "Ingresos", "Egresos", "Flujo neto"],
            [50, 45, 45, 45],
            $filas,
            [1, 2, 3]
        );

        if ($d["ventas"] !== null) {

            $this->seccion("Productos más vendidos por importe");

            $filas = [];

            foreach ($d["productos"] as $p) {

                $filas[] = [
                    $p["nombre"],
                    $p["cantidad"],
                    $p["unidad"],
                    $this->dinero($p["importe"])
                ];
            }

            $this->tabla(
                ["Producto", "Cantidad", "Unidad", "Importe"],
                [90, 25, 25, 45],
                $filas,
                [1, 3]
            );

            $this->parrafo(
                "Excluye artículos de flete y ventas canceladas."
            );
        }

        $this->seccion("Equilibrio de flujo");

        $a = $d["analitica"];

        $cobertura = $a["cobertura"] === null
            ? "No aplica"
            : number_format(
                $a["cobertura"], 1, ".", ","
            ) . "%";

        $estados = [
            "CUBIERTO" => "Egresos cubiertos",
            "DEFICIT" => "Egresos superiores a ingresos",
            "SIN_EGRESOS" => "Sin egresos registrados",
            "SIN_MOVIMIENTOS" => "Sin movimientos"
        ];

        $this->tabla(
            ["Indicador", "Resultado"],
            [135, 50],
            [
                [
                    "Ingresos recibidos",
                    $this->dinero($a["ingresos"])
                ],
                [
                    "Egresos pagados",
                    $this->dinero($a["egresos"])
                ],
                [
                    "Flujo neto",
                    $this->dinero($a["neto"])
                ],
                [
                    "Cobertura de egresos",
                    $cobertura
                ],
                [
                    "Excedente de flujo",
                    $this->dinero($a["excedente"])
                ],
                [
                    "Faltante para cubrir egresos",
                    $this->dinero($a["faltante"])
                ]
            ],
            [1]
        );

        $this->parrafo(
            $estados[$a["estado"]] ?? "Sin información"
        );

        $this->parrafo(
            "Análisis automático de los cobros y pagos registrados. " .
            "No representa la utilidad contable."
        );

        $this->AddPage();
        $this->seccion("Detalle de movimientos");

        $filas = [];

        foreach ($d["movimientos"] as $m) {

            $filas[] = [
                $m["fecha"],
                $m["cuenta"],
                $m["usuario"],
                $m["grupo"] . " | " . $m["folio"]
                    . " | " . $m["concepto"],
                $m["entrada"]
                    ? $this->dinero($m["entrada"])
                    : "-",
                $m["salida"]
                    ? $this->dinero($m["salida"])
                    : "-"
            ];
        }

        $this->tabla(
            [
                "Fecha",
                "Cuenta",
                "Usuario",
                "Concepto / Referencia",
                "Entrada",
                "Salida"
            ],
            [27, 24, 30, 50, 27, 27],
            $filas,
            [4, 5]
        );

        $this->parrafo(
            "Efectivo por fecha del registro en caja; banco por fecha " .
            "del movimiento contable. Los concentrados y el detalle " .
            "incluyen ajustes de apertura, identificados por separado."
        );

        $this->parrafo(
            "Documento de control interno. No sustituye un estado " .
            "de resultados contable ni un estado bancario."
        );
    }
}