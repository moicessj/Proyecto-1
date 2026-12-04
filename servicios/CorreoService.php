
<?php



use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../vendor/autoload.php';

class CorreoService
{
    public static function enviar(
        string $destinatario,
        string $nombre,
        string $asunto,
        string $mensaje,
        ?string $adjunto = null
    ): bool {

        try {

            // Comprobar que el correo destinatario sea válido
            if (!filter_var($destinatario, FILTER_VALIDATE_EMAIL)) {
                return false;
            }

            // Obtener la configuración privada de Gmail
            $config = require __DIR__ . '/../config/correo.php';

            // Crear instancia de PHPMailer
            $mail = new PHPMailer(true);

            // Configurar conexión SMTP
            $mail->isSMTP();
            $mail->Host = $config['host'];
            $mail->SMTPAuth = true;
            $mail->Username = $config['username'];
            $mail->Password = $config['password'];

            // Cifrado de conexión
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $config['port'];

            // Configuración general
            $mail->CharSet = 'UTF-8';
            $mail->Timeout = 15;
            $mail->SMTPDebug = 0;

            // Remitente
            $mail->setFrom(
                $config['from_address'],
                $config['from_name']
            );

            // Destinatario
            $mail->addAddress(
                $destinatario,
                $nombre
            );

            // Contenido del correo
            $mail->isHTML(true);
            $mail->Subject = $asunto;
            $mail->Body = $mensaje;

            $mail->AltBody = html_entity_decode(
                strip_tags($mensaje),
                ENT_QUOTES,
                'UTF-8'
            );

            // Adjunto opcional
            if ($adjunto !== null) {
                $mail->addAttachment($adjunto);
            }

            // Enviar correo
            $mail->send();

            return true;

        
} catch (\Throwable $e) {

    // Registrar el error en los registros de PHP
    $detalle = 'Error en el servicio de correo: ' . $e->getMessage();

    error_log($detalle);

    
    

    return false;
}

    }
}
