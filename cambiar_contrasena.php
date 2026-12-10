<?php

require_once __DIR__ . '/config/sesion.php';

// Detectar solicitudes AJAX enviadas desde el modal
$esSolicitudAjax = (
    isset($_SERVER['HTTP_ACCEPT']) &&
    strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false
);

// Comprobar que el usuario tenga una sesión iniciada
if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php?form=login');
    exit;
}

// Evitar que el formulario quede almacenado en caché
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

require_once __DIR__ . '/conexion.php';

// Crear protección CSRF
if (empty($_SESSION['csrf_cambiar_contrasena'])) {
    $_SESSION['csrf_cambiar_contrasena'] = bin2hex(random_bytes(32));
}

$error = '';
$exito = false;

// Obtener la contraseña actual del usuario autenticado
try {

    $consultaUsuario = $conexion->prepare(
    "SELECT
        contrasena,
        CASE
            WHEN activo IS TRUE THEN 1
            ELSE 0
        END AS activo
     FROM public.usuario
     WHERE id_usuario = :id_usuario
     LIMIT 1"
);

    $consultaUsuario->execute([
        'id_usuario' => $_SESSION['id_usuario']
    ]);

    $usuarioActual = $consultaUsuario->fetch(PDO::FETCH_ASSOC);

    // Si la cuenta no existe o está desactivada, cerrar la sesión
if (!$usuarioActual || (int)$usuarioActual['activo'] !== 1) {

    $_SESSION = [];
    session_destroy();

    header('Location: index.php?form=login');
    exit;
}

} catch (Throwable $e) {

    error_log('Error al consultar usuario para cambiar contraseña: ' . $e->getMessage());

    http_response_code(500);
    exit('No se pudo procesar la solicitud. Inténtalo nuevamente.');
}

// Procesar el formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfEnviado = $_POST['csrf_token'] ?? '';

    // Comprobar protección CSRF
    if (
        !is_string($csrfEnviado) ||
        !hash_equals($_SESSION['csrf_cambiar_contrasena'], $csrfEnviado)
    ) {

        $error = 'La solicitud no es válida. Recarga la página e inténtalo nuevamente.';

    } else {

        // Obtener las contraseñas
        $contrasenaActual = isset($_POST['contrasena_actual'])
            && is_string($_POST['contrasena_actual'])
                ? $_POST['contrasena_actual']
                : '';

        $nuevaContrasena = isset($_POST['nueva_contrasena'])
            && is_string($_POST['nueva_contrasena'])
                ? $_POST['nueva_contrasena']
                : '';

        $confirmarContrasena = isset($_POST['confirmar_contrasena'])
            && is_string($_POST['confirmar_contrasena'])
                ? $_POST['confirmar_contrasena']
                : '';

        // Verificar contraseña actual
        if ($contrasenaActual === '') {

            $error = 'Introduce tu contraseña actual.';

        } elseif (!password_verify(
            $contrasenaActual,
            $usuarioActual['contrasena']
        )) {

            $error = 'La contraseña actual es incorrecta.';

        }

        // Validar requisitos de la nueva contraseña
        if ($error === '') {

            $requisitosFaltantes = [];

            if ($nuevaContrasena === '') {

                $error = 'Escribe una nueva contraseña.';

            } else {

                if (strlen($nuevaContrasena) < 8) {
                    $requisitosFaltantes[] = '8 caracteres mínimo';
                }

                if (!preg_match('/[A-Z]/', $nuevaContrasena)) {
                    $requisitosFaltantes[] = 'una mayúscula';
                }

                if (!preg_match('/[a-z]/', $nuevaContrasena)) {
                    $requisitosFaltantes[] = 'una minúscula';
                }

                if (!preg_match('/[0-9]/', $nuevaContrasena)) {
                    $requisitosFaltantes[] = 'un número';
                }

                if (!preg_match('/[^A-Za-z0-9\s]/', $nuevaContrasena)) {
                    $requisitosFaltantes[] = 'un símbolo especial';
                }

                if (!empty($requisitosFaltantes)) {

                    $error = 'A la nueva contraseña le falta: '
                        . implode(' · ', $requisitosFaltantes) . '.';
                }
            }
        }

        // Confirmar nueva contraseña
        if ($error === '') {

            if ($confirmarContrasena === '') {

                $error = 'Confirma tu nueva contraseña.';

            } elseif ($nuevaContrasena !== $confirmarContrasena) {

                $error = 'Las nuevas contraseñas no coinciden.';

            }
        }

        // Evitar reutilizar la contraseña actual
        if (
            $error === '' &&
            password_verify(
                $nuevaContrasena,
                $usuarioActual['contrasena']
            )
        ) {

            $error = 'La nueva contraseña debe ser diferente de la actual.';
        }

        // Actualizar contraseña si todo está correcto
        if ($error === '') {

            try {

                $nuevoHash = password_hash(
                    $nuevaContrasena,
                    PASSWORD_DEFAULT
                );

                $conexion->beginTransaction();

                // Actualizar contraseña del usuario
                $actualizar = $conexion->prepare(
                    "UPDATE public.usuario
                     SET contrasena = :contrasena
                     WHERE id_usuario = :id_usuario"
                );

                $actualizar->execute([
                    'contrasena' => $nuevoHash,
                    'id_usuario' => $_SESSION['id_usuario']
                ]);

                if ($actualizar->rowCount() !== 1) {
                    throw new RuntimeException(
                        'No se pudo actualizar la contraseña.'
                    );
                }

                // Invalidar posibles enlaces de recuperación pendientes
                $eliminarRecuperaciones = $conexion->prepare(
                    "DELETE FROM public.recuperacion_contrasena
                     WHERE id_usuario = :id_usuario"
                );

                $eliminarRecuperaciones->execute([
                    'id_usuario' => $_SESSION['id_usuario']
                ]);

                // Confirmar los cambios
                $conexion->commit();

                // Renovar el identificador de sesión
                session_regenerate_id(true);

                // Renovar el token CSRF
                $_SESSION['csrf_cambiar_contrasena'] = bin2hex(random_bytes(32));

                $exito = true;

            } catch (Throwable $e) {

                if ($conexion->inTransaction()) {
                    $conexion->rollBack();
                }

                error_log(
                    'Error al cambiar contraseña: ' . $e->getMessage()
                );

                $error = 'No se pudo actualizar la contraseña. Inténtalo nuevamente.';
            }
        }
    }
}

// =========================================
// RESPUESTA PARA EL MODAL MEDIANTE AJAX
// =========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $esSolicitudAjax) {

    // Código HTTP según el resultado
    http_response_code($exito ? 200 : 400);

    // Indicar que la respuesta será JSON
    header('Content-Type: application/json; charset=utf-8');

    // Enviar resultado al JavaScript
    echo json_encode([
        'ok' => $exito,
        'mensaje' => $exito
            ? 'Tu contraseña se ha cambiado correctamente.'
            : $error,

        // Devolver el token renovado
        'csrf_token' => $_SESSION['csrf_cambiar_contrasena'] ?? null

    ], JSON_UNESCAPED_UNICODE);

    exit;
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Cambiar contraseña - IVSS</title>

    <!-- Recuperar el tema antes de cargar los estilos -->
<script>
(function () {
    try {
        const temaGuardado = localStorage.getItem("ivss-tema");

        if (temaGuardado === "oscuro") {
            document.documentElement.setAttribute("data-tema", "oscuro");
        }
    } catch (error) {
        // Si el almacenamiento no está disponible,
        // se utilizará el modo claro predeterminado.
    }
})();
</script>

    <link rel="icon" type="image/png" href="imagenes/logo.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>

/* =========================================
   COLORES DEL FORMULARIO - MODO CLARO
========================================= */

:root {
    color-scheme: light;

    --fondo-pagina: #F4F7FB;
    --fondo-tarjeta: #FFFFFF;

    --texto-principal: #1E293B;
    --texto-secundario: #526174;
    --texto-encabezado: #183153;

    --borde: #D8E1EC;
    --borde-campo: #315e8b;

    --color-boton: #244A73;
    --color-boton-hover: #183153;

    --fondo-error: #FDECEC;
    --texto-error: #B42318;
    --borde-error: #e4b4b4;

    --fondo-exito: #E8F5EC;
    --texto-exito: #176B45;
    --borde-exito: #a8d5b6;
}


/* =========================================
   COLORES DEL FORMULARIO - MODO OSCURO
========================================= */

html[data-tema="oscuro"] {
    color-scheme: dark;

    --fondo-pagina: #0D1726;
    --fondo-tarjeta: #152338;

    --texto-principal: #EAF1FA;
    --texto-secundario: #B7C4D6;
    --texto-encabezado: #DCE8F5;

    --borde: #334861;
    --borde-campo: #79A9D4;

    --color-boton: #356C9B;
    --color-boton-hover: #2B5A8A;

    --fondo-error: #4B2528;
    --texto-error: #FFAAA5;
    --borde-error: #8D454A;

    --fondo-exito: #183C2C;
    --texto-exito: #91D5AA;
    --borde-exito: #32664A;
}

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
            background: var(--fondo-pagina);
color: var(--texto-principal);
            font-family: 'Montserrat', sans-serif;
        }

        .contenedor {
            width: 100%;
            max-width: 460px;
            padding: 35px;
            background: var(--fondo-tarjeta);
border: 1px solid var(--borde);
            border-radius: 12px;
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
            color: var(--texto-encabezado);
            margin-bottom: 10px;
        }

        .encabezado p {
            color: var(--texto-secundario);
            font-size: 14px;
            line-height: 1.6;
        }

        .campo {
            margin-bottom: 20px;
        }

        .campo label {
            display: block;
            margin-bottom: 9px;
            color: var(--texto-principal);
            font-weight: 600;
            font-size: 14px;
        }

        .campo input {
            width: 100%;
            padding: 13px;
            border: 2px solid var(--borde-campo);
            border-radius: 6px;
            font-size: 15px;
            color: var(--texto-principal);
background: var(--fondo-tarjeta);
        }

        .campo input:focus-visible {
            outline: 2px solid #123b68;
            outline-offset: 2px;
        }

        .requisitos {
            display: block;
            margin-top: 9px;
            color: var(--texto-secundario);
            font-size: 12px;
            line-height: 1.6;
        }

        .boton {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 6px;
            background: var(--color-boton);
            color: #ffffff;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }

        .boton:hover {
            background: var(--color-boton-hover);
        }

        .mensaje {
            padding: 14px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 13px;
            line-height: 1.5;
        }

        .mensaje-error {
            background: var(--fondo-error);
color: var(--texto-error);
border: 1px solid var(--borde-error);
        }

        .mensaje-exito {
            background: var(--fondo-exito);
color: var(--texto-exito);
border: 1px solid var(--borde-exito);
        }

        .volver {
            display: block;
            margin-top: 23px;
            text-align: center;
            color: var(--texto-encabezado);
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

            <h2>Cambiar contraseña</h2>

            <p>
                Para proteger tu cuenta, introduce tu contraseña actual
                y después establece una nueva.
            </p>

        </div>

        <?php if ($exito): ?>

            <div class="mensaje mensaje-exito" role="status">

                ¡Tu contraseña se ha cambiado correctamente!

                <br><br>

                Tu nueva contraseña ya está activa y puedes seguir utilizando
                tu cuenta del Sistema IVSS.

            </div>

            <a href="pagina_principal.php" class="volver">
                Volver a la página principal
            </a>

        <?php else: ?>

            <?php if ($error !== ''): ?>

                <div class="mensaje mensaje-error" role="alert">

                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>

                </div>

            <?php endif; ?>

            <form method="POST" action="cambiar_contrasena.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $_SESSION['csrf_cambiar_contrasena'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >

                <div class="campo">

                    <label for="contrasena_actual">
                        Contraseña actual
                    </label>

                    <input
                        type="password"
                        id="contrasena_actual"
                        name="contrasena_actual"
                        autocomplete="current-password"
                        placeholder="Introduce tu contraseña actual"
                        required
                    >

                </div>

                <div class="campo">

                    <label for="nueva_contrasena">
                        Nueva contraseña
                    </label>

                    <input
                        type="password"
                        id="nueva_contrasena"
                        name="nueva_contrasena"
                        minlength="8"
                        autocomplete="new-password"
                        placeholder="Escribe tu nueva contraseña"
                        required
                    >

                    <small class="requisitos">
                        Mínimo 8 caracteres, una mayúscula, una minúscula,
                        un número y un símbolo especial.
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

            <a href="pagina_principal.php" class="volver">
                ← Volver a la página principal
            </a>

        <?php endif; ?>

    </main>

<script src="script_pagina/script2.js" defer></script>

</body>

</html>
