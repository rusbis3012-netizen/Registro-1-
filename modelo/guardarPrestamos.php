<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

function validarFechaPrestamo($fechaPrestamo) {
    if (!is_string($fechaPrestamo)) {
        http_response_code(400);
        throw new Exception('La fecha del préstamo no es válida');
    }

    $zonaHoraria = new DateTimeZone('America/Bogota');
    //establece la zona horaria de bogota
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaPrestamo, $zonaHoraria);
    // convierte a formato de fecha y hora
    $errores = DateTimeImmutable::getLastErrors();

    //comprueba que la fecha no sea anterior a hoy
    if ($fecha === false ||
        $fecha->format('Y-m-d') !== $fechaPrestamo ||
        ($errores !== false && ($errores['warning_count'] > 0 || $errores['error_count'] > 0))) {
        http_response_code(400);
        throw new Exception('La fecha del préstamo no es válida');
    }
    //'warning_count' es el número de advertencias 
    // 'error_count' es el número de errores encontrados al analizar la fecha
   
    $hoy = new DateTimeImmutable('today', $zonaHoraria);
    //DateTimeImmutable  un objeto de fecha y hora inmutable.
    if ($fecha < $hoy) {
        http_response_code(400);
        throw new Exception('La fecha del préstamo debe ser hoy o una fecha futura');
    }
}

try {
    //comprueba la sesion
    if (!isset($_SESSION['documento'], $_SESSION['rol'])) {
        http_response_code(401);
        throw new Exception('Inicia sesion para consultar los prestamos');
    }

    //obtiene el metodo de la solicitud http
    $metodo = $_SERVER['REQUEST_METHOD'];
    if (!in_array($metodo, ['GET', 'POST', 'PUT', 'DELETE'], true)) {
        http_response_code(405);
        throw new Exception('Metodo no permitido');
    }

    //identifica el rol
    $rol = mb_strtolower(trim((string) $_SESSION['rol']), 'UTF-8');
    $esAdministrador = in_array($rol, ['admin', 'administrador'], true);
    if ($metodo !== 'GET' && !$esAdministrador) {
        http_response_code(403);
        throw new Exception('No tienes permisos para realizar esta accion');
    }

    require_once __DIR__.'/Prestamo.php';
    require_once __DIR__.'/Asociado.php';
    $prestamo = new Prestamo();
    //esto es para poder usar la conexion a la base de datos
    

    if ($metodo === 'GET') {//si es get quiere consultar
        $idAsociado = null;
        if (!$esAdministrador) {
            $idAsociado = Asociado::obtenerIdPorDocumento(trim((string) $_SESSION['documento']));
            //busca el id del asociado si no es admin
            if ($idAsociado === false) {
                http_response_code(404);
                throw new Exception('No se encontró el asociado de la sesión');
            }
        }

        echo json_encode([
            'success' => true,
            'rol' => $_SESSION['rol'],
            'prestamos' => $prestamo->listar($idAsociado)
            //consulta los prestamos del asociado si no es admin
        ]);
        exit;
    }

    $datos = json_decode(file_get_contents('php://input'), true);
    if (!is_array($datos) || json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(400);
        throw new Exception('Datos invalidos');
    }

    if ($metodo === 'DELETE') {
        $idPrestamo = filter_var($datos['idPrestamo'] ?? null, FILTER_VALIDATE_INT);
        //si no es un numero entero, devuelve error
        if (!$idPrestamo || !$prestamo->eliminar($idPrestamo)) {
            //si no se encuentra el prestamo
            http_response_code(404);
            throw new Exception('No se encontro el prestamo');
        }
        echo json_encode(['success' => true, 'message' => 'Prestamo eliminado']);
        exit;
    }

    $documento = trim((string) ($datos['documento'] ?? ''));
    $asociado = $prestamo->buscarAsociado($documento);
    if (!$asociado) {
        http_response_code(404);
        throw new Exception('El documento no pertenece a un asociado');
    }

    $campos = [
        //guardamosn todo en $campos
        'valorPrestamo' => $datos['valorPrestamo'] ?? null,
        'tasaInteres' => $datos['tasaInteres'] ?? null,
        'numeroCuotas' => $datos['numeroCuotas'] ?? null,
        'fechaPrestamo' => $datos['fechaPrestamo'] ?? null
    ];
    foreach ($campos as $valor) {
        //foreach recorre el arreglo $campos
        //  y valida que no haya campos vacios
        if ($valor === null || $valor === '') {
            http_response_code(400);
            throw new Exception('Completa todos los datos del prestamo');
        }
    }

    validarFechaPrestamo($campos['fechaPrestamo']);
    $campos['idAsociado'] = $asociado['idAsociado'];
    //asigna el id del asociado a los campos del prestamo

    $montoPrestamo = filter_var($campos['valorPrestamo'], FILTER_VALIDATE_FLOAT);
    if ($montoPrestamo === false || $montoPrestamo <= 0) {
        http_response_code(400);
        throw new Exception('El valor del prestamo no es valido');
    }
    $campos['valorPrestamo'] = $montoPrestamo;
     //asigna el id del prestamo a los campos del prestamo

    $idPrestamoExcluir = null;
    //inicia una variable para guardar el id de lo que estas editando
    if ($metodo === 'PUT') {
        $idPrestamoExcluir = filter_var($datos['idPrestamo'] ?? null, FILTER_VALIDATE_INT);
        if (!$idPrestamoExcluir) {
            http_response_code(400);
            throw new Exception('Identificador invalido');
        }
        $campos['idPrestamo'] = $idPrestamoExcluir;
       
    }

    $resumenPrestamos = $prestamo->sumaPrestamo(
        $campos['idAsociado'],
        $idPrestamoExcluir
        //suma los prestamos del asociado,
        // excluyendo el prestamo que se esta editando
    );

    if ((int) $resumenPrestamos['cantidad'] >= 3) {
        http_response_code(400);
        throw new Exception('El asociado ya tiene 3 prestamos activos');
    }

    $totalConNuevoPrestamo = round(
        (float) $resumenPrestamos['total'] + $montoPrestamo,
        2
    );
    if ($totalConNuevoPrestamo > 80000000) {
        http_response_code(400);
        throw new Exception('El total de prestamos superaria los 80 millones');
    }

    if ($metodo === 'POST') {
        if (!$prestamo->guardar($campos)) {
            //si es post llama a guardar de prestamo.php
            //llama a prestamo.php para guardar el prestamo en la base de datos
           
            http_response_code(500);
            throw new Exception('No fue posible guardar el prestamo');
        }
        echo json_encode(['success' => true, 'message' => 'Prestamo registrado']);
    } else {
        if (!$prestamo->editar($campos)) {
             //si es put llama a editar de prestamo.php
            http_response_code(404);
            throw new Exception('No se encontro el prestamo');
        }
        echo json_encode(['success' => true, 'message' => 'Prestamo actualizado']);
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
