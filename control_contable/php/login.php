<?php
date_default_timezone_set('America/Mexico_City');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/sesion.php';
require_once __DIR__ . '/recuperacion.php';

function validarCredenciales(string $correo, string $clave): array {
    $db = csmDb();

    if (!$db->begin_transaction()) {
        throw new RuntimeException('No fue posible validar las credenciales.');
    }

    $transaccion = true;

    try {
        $usuarios = csmFilas(
            "SELECT id, password_hash, is_active,
                    failed_attempts, locked_until,
                    CASE
                        WHEN locked_until > NOW() THEN 1
                        ELSE 0
                    END AS bloqueado
             FROM users
             WHERE email = ?
             LIMIT 1
             FOR UPDATE",
            [$correo]
        );

        $usuario = $usuarios[0] ?? null;

        $errorCredenciales = [
            'code' => 401,
            'answer' => 'Correo o contraseña incorrectos.'
        ];

        if (!$usuario || (int)$usuario['is_active'] !== 1) {
            password_verify(
                $clave,
                '$2y$10$RdcJhJtRiL1rPMhYTm31w.LFrDZPON/QHSNPsXMfJuPw71IJudGXm'
            );

            return $errorCredenciales;
        }

        if ((int)$usuario['bloqueado'] === 1) {
            return [
                'code' => 429,
                'answer' => 'Demasiados intentos. Intenta nuevamente en unos minutos.'
            ];
        }

        /*$id = (int)$usuario['id'];
        $almacenada = (string)$usuario['password_hash'];

        if (!password_verify($clave, $almacenada)) {*/
                $id = (int)$usuario['id'];
        $almacenada = (string)$usuario['password_hash'];

        // IDENTIFICAR EL FORMATO DE LA CONTRASEÑA

        $infoHash = password_get_info($almacenada);
        $esHash = $infoHash['algoName'] !== 'unknown';

        // VALIDAR CONTRASEÑAS ACTUALES Y ANTIGUAS

        $valida = $almacenada !== '' && (
            $esHash
                ? password_verify($clave, $almacenada)
                : (
                    !str_starts_with($almacenada, '$') &&
                    hash_equals($almacenada, $clave)
                )
        );

        if (!$valida) {
            $intentos = !empty($usuario['locked_until'])
                ? 1
                : (int)$usuario['failed_attempts'] + 1;

            csmEjecutar(
                "UPDATE users
                 SET failed_attempts = ?,
                     locked_until = CASE
                         WHEN ? >= 5 THEN DATE_ADD(NOW(), INTERVAL 15 MINUTE)
                         ELSE NULL
                     END
                 WHERE id = ?",
                [$intentos, $intentos, $id]
            );

            if (!$db->commit()) {
                throw new RuntimeException('No fue posible registrar el intento.');
            }

            $transaccion = false;

            return $errorCredenciales;
        }

        //if (password_needs_rehash($almacenada, PASSWORD_DEFAULT)) {
        if (!$esHash || password_needs_rehash(
            $almacenada,
            PASSWORD_BCRYPT,
            ['cost' => 12]
        )) {
            $almacenada = password_hash(
                $clave,
                PASSWORD_BCRYPT,
                ['cost' => 12]
            );

            csmEjecutar(
                "UPDATE users
                 SET password_hash = ?
                 WHERE id = ?",
                [$almacenada, $id]
            );
        }

        csmEjecutar(
            "UPDATE users
             SET failed_attempts = 0,
                 locked_until = NULL
             WHERE id = ?",
            [$id]
        );

        if (!$db->commit()) {
            throw new RuntimeException('No fue posible validar el acceso.');
        }

        $transaccion = false;

        return [
            'code' => 200,
            'id' => $id,
            'huella' => csmJwt()->huellaUsuario(
                $id,
                $almacenada
            )
        ];

    } finally {
        if ($transaccion) {
            $db->rollback();
        }
    }
}

// VALIDAR SOLICITUD

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    csmResponder(405, 'Método no permitido.');
}

$action = is_string($_POST['action'] ?? null)
    ? trim($_POST['action']) : '';

try {

    switch ($action) {

        case 'solicitarRecuperacion':
        case 'verificarCodigoRecuperacion':
        case 'restablecerPassword':

            $recuperacion = new recuperacion();

            $recuperacion->procesarAccion($action);

            break;

        case 'estado':

            if (csmSesionActiva()) {
                csmResponder(
                    200,
                    'Sesión activa.',
                    csmDatosSesion()
                );
            }

            $pendiente = csmAccesoPendiente();

            if ($pendiente) {
                csmResponder(
                    200,
                    'Selecciona una sucursal.',
                    [
                        'autenticado' => false,
                        'requiere_sucursal' => true,
                        'sucursales' => csmOpcionesSucursales(
                            $pendiente['sucursales']
                        ),
                        'csrf' => csmJwt()->csrfSesion(
                            $pendiente['datos']['jti']
                        )
                    ]
                );
            }

            if (isset($_COOKIE[CSM_COOKIE_TOKEN])) {
                csmBorrarCookie(CSM_COOKIE_TOKEN);
            }

            csmResponder(
                200,
                'Sin sesión activa.',
                [
                    'autenticado' => false,
                    'requiere_sucursal' => false,
                    'csrf' => csmCsrfLogin()
                ]
            );
            break;

        case 'entrar':

            if (!csmCsrfCoincide(csmLeerCookie('csmLoginCsrf'))) {
                csmResponder(
                    403,
                    'Actualiza la página e inténtalo nuevamente.'
                );
            }

            $correo = is_string($_POST['correo'] ?? null)
                ? strtolower(trim($_POST['correo'])) : '';

            $clave = is_string($_POST['clave'] ?? null)
                ? $_POST['clave'] : '';

            if (
                strlen($correo) > 190 ||
                !filter_var($correo, FILTER_VALIDATE_EMAIL) ||
                $clave === '' ||
                strlen($clave) > 72 ||
                str_contains($clave, "\0")
            ) {
                csmResponder(
                    401,
                    'Correo o contraseña incorrectos.'
                );
            }

            $usuario = validarCredenciales($correo, $clave);

            if ($usuario['code'] !== 200) {
                csmResponder(
                    $usuario['code'],
                    $usuario['answer']
                );
            }

            $sucursales = csmSucursales($usuario['id']);

            if (!$sucursales) {
                csmResponder(
                    403,
                    'No tienes sucursales autorizadas. Contacta al administrador.'
                );
            }

            $huella = csmJwt()->huellaUsuario(
                (int)$sucursales[0]['usuario_id'],
                (string)$sucursales[0]['password_hash']
            );

            if (!hash_equals($huella, $usuario['huella'])) {
                csmResponder(
                    401,
                    'Las credenciales han cambiado. Inicia sesión nuevamente.'
                );
            }

            $habilitadas = array_values(array_filter(
                $sucursales,
                'csmSucursalHabilitada'
            ));

            if (!$habilitadas) {
                csmResponder(
                    403,
                    'Tus sucursales todavía no están habilitadas para operar.'
                );
            }

            $flujoSucursales = ($_POST['flujo_sucursales'] ?? '') === '1';

            if (
                count($sucursales) === 1 ||
                (!$flujoSucursales && count($habilitadas) === 1)
            ) {
                csmResponder(
                    200,
                    'Bienvenido a SM Corp.',
                    csmCrearSesion($habilitadas[0])
                );
            }

            csmResponder(
                200,
                'Selecciona la sucursal donde vas a trabajar.',
                csmCrearAccesoPendiente($sucursales)
            );
            break;

        case 'seleccionarSucursal':

            $pendiente = csmAccesoPendiente();

            if (!$pendiente) {
                csmResponder(
                    401,
                    'El acceso ha expirado. Inicia sesión nuevamente.'
                );
            }

            if (!csmCsrfCoincide(
                csmJwt()->csrfSesion($pendiente['datos']['jti'])
            )) {
                csmResponder(403, 'Solicitud no autorizada.');
            }

            $corp_id = is_string($_POST['corp_id'] ?? null)
                ? trim($_POST['corp_id']) : '';

            $sucursal = csmBuscarSucursal(
                $pendiente['sucursales'],
                $corp_id
            );

            if (
                !$sucursal ||
                !csmSucursalHabilitada($sucursal)
            ) {
                csmResponder(
                    403,
                    'No tienes acceso operativo a esta sucursal.'
                );
            }

            csmResponder(
                200,
                'Bienvenido a SM Corp.',
                csmCrearSesion($sucursal)
            );
            break;

        case 'cancelarAcceso':

            $pendiente = csmAccesoPendiente();

            if (!$pendiente) {
                csmResponder(401, 'El acceso ya no está disponible.');
            }

            if (!csmCsrfCoincide(
                csmJwt()->csrfSesion($pendiente['datos']['jti'])
            )) {
                csmResponder(403, 'Solicitud no autorizada.');
            }

            csmBorrarCookie(CSM_COOKIE_TOKEN);
            csmBorrarCookie('csmLoginCsrf');

            csmResponder(
                200,
                'Acceso cancelado.',
                [
                    'autenticado' => false,
                    'csrf' => csmCsrfLogin()
                ]
            );
            break;

        case 'salir':

            $activa = csmSesionActiva();

            if ($activa && !csmTokenValido()) {
                csmResponder(403, 'Solicitud no autorizada.');
            }

            if (!$activa) {
                $pendiente = csmAccesoPendiente();

                if (
                    $pendiente &&
                    !csmCsrfCoincide(
                        csmJwt()->csrfSesion($pendiente['datos']['jti'])
                    )
                ) {
                    csmResponder(403, 'Solicitud no autorizada.');
                }
            }

            csmCerrarSesion();

            csmResponder(200, 'Sesión cerrada correctamente.');
            break;

        default:

            csmResponder(400, 'Acción no válida.');
            break;
    }

} catch (Throwable $e) {
    error_log('SM Corp login: ' . $e->getMessage());

    csmResponder(
        500,
        'No fue posible procesar el acceso.'
    );
}