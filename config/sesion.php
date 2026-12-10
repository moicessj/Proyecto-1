<?php

// Evitar iniciar dos veces la misma sesión
if (session_status() === PHP_SESSION_NONE) {

    // Evitar el uso de identificadores de sesión no válidos
    ini_set('session.use_strict_mode', '1');

    // Permitir únicamente cookies para transmitir la sesión
    ini_set('session.use_only_cookies', '1');

    // Detectar si la conexión utiliza HTTPS
    $usaHTTPS = (
        isset($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== '' &&
        $_SERVER['HTTPS'] !== 'off'
    );

    // Configurar la cookie de sesión
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $usaHTTPS,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    // Iniciar la sesión
    session_start();
}