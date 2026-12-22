<?php
require_once __DIR__ . "/../config/auth.php";
// ✅ FIX C-2: solo admin. La vista (vistas/productos/crear.php) ya era
// admin-only; este controlador aceptaba también 'empleado', lo que permitía
// crear productos con un POST directo, saltándose el menú.
require_role(['admin']);

require_once "../config/conexion.php";
require_once "../modelos/producto_modelo.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../vistas/productos/crear.php");
    exit;
}

if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    header("Location: ../vistas/productos/crear.php?error=seguridad");
    exit;
}

$nombre = trim($_POST['nombre'] ?? '');
$nombre = preg_replace('/\s+/', ' ', $nombre); // ✅ quita dobles espacios (anti-trampa)
$descripcion = trim($_POST['descripcion'] ?? '');
$precio_unidad = (float)($_POST['precio_unidad'] ?? 0);

// ✅ costo por unidad (mayorista) opcional
$costo_unidad_raw = trim((string)($_POST['costo_unidad'] ?? ''));
$costo_unidad = ($costo_unidad_raw === '' ? null : (float)$costo_unidad_raw);

// ✅ barcode: vacío → NULL (regla crítica: nunca guardar '')
$barcode_raw = trim($_POST['barcode'] ?? '');
$barcode = $barcode_raw !== '' ? $barcode_raw : null;

// ✅ categoría y si maneja fecha de vencimiento (1 = vence, 0 = no vence)
$categoria = normalizarCategoria($_POST['categoria'] ?? '');
$vence = (($_POST['vence'] ?? '1') === '0') ? 0 : 1;

// legacy (ya no lo usaremos para caja)
$precio_paquete = 0.00;
$unidades_paquete = 1;

if ($nombre === '' || $precio_unidad <= 0) {
    header("Location: ../vistas/productos/crear.php?error=datos_invalidos");
    exit;
}

if ($barcode !== null && mb_strlen($barcode) > 50) {
    header("Location: ../vistas/productos/crear.php?error=barcode_largo");
    exit;
}

/* =========================================================
   ✅ BLOQUEAR DUPLICADOS (activo=1) por nombre
   - iguala may/min y TRIM + normaliza espacios
   ========================================================= */
$stmt = $conexion->prepare("
  SELECT id, nombre
  FROM productos
  WHERE activo=1
    AND LOWER(TRIM(nombre)) = LOWER(TRIM(?))
  LIMIT 1
");
if ($stmt) {
    $stmt->bind_param("s", $nombre);
    $stmt->execute();
    $existe = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existe) {
        $idExist = (int)($existe['id'] ?? 0);
        $nomExist = urlencode((string)($existe['nombre'] ?? $nombre));
        header("Location: ../vistas/productos/crear.php?err=duplicado&id_existente={$idExist}&nombre={$nomExist}");
        exit;
    }
}

/* =========================================================
   ✅ VALIDACIÓN BACKEND (NO se puede saltar)
   ========================================================= */

// 0) barcode único: si viene, verificar que no esté ya en uso
if ($barcode !== null) {
    $stmt_bc = $conexion->prepare("SELECT id FROM productos WHERE barcode = ? LIMIT 1");
    if ($stmt_bc) {
        $stmt_bc->bind_param("s", $barcode);
        $stmt_bc->execute();
        $dup_bc = $stmt_bc->get_result()->fetch_assoc();
        $stmt_bc->close();
        if ($dup_bc) {
            header("Location: ../vistas/productos/crear.php?error=barcode_duplicado");
            exit;
        }
    }
}

// 1) costo_unidad no puede ser mayor que precio_unidad
if ($costo_unidad !== null && $costo_unidad > $precio_unidad) {
    header("Location: ../vistas/productos/crear.php?error=costo_mayor");
    exit;
}

// 2) Validar presentaciones si llegaron
$pres_nombres  = $_POST['pres_nombre'] ?? [];
$pres_unidades = $_POST['pres_unidades'] ?? [];
$pres_precios  = $_POST['pres_precio'] ?? [];
$pres_costos   = $_POST['pres_costo'] ?? [];

if (!is_array($pres_nombres))  $pres_nombres = [];
if (!is_array($pres_unidades)) $pres_unidades = [];
if (!is_array($pres_precios))  $pres_precios = [];
if (!is_array($pres_costos))   $pres_costos = [];

$max = max(count($pres_nombres), count($pres_unidades), count($pres_precios), count($pres_costos));

for ($i = 0; $i < $max; $i++) {
    $n = trim((string)($pres_nombres[$i] ?? ''));
    if ($n === '') continue;

    $u_raw = trim((string)($pres_unidades[$i] ?? ''));
    $p_raw = trim((string)($pres_precios[$i] ?? ''));
    $c_raw = trim((string)($pres_costos[$i] ?? ''));

    $u = (int)$u_raw;
    $p = (float)$p_raw;
    $c = ($c_raw === '' ? null : (float)$c_raw);

    if ($u <= 0 || $p < 0) {
        header("Location: ../vistas/productos/crear.php?error=pres_invalida");
        exit;
    }

    if ($c !== null && $c > $p) {
        header("Location: ../vistas/productos/crear.php?error=pres_costo_mayor&idx=" . ($i+1));
        exit;
    }

    if ($c === null && $costo_unidad !== null) {
        $costo_derivado = $costo_unidad * $u;
        if ($costo_derivado > $p) {
            header("Location: ../vistas/productos/crear.php?error=pres_derivado_mayor&idx=" . ($i+1));
            exit;
        }
    }
}

/* =========================================================
   ✅ GUARDAR PRODUCTO + PRESENTACIONES + IMAGEN
   - producto y presentaciones dentro de transacción (atómicos)
   - imagen fuera: falla de imagen no invalida el producto
   ========================================================= */
$conexion->begin_transaction();

try {
    $id_nuevo = guardarProducto(
        $conexion,
        $nombre,
        $descripcion,
        $precio_unidad,
        $precio_paquete,
        $unidades_paquete,
        $costo_unidad,
        $barcode,
        $categoria,
        $vence
    );

    if ((int)$id_nuevo <= 0) {
        $conexion->rollback();
        header("Location: ../vistas/productos/crear.php?error=guardar");
        exit;
    }

    guardarPresentacionesProducto(
        $conexion,
        (int)$id_nuevo,
        $pres_nombres,
        $pres_unidades,
        $pres_precios,
        $pres_costos
    );

    $conexion->commit();

    /* =========================================================
       ✅ SUBIR IMAGEN (OPCIONAL) Y GUARDAR EN BD
       ========================================================= */
    if (isset($_FILES['imagen']) && is_array($_FILES['imagen']) && ($_FILES['imagen']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {

        if (($_FILES['imagen']['error'] ?? UPLOAD_ERR_OK) === UPLOAD_ERR_OK) {

            $tmp  = $_FILES['imagen']['tmp_name'] ?? '';
            $size = (int)($_FILES['imagen']['size'] ?? 0);

            // Límite 5MB
            if ($size > 0 && $size <= 5 * 1024 * 1024 && is_uploaded_file($tmp)) {

                // ✅ Validar MIME real del binario (no confiar en nombre ni en $_FILES['type'])
                $mime_map = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp',
                ];

                $finfo    = finfo_open(FILEINFO_MIME_TYPE);
                $mime_real = finfo_file($finfo, $tmp);
                finfo_close($finfo);

                if ($mime_real !== false && isset($mime_map[$mime_real])) {

                    // ✅ Extensión derivada del MIME validado, no del nombre original
                    $ext = $mime_map[$mime_real];

                    $dir = __DIR__ . '/../uploads/productos/';
                    if (!is_dir($dir)) @mkdir($dir, 0755, true);

                    $nuevoNombre = 'prod_' . (int)$id_nuevo . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $destino     = $dir . $nuevoNombre;

                    if (move_uploaded_file($tmp, $destino)) {

                        $imagenPath = 'uploads/productos/' . $nuevoNombre;

                        $stmt = $conexion->prepare("UPDATE productos SET imagen = ? WHERE id = ?");
                        if ($stmt) {
                            $stmt->bind_param("si", $imagenPath, $id_nuevo);
                            $stmt->execute();
                            $stmt->close();
                        }
                    }
                }
            }
        }
    }

    header("Location: ../vistas/productos/crear.php?creado=1&id=" . (int)$id_nuevo);
    exit;

} catch (Throwable $e) {
    $conexion->rollback();
    header("Location: ../vistas/productos/crear.php?error=sql");
    exit;
}