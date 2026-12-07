const btnShowLogin = document.getElementById("show-login");
const btnShowRegister = document.getElementById("show-register");
const formRegister = document.querySelector(".register");
const formLogin = document.querySelector(".login");

document.addEventListener("keydown", (event) => {
    if (event.key === "Tab") {
        document.body.classList.add("keyboard-navigation");
    }
});

document.addEventListener("pointerdown", () => {
    document.body.classList.remove("keyboard-navigation");
});

btnShowLogin.addEventListener("click", () => {
    formRegister.classList.add("hide");
    formLogin.classList.remove("hide");
});

btnShowRegister.addEventListener("click", () => {
    formLogin.classList.add("hide");
    formRegister.classList.remove("hide");
});

// =====================================
// VALIDACIÓN DEL CORREO EN REGISTRO
// =====================================

const correoRegistro = document.getElementById("correoRegistro");

const dominioCorreoRegistro = document.getElementById("dominioCorreoRegistro");

const mensajeCorreo = document.getElementById("mensajeCorreo");

if (correoRegistro && dominioCorreoRegistro && mensajeCorreo) {

    // Construir el correo completo
    function obtenerCorreoCompleto() {

        return correoRegistro.value.trim() +
               dominioCorreoRegistro.value;

    }

    // Comprobar el formato del correo completo
    function verificarFormatoCorreo(correo) {

        const comprobador = document.createElement("input");

        comprobador.type = "email";

        comprobador.value = correo;

        return comprobador.checkValidity();

    }

    // Consultar si el correo ya existe
    // Consultar si el correo ya existe
async function comprobarCorreoRegistro() {

    const parteLocal = correoRegistro.value.trim();

    // Si está vacío, limpiar el mensaje
    if (parteLocal === "") {

        mensajeCorreo.textContent = "";
        mensajeCorreo.className = "mensaje-correo";

        return;
    }

    // Validar la parte escrita
    if (!correoRegistro.checkValidity()) {

        mensajeCorreo.textContent =
            "Ingresa una parte válida del correo.";

        mensajeCorreo.className =
            "mensaje-correo visible error";

        return;
    }

    // Obtener el correo completo
    const correo = obtenerCorreoCompleto();

    // Validar el correo completo
    if (!verificarFormatoCorreo(correo)) {

        mensajeCorreo.textContent =
            "Ingresa un correo válido.";

        mensajeCorreo.className =
            "mensaje-correo visible error";

        return;
    }

    // Preparar información para PHP
    const datos = new FormData();

    datos.append("correo", correo);

    try {

        const response = await fetch("validar_correo.php", {

            method: "POST",

            body: datos

        });

        if (!response.ok) {

            throw new Error("Error del servidor");

        }

        const data = await response.json();

        mensajeCorreo.textContent = data.mensaje;

        if (data.existe) {

            mensajeCorreo.className =
                "mensaje-correo visible error";

        } else {

            mensajeCorreo.className =
                "mensaje-correo visible success";

        }

    } catch (error) {

        mensajeCorreo.textContent =
            "No se pudo comprobar el correo.";

        mensajeCorreo.className =
            "mensaje-correo visible error";

        console.error(error);

    }

}
    // Validar cuando el usuario sale del campo
    correoRegistro.addEventListener(
        "blur",
        comprobarCorreoRegistro
    );

    // Volver a validar cuando cambia el dominio
    dominioCorreoRegistro.addEventListener(
        "change",
        comprobarCorreoRegistro
    );

    // Limpiar mensajes mientras escribe
    correoRegistro.addEventListener("input", function () {

        mensajeCorreo.textContent = "";

        mensajeCorreo.className = "mensaje-correo";

    });

}

document.addEventListener("DOMContentLoaded", function () {

    const formulario = document.getElementById("formRegistro");

  // =====================================
// MOSTRAR Y OCULTAR CONTRASEÑAS
// =====================================

const botonesMostrar = document.querySelectorAll(".toggle-password");

botonesMostrar.forEach(function (boton) {

    boton.addEventListener("click", function () {

        // Obtener el identificador del campo
        const idCampo = boton.dataset.target;

        // Buscar el campo correspondiente
        const campo = document.getElementById(idCampo);

        if (!campo) return;

        // Comprobar si está oculto
        const mostrar = campo.type === "password";

        // Mostrar u ocultar la contraseña
        campo.type = mostrar ? "text" : "password";

        // Cambiar el icono
        boton.classList.toggle("is-visible", mostrar);

        // Actualizar accesibilidad
        boton.setAttribute(
            "aria-label",
            mostrar ? "Ocultar contraseña" : "Mostrar contraseña"
        );

        boton.setAttribute("aria-pressed", String(mostrar));

    });

});
  



   const campos = [

    {
        input: document.getElementById("nombreCompleto"),
        error: document.getElementById("errorNombre")
    },

    {
        input: document.getElementById("contrasenaRegistro"),
        error: document.getElementById("errorContrasena")
    },

    {
        input: document.getElementById("confirmarContrasenaRegistro"),
        error: document.getElementById("errorConfirmarContrasena")
    }

];
    if (!formulario) return;

    const contrasena = document.getElementById("contrasenaRegistro");

const confirmarContrasena = document.getElementById("confirmarContrasenaRegistro");

const errorConfirmarContrasena = document.getElementById("errorConfirmarContrasena");

// =====================================
// VALIDACIÓN INDIVIDUAL DE CONTRASEÑA
// =====================================

const requisitosContrasena = [
    {
        elemento: document.getElementById("reqLongitud"),
        comprobar: valor => valor.length >= 8
    },
    {
        elemento: document.getElementById("reqMayuscula"),
        comprobar: valor => /[A-Z]/.test(valor)
    },
    {
        elemento: document.getElementById("reqMinuscula"),
        comprobar: valor => /[a-z]/.test(valor)
    },
    {
        elemento: document.getElementById("reqNumero"),
        comprobar: valor => /[0-9]/.test(valor)
    },
    {
        elemento: document.getElementById("reqSimbolo"),
        comprobar: valor => /[^A-Za-z0-9\s]/.test(valor)
    }
];

function actualizarRequisitosContrasena() {

    const valor = contrasena.value;

    requisitosContrasena.forEach(function (requisito) {

        const cumple = requisito.comprobar(valor);

        requisito.elemento.classList.toggle(
            "requisito-cumplido",
            cumple
        );

        requisito.elemento.classList.toggle(
            "requisito-pendiente",
            !cumple
        );

    });

}

contrasena.addEventListener("input", actualizarRequisitosContrasena);
contrasena.addEventListener("blur", actualizarRequisitosContrasena);

function validarConfirmacion() {

   if (confirmarContrasena.value === "") {

    confirmarContrasena.setCustomValidity("Confirma tu contraseña.");

} else if (contrasena.value === "") {

    confirmarContrasena.setCustomValidity("Escribe primero una contraseña.");

} else if (confirmarContrasena.value !== contrasena.value) {

    confirmarContrasena.setCustomValidity("Las contraseñas no coinciden.");

} else {

    confirmarContrasena.setCustomValidity("");

}
    errorConfirmarContrasena.textContent =
        confirmarContrasena.validationMessage;

        if (confirmarContrasena.value !== "") {
    errorConfirmarContrasena.classList.toggle(
        "visible",
        !confirmarContrasena.checkValidity()
    );
}

}

confirmarContrasena.addEventListener("input", validarConfirmacion);

confirmarContrasena.addEventListener("blur", validarConfirmacion);

contrasena.addEventListener("input", validarConfirmacion);

    // Comprobar que cada campo tenga su mensaje
    campos.forEach(function (campo) {

        if (!campo.input || !campo.error) return;

        // Mostrar error cuando se sale de un campo incorrecto
        // Mostrar el mensaje cuando se sale de un campo
campo.input.addEventListener("blur", function () {

    // Tratamiento especial para la contraseña
    if (campo.input.id === "contrasenaRegistro") {

        campo.error.classList.toggle(
            "visible",
            campo.input.value.length > 0
        );

        return;
    }

    // Validación de los demás campos
    if (!campo.input.checkValidity()) {

        campo.error.classList.add("visible");

    }

});

        /// Actualizar mensajes mientras el usuario escribe
    // Actualizar mensajes mientras el usuario escribe
campo.input.addEventListener("input", function () {

    // Tratamiento especial para la contraseña
    if (campo.input.id === "contrasenaRegistro") {

        campo.error.classList.toggle(
            "visible",
            campo.input.value.length > 0
        );

        return;
    }

    // Ocultar el error cuando los demás campos sean válidos
    if (campo.input.checkValidity()) {

        campo.error.classList.remove("visible");

    }

});
    }); // Cierra el recorrido de campos
    // Comprobar todos los campos al intentar registrarse
    formulario.addEventListener("submit", function (event) {

        validarConfirmacion();

        let formularioValido = true;

        campos.forEach(function (campo) {

            if (!campo.input || !campo.error) return;

            if (!campo.input.checkValidity()) {

                campo.error.classList.add("visible");
                formularioValido = false;

            } else {

                campo.error.classList.remove("visible");

            }

        });

        if (!formularioValido) {
            event.preventDefault();
        }

    });

});


/* =========================================
   MODAL DE RECUPERACIÓN DE CONTRASEÑA
========================================= */

// Obtener los elementos
const modalRecuperacion = document.getElementById(
    "modal-recuperacion"
);

const botonAbrirRecuperacion = document.getElementById(
    "abrir-modal-recuperacion"
);

const botonCerrarRecuperacion = document.getElementById(
    "cerrar-modal-recuperacion"
);

const botonCancelarRecuperacion = document.getElementById(
    "cancelar-recuperacion"
);


// Comprobar que existan los elementos
if (
    modalRecuperacion &&
    botonAbrirRecuperacion
) {

    // ABRIR EL MODAL
    botonAbrirRecuperacion.addEventListener("click", function () {

        modalRecuperacion.showModal();

        botonAbrirRecuperacion.setAttribute(
            "aria-expanded",
            "true"
        );

    });


    // CERRAR CON LA X
    if (botonCerrarRecuperacion) {

        botonCerrarRecuperacion.addEventListener("click", function () {

            modalRecuperacion.close();

        });

    }


    // CERRAR CON EL BOTÓN CANCELAR
    if (botonCancelarRecuperacion) {

        botonCancelarRecuperacion.addEventListener("click", function () {

            modalRecuperacion.close();

        });

    }


    // CERRAR AL HACER CLIC FUERA DEL MODAL
    modalRecuperacion.addEventListener("click", function (event) {

        if (event.target === modalRecuperacion) {

            modalRecuperacion.close();

        }

    });


    // RESTABLECER EL ESTADO AL CERRAR
    modalRecuperacion.addEventListener("close", function () {

        botonAbrirRecuperacion.setAttribute(
            "aria-expanded",
            "false"
        );

        botonAbrirRecuperacion.focus();

    });

}


/* =========================================
   ENVÍO DEL FORMULARIO DE RECUPERACIÓN
========================================= */

// Obtener los elementos
const formularioRecuperacion = document.getElementById(
    "form-recuperacion"
);

const mensajeRecuperacion = document.getElementById(
    "mensaje-modal-recuperacion"
);

const botonEnviarRecuperacion = document.getElementById(
    "enviar-recuperacion"
);


// Comprobar que existan los elementos
if (
    formularioRecuperacion &&
    mensajeRecuperacion &&
    botonEnviarRecuperacion
) {

    formularioRecuperacion.addEventListener(
        "submit",
        async function (evento) {

            // Evitar que el navegador abandone index.php
            evento.preventDefault();

            // Limpiar mensajes anteriores
            mensajeRecuperacion.textContent = "";

            mensajeRecuperacion.classList.remove(
                "mensaje-exito",
                "mensaje-error"
            );

            // Guardar el texto original del botón
            const textoOriginal = botonEnviarRecuperacion.textContent;

            // Desactivar el botón mientras se procesa
            botonEnviarRecuperacion.disabled = true;

            botonEnviarRecuperacion.textContent = "Enviando...";

            try {

                // Enviar los datos al archivo PHP
                const respuesta = await fetch(
                    formularioRecuperacion.action,
                    {
                        method: "POST",

                        body: new FormData(formularioRecuperacion),

                        headers: {
                            "Accept": "application/json"
                        },

                        credentials: "same-origin"
                    }
                );

                // Interpretar la respuesta JSON
                const resultado = await respuesta.json();


                // Actualizar el token CSRF
                const campoToken = formularioRecuperacion.querySelector(
                    'input[name="csrf_token"]'
                );

                if (campoToken && resultado.csrf_token) {

                    campoToken.value = resultado.csrf_token;

                }


                // Comprobar si la solicitud fue correcta
                if (!respuesta.ok || !resultado.ok) {

                    mensajeRecuperacion.textContent =
                        resultado.mensaje ||
                        "No se pudo procesar la solicitud.";

                    mensajeRecuperacion.classList.add(
                        "mensaje-error"
                    );

                    return;

                }


                // Mostrar el mensaje de confirmación
                mensajeRecuperacion.textContent =
                    resultado.mensaje;

                mensajeRecuperacion.classList.add(
                    "mensaje-exito"
                );


            } catch (error) {

                console.error(
                    "Error al solicitar la recuperación:",
                    error
                );

                mensajeRecuperacion.textContent =
                    "No fue posible comunicarse con el servidor. Inténtalo nuevamente.";

                mensajeRecuperacion.classList.add(
                    "mensaje-error"
                );


            } finally {

                // Restaurar el botón
                botonEnviarRecuperacion.disabled = false;

                botonEnviarRecuperacion.textContent = textoOriginal;

            }

        }
    );

}
