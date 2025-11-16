<?php
// shared/modelo/PagoModel.php

class PagoModel {
    private $conexion;

    public function __construct($conexion) {
        $this->conexion = $conexion;
    }

    // ========== CREAR PAGO CON COMPROBANTE ==========
    public function crear($ci_socio, $tipo_pago, $monto, $fecha_pago, $comprobante, $descripcion = '') {
        $sql = "INSERT INTO pagos 
                (ci_socio, tipo_pago, monto, fecha_pago, comprobante, descripcion, estado, fecha_registro)
                VALUES (?, ?, ?, ?, ?, ?, 'pendiente', NOW())";
        
        $stmt = $this->conexion->prepare($sql);
        
        if (!$stmt) {
            throw new Exception("Error en la preparación: " . $this->conexion->error);
        }
        
        $stmt->bind_param("isdsss", $ci_socio, $tipo_pago, $monto, $fecha_pago, $comprobante, $descripcion);
        
        if (!$stmt->execute()) {
            throw new Exception("Error al crear pago: " . $stmt->error);
        }
        
        return $this->conexion->insert_id;
    }

    // ========== CREAR PAGO COMPENSATORIO SIN COMPROBANTE ==========
    public function crearCompensatorio($ci_socio, $monto, $fecha_pago, $descripcion) {
        $sql = "INSERT INTO pagos 
                (ci_socio, tipo_pago, monto, fecha_pago, descripcion, estado, fecha_registro)
                VALUES (?, 'compensatorio', ?, ?, ?, 'sin_comprobante', NOW())";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("idss", $ci_socio, $monto, $fecha_pago, $descripcion);
        
        if (!$stmt->execute()) {
            throw new Exception("Error al crear pago compensatorio: " . $stmt->error);
        }
        
        return $this->conexion->insert_id;
    }

    // ========== ACTUALIZAR COMPROBANTE (para pagos sin comprobante) ==========
    public function actualizarComprobante($id_pago, $ci_socio, $comprobante) {
        $sql = "UPDATE pagos SET 
                comprobante = ?,
                estado = 'pendiente',
                fecha_registro = NOW()
                WHERE id_pago = ? AND ci_socio = ? AND estado = 'sin_comprobante'";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("sii", $comprobante, $id_pago, $ci_socio);
        
        return $stmt->execute();
    }

    // ========== OBTENER PAGOS POR SOCIO ==========
    public function obtenerPorSocio($ci_socio, $tipo = null) {
        $sql = "SELECT * FROM pagos WHERE ci_socio = ?";
        
        if ($tipo) {
            $sql .= " AND tipo_pago = ?";
        }
        
        $sql .= " ORDER BY fecha_registro DESC";
        
        $stmt = $this->conexion->prepare($sql);
        
        if ($tipo) {
            $stmt->bind_param("is", $ci_socio, $tipo);
        } else {
            $stmt->bind_param("i", $ci_socio);
        }
        
        $stmt->execute();
        $resultado = $stmt->get_result();
        
        $pagos = [];
        while ($fila = $resultado->fetch_assoc()) {
            $pagos[] = $fila;
        }
        
        return $pagos;
    }

    // ========== OBTENER PAGO POR ID ==========
    public function obtenerPorId($id_pago) {
        $sql = "SELECT p.*, s.nombre_completo,
                a.nombre as admin_nombre
                FROM pagos p
                LEFT JOIN socios s ON p.ci_socio = s.ci
                LEFT JOIN administradores a ON p.admin_procesador = a.ci
                WHERE p.id_pago = ?";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("i", $id_pago);
        $stmt->execute();
        $resultado = $stmt->get_result();
        
        return $resultado->fetch_assoc();
    }

    // ========== LISTAR PAGOS PENDIENTES ==========
    public function listarPendientes($tipo = null) {
        $sql = "SELECT p.*, s.nombre_completo, s.gmail, s.telefono_celular
                FROM pagos p
                LEFT JOIN socios s ON p.ci_socio = s.ci
                WHERE p.estado = 'pendiente'";
        
        if ($tipo) {
            $sql .= " AND p.tipo_pago = ?";
        }
        
        $sql .= " ORDER BY p.fecha_registro DESC";
        
        if ($tipo) {
            $stmt = $this->conexion->prepare($sql);
            $stmt->bind_param("s", $tipo);
            $stmt->execute();
            $resultado = $stmt->get_result();
        } else {
            $resultado = $this->conexion->query($sql);
        }
        
        $pagos = [];
        while ($fila = $resultado->fetch_assoc()) {
            $pagos[] = $fila;
        }
        
        return $pagos;
    }

    // ========== LISTAR PAGOS SIN COMPROBANTE ==========
    public function listarSinComprobante($ci_socio = null) {
        $sql = "SELECT p.*, s.nombre_completo
                FROM pagos p
                LEFT JOIN socios s ON p.ci_socio = s.ci
                WHERE p.estado = 'sin_comprobante'";
        
        if ($ci_socio) {
            $sql .= " AND p.ci_socio = ?";
        }
        
        $sql .= " ORDER BY p.fecha_registro DESC";
        
        if ($ci_socio) {
            $stmt = $this->conexion->prepare($sql);
            $stmt->bind_param("i", $ci_socio);
            $stmt->execute();
            $resultado = $stmt->get_result();
        } else {
            $resultado = $this->conexion->query($sql);
        }
        
        $pagos = [];
        while ($fila = $resultado->fetch_assoc()) {
            $pagos[] = $fila;
        }
        
        return $pagos;
    }

    // ========== APROBAR PAGO ==========
    public function aprobar($id_pago, $ci_admin, $observaciones = '') {
        $sql = "UPDATE pagos SET 
                estado = 'aprobado',
                fecha_procesado = NOW(),
                admin_procesador = ?,
                observaciones_admin = ?,
                notificacion_leida = 0
                WHERE id_pago = ?";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("isi", $ci_admin, $observaciones, $id_pago);
        
        if (!$stmt->execute()) {
            return false;
        }
        
        // Si es pago inicial, actualizar perfil del socio
        $pago = $this->obtenerPorId($id_pago);
        if ($pago && $pago['tipo_pago'] === 'inicial') {
            $this->actualizarPerfilCompleto($pago['ci_socio']);
        }
        
        return true;
    }

    // ========== RECHAZAR PAGO ==========
    public function rechazar($id_pago, $ci_admin, $motivo_rechazo) {
        $sql = "UPDATE pagos SET 
                estado = 'rechazado',
                fecha_procesado = NOW(),
                admin_procesador = ?,
                motivo_rechazo = ?,
                notificacion_leida = 0
                WHERE id_pago = ?";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("isi", $ci_admin, $motivo_rechazo, $id_pago);
        
        return $stmt->execute();
    }

    // ========== OBTENER NOTIFICACIONES ==========
    public function obtenerNotificaciones($ci_socio) {
        $sql = "SELECT id_pago, tipo_pago, monto, fecha_pago, estado, 
                motivo_rechazo, observaciones_admin, fecha_procesado
                FROM pagos 
                WHERE ci_socio = ? 
                AND notificacion_leida = 0 
                AND estado IN ('aprobado', 'rechazado')
                ORDER BY fecha_procesado DESC";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("i", $ci_socio);
        $stmt->execute();
        $resultado = $stmt->get_result();
        
        $notificaciones = [];
        while ($fila = $resultado->fetch_assoc()) {
            $notificaciones[] = $fila;
        }
        
        return $notificaciones;
    }

    // ========== MARCAR NOTIFICACIÓN COMO LEÍDA ==========
    public function marcarNotificacionLeida($id_pago, $ci_socio) {
        $sql = "UPDATE pagos SET notificacion_leida = 1 
                WHERE id_pago = ? AND ci_socio = ?";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("ii", $id_pago, $ci_socio);
        
        return $stmt->execute();
    }

    // ========== MARCAR TODAS LAS NOTIFICACIONES COMO LEÍDAS ==========
    public function marcarTodasNotificacionesLeidas($ci_socio) {
        $sql = "UPDATE pagos SET notificacion_leida = 1 
                WHERE ci_socio = ? AND notificacion_leida = 0";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("i", $ci_socio);
        
        return $stmt->execute();
    }

    // ========== ACTUALIZAR PERFIL COMPLETO (PRIVADO) ==========
    private function actualizarPerfilCompleto($ci_socio) {
        $sql = "UPDATE socios SET 
                perfil_completo = 1, 
                pago_inicial_aprobado = 1 
                WHERE ci = ?";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("i", $ci_socio);
        $stmt->execute();
    }

    // ========== OBTENER ESTADÍSTICAS ==========
    public function obtenerEstadisticas() {
        $sql = "SELECT 
                COUNT(*) as total,
                COUNT(CASE WHEN estado = 'pendiente' THEN 1 END) as pendientes,
                COUNT(CASE WHEN estado = 'aprobado' THEN 1 END) as aprobados,
                COUNT(CASE WHEN estado = 'rechazado' THEN 1 END) as rechazados,
                COUNT(CASE WHEN estado = 'sin_comprobante' THEN 1 END) as sin_comprobante,
                SUM(CASE WHEN estado = 'aprobado' THEN monto ELSE 0 END) as total_aprobado,
                SUM(CASE WHEN estado = 'pendiente' THEN monto ELSE 0 END) as total_pendiente
                FROM pagos";
        
        $resultado = $this->conexion->query($sql);
        return $resultado->fetch_assoc();
    }

    // ========== VERIFICAR SI TIENE PAGO INICIAL APROBADO ==========
    public function tienePagoInicialAprobado($ci_socio) {
        $sql = "SELECT COUNT(*) as total 
                FROM pagos 
                WHERE ci_socio = ? 
                AND tipo_pago = 'inicial' 
                AND estado = 'aprobado'";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("i", $ci_socio);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $fila = $resultado->fetch_assoc();
        
        return $fila['total'] > 0;
    }

    // ========== VERIFICAR SI TIENE PAGO INICIAL PENDIENTE ==========
    public function tienePagoInicialPendiente($ci_socio) {
        $sql = "SELECT COUNT(*) as total 
                FROM pagos 
                WHERE ci_socio = ? 
                AND tipo_pago = 'inicial' 
                AND estado = 'pendiente'";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("i", $ci_socio);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $fila = $resultado->fetch_assoc();
        
        return $fila['total'] > 0;
    }

    // ========== OBTENER TOTAL DE PAGOS COMPENSATORIOS PENDIENTES POR SOCIO ==========
    public function obtenerTotalCompensatoriosPendientes($ci_socio) {
        $sql = "SELECT COALESCE(SUM(monto), 0) as total
                FROM pagos 
                WHERE ci_socio = ? 
                AND tipo_pago = 'compensatorio'
                AND estado IN ('pendiente', 'sin_comprobante')";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("i", $ci_socio);
        $stmt->execute();
        $resultado = $stmt->get_result();
        $fila = $resultado->fetch_assoc();
        
        return $fila['total'];
    }
}
?>