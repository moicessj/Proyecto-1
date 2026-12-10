
<?php

// Cargar las dependencias de Composer
require_once __DIR__ . '/vendor/autoload.php';

// Ubicación del archivo privado .env
$directorioPrivado = dirname(__DIR__, 2)
    . DIRECTORY_SEPARATOR . 'privado'
    . DIRECTORY_SEPARATOR . 'Proyecto';

try {

    // Comprobar que exista la carpeta privada
    if (!is_dir($directorioPrivado)) {
        throw new RuntimeException(
            'No se encontró la carpeta privada.'
        );
    }

    // Cargar las variables de entorno
    $dotenv = Dotenv\Dotenv::createImmutable($directorioPrivado);
    $dotenv->load();

    // Comprobar que existan las credenciales
    $dotenv->required([
        'DB_HOST',
        'DB_PORT',
        'DB_NAME',
        'DB_USER',
        'DB_PASSWORD'
    ])->notEmpty();

    // Obtener las credenciales actuales
    $host = $_ENV['DB_HOST'];
    $port = (int) $_ENV['DB_PORT'];
    $dbname = $_ENV['DB_NAME'];
    $user = $_ENV['DB_USER'];
    $password = $_ENV['DB_PASSWORD'];

    // Conexión con PostgreSQL mediante PDO
    $conexion = new PDO(
        "pgsql:host=$host;port=$port;dbname=$dbname",
        $user,
        $password
    );

    // Configuración de seguridad de PDO
    $conexion->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $conexion->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

    $conexion->setAttribute(
        PDO::ATTR_EMULATE_PREPARES,
        false
    );

} catch (Throwable $e) {

    // Registrar detalles técnicos sin mostrarlos al usuario
    error_log(
        "Error de conexión PostgreSQL: " . $e->getMessage()
    );

    http_response_code(500);

    exit(
        "No se pudo conectar con la base de datos PostgreSQL."
    );
}

?>
