
<?php

session_start();
$mensajeContrasena = $_SESSION["mensaje_contrasena"] ?? "";

unset($_SESSION["mensaje_contrasena"]);
require_once __DIR__ . "/conexion.php";

// Token CSRF para el formulario de recuperación
if (empty($_SESSION['csrf_recuperacion'])) {
    $_SESSION['csrf_recuperacion'] = bin2hex(random_bytes(32));
}

// Recuperar mensajes temporales
$mensajeRegistro = $_SESSION["mensaje_registro"] ?? "";
$tipoMensajeRegistro = $_SESSION["tipo_mensaje_registro"] ?? "";

unset($_SESSION["mensaje_registro"], $_SESSION["tipo_mensaje_registro"]);

// Errores individuales del registro
$erroresRegistroVacios = [
    "usuario" => "",
    "correo" => "",
    "contrasena" => "",
    "confirmar_contrasena" => ""
];
$erroresRegistro = $_SESSION["errores_registro"] ?? $erroresRegistroVacios;
unset($_SESSION["errores_registro"]);

// Errores individuales del inicio de sesión
$erroresLoginVacios = [
    "correo" => "",
    "contrasena" => ""
];
$erroresLogin = $_SESSION["errores_login"] ?? $erroresLoginVacios;
unset($_SESSION["errores_login"]);

$valoresRegistro = $_SESSION["valores_registro"] ?? [];
unset($_SESSION["valores_registro"]);
$valoresLogin = $_SESSION["valores_login"] ?? [];
unset($_SESSION["valores_login"]);

$nombreCompleto = $valoresRegistro["nombre_completo"] ?? "";
$correo = $valoresRegistro["correo"] ?? "";
$contrasena = "";
$mensajeLogin = "";

// Conservar los valores del inicio de sesión
$correoLogin = $valoresLogin["correo"] ?? "";
$contrasenaLogin = "";

// Dominios permitidos
$dominiosCorreoPermitidos = [
    "@gmail.com",
    "@hotmail.com"
];

// Separar correo del registro
$correoRegistroLocal = $correo;
$dominioRegistro = "@gmail.com";

foreach ($dominiosCorreoPermitidos as $dominio) {

    if (
        $correo !== "" &&
        strtolower(substr($correo, -strlen($dominio))) === $dominio
    ) {

        $correoRegistroLocal = substr(
            $correo,
            0,
            -strlen($dominio)
        );

        $dominioRegistro = $dominio;
        break;
    }
}

// Separar correo del inicio de sesión
$correoLoginLocal = $correoLogin;
$dominioLogin = "@gmail.com";

foreach ($dominiosCorreoPermitidos as $dominio) {

    if (
        $correoLogin !== "" &&
        strtolower(substr($correoLogin, -strlen($dominio))) === $dominio
    ) {

        $correoLoginLocal = substr(
            $correoLogin,
            0,
            -strlen($dominio)
        );

        $dominioLogin = $dominio;
        break;
    }
}

// ==========================================
// PROCESAR REGISTRO
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["registrar"])) {

    $erroresRegistro = $erroresRegistroVacios;

    $nombreCompleto = isset($_POST["nombre_completo"]) && is_string($_POST["nombre_completo"])
        ? trim($_POST["nombre_completo"])
        : "";

    // Obtener la parte escrita del correo
$correoLocal = isset($_POST["correo_local"]) && is_string($_POST["correo_local"])
    ? trim($_POST["correo_local"])
    : "";

// Obtener el dominio seleccionado
$dominioCorreo = isset($_POST["dominio_correo"]) && is_string($_POST["dominio_correo"])
    ? strtolower(trim($_POST["dominio_correo"]))
    : "";

// Comprobar que el dominio esté permitido
if (!in_array($dominioCorreo, $dominiosCorreoPermitidos, true)) {
    $dominioCorreo = "";
}

// Construir el correo completo
$correo = $correoLocal . $dominioCorreo;

    $contrasena = isset($_POST["contrasena"]) && is_string($_POST["contrasena"])
        ? $_POST["contrasena"]
        : "";

    $confirmarContrasena = isset($_POST["confirmar_contrasena"]) && is_string($_POST["confirmar_contrasena"])
        ? $_POST["confirmar_contrasena"]
        : "";

    // ==========================================
// VALIDAR CAMPOS DEL REGISTRO
// ==========================================

// Validar usuario
if ($nombreCompleto === "") {

    $erroresRegistro["usuario"] = "Escribe tu nombre completo.";

} elseif (!preg_match("/^[\p{L}\p{M} .'-]{2,100}$/u", $nombreCompleto)) {

    $erroresRegistro["usuario"] = "Introduce un nombre válido. Utiliza solamente letras, espacios y caracteres permitidos.";
}


// Validar correo
if ($correoLocal === "" || $dominioCorreo === "") {

    $erroresRegistro["correo"] = "Escribe tu correo electrónico.";

} elseif (strlen($correoLocal) > 64 || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {

    $erroresRegistro["correo"] = "El formato del correo no es válido.";

}


// Validar contraseña
$patron = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s]).{8,}$/';


// ==========================================
// VALIDAR CONTRASEÑA
// ==========================================

$requisitosFaltantes = [];

if ($contrasena === "") {

    $erroresRegistro["contrasena"] = "Escribe una contraseña.";

} else {

    // Comprobar longitud
    if (strlen($contrasena) < 8) {
        $requisitosFaltantes[] = "8 caracteres mínimo";
    }

    // Comprobar mayúscula
    if (!preg_match('/[A-Z]/', $contrasena)) {
        $requisitosFaltantes[] = "una mayúscula";
    }

    // Comprobar minúscula
    if (!preg_match('/[a-z]/', $contrasena)) {
        $requisitosFaltantes[] = "una minúscula";
    }

    // Comprobar número
    if (!preg_match('/[0-9]/', $contrasena)) {
        $requisitosFaltantes[] = "un número";
    }

    // Comprobar símbolo especial
    if (!preg_match('/[^A-Za-z0-9\s]/', $contrasena)) {
        $requisitosFaltantes[] = "un símbolo especial";
    }

    // Construir mensaje con los requisitos incumplidos
    if (!empty($requisitosFaltantes)) {

        $erroresRegistro["contrasena"] =
            "A la contraseña le falta: " .
            implode(" · ", $requisitosFaltantes) . ".";

    }

}

// Validar confirmación de contraseña

if ($confirmarContrasena === "") {

    $erroresRegistro["confirmar_contrasena"] = "Confirma tu contraseña.";

} elseif ($contrasena === "") {

    $erroresRegistro["confirmar_contrasena"] = "Escribe primero una contraseña.";

} elseif ($contrasena !== $confirmarContrasena) {

    $erroresRegistro["confirmar_contrasena"] = "Las contraseñas no coinciden.";

}
// ==========================================
// GUARDAR REGISTRO SI TODO ESTÁ CORRECTO
// ==========================================

if (
    $erroresRegistro["usuario"] === "" &&
    $erroresRegistro["correo"] === "" &&
    $erroresRegistro["contrasena"] === ""
    && $erroresRegistro["confirmar_contrasena"] === ""
) {

    try {

        // Comprobar si el correo ya existe
        $verificar = $conexion->prepare(
            "SELECT 1
             FROM public.usuario
             WHERE LOWER(BTRIM(correo)) = LOWER(:correo)
             LIMIT 1"
        );

        $verificar->execute([
            "correo" => $correo
        ]);

        if ($verificar->fetchColumn() !== false) {

            $erroresRegistro["correo"] = "Este correo ya está registrado.";

        } else {

            // Insertar nuevo usuario
           $consulta = $conexion->prepare(
    "INSERT INTO public.usuario
    (\"nombre_Completo\", correo, contrasena, rol)
    VALUES (:nombre_completo, :correo, :contrasena, 'solicitante')"
);

$consulta->execute([
    "nombre_completo" => $nombreCompleto,
    "correo" => $correo,
    "contrasena" => password_hash($contrasena, PASSWORD_DEFAULT)
]);
            
           

            // Registro exitoso
            $_SESSION["mensaje_registro"] = "Registro guardado correctamente.";
            $_SESSION["tipo_mensaje_registro"] = "success";

            header("Location: index.php?form=login");
            exit;

        }

    } catch (PDOException $e) {

        error_log("Error al registrar usuario: " . $e->getMessage());

        // Error por correo duplicado en PostgreSQL
        if ($e->getCode() === "23505") {

            $erroresRegistro["correo"] = "Este correo ya está registrado.";

        } else {

            $mensajeRegistro = "No se pudo guardar el registro. Inténtalo nuevamente.";
            $tipoMensajeRegistro = "error";

        }

    }

}

}



// ==========================================
// PROCESAR INICIO DE SESIÓN
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["iniciar_sesion"])) {

    $erroresLogin = $erroresLoginVacios;
   $correoLocalLogin = isset($_POST["correo_local"]) && is_string($_POST["correo_local"])
    ? trim($_POST["correo_local"])
    : "";

$dominioCorreoLogin = isset($_POST["dominio_correo"]) && is_string($_POST["dominio_correo"])
    ? strtolower(trim($_POST["dominio_correo"]))
    : "";

if (!in_array($dominioCorreoLogin, $dominiosCorreoPermitidos, true)) {
    $dominioCorreoLogin = "";
}

// Construir el correo completo
$correoLogin = $correoLocalLogin . $dominioCorreoLogin;

    $contrasenaLogin = $_POST["contrasena"] ?? "";

    // Validar correo
    if ($correoLocalLogin === "" || $dominioCorreoLogin === "") {

    $erroresLogin["correo"] = "Escribe tu correo electrónico.";

} elseif (strlen($correoLocalLogin) > 64 || !filter_var($correoLogin, FILTER_VALIDATE_EMAIL)) {

    $erroresLogin["correo"] = "El formato del correo no es válido.";

}

    // Validar contraseña
    if ($contrasenaLogin === "") {

        $erroresLogin["contrasena"] = "Escribe tu contraseña.";

    }


    // Consultar solamente si los campos están completos
    if (
        $erroresLogin["correo"] === "" &&
        $erroresLogin["contrasena"] === ""
    ) {

        $consulta = $conexion->prepare(
    "SELECT
        id_usuario,
        \"nombre_Completo\",
        correo,
        contrasena,
        rol,
        CASE
            WHEN activo IS TRUE THEN 1
            ELSE 0
        END AS activo
     FROM public.usuario
     WHERE correo = :correo"
);

        $consulta->execute([
            "correo" => $correoLogin
        ]);

       


        // Comprobar si existe el correo
$usuario = $consulta->fetch();

// Comprobar si existe la cuenta
if (!$usuario) {

    $erroresLogin["correo"] = "No existe una cuenta registrada con este correo.";

} elseif (!password_verify($contrasenaLogin, $usuario["contrasena"])) {

    $erroresLogin["contrasena"] = "La contraseña es incorrecta.";

} elseif ((int)$usuario["activo"] !== 1) {

    $erroresLogin["correo"] = "Esta cuenta está desactivada. Contacta con un administrador.";

} elseif (!in_array($usuario["rol"], ["solicitante", "administrador"], true)) {

    $erroresLogin["correo"] = "La cuenta no tiene un rol válido. Contacta al administrador.";

} else {

    // Inicio de sesión exitoso: regenerar ID de sesión por seguridad
    session_regenerate_id(true);

    // Guardar las variables de sesión necesarias incluyendo el rol verificado
    $_SESSION["id_usuario"] = $usuario["id_usuario"];
    $_SESSION["correo"] = $usuario["correo"];
    $_SESSION["usuario"] = $usuario["nombre_Completo"];
    $_SESSION["rol"] = $usuario["rol"];

    // Redirigir a la página principal
    header("Location: pagina_principal.php");
    exit;
}
        }

    }


if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["registrar"])) {
    $_SESSION["errores_registro"] = $erroresRegistro;
    $_SESSION["valores_registro"] = [
        "nombre_completo" => $nombreCompleto,
        "correo" => $correo
    ];

    if ($mensajeRegistro !== "") {
        $_SESSION["mensaje_registro"] = $mensajeRegistro;
        $_SESSION["tipo_mensaje_registro"] = $tipoMensajeRegistro;
    }

    header("Location: index.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["iniciar_sesion"])) {
    $_SESSION["errores_login"] = $erroresLogin;
    $_SESSION["valores_login"] = [
        "correo" => $correoLogin
    ];

    header("Location: index.php?form=login");
    exit;
}

$mostrarFormularioLogin = (
    ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["iniciar_sesion"])) ||
    (isset($_GET["form"]) && $_GET["form"] === "login")
);

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="estilos/style.css">

    <title>Reportes del IVSS</title>
     <link rel="icon" type="image/png" href="imagenes/logo.png">

</head>

<body>

    <!-- ==================================
         FORMULARIO DE REGISTRO
    =================================== -->

    <div class="container-form register <?= $mostrarFormularioLogin ? 'hide' : '' ?>">
        <div class="information">

            <div class="info-childs">

            <img
    src="imagenes/logo.png"
    alt="Logo del IVSS"
    class="logo-bienvenida"
>

                <h2>Bienvenidos</h2>

                <p>
                    <strong>
                        Para unirte a nuestra comunidad por favor inicia sesión con tus datos
                    </strong>
                </p>

                <input type="button" value="Iniciar sesión" id="show-login">

            </div>

        </div>

        <div class="form-information">

            <div class="form-information-childs">

                <h2>Crear una cuenta</h2>

                <div class="icons">
                </div>

                <p><strong>Usa tu email para registrarte</strong></p>

                <!-- Mensaje del registro -->
                <?php if ($mensajeLogin !== ""): ?>
        <p class="form-message error" role="alert">
            <?= htmlspecialchars($mensajeLogin, ENT_QUOTES, "UTF-8") ?>
        </p>
    <?php endif; ?>

                <form class="form" method="POST" action="index.php" novalidate id="formRegistro">

                    <div class="campo">

                        <h4>Usuario:</h4>

                        <label>
                            



                            <img src="imagenes/usuario.png" alt="" aria-hidden="true">

                            <input
                                type="text"
                                id="nombreCompleto"
                                name="nombre_completo"
                                placeholder="Ingrese su Nombre Completo"
                                maxlength="100"
                                required
                                minlength="2"
                                pattern="[\p{L}\p{M} .'-]{2,100}"
                                value="<?= htmlspecialchars($nombreCompleto, ENT_QUOTES, "UTF-8") ?>"
                            >

                        </label>
                        <small
                             id="errorNombre"
                             class="error-campo <?= $erroresRegistro["usuario"] !== "" ? "visible" : "" ?>"
                              role="status"
                                aria-live="polite">

                                <?= htmlspecialchars(
                                    $erroresRegistro["usuario"] !== ""
                                         ? $erroresRegistro["usuario"]
                                        : "Escribe tu nombre completo.",
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>

                            </small>

                    </div>

                    <div class="campo">

                        <h4>Correo:</h4>

                       

                            <div class="correo-control">

    <img src="imagenes/email.png" alt="" aria-hidden="true">

    <input
        type="text"
        id="correoRegistro"
        name="correo_local"
        class="correo-local"
        placeholder="Ingrese su correo"
        maxlength="64"
        pattern="[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]+"
        autocomplete="username"
        aria-label="Nombre del correo electrónico"
        required
        value="<?= htmlspecialchars($correoRegistroLocal, ENT_QUOTES, "UTF-8") ?>"
    >

    <select
        id="dominioCorreoRegistro"
        name="dominio_correo"
        class="dominio-correo"
        aria-label="Dominio del correo"
    >

        <option value="@gmail.com" <?= $dominioRegistro === "@gmail.com" ? "selected" : "" ?>>
            @gmail.com
        </option>

        <option value="@hotmail.com" <?= $dominioRegistro === "@hotmail.com" ? "selected" : "" ?>>
            @hotmail.com
        </option>

    </select>

</div>

                        

                        <!-- Aquí aparecerá el mensaje de validación -->
                        <span
                            id="mensajeCorreo"
                            class="mensaje-correo <?= $erroresRegistro["correo"] !== "" ? "visible error" : "" ?>"
                            role="status"
                            aria-live="polite">

                            <?= htmlspecialchars(
                                $erroresRegistro["correo"],
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>

                        </span>

                    </div>

                    <div class="campo">

                        <h4>Contraseña:</h4>
                            <div class="password-control">
                        <label>

                            <img src="imagenes/candado.png" alt="" aria-hidden="true">

                            <input
                                type="password"
                                name="contrasena"
                                placeholder="Ingrese su contraseña"
                                id="contrasenaRegistro"
                                minlength="8"
                                pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s]).{8,}"
                                required
                            >
                        </label>
                        

<button
    type="button"
    class="toggle-password"
    data-target="contrasenaRegistro"
    aria-label="Mostrar contraseña"
    aria-pressed="false"
>
    <svg class="icon-eye" viewBox="0 0 24 24"
         fill="none" stroke="currentColor"
         stroke-width="2"
         stroke-linecap="round"
         stroke-linejoin="round"
         aria-hidden="true">

        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
        <circle cx="12" cy="12" r="3"/>

    </svg>

    <svg class="icon-eye-off" viewBox="0 0 24 24"
         fill="none" stroke="currentColor"
         stroke-width="2"
         stroke-linecap="round"
         stroke-linejoin="round"
         aria-hidden="true">

        <path d="m3 3 18 18"/>
        <path d="M10.58 10.58a2 2 0 0 0 2.83 2.83"/>
        <path d="M9.88 5.2A10.8 10.8 0 0 1 12 5c6.2 0 9.5 7 9.5 7a16 16 0 0 1-4.1 4.8"/>
        <path d="M6.6 6.6A16 16 0 0 0 2.5 12s3.3 7 9.5 7a10.8 10.8 0 0 0 2.1-.2"/>

    </svg>
</button>
</div>

         <small id="errorContrasena" class="error-campo requisitos-contrasena">
             <span id="reqLongitud">8 caracteres mínimo</span>
            
            <span id="reqMayuscula">Una mayúscula</span>
            
            <span id="reqMinuscula">Una minúscula</span>
                   
            <span id="reqNumero">Un número</span>
           
             <span id="reqSimbolo">Un símbolo especial</span>
        </small>

        <small
    id="errorContrasenaServidor"
    class="error-campo <?= $erroresRegistro["contrasena"] !== "" ? "visible" : "" ?>"
    role="alert">

    <?= htmlspecialchars(
        $erroresRegistro["contrasena"],
        ENT_QUOTES,
        "UTF-8"
    ) ?>

</small>

                       

                    </div>

<div class="campo">

    <h4>Confirmar contraseña:</h4>

    <label>
        <img src="imagenes/candado.png" alt="" aria-hidden="true">

        <input
            type="password"
            id="confirmarContrasenaRegistro"
            name="confirmar_contrasena"
            placeholder="Repita su contraseña"
            autocomplete="new-password"
            required
        >
    </label>

   <small
    id="errorConfirmarContrasena"
    class="error-campo <?= $erroresRegistro["confirmar_contrasena"] !== "" ? "visible" : "" ?>"
    role="status"
    aria-live="polite">

    <?= htmlspecialchars(
        $erroresRegistro["confirmar_contrasena"] !== ""
            ? $erroresRegistro["confirmar_contrasena"]
            : "Las contraseñas no coinciden.",
        ENT_QUOTES,
        "UTF-8"
    ) ?>

</small>

</div>

                    <input type="submit" name="registrar" value="Registrar">

                </form>

            </div>

        </div>

    </div>


    <!-- ==================================
         FORMULARIO DE INICIO DE SESIÓN
    =================================== -->
    <div class="container-form login <?= $mostrarFormularioLogin ? '' : 'hide' ?>">

        <div class="information">

            <div class="info-childs">

                        <img
    src="imagenes/logo.png"
    alt="Logo del IVSS"
    class="logo-bienvenida"
>

                <h2>¡Bienvenido!</h2>

                <p>
                    <strong>
                        Si aun no tienes una cuenta por favor registrese aqui
                    </strong>
                </p>

                <input type="button" value="Registrarse" id="show-register">

            </div>

        </div>

        <div class="form-information">

            <div class="form-information-childs">

                <h2>Inicio de sesión</h2>

                <div class="icons">
                </div>

                <p><strong>Entra con tu cuenta</strong></p>

                <p
                    class="form-message <?= $tipoMensajeRegistro === "success" ? "visible success" : "" ?>"
                    role="status"
                    aria-live="polite">

                    <?= $tipoMensajeRegistro === "success"
                        ? htmlspecialchars($mensajeRegistro, ENT_QUOTES, "UTF-8")
                        : "" ?>

                </p>

                <?php if ($mensajeLogin !== ""): ?>

                    <p class="form-message error" role="alert">
                        <?= htmlspecialchars($mensajeLogin, ENT_QUOTES, "UTF-8") ?>
                    </p>

                <?php endif; ?>

                <form class="form" method="POST" action="index.php" novalidate>

                    <div class="campo">

                        <h4>Correo:</h4>

                       

                            <div class="correo-control">

    <img src="imagenes/email.png" alt="" aria-hidden="true">

    <input
        type="text"
        id="correoLogin"
        name="correo_local"
        class="correo-local"
        placeholder="Ingrese su correo"
        maxlength="64"
        pattern="[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]+"
        autocomplete="username"
        aria-label="Nombre del correo electrónico"
        required
        value="<?= htmlspecialchars($correoLoginLocal, ENT_QUOTES, "UTF-8") ?>"
    >

    <select
        id="dominioCorreoLogin"
        name="dominio_correo"
        class="dominio-correo"
        aria-label="Dominio del correo"
    >

        <option value="@gmail.com" <?= $dominioLogin === "@gmail.com" ? "selected" : "" ?>>
            @gmail.com
        </option>

        <option value="@hotmail.com" <?= $dominioLogin === "@hotmail.com" ? "selected" : "" ?>>
            @hotmail.com
        </option>

    </select>

</div>

                        
         <small
    id="errorCorreoLogin"
    class="error-campo <?= $erroresLogin["correo"] !== "" ? "visible" : "" ?>"
    role="status"
    aria-live="polite">

    <?= htmlspecialchars(
        $erroresLogin["correo"] !== ""
            ? $erroresLogin["correo"]
            : "Escribe tu correo electrónico.",
        ENT_QUOTES,
        "UTF-8"
    ) ?>

</small>

                    </div>

                    <div class="campo">

                        <h4>Contraseña:</h4>
                        <div class="password-control">

                        <label>

                            <img src="imagenes/candado.png" alt="" aria-hidden="true">

                            <input
                            type="password"
                            name="contrasena"
                            id="contrasena"
                            minlength="8"
                            pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s]).{8,}"
                            title="La contraseña debe tener mínimo 8 caracteres, una mayúscula, una minúscula, un número y un símbolo."
                            placeholder="Ingrese una contraseña"
                            required>


                        </label>
                        

                        <button
    type="button"
    class="toggle-password"
    data-target="contrasena"
    aria-label="Mostrar contraseña"
    aria-pressed="false"
>
    <svg class="icon-eye" viewBox="0 0 24 24"
         fill="none" stroke="currentColor"
         stroke-width="2"
         stroke-linecap="round"
         stroke-linejoin="round"
         aria-hidden="true">

        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
        <circle cx="12" cy="12" r="3"/>

    </svg>

    <svg class="icon-eye-off" viewBox="0 0 24 24"
         fill="none" stroke="currentColor"
         stroke-width="2"
         stroke-linecap="round"
         stroke-linejoin="round"
         aria-hidden="true">

        <path d="m3 3 18 18"/>
        <path d="M10.58 10.58a2 2 0 0 0 2.83 2.83"/>
        <path d="M9.88 5.2A10.8 10.8 0 0 1 12 5c6.2 0 9.5 7 9.5 7a16 16 0 0 1-4.1 4.8"/>
        <path d="M6.6 6.6A16 16 0 0 0 2.5 12s3.3 7 9.5 7a10.8 10.8 0 0 0 2.1-.2"/>

    </svg>
</button>
</div>

    <small
    id="errorContrasenaLogin"
    class="error-campo <?= $erroresLogin["contrasena"] !== "" ? "visible" : "" ?>"
    role="status"
    aria-live="polite">

    <?= htmlspecialchars(
        $erroresLogin["contrasena"] !== ""
            ? $erroresLogin["contrasena"]
            : "Escribe tu contraseña.",
        ENT_QUOTES,
        "UTF-8"
    ) ?>

</small>

                    </div>


<button
    type="button"
    id="abrir-modal-recuperacion"
    class="enlace-recuperacion"
    aria-haspopup="dialog"
    aria-controls="modal-recuperacion"
    aria-expanded="false"
>
    ¿Olvidaste tu contraseña?
</button>


                    <input
                        type="submit"
                        name="iniciar_sesion"
                        value="Entrar"
                    >

                </form>

            </div>

        </div>

    </div>


<!-- =====================================
     MODAL DE RECUPERACIÓN DE CONTRASEÑA
===================================== -->

<dialog
    id="modal-recuperacion"
    class="modal-recuperacion"
    aria-labelledby="titulo-modal-recuperacion"
>
    <div class="contenido-modal-recuperacion">

        <div class="encabezado-modal-recuperacion">

            <div>
                <h2 id="titulo-modal-recuperacion">
                    Recuperar contraseña
                </h2>

                <p>
                    Introduce el correo electrónico asociado a tu cuenta.
                    Te enviaremos un enlace para restablecer tu contraseña.
                </p>
            </div>

            <button
                type="button"
                id="cerrar-modal-recuperacion"
                class="cerrar-modal-recuperacion"
                aria-label="Cerrar ventana"
            >
                &times;
            </button>

        </div>

        <form
            id="form-recuperacion"
            action="recuperar_contrasena.php"
            method="POST"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_recuperacion'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="campo-recuperacion">

                <label for="correo-local-recuperacion">
                    Correo electrónico
                </label>

                <div class="correo-control-recuperacion">

                    <input
                        type="text"
                        id="correo-local-recuperacion"
                        name="correo_local"
                        placeholder="Ingrese su correo"
                        maxlength="64"
                        pattern="[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]+"
                        autocomplete="email"
                        required
                    >

                    <select
                        id="dominio-correo-recuperacion"
                        name="dominio_correo"
                        aria-label="Dominio del correo"
                        required
                    >
                        <option value="@gmail.com">@gmail.com</option>
                        <option value="@hotmail.com">@hotmail.com</option>
                    </select>

                </div>

            </div>

            <p class="ayuda-modal-recuperacion">
                El enlace tendrá una validez de 30 minutos y solamente
                podrá utilizarse una vez.
            </p>

            <p
                id="mensaje-modal-recuperacion"
                class="mensaje-modal-recuperacion"
                role="status"
                aria-live="polite"
            ></p>

            <div class="acciones-modal-recuperacion">

                <button type="submit" id="enviar-recuperacion">
                    Enviar enlace de recuperación
                </button>

                <button
                    type="button"
                    id="cancelar-recuperacion"
                >
                    Cancelar
                </button>

            </div>

        </form>

    </div>
</dialog>


    <script src="js/script.js"></script>

</body>

</html>
