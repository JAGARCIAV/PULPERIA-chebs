<?php
// modelos/retiro_modelo.php
// Nota: la columna `usuario_admin_id` guarda a QUIEN retira (admin o personal).

function registrarRetiroCaja($conexion, $turno_id, $usuario_id, $monto, $motivo) {
    $turno_id   = (int)$turno_id;
    $usuario_id = (int)$usuario_id;
    $monto      = round((float)$monto, 2);
    $motivo     = mb_substr(trim((string)$motivo), 0, 255, 'UTF-8');

    if (!is_finite($monto) || $monto <= 0 || $monto > 99999999.99) {
        return ["ok"=>false, "msg"=>"Monto inválido."];
    }
    if ($motivo === "") {
        return ["ok"=>false, "msg"=>"Escribe el motivo del retiro."];
    }

    $conexion->begin_transaction();
    try {
        // Bloquea el turno: así no puede cerrarse mientras se guarda el retiro
        $t = $conexion->prepare("SELECT id FROM turnos WHERE id=? AND estado='abierto' LIMIT 1 FOR UPDATE");
        $t->bind_param("i", $turno_id);
        $t->execute();
        if (!$t->get_result()->fetch_assoc()) {
            $conexion->rollback();
            return ["ok"=>false, "msg"=>"Ese turno ya no está abierto. No se registró el retiro."];
        }

        $stmt = $conexion->prepare(
            "INSERT INTO retiros_caja (turno_id, usuario_admin_id, monto, motivo) VALUES (?, ?, ?, ?)"
        );
        $stmt->bind_param("iids", $turno_id, $usuario_id, $monto, $motivo);
        $stmt->execute();
        $id = (int)$conexion->insert_id;

        $conexion->commit();
        return ["ok"=>true, "msg"=>"Retiro registrado", "retiro_id"=>$id];
    } catch (Throwable $e) {
        $conexion->rollback();
        error_log("CHEBS retiro: " . $e->getMessage());
        return ["ok"=>false, "msg"=>"No se pudo guardar el retiro. Intenta de nuevo."];
    }
}

/**
 * Corrige o anula un retiro (solo admin, lo controla el controlador).
 * - $monto === null → solo anula.
 * - Con monto y motivo → anula el original y crea otro igual (mismo turno, persona
 *   y hora) con los datos correctos. El original nunca se borra.
 * Si el turno ya se cerró, recalcula sus retiros, efectivo esperado y diferencia.
 */
function corregirRetiroCaja($conexion, $retiro_id, $admin_id, $monto = null, $motivo = '') {
    $retiro_id = (int)$retiro_id;
    $admin_id  = (int)$admin_id;

    if ($monto !== null) {
        $monto  = round((float)$monto, 2);
        $motivo = mb_substr(trim((string)$motivo), 0, 255, 'UTF-8');
        if (!is_finite($monto) || $monto <= 0 || $monto > 99999999.99) return ["ok"=>false, "msg"=>"Monto inválido."];
        if ($motivo === '') return ["ok"=>false, "msg"=>"Escribe el motivo del retiro."];
    }

    $conexion->begin_transaction();
    try {
        // Primero el turno y luego el retiro: mismo orden que al retirar y al cerrar
        $s = $conexion->prepare("SELECT t.id, t.estado FROM turnos t
                                 WHERE t.id = (SELECT turno_id FROM retiros_caja WHERE id=?) FOR UPDATE");
        $s->bind_param("i", $retiro_id);
        $s->execute();
        $turno = $s->get_result()->fetch_assoc();

        $s = $conexion->prepare("SELECT * FROM retiros_caja WHERE id=? FOR UPDATE");
        $s->bind_param("i", $retiro_id);
        $s->execute();
        $r = $s->get_result()->fetch_assoc();

        $error = null;
        if (!$turno || !$r) $error = "Ese retiro no existe.";
        elseif ((int)$r['anulado'] === 1) $error = "Ese retiro ya estaba anulado.";
        elseif ($monto !== null && $monto === round((float)$r['monto'], 2) && $motivo === (string)$r['motivo']) $error = "No cambiaste nada.";
        if ($error) {
            $conexion->rollback();
            return ["ok"=>false, "msg"=>$error];
        }

        $s = $conexion->prepare("UPDATE retiros_caja SET anulado=1, anulado_por=?, anulado_en=NOW() WHERE id=?");
        $s->bind_param("ii", $admin_id, $retiro_id);
        $s->execute();

        if ($monto !== null) {
            $s = $conexion->prepare("INSERT INTO retiros_caja (turno_id, usuario_admin_id, monto, motivo, creado_en, corrige_a)
                                     VALUES (?, ?, ?, ?, ?, ?)");
            $s->bind_param("iidssi", $r['turno_id'], $r['usuario_admin_id'], $monto, $motivo, $r['creado_en'], $retiro_id);
            $s->execute();
        }

        if ($turno['estado'] === 'cerrado') {
            $s = $conexion->prepare("SELECT COALESCE(SUM(monto),0) AS total FROM retiros_caja WHERE turno_id=? AND anulado=0");
            $s->bind_param("i", $turno['id']);
            $s->execute();
            $total = $s->get_result()->fetch_assoc()['total'];

            // MySQL asigna en orden: cada línea usa el valor ya actualizado de la anterior
            $s = $conexion->prepare("UPDATE turnos
                SET total_retiros = ?,
                    efectivo_esperado = efectivo_inicial_contado + total_ventas - total_retiros,
                    diferencia = IF(efectivo_cierre_contado IS NULL, 0, efectivo_cierre_contado - efectivo_esperado)
                WHERE id = ?");
            $s->bind_param("si", $total, $turno['id']);
            $s->execute();
        }

        $conexion->commit();
        return ["ok"=>true, "msg"=>"Listo"];
    } catch (Throwable $e) {
        $conexion->rollback();
        error_log("CHEBS corregir retiro: " . $e->getMessage());
        return ["ok"=>false, "msg"=>"No se pudo guardar la corrección. Intenta de nuevo."];
    }
}

/** Retiros de un turno, en orden, con el nombre de quien retiró. */
function obtenerRetirosTurno($conexion, $turno_id) {
    $turno_id = (int)$turno_id;
    $stmt = $conexion->prepare(
        "SELECT r.id, r.monto, r.motivo, r.creado_en, u.nombre
         FROM retiros_caja r
         JOIN usuarios u ON u.id = r.usuario_admin_id
         WHERE r.turno_id = ? AND r.anulado = 0
         ORDER BY r.id"
    );
    $stmt->bind_param("i", $turno_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** Filtro común del historial. $usuario_id = 0 → todos. Fechas 'Y-m-d' o ''. */
function _retirosFiltro($usuario_id, $desde, $hasta) {
    $where = []; $types = ''; $params = [];
    if ((int)$usuario_id > 0) { $where[] = "r.usuario_admin_id = ?"; $types .= 'i'; $params[] = (int)$usuario_id; }
    if ($desde !== '') { $where[] = "r.creado_en >= ?"; $types .= 's'; $params[] = $desde . ' 00:00:00'; }
    if ($hasta !== '') { $where[] = "r.creado_en <= ?"; $types .= 's'; $params[] = $hasta . ' 23:59:59'; }
    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $types, $params];
}

/** Cantidad (con anulados, para paginar) y suma (sin anulados) de los retiros del filtro. */
function resumenRetiros($conexion, $usuario_id = 0, $desde = '', $hasta = '') {
    [$where, $types, $params] = _retirosFiltro($usuario_id, $desde, $hasta);
    $stmt = $conexion->prepare("SELECT COUNT(*) AS cantidad, COALESCE(SUM(CASE WHEN r.anulado=0 THEN r.monto ELSE 0 END),0) AS total FROM retiros_caja r $where");
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return ['cantidad' => (int)$row['cantidad'], 'total' => (float)$row['total']];
}

function obtenerRetirosLista($conexion, $usuario_id, $desde, $hasta, $limite, $offset) {
    [$where, $types, $params] = _retirosFiltro($usuario_id, $desde, $hasta);
    $stmt = $conexion->prepare(
        "SELECT r.id, r.turno_id, r.monto, r.motivo, r.creado_en,
                r.anulado, r.anulado_en, r.corrige_a, a.nombre AS anulado_por_nombre,
                u.nombre, u.rol, t.responsable, t.estado AS turno_estado
         FROM retiros_caja r
         JOIN usuarios u ON u.id = r.usuario_admin_id
         JOIN turnos t   ON t.id = r.turno_id
         LEFT JOIN usuarios a ON a.id = r.anulado_por
         $where
         ORDER BY r.id DESC
         LIMIT ? OFFSET ?"
    );
    $types .= 'ii'; $params[] = (int)$limite; $params[] = (int)$offset;
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
