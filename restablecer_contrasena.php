<?php

require_once __DIR__ . '/config/sesion.php';

require_once __DIR__ . '/conexion.php';

// Crear protección CSRF
if (empty($_SESSION['csrf_restablecer'])) {
    $_SESSION['csrf_restablecer'] = bin2hex(random_bytes(32));
}

$token = '';
$error = '';
$exito = false;
$mostrarFormulario = false;

// Obtener token desde el formulario o desde el enlace
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['token']) && is_string($_POST['token'])
        ? $_POST['token']
        : '';
} else {
    $token = isset($_GET['token']) && is_string($_GET['token'])
        ? $_GET['token']
        : '';
}

// Comprobar formato del token
$tokenValido = (
    strlen($token) === 64 &&
    ctype_xdigit($token)
);

if ($tokenValido) {

    try {

        // Calcular el hash del token recibido
        $tokenHash = hash('sha256', $token);

        // Buscar una recuperación vigente y sin utilizar
        $consulta = $conexion->prepare(
            "SELECT id_usuario
             FROM public.recuperacion_contrasena
             WHERE token_hash = :token_hash
               AND vence_en > CURRENT_TIMESTAMP
               AND usado_en IS NULL
             LIMIT 1"
        );

        $consulta->execute([
            'token_hash' => $tokenHash
        ]);

        $tokenValido = $consulta->fetch(PDO::FETCH_ASSOC) !== false;

    } catch (Throwable $e) {

        error_log(
            'Error al verificar token de recuperación: '
            . $e->getMessage()
        );

        $tokenValido = false;
    }
}

if (!$tokenValido) {

    $error = 'El enlace de recuperación no es válido, ha vencido o ya fue utilizado. Solicita uno nuevo.';

} else {

    $mostrarFormulario = true;
}

// Procesar nueva contraseña
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenValido) {

    $csrfEnviado = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfEnviado) ||
        !hash_equals($_SESSION['csrf_restablecer'], $csrfEnviado)
    ) {

        $error = 'La solicitud no es válida. Recarga la página e inténtalo nuevamente.';

    } else {

        $contrasena = isset($_POST['contrasena'])
            && is_string($_POST['contrasena'])
                ? $_POST['contrasena']
                : '';

        $confirmarContrasena = isset($_POST['confirmar_contrasena'])
            && is_string($_POST['confirmar_contrasena'])
                ? $_POST['confirmar_contrasena']
                : '';

        // Validar contraseña
        $requisitosFaltantes = [];

        if ($contrasena === '') {

            $error = 'Escribe una contraseña nueva.';

        } else {

            if (strlen($contrasena) < 8) {
                $requisitosFaltantes[] = '8 caracteres mínimo';
            }

            if (!preg_match('/[A-Z]/', $contrasena)) {
                $requisitosFaltantes[] = 'una mayúscula';
            }

            if (!preg_match('/[a-z]/', $contrasena)) {
                $requisitosFaltantes[] = 'una minúscula';
            }

            if (!preg_match('/[0-9]/', $contrasena)) {
                $requisitosFaltantes[] = 'un número';
            }

            if (!preg_match('/[^A-Za-z0-9\s]/', $contrasena)) {
                $requisitosFaltantes[] = 'un símbolo especial';
            }

            if (!empty($requisitosFaltantes)) {

                $error = 'A la contraseña le falta: '
                    . implode(' · ', $requisitosFaltantes) . '.';
            }
        }

        // Comprobar confirmación
        if ($error === '') {

            if ($confirmarContrasena === '') {

                $error = 'Confirma tu nueva contraseña.';

            } elseif ($contrasena !== $confirmarContrasena) {

                $error = 'Las contraseñas no coinciden.';
            }
        }

        // Guardar contraseña si todo es correcto
        if ($error === '') {

            try {

                $tokenHash = hash('sha256', $token);

                $conexion->beginTransaction();

                // Bloquear y comprobar nuevamente el token
                $consulta = $conexion->prepare(
                    "SELECT id_usuario
                     FROM public.recuperacion_contrasena
                     WHERE token_hash = :token_hash
                       AND vence_en > CURRENT_TIMESTAMP
                       AND usado_en IS NULL
                     LIMIT 1
                     FOR UPDATE"
                );

                $consulta->execute([
                    'token_hash' => $tokenHash
                ]);

                $recuperacion = $consulta->fetch(PDO::FETCH_ASSOC);

                if (!$recuperacion) {

                    throw new RuntimeException(
                        'El enlace ya no está disponible.'
                    );
                }

                // Generar hash seguro de la nueva contraseña
                $nuevoHash = password_hash(
                    $contrasena,
                    PASSWORD_DEFAULT
                );

                // Actualizar contraseña del usuario
                $actualizar = $conexion->prepare(
                    "UPDATE public.usuario
                     SET contrasena = :contrasena
                     WHERE id_usuario = :id_usuario"
                );

                $actualizar->execute([
                    'contrasena' => $nuevoHash,
                    'id_usuario' => $recuperacion['id_usuario']
                ]);

                if ($actualizar->rowCount() !== 1) {
                    throw new RuntimeException(
                        'No se pudo actualizar la contraseña.'
                    );
                }

                // Marcar el token como utilizado
                $marcarUsado = $conexion->prepare(
                    "UPDATE public.recuperacion_contrasena
                     SET usado_en = CURRENT_TIMESTAMP
                     WHERE token_hash = :token_hash
                       AND usado_en IS NULL"
                );

                $marcarUsado->execute([
                    'token_hash' => $tokenHash
                ]);

                if ($marcarUsado->rowCount() !== 1) {
                    throw new RuntimeException(
                        'No se pudo invalidar el enlace.'
                    );
                }

                // Confirmar ambas operaciones
                $conexion->commit();

                $exito = true;
                $mostrarFormulario = false;

                // Renovar protección CSRF
                $_SESSION['csrf_restablecer'] = bin2hex(random_bytes(32));

            } catch (Throwable $e) {

                if ($conexion->inTransaction()) {
                    $conexion->rollBack();
                }

                error_log(
                    'Error al restablecer contraseña: '
                    . $e->getMessage()
                );

                $error = 'No se pudo actualizar tu contraseña. Inténtalo nuevamente.';

                // Comprobar si el enlace continúa vigente
                try {

                    $comprobar = $conexion->prepare(
                        "SELECT 1
                         FROM public.recuperacion_contrasena
                         WHERE token_hash = :token_hash
                           AND vence_en > CURRENT_TIMESTAMP
                           AND usado_en IS NULL"
                    );

                    $comprobar->execute([
                        'token_hash' => hash('sha256', $token)
                    ]);

                    $mostrarFormulario = (
                        $comprobar->fetchColumn() !== false
                    );

                } catch (Throwable $errorConsulta) {

                    error_log(
                        'Error al comprobar recuperación: '
                        . $errorConsulta->getMessage()
                    );

                    $mostrarFormulario = false;
                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Restablecer contraseña - IVSS</title>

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

        .contenedor {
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
        }

        .encabezado h2 {
            color: #123b68;
            margin-bottom: 10px;
        }

        .encabezado p {
            color: #687586;
            font-size: 14px;
            line-height: 1.6;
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
        }

        .campo input:focus-visible {
            outline: 2px solid #123b68;
            outline-offset: 2px;
        }

        .requisitos {
            display: block;
            margin-top: 9px;
            color: #687586;
            font-size: 12px;
            line-height: 1.6;
        }

        .boton {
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

        .boton:hover {
            background: #0d2c50;
        }

        .mensaje {
            padding: 14px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 13px;
            line-height: 1.5;
        }

        .mensaje-error {
            background: #fff0f0;
            color: #a32222;
            border: 1px solid #e4b4b4;
        }

        .mensaje-exito {
            background: #e9f5ee;
            color: #24643b;
            border: 1px solid #a8d5b6;
        }

        .volver {
            display: block;
            margin-top: 23px;
            text-align: center;
            color: #123b68;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
        }

        .volver:hover {
            text-decoration: underline;
        }

        @media (max-width: 480px) {
            .contenedor {
                padding: 25px 20px;
            }
        }

    </style>

</head>

<body>

    <main class="contenedor">

        <div class="encabezado">

            <img src="imagenes/logo.png" alt="Logo IVSS">

            <h2>Restablecer contraseña</h2>

            <p>
                Introduce tu nueva contraseña para recuperar el acceso
                a tu cuenta del Sistema IVSS.
            </p>

        </div>

        <?php if ($exito): ?>

            <div class="mensaje mensaje-exito" role="status">

                ¡Tu contraseña se ha actualizado correctamente!
                Ahora puedes iniciar sesión con tu nueva contraseña.

            </div>

            <a href="index.php?form=login" class="volver">
                Ir al inicio de sesión
            </a>

        <?php else: ?>

            <?php if ($error !== ''): ?>

                <div class="mensaje mensaje-error" role="alert">

                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>

                </div>

            <?php endif; ?>

            <?php if ($mostrarFormulario): ?>

                <form method="POST" action="restablecer_contrasena.php" autocomplete="on">

                    <input
                        type="hidden"
                        name="token"
                        value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_restablecer'], ENT_QUOTES, 'UTF-8') ?>"
                    >

                    <div class="campo">

                        <label for="contrasena">
                            Nueva contraseña
                        </label>

                        <input
                            type="password"
                            id="contrasena"
                            name="contrasena"
                            minlength="8"
                            pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s]).{8,}"
                            autocomplete="new-password"
                            placeholder="Escribe tu nueva contraseña"
                            required
                        >

                        <small class="requisitos">
                            Mínimo 8 caracteres, una mayúscula,
                            una minúscula, un número y un símbolo especial.
                        </small>

                    </div>

                    <div class="campo">

                        <label for="confirmar_contrasena">
                            Confirmar nueva contraseña
                        </label>

                        <input
                            type="password"
                            id="confirmar_contrasena"
                            name="confirmar_contrasena"
                            minlength="8"
                            autocomplete="new-password"
                            placeholder="Repite tu nueva contraseña"
                            required
                        >

                    </div>

                    <button type="submit" class="boton">
                        Guardar nueva contraseña
                    </button>

                </form>

            <?php endif; ?>

            <a href="index.php?form=login" class="volver">
                ← Volver al inicio de sesión
            </a>

        <?php endif; ?>

    </main>

</body>

</html>
