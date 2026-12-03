<?php
require_once __DIR__.'/../Config/conexion.php';

class Prestamo {
    private $conexion;

    public function __construct() {
        $this->conexion = (new Conexion())->conectar();
        //essto se activa en guardarPrestamos.php 
        // para poder usar la conexion a la base de datos
        // en $prestamo = new Prestamo();
    }
    //

    public function listar($idAsociado = null) {
        $sql = "SELECT p.idPrestamo, p.valorPrestamo, p.tasaInteres,
                       p.numeroCuotas, p.fechaPrestamo, p.idAsociado,
                       a.documento, a.nombres, a.apellidos,
                       COALESCE(pagos.totalPagado, 0) AS totalPagado
                FROM prestamos p
                JOIN asociados a ON a.idAsociado = p.idAsociado
                LEFT JOIN (
                    SELECT idPrestamo, SUM(valorCuota) AS totalPagado
                    FROM pagos_cuotas
                    GROUP BY idPrestamo
                ) pagos ON pagos.idPrestamo = p.idPrestamo";
        $parametros = [];
        //prepara la consulta para listar los prestamos,
        // si es admin lista todos, si no solo los del asociado

        if ($idAsociado !== null) {
            //si es asociado te consulta solo sus prestamos
            $sql .= " WHERE p.idAsociado = :idAsociado";
            $parametros[':idAsociado'] = $idAsociado;
        }

        $sql .= " ORDER BY p.fechaPrestamo DESC";
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->fetchAll();
        //fetchAll devuelve todos los registros  de la consulta
    }

    public function buscarAsociado($documento) {
        $consulta = $this->conexion->prepare(
            "SELECT idAsociado FROM asociados WHERE documento = :documento"
        );
        $consulta->execute([':documento' => $documento]);
        return $consulta->fetch();
    }

    public function guardar($datos) {
        //recibe $datos que contiene los datos del prestamo
        $consulta = $this->conexion->prepare(
            "INSERT INTO prestamos
             (valorPrestamo, tasaInteres, numeroCuotas, fechaPrestamo, idAsociado)
             VALUES (:valorPrestamo, :tasaInteres, :numeroCuotas, :fechaPrestamo, :idAsociado)"
             //: son parametros que se reemplazan con los valores de $datos
        );
        return $consulta->execute([
            ':valorPrestamo' => $datos['valorPrestamo'],
            ':tasaInteres' => $datos['tasaInteres'],
            ':numeroCuotas' => $datos['numeroCuotas'],
            ':fechaPrestamo' => $datos['fechaPrestamo'],
            ':idAsociado' => $datos['idAsociado']
        ]);
    }

    public function editar($datos) {
        $consulta = $this->conexion->prepare(
            "UPDATE prestamos
             SET valorPrestamo = :valorPrestamo,
                 tasaInteres = :tasaInteres,
                 numeroCuotas = :numeroCuotas,
                 fechaPrestamo = :fechaPrestamo,
                 idAsociado = :idAsociado
             WHERE idPrestamo = :idPrestamo"
        );
        $consulta->execute([
            ':valorPrestamo' => $datos['valorPrestamo'],
            ':tasaInteres' => $datos['tasaInteres'],
            ':numeroCuotas' => $datos['numeroCuotas'],
            ':fechaPrestamo' => $datos['fechaPrestamo'],
            ':idAsociado' => $datos['idAsociado'],
            ':idPrestamo' => $datos['idPrestamo']
        ]);
        return $consulta->rowCount() > 0;
        //devuelve la cantidad de filas afectadas por la consulta
    }

    public function eliminar($idPrestamo) {
        $consulta = $this->conexion->prepare(
            "DELETE FROM prestamos WHERE idPrestamo = :idPrestamo"
        );
        $consulta->execute([':idPrestamo' => $idPrestamo]);
        return $consulta->rowCount() > 0;
        //comprueba si se eilimino algo 
    }

    public function sumaPrestamo($idAsociado, $idPrestamoExcluir = null) {
        $sql = "SELECT COUNT(*) AS cantidad,
                       COALESCE(SUM(valorPrestamo), 0) AS total
                FROM prestamos
                WHERE idAsociado = :idAsociado";

        $parametros = [':idAsociado' => $idAsociado];
        //guarda el id como parametro 

        if ($idPrestamoExcluir !== null) {
            $sql .= " AND idPrestamo <> :idPrestamoExcluir";
            $parametros[':idPrestamoExcluir'] = $idPrestamoExcluir;
        }
        //si estas editando un prestamo, excluye ese prestamo de la suma

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->fetch(PDO::FETCH_ASSOC);
        //devuelve el resultado como una arreglo asociativo 
    }
}
