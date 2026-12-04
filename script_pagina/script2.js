
/* =========================================
   SISTEMA DE MODO CLARO Y OSCURO
   IVSS - PREFERENCIA PERSISTENTE
========================================= */

// Clave utilizada para guardar la preferencia
const CLAVE_TEMA = "ivss-tema";

// Obtener el botón de cambio de tema
const botonTema = document.querySelector("[data-theme-toggle]");


// =========================================
// RECUPERAR LA PREFERENCIA GUARDADA
// =========================================

function obtenerTemaGuardado() {

    try {

        return localStorage.getItem(CLAVE_TEMA) === "oscuro"
            ? "oscuro"
            : "claro";

    } catch (error) {

        return document.documentElement.dataset.tema === "oscuro"
            ? "oscuro"
            : "claro";

    }

}


// =========================================
// APLICAR EL TEMA SELECCIONADO
// =========================================

function aplicarTema(tema, guardar = false) {

    const modoOscuro = tema === "oscuro";

    const temaActual = modoOscuro ? "oscuro" : "claro";

    // Aplicar el atributo que controla los colores CSS
    document.documentElement.dataset.tema = temaActual;


    // Actualizar el botón de tema
    if (botonTema) {

        const icono = botonTema.querySelector(".icono-opcion");

        const texto = botonTema.querySelector(".texto-tema");

        if (icono) {
            icono.textContent = modoOscuro ? "☀" : "☾";
        }

        if (texto) {
            texto.textContent = modoOscuro
                ? "Modo claro"
                : "Modo oscuro";
        }

        botonTema.title = modoOscuro
            ? "Cambiar a modo claro"
            : "Cambiar a modo oscuro";

    }


    // Guardar únicamente cuando el usuario cambia el tema
    if (guardar) {

        try {

            localStorage.setItem(CLAVE_TEMA, temaActual);

        } catch (error) {

            console.warn("No se pudo guardar la preferencia de tema.");

        }

    }

}


// =========================================
// INICIALIZAR EL TEMA
// =========================================

aplicarTema(obtenerTemaGuardado());


// =========================================
// EVENTO DEL BOTÓN
// =========================================

if (botonTema) {

    botonTema.addEventListener("click", function() {

        const temaActual = document.documentElement.dataset.tema;

        const nuevoTema = temaActual === "oscuro"
            ? "claro"
            : "oscuro";

        aplicarTema(nuevoTema, true);

    });

}


// =========================================
// SINCRONIZAR OTRAS PESTAÑAS
// =========================================

window.addEventListener("storage", function(event) {

    if (event.key === CLAVE_TEMA) {

        aplicarTema(
            event.newValue === "oscuro" ? "oscuro" : "claro"
        );

    }

});


// ========================================
// MENÚ DESPLEGABLE DE USUARIO
// ========================================

// Obtener el menú de usuario
const menuUsuario = document.querySelector(".menu-usuario");

// Comprobar que existe el menú
if (menuUsuario) {

    // 1. CERRAR AL HACER CLIC FUERA DEL MENÚ

    document.addEventListener("click", function(event) {

        // Si el menú está abierto y el clic fue fuera
        if (
            menuUsuario.open &&
            !menuUsuario.contains(event.target)
        ) {

            menuUsuario.open = false;

        }

    });


    // 2. CERRAR AL PRESIONAR ESCAPE

    document.addEventListener("keydown", function(event) {

        if (event.key === "Escape" && menuUsuario.open) {

            menuUsuario.open = false;

            // Devolver el enfoque al botón de perfil
            const botonUsuario = menuUsuario.querySelector(
                ".boton-usuario"
            );

            if (botonUsuario) {
                botonUsuario.focus();
            }

        }

    });

}

/* =========================================
   MODAL DE REGISTRO DE REPORTES
========================================= */

// 1. OBTENER LOS ELEMENTOS DEL MODAL

const modalReporte = document.querySelector("#modal-reporte");

const botonAbrirModalReporte = document.querySelector("#abrir-modal-reporte");

const botonCerrarModalReporte = document.querySelector("#cerrar-modal-reporte");


// 2. COMPROBAR QUE EXISTAN LOS ELEMENTOS

if (modalReporte && botonAbrirModalReporte) {


    // =====================================
    // ABRIR EL MODAL
    // =====================================

    botonAbrirModalReporte.addEventListener("click", function() {

        modalReporte.showModal();

        botonAbrirModalReporte.setAttribute("aria-expanded", "true");

    });


    // =====================================
    // CERRAR CON LA X
    // =====================================

    if (botonCerrarModalReporte) {

        botonCerrarModalReporte.addEventListener("click", function() {

            modalReporte.close();

        });

    }


    // =====================================
    // CERRAR AL HACER CLIC FUERA
    // =====================================

    modalReporte.addEventListener("click", function(event) {

        if (event.target === modalReporte) {

            modalReporte.close();

        }

    });


    // =====================================
    // RESTABLECER EL ESTADO AL CERRAR
    // =====================================

    modalReporte.addEventListener("close", function() {

        botonAbrirModalReporte.setAttribute("aria-expanded", "false");

        botonAbrirModalReporte.focus();

    });


    // =====================================
    // ABRIR AUTOMÁTICAMENTE SI HAY MENSAJE
    // =====================================

    if (modalReporte.dataset.autoOpen === "true") {

        modalReporte.showModal();

        botonAbrirModalReporte.setAttribute("aria-expanded", "true");

    }

}
