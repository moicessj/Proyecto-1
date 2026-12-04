
<?php

// Permitir la prueba solamente desde la terminal
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso no permitido.');
}

// Cargar el servicio de correo
require_once __DIR__ . '/../servicios/CorreoService.php';

// Correo personal donde recibirás la prueba
$destinatario = 'moicessj@gmail.com';

$nombre = 'Usuario de prueba';

$asunto = 'Prueba de correo SMTP - Sistema IVSS';

$mensaje = '
    <h2>¡Correo enviado correctamente!</h2>
    <p>El Sistema de Mesa de Ayuda IVSS ya puede enviar correos.</p>
    <p>La conexión SMTP está funcionando correctamente.</p>
';

// Ejecutar el envío
$resultado = CorreoService::enviar(
    $destinatario,
    $nombre,
    $asunto,
    $mensaje
);

// Mostrar el resultado
if ($resultado) {

    echo "Correo enviado correctamente.\n";
    echo "Revisa la bandeja de entrada.";

} else {

    echo "No se pudo enviar el correo.\n";
    echo "Revisa los registros de errores de PHP.";
}
