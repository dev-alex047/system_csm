<?php

require_once __DIR__ . "/libs/fpdf/fpdf.php";
require_once __DIR__ . "/qr.php";

class notaVenta extends FPDF
{
    private $anchoNota = 105;
    private $altoNota = 140;
    //private $monocromo = false;
    private $colorNota = 'COLOR';
    private $altoMaximoNota = 280;
    private array $imagenesNota = [];

    public function __construct()
    {
       parent::__construct("P", "mm", array($this->anchoNota, $this->altoNota));
       $this->SetAutoPageBreak(false);
       $this->SetMargins(4, 4, 4);
       $this->SetDisplayMode("fullpage");
    }

    private function moneda($valor)
    {
        return "$" . number_format((float)$valor, 2, ".", ",");
    }

    private function fechaMx($fecha)
    {
        if (!$fecha) return "";
        $time = strtotime($fecha);
        if (!$time) return $fecha;
        return date("d/m/Y H:i", $time);
    }

    private function limpiarNombreArchivo($texto)
    {
        $texto = preg_replace('/[^A-Za-z0-9_\-]/', '_', $texto);
        return trim($texto, '_');
    }

private function lineasObservacionesNota($venta) {

    $texto = trim((string)($venta['notes'] ?? ''));

    if ($texto === '') {
        return [];
    }

    $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;

    $this->SetFont('Arial', '', 6.3);

    return $this->lineasArticuloNota($texto, 58);
}

public function generarArchivo(
    $venta,
    $firmaRuta = '',
    bool $enMemoria = false
) {

    $this->SetAutoPageBreak(false);
    $this->SetMargins(4, 4, 4);

    $items = isset($venta['items']) && is_array($venta['items'])
        ? $venta['items']
        : [];

    $columnas = [
        [4, 10],
        [14, 11],
        [25, 35],
        [60, 19],
        [79, 22]
    ];

    // CALCULAR ESPACIO ADICIONAL DE OBSERVACIONES

    $lineasObservaciones = $this->lineasObservacionesNota($venta);

    $extraObservaciones = max(
        0,
        count($lineasObservaciones) - 3
    ) * 2.8;

    // RESERVAR ESPACIO PARA EL PIE DE LA NOTA

    $limiteMaximoTabla = $this->altoMaximoNota
        - 49
        - $extraObservaciones;

    if ($limiteMaximoTabla < 91) {
        throw new RuntimeException(
            'Las observaciones exceden el espacio disponible.'
        );
    }

    // PREPARAR LOS RENGLONES ANTES DE CREAR LAS HOJAS

    $filas = [];

    foreach ($items as $item) {

        $this->SetFont('Arial', '', 6.5);

        $descripcion = trim(
            (string)($item['manual_name'] ?? '')
        );

        if (!empty($item['manual_code'])) {
            $descripcion .= ' [' . $item['manual_code'] . ']';
        }

        $lineas = $this->lineasArticuloNota(
            $descripcion,
            31.5
        );

        foreach (array_chunk($lineas, 11) as $indice => $bloque) {

            $filas[] = [
                'item' => $item,
                'lineas' => $bloque,
                'primera' => $indice === 0,
                'alto' => max(
                    5.4,
                    count($bloque) * 3.1 + 1.3
                )
            ];
        }
    }

    // DISTRIBUIR LOS ARTÍCULOS SEGÚN SU ALTURA REAL

    $paginas = [[]];
    $indicePagina = 0;
    $y = 53;

    foreach ($filas as $fila) {

        if ($y + $fila['alto'] > $limiteMaximoTabla) {

            $indicePagina++;
            $paginas[$indicePagina] = [];
            $y = 53;
        }

        $paginas[$indicePagina][] = $fila;

        $y += $fila['alto'];
    }

    $totalPaginas = count($paginas);

    // GENERAR LAS HOJAS CON ALTURA VARIABLE

    foreach ($paginas as $indice => $filasPagina) {

        $esUltima = $indice === $totalPaginas - 1;

        $finTabla = 53 + array_sum(
            array_column($filasPagina, 'alto')
        );

        $limiteTabla = max(91, $finTabla);

        $desplazamientoPie = $limiteTabla - 91;

        $altoPagina = $esUltima
            ? $limiteTabla + 49 + $extraObservaciones
            : max($this->altoNota, $finTabla + 12);

        $this->AddPage(
            'P',
            [$this->anchoNota, $altoPagina]
        );

        $y = $this->encabezadoNotaFisica($venta);

        $this->marcaAguaNota(
            $desplazamientoPie,
            $esUltima
        );

        foreach ($filasPagina as $fila) {

            $item = $fila['item'];
            $alto = $fila['alto'];

            $this->SetDrawColor(126, 169, 140);

            foreach ($columnas as $celda) {

                $this->Rect(
                    $celda[0],
                    $y,
                    $celda[1],
                    $alto
                );
            }

            $this->SetTextColor(35, 45, 39);

            if ($fila['primera']) {

                $cantidad = rtrim(
                    rtrim(
                        number_format(
                            (float)($item['quantity'] ?? 0),
                            2,
                            '.',
                            ''
                        ),
                        '0'
                    ),
                    '.'
                );

                $this->escribirNota(
                    4, $y + 0.8, 10,
                    $cantidad, 6.7, '', 'C'
                );

                $this->escribirNota(
                    14, $y + 0.8, 11,
                    $item['unidad'] ?? '-',
                    6, '', 'C'
                );

                $this->escribirNota(
                    60, $y + 0.8, 19,
                    $this->moneda($item['price'] ?? 0),
                    6.7, '', 'R'
                );

                $this->escribirNota(
                    79, $y + 0.8, 22,
                    $this->moneda($item['total'] ?? 0),
                    6.7, 'B', 'R'
                );
            }

            foreach ($fila['lineas'] as $i => $linea) {

                $this->escribirNota(
                    26,
                    $y + 0.4 + $i * 3.1,
                    33,
                    $linea,
                    6.5
                );
            }

            $y += $alto;
        }

        if (!$esUltima) {

            $this->SetTextColor(35, 95, 65);

            $this->escribirNota(
                4,
                $y + 2,
                97,
                'Continúa en la página ' .
                ($indice + 2) . ' de ' . $totalPaginas,
                7,
                'B',
                'C'
            );

            continue;
        }

        // COMPLETAR RENGLONES VACÍOS SOLO SI HAY ESPACIO

        while ($y + 5.4 <= $limiteTabla) {

            $this->SetDrawColor(163, 195, 174);

            foreach ($columnas as $celda) {

                $this->Rect(
                    $celda[0],
                    $y,
                    $celda[1],
                    5.4
                );
            }

            $y += 5.4;
        }

        // TOTALES Y FIRMA ÚNICAMENTE EN LA ÚLTIMA PÁGINA

        $this->pieNotaFisica(
            $venta,
            $firmaRuta,
            $desplazamientoPie
        );
    }

    if ($enMemoria) {
        return $this->Output('S');
    }

    return $this->guardarArchivoNota($venta, $this);
}

private function guardarArchivoNota($venta, $pdf, $sufijo = '') {
    $carpeta = __DIR__ . '/../pdf_generados/notas_venta/';

    if (!is_dir($carpeta) && !mkdir($carpeta, 0750, true) && !is_dir($carpeta)) {
        throw new RuntimeException('No fue posible crear el directorio de notas.');
    }

    if (!is_writable($carpeta)) {
        throw new RuntimeException('La carpeta de notas no tiene permisos de escritura.');
    }

    $folio = $this->limpiarNombreArchivo(
        !empty($venta['note_folio'])
            ? $venta['note_folio']
            : 'venta_' . $venta['id']
    );

    $nombre = 'nota_' . $folio . $sufijo . '_' .
        date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.pdf';

    $pdf->Output('F', $carpeta . $nombre);

    return [
        'nombre' => $nombre,
        'ruta_fisica' => $carpeta . $nombre,
        'ruta_web' => 'pdf_generados/notas_venta/' . $nombre,
        'paginas' => $pdf->PageNo()
    ];
}

private function tonoGris($r, $g = null, $b = null) {
    if ($g === null || $b === null) {
        return (int)$r;
    }

    return (int)round(
        ($r * 0.299) + ($g * 0.587) + ($b * 0.114)
    );
}

private function tonoImpresion($r, $g = null, $b = null) {

    // ESCALA DE GRISES

    if ($this->colorNota === 'GRIS') {

        return [
            $this->tonoGris($r, $g, $b),
            null,
            null
        ];
    }

    // CONSERVAR EL COLOR CORPORATIVO ORIGINAL

    if (
        $this->colorNota === 'COLOR' ||
        $g === null ||
        $b === null
    ) {
        return [$r, $g, $b];
    }

    // CONSERVAR BLANCOS, NEGROS Y AVISOS ROJOS

    if ($g <= $r || $g <= $b) {

        return [$r, $g, $b];
    }

    // PALETA AZUL EXISTENTE

    if ($this->colorNota === 'AZUL') {

        $paleta = [
            '25,132,91' => [30, 64, 175],
            '27,135,96' => [30, 64, 175],
            '26,116,83' => [30, 64, 175],
            '24,101,72' => [30, 58, 138],
            '34,112,77' => [30, 64, 175],
            '72,150,116' => [85, 120, 185],
            '126,169,140' => [120, 150, 195],
            '163,195,174' => [173, 190, 220],
            '225,243,231' => [224, 234, 252],
            '235,247,239' => [235, 242, 255],
            '239,248,242' => [239, 244, 255],
            '240,248,242' => [240, 245, 255],
            '231,241,234' => [232, 239, 251]
        ];

        return $paleta["$r,$g,$b"] ?? [$r, $b, $g];
    }

    // PALETAS CORPORATIVAS ADICIONALES

    $temas = [
        'VINO' => [120, 47, 64],
        'BRONCE' => [128, 92, 50],
        'PIZARRA' => [51, 65, 85],
        'GRAFITO' => [48, 48, 48]
    ];

    if (!isset($temas[$this->colorNota])) {

        return [$r, $g, $b];
    }

    $base = $temas[$this->colorNota];

    // VARIACIONES DE COLOR PARA CADA ELEMENTO

    $tonos = [

        // ENCABEZADOS Y TOTALES
        '25,132,91' => 0.0,
        '27,135,96' => 0.0,
        '26,116,83' => 0.0,
        '34,112,77' => 0.0,

        // TEXTOS DESTACADOS
        '24,101,72' => -0.15,
        '29,80,55' => -0.15,
        '35,95,65' => -0.10,
        '37,95,67' => -0.10,
        '45,76,55' => -0.15,

        // BORDES Y RENGLONES
        '72,150,116' => 0.30,
        '126,169,140' => 0.45,
        '163,195,174' => 0.65,

        // FONDOS CLAROS
        '225,243,231' => 0.87,
        '235,247,239' => 0.92,
        '239,248,242' => 0.94,
        '240,248,242' => 0.94,

        // MARCA DE AGUA
        '231,241,234' => 0.91
    ];

    $clave = "$r,$g,$b";

    if (isset($tonos[$clave])) {

        $variacion = $tonos[$clave];
        $destino = $variacion < 0 ? 0 : 255;
        $peso = abs($variacion);

        return array_map(
            static function ($canal) use ($destino, $peso) {

                return (int)round(
                    $canal + ($destino - $canal) * $peso
                );
            },
            $base
        );
    }

    $gris = $this->tonoGris($r, $g, $b);

    return [$gris, $gris, $gris];
}

public function SetDrawColor($r, $g = null, $b = null) {

    return parent::SetDrawColor(
        ...$this->tonoImpresion($r, $g, $b)
    );
}

public function SetFillColor($r, $g = null, $b = null) {

    return parent::SetFillColor(
        ...$this->tonoImpresion($r, $g, $b)
    );
}

public function SetTextColor($r, $g = null, $b = null) {

    return parent::SetTextColor(
        ...$this->tonoImpresion($r, $g, $b)
    );
}

public function Image($file, $x = null, $y = null, $w = 0, $h = 0, $type = '', $link = '') {

    $gris = $this->colorNota === 'GRIS';

    $clave = $file . '|' . ($gris ? 'GRIS' : 'COLOR');

    // REUTILIZAR IMÁGENES YA PROCESADAS

    if (isset($this->imagenesNota[$clave])) {
        return parent::Image(
            $this->imagenesNota[$clave],
            $x, $y, $w, $h, 'PNG', $link
        );
    }

    $info = @getimagesize($file);
    $limite = 320;

    // NO PROCESAR NUEVAMENTE IMÁGENES PEQUEÑAS A COLOR

    if (
        !$gris &&
        (!$info || max($info[0], $info[1]) <= $limite)
    ) {
        return parent::Image(
            $file, $x, $y, $w, $h, $type, $link
        );
    }

    if (
        !function_exists('imagecreatefromstring') ||
        !function_exists('imagefilter')
    ) {
        if (!$gris) {
            return parent::Image(
                $file, $x, $y, $w, $h, $type, $link
            );
        }

        throw new RuntimeException(
            'La extensión GD es necesaria para procesar las imágenes.'
        );
    }

    $contenido = @file_get_contents($file);

    $original = $contenido !== false
        ? @imagecreatefromstring($contenido)
        : false;

    if (!$original) {
        throw new RuntimeException(
            'No fue posible procesar una imagen de la nota.'
        );
    }

    $imagen = null;
    $temporal = '';

    try {

        $ancho = imagesx($original);
        $alto = imagesy($original);

        $factor = min(1, $limite / max($ancho, $alto));

        $nuevoAncho = max(1, (int)round($ancho * $factor));
        $nuevoAlto = max(1, (int)round($alto * $factor));

        $imagen = imagecreatetruecolor($nuevoAncho, $nuevoAlto);

        if (!$imagen) {
            throw new RuntimeException(
                'No fue posible preparar la imagen de impresión.'
            );
        }

        // CONSERVAR LA TRANSPARENCIA

        imagealphablending($imagen, false);
        imagesavealpha($imagen, true);

        $transparente = imagecolorallocatealpha(
            $imagen, 255, 255, 255, 127
        );

        imagefill($imagen, 0, 0, $transparente);

        imagecopyresampled(
            $imagen, $original,
            0, 0, 0, 0,
            $nuevoAncho, $nuevoAlto,
            $ancho, $alto
        );

        if ($gris && !imagefilter($imagen, IMG_FILTER_GRAYSCALE)) {
            throw new RuntimeException(
                'No fue posible convertir la imagen a escala de grises.'
            );
        }

        $temporal = tempnam(sys_get_temp_dir(), 'nota_img_');

        if (!$temporal || !imagepng($imagen, $temporal, 6)) {
            throw new RuntimeException(
                'No fue posible preparar la imagen temporal.'
            );
        }

        $this->imagenesNota[$clave] = $temporal;

        $temporal = '';

        return parent::Image(
            $this->imagenesNota[$clave],
            $x, $y, $w, $h, 'PNG', $link
        );

    } finally {

        imagedestroy($original);

        if ($imagen) {
            imagedestroy($imagen);
        }

        if ($temporal && is_file($temporal)) {
            @unlink($temporal);
        }
    }
}

public function __destruct() {

    foreach ($this->imagenesNota as $ruta) {
        if (is_file($ruta)) {
            @unlink($ruta);
        }
    }

    $this->imagenesNota = [];
}

public function generarImpresion(
    $venta,
    int $copias = 1,
    string $colorCliente = 'COLOR',
    string $colorEmpresa = 'GRIS',
    bool $enMemoria = false
) {

    return $this->generarLoteImpresion(
        [$venta],
        $copias,
        $colorCliente,
        $colorEmpresa,
        $enMemoria
    );
}

public function generarLoteImpresion(
    array $ventas,
    int $copias = 1,
    string $colorCliente = 'COLOR',
    string $colorEmpresa = 'GRIS',
    bool $enMemoria = false
) {

    if (!$ventas || !in_array($copias, [1, 2], true)) {
        throw new InvalidArgumentException(
            'Configuración de impresión no válida.'
        );
    }

    // UNA SOLA NOTA EN FORMATO COMPACTO

    if (count($ventas) === 1 && $copias === 1) {

        $this->colorNota = $colorCliente;

        return $this->generarArchivo(
            $ventas[0],
            '',
            $enMemoria
        );
    }

    // UTILIZAR HOJA CARTA PARA VARIAS NOTAS O COPIAS

    $biblioteca = __DIR__ . '/libs/fpdi/src/autoload.php';

    if (!is_file($biblioteca)) {
        throw new RuntimeException(
            'No se encontró la biblioteca FPDI.'
        );
    }

    require_once $biblioteca;

    $pdf = new \setasign\Fpdi\Fpdi('P', 'mm', 'Letter');

    $pdf->SetAutoPageBreak(false);
    $pdf->SetDisplayMode('fullpage');

    $filas = [];
    $notasIndividuales = [];

    foreach ($ventas as $venta) {

        $documentos = [];

        $colores = $copias === 2
            ? array_unique([$colorCliente, $colorEmpresa])
            : [$colorCliente];

        foreach ($colores as $color) {

            $origen = new self();
            $origen->colorNota = $color;

            $contenido = $origen->generarArchivo(
                $venta,
                '',
                true
            );

            $lector = \setasign\Fpdi\PdfParser\StreamReader
                ::createByString($contenido);

            $cantidadPaginas = $pdf->setSourceFile($lector);

            $documentos[$color] = [];

            for ($i = 1; $i <= $cantidadPaginas; $i++) {

                $plantilla = $pdf->importPage($i);

                $documentos[$color][] = [
                    'plantilla' => $plantilla,
                    'medidas' => $pdf->getTemplateSize(
                        $plantilla
                    )
                ];
            }
        }

        $totalPaginas = count($documentos[$colorCliente]);

        if (
            $copias === 2 &&
            $totalPaginas !== count($documentos[$colorEmpresa])
        ) {
            throw new RuntimeException(
                'Las copias de la nota no coinciden.'
            );
        }

        for ($i = 0; $i < $totalPaginas; $i++) {

            $numeracion = $totalPaginas > 1
                ? ' ' . ($i + 1) . '/' . $totalPaginas
                : '';

            $cliente = $documentos[$colorCliente][$i];

            $cliente['etiqueta'] = 'ORIGINAL CLIENTE' . $numeracion;

            if ($copias === 2) {

                $empresa = $documentos[$colorEmpresa][$i];

                $empresa['etiqueta'] = 'COPIA EMPRESA' . $numeracion;

                $filas[] = [$empresa, $cliente];

            } else {

                $notasIndividuales[] = $cliente;
            }
        }
    }

    if ($copias === 1) {
        $filas = array_chunk($notasIndividuales, 2);
    }

    // DISTRIBUCIÓN AUTOMÁTICA EN LA HOJA

    $margen = 5;
    $separacion = 3;
    $escala = 0.95;

    $pdf->AddPage();

    $anchoHoja = $pdf->GetPageWidth();
    $altoHoja = $pdf->GetPageHeight();

    $anchoColumna = ($anchoHoja - 2 * $margen) / 2;

    $y = $margen;

    foreach ($filas as $fila) {

        $altoFila = 0;

        foreach ($fila as $nota) {

            $altoFila = max(
                $altoFila,
                $nota['medidas']['height'] * $escala
            );
        }

        if ($altoFila > $altoHoja - 2 * $margen) {
            throw new RuntimeException(
                'La nota excede el área de impresión.'
            );
        }

        // NUEVA HOJA SOLO CUANDO REALMENTE NO CABE

        if ($y + $altoFila > $altoHoja - $margen) {

            $pdf->AddPage();
            $y = $margen;

        } elseif ($y > $margen) {

            // GUÍA HORIZONTAL ENTRE FILAS DE NOTAS

            $pdf->SetDrawColor(170);
            $pdf->SetLineWidth(0.15);

            $lineaY = $y - ($separacion / 2);

            for (
                $p = $margen;
                $p + 2 <= $anchoHoja - $margen;
                $p += 4
            ) {
                $pdf->Line($p, $lineaY, $p + 2, $lineaY);
            }
        }

        foreach ($fila as $i => $nota) {

            $ancho = $nota['medidas']['width'] * $escala;
            $alto = $nota['medidas']['height'] * $escala;

            $x = $margen
                + ($i * $anchoColumna)
                + (($anchoColumna - $ancho) / 2);

            $pdf->useTemplate(
                $nota['plantilla'],
                $x,
                $y,
                $ancho,
                $alto
            );

            $pdf->SetFont('Arial', 'B', 5.5);
            $pdf->SetTextColor(65);

            $pdf->SetXY(
                $x + (76 * $escala),
                $y + (13.8 * $escala)
            );

            $pdf->Cell(
                25 * $escala,
                3,
                $nota['etiqueta'],
                0,
                0,
                'C'
            );
        }

        // GUÍA VERTICAL PARA RECORTAR LAS COPIAS

        if (count($fila) === 2) {

            $pdf->SetDrawColor(170);
            $pdf->SetLineWidth(0.15);

            $centro = $anchoHoja / 2;

            for (
                $p = $y;
                $p + 2 <= $y + $altoFila;
                $p += 4
            ) {
                $pdf->Line(
                    $centro,
                    $p,
                    $centro,
                    $p + 2
                );
            }
        }

        $y += $altoFila + $separacion;
    }

    if ($enMemoria) {
        return $pdf->Output('S');
    }

    return $this->guardarArchivoNota(
        $ventas[0],
        $pdf,
        '_impresion'
    );
}

private function textoNota($texto) {
    $texto = (string)($texto === null ? '' : $texto);
    if (!preg_match('//u', $texto)) return $texto;
    $convertido = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto);
    return $convertido === false ? utf8_decode($texto) : $convertido;
}

private function escribirNota($x, $y, $ancho, $texto, $tamano = 8, $estilo = '', $alineacion = 'L') {
    $texto = $this->textoNota($texto);
    $this->SetFont('Arial', $estilo, $tamano);

    while ($tamano > 5 && $this->GetStringWidth($texto) > $ancho - 1.5) {
        $tamano -= 0.25;
        $this->SetFont('Arial', $estilo, $tamano);
    }

    if ($this->GetStringWidth($texto) > $ancho - 1.5) {
        $sufijo = '...';
        while ($texto !== '' && $this->GetStringWidth($texto . $sufijo) > $ancho - 1.5) {
            $texto = substr($texto, 0, -1);
        }
        $texto = rtrim($texto) . $sufijo;
    }

    $this->SetXY($x, $y);
    $this->Cell($ancho, 3.4, $texto, 0, 0, $alineacion);
}


private function lineasArticuloNota($texto, $ancho) {
    $texto = str_replace("\r", '', $this->textoNota($texto));
    $lineas = [];
    foreach (explode("\n", $texto) as $parrafo) {
        $resto = trim($parrafo);
        if ($resto === '') { $lineas[] = ''; continue; }
        while ($resto !== '') {
            $limite = strlen($resto);
            $corte = 1;
            while ($corte <= $limite && $this->GetStringWidth(substr($resto, 0, $corte)) <= $ancho) $corte++;
            $corte = max(1, $corte - 1);
            if ($corte < $limite) {
                $espacio = strrpos(substr($resto, 0, $corte), ' ');
                if ($espacio !== false && $espacio > 0) $corte = $espacio;
            }
            $lineas[] = trim(substr($resto, 0, $corte));
            $resto = ltrim(substr($resto, $corte));
        }
    }
    return $lineas;
}


private function iconoContactoNota($tipo, $x, $y) {
    $this->SetDrawColor(255, 255, 255);
    $this->SetLineWidth(0.3);

    if ($tipo === 'telefono') {
        $this->Rect($x + 0.5, $y, 2.8, 4.7);
        $this->Line($x + 1.4, $y + 4, $x + 2.4, $y + 4);
    } elseif ($tipo === 'whatsapp') {
        $this->Rect($x, $y, 4, 3.4);
        $this->Line($x + 1, $y + 3.4, $x + 0.3, $y + 4.5);
        $this->Line($x + 0.3, $y + 4.5, $x + 2, $y + 3.4);
        $this->Line($x + 1.1, $y + 1, $x + 2.9, $y + 2.5);
    } elseif ($tipo === 'ubicacion') {
        $this->Line($x + 0.4, $y + 0.5, $x + 2, $y + 4.2);
        $this->Line($x + 2, $y + 4.2, $x + 3.6, $y + 0.5);
        $this->Line($x + 0.4, $y + 0.5, $x + 3.6, $y + 0.5);
    }

    $this->SetDrawColor(72, 150, 116);
}

    // DIBUJAR CÓDIGO QR DE LA NOTA

    private function dibujarQRNota($venta) {

        $url = $venta["qr_url"] ?? "";

        if (!is_string($url) || $url === "") {

            throw new RuntimeException(
                "La nota no tiene un enlace de consulta válido."
            );
        }

        $clave = 'qr|' . $url;

        // REUTILIZAR IMAGEN DEL CÓDIGO QR

        if (!isset($this->imagenesNota[$clave])) {

            $qr = new QR();

            $this->imagenesNota[$clave] =
                $qr->generarArchivoTemporal($url);
        }

        // INSERTAR QR CONSERVANDO SU RESOLUCIÓN

        parent::Image(
            $this->imagenesNota[$clave],
            58.5,
            1,
            16.5,
            16.5,
            'PNG'
        );
    }

private function encabezadoNotaFisica($venta) {

    $this->SetDrawColor(72, 150, 116);
    $this->SetLineWidth(0.2);

    // LOGOTIPO
    $logo = __DIR__ . '/../recursos/logo.png';

    if (is_file($logo)) {

        $info = @getimagesize($logo);

        if ($info && $info[0] > 0 && $info[1] > 0) {

            $factor = min(
                13 / $info[0],
                13 / $info[1]
            );

            $lw = $info[0] * $factor;
            $lh = $info[1] * $factor;

            $this->Image(
                $logo,
                4 + (13 - $lw) / 2,
                3 + (13 - $lh) / 2,
                $lw,
                $lh
            );
        }
    }

    // NOMBRE DE LA EMPRESA
    /*$this->SetTextColor(26, 116, 83);

    $this->escribirNota(
        19, 3, 56,
        'Corporativo San Martín',
        10, 'B'
    );

    $this->SetTextColor(60, 78, 68);

    $this->escribirNota(
        19, 7, 56,
        'Renta de maquinaria y venta de materiales',
        5.8
    );

    $this->escribirNota(
        19, 10, 56,
        'para la construcción',
        5.8
    );

    $this->escribirNota(
        19, 13, 56,
        'Impreso: ' . date('d/m/Y H:i'),
        5
    );*/

    // NOMBRE DE LA EMPRESA

    $this->SetTextColor(26, 116, 83);

    $this->escribirNota(
        19, 3, 39,
        'Corporativo San Martín',
        10, 'B'
    );

    $this->SetTextColor(60, 78, 68);

    $this->escribirNota(
        19, 7, 39,
        'Renta de maquinaria y venta de',
        5.8
    );

    $this->escribirNota(
        19, 10, 39,
        'materiales para la construcción',
        5.8
    );

    $this->escribirNota(
        19, 13, 39,
        'Impreso: ' . date('d/m/Y H:i'),
        5
    );

    // CÓDIGO QR DE CONSULTA

    $this->dibujarQRNota($venta);

    // FOLIO DE LA NOTA
    $this->SetFillColor(235, 247, 239);
    $this->Rect(76, 3, 25, 10.5, 'DF');

    $this->SetTextColor(24, 101, 72);

    $this->escribirNota(
        76, 3.5, 25,
        'NOTA N.º',
        5.8, 'B', 'C'
    );

    $this->escribirNota(
        76, 8, 25,
        'DIG-' . ($venta['note_folio'] ?? ''),
        7.2, 'B', 'C'
    );

    // FRANJA VERDE
    $this->SetFillColor(25, 132, 91);
    $this->Rect(4, 18, 97, 12, 'F');

    $this->SetTextColor(255, 255, 255);

    // ICONOS DE CONTACTO
    $iconContact = __DIR__ . '/../recursos/logo_contact.png';
    $iconUbicacion = __DIR__ . '/../recursos/ubi.png';

    if (is_file($iconContact)) {

        $this->Image(
            $iconContact,
            5, 19, 2.8, 2.8, 'PNG'
        );

        $this->Image(
            $iconContact,
            36, 19, 2.8, 2.8, 'PNG'
        );
    }

    $this->escribirNota(
        8.5, 18.5, 27,
        '220 286 2755',
        7, 'B'
    );

    $this->escribirNota(
        39.5, 18.5, 30,
        '951 287 04 99',
        7, 'B'
    );

    // DIRECCIÓN DEL NEGOCIO
    if (is_file($iconUbicacion)) {

        $this->Image(
            $iconUbicacion,
            5, 23, 2.8, 3, 'PNG'
        );
    }

    $this->escribirNota(
        8.5, 22, 65,
        'CARRETERA YUCUDAA KM. 34 // SAN MARTÍN',
        5.4, 'B'
    );

    $this->escribirNota(
        8.5, 25.3, 65,
        'HUAMELULPAM, TLAX. OAX. · HERMINIO PÉREZ BERNABÉ',
        5.2, 'B'
    );

    // FECHA DE LA VENTA
    $fechaOriginal = trim((string)($venta['created_at'] ?? ''));

    $fecha = $fechaOriginal !== ''
        ? strtotime($fechaOriginal)
        : false;

    if ($fecha === false) {

        throw new RuntimeException(
            "La venta no tiene una fecha válida para generar el PDF."
        );
    }

    $valoresFecha = [
        date('d', $fecha),
        date('m', $fecha),
        date('Y', $fecha)
    ];

    $etiquetasFecha = ['DÍA', 'MES', 'AÑO'];

    foreach ($valoresFecha as $i => $valor) {

        $fx = 75 + ($i * 8.3);

        $this->SetFillColor(239, 248, 242);
        $this->SetDrawColor(255, 255, 255);

        $this->Rect($fx, 19, 8, 10, 'DF');

        $this->SetTextColor(34, 112, 77);

        $this->escribirNota(
            $fx, 19, 8,
            $etiquetasFecha[$i],
            5.2, 'B', 'C'
        );

        $this->SetTextColor(35, 52, 42);

        $this->escribirNota(
            $fx, 24, 8,
            $valor,
            6.5, 'B', 'C'
        );
    }

    // DATOS DEL CLIENTE
    $this->SetDrawColor(72, 150, 116);
    $this->SetTextColor(37, 46, 41);

    $this->escribirNota(4, 31, 15, 'Nombre:', 7, 'B');

    $this->escribirNota(
        19, 31, 82,
        $venta['client_name'] ?? '',
        7
    );

    $this->Line(19, 35, 101, 35);

    $this->escribirNota(4, 36, 15, 'Dirección:', 7, 'B');

    $this->escribirNota(
        19, 36, 82,
        $venta['client_address'] ?? '',
        6.5
    );

    $this->Line(19, 40, 101, 40);

    $this->escribirNota(4, 41, 15, 'Vendedor:', 7, 'B');

    $this->escribirNota(
        19, 41, 45,
        $venta['seller_name'] ?? '',
        6.5
    );

    $this->Line(19, 45, 64, 45);

    $this->escribirNota(65, 41, 8, 'Tel.:', 7, 'B');

    $this->escribirNota(
        73, 41, 28,
        $venta['client_phone'] ?? '',
        6.5
    );

    $this->Line(73, 45, 101, 45);

    // ENCABEZADOS DE LA TABLA
    $this->SetFillColor(225, 243, 231);
    $this->SetTextColor(29, 80, 55);
    $this->SetFont('Arial', 'B', 6.3);

    $columnas = [
        [4, 10, 'CANT.'],
        [14, 11, 'UND.'],
        [25, 35, 'DESCRIPCIÓN'],
        [60, 19, 'P. UNIT.'],
        [79, 22, 'IMPORTE']
    ];

    foreach ($columnas as $c) {

        $this->Rect($c[0], 48, $c[1], 5, 'DF');

        $this->SetXY($c[0], 48.5);

        $this->Cell(
            $c[1],
            4,
            $this->textoNota($c[2]),
            0,
            0,
            'C'
        );
    }

    $this->SetTextColor(35, 45, 39);

    return 53;
}


private function marcaAguaNota($desplazamiento = 0, $logoInferior = true) {
    // TEXTO TENUE DETRÁS DE LOS RENGLONES
    $this->SetTextColor(231, 241, 234);
    $this->SetFont('Arial', 'B', 21);
    $this->SetXY(25, 70);
    $this->Cell(55, 10, $this->textoNota('San Martín'), 0, 0, 'C');

    if (!$logoInferior) {
        return;
    }

    // LOGO DESVANECIDO EN LA PARTE INFERIOR IZQUIERDA
    $ruta = __DIR__ . '/../recursos/logo.png';
    if (!is_file($ruta) || !function_exists('imagecreatefrompng')) return;

    $original = @imagecreatefrompng($ruta);
    if (!$original) return;

    $n = 160;
    $mini = imagecreatetruecolor($n, $n);
    imagealphablending($mini, false);
    imagesavealpha($mini, true);
    $transparente = imagecolorallocatealpha($mini, 255, 255, 255, 127);
    imagefill($mini, 0, 0, $transparente);

    imagecopyresampled($mini, $original, 0, 0, 0, 0, $n, $n, imagesx($original), imagesy($original));
    imagedestroy($original);

    $fondo = imagecreatetruecolor($n, $n);
    $intensidad = 0.10;

    for ($y = 0; $y < $n; $y++) {
        for ($x = 0; $x < $n; $x++) {
            $p = imagecolorat($mini, $x, $y);
            $alfa = ($p >> 24) & 127;
            $opacidad = $intensidad * (1 - $alfa / 127);

            $r = (int)(255 - (255 - (($p >> 16) & 255)) * $opacidad);
            $g = (int)(255 - (255 - (($p >> 8) & 255)) * $opacidad);
            $b = (int)(255 - (255 - ($p & 255)) * $opacidad);

            imagesetpixel($fondo, $x, $y, ($r << 16) | ($g << 8) | $b);
        }
    }

    imagedestroy($mini);

    $temporal = tempnam(sys_get_temp_dir(), 'wm_nota_');
    if ($temporal) {
        if (@imagejpeg($fondo, $temporal, 85)) {
            //$this->Image($temporal, 8, 96, 20, 20, 'JPG');
            $this->Image(
    $temporal,
    8,
    96 + $desplazamiento,
    20,
    20,
    'JPG'
);
        }
        @unlink($temporal);
    }

    imagedestroy($fondo);
}
private function pieNotaFisica(
    $venta,
    $firmaRuta = '',
    $desplazamiento = 0
) {

    $lineasObservaciones = $this->lineasObservacionesNota($venta);

    $extraObservaciones = max(
        0,
        count($lineasObservaciones) - 3
    ) * 2.8;

    $desplazamientoFinal =
        $desplazamiento + $extraObservaciones;

    $this->SetTextColor(35, 45, 39);

    // FORMA DE PAGO

    // INFORMACIÓN DEL PAGO

$this->escribirNota(
    4,
    93 + $desplazamiento,
    60,
    ($venta["pago_condicion"] ?? "No registrada")
        . " | " .
    ($venta["pago_forma"] ?? "No registrada")
        . " | " .
    ($venta["pago_tipo"] ?? "No registrado"),
    6.5,
    "B"
);

    // REFERENCIA DE PAGO

    $this->escribirNota(
        4,
        98 + $desplazamiento,
        60,
        'Referencia: ' . (
            !empty($venta['bank_reference'])
                ? $venta['bank_reference']
                : '—'
        ),
        6.5
    );

    // OBSERVACIONES

    if (!empty($lineasObservaciones)) {

        $this->escribirNota(
            4,
            103 + $desplazamiento,
            60,
            'Observaciones:',
            6.5,
            'B'
        );

        foreach ($lineasObservaciones as $i => $linea) {

            $this->escribirNota(
                4,
                106 + $desplazamiento + ($i * 2.8),
                60,
                $linea,
                6.3
            );
        }
    }

    // ESPACIO PARA FIRMA

    $this->SetDrawColor(72, 150, 116);

    $yFirma = 116 + $desplazamientoFinal;

    $this->Line(
        11,
        $yFirma,
        57,
        $yFirma
    );

    $this->escribirNota(
        11,
        $yFirma,
        46,
        'Recibí / Firma',
        6.3,
        '',
        'C'
    );

    // SELLO DIGITAL DE PAGADO

    if (!empty($venta["pagada"])) {

        $this->SetDrawColor(177, 38, 49);
        $this->SetTextColor(177, 38, 49);
        $this->SetFillColor(255, 247, 247);
        $this->SetLineWidth(0.25);

        $ySello = 120 + $desplazamientoFinal;

        $this->Rect(
            22,
            $ySello,
            24,
            5,
            'DF'
        );

        $this->SetFont('Arial', 'B', 9);

        $this->SetXY(22, $ySello);

        $this->Cell(
            24,
            5,
            'PAGADO',
            0,
            0,
            'C'
        );

        // RESTAURAR COLORES

        $this->SetDrawColor(72, 150, 116);
        $this->SetTextColor(35, 45, 39);
        $this->SetLineWidth(0.2);
    }

    // TOTALES

    $filas = [
        [
            'SUBTOTAL',
            $this->moneda($venta['total_amount'] ?? 0)
        ],
        [
            'I.V.A.',
            '—'
        ],
        [
            'ABONADO',
            $this->moneda(
                $venta['pagado_total']
                ?? ($venta['initial_paid'] ?? 0)
            )
        ],
        [
            'SALDO',
            $this->moneda($venta['pending_amount'] ?? 0)
        ],
        [
            'TOTAL',
            $this->moneda($venta['total_amount'] ?? 0)
        ]
    ];

    foreach ($filas as $i => $fila) {

        $y = 93 + $desplazamiento + ($i * 4.8);

        $ultimo = $i === 4;

        $this->SetFillColor(
            $ultimo ? 27 : 240,
            $ultimo ? 135 : 248,
            $ultimo ? 96 : 242
        );

        $this->SetDrawColor(126, 169, 140);

        $this->Rect(
            66,
            $y,
            35,
            4.8,
            'DF'
        );

        $this->SetTextColor(
            $ultimo ? 255 : 35,
            $ultimo ? 255 : 60,
            $ultimo ? 255 : 45
        );

        $this->escribirNota(
            66.5,
            $y + 0.5,
            15,
            $fila[0],
            6.4,
            'B'
        );

        $this->escribirNota(
            81.5,
            $y + 0.5,
            19,
            $fila[1],
            7,
            'B',
            'R'
        );
    }

    // LEYENDA DE CRÉDITO

    $forma = strtoupper(
        trim((string)($venta['payment_method'] ?? ''))
    );

    $saldo = (float)($venta['pending_amount'] ?? 0);

    if (
        in_array($forma, ['CREDITO', 'PARCIALIDADES'], true)
        && $saldo > 0
    ) {

        $leyenda = 'Debo y pagaré incondicionalmente a la orden de corporativo San Martín la cantidad de este documento, valor de la mercancía recibida de conformidad. De no ser cubierto oportunamente, causará intereses moratorios de acuerdo a nuestras políticas.';

        $this->SetTextColor(45, 76, 55);
        $this->SetFont('Arial', 'B', 5.3);

        $this->SetXY(
            4,
            120 + $desplazamientoFinal
        );

        $this->MultiCell(
            97,
            2.5,
            $this->textoNota($leyenda),
            0,
            'J'
        );
    }

    // AVISOS INFERIORES

    $this->SetTextColor(37, 95, 67);

    $this->escribirNota(
        4,
        128 + $desplazamientoFinal,
        97,
        'CONSERVE SU NOTA PARA PODER RECOGER SU PEDIDO.',
        6.1,
        'B',
        'C'
    );

    $this->escribirNota(
        4,
        131 + $desplazamientoFinal,
        97,
        'No se entregará el pedido sin presentar esta nota en mostrador.',
        5.4,
        '',
        'C'
    );

    $this->escribirNota(
        4,
        134 + $desplazamientoFinal,
        97,
        'Documento de venta. I.V.A. no desglosado.',
        5.2,
        '',
        'C'
    );
}
}


class notaVentaCompleta extends FPDF {
    private $venta = [];
    private $firma = '';
    private $firmante = '';
    private $marcaTemporal = '';

    private function texto($valor) {
        $resultado = @iconv('UTF-8', 'Windows-1252//TRANSLIT', (string)$valor);
        return $resultado === false ? utf8_decode((string)$valor) : $resultado;
    }

    private function dinero($valor) {
        return '$'.number_format((float)$valor, 2, '.', ',');
    }

    public function __construct($venta, $firma, $firmante) {
        parent::__construct('P','mm','A4');
        $this->venta = $venta;
        $this->firma = $firma;
        $this->firmante = $firmante;
        $this->SetMargins(15,61,15);
        $this->SetAutoPageBreak(true,25);
    }

    private function imagenAjustada($ruta,$x,$y,$maxW,$maxH) {
        if (!is_file($ruta)) return;
        $dim = @getimagesize($ruta);
        if (!$dim || !$dim[0] || !$dim[1]) return;
        $factor = min($maxW/$dim[0], $maxH/$dim[1]);
        $w=$dim[0]*$factor; $h=$dim[1]*$factor;
        $this->Image($ruta,$x+($maxW-$w)/2,$y+($maxH-$h)/2,$w,$h,'PNG');
    }

    private function prepararMarca() {
        $ruta = __DIR__.'/../recursos/logo.png';
        if (!is_file($ruta) || !function_exists('imagecreatefrompng')) return;
        $original = @imagecreatefrompng($ruta);
        if (!$original) return;
        $n=230; $base=imagecreatetruecolor($n,$n);
        $palida=imagecreatetruecolor($n,$n);
        $blanco=imagecolorallocate($base,255,255,255);
        imagefill($base,0,0,$blanco);
        imagefill($palida,0,0,imagecolorallocate($palida,255,255,255));
        imagealphablending($base,true);
        imagecopyresampled($base,$original,0,0,0,0,$n,$n,imagesx($original),imagesy($original));
        imagecopymerge($palida,$base,0,0,0,0,$n,$n,9);
        $tmp=tempnam(sys_get_temp_dir(),'marca_nv_');
        if ($tmp && @imagejpeg($palida,$tmp,88)) $this->marcaTemporal=$tmp;
        elseif ($tmp) @unlink($tmp);
        imagedestroy($palida); imagedestroy($base); imagedestroy($original);
    }

    public function Header() {
        $this->SetTextColor(34,54,43);
        if ($this->marcaTemporal) {
            $this->Image($this->marcaTemporal,66,114,78,78,'JPG');
        } else {
            $this->SetFont('Arial','B',28);
            $this->SetTextColor(238,244,239);
            $this->Text(49,152,$this->texto('SAN MARTÍN'));
        }
        $this->imagenAjustada(__DIR__.'/../recursos/logo.png',15,12,25,25);
        $this->imagenAjustada(__DIR__.'/../recursos/maquinaria.png',164,12,31,25);
        $this->SetXY(43,11);
        $this->SetFont('Arial','B',15);
        $this->SetTextColor(21,93,65);
        $this->Cell(118,7,$this->texto('CORPORATIVO SAN MARTÍN'),0,1,'C');
        $this->SetX(43);
        $this->SetFont('Arial','B',8.5);
        $this->SetTextColor(40,50,44);
        $this->Cell(118,5,$this->texto('RENTA DE MAQUINARIA Y VENTA DE MATERIALES'),0,1,'C');
        $this->SetX(43);
        $this->Cell(118,4,$this->texto('PARA LA CONSTRUCCIÓN'),0,1,'C');
        $this->SetX(43);
        $this->SetFont('Arial','',8);
        $this->Cell(118,5,$this->texto('RFC: QUSA8001193T1'),0,1,'C');
        $this->SetX(41);
        $this->SetFont('Arial','',7.2);
        $this->Cell(122,5,'953 55 212 53  |  951 287 04 99',0,1,'C');
        $this->SetDrawColor(18,123,79);
        $this->SetLineWidth(.55);
        $this->Line(15,45,195,45);
        $this->SetY(61);
    }

    public function Footer() {
        $this->SetY(-20);
        $this->SetDrawColor(29,130,84);
        $this->Line(15,$this->GetY(),195,$this->GetY());
        $this->SetY(-17);
        $this->SetFont('Arial','',7.3);
        $this->SetTextColor(92,103,96);
        $this->Cell(160,5,$this->texto('CARRETERA A YUCUDAA KM. 34+800 · SAN MARTÍN HUAMELULPAM · TLAXIACO, OAXACA'),0,0,'L');
        $this->Cell(20,5,$this->texto('Pág. ').$this->PageNo(),0,0,'R');
    }

    private function encabezadoTabla() {
        $this->SetFillColor(226,243,233);
        $this->SetTextColor(24,96,67);
        $this->SetFont('Arial','B',8);
       
$this->Cell(84,9,$this->texto('DESCRIPCIÓN / CONCEPTO'),1,0,'L',true);
$this->Cell(18,9,'CANT.',1,0,'C',true);
$this->Cell(21,9,'UNIDAD',1,0,'C',true);
$this->Cell(27,9,'P. UNIT.',1,0,'R',true);
$this->Cell(30,9,'IMPORTE',1,1,'R',true);

    }

    private function lineas($texto,$ancho) {
        $palabras=preg_split('/\s+/', trim($texto));
        $filas=[]; $actual='';
        foreach ($palabras as $palabra) {
            $prueba=$actual===''?$palabra:$actual.' '.$palabra;
            if ($this->GetStringWidth($prueba)<=$ancho-4) {
                $actual=$prueba; continue;
            }
            if ($actual!=='') {$filas[]=$actual;$actual='';}
            while ($this->GetStringWidth($palabra)>$ancho-4 && strlen($palabra)>1) {
                $trozo='';
                while (strlen($palabra) && $this->GetStringWidth($trozo.$palabra[0])<=$ancho-4) {
                    $trozo.=$palabra[0];
                    $palabra=substr($palabra,1);
                }
                if ($trozo==='') {$trozo=$palabra[0];$palabra=substr($palabra,1);}
                $filas[]=$trozo;
            }
            $actual=$palabra;
        }
        if ($actual!=='' || !$filas) $filas[]=$actual;
        return $filas;
    }

    private function filaArticulo($r) {
        $this->SetFont('Arial','',8.5);
        $this->SetTextColor(37,49,41);
        $desc=$this->texto(trim((string)($r['manual_name']??'')));
        if (!empty($r['manual_code'])) $desc.=' ['.$this->texto($r['manual_code']).']';
        //$filas=$this->lineas($desc,105);
        $filas=$this->lineas($desc,84);
        $h=max(9,count($filas)*5+3);
        if ($this->GetY()+$h>263) {
            $this->AddPage();
            $this->encabezadoTabla();
            $this->SetFont('Arial','',8.5);
            $this->SetTextColor(37,49,41);
        }
        $x=$this->GetX(); $y=$this->GetY();
        
foreach ([84,18,21,27,30] as $w) {
    $this->Rect($this->GetX(),$y,$w,$h);
    $this->SetX($this->GetX()+$w);
}

$this->SetXY($x+2,$y+1.5);
foreach ($filas as $linea) {
    $this->Cell(80,5,$linea,0,2);
}

$this->SetXY($x+84,$y+2);
$this->Cell(18,5,number_format((float)$r['quantity'],2,'.',','),0,0,'C');

$unidad = trim((string)($r['unidad'] ?? '-'));
$this->SetFont('Arial','',7);
$this->Cell(21,5,$this->texto($unidad),0,0,'C');

$this->SetFont('Arial','',8.5);
$this->Cell(27,5,$this->dinero($r['price']),0,0,'R');
$this->Cell(30,5,$this->dinero($r['total']),0,0,'R');

$this->SetXY($x,$y+$h);

    }

    private function espacio($alto) {
        if ($this->GetY()+$alto>263) $this->AddPage();
    }

    public function generarArchivo() {
        $this->prepararMarca();
        $this->AddPage();
        $this->SetFont('Arial','B',11);
        $this->SetTextColor(28,99,69);
        $this->Cell(130,9,$this->texto('NOTA DE VENTA · FORMATO CORPORATIVO'),0,0,'L');
        $this->SetFont('Arial','B',11);
        $this->SetTextColor(50,60,54);
        $this->Cell(50,9,$this->texto('Folio: '.$this->venta['note_folio']),0,1,'R');
        $this->SetFont('Arial','',8.5);
        //$this->Cell(180,6,$this->texto('Fecha: '.date('d/m/Y H:i',strtotime($this->venta['created_at']))),0,1);

$this->Cell(
    180, 6,
    $this->texto("Fecha de venta: " .
        date("d/m/Y H:i", strtotime($this->venta["created_at"]))),
    0, 1
);

$this->Cell(
    180, 5,
    $this->texto("Fecha de impresión: " . date("d/m/Y H:i")),
    0, 1
);

        $this->SetFillColor(247,250,248);
        $this->SetFont('Arial','B',11);
        $this->Cell(180,7,$this->texto('DATOS DEL CLIENTE'),0,1,'L',true);
        $this->SetFont('Arial','',10);
        $this->MultiCell(180,5,$this->texto('Cliente: '.($this->venta['client_name']??'')));
        $this->MultiCell(180,5,$this->texto('Dirección: '.($this->venta['client_address']?:'No especificada')));
        $this->Cell(95,6,$this->texto('Teléfono: '.($this->venta['client_phone']?:'—')),0,0);
        $this->Cell(85,6,$this->texto('Vendedor: '.($this->venta['seller_name']??'')),0,1);
        $this->Ln(6);
        $this->espacio(14);
        $this->encabezadoTabla();
        foreach ($this->venta['items'] as $r) $this->filaArticulo($r);
        $this->Ln(7);
        $this->espacio(45);
        $this->SetFont('Arial','',8.5);
        $this->SetTextColor(45,55,48);
        // CONDICIÓN Y MÉTODO DE PAGO

$this->SetFont("Arial", "", 8.5);
$this->SetTextColor(45, 55, 48);

$this->Cell(
    110,
    7,
    $this->texto(
        "Condición: " .
        ($this->venta["pago_condicion"] ?? "No registrada") .
        " | Método: " .
        ($this->venta["pago_tipo"] ?? "No registrado")
    ),
    0,
    0
);

$this->SetFont("Arial", "B", 11);

$this->Cell(42, 7, "TOTAL", 0, 0, "R");

$this->Cell(
    28,
    7,
    $this->dinero($this->venta["total_amount"]),
    0,
    1,
    "R"
);

// FORMA DE PAGO E IMPORTE TOTAL ABONADO

$this->SetFont("Arial", "", 8.5);

$this->Cell(
    110,
    7,
    $this->texto(
        "Forma de pago: " .
        ($this->venta["pago_forma"] ?? "No registrada")
    ),
    0,
    0
);

$this->Cell(42, 7, "Total abonado", 0, 0, "R");

$this->Cell(
    28,
    7,
    $this->dinero(
        $this->venta["pagado_total"]
        ?? $this->venta["initial_paid"]
    ),
    0,
    1,
    "R"
);

// REFERENCIA Y SALDO PENDIENTE

$this->Cell(
    110,
    7,
    $this->texto(
        "Referencia: " .
        (
            !empty($this->venta["bank_reference"])
                ? $this->venta["bank_reference"]
                : "—"
        )
    ),
    0,
    0
);

$this->SetFont("Arial", "B", 11);
$this->SetTextColor(17, 105, 68);

$this->Cell(42, 7, "Saldo pendiente", 0, 0, "R");

$this->Cell(
    28,
    7,
    $this->dinero($this->venta["pending_amount"]),
    0,
    1,
    "R"
);
        if (!empty($this->venta['notes'])) {
            $this->espacio(18);
            $this->Ln(5);
            $this->SetFont('Arial','',8.5);
            $this->SetTextColor(44,54,47);
            $this->MultiCell(180,5,$this->texto('Observaciones: '.$this->venta['notes']));
        }
        $this->Ln(7);
        $this->espacio(45);
        $this->SetFont('Arial','',8.5);
        $this->SetTextColor(60,70,63);
        $this->MultiCell(180,5,$this->texto('Documento comercial de venta. Conserve este comprobante para cualquier aclaración sobre su pedido.'));
        $this->Ln(4);
        $y=$this->GetY();
        if ($this->firma && is_file($this->firma)) {
            $this->imagenAjustada($this->firma,78,$y,54,17);
        }
        $this->SetDrawColor(40,50,42);
        $this->Line(66,$y+19,144,$y+19);
        $this->SetY($y+21);
        $this->SetFont('Arial','B',11);
        $this->SetTextColor(40,52,44);
        $this->Cell(180,5,$this->texto($this->firmante),0,1,'C');
        $this->SetFont('Arial','',8);
        $this->Cell(180,5,$this->texto('Firma de autorización'),0,1,'C');

        $carpeta=__DIR__.'/../pdf_generados/notas_venta/';
        if (!is_dir($carpeta) && !mkdir($carpeta,0750,true) && !is_dir($carpeta)) {
            throw new RuntimeException('No se pudo crear el directorio PDF.');
        }
        if (!is_writable($carpeta)) throw new RuntimeException('Directorio PDF sin permisos de escritura.');
        $nombre='nota_corporativa_'.(int)$this->venta['id'].'_'.date('Ymd_His').'_'.bin2hex(random_bytes(4)).'.pdf';
        $this->Output('F',$carpeta.$nombre);
        if ($this->marcaTemporal) {
            @unlink($this->marcaTemporal);
            $this->marcaTemporal='';
        }
        return [
            'nombre'=>$nombre,
            'ruta_fisica'=>$carpeta.$nombre,
            'ruta_web'=>'pdf_generados/notas_venta/'.$nombre
        ];
    }

    public function __destruct() {
        if ($this->marcaTemporal) @unlink($this->marcaTemporal);
    }
}


class reporteCxcSanMartinPdf extends FPDF {
    private $datos;
    //private $anchos=[18,54,19,14,10,21,24];

private $anchos = [20,63,22,15,11,23,25];


    public function __construct($datos) {
        parent::__construct('P','mm','Letter');
        $this->datos=$datos;
        $this->SetMargins(18,52,18);
        //$this->SetAutoPageBreak(false);
        $this->SetAutoPageBreak(true,50);
    }

    private function t($s) {
        $s=(string)($s===null?'':$s);
        $v=@iconv('UTF-8','Windows-1252//TRANSLIT',$s);
        return $v===false?utf8_decode($s):$v;
    }

    private function dinero($s) {
        return '$'.number_format((float)$s,2,'.',',');
    }

    private function fecha($s) {
        return $s?date('d/m/Y',strtotime($s)):'—';
    }

    public function Header() {
        $ruta=__DIR__.'/../recursos/encabezado_cxc.png';
        if (!is_file($ruta)) throw new RuntimeException('Falta el encabezado del concentrado.');
        $this->Image($ruta,0,0,216,44,'PNG');
        //$this->SetY(52);
        $this->SetY(48);
    }

    public function Footer() {
        $ruta=__DIR__.'/../recursos/pie_cxc.png';
        if (!is_file($ruta)) throw new RuntimeException('Falta el pie del concentrado.');
        $this->Image($ruta,0,235.5,216,43.8,'PNG');
    }

    private function espacio($alto,$tabla=false) {
        if ($this->GetY()+$alto>228) {
            $this->AddPage();
            if ($tabla) $this->cabeceraTabla();
        }
    }

    private function cabeceraTabla() {
        //$this->SetFont('Arial','B',7.2);
        $this->SetFont('Arial','B',8);
        $this->SetFillColor(225,242,230);
        $this->SetTextColor(20,55,36);
        $this->SetDrawColor(70,85,72);
        foreach (['FECHA','DESCRIPCIÓN','N° NOTA','CANT.','UND.','PRECIO','IMPORTE'] as $k=>$titulo) {
            $this->Cell($this->anchos[$k],7,$this->t($titulo),1,0,'C',true);
        }
        $this->Ln(7);
    }

    private function partir($s,$ancho) {
        $salida=[]; $linea='';
        foreach (preg_split('/\s+/',trim($s)) as $palabra) {
            $probar=$linea===''?$palabra:$linea.' '.$palabra;
            if ($this->GetStringWidth($probar)<=$ancho) {
                $linea=$probar;
                continue;
            }
            if ($linea!=='') {
                $salida[]=$linea;
                $linea='';
            }
            while ($this->GetStringWidth($palabra)>$ancho) {
                $parte='';
                while ($palabra!=='' && $this->GetStringWidth($parte.$palabra[0])<=$ancho) {
                    $parte.=$palabra[0];
                    $palabra=substr($palabra,1);
                }
                if ($parte==='') {
                    $parte=$palabra[0];
                    $palabra=substr($palabra,1);
                }
                $salida[]=$parte;
            }
            $linea=$palabra;
        }
        if ($linea!=='' || !$salida) $salida[]=$linea;
        return $salida;
    }

    
private function renglon($c,$item) {
    $this->SetFont('Arial','',7.3);
    $texto=$this->t($item['manual_name'] ?: 'Artículo sin descripción');
    if (!empty($item['manual_code'])) {
        $texto.=' ['.$this->t($item['manual_code']).']';
    }

    $lineas=$this->partir($texto,$this->anchos[1]-4);
    //$alto=max(7,count($lineas)*4+2);
    $alto=max(6.5,count($lineas)*3.5+1.5);
    $this->espacio($alto,true);

    $this->SetFont('Arial','',7.3);
    $x=$this->GetX();
    $y=$this->GetY();
    $this->SetDrawColor(75,83,78);

    foreach ($this->anchos as $w) {
        $this->Rect($this->GetX(),$y,$w,$alto);
        $this->SetX($this->GetX()+$w);
    }

    $this->SetTextColor(25,36,29);
    $this->SetXY($x+1,$y+2);
    $this->Cell($this->anchos[0]-2,4,$this->t($this->fecha($c['fecha'])),0,0,'L');

    foreach ($lineas as $k=>$linea) {
        //$this->SetXY($x+$this->anchos[0]+2,$y+1+$k*4);
        $this->SetXY($x+$this->anchos[0]+2,$y+0.8+$k*3.5);
        $this->Cell($this->anchos[1]-4,4,$linea,0,0,'L');
    }

    $xDato=$x+$this->anchos[0]+$this->anchos[1];
    $this->SetXY($xDato,$y+2);
    $this->SetFont('Arial','',7);

    $this->Cell($this->anchos[2],4,$this->t($c['folio']),0,0,'C');
    $this->Cell($this->anchos[3],4,$item['quantity']===null?$this->t('—'):number_format((float)$item['quantity'],2),0,0,'R');
    //$this->Cell($this->anchos[4],4,$this->t('—'),0,0,'C');

$unidad = trim((string)($item['unidad'] ?? ''));

$this->Cell(
    $this->anchos[4],
    4,
    $this->t($unidad !== '' ? $unidad : '-'),
    0,
    0,
    'C'
);

    $this->Cell($this->anchos[5],4,$item['price']===null?$this->t('—'):$this->dinero($item['price']),0,0,'R');
    $this->Cell($this->anchos[6],4,$this->dinero($item['total']),0,0,'R');

    $this->SetXY($x,$y+$alto);
}


    public function generarArchivo() {
    
        
$this->AddPage();
$ancho=179;

$this->SetTextColor(29,39,34);
$this->SetFont('Arial','',10);
$this->Cell($ancho,5,$this->t('San Martín Huamelúlpam; Tlaxiaco, Oaxaca.  '.date('d/m/Y')),0,1,'R');
//$this->Ln(6);
$this->Ln(3);

$this->SetFont('Arial','B',11);
$this->MultiCell($ancho,5,$this->t('ASUNTO: Presentación de notas pendientes de pago.'));
$this->Ln(2);


$this->SetFont('Arial','',10);
$this->MultiCell($ancho,5,$this->t('Estimado(a) '.$this->datos['cliente'].'.'));
$this->Ln(2);

$this->MultiCell(
    $ancho,5,
    $this->t(
        'Por medio de la presente, reciba un cordial y respetuoso saludo de parte de la dirección y el equipo de trabajo de CORPORATIVO "SAN MARTÍN". Aprovechamos la ocasión para agradecer la confianza depositada en nosotros para el suministro de materiales de construcción en sus proyectos. El motivo principal de este documento es hacerle entrega formal del concentrado de notas por cobrar, el cual ampara los materiales entregados a su digno cargo, correspondientes al periodo del '.
        $this->fecha($this->datos['desde']).' al '.$this->fecha($this->datos['hasta']).'.'
    ),
    0,'J'
);
$this->Ln(2);

$this->MultiCell(
    $ancho,5,
    $this->t(
        'A continuación, desglosamos detalladamente las remisiones, conceptos y los importes pendientes de liquidación para su revisión:'
    ),
    0,'J'
);
$this->Ln(3);

$this->espacio(15);
$this->cabeceraTabla();


        foreach ($this->datos['cuentas'] as $c) {
            foreach ($c['items'] as $item) {
                $this->renglon($c,$item);
            }
        }

        

$this->Ln(2);

// Calcular el espacio necesario para todo el cierre.
$despedida = 'Sin más por el momento y reiterando nuestro compromiso de brindarle siempre un servicio de calidad, nos despedimos agradeciendo de antemano su pronta y favorable atención a la presente.';

$this->SetFont('Arial','',10);

$lineasDespedida = count(
    $this->partir($this->t($despedida), $ancho-2)
);

$altoCierre = 8+3+6+2+(max(1,$lineasDespedida)*5)
    +3+6+1+12+5.5+5.5+6;

$this->espacio($altoCierre);

// Total pendiente.
$this->SetTextColor(30,42,35);
$this->SetFillColor(225,245,229);
$this->SetFont('Arial','B',10);

$this->Cell(144,8,'SALDO PENDIENTE DE PAGO',1,0,'R',true);
$this->Cell(35,8,$this->dinero($this->datos['pendiente']),1,1,'R',true);

$this->Ln(3);

// Total a pagar.
$this->SetFont('Arial','B',10);
$this->Cell(
    $ancho,6,
    $this->t($this->dinero($this->datos['pendiente']).' TOTAL A PAGAR.'),
    0,1,'L'
);

$this->Ln(2);

// Despedida.
$this->SetFont('Arial','',10);
$this->MultiCell($ancho,5,$this->t($despedida),0,'J');

$this->Ln(3);

// Firma.
$this->SetFont('Arial','B',10);
$this->Cell(
    $ancho,6,
    $this->t('A T E N T A M E N T E'),
    0,1,'C'
);

$y = $this->GetY()+1;
$firma = __DIR__.'/../recursos/firma.png';

if (is_file($firma)) {
    $this->Image($firma,88,$y,40,11,'PNG');
}

$this->SetDrawColor(60,65,59);
$this->Line(69,$y+12,147,$y+12);

$this->SetXY(18,$y+14);
$this->SetFont('Arial','B',10);
$this->Cell(
    $ancho,5.5,
    $this->t('HERMINIO PÉREZ BERNABÉ'),
    0,1,'C'
);

$this->SetFont('Arial','',8);
$this->Cell(
    $ancho,5.5,
    $this->t('CORPORATIVO SAN MARTÍN'),
    0,1,'C'
);


        $carpeta=__DIR__.'/../pdf_generados/cuentas_cobrar/';

        if (!is_dir($carpeta) && !mkdir($carpeta,0750,true) && !is_dir($carpeta)) {
            throw new RuntimeException('No se pudo crear la carpeta PDF.');
        }
        if (!is_writable($carpeta)) {
            throw new RuntimeException('La carpeta de reportes no permite escritura.');
        }

        $nombre='concentrado_cxc_'.date('Ymd_His').'_'.bin2hex(random_bytes(8)).'.pdf';
        $this->Output('F',$carpeta.$nombre);

        return [
            'nombre'=>$nombre,
            'ruta_web'=>'pdf_generados/cuentas_cobrar/'.$nombre
        ];
    }
}

