<?php
// shared/modelo/JornadaModel.php

class JornadaModel {
    private $conexion;

    public function __construct($conexion) {
        $this->conexion = $conexion;
    }

    // ========== CREAR JORNADA TRABAJADA ==========
    public function crearTrabajada($ci_socio, $fecha, $horas, $descripcion) {
        $sql = "INSERT INTO jornadas 
                (ci_socio, fecha, horas_trabajadas, descripcion, tipo, estado, fecha_registro)
                VALUES (?, ?, ?, ?, 'trabajadas', 'pendiente', NOW())";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("isds", $ci_socio, $fecha, $horas, $descripcion);
        
        if (!$stmt->execute()) {
            throw new Exception("Error al crear jornada: " . $stmt->error);
        }
        
        return $this->conexion->insert_id;
    }

    // ========== CREAR JORNADA NO CUMPLIDA Y PAGO COMPENSATORIO ==========
    public function crearNoCumplida($ci_socio, $fecha, $horas, $motivo) {
        // Iniciar transacción
        $this->conexion->begin_transaction();
        
        try {
            // 1. Crear jornada tipo compensatorio
            $sql_jornada = "INSERT INTO jornadas 
                            (ci_socio, fecha, horas_trabajadas, descripcion, tipo, estado, fecha_registro)
                            VALUES (?, ?, ?, ?, 'compensatorio', 'aprobada', NOW())";
            
            $stmt_jornada = $this->conexion->prepare($sql_jornada);
            $stmt_jornada->bind_param("isds", $ci_socio, $fecha, $horas, $motivo);
            $stmt_jornada->execute();
            
            $id_jornada = $this->conexion->insert_id;
            
            // 2. Calcular monto compensatorio (horas × $400)
            $monto = $horas * 400;
            
            // 3. Crear pago compensatorio sin comprobante
            $sql_pago = "INSERT INTO pagos 
                        (ci_socio, tipo_pago, monto, fecha_pago, descripcion, estado, fecha_registro)
                        VALUES (?, 'compensatorio', ?, ?, ?, 'sin_comprobante', NOW())";
            
            $descripcion_pago = "Pago compensatorio por $horas horas no cumplidas. Motivo: $motivo";
            
            $stmt_pago = $this->conexion->prepare($sql_pago);
            $stmt_pago->bind_param("idss", $ci_socio, $monto, $fecha, $descripcion_pago);
            $stmt_pago->execute();
            
            $id_pago = $this->conexion->insert_id;
            
            // Confirmar transacción
            $this->conexion->commit();
            
            return [
                'id_jornada' => $id_jornada,
                'id_pago' => $id_pago,
                'monto' => $monto
            ];
            
        } catch (Exception $e) {
            $this->conexion->rollback();
            throw new Exception("Error al registrar horas no cumplidas: " . $e->getMessage());
        }
    }

    // ========== OBTENER JORNADAS POR SOCIO ==========
    public function obtenerPorSocio($ci_socio, $semana_inicio = null, $semana_fin = null) {
        $sql = "SELECT j.*, a.nombre as verificado_por
                FROM jornadas j
                LEFT JOIN administradores a ON j.admin_procesador = a.nombre
                WHERE j.ci_socio = ?";
        
        $params = [$ci_socio];
        $types = 'i';
        
        if ($semana_inicio && $semana_fin) {
            $sql .= " AND j.fecha BETWEEN ? AND ?";
            $params[] = $semana_inicio;
            $params[] = $semana_fin;
            $types .= 'ss';
        }
        
        $sql .= " ORDER BY j.fecha DESC, j.fecha_registro DESC";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $resultado = $stmt->get_result();
        
        $jornadas = [];
        while ($fila = $resultado->fetch_assoc()) {
            $jornadas[] = $fila;
        }
        
        return $jornadas;
    }

    // ========== OBTENER RESUMEN SEMANAL ==========
    public function obtenerResumenSemanal($ci_socio, $fecha_inicio, $fecha_fin) {
        $sql = "SELECT 
                SUM(CASE WHEN tipo = 'trabajadas' AND estado = 'aprobada' THEN horas_trabajadas ELSE 0 END) as aprobadas,
                SUM(CASE WHEN estado = 'pendiente' THEN horas_trabajadas ELSE 0 END) as pendientes,
                SUM(CASE WHEN tipo = 'compensatorio' THEN horas_trabajadas ELSE 0 END) as no_cumplidas
                FROM jornadas
                WHERE ci_socio = ? AND fecha BETWEEN ? AND ?";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("iss", $ci_socio, $fecha_inicio, $fecha_fin);
        $stmt->execute();
        $resultado = $stmt->get_result();
        
        return $resultado->fetch_assoc();
    }

    // ========== LISTAR TODAS LAS JORNADAS (ADMIN) ==========
    public function listarTodas($estado = null, $tipo = null) {
        $sql = "SELECT j.*, s.nombre_completo, s.gmail
                FROM jornadas j
                LEFT JOIN socios s ON j.ci_socio = s.ci
                WHERE 1=1";
        
        $params = [];
        $types = '';
        
        if ($estado && $estado !== 'todos') {
            $sql .= " AND j.estado = ?";
            $params[] = $estado;
            $types .= 's';
        }
        
        if ($tipo && $tipo !== 'todos') {
            $sql .= " AND j.tipo = ?";
            $params[] = $tipo;
            $types .= 's';
        }
        
        $sql .= " ORDER BY j.fecha_registro DESC";
        
        if (!empty($params)) {
            $stmt = $this->conexion->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $resultado = $stmt->get_result();
        } else {
            $resultado = $this->conexion->query($sql);
        }
        
        $jornadas = [];
        while ($fila = $resultado->fetch_assoc()) {
            $jornadas[] = $fila;
        }
        
        return $jornadas;
    }

    // ========== APROBAR JORNADA ==========
    public function aprobar($id_jornada, $ci_admin) {
        $sql = "UPDATE jornadas SET 
                estado = 'aprobada',
                admin_procesador = ?
                WHERE id_jornada = ?";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("ii", $ci_admin, $id_jornada);
        
        return $stmt->execute();
    }

    // ========== RECHAZAR JORNADA ==========
    public function rechazar($id_jornada, $ci_admin, $motivo = '') {
        $sql = "UPDATE jornadas SET 
                estado = 'rechazada',
                admin_procesador = ?,
                descripcion = CONCAT(descripcion, ' [RECHAZADA: ', ?, ']')
                WHERE id_jornada = ?";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("isi", $ci_admin, $motivo, $id_jornada);
        
        return $stmt->execute();
    }

    // ========== OBTENER JORNADA POR ID ==========
    public function obtenerPorId($id_jornada) {
        $sql = "SELECT j.*, s.nombre_completo, s.gmail
                FROM jornadas j
                LEFT JOIN socios s ON j.ci_socio = s.ci
                WHERE j.id_jornada = ?";
        
        $stmt = $this->conexion->prepare($sql);
        $stmt->bind_param("i", $id_jornada);
        $stmt->execute();
        $resultado = $stmt->get_result();
        
        return $resultado->fetch_assoc();
    }

    // ========== OBTENER ESTADÍSTICAS ==========
    public function obtenerEstadisticas() {
        $sql = "SELECT 
                COUNT(*) as total,
                COUNT(CASE WHEN estado = 'pendiente' THEN 1 END) as pendientes,
                COUNT(CASE WHEN estado = 'aprobada' THEN 1 END) as aprobadas,
                COUNT(CASE WHEN estado = 'rechazada' THEN 1 END) as rechazadas,
                SUM(CASE WHEN tipo = 'trabajadas' AND estado = 'aprobada' THEN horas_trabajadas ELSE 0 END) as total_horas_trabajadas,
                SUM(CASE WHEN tipo = 'compensatorio' THEN horas_trabajadas ELSE 0 END) as total_horas_no_cumplidas
                FROM jornadas";
        
        $resultado = $this->conexion->query($sql);
        return $resultado->fetch_assoc();
    }
}
?>