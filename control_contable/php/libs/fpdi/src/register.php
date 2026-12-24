<?php

use PHPMailer\PHPMailer\PHPMailer;

date_default_timezone_set('America/Mexico_City');

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/sesion.php';

function registroCampo(string $campo): string {
    return is_string($_POST[$campo] ?? null)
        ? $_POST[$campo] : '';
}

function registroIdValido(string $id): bool {
    return preg_match('/\A[a-f0-9]{64}\z/', $id) === 1;
}

function registroError(int $codigo, string $mensaje): never {
    throw new InvalidArgumentException($mensaje, $codigo);
}

function registroFila(string $sql, array $params = []): ?array {
    return csmFilas($sql, $params)[0] ?? null;
}

function registroEjecutar(string $sql, array $params = []): int {
    $stmt = csmConsulta($sql, $params);

    try {
        return $stmt->affected_rows;
    } finally {
        $stmt->close();
    }
}

function registroBloqueo(string $tablas, callable $operacion): mixed {
    $db = csmDb();

    if (!$db->query("LOCK TABLES " . $tablas)) {
        throw new RuntimeException('No fue posible bloquear las tablas.');
    }

    try {
        return $operacion();
    } finally {
        $db->query("UNLOCK TABLES");
    }
}

function registroOrigen(): array {
    $ip = filter_var(
        $_SERVER['REMOTE_ADDR'] ?? '',
        FILTER_VALIDATE_IP
    ) ?: null;

    $agente = is_string($_SERVER['HTTP_USER_AGENT'] ?? null)
        ? $_SERVER['HTTP_USER_AGENT'] : '';

    $dispositivo = substr(
        preg_replace('/[^\x20-\x7E]/', '', substr($agente, 0, 4096)),
        0,
        512
    );

    return [$ip, $dispositivo ?: null];
}

function registroGuardarCsrf(string $csrf): void {
    if (!setcookie('csmRegistroCsrf', $csrf, [
        'expires' => time() + 3600,
        'path' => '/control_contable/php/register.php',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict'
    ])) {
        throw new RuntimeException('No fue posible iniciar el registro.');
    }
}

function registroEstado(): array {
    $csrf = csmLeerCookie('csmRegistroCsrf');

    if (!registroIdValido($csrf)) {
        $csrf = bin2hex(random_bytes(32));
    }

    registroGuardarCsrf($csrf);

    return ['csrf' => $csrf];
}

function registroValidarCsrf(): string {
    $csrf = csmLeerCookie('csmRegistroCsrf');

    if (
        !registroIdValido($csrf) ||
        !csmCsrfCoincide($csrf)
    ) {
        registroError(403, 'Actualiza la página e intenta nuevamente.');
    }

    registroGuardarCsrf($csrf);

    return hash('sha256', $csrf);
}

function registroCodigo(string $id): string {
    $clave = csmEnv('CSM_REGISTRO_CLAVE');

    if (!registroIdValido($clave)) {
        throw new RuntimeException('Clave de registro inválida.');
    }

    for ($i = 0; ; $i++) {
        $firma = hash_hmac(
            'sha256',
            'registro:codigo:' . $id . ':' . $i,
            hex2bin($clave)
        );

        $valor = (int)hexdec(substr($firma, 0, 7));

        if ($valor < 268000000) {
            return str_pad(
                (string)($valor % 1000000),
                6,
                '0',
                STR_PAD_LEFT
            );
        }
    }
}

function registroDatos(): array {
    $empresa = trim(registroCampo('empresa'));
    $nombre = trim(registroCampo('nombre'));
    $apellidos = trim(registroCampo('apellidos'));
    $correo = strtolower(trim(registroCampo('correo')));
    $pais = registroCampo('pais');
    $lada = registroCampo('lada');

    $whatsapp = preg_replace(
        '/[\s()-]/',
        '',
        registroCampo('whatsapp')
    );

    foreach ([
        [$empresa, 120],
        [$nombre, 100],
        [$apellidos, 150],
        [$nombre . ' ' . $apellidos, 170]
    ] as [$texto, $limite]) {
        if (
            $texto === '' ||
            !preg_match('//u', $texto) ||
            preg_match_all('/./us', $texto) > $limite ||
            preg_match('/[\x00-\x1F\x7F]/', $texto)
        ) {
            registroError(422, 'Verifica los nombres ingresados.');
        }
    }

    if (
        strlen($correo) > 150 ||
        !filter_var($correo, FILTER_VALIDATE_EMAIL)
    ) {
        registroError(422, 'Introduce un correo electrónico válido.');
    }

    if ($pais !== 'MX') {
        registroError(422, 'Selecciona un país disponible.');
    }

    if (
        !in_array($lada, [
            '+52', '+1', '+54', '+591', '+55',
            '+56', '+57', '+506', '+51', '+593', '+34'
        ], true) ||
        !preg_match('/\A[0-9]{7,12}\z/', $whatsapp) ||
        (
            in_array($lada, ['+52', '+1'], true) &&
            strlen($whatsapp) !== 10
        ) ||
        strlen($lada . $whatsapp) > 16
    ) {
        registroError(422, 'Introduce un número de WhatsApp válido.');
    }

    $modelos = json_decode(registroCampo('modelos'), true);

    $permitidos = [
        'MOSTRADOR',
        'SERVICIOS',
        'DISTRIBUCION',
        'PRODUCCION',
        'ECOMMERCE',
        'ARRENDAMIENTO',
        'SUSCRIPCION',
        'AGENCIA',
        'PRESTAMOS',
        'EXTRACCION',
        'OTRO'
    ];

    if (
        !is_array($modelos) ||
        !array_is_list($modelos) ||
        !$modelos ||
        count($modelos) > count($permitidos)
    ) {
        registroError(422, 'Selecciona los modelos de negocio.');
    }

    foreach ($modelos as $modelo) {
        if (!in_array($modelo, $permitidos, true)) {
            registroError(422, 'Modelo de negocio no válido.');
        }
    }

    if (registroCampo('autorizacion') !== '1') {
        registroError(422, 'Confirma tu autorización para registrar la empresa.');
    }

    return [
        'empresa' => $empresa,
        'nombre' => $nombre,
        'apellidos' => $apellidos,
        'correo' => $correo,
        'pais' => $pais,
        'whatsapp' => $lada . $whatsapp,
        'modelos' => array_values(array_unique($modelos)),
        'autorizacion' => true,
        'autorizacion_fecha' => gmdate('Y-m-d H:i:s')
    ];
}

function solicitarRegistroEmpresa(): array {
    $csrf = registroValidarCsrf();
    $datos = registroDatos();
    $id = bin2hex(random_bytes(32));

    [$ip, $dispositivo] = registroOrigen();

    registroBloqueo(
        'csm_registros_empresas WRITE, users READ',
        function() use ($csrf, $datos, $id, $ip, $dispositivo) {

            $limiteIp = registroFila(
                "SELECT COUNT(*) AS cantidad
                 FROM csm_registros_empresas
                 WHERE ip <=> ?
                   AND creado > UTC_TIMESTAMP() - INTERVAL 1 HOUR",
                [$ip]
            );

            $limiteCorreo = registroFila(
                "SELECT COUNT(*) AS cantidad,
                        COALESCE(
                            MAX(creado) > UTC_TIMESTAMP() - INTERVAL 60 SECOND,
                            0
                        ) AS reciente
                 FROM csm_registros_empresas
                 WHERE correo = ?
                   AND creado > UTC_TIMESTAMP() - INTERVAL 1 HOUR",
                [$datos['correo']]
            );

            if (
                (int)$limiteIp['cantidad'] >= 20 ||
                (int)$limiteCorreo['cantidad'] >= 3 ||
                (int)$limiteCorreo['reciente'] === 1
            ) {
                registroError(429, 'Espera un momento antes de solicitar otro código.');
            }

            $existente = registroFila(
                "SELECT id FROM users WHERE email = ? LIMIT 1",
                [$datos['correo']]
            );

            csmEjecutar(
                "INSERT INTO csm_registros_empresas (
                    id, correo, datos, ip, dispositivo,
                    csrf_hash, correo_estado, correo_proximo,
                    creado, expira
                 ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?,
                    UTC_TIMESTAMP(), UTC_TIMESTAMP(),
                    UTC_TIMESTAMP() + INTERVAL 10 MINUTE
                 )",
                [
                    $id,
                    $datos['correo'],
                    json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    $ip,
                    $dispositivo,
                    $csrf,
                    $existente ? 3 : 0
                ]
            );
        }
    );

    return [
        'solicitud' => $id,
        'vigencia' => 600,
        'reenviar_en' => 60
    ];
}

function verificarCodigoRegistro(): array {
    $csrf = registroValidarCsrf();
    $id = registroCampo('solicitud');
    $codigo = registroCampo('codigo');

    if (
        !registroIdValido($id) ||
        !preg_match('/\A[0-9]{6}\z/', $codigo)
    ) {
        registroError(422, 'Introduce un código de seis dígitos.');
    }

    return registroBloqueo(
        'csm_registros_empresas WRITE',
        function() use ($csrf, $id, $codigo) {

            $solicitud = registroFila(
                "SELECT *,
                        expira > UTC_TIMESTAMP() AS vigente
                 FROM csm_registros_empresas
                 WHERE id = ?",
                [$id]
            );

            if (
                !$solicitud ||
                !hash_equals($solicitud['csrf_hash'], $csrf) ||
                $solicitud['utilizado'] !== null ||
                $solicitud['verificado'] !== null ||
                (int)$solicitud['vigente'] !== 1 ||
                (int)$solicitud['intentos'] >= 5
            ) {
                registroError(410, 'La solicitud no está disponible. Solicita otro código.');
            }

            if ((int)$solicitud['correo_estado'] !== 1) {
                registroError(422, 'El código no está disponible. Revisa tu correo o solicita otro.');
            }

            if (!hash_equals(registroCodigo($id), $codigo)) {

                csmEjecutar(
                    "UPDATE csm_registros_empresas
                     SET intentos = intentos + 1,
                         ultimo_intento = UTC_TIMESTAMP()
                     WHERE id = ?",
                    [$id]
                );

                registroError(422, 'El código de seguridad no es correcto.');
            }

            $ticket = bin2hex(random_bytes(32));

            [$ip, $dispositivo] = registroOrigen();

            csmEjecutar(
                "UPDATE csm_registros_empresas
                 SET ticket_hash = ?,
                     ticket_expira = UTC_TIMESTAMP() + INTERVAL 20 MINUTE,
                     verificado = UTC_TIMESTAMP(),
                     ip_verificacion = ?,
                     dispositivo_verificacion = ?
                 WHERE id = ?",
                [
                    hash('sha256', $ticket),
                    $ip,
                    $dispositivo,
                    $id
                ]
            );

            return [
                'ticket' => $ticket,
                'vigencia' => 1200
            ];
        }
    );
}

function registroNuevoCorpId(): string {
    for ($i = 0; $i < 20; $i++) {
        $corp = (string)random_int(100000000, 999999999);

        $existente = registroFila(
            "SELECT corp_id
             FROM corporativos
             WHERE corp_id = ?
             LIMIT 1",
            [$corp]
        );

        $reservado = registroFila(
            "SELECT id
             FROM csm_registros_empresas
             WHERE corp_id = ?
             LIMIT 1",
            [$corp]
        );

        $usuario = registroFila(
            "SELECT id
             FROM users
             WHERE username = ?
             LIMIT 1",
            ['admin_' . $corp]
        );

        if (!$existente && !$reservado && !$usuario) {
            return $corp;
        }
    }

    throw new RuntimeException('No fue posible generar el corporativo.');
}

function registroAutorizado(
    string $id,
    string $csrf,
    string $ticket
): array {
    $solicitud = registroFila(
        "SELECT *,
                ticket_expira > UTC_TIMESTAMP() AS vigente
         FROM csm_registros_empresas
         WHERE id = ?",
        [$id]
    );

    if (
        !$solicitud ||
        !hash_equals($solicitud['csrf_hash'], $csrf) ||
        $solicitud['verificado'] === null ||
        $solicitud['ticket_hash'] === null ||
        (int)$solicitud['vigente'] !== 1 ||
        !hash_equals(
            $solicitud['ticket_hash'],
            hash('sha256', $ticket)
        )
    ) {
        registroError(410, 'La autorización ha expirado. Solicita otro código.');
    }

    return $solicitud;
}

function confirmarRegistroEmpresa(): array {
    $csrf = registroValidarCsrf();
    $id = registroCampo('solicitud');
    $ticket = registroCampo('ticket');
    $clave = registroCampo('clave');
    $confirmacion = registroCampo('confirmacion');

    if (
        !registroIdValido($id) ||
        !registroIdValido($ticket)
    ) {
        registroError(422, 'Autorización no válida.');
    }

    if (
        $clave === '' ||
        strlen($clave) > 72 ||
        str_contains($clave, "\0") ||
        !preg_match('//u', $clave)
    ) {
        registroError(422, 'Introduce una contraseña válida.');
    }

    if ($clave !== $confirmacion) {
        registroError(422, 'Las contraseñas no coinciden.');
    }

    $previa = registroAutorizado($id, $csrf, $ticket);

    if ($previa['utilizado'] !== null) {
        return ['corp_id' => $previa['corp_id']];
    }

    $passwordHash = password_hash(
        $clave,
        PASSWORD_BCRYPT,
        ['cost' => 12]
    );

    return registroBloqueo(
        'csm_registros_empresas WRITE, corporativos WRITE,
         users WRITE, colaboradores WRITE, almacenes WRITE,
         cash_registers WRITE, roles READ',

        function() use ($id, $csrf, $ticket, $passwordHash) {

            $solicitud = registroAutorizado($id, $csrf, $ticket);

            if ($solicitud['utilizado'] !== null) {
                return ['corp_id' => $solicitud['corp_id']];
            }

            $datos = json_decode(
                $solicitud['datos'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $corp = (string)($solicitud['corp_id'] ?? '');

            $usuario = registroFila(
                "SELECT id, corp_id, username, role_id
                 FROM users
                 WHERE email = ?
                 LIMIT 1",
                [$solicitud['correo']]
            );

            if (
                $usuario &&
                ($corp === '' || $usuario['corp_id'] !== $corp)
            ) {
                registroError(409, 'No fue posible registrar el correo. Intenta iniciar sesión.');
            }

            if (!registroFila("SELECT id FROM roles WHERE id = 1")) {
                throw new RuntimeException('No existe el rol de administrador.');
            }

            if ($corp === '') {
                $corp = registroNuevoCorpId();

                csmEjecutar(
                    "UPDATE csm_registros_empresas
                     SET corp_id = ?,
                         inicio_alta = UTC_TIMESTAMP()
                     WHERE id = ?",
                    [$corp, $id]
                );
            }

            [$ip, $dispositivo] = registroOrigen();

            $empresa = registroFila(
                "SELECT configuracion, activo, eliminado, ambiente
                 FROM corporativos
                 WHERE corp_id = ? AND id = 1",
                [$corp]
            );

            if (!$empresa) {

                $configuracion = json_encode([
                    'registro_id' => $id,
                    'modelos_negocio' => $datos['modelos'],
                    'autorizacion_fecha' => $datos['autorizacion_fecha']
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

                csmEjecutar(
                    "INSERT INTO corporativos (
                        corp_id, id, clave_acceso, nombre,
                        correo, whatsapp, pais, configuracion,
                        ambiente, activo, eliminado,
                        fecha_alta, ip_alta, origen_alta
                     ) VALUES (
                        ?, 1, ?, ?, ?, ?, ?, ?,
                        'PRUEBAS', 0, 0, NOW(), ?, 'WEB'
                     )",
                    [
                        $corp,
                        bin2hex(random_bytes(32)),
                        $datos['empresa'],
                        $solicitud['correo'],
                        $datos['whatsapp'],
                        $datos['pais'],
                        $configuracion,
                        $ip
                    ]
                );

            } else {

                $config = json_decode(
                    $empresa['configuracion'] ?? '',
                    true
                );

                if (
                    ($config['registro_id'] ?? '') !== $id ||
                    $empresa['ambiente'] !== 'PRUEBAS' ||
                    (int)$empresa['eliminado'] !== 0
                ) {
                    throw new RuntimeException('Conflicto de corporativo.');
                }

                if ((int)$empresa['activo'] === 1) {
                    if (!$usuario || (int)$usuario['role_id'] !== 1) {
                        throw new RuntimeException('Alta incompleta.');
                    }

                    csmEjecutar(
                        "UPDATE csm_registros_empresas
                         SET usuario_id = ?, utilizado = UTC_TIMESTAMP()
                         WHERE id = ?",
                        [(int)$usuario['id'], $id]
                    );

                    return ['corp_id' => $corp];
                }
            }

            $username = 'admin_' . $corp;

            if (!$usuario) {

                csmEjecutar(
                    "INSERT INTO users (
                        corp_id, username, email, name,
                        password_hash, role_id,
                        acceso_todas_sucursales, is_active
                     ) VALUES (?, ?, ?, ?, ?, 1, 1, 0)",
                    [
                        $corp,
                        $username,
                        $solicitud['correo'],
                        $datos['nombre'] . ' ' . $datos['apellidos'],
                        $passwordHash
                    ]
                );

                $usuario = registroFila(
                    "SELECT id, username, role_id
                     FROM users
                     WHERE corp_id = ? AND username = ?",
                    [$corp, $username]
                );
            }

            if (
                !$usuario ||
                $usuario['username'] !== $username ||
                (int)$usuario['role_id'] !== 1
            ) {
                throw new RuntimeException('Conflicto de administrador.');
            }

            $usuarioId = (int)$usuario['id'];

            csmEjecutar(
                "UPDATE users
                 SET password_hash = ?, is_active = 0
                 WHERE corp_id = ? AND id = ?",
                [$passwordHash, $corp, $usuarioId]
            );

            if (!registroFila(
                "SELECT id FROM colaboradores
                 WHERE corp_id = ? AND usuario_id = ?",
                [$corp, $usuarioId]
            )) {
                csmEjecutar(
                    "INSERT INTO colaboradores (
                        corp_id, usuario_id, nombre, apellidos,
                        correo, movil, cargo, fecha_ingreso
                     ) VALUES (?, ?, ?, ?, ?, ?, 'Administrador', CURDATE())",
                    [
                        $corp,
                        $usuarioId,
                        $datos['nombre'],
                        $datos['apellidos'],
                        $solicitud['correo'],
                        $datos['whatsapp']
                    ]
                );
            }

            if (!registroFila(
                "SELECT id FROM almacenes
                 WHERE corp_id = ? AND principal = 1
                   AND activo = 1 AND eliminado = 0",
                [$corp]
            )) {
                csmEjecutar(
                    "INSERT INTO almacenes (
                        corp_id, nombre, principal, activo, eliminado
                     ) VALUES (?, 'Almacén principal', 1, 1, 0)",
                    [$corp]
                );
            }

            if (!registroFila(
                "SELECT id FROM cash_registers
                 WHERE corp_id = ? AND name = 'Caja general'",
                [$corp]
            )) {
                csmEjecutar(
                    "INSERT INTO cash_registers (
                        corp_id, name, kind, initial_balance,
                        current_balance, saldo_inicial, is_active
                     ) VALUES (?, 'Caja general', 'CASH', 0, 0, 0, 1)",
                    [$corp]
                );
            }

            csmEjecutar(
                "UPDATE users
                 SET is_active = 1
                 WHERE corp_id = ? AND id = ?",
                [$corp, $usuarioId]
            );

            csmEjecutar(
                "UPDATE corporativos
                 SET activo = 1
                 WHERE corp_id = ? AND id = 1",
                [$corp]
            );

            csmEjecutar(
                "UPDATE csm_registros_empresas
                 SET usuario_id = ?,
                     ip_alta = ?,
                     dispositivo_alta = ?,
                     utilizado = UTC_TIMESTAMP()
                 WHERE id = ?",
                [$usuarioId, $ip, $dispositivo, $id]
            );

            return ['corp_id' => $corp];
        }
    );
}

function enviarCorreoRegistro(string $correo, string $codigo): void {
    require_once '/var/www/system_csm/vendor/autoload.php';

    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host = 'smtp-relay.brevo.com';
    $mail->Port = 2525;
    $mail->SMTPAuth = true;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;

    $mail->Username = csmEnv('CSM_SMTP_USUARIO');
    $mail->Password = csmEnv('CSM_SMTP_PASSWORD');

    $mail->Timeout = 10;
    $mail->CharSet = 'UTF-8';

    $mail->setFrom(
        csmEnv('CSM_SMTP_REMITENTE'),
        'SM Corp'
    );

    $mail->addAddress($correo);
    $mail->isHTML(true);
    $mail->Subject = 'Confirma el registro de tu empresa | SM Corp';

    $mail->Body = '
        <div style="max-width:520px;margin:auto;font-family:Arial,sans-serif;
                    color:#252525;padding:30px;">
            <h2 style="color:#086B47;">SM Corp</h2>
            <h2>Confirma tu correo electrónico</h2>
            <p>Utiliza el siguiente código para continuar con el
               registro de tu empresa.</p>
            <div style="background:#F1F7F4;border-radius:12px;
                        text-align:center;padding:24px;margin:24px 0;
                        font-size:32px;letter-spacing:8px;font-weight:bold;
                        color:#086B47;">' . $codigo . '</div>
            <p>El código tiene una vigencia de 10 minutos desde que
               solicitaste el registro. No lo compartas con nadie.</p>
            <p style="color:#777;font-size:13px;">
                Si no solicitaste el registro, puedes ignorar este mensaje.
            </p>
        </div>';

    $mail->AltBody =
        'Tu código de registro de SM Corp es: ' . $codigo .
        '. No compartas este código con nadie.';

    $mail->send();
} 

function enviarPendientesRegistro(): void {
    $pendientes = csmFilas(
        "SELECT id, correo, correo_intentos
         FROM csm_registros_empresas
         WHERE correo_estado IN (0, 4)
           AND correo_proximo <= UTC_TIMESTAMP()
           AND expira > UTC_TIMESTAMP()
           AND correo_intentos < 3
         ORDER BY creado
         LIMIT 20"
    );

    foreach ($pendientes as $pendiente) {
        $intento = (int)$pendiente['correo_intentos'] + 1;

        $adquirido = registroEjecutar(
            "UPDATE csm_registros_empresas
             SET correo_estado = 4,
                 correo_intentos = correo_intentos + 1,
                 correo_proximo = UTC_TIMESTAMP() + INTERVAL 2 MINUTE
             WHERE id = ?
               AND correo_estado IN (0, 4)
               AND correo_proximo <= UTC_TIMESTAMP()
               AND expira > UTC_TIMESTAMP()
               AND correo_intentos = ?",
            [
                $pendiente['id'],
                (int)$pendiente['correo_intentos']
            ]
        );

        if ($adquirido !== 1) {
            continue;
        }

        try {

            enviarCorreoRegistro(
                $pendiente['correo'],
                registroCodigo($pendiente['id'])
            );

            csmEjecutar(
                "UPDATE csm_registros_empresas
                 SET correo_estado = 1,
                     correo_enviado = UTC_TIMESTAMP(),
                     correo_error = NULL
                 WHERE id = ?
                   AND correo_estado = 4
                   AND correo_intentos = ?",
                [$pendiente['id'], $intento]
            );

        } catch (Throwable $e) {

            error_log('SM Corp: error SMTP en registro empresarial.');

            csmEjecutar(
                "UPDATE csm_registros_empresas
                 SET correo_estado = ?,
                     correo_error = 'ERROR_SMTP',
                     correo_proximo = UTC_TIMESTAMP() + INTERVAL 1 MINUTE
                 WHERE id = ?
                   AND correo_estado = 4
                   AND correo_intentos = ?",
                [
                    $intento >= 3 ? 2 : 0,
                    $pendiente['id'],
                    $intento
                ]
            );
        }
    }

    csmEjecutar(
        "UPDATE csm_registros_empresas
         SET correo_estado = 2,
             correo_error = 'ENVIO_NO_COMPLETADO'
         WHERE correo_estado = 4
           AND correo_intentos >= 3
           AND correo_proximo <= UTC_TIMESTAMP()"
    );
}

try {

    $base = registroFila("SELECT DATABASE() AS base");

    if (
        csmEnv('CSM_REGISTRO_HABILITADO') !== '1' ||
        ($base['base'] ?? '') !== 'inventario_pruebas'
    ) {
        registroError(403, 'El registro empresarial no está habilitado.');
    }

    if (PHP_SAPI === 'cli') {

        if (($argv[1] ?? '') !== 'enviarPendientes') {
            exit(1);
        }

        enviarPendientesRegistro();
        exit(0);
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        csmResponder(405, 'Método no permitido.');
    }

    $action = trim(registroCampo('action'));

    switch ($action) {

        case 'estado':

            csmResponder(
                200,
                'Registro disponible.',
                registroEstado()
            );

            break;

        case 'solicitarRegistroEmpresa':

            csmResponder(
                200,
                'Si el correo está disponible, recibirás un código de seguridad.',
                solicitarRegistroEmpresa()
            );

            break;

        case 'verificarCodigoRegistro':

            csmResponder(
                200,
                'Correo verificado correctamente.',
                verificarCodigoRegistro()
            );

            break;

        case 'confirmarRegistroEmpresa':

            csmResponder(
                200,
                'Tu empresa ha sido registrada correctamente.',
                confirmarRegistroEmpresa()
            );

            break;

        default:

            csmResponder(400, 'Acción no válida.');
    }

} catch (InvalidArgumentException $e) {

    $codigo = $e->getCode();

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Registro no disponible.\n");
        exit(1);
    }

    csmResponder(
        $codigo >= 400 && $codigo < 500 ? $codigo : 422,
        $e->getMessage()
    );

} catch (Throwable $e) {

    error_log(
        'SM Corp registro empresarial: ' . get_class($e) .
        ' - Código ' . $e->getCode()
    );

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "No fue posible procesar los registros.\n");
        exit(1);
    }

    csmResponder(
        500,
        'No fue posible completar el registro. Intenta nuevamente.'
    );
}