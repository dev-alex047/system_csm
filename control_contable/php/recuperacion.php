<?php

use PHPMailer\PHPMailer\PHPMailer;

// IMPEDIR EL ACCESO WEB DIRECTO AL ARCHIVO.

$csmRecDirecto = realpath(
    $_SERVER['SCRIPT_FILENAME'] ?? ''
) === __FILE__;

if ($csmRecDirecto && PHP_SAPI !== 'cli') {

    http_response_code(404);
    exit;
}

require_once __DIR__ . '/sesion.php';

final class recuperacion {

    private ?array $config = null;

    // CONFIGURACIÓN DE SEGURIDAD Y SMTP

    private function config(): array {

        if ($this->config !== null) {

            return $this->config;
        }

        $datos = [
            'seguridad' => [
                'clave' => csmEnv('CSM_RECUPERACION_CLAVE')
            ],
            'smtp' => [
                'host' => 'TU_SERVIDOR_SMTP',
                'port' => 587,
                'seguridad' => 'tls',
                'usuario' => 'jav.gpt456@gmail.com',
                'password' => csmEnv('CSM_SMTP_PASSWORD'),
                'remitente' => 'TU_CORREO_REMITENTE',
                'nombre' => 'SM Corp | Corporativo San Martín'
            ]
        ];
        // VALIDAR CLAVE DE SEGURIDAD.

        $clave = $datos['seguridad']['clave'];

        if (!preg_match('/\A[a-f0-9]{64}\z/', $clave)) {

            throw new RuntimeException(
                'Configuración de seguridad inválida.'
            );
        }

        // VALIDAR CONFIGURACIÓN SMTP.

        $smtp = $datos['smtp'];

        foreach ([
            'host',
            'usuario',
            'password',
            'remitente',
            'nombre'
        ] as $campo) {

            if (
                !is_string($smtp[$campo] ?? null) ||
                $smtp[$campo] === ''
            ) {
                throw new RuntimeException(
                    'Configuración SMTP incompleta.'
                );
            }
        }

        if (
            $smtp['host'] === 'TU_SERVIDOR_SMTP' ||
            $smtp['password'] === 'TU_CONTRASEÑA_SMTP' ||
            !in_array($smtp['seguridad'], ['tls', 'ssl'], true) ||
            !filter_var($smtp['remitente'], FILTER_VALIDATE_EMAIL) ||
            !filter_var(
                $smtp['port'],
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1,
                        'max_range' => 65535
                    ]
                ]
            )
        ) {
            throw new RuntimeException(
                'Configuración SMTP inválida.'
            );
        }

        $this->config = $datos;

        return $this->config;
    }

    // GENERAR FIRMAS DE SEGURIDAD

    private function firma(string $valor): string {

        return hash_hmac(
            'sha256',
            $valor,
            hex2bin(
                $this->config()['seguridad']['clave']
            )
        );
    }

    // GENERAR CÓDIGO DE SEIS DÍGITOS

    private function codigo(string $id): string {

        for ($i = 0; ; $i++) {

            $valor = (int)hexdec(
                substr(
                    $this->firma(
                        'codigo:' . $id . ':' . $i
                    ),
                    0,
                    7
                )
            );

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

    // GENERAR HUELLA DE CREDENCIALES

    private function huella(
        int $usuarioId,
        string $passwordHash
    ): string {

        return $this->firma(
            'credencial:' .
            $usuarioId . ':' .
            $passwordHash
        );
    }

    // RECIBIR CAMPOS DE LA PETICIÓN

    private function campo(string $campo): string {

        return is_string($_POST[$campo] ?? null)
            ? $_POST[$campo]
            : '';
    }

    // VALIDAR IDENTIFICADORES

    private function idValido(string $valor): bool {

        return preg_match(
            '/\A[a-f0-9]{64}\z/',
            $valor
        ) === 1;
    }

    // VALIDAR PROTECCIÓN CSRF

    private function validarCsrf(): string {

        $csrf = csmLeerCookie('csmLoginCsrf');

        if (
            !$this->idValido($csrf) ||
            !csmCsrfCoincide($csrf)
        ) {
            csmResponder(
                403,
                'La solicitud ha expirado. Inténtalo nuevamente.'
            );
        }

        return $csrf;
    }

    // OBTENER IP Y DISPOSITIVO

    private function origen(): array {

        // DIRECCIÓN IP.

        $ip = filter_var(
            $_SERVER['REMOTE_ADDR'] ?? '',
            FILTER_VALIDATE_IP
        );

        $ip = $ip
            ? (inet_ntop(inet_pton($ip)) ?: null)
            : null;

        // INFORMACIÓN DEL DISPOSITIVO.

        $agente = is_string($_SERVER['HTTP_USER_AGENT'] ?? null)
            ? $_SERVER['HTTP_USER_AGENT']
            : '';

        $agente = trim(
            preg_replace(
                '/[^\x20-\x7E]/',
                '',
                substr($agente, 0, 4096)
            )
        );

        $dispositivo = $agente !== ''
            ? substr($agente, 0, 512)
            : null;

        return [
            'ip' => $ip,
            'dispositivo' => $dispositivo
        ];
    }

    // ADMINISTRAR TRANSACCIONES

    private function transaccion(
        callable $operacion
    ): mixed {

        $db = csmDb();

        if (!$db->begin_transaction()) {

            throw new RuntimeException(
                'No fue posible iniciar la operación.'
            );
        }

        try {

            $resultado = $operacion();

            if (!$db->commit()) {

                throw new RuntimeException(
                    'No fue posible confirmar la operación.'
                );
            }

            return $resultado;

        } catch (Throwable $e) {

            $db->rollback();

            throw $e;
        }
    }

    // CONTROLAR OPERACIONES CONCURRENTES

    private function conBloqueos(
        array $nombres,
        int $espera,
        callable $operacion
    ): mixed {

        $nombres = array_unique($nombres);

        sort($nombres, SORT_STRING);

        $adquiridos = [];

        try {

            foreach ($nombres as $nombre) {

                $fila = csmFilas(
                    "SELECT GET_LOCK(?, ?) AS adquirido",
                    [
                        $nombre,
                        $espera
                    ]
                )[0] ?? [];

                if ((int)($fila['adquirido'] ?? 0) !== 1) {

                    return false;
                }

                $adquiridos[] = $nombre;
            }

            return $operacion();

        } finally {

            foreach (array_reverse($adquiridos) as $nombre) {

                try {

                    csmFilas(
                        "SELECT RELEASE_LOCK(?)",
                        [$nombre]
                    );

                } catch (Throwable $e) {

                    error_log(
                        'SM Corp: error al liberar bloqueo de recuperación.'
                    );
                }
            }
        }
    }

    // RECUPERAR SOLICITUD

    private function solicitud(
        string $id,
        string $csrf
    ): ?array {

        $solicitud = csmFilas(
            "SELECT *,
                expira > UTC_TIMESTAMP() AS vigente
             FROM csm_password_resets
             WHERE id = ?
             FOR UPDATE",
            [$id]
        )[0] ?? null;

        if (
            !$solicitud ||
            !hash_equals(
                $solicitud['csrf_hash'],
                hash('sha256', $csrf)
            )
        ) {
            return null;
        }

        return $solicitud;
    }

    // COMPROBAR USUARIO Y CREDENCIALES

    private function usuarioVigente(
        array $solicitud,
        bool $bloquear = false
    ): bool {

        if (empty($solicitud['usuario_id'])) {

            return false;
        }

        $sql = "SELECT
                    id,
                    email,
                    password_hash,
                    is_active
                FROM users
                WHERE id = ?";

        if ($bloquear) {

            $sql .= " FOR UPDATE";
        }

        $usuario = csmFilas(
            $sql,
            [(int)$solicitud['usuario_id']]
        )[0] ?? null;

        if (
            !$usuario ||
            (int)$usuario['is_active'] !== 1
        ) {
            return false;
        }

        return hash_equals(
            (string)$solicitud['correo'],
            (string)$usuario['email']
        ) && hash_equals(
            $solicitud['huella_clave'],
            $this->huella(
                (int)$usuario['id'],
                (string)$usuario['password_hash']
            )
        );
    }

    // REGISTRAR SOLICITUD DE RECUPERACIÓN

    private function registrarSolicitud(
        string $id,
        string $csrf,
        ?array $usuario,
        string $correoClave,
        ?string $ip,
        ?string $dispositivo
    ): bool {

        // MÁXIMO 20 SOLICITUDES POR IP EN UNA HORA.

        $limiteIp = csmFilas(
            "SELECT COUNT(*) AS cantidad
             FROM csm_password_resets
             WHERE ip <=> ?
               AND creado > DATE_SUB(
                   UTC_TIMESTAMP(),
                   INTERVAL 1 HOUR
               )",
            [$ip]
        )[0];

        if ((int)$limiteIp['cantidad'] >= 20) {

            return false;
        }

        // MÁXIMO 3 SOLICITUDES POR CUENTA EN UNA HORA.
        // ESPERAR 60 SEGUNDOS ENTRE SOLICITUDES.

        $limiteCorreo = csmFilas(
            "SELECT
                COUNT(*) AS cantidad,
                COALESCE(
                    MAX(creado) > DATE_SUB(
                        UTC_TIMESTAMP(),
                        INTERVAL 60 SECOND
                    ),
                    0
                ) AS reciente
             FROM csm_password_resets
             WHERE correo_clave = ?
               AND creado > DATE_SUB(
                   UTC_TIMESTAMP(),
                   INTERVAL 1 HOUR
               )",
            [$correoClave]
        )[0];

        if (
            (int)$limiteCorreo['cantidad'] >= 3 ||
            (int)$limiteCorreo['reciente'] === 1
        ) {
            return false;
        }

        // PREPARAR INFORMACIÓN DEL USUARIO.

        $usuarioId = $usuario
            ? (int)$usuario['id']
            : null;

        $correoDestino = $usuario
            ? (string)$usuario['email']
            : null;

        $huella = $usuario
            ? $this->huella(
                $usuarioId,
                (string)$usuario['password_hash']
            )
            : bin2hex(random_bytes(32));

        // REGISTRAR SOLICITUD.
        // LOS CORREOS NO REGISTRADOS NO GENERAN ENVÍOS.

        csmEjecutar(
            "INSERT INTO csm_password_resets (
                id,
                usuario_id,
                correo,
                correo_clave,
                ip,
                dispositivo,
                huella_clave,
                csrf_hash,
                expira,
                correo_estado,
                correo_proximo,
                creado
             ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?,
                DATE_ADD(
                    UTC_TIMESTAMP(),
                    INTERVAL 10 MINUTE
                ),
                ?,
                UTC_TIMESTAMP(),
                UTC_TIMESTAMP()
             )",
            [
                $id,
                $usuarioId,
                $correoDestino,
                $correoClave,
                $ip,
                $dispositivo,
                $huella,
                hash('sha256', $csrf),
                $usuario ? 0 : 1
            ]
        );

        return true;
    }

    // SOLICITAR RECUPERACIÓN DE CONTRASEÑA

    private function solicitarRecuperacion(): void {

        $csrf = $this->validarCsrf();

        $correo = strtolower(
            trim($this->campo('correo'))
        );

        if (
            strlen($correo) > 190 ||
            !filter_var($correo, FILTER_VALIDATE_EMAIL)
        ) {
            csmResponder(
                422,
                'Introduce un correo electrónico válido.'
            );
        }

        // LOCALIZAR USUARIO.

        $usuario = csmFilas(
            "SELECT
                id,
                email,
                password_hash,
                is_active
             FROM users
             WHERE email = ?
             LIMIT 1",
            [$correo]
        )[0] ?? null;

        // IDENTIFICADOR PARA CONTROL DE SOLICITUDES.

        $correoClave = $this->firma(
            $usuario
                ? 'cuenta:' . (int)$usuario['id']
                : 'correo:' . $correo
        );

        // NO ENVIAR CÓDIGOS A CUENTAS INACTIVAS.

        if (
            !$usuario ||
            (int)$usuario['is_active'] !== 1 ||
            !filter_var(
                $usuario['email'],
                FILTER_VALIDATE_EMAIL
            )
        ) {
            $usuario = null;
        }

        // OBTENER IP Y DISPOSITIVO.

        $origen = $this->origen();

        $ip = $origen['ip'];

        $dispositivo = $origen['dispositivo'];

        $ipClave = $this->firma(
            'ip:' . ($ip ?? 'desconocida')
        );

        $id = bin2hex(random_bytes(32));

        // CONTROLAR SOLICITUDES CONCURRENTES.

        $permitida = $this->conBloqueos(
            [
                'csmr:' . substr($correoClave, 0, 59),
                'csmr:' . substr($ipClave, 0, 59)
            ],
            3,
            function() use (
                $id,
                $csrf,
                $usuario,
                $correoClave,
                $ip,
                $dispositivo
            ) {

                return $this->transaccion(
                    function() use (
                        $id,
                        $csrf,
                        $usuario,
                        $correoClave,
                        $ip,
                        $dispositivo
                    ) {

                        return $this->registrarSolicitud(
                            $id,
                            $csrf,
                            $usuario,
                            $correoClave,
                            $ip,
                            $dispositivo
                        );
                    }
                );
            }
        );

        if (!$permitida) {

            csmResponder(
                429,
                'Has realizado varias solicitudes. Espera un momento e inténtalo nuevamente.'
            );
        }

        // EXTENDER LA VIGENCIA DEL CSRF.

        csmGuardarCookie(
            'csmLoginCsrf',
            $csrf,
            time() + 1800
        );

        // RESPUESTA UNIFORME PARA TODOS LOS CORREOS.

        csmResponder(
            200,
            'Si el correo está registrado, recibirás un código de seguridad.',
            [
                'solicitud' => $id,
                'reenviar_en' => 60,
                'vigencia' => 600
            ]
        );
    }

    // VERIFICAR CÓDIGO DE SEGURIDAD

    private function verificarCodigoRecuperacion(): void {

        $csrf = $this->validarCsrf();

        $id = $this->campo('solicitud');

        $codigo = $this->campo('codigo');

        if (
            !$this->idValido($id) ||
            !preg_match('/\A[0-9]{6}\z/', $codigo)
        ) {
            csmResponder(
                422,
                'Introduce un código de seis dígitos.'
            );
        }

        $ticket = $this->transaccion(
            function() use (
                $id,
                $codigo,
                $csrf
            ) {

                $solicitud = $this->solicitud(
                    $id,
                    $csrf
                );

                if (
                    !$solicitud ||
                    $solicitud['utilizado'] !== null ||
                    $solicitud['ticket_hash'] !== null ||
                    (int)$solicitud['intentos'] >= 5 ||
                    (int)$solicitud['vigente'] !== 1
                ) {
                    return null;
                }

                // VALIDAR CÓDIGO Y CREDENCIALES ACTUALES.

                if (
                    !hash_equals(
                        $this->codigo($id),
                        $codigo
                    ) ||
                    !$this->usuarioVigente($solicitud)
                ) {

                    csmEjecutar(
                        "UPDATE csm_password_resets
                         SET intentos = intentos + 1
                         WHERE id = ?",
                        [$id]
                    );

                    return null;
                }

                // GENERAR AUTORIZACIÓN TEMPORAL.

                $ticket = bin2hex(random_bytes(32));

                // REUTILIZAR EXPIRA PARA LA NUEVA ETAPA.

                csmEjecutar(
                    "UPDATE csm_password_resets
                     SET ticket_hash = ?,
                         expira = DATE_ADD(
                             UTC_TIMESTAMP(),
                             INTERVAL 5 MINUTE
                         ),
                         correo_estado = 1
                     WHERE id = ?",
                    [
                        hash('sha256', $ticket),
                        $id
                    ]
                );

                return $ticket;
            }
        );

        if ($ticket === null) {

            csmResponder(
                422,
                'El código no es válido o ha expirado. Verifícalo o solicita uno nuevo.'
            );
        }

        csmResponder(
            200,
            'Identidad verificada correctamente.',
            [
                'ticket' => $ticket,
                'vigencia' => 300
            ]
        );
    }

    // RESTABLECER CONTRASEÑA

    private function restablecerPassword(): void {

        $csrf = $this->validarCsrf();

        $id = $this->campo('solicitud');

        $ticket = $this->campo('ticket');

        $clave = $this->campo('clave');

        $confirmacion = $this->campo('confirmacion');

        if (
            !$this->idValido($id) ||
            !$this->idValido($ticket)
        ) {
            csmResponder(
                422,
                'La autorización no es válida.'
            );
        }

        // VALIDAR NUEVA CONTRASEÑA.

        if (
            strlen($clave) > 72 ||
            str_contains($clave, "\0") ||
            !preg_match('//u', $clave) ||
            preg_match_all('/./us', $clave) < 15
        ) {
            csmResponder(
                422,
                'Utiliza una contraseña de al menos 15 caracteres y máximo 72 bytes.'
            );
        }

        if ($clave !== $confirmacion) {

            csmResponder(
                422,
                'Las contraseñas no coinciden.'
            );
        }

        $actualizada = $this->transaccion(
            function() use (
                $id,
                $ticket,
                $clave,
                $csrf
            ) {

                $solicitud = $this->solicitud(
                    $id,
                    $csrf
                );

                // VALIDAR AUTORIZACIÓN Y BLOQUEAR USUARIO.

                if (
                    !$solicitud ||
                    $solicitud['utilizado'] !== null ||
                    $solicitud['ticket_hash'] === null ||
                    (int)$solicitud['vigente'] !== 1 ||
                    !hash_equals(
                        $solicitud['ticket_hash'],
                        hash('sha256', $ticket)
                    ) ||
                    !$this->usuarioVigente(
                        $solicitud,
                        true
                    )
                ) {
                    return false;
                }

                // GENERAR HASH BCRYPT.

                $passwordHash = password_hash(
                    $clave,
                    PASSWORD_BCRYPT,
                    ['cost' => 12]
                );

                // ACTUALIZAR CONTRASEÑA.

                csmEjecutar(
                    "UPDATE users
                     SET password_hash = ?,
                         failed_attempts = 0,
                         locked_until = NULL
                     WHERE id = ?",
                    [
                        $passwordHash,
                        (int)$solicitud['usuario_id']
                    ]
                );

                // CONSUMIR AUTORIZACIÓN.
                // PROGRAMAR AVISO DE SEGURIDAD.

                csmEjecutar(
                    "UPDATE csm_password_resets
                     SET utilizado = UTC_TIMESTAMP(),
                         ticket_hash = NULL,
                         correo_estado = 2,
                         correo_intentos = 0,
                         correo_proximo = UTC_TIMESTAMP()
                     WHERE id = ?",
                    [$id]
                );

                return true;
            }
        );

        if (!$actualizada) {

            csmResponder(
                410,
                'La autorización ha expirado. Solicita un nuevo código.'
            );
        }

        csmResponder(
            200,
            'Tu contraseña fue actualizada correctamente.'
        );
    }

    // ENVIAR CORREOS CON PHPMAILER

    private function enviarCorreoRecuperacion(
        array $solicitud
    ): void {

        $smtp = $this->config()['smtp'];

        $aviso = (int)$solicitud['correo_estado'] === 2;

        $mail = new PHPMailer(true);

        $mail->isSMTP();

        $mail->Host = $smtp['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $smtp['usuario'];
        $mail->Password = $smtp['password'];
        $mail->Port = (int)$smtp['port'];

        $mail->SMTPSecure = $smtp['seguridad'] === 'ssl'
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;

        $mail->Timeout = 10;
        $mail->SMTPDebug = 0;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom(
            $smtp['remitente'],
            $smtp['nombre']
        );

        $mail->addAddress($solicitud['correo']);

        $mail->isHTML(true);

        // LOGOTIPO INSTITUCIONAL.

        $logo = __DIR__ . '/../recursos/logo.png';

        $imagenLogo = '';

        if (is_readable($logo)) {

            $mail->addEmbeddedImage(
                $logo,
                'logo-smcorp',
                'logo.png'
            );

            $imagenLogo = '
                <img src="cid:logo-smcorp"
                     width="56"
                     height="56"
                     alt="SM Corp"
                     style="display:block;margin-bottom:14px;">
            ';
        }

        if ($aviso) {

            // AVISO DE CAMBIO DE CONTRASEÑA.

            $titulo = 'Tu contraseña fue actualizada';

            $contenido = '
                <div style="
                    background:#edf6ef;
                    border:1px solid #d3e7da;
                    border-radius:12px;
                    color:#096b49;
                    padding:16px;
                    text-align:center;
                    font-weight:bold;
                    margin:20px 0;
                ">
                    Contraseña actualizada correctamente
                </div>

                <p>Te informamos que la contraseña de tu cuenta
                en SM Corp fue actualizada correctamente.</p>

                <p>Si realizaste este cambio, no necesitas
                realizar ninguna acción adicional.</p>

                <p>Si no reconoces esta operación, comunícate
                inmediatamente con el administrador de tu empresa.</p>
            ';

            $mail->Subject =
                'Aviso de seguridad | SM Corp';

            $mail->AltBody =
                'Tu contraseña de SM Corp fue actualizada correctamente. ' .
                'Si no reconoces este cambio, contacta al administrador.';

        } else {

            // CÓDIGO DE RECUPERACIÓN.

            $codigo = $this->codigo(
                $solicitud['id']
            );

            $titulo = 'Restablece tu contraseña';

            $contenido = '
                <p>Hemos recibido una solicitud para restablecer
                la contraseña de tu cuenta en SM Corp.</p>

                <p>Introduce el siguiente código de seguridad
                para continuar:</p>

                <div style="
                    background:#edf6ef;
                    border:1px solid #d3e7da;
                    border-radius:14px;
                    text-align:center;
                    padding:26px 12px;
                    margin:24px 0;
                ">
                    <div style="
                        color:#096b49;
                        font-size:13px;
                        font-weight:bold;
                    ">
                        Código de verificación
                    </div>

                    <div style="
                        color:#096b49;
                        font-size:34px;
                        font-weight:bold;
                        letter-spacing:7px;
                        margin:14px 0;
                    ">' . $codigo . '</div>

                    <div style="
                        color:#687d70;
                        font-size:13px;
                    ">
                        Vigencia: 10 minutos desde su solicitud
                    </div>
                </div>

                <p>Si no solicitaste este cambio, puedes ignorar
                este mensaje. Tu contraseña permanecerá sin cambios.</p>

                <p><strong>Por tu seguridad, no compartas
                este código con nadie.</strong></p>
            ';

            $mail->Subject =
                'Código de seguridad | SM Corp';

            $mail->AltBody =
                "Tu código de seguridad es: {$codigo}\n\n" .
                "Vigencia: 10 minutos desde su solicitud.\n" .
                "No compartas este código con nadie.\n\n" .
                "Si no solicitaste el cambio, ignora este mensaje.";
        }

        // PLANTILLA INSTITUCIONAL.

        $mail->Body = '
            <!doctype html>
            <html lang="es">
            <head>
                <meta charset="UTF-8">
            </head>

            <body style="
                margin:0;
                padding:28px 12px;
                background:#f2f6f3;
                font-family:Arial,sans-serif;
                color:#34483c;
            ">

                <table role="presentation"
                       width="100%"
                       cellspacing="0"
                       cellpadding="0">

                    <tr>
                        <td align="center">

                            <table role="presentation"
                                   width="100%"
                                   cellspacing="0"
                                   cellpadding="0"
                                   style="
                                       max-width:570px;
                                       background:#ffffff;
                                       border:1px solid #dce6df;
                                       border-radius:18px;
                                   ">

                                <tr>
                                    <td style="
                                        padding:30px;
                                        border-bottom:1px solid #e3ebe6;
                                    ">

                                        ' . $imagenLogo . '

                                        <strong style="
                                            color:#096b49;
                                            font-size:28px;
                                        ">
                                            SM Corp
                                        </strong>

                                        <div style="
                                            color:#687d70;
                                            font-size:15px;
                                            margin-top:5px;
                                        ">
                                            Corporativo San Martín
                                        </div>

                                    </td>
                                </tr>

                                <tr>
                                    <td style="
                                        padding:30px;
                                        font-size:15px;
                                        line-height:1.7;
                                    ">

                                        <h1 style="
                                            color:#24382c;
                                            font-size:24px;
                                            line-height:1.4;
                                            margin:0 0 20px;
                                        ">' . $titulo . '</h1>

                                        ' . $contenido . '

                                    </td>
                                </tr>

                                <tr>
                                    <td style="
                                        text-align:center;
                                        padding:24px;
                                        border-top:1px solid #e3ebe6;
                                        color:#728479;
                                        font-size:12px;
                                        line-height:1.8;
                                    ">
                                        © SM Corp · Corporativo San Martín
                                        <br>
                                        Este mensaje se ha generado
                                        automáticamente.
                                    </td>
                                </tr>

                            </table>

                        </td>
                    </tr>

                </table>

            </body>
            </html>
        ';

        $mail->send();
    }

    // PROCESAR CORREOS PENDIENTES

    private function procesarCorreosRecuperacion(): void {

        if (PHP_SAPI !== 'cli') {

            throw new RuntimeException(
                'Operación no autorizada.'
            );
        }

        // COMPOSER COMPARTIDO DE SYSTEM_CSM.

        require_once __DIR__ . '/../../vendor/autoload.php';

        $this->config();

        $bloqueo = 'csmr:' . substr(
            $this->firma('procesar-correos'),
            0,
            59
        );

        $this->conBloqueos(
            [$bloqueo],
            0,
            function() {

                // RECUPERAR CORREOS PENDIENTES.

                $pendientes = csmFilas(
                    "SELECT id, correo_estado
                     FROM csm_password_resets
                     WHERE correo_intentos < 3
                       AND correo_proximo <= UTC_TIMESTAMP()
                       AND (
                           correo_estado = 2
                           OR (
                               correo_estado = 0
                               AND expira > UTC_TIMESTAMP()
                               AND intentos < 5
                           )
                       )
                     ORDER BY creado ASC
                     LIMIT 20"
                );

                foreach ($pendientes as $pendiente) {

                    $estado = (int)$pendiente['correo_estado'];

                    try {

                        // COMPROBAR QUE EL ENVÍO
                        // CONTINÚE PENDIENTE.

                        $solicitud = csmFilas(
                            "SELECT *
                             FROM csm_password_resets
                             WHERE id = ?
                               AND correo_estado = ?
                               AND correo_intentos < 3
                               AND (
                                   correo_estado = 2
                                   OR (
                                       correo_estado = 0
                                       AND expira > UTC_TIMESTAMP()
                                       AND intentos < 5
                                   )
                               )",
                            [
                                $pendiente['id'],
                                $estado
                            ]
                        )[0] ?? null;

                        if (!$solicitud) {

                            continue;
                        }

                        // OMITIR CÓDIGOS QUE YA NO SEAN VÁLIDOS.

                        if (
                            $estado === 0 &&
                            !$this->usuarioVigente($solicitud)
                        ) {

                            csmEjecutar(
                                "UPDATE csm_password_resets
                                 SET correo_estado = 1
                                 WHERE id = ?
                                   AND correo_estado = 0",
                                [$solicitud['id']]
                            );

                            continue;
                        }

                        // ENVIAR CORREO.

                        $this->enviarCorreoRecuperacion(
                            $solicitud
                        );

                        // REGISTRAR ENVÍO CORRECTO.

                        csmEjecutar(
                            "UPDATE csm_password_resets
                             SET correo_estado = ?
                             WHERE id = ?
                               AND correo_estado = ?",
                            [
                                $estado === 0 ? 1 : 3,
                                $solicitud['id'],
                                $estado
                            ]
                        );

                    } catch (Throwable $e) {

                        error_log(
                            'SM Corp: error de envío SMTP. ' .
                            get_class($e)
                        );

                        // PROGRAMAR REINTENTO.

                        csmEjecutar(
                            "UPDATE csm_password_resets
                             SET correo_intentos = correo_intentos + 1,
                                 correo_proximo = DATE_ADD(
                                     UTC_TIMESTAMP(),
                                     INTERVAL 1 MINUTE
                                 )
                             WHERE id = ?
                               AND correo_estado = ?",
                            [
                                $pendiente['id'],
                                $estado
                            ]
                        );
                    }
                }

                // ELIMINAR REGISTROS ANTIGUOS.

                csmEjecutar(
                    "DELETE FROM csm_password_resets
                     WHERE creado < DATE_SUB(
                         UTC_TIMESTAMP(),
                         INTERVAL 2 DAY
                     )"
                );

                return true;
            }
        );
    }

    // ADMINISTRAR ACCIONES DE RECUPERACIÓN

    public function procesarAccion(string $action): void {

        switch ($action) {

            case 'solicitarRecuperacion':

                $this->solicitarRecuperacion();

                break;

            case 'verificarCodigoRecuperacion':

                $this->verificarCodigoRecuperacion();

                break;

            case 'restablecerPassword':

                $this->restablecerPassword();

                break;

            case 'enviarPendientes':

                if (PHP_SAPI !== 'cli') {

                    csmResponder(
                        403,
                        'Operación no autorizada.'
                    );
                }

                $this->procesarCorreosRecuperacion();

                break;

            default:

                csmResponder(
                    400,
                    'Acción de recuperación no válida.'
                );

                break;
        }
    }
}

// EJECUCIÓN DIRECTA DESDE EL SERVIDOR

if ($csmRecDirecto) {

    date_default_timezone_set(
        'America/Mexico_City'
    );

    $action = $argv[1] ?? '';

    if ($action !== 'enviarPendientes') {

        fwrite(
            STDERR,
            "Acción no válida.\n"
        );

        exit(1);
    }

    try {

        $recuperacion = new Recuperacion();

        $recuperacion->procesarAccion($action);

    } catch (Throwable $e) {

        error_log(
            'SM Corp recuperación: ' .
            $e->getMessage()
        );

        exit(1);
    }
}
