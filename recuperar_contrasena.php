<?php

require_once __DIR__ . '/config/sesion.php';

// Detectar solicitudes AJAX que esperan una respuesta JSON
$esSolicitudAjax = (
    isset($_SERVER['HTTP_ACCEPT']) &&
    strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false
);

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/servicios/CorreoService.php';

// Crear un token de protección del formulario
if (empty($_SESSION['csrf_recuperacion'])) {
    $_SESSION['csrf_recuperacion'] = bin2hex(random_bytes(32));
}

$mensaje = '';
$error = '';

$correo = '';
$correoLocal = '';
$dominioCorreo = '@gmail.com';

// Procesar solicitud de recuperación
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfEnviado = $_POST['csrf_token'] ?? '';

    // Comprobar protección CSRF
    if (
        !is_string($csrfEnviado) ||
        !hash_equals($_SESSION['csrf_recuperacion'], $csrfEnviado)
    ) {

        $error = 'La solicitud no es válida. Recarga la página e inténtalo nuevamente.';

    } else {

        
// Obtener la parte escrita del correo
$correoLocal = isset($_POST['correo_local']) && is_string($_POST['correo_local'])
    ? trim($_POST['correo_local'])
    : '';

// Obtener el dominio seleccionado
$dominioCorreo = isset($_POST['dominio_correo']) && is_string($_POST['dominio_correo'])
    ? strtolower(trim($_POST['dominio_correo']))
    : '';

// Dominios permitidos
$dominiosPermitidos = [
    '@gmail.com',
    '@hotmail.com'
];

// Comprobar que el dominio esté permitido
if (!in_array($dominioCorreo, $dominiosPermitidos, true)) {
    $dominioCorreo = '';
}

// Construir correo completo
$correo = $correoLocal . $dominioCorreo;

// Validar correo
if (
    $correoLocal === '' ||
    $dominioCorreo === '' ||
    strlen($correoLocal) > 64 ||
    !filter_var($correo, FILTER_VALIDATE_EMAIL)
) {

    $error = 'Introduce una dirección de correo válida.';

} else {


            // Mensaje genérico para no revelar si una cuenta existe
            $mensaje = 'Si existe una cuenta asociada a ese correo, recibirás un enlace para restablecer tu contraseña. Revisa también tu carpeta de Spam.';

            try {

// ============================================
// CONTROL DE SOLICITUDES DE RECUPERACIÓN
// ============================================

// Obtener la clave privada configurada en .env
$claveLimite = $_ENV['LOGIN_RATE_LIMIT_KEY']
    ?? getenv('LOGIN_RATE_LIMIT_KEY')
    ?: '';

// Verificar que la clave sea válida
if (
    !is_string($claveLimite) ||
    !preg_match('/^[a-f0-9]{64}$/i', $claveLimite)
) {
    throw new RuntimeException(
        'La clave LOGIN_RATE_LIMIT_KEY no está configurada correctamente.'
    );
}

// Obtener la IP de la conexión
$ipCliente = $_SERVER['REMOTE_ADDR'] ?? 'desconocida';

if (!is_string($ipCliente)) {
    $ipCliente = 'desconocida';
}

// Generar identificadores protegidos mediante HMAC
$identificadorCorreoIP = hash_hmac(
    'sha256',
    strtolower(trim($correo)) . '|' . $ipCliente,
    $claveLimite
);

$identificadorIP = hash_hmac(
    'sha256',
    $ipCliente,
    $claveLimite
);

// Definir los dos límites
$limitesRecuperacion = [
    [
        'tipo' => 'correo_ip',
        'identificador' => $identificadorCorreoIP,
        'maximo' => 3
    ],
    [
        'tipo' => 'ip',
        'identificador' => $identificadorIP,
        'maximo' => 10
    ]
];

// Preparar consulta para registrar cada solicitud
$consultaLimite = $conexion->prepare(
    "INSERT INTO public.intentos_recuperacion_contrasena
    (
        tipo_limite,
        identificador_hash,
        solicitudes,
        ventana_inicio,
        actualizado_en
    )
    VALUES
    (
        :tipo,
        :identificador,
        1,
        CURRENT_TIMESTAMP,
        CURRENT_TIMESTAMP
    )

    ON CONFLICT (tipo_limite, identificador_hash)
    DO UPDATE SET

        solicitudes = CASE
            WHEN public.intentos_recuperacion_contrasena.ventana_inicio
                 <= CURRENT_TIMESTAMP - INTERVAL '15 minutes'
            THEN 1
            ELSE public.intentos_recuperacion_contrasena.solicitudes + 1
        END,

        ventana_inicio = CASE
            WHEN public.intentos_recuperacion_contrasena.ventana_inicio
                 <= CURRENT_TIMESTAMP - INTERVAL '15 minutes'
            THEN CURRENT_TIMESTAMP
            ELSE public.intentos_recuperacion_contrasena.ventana_inicio
        END,

        actualizado_en = CURRENT_TIMESTAMP

    RETURNING solicitudes"
);

// Comprobar ambos límites
$limiteSuperado = false;

foreach ($limitesRecuperacion as $limite) {

    $consultaLimite->execute([
        ':tipo' => $limite['tipo'],
        ':identificador' => $limite['identificador']
    ]);

    $resultadoLimite = $consultaLimite->fetch(PDO::FETCH_ASSOC);

    if (
        !$resultadoLimite ||
        (int)$resultadoLimite['solicitudes'] > $limite['maximo']
    ) {

        $limiteSuperado = true;

    }
}

// Continuar únicamente si no se superaron los límites
if (!$limiteSuperado) {

                // Buscar al usuario
                $consulta = $conexion->prepare(
                    "SELECT id_usuario, \"nombre_Completo\", correo
                     FROM public.usuario
                     WHERE LOWER(BTRIM(correo)) = LOWER(:correo)
                     LIMIT 1"
                );

                $consulta->execute([
                    'correo' => $correo
                ]);

                $usuario = $consulta->fetch();

                // Solo generar token si existe la cuenta
                if ($usuario) {

                    // Generar token aleatorio de 64 caracteres hexadecimales
                    $token = bin2hex(random_bytes(32));

                    // Guardar únicamente el hash del token
                    $tokenHash = hash('sha256', $token);

                    // Crear o actualizar la solicitud de recuperación
                    $guardar = $conexion->prepare(
                        "INSERT INTO public.recuperacion_contrasena
                            (id_usuario, token_hash, creado_en, vence_en, usado_en)
                         VALUES
                            (:id_usuario, :token_hash, CURRENT_TIMESTAMP,
                             CURRENT_TIMESTAMP + INTERVAL '30 minutes', NULL)

                         ON CONFLICT (id_usuario)
                         DO UPDATE SET
                            token_hash = EXCLUDED.token_hash,
                            creado_en = CURRENT_TIMESTAMP,
                            vence_en = EXCLUDED.vence_en,
                            usado_en = NULL"
                    );

                    $guardar->execute([
                        'id_usuario' => $usuario['id_usuario'],
                        'token_hash' => $tokenHash
                    ]);

                    // Obtener la dirección base configurada
                    $config = require __DIR__ . '/config/correo.php';

                    // Construir el enlace de recuperación
                    $enlace = $config['base_url']
                        . '/restablecer_contrasena.php?token='
                        . urlencode($token);

                    // Preparar el contenido del correo
                    $nombreSeguro = htmlspecialchars(
                        $usuario['nombre_Completo'],
                        ENT_QUOTES | ENT_SUBSTITUTE,
                        'UTF-8'
                    );

                    $enlaceSeguro = htmlspecialchars(
                        $enlace,
                        ENT_QUOTES | ENT_SUBSTITUTE,
                        'UTF-8'
                    );

                    $asunto = 'Recuperación de contraseña - Sistema IVSS';

                    $contenidoCorreo = '
                    <!DOCTYPE html>
                    <html lang="es">
                    <head>
                        <meta charset="UTF-8">
                    </head>

                    <body style="margin:0;padding:25px;background:#f3f5f8;font-family:Arial,sans-serif;">

                        <div style="max-width:580px;margin:auto;background:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #dddddd;">

                            <div style="background:#123b68;color:#ffffff;padding:25px;text-align:center;">

                                <h2 style="margin:0;">IVSS</h2>

                                <p style="margin-bottom:0;">
                                    Sistema de Mesa de Ayuda
                                </p>

                            </div>

                            <div style="padding:30px;color:#333333;line-height:1.6;">

                                <h2>Restablecimiento de contraseña</h2>

                                <p>Hola, ' . $nombreSeguro . '.</p>

                                <p>
                                    Hemos recibido una solicitud para restablecer
                                    la contraseña de tu cuenta del Sistema IVSS.
                                </p>

                                <p style="text-align:center;margin:30px 0;">

                                    <a href="' . $enlaceSeguro . '"
                                       style="background:#123b68;color:#ffffff;padding:13px 25px;text-decoration:none;border-radius:6px;display:inline-block;">

                                        Restablecer contraseña

                                    </a>

                                </p>

                                <p>
                                    Este enlace tiene una duración de 30 minutos
                                    y solamente puede utilizarse una vez.
                                </p>

                                <p>
                                    Si no solicitaste este cambio, puedes ignorar
                                    este mensaje.
                                </p>

                            </div>

                            <div style="background:#f3f5f8;padding:18px;text-align:center;font-size:12px;color:#666666;">

                                Sistema de Mesa de Ayuda IVSS.
                                <br>
                                Correo generado automáticamente.

                            </div>

                        </div>

                    </body>
                    </html>';

                    // Enviar correo
                    $correoEnviado = CorreoService::enviar(
                        $usuario['correo'],
                        $usuario['nombre_Completo'],
                        $asunto,
                        $contenidoCorreo
                    );

                    // Invalidar el token si no se pudo enviar
                    if (!$correoEnviado) {

                        $eliminar = $conexion->prepare(
                            "DELETE FROM public.recuperacion_contrasena
                             WHERE id_usuario = :id_usuario"
                        );

                        $eliminar->execute([
                            'id_usuario' => $usuario['id_usuario']
                        ]);

                        error_log(
                            'No se pudo enviar la recuperación al usuario ID: '
                            . $usuario['id_usuario']
                        );
                    }
                }
                }

            } catch (Throwable $e) {

                error_log(
                    'Error en recuperación de contraseña: '
                    . $e->getMessage()
                );
            }
        }
    }

    // Renovar el token CSRF
    $_SESSION['csrf_recuperacion'] = bin2hex(random_bytes(32));
}

// Responder en JSON cuando la solicitud venga desde el modal
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    $esSolicitudAjax
) {

    header('Content-Type: application/json; charset=utf-8');

    $solicitudCorrecta = ($error === '');

    http_response_code($solicitudCorrecta ? 200 : 400);

    echo json_encode([
        'ok' => $solicitudCorrecta,
        'mensaje' => $solicitudCorrecta ? $mensaje : $error,
        'csrf_token' => $_SESSION['csrf_recuperacion']
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Recuperar contraseña - IVSS</title>

    <link rel="icon" type="image/png" href="imagenes/logo.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: #f3f5f8;
            font-family: 'Montserrat', sans-serif;
        }

        .contenedor-recuperacion {
            width: 100%;
            max-width: 440px;
            padding: 35px;
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #dce2e9;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.07);
        }

        .encabezado {
            text-align: center;
            margin-bottom: 28px;
        }

        .encabezado img {
            width: 75px;
            height: auto;
            object-fit: contain;
        }

        .encabezado h2 {
            color: #123b68;
            margin-bottom: 10px;
        }

        .encabezado p {
            color: #687586;
            line-height: 1.6;
            font-size: 14px;
        }

        .campo {
            margin-bottom: 20px;
        }

        .campo label {
            display: block;
            margin-bottom: 9px;
            color: #26394d;
            font-weight: 600;
        }

        .campo input {
            width: 100%;
            padding: 13px;
            border: 2px solid #315e8b;
            border-radius: 6px;
            font-size: 15px;
            outline-offset: 2px;
        }


.correo-control {
    display: flex;
    align-items: stretch;
    width: 100%;
    border: 2px solid #315e8b;
    border-radius: 6px;
    overflow: hidden;
    background: #ffffff;
}

.correo-control .correo-local {
    flex: 1;
    min-width: 0;
    width: 0;
    border: none;
    border-radius: 0;
    background: transparent;
}

.correo-control .dominio-correo {
    flex: 0 0 auto;
    width: auto;
    max-width: 45%;
    padding: 13px 8px;
    border: none;
    border-left: 1px solid #dce2e9;
    border-radius: 0;
    background: transparent;
    color: #26394d;
    font-family: inherit;
    font-size: 13px;
}

.correo-control input:focus-visible,
.correo-control select:focus-visible {
    outline: 2px solid #123b68;
    outline-offset: -3px;
}


        .campo input:focus-visible {
            outline: 2px solid #123b68;
        }

        .boton-enviar {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 6px;
            background: #123b68;
            color: #ffffff;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }

        .boton-enviar:hover {
            background: #0d2c50;
        }

        .mensaje {
            padding: 13px;
            border-radius: 6px;
            font-size: 13px;
            line-height: 1.5;
            margin-bottom: 20px;
        }

        .mensaje-exito {
            background: #e9f5ee;
            color: #24643b;
            border: 1px solid #a8d5b6;
        }

        .mensaje-error {
            background: #fff0f0;
            color: #a32222;
            border: 1px solid #e4b4b4;
        }

        .volver {
            display: block;
            margin-top: 23px;
            text-align: center;
            color: #123b68;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        }

        .volver:hover {
            text-decoration: underline;
        }

        @media (max-width: 480px) {

            .contenedor-recuperacion {
                padding: 25px 20px;
            }

        }

    </style>

</head>

<body>

    <main class="contenedor-recuperacion">

        <div class="encabezado">

            <img src="imagenes/logo.png" alt="Logo IVSS">

            <h2>¿Olvidaste tu contraseña?</h2>

            <p>
                Introduce el correo electrónico asociado a tu cuenta.
                Te enviaremos un enlace para restablecer tu contraseña.
            </p>

        </div>

        <?php if ($mensaje !== ''): ?>

            <div class="mensaje mensaje-exito" role="status">

                <?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?>

            </div>

        <?php endif; ?>

        <?php if ($error !== ''): ?>

            <div class="mensaje mensaje-error" role="alert">

                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>

            </div>

        <?php endif; ?>

        <form method="POST" action="recuperar_contrasena.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_recuperacion'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="campo">

                
<label for="correo">Correo electrónico</label>

<div class="correo-control">

    <input
        type="text"
        id="correo"
        name="correo_local"
        class="correo-local"
        placeholder="Ingrese su correo"
        maxlength="64"
        pattern="[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]+"
        autocomplete="email"
        aria-label="Nombre del correo electrónico"
        value="<?= htmlspecialchars($correoLocal, ENT_QUOTES, 'UTF-8') ?>"
        required
    >

    <select
        id="dominioCorreo"
        name="dominio_correo"
        class="dominio-correo"
        aria-label="Dominio del correo"
        required
    >

        <option value="@gmail.com"
            <?= $dominioCorreo === '@gmail.com' ? 'selected' : '' ?>>
            @gmail.com
        </option>

        <option value="@hotmail.com"
            <?= $dominioCorreo === '@hotmail.com' ? 'selected' : '' ?>>
            @hotmail.com
        </option>

    </select>

</div>


            </div>

            <button type="submit" class="boton-enviar">

                Enviar enlace de recuperación

            </button>

        </form>

        <a href="index.php?form=login" class="volver">

            ← Volver al inicio de sesión

        </a>

    </main>

</body>

</html>
