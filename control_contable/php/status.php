<?php

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');

$json = [];

// VALIDAR MÉTODO DE SOLICITUD

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {

    header('Allow: GET');

    http_response_code(405);

    $json = [

        'status' => 'error',
        'code' => 405,
        'answer' => 'Método no permitido.'
    ];

} else {

    // ESTADO ACTUAL DEL PORTAL

    http_response_code(200);

    $json = [

        'status' => 'ok',
        'code' => 200,

        'results' => [

            'estado' => 'construccion',

            'descripcion' => 'Muy pronto podrás consultar aquí tus notas de venta, tickets e información de nuestros productos.',

            'mensaje' => 'Gracias por tu paciencia y por confiar en nosotros.'
        ]
    ];
}

print json_encode($json, JSON_UNESCAPED_UNICODE);