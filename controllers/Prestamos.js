const formularioPrestamo = document.getElementById("formularioPrestamo");
const listaPrestamos = document.getElementById("listaPrestamos");
const tituloModalPrestamo = document.getElementById("tituloModalPrestamo");
let esAdministrador = false;
let prestamos = [];
let pagos = [];
let prestamoParaPagar = null;

const hoy = new Date();
const fechaMinimaPrestamo = [
    hoy.getFullYear(),
    String(hoy.getMonth() + 1).padStart(2, "0"),
    String(hoy.getDate()).padStart(2, "0")
].join("-");
document.getElementById("fechaPrestamo").min = fechaMinimaPrestamo;




formularioPrestamo.addEventListener("submit", async (evento) => {
    evento.preventDefault();
    // recopilar los datos  y los pongo en datos 
    const datos = Object.fromEntries(new FormData(formularioPrestamo).entries());
    //entries obtiene en pares de nombre y valor
    //Object.fromEntries() convierte esos pares en un objeto

    const idPrestamo = formularioPrestamo.dataset.idPrestamo;
    // si hay un idPrestamo, significa que estamos editando un 
    // préstamo existente, por lo que se realiza una solicitud 
    // PUT para actualizarlo. Si no hay idPrestamo, significa que 
    // estamos creando un nuevo préstamo, por lo que se realiza una
    //  solicitud POST para guardarlo.

    try {
        if (idPrestamo) {
            datos.idPrestamo = Number(idPrestamo);
            //Number(idPrestamo) convierte el id a num
            await solicitarPrestamos("PUT", datos);
        } else {
            await solicitarPrestamos("POST", datos);
        }
        formularioPrestamo.reset();
        //limpia los campos 
        delete formularioPrestamo.dataset.idPrestamo;
        //elimina el atributo data-idPrestamo del formulario
        tituloModalPrestamo.textContent = "Registro de préstamo";
        bootstrap.Modal.getOrCreateInstance(document.getElementById("modalPrestamo")).hide();
        //Busca el modal y lo oculta 
        //getOrCreateInstance es un método de Bootstrap que obtiene la instancia del modal si ya existe, o crea una nueva instancia si no exisste
        await cargarPrestamos();
        // llama a la función cargarPrestamos para 
        // actualizar la lista de préstamos después d
        // e guardar o editar un préstamo.
    } catch (error) {
        alert(error.message);
    }
});

async function solicitarPrestamos(metodo, datos) {
    const opciones = {
        method: metodo,
        cache: "no-store",
        headers: { "Content-Type": "application/json" }
    };
    if (datos) {
        opciones.body = JSON.stringify(datos);
    }

    const respuesta = await fetch("../modelo/guardarPrestamos.php", opciones);
    const resultado = await respuesta.json();
    if (respuesta.status === 401) {
        window.location.href = "login.html";
        // si la respuesta es 401, redirige al usuario a la página de inicio de sesión
        return;
    }
    if (!respuesta.ok || !resultado.success) {
        throw new Error(resultado.message || "No fue posible procesar el prestamo.");
    }
    return resultado;
}

async function cargarPrestamos() {
    try {
        const resultado = await solicitarPrestamos("GET");
        const rol = String(resultado.rol || "").trim().toLowerCase();
        if (!["admin", "administrador", "asociado"].includes(rol)) {
            throw new Error("No se pudo identificar el rol de la sesión.");
        }

        esAdministrador = rol === "admin" || rol === "administrador";
        document.getElementById("encabezadoAcciones").classList.toggle("d-none", !esAdministrador);
        document.getElementById("encabezadoPago").classList.toggle("d-none", esAdministrador);
        document.getElementById("nuevoPrestamo").classList.toggle("d-none", !esAdministrador);
        prestamos = resultado.prestamos || [];
        pagos = esAdministrador ? [] : (await solicitarPagos()).pagos || [];
        mostrarPrestamos(prestamos);
    } catch (error) {
        alert(error.message);
    }
}

async function solicitarPagos() {
    const respuesta = await fetch("../modelo/guardarPagos.php", {
        method: "GET",
        cache: "no-store",
        headers: { "Content-Type": "application/json" }
    });
    const resultado = await respuesta.json();
    if (respuesta.status === 401) {
        window.location.href = "login.html";
        return;
    }
    if (!respuesta.ok || !resultado.success) {
        throw new Error(resultado.message || "No fue posible consultar los pagos.");
    }
    return resultado;
}

function mostrarPrestamos(prestamos) {
    listaPrestamos.replaceChildren();

    if (!prestamos || prestamos.length === 0) {
        listaPrestamos.innerHTML =
            '<tr><td colspan="9" class="text-center py-4">No hay préstamos registrados.</td></tr>';
        return;
    }

    prestamos.forEach((prestamo) => {
        const fila = document.createElement("tr");
        const nombre = [prestamo.nombres, prestamo.apellidos].filter(Boolean).join(" ");
        const cuotasPagadas = calcularCuotasPagadas(prestamo);

        fila.append(
            crearCelda(prestamo.documento),
            crearCelda(nombre),
            crearCelda(prestamo.valorPrestamo),
            crearCelda(prestamo.tasaInteres),
            crearCelda(prestamo.numeroCuotas),
            crearCelda(prestamo.fechaPrestamo),
            crearCelda(`${cuotasPagadas} / ${prestamo.numeroCuotas}`),
            crearCelda(formatearMoneda(calcularSaldoPendiente(prestamo)))
        );

        if (esAdministrador) {
            const acciones = document.createElement("td");
            acciones.className = "text-nowrap";

            const botonEditar = document.createElement("button");
            botonEditar.type = "button";
            botonEditar.className = "btn btn-sm btn-outline-primary me-2";
            botonEditar.title = "Editar préstamo";
            botonEditar.innerHTML = '<i class="bi bi-pencil-square" aria-hidden="true"></i>';
            botonEditar.addEventListener("click", () => editarPrestamo(prestamo));

            const botonEliminar = document.createElement("button");
            botonEliminar.type = "button";
            botonEliminar.className = "btn btn-sm btn-outline-danger";
            botonEliminar.title = "Eliminar préstamo";
            botonEliminar.innerHTML = '<i class="bi bi-trash3-fill" aria-hidden="true"></i>';
            botonEliminar.addEventListener("click", () => eliminarPrestamo(prestamo));

            acciones.append(botonEditar, botonEliminar);
            fila.append(acciones);
        } else {
            const pagosActividad = document.createElement("td");
            pagosActividad.className = "text-nowrap";

            const botonHistorial = document.createElement("button");
            botonHistorial.type = "button";
            botonHistorial.className = "btn btn-sm btn-outline-secondary me-2";
            botonHistorial.textContent = "Ver cuotas";
            botonHistorial.addEventListener("click", () => mostrarHistorial(prestamo));

            const botonPagar = document.createElement("button");
            botonPagar.type = "button";
            botonPagar.className = "btn btn-sm btn-outline-danger";
            botonPagar.textContent = calcularSaldoPendiente(prestamo) > 0
                ? "Pagar"
                : "Pagado";
            botonPagar.disabled = calcularSaldoPendiente(prestamo) <= 0;
            botonPagar.addEventListener("click", () => abrirPagoCuotas(prestamo));

            pagosActividad.append(botonHistorial, botonPagar);
            fila.append(pagosActividad);
        }
        listaPrestamos.append(fila);
    });
}

function calcularCuota(prestamo) {
    const principal = Number(prestamo.valorPrestamo);
    const tasaMensual = Number(prestamo.tasaInteres) / 100;
    const numeroCuotas = Number(prestamo.numeroCuotas);
    const cuota = tasaMensual === 0
        ? principal / numeroCuotas
        : principal * tasaMensual / (1 - Math.pow(1 + tasaMensual, -numeroCuotas));
    return Math.round((cuota + Number.EPSILON) * 100) / 100;
}

function calcularSaldoPendiente(prestamo) {
    const total = calcularCuota(prestamo) * Number(prestamo.numeroCuotas);
    return Math.max(0, Math.round((total - Number(prestamo.totalPagado || 0)) * 100) / 100);
}

function calcularCuotasPagadas(prestamo) {
    const cuotas = Number(prestamo.numeroCuotas);
    return Math.min(
        cuotas,
        Math.floor((Number(prestamo.totalPagado || 0) + 0.001) / calcularCuota(prestamo))
    );
}

function formatearMoneda(valor) {
    return new Intl.NumberFormat("es-CO", {
        style: "currency",
        currency: "COP",
        maximumFractionDigits: 2
    }).format(Number(valor));
}

function crearCelda(texto) {
    const celda = document.createElement("td");
    celda.textContent = texto ?? "";
    return celda;
}

function abrirPagoCuotas(prestamo) {
    prestamoParaPagar = prestamo;
    const cuotasRestantes = Math.max(
        1,
        Number(prestamo.numeroCuotas) - calcularCuotasPagadas(prestamo)
    );
    document.getElementById("resumenPrestamoPago").textContent =
        `Préstamo #${prestamo.idPrestamo}: ${calcularCuotasPagadas(prestamo)} de ` +
        `${prestamo.numeroCuotas} cuotas pagadas. Saldo pendiente: ` +
        formatearMoneda(calcularSaldoPendiente(prestamo)) + ".";
    const cantidadCuotas = document.getElementById("cantidadCuotasPago");
    cantidadCuotas.max = cuotasRestantes;
    cantidadCuotas.value = "1";
    cantidadCuotas.disabled = false;
    document.getElementById("pagarSaldoTotal").checked = false;
    actualizarMontoPago();
    bootstrap.Modal.getOrCreateInstance(document.getElementById("modalPagoCuotas")).show();
}

function actualizarMontoPago() {
    if (!prestamoParaPagar) {
        return;
    }
    const pagarTotal = document.getElementById("pagarSaldoTotal").checked;
    const cantidadCuotas = document.getElementById("cantidadCuotasPago");
    const cuotasRestantes = Math.max(
        0,
        Number(prestamoParaPagar.numeroCuotas) - calcularCuotasPagadas(prestamoParaPagar)
    );
    const cantidad = Math.min(Math.max(1, Number(cantidadCuotas.value) || 1), cuotasRestantes);
    const saldo = calcularSaldoPendiente(prestamoParaPagar);
    const monto = pagarTotal
        ? saldo
        : Math.min(calcularCuota(prestamoParaPagar) * cantidad, saldo);
    cantidadCuotas.disabled = pagarTotal;
    document.getElementById("montoPagoCuotas").textContent = formatearMoneda(monto);
}

function mostrarHistorial(prestamo) {
    const lista = document.getElementById("listaHistorialCuotas");
    lista.replaceChildren();
    const pagosPrestamo = pagos.filter(
        (pago) => Number(pago.idPrestamo) === Number(prestamo.idPrestamo)
    );
    if (pagosPrestamo.length === 0) {
        const fila = document.createElement("tr");
        const celda = document.createElement("td");
        celda.colSpan = 2;
        celda.className = "text-center text-muted";
        celda.textContent = "Aún no has pagado cuotas de este préstamo.";
        fila.append(celda);
        lista.append(fila);
    } else {
        pagosPrestamo.forEach((pago) => {
            const fila = document.createElement("tr");
            fila.append(
                crearCelda(pago.fechaPago),
                crearCelda(formatearMoneda(pago.valorCuota))
            );
            lista.append(fila);
        });
    }
    bootstrap.Modal.getOrCreateInstance(
        document.getElementById("modalHistorialCuotas")
    ).show();
}

document.getElementById("cantidadCuotasPago").addEventListener("input", actualizarMontoPago);
document.getElementById("pagarSaldoTotal").addEventListener("change", actualizarMontoPago);

document.getElementById("formularioPagoCuotas").addEventListener("submit", async (evento) => {
    evento.preventDefault();
    if (!prestamoParaPagar) {
        return;
    }

    const pagarTotal = document.getElementById("pagarSaldoTotal").checked;
    try {
        await fetchPago({
            idPrestamo: Number(prestamoParaPagar.idPrestamo),
            cantidadCuotas: pagarTotal
                ? 1
                : Number(document.getElementById("cantidadCuotasPago").value),
            pagarTotal
        });
        bootstrap.Modal.getOrCreateInstance(document.getElementById("modalPagoCuotas")).hide();
        await cargarPrestamos();
    } catch (error) {
        alert(error.message);
    }
});

async function fetchPago(datos) {
    const respuesta = await fetch("../modelo/guardarPagos.php", {
        method: "POST",
        cache: "no-store",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(datos)
    });
    const resultado = await respuesta.json();
    if (respuesta.status === 401) {
        window.location.href = "login.html";
        return;
    }
    if (!respuesta.ok || !resultado.success) {
        throw new Error(resultado.message || "No fue posible registrar el pago.");
    }
    return resultado;
}




function editarPrestamo(prestamo) {
    //recibe cprestamo como parametro
    formularioPrestamo.dataset.idPrestamo = prestamo.idPrestamo;
    document.getElementById("documento").value = prestamo.documento;
    document.getElementById("asociado").value = `${prestamo.nombres} ${prestamo.apellidos}`;
    document.getElementById("valorPrestamo").value = prestamo.valorPrestamo;
    document.getElementById("tasaInteres").value = prestamo.tasaInteres;
    document.getElementById("numeroCuotas").value = prestamo.numeroCuotas;
    document.getElementById("fechaPrestamo").value = prestamo.fechaPrestamo;
    tituloModalPrestamo.textContent = "Editar préstamo";
    bootstrap.Modal.getOrCreateInstance(document.getElementById("modalPrestamo")).show();
    //abre el modal para editar el prestamo
}

async function eliminarPrestamo(prestamo) {
    if (!window.confirm("¿Desea eliminar este préstamo?")) {
        //si no confirma, se cancela la eliminacion
        return;
    }
    try {
        await solicitarPrestamos("DELETE", { idPrestamo: prestamo.idPrestamo });
        await cargarPrestamos();
    } catch (error) {
        alert(error.message);
    }
}

cargarPrestamos();
// llama a la funcion cargarPrestamos para que
//  se ejecute al cargar la pagina
