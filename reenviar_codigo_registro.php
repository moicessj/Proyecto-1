<?php

require_once __DIR__ . '/config/sesion.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/servicios/CorreoService.php';

// Enviar respuestas JSON
function responderReenvioCodigo($ok, $mensaje, $estado = 200, $extras = [])
{
    http_response_code($estado);

    echo json_encode(
        array_merge([
            'ok' => $ok,
            'mensaje' => $mensaje
        ], $extras),
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

// Aceptar solamente POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    responderReenvioCodigo(
        false,
        'Solicitud no permitida.',
        405
    );

}

// Comprobar protección CSRF
$csrfEnviado = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfEnviado) ||
    empty($_SESSION['csrf_verificar_registro']) ||
    !hash_equals(
        $_SESSION['csrf_verificar_registro'],
        $csrfEnviado
    )
) {

    responderReenvioCodigo(
        false,
        'La solicitud no es válida. Recarga la página.',
        403
    );

}

// Obtener correo pendiente de la sesión
$correoPendiente = $_SESSION['registro_verificacion_correo'] ?? '';

if (
    !is_string($correoPendiente) ||
    $correoPendiente === ''
) {

    responderReenvioCodigo(
        false,
        'No existe un registro pendiente de verificación.',
        400
    );

}

try {

    // Iniciar transacción
    $conexion->beginTransaction();

    // Buscar y bloquear el registro pendiente
    $consulta = $conexion->prepare(
        "SELECT
            id_verificacion,
            nombre_completo,
            correo,
            EXTRACT(
                EPOCH FROM (CURRENT_TIMESTAMP - ultimo_envio)
            ) AS segundos_desde_envio

         FROM public.registro_verificacion

         WHERE LOWER(BTRIM(correo)) = LOWER(:correo)

         LIMIT 1

         FOR UPDATE"
    );

    $consulta->execute([
        'correo' => $correoPendiente
    ]);

    $pendiente = $consulta->fetch(PDO::FETCH_ASSOC);

    // Comprobar que exista
    if (!$pendiente) {

        $conexion->rollBack();

        unset($_SESSION['registro_verificacion_correo']);

        responderReenvioCodigo(
            false,
            'No encontramos un registro pendiente. Inicia nuevamente el registro.',
            404
        );

    }

    // Comprobar intervalo mínimo de 60 segundos
    $tiempoTranscurrido = max(
        0,
        (int) floor((float) $pendiente['segundos_desde_envio'])
    );

    if ($tiempoTranscurrido < 60) {

        $espera = 60 - $tiempoTranscurrido;

        $conexion->rollBack();

        responderReenvioCodigo(
            false,
            'Debes esperar antes de solicitar otro código.',
            429,
            [
                'segundos_espera' => $espera
            ]
        );

    }

    // Generar un nuevo código de seis dígitos
    $codigo = (string) random_int(100000, 999999);

    // Proteger el nuevo código
    $codigoHash = password_hash(
        $codigo,
        PASSWORD_DEFAULT
    );

    // Preparar el nuevo código en la base de datos
    // El cambio permanece pendiente hasta confirmar el envío
    $actualizar = $conexion->prepare(
        "UPDATE public.registro_verificacion

         SET
            codigo_hash = :codigo_hash,
            vence_en = CURRENT_TIMESTAMP + INTERVAL '10 minutes',
            intentos = 0,
            ultimo_envio = CURRENT_TIMESTAMP

         WHERE id_verificacion = :id"
    );

    $actualizar->execute([
        'codigo_hash' => $codigoHash,
        'id' => $pendiente['id_verificacion']
    ]);

    // Preparar contenido del correo
    $nombreSeguro = htmlspecialchars(
        $pendiente['nombre_completo'],
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $asunto = 'Nuevo código de verificación - Sistema IVSS';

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

                <h2>Nuevo código de verificación</h2>

                <p>Hola, ' . $nombreSeguro . '.</p>

                <p>
                    Hemos recibido una solicitud para reenviar
                    el código de verificación de tu cuenta IVSS.
                </p>

                <p>
                    Tu nuevo código es:
                </p>

                <div style="text-align:center;margin:30px 0;">

                    <span style="display:inline-block;background:#f0f4f8;color:#123b68;padding:18px 30px;border-radius:8px;font-size:32px;font-weight:bold;letter-spacing:8px;">'
                        . $codigo .
                    '</span>

                </div>

                <p>
                    Este código tiene una duración de 10 minutos
                    y solamente puede utilizarse una vez.
                </p>

                <p>
                    El código anterior ha sido reemplazado.
                </p>

                <p>
                    Si no solicitaste este correo, puedes ignorarlo.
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

    // Enviar el nuevo código
    $correoEnviado = false;

    try {

        $correoEnviado = CorreoService::enviar(
            $pendiente['correo'],
            $pendiente['nombre_completo'],
            $asunto,
            $contenidoCorreo
        );

    } catch (Throwable $errorCorreo) {

        error_log(
            'Error al reenviar código de registro: '
            . $errorCorreo->getMessage()
        );

    }

    // Si falla el envío, conservar el código anterior
    if (!$correoEnviado) {

        $conexion->rollBack();

        // Registrar el intento para mantener el intervalo de espera
        try {

            $marcarEspera = $conexion->prepare(
                "UPDATE public.registro_verificacion
                 SET ultimo_envio = CURRENT_TIMESTAMP
                 WHERE id_verificacion = :id"
            );

            $marcarEspera->execute([
                'id' => $pendiente['id_verificacion']
            ]);

        } catch (Throwable $errorEspera) {

            error_log(
                'Error al registrar espera de reenvío: '
                . $errorEspera->getMessage()
            );

        }

        responderReenvioCodigo(
            false,
            'No se pudo enviar el nuevo código. Inténtalo nuevamente después de esperar.',
            502,
            [
                'segundos_espera' => 60
            ]
        );

    }

    // Confirmar el nuevo código únicamente si el correo se envió
    $conexion->commit();

    responderReenvioCodigo(
        true,
        'Hemos enviado un nuevo código a tu correo electrónico.'
    );

} catch (Throwable $e) {

    // Revertir operaciones ante errores
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log(
        'Error al procesar reenvío de código: '
        . $e->getMessage()
    );

    responderReenvioCodigo(
        false,
        'No se pudo procesar el reenvío. Inténtalo nuevamente.',
        500
    );

}

?>
