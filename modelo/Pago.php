<?php
require_once __DIR__.'/../Config/conexion.php';

class Pago {
    private $conexion;

    public function __construct() {
        $this->conexion = (new Conexion())->conectar();
    }

    public function listar($idAsociado = null) {
        $sql = "SELECT pg.idPago, pg.valorCuota, pg.fechaPago, pg.idPrestamo,
                       p.valorPrestamo, p.fechaPrestamo,
                       a.documento, a.nombres, a.apellidos
                FROM pagos_cuotas pg
                JOIN prestamos p ON p.idPrestamo = pg.idPrestamo
                JOIN asociados a ON a.idAsociado = p.idAsociado";
        $parametros = [];

        if ($idAsociado !== null) {
            $sql .= " WHERE p.idAsociado = :idAsociado";
            $parametros[':idAsociado'] = $idAsociado;
        }

        $sql .= " ORDER BY pg.fechaPago DESC";
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->fetchAll();
    }

    public function listarPrestamosParaPago($idAsociado) {
        $consulta = $this->conexion->prepare(
            "SELECT idPrestamo, valorPrestamo, tasaInteres, numeroCuotas
             FROM prestamos
             WHERE idAsociado = :idAsociado
             ORDER BY fechaPrestamo DESC"
        );
        $consulta->execute([':idAsociado' => $idAsociado]);
        $prestamos = [];

        foreach ($consulta->fetchAll() as $prestamo) {
            $resumen = $this->resumenCuotas($prestamo['idPrestamo']);
            $numeroCuotas = (int) $prestamo['numeroCuotas'];
            $cuotaMensual = $this->calcularCuotaMensual(
                (float) $prestamo['valorPrestamo'],
                (float) $prestamo['tasaInteres'],
                $numeroCuotas
            );
            $saldoPendiente = round(
                $cuotaMensual * $numeroCuotas - (float) $resumen['totalPagado'],
                2
            );
            $cuotasPagadas = min(
                $numeroCuotas,
                (int) floor(((float) $resumen['totalPagado'] + 0.001) / $cuotaMensual)
            );

            if ($saldoPendiente <= 0) {
                continue;
            }

            $prestamos[] = [
                'idPrestamo' => (int) $prestamo['idPrestamo'],
                'valorCuota' => round(min($cuotaMensual, $saldoPendiente), 2),
                'cuotasPagadas' => $cuotasPagadas,
                'cuotasPendientes' => max(0, $numeroCuotas - $cuotasPagadas),
                'totalPendiente' => $saldoPendiente
            ];
        }

        return $prestamos;
    }

    public function registrarCuotas($idPrestamo, $idAsociado, $cantidadCuotas, $pagarTotal) {
        $fechaPago = (new DateTimeImmutable(
            'today',
            new DateTimeZone('America/Bogota')
        ))->format('Y-m-d');
        $this->conexion->beginTransaction();

        try {
            $consulta = $this->conexion->prepare(
                "SELECT idPrestamo, valorPrestamo, tasaInteres, numeroCuotas
                 FROM prestamos
                 WHERE idPrestamo = :idPrestamo AND idAsociado = :idAsociado
                 FOR UPDATE"
            );
            $consulta->execute([
                ':idPrestamo' => $idPrestamo,
                ':idAsociado' => $idAsociado
            ]);
            $prestamo = $consulta->fetch();

            if (!$prestamo) {
                throw new Exception('No se encontro el prestamo asociado a tu cuenta');
            }

            $resumen = $this->resumenCuotas($idPrestamo);

            $numeroCuotas = (int) $prestamo['numeroCuotas'];
            $cuotaMensual = $this->calcularCuotaMensual(
                //float permite decimales
                (float) $prestamo['valorPrestamo'],
                (float) $prestamo['tasaInteres'],
                $numeroCuotas
            );
            $cuotasPagadas = min(
                $numeroCuotas,
                (int) floor(((float) $resumen['totalPagado'] + 0.001) / $cuotaMensual)
            );
            $cuotasPendientes = $numeroCuotas - $cuotasPagadas;
            if ($cuotasPendientes <= 0) {
                throw new Exception('Este prestamo ya tiene todas sus cuotas pagadas');
            }
            $saldoPendiente = round(
                $cuotaMensual * $numeroCuotas - (float) $resumen['totalPagado'],
                2
            );
            if ($saldoPendiente <= 0) {
                throw new Exception('Este prestamo ya esta pagado');
            }

            $cuotasARegistrar = $pagarTotal
                ? $cuotasPendientes
                : min($cantidadCuotas, $cuotasPendientes);
            if ($cuotasARegistrar <= 0) {
                throw new Exception('Selecciona al menos una cuota');
            }

            $consulta = $this->conexion->prepare(
                "INSERT INTO pagos_cuotas (valorCuota, fechaPago, idPrestamo)
                 VALUES (:valorCuota, :fechaPago, :idPrestamo)"
            );
            $totalRegistrado = 0;
            $cuotasRegistradas = 0;
            for ($indice = 0; $indice < $cuotasARegistrar && $saldoPendiente > 0; $indice++) {
                $valorCuota = round(min($cuotaMensual, $saldoPendiente), 2);
                $consulta->execute([
                    ':valorCuota' => $valorCuota,
                    ':fechaPago' => $fechaPago,
                    ':idPrestamo' => $idPrestamo
                ]);
                $saldoPendiente = round($saldoPendiente - $valorCuota, 2);
                $totalRegistrado = round($totalRegistrado + $valorCuota, 2);
                $cuotasRegistradas++;
            }

            $this->conexion->commit();
            return [
                'cuotasPagadas' => $cuotasRegistradas,
                'totalPagado' => $totalRegistrado,
                'fechaPago' => $fechaPago
            ];
        } catch (Throwable $e) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $e;
        }
    }

    public function guardar($datos) {
        $consulta = $this->conexion->prepare(
            "INSERT INTO pagos_cuotas (valorCuota, fechaPago, idPrestamo)
             VALUES (:valorCuota, :fechaPago, :idPrestamo)"
        );
        return $consulta->execute([
            ':valorCuota' => $datos['valorCuota'],
            ':fechaPago' => $datos['fechaPago'],
            ':idPrestamo' => $datos['idPrestamo']
        ]);
    }

    public function editar($datos) {
        $consulta = $this->conexion->prepare(
            "UPDATE pagos_cuotas
             SET valorCuota = :valorCuota,
                 fechaPago = :fechaPago,
                 idPrestamo = :idPrestamo
             WHERE idPago = :idPago"
        );
        $consulta->execute([
            ':valorCuota' => $datos['valorCuota'],
            ':fechaPago' => $datos['fechaPago'],
            ':idPrestamo' => $datos['idPrestamo'],
            ':idPago' => $datos['idPago']
        ]);
        return $consulta->rowCount() > 0;
    }

    public function eliminar($idPago) {
        $consulta = $this->conexion->prepare(
            "DELETE FROM pagos_cuotas WHERE idPago = :idPago"
        );
        $consulta->execute([':idPago' => $idPago]);
        return $consulta->rowCount() > 0;
    }

    private function resumenCuotas($idPrestamo) {
        $consulta = $this->conexion->prepare(
            "SELECT COALESCE(SUM(valorCuota), 0) AS totalPagado
             FROM pagos_cuotas
             WHERE idPrestamo = :idPrestamo"
        );
        $consulta->execute([':idPrestamo' => $idPrestamo]);
        return $consulta->fetch();
    }

    // Calcula cuánto se debe pagar en cada cuota mensual del préstamo.
    private function calcularCuotaMensual($valorPrestamo, $tasaInteres, $numeroCuotas) {
        // Evita calcular la cuota si los datos del préstamo no son válidos.
        if ($valorPrestamo <= 0 || $tasaInteres < 0 || $numeroCuotas <= 0) {
            throw new Exception('Los datos del prestamo no permiten calcular la cuota');
        }

        // Convierte el porcentaje de interés a una tasa decimal.
        $tasaMensual = $tasaInteres / 100;
        // Si no hay interés, divide el préstamo en partes iguales.
        if ($tasaMensual === 0.0) {
            return round($valorPrestamo / $numeroCuotas, 2);
        }

        // Calcula la cuota fija con interés compuesto y redondea a dos decimales.
        return round(
            $valorPrestamo * $tasaMensual / (1 - pow(1 + $tasaMensual, -$numeroCuotas)),
            2
        );
    }

}
