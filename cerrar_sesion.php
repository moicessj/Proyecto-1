<?php

require_once __DIR__ . '/config/sesion.php';

// Solo permitir solicitudes POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método de solicitud no permitido.');
}

// Verificar protección CSRF
$csrfEnviado = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfEnviado) ||
    empty($_SESSION['csrf_cerrar_sesion']) ||
    !hash_equals($_SESSION['csrf_cerrar_sesion'], $csrfEnviado)
) {
    http_response_code(403);
    exit('La solicitud no es válida.');
}

// Eliminar todas las variables de sesión
$_SESSION = [];

// Destruir la sesión
session_destroy();

if (ini_get("session.use_cookies")) {
    $parametrosCookie = session_get_cookie_params();
    setcookie(
        session_name(),
        "",
        time() - 42000,
        $parametrosCookie["path"],
        $parametrosCookie["domain"],
        $parametrosCookie["secure"],
        $parametrosCookie["httponly"]
    );
}

// Regresar al login
header("Location: index.php");
exit();

?>