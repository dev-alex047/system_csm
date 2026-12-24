<?php

require_once __DIR__ . '/jwtsl.php';
require_once __DIR__ . '/conexion.php';

define('CSM_CORP_ID', '1');
define('CSM_COOKIE_TOKEN', 'tokenColaborador');
define('CSM_COOKIE_PATH', '/control_contable/php/login.php');
define('CSM_COOKIE_PATH_LEGACY', '/control_contable/');
define('CSM_SESIONES_ANTERIORES', false);

// CONEXIÓN Y JWT

function csmJwt(): jwtsl {
    static $jwt = null;

    if ($jwt === null) {
        $jwt = new jwtsl();
    }

    return $jwt;
}

function csmDb(): mysqli {
    static $db = null;

    if ($db === null) {
        $conexion = new conexion();
        $db = $conexion->getConnection();

        if (!$db || $db->connect_error) {
            throw new RuntimeException('Sin conexión con MySQL.');
        }

        if (!$db->set_charset('utf8mb4')) {
            throw new RuntimeException('No fue posible configurar la conexión.');
        }
    }

    return $db;
}

function csmConsulta(string $sql, array $params = []): mysqli_stmt {
    $stmt = csmDb()->prepare($sql);

    if (!$stmt) {
        throw new RuntimeException('No fue posible preparar la consulta.');
    }

    try {
        if (!$stmt->execute($params)) {
            throw new RuntimeException('No fue posible ejecutar la consulta.');
        }

        return $stmt;

    } catch (Throwable $e) {
        $stmt->close();
        throw $e;
    }
}

function csmFilas(string $sql, array $params = []): array {
    $stmt = csmConsulta($sql, $params);

    try {
        $resultado = $stmt->get_result();

        if (!$resultado) {
            throw new RuntimeException('No fue posible obtener los resultados.');
        }

        return $resultado->fetch_all(MYSQLI_ASSOC);

    } finally {
        $stmt->close();
    }
}

function csmEjecutar(string $sql, array $params = []): void {
    $stmt = csmConsulta($sql, $params);
    $stmt->close();
}

// ADMINISTRACIÓN DE COOKIES

function csmLeerCookie(string $nombre): string {
    return is_string($_COOKIE[$nombre] ?? null)
        ? $_COOKIE[$nombre] : '';
}

function csmGuardarCookie(
    string $nombre,
    string $valor,
    int $expiracion
): void {
    $ruta = $nombre === 'CSMSESSID'
        ? CSM_COOKIE_PATH_LEGACY
        : CSM_COOKIE_PATH;

    if (!setcookie($nombre, $valor, [
        'expires' => $expiracion,
        'path' => $ruta,
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict'
    ])) {
        throw new RuntimeException('No fue posible guardar la cookie.');
    }

    $_COOKIE[$nombre] = $valor;
}

function csmBorrarCookie(string $nombre): void {
    csmGuardarCookie($nombre, '', time() - 3600);
    unset($_COOKIE[$nombre]);
}

// SUCURSALES AUTORIZADAS

function csmSucursales(int $usuarioId): array {
    return csmFilas(
        "SELECT
            u.id AS usuario_id,
            u.corp_id AS corp_origen_id,
            u.username,
            u.name,
            u.role_id,
            u.password_hash,
            m.corp_id AS corp_matriz_id,
c.corp_id AS sucursal_id,
c.nombre AS sucursal_nombre,
c.ambiente AS sucursal_ambiente,
            CASE
                WHEN c.corp_id = m.corp_id THEN 1
                ELSE 0
            END AS es_matriz

         FROM users u

         INNER JOIN corporativos o
             ON o.corp_id = u.corp_id
            AND o.id = 1

         INNER JOIN corporativos m
             ON m.corp_id = COALESCE(
                 NULLIF(o.corp_padre_id, ''),
                 o.corp_id
             )
            AND m.id = 1

         INNER JOIN corporativos c
             ON (
                 c.corp_id = m.corp_id
                 OR c.corp_padre_id = m.corp_id
             )
            AND c.id = 1

         WHERE u.id = ?
           AND u.is_active = 1
           AND o.activo = 1
           AND o.eliminado = 0
           AND m.activo = 1
           AND m.eliminado = 0
           AND COALESCE(m.corp_padre_id, '') = ''
           AND c.activo = 1
           AND c.eliminado = 0
           AND (
               c.corp_id = u.corp_id

               OR (
                   u.role_id = 1
                   AND u.corp_id = m.corp_id
                   AND u.acceso_todas_sucursales = 1
               )

               OR (
                   JSON_TYPE(u.sucursales_adicionales) = 'ARRAY'
                   AND JSON_CONTAINS(
                       u.sucursales_adicionales,
                       JSON_QUOTE(c.corp_id)
                   ) = 1
               )
           )

         ORDER BY es_matriz DESC, c.nombre ASC",
        [$usuarioId]
    );
}

function csmSucursalHabilitada(array $sucursal): bool {
    $matriz = (string)($sucursal['corp_matriz_id'] ?? '');
    $operativo = (string)($sucursal['sucursal_id'] ?? '');
    $ambiente = (string)($sucursal['sucursal_ambiente'] ?? '');

    if ($matriz === '' || $operativo !== $matriz) {
        return false;
    }

    if ($matriz === CSM_CORP_ID) {
        return true;
    }

    static $base = null;

    if ($base === null) {
        $base = csmFilas(
            "SELECT DATABASE() AS base"
        )[0]['base'] ?? '';
    }

    return $ambiente === 'PRUEBAS' &&
        $base === 'inventario_pruebas';
}

function csmBuscarSucursal(array $sucursales, string $id): ?array {
    foreach ($sucursales as $sucursal) {
        if ((string)$sucursal['sucursal_id'] === $id) {
            return $sucursal;
        }
    }

    return null;
}

function csmOpcionesSucursales(array $sucursales): array {
    return array_map(static function($sucursal) {
        return [
            'corp_id' => (string)$sucursal['sucursal_id'],
            'nombre' => (string)$sucursal['sucursal_nombre'],
            'es_matriz' => (int)$sucursal['es_matriz'] === 1,
            'habilitada' => csmSucursalHabilitada($sucursal)
        ];
    }, $sucursales);
}

// VALIDACIÓN DEL JWT

function csmValidarColaborador(string $token): ?array {
    $datos = csmJwt()->decryptColaborador($token);

    if (
        !$datos ||
        $datos['plataforma'] !== 'web' ||
        empty($datos['huella'])
    ) {
        return null;
    }

    $sucursales = csmSucursales(
        (int)$datos['colaborador_id']
    );

    if (!$sucursales) {
        return null;
    }

    $usuario = $sucursales[0];

    $huella = csmJwt()->huellaUsuario(
        (int)$usuario['usuario_id'],
        (string)$usuario['password_hash']
    );

    if (
        !hash_equals($huella, $datos['huella']) ||
        (string)$usuario['corp_matriz_id'] !== $datos['corp_id']
    ) {
        return null;
    }

    return [
        'datos' => $datos,
        'sucursales' => $sucursales
    ];
}

// CONTEXTO DE LA PETICIÓN

function csmContexto(
    array $sucursal,
    string $csrf,
    string $modo = 'jwt'
): void {
    $_SESSION = [
        'csm_user_id' => (int)$sucursal['usuario_id'],
        'csm_corp_id' => (string)$sucursal['sucursal_id'],
        'csm_corp_matriz_id' => (string)$sucursal['corp_matriz_id'],
        'csm_corp_origen_id' => (string)$sucursal['corp_origen_id'],
        'csm_sucursal' => (string)$sucursal['sucursal_nombre'],
        'csm_username' => (string)$sucursal['username'],
        'csm_nombre' => (string)$sucursal['name'],
        'csm_role_id' => (int)$sucursal['role_id'],
        'csm_actividad' => time(),
        'csm_csrf' => $csrf,
        'csm_modo_auth' => $modo
    ];
}

function csmDatosSesion(): array {
    $datos = [
        'autenticado' => true,
        'id' => (int)$_SESSION['csm_user_id'],
        'corp_id' => (string)$_SESSION['csm_corp_id'],
        'corp_matriz_id' => (string)$_SESSION['csm_corp_matriz_id'],
        'sucursal' => (string)$_SESSION['csm_sucursal'],
        'nombre' => (string)$_SESSION['csm_nombre'],
        'username' => (string)$_SESSION['csm_username'],
        'role_id' => (int)$_SESSION['csm_role_id'],
        'csrf' => (string)$_SESSION['csm_csrf'],
        'modo_auth' => (string)$_SESSION['csm_modo_auth']
    ];

    if ($_SESSION['csm_modo_auth'] === 'jwt') {
        $datos['tokenColaborador'] = csmLeerCookie(CSM_COOKIE_TOKEN);
    }

    return $datos;
}

// CREAR SESIÓN JWT

function csmCrearSesion(array $sucursal): array {
    if (!csmSucursalHabilitada($sucursal)) {
        throw new DomainException('Sucursal no habilitada para operar.');
    }

    $id = (int)$sucursal['usuario_id'];

    $huella = csmJwt()->huellaUsuario(
        $id,
        (string)$sucursal['password_hash']
    );

    $token = csmJwt()->encryptColaborador(
        (string)$sucursal['corp_matriz_id'],
        $id,
        (string)$sucursal['sucursal_id'],
        null,
        null,
        'web',
        $huella
    );

    $datos = csmJwt()->decryptColaborador($token);

    if (!$datos) {
        throw new RuntimeException('No fue posible generar el acceso.');
    }

    csmEjecutar(
        "UPDATE users
         SET last_login_at = NOW()
         WHERE corp_id = ?
           AND id = ?",
        [(string)$sucursal['corp_origen_id'], $id]
    );

    csmCerrarSesionAnterior();

    csmGuardarCookie(
        CSM_COOKIE_TOKEN,
        $token,
        $datos['exp']
    );

    csmBorrarCookie('csmLoginCsrf');

    csmContexto(
        $sucursal,
        csmJwt()->csrfSesion($datos['jti'])
    );

    return csmDatosSesion();
}

// SELECCIÓN DE SUCURSAL

function csmCrearAccesoPendiente(array $sucursales): array {
    $usuario = $sucursales[0];

    $huella = csmJwt()->huellaUsuario(
        (int)$usuario['usuario_id'],
        (string)$usuario['password_hash']
    );

    $token = csmJwt()->encryptColaborador(
        (string)$usuario['corp_matriz_id'],
        (int)$usuario['usuario_id'],
        null,
        null,
        null,
        'web',
        $huella
    );

    $datos = csmJwt()->decryptColaborador($token);

    if (!$datos) {
        throw new RuntimeException('No fue posible preparar el acceso.');
    }

    csmCerrarSesionAnterior();

    csmGuardarCookie(
        CSM_COOKIE_TOKEN,
        $token,
        $datos['exp']
    );

    csmBorrarCookie('csmLoginCsrf');

    return [
        'autenticado' => false,
        'requiere_sucursal' => true,
        'sucursales' => csmOpcionesSucursales($sucursales),
        'csrf' => csmJwt()->csrfSesion($datos['jti'])
    ];
}

function csmAccesoPendiente(): ?array {
    $token = csmLeerCookie(CSM_COOKIE_TOKEN);
    $acceso = csmValidarColaborador($token);

    if (
        !$acceso ||
        $acceso['datos']['sucursal_id'] !== null
    ) {
        return null;
    }

    return $acceso;
}

// PROTECCIÓN CSRF

function csmCsrfLogin(): string {
    $csrf = csmLeerCookie('csmLoginCsrf');

    if (!preg_match('/\A[a-f0-9]{64}\z/', $csrf)) {
        $csrf = bin2hex(random_bytes(32));

        csmGuardarCookie(
            'csmLoginCsrf',
            $csrf,
            time() + 900
        );
    }

    return $csrf;
}

function csmCsrfCoincide(string $esperado): bool {
    $recibido = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

    return $esperado !== '' &&
        hash_equals($esperado, $recibido);
}

function csmTokenValido(): bool {
    return csmCsrfCoincide(
        (string)($_SESSION['csm_csrf'] ?? '')
    );
}

// COMPATIBILIDAD TEMPORAL CON SESIONES ANTERIORES

function csmAbrirSesionAnterior(bool $soloLectura = true): bool {
    if (!CSM_SESIONES_ANTERIORES) {
        return false;
    }

    $id = csmLeerCookie('CSMSESSID');

    if (!preg_match('/\A[a-zA-Z0-9,-]{16,256}\z/', $id)) {
        return false;
    }

    session_name('CSMSESSID');
    session_id($id);

    return session_start([
        'use_strict_mode' => 1,
        'use_cookies' => 0,
        'use_trans_sid' => 0,
        'gc_maxlifetime' => 2592000,
        'read_and_close' => $soloLectura
    ]);
}

function csmSesionAnterior(): bool {
    if (!csmAbrirSesionAnterior()) {
        return false;
    }

    $id = (int)($_SESSION['csm_user_id'] ?? 0);
    $csrf = (string)($_SESSION['csm_csrf'] ?? '');

    $_SESSION = [];

    if ($id <= 0 || $csrf === '') {
        return false;
    }

    $sucursal = csmBuscarSucursal(
        csmSucursales($id),
        CSM_CORP_ID
    );

    if (!$sucursal || !csmSucursalHabilitada($sucursal)) {
        return false;
    }

    csmContexto($sucursal, $csrf, 'php');

    return true;
}

function csmCerrarSesionAnterior(): void {
    if (csmAbrirSesionAnterior(false)) {
        $_SESSION = [];
        session_destroy();
    }

    if (isset($_COOKIE['CSMSESSID'])) {
        csmBorrarCookie('CSMSESSID');
    }
}

// VALIDAR SESIÓN ACTIVA

function csmSesionActiva(
    bool $api = false,
    ?string $tokenColaborador = null
): bool {
    $_SESSION = [];

    if ($api) {

        // RECIBIR EL JWT DESDE EL CONSTRUCTOR DE CONSULTAS

        if ($tokenColaborador === null) {

            if (!array_key_exists('tokenColaborador', $_POST)) {
                return csmSesionAnterior();
            }

            $tokenColaborador = is_string($_POST['tokenColaborador'])
                ? $_POST['tokenColaborador'] : '';
        }

        $token = $tokenColaborador;

    } else {

        // RECUPERAR EL ACCESO DESDE LA COOKIE DEL LOGIN

        if (!isset($_COOKIE[CSM_COOKIE_TOKEN])) {
            return csmSesionAnterior();
        }

        $token = csmLeerCookie(CSM_COOKIE_TOKEN);
    }

    $acceso = csmValidarColaborador($token);

    if (!$acceso) {
        return false;
    }

    $datos = $acceso['datos'];

    if ($datos['sucursal_id'] === null) {
        return false;
    }

    $sucursal = csmBuscarSucursal(
        $acceso['sucursales'],
        $datos['sucursal_id']
    );

    if (
        !$sucursal ||
        !csmSucursalHabilitada($sucursal)
    ) {
        return false;
    }

    csmContexto(
        $sucursal,
        csmJwt()->csrfSesion($datos['jti'])
    );

    return true;
}

// CERRAR SESIÓN

function csmCerrarSesion(): void {
    csmCerrarSesionAnterior();

    csmBorrarCookie(CSM_COOKIE_TOKEN);
    csmBorrarCookie('csmLoginCsrf');

    $_SESSION = [];
}

// RESPUESTAS JSON

function csmResponder(
    int $codigo,
    string $mensaje,
    ?array $resultados = null
): never {
    http_response_code($codigo);

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');

    $json = [
        'status' => $codigo < 400
            ? 'ok'
            : ($codigo < 500 ? 'warning' : 'error'),
        'answer' => $mensaje,
        'code' => $codigo
    ];

    if ($resultados !== null) {
        $json['results'] = $resultados;
    }

    echo json_encode($json, JSON_UNESCAPED_UNICODE);
    exit;
}

// PROTEGER LAS OPERACIONES DEL SISTEMA

// PROTEGER LAS OPERACIONES DEL SISTEMA

function csmExigirSesion(?string $tokenColaborador = null): array {
    header('Cache-Control: no-store, private');

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        csmResponder(405, 'Método no permitido.');
    }

    try {
        if (!csmSesionActiva(true, $tokenColaborador)) {
            csmResponder(
                401,
                'Sesión expirada. Inicia sesión nuevamente.'
            );
        }

        if (!csmTokenValido()) {
            csmResponder(
                403,
                'Solicitud no autorizada.'
            );
        }

        // EVITAR QUE EL JWT LLEGUE A LAS OPERACIONES COMERCIALES

        unset($_POST['tokenColaborador']);

        return $_SESSION;

    } catch (Throwable $e) {
        error_log('SM Corp autenticación: ' . $e->getMessage());

        csmResponder(
            500,
            'No fue posible validar el acceso.'
        );
    }
}
