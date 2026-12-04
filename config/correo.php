
<?php



// Cargar las dependencias instaladas con Composer
require_once dirname(__DIR__) . '/vendor/autoload.php';

// Ubicación privada de las credenciales.
// Proyecto está dentro de www, por eso subimos tres niveles.
$directorioPrivado = dirname(__DIR__, 3)
    . DIRECTORY_SEPARATOR . 'privado'
    . DIRECTORY_SEPARATOR . 'Proyecto';

// Comprobar que existe la carpeta privada
if (!is_dir($directorioPrivado)) {
    throw new RuntimeException(
        'No se encontró la carpeta privada de configuración.'
    );
}

// Cargar las variables del archivo .env
$dotenv = Dotenv\Dotenv::createImmutable($directorioPrivado);
$dotenv->load();

// Comprobar que todas las variables necesarias estén configuradas
$dotenv->required([
    'MAIL_HOST',
    'MAIL_PORT',
    'MAIL_USERNAME',
    'MAIL_PASSWORD',
    'MAIL_FROM_ADDRESS',
    'MAIL_FROM_NAME',
    'APP_URL'
])->notEmpty();


// Entregar la configuración SMTP
return [
    'host' => $_ENV['MAIL_HOST'],
    'port' => (int) $_ENV['MAIL_PORT'],
    'username' => $_ENV['MAIL_USERNAME'],
    'password' => $_ENV['MAIL_PASSWORD'],
    'from_address' => $_ENV['MAIL_FROM_ADDRESS'],
    'from_name' => $_ENV['MAIL_FROM_NAME'],
    'base_url' => rtrim($_ENV['APP_URL'], '/')
];
