# Cambios de base de datos para el cliente

Guía para aplicar en la PC del cliente, desde phpMyAdmin.
Cada cambio nuevo de base de datos se agrega al final como otra sección.

| # | Cambio | Probado en copia local | Aplicado en el cliente |
|---|--------|------------------------|------------------------|
| 1 | Librería: categoría y productos sin vencimiento | 22/12/2026 | ⬜ pendiente |
| 2 | Retiros de caja: corregir y anular | 22/12/2026 | ⬜ pendiente |
| 3 | Ventas: evitar la venta doble | 22/12/2026 (copia de prueba) | ⬜ pendiente |

---

> **Primero** protege MySQL: sigue el orden de `instalador\GUIA_CLIENTE.md`. Los tres cambios de abajo los aplica solo `preparar_base.ps1`.

## Antes de empezar

1. Hazlo con la tienda **cerrada** o sin nadie vendiendo.
2. En XAMPP, **Apache** y **MySQL** deben estar en verde.
3. **Respaldo obligatorio:**
   1. Abre `http://localhost/phpmyadmin`.
   2. A la izquierda, haz clic en la base **`tienda`**.
   3. Pestaña **Exportar** → formato **SQL** → botón **Exportar**.
   4. Revisa que el archivo se descargó y no pesa 0. Guárdalo en un USB.
4. Copia también la carpeta actual del sistema (`C:\xampp\htdocs\PULPERIA-chebs`) a otro lugar.

> **Orden:** primero el SQL, después los archivos nuevos del sistema.
> El sistema viejo funciona con las columnas nuevas, pero el sistema nuevo
> no puede guardar productos ni buscar en "Ingreso de mercadería" sin ellas.

---

## Cambio 1: librería y productos sin vencimiento

Agrega dos columnas a la tabla `productos`:

- `categoria`: `pulperia` o `libreria`.
- `vence`: `1` = tiene fecha de vencimiento, `0` = no vence.

Los productos que ya existen quedan como **pulpería** y **sí vence**, igual que ahora.
No borra ni modifica ventas, lotes ni stock.

### Paso 1. Ejecutar

En phpMyAdmin: clic en la base **`tienda`** → pestaña **SQL** → pega esto → **Continuar**.

```sql
ALTER TABLE productos
  ADD COLUMN IF NOT EXISTS categoria VARCHAR(20) NOT NULL DEFAULT 'pulperia',
  ADD COLUMN IF NOT EXISTS vence TINYINT(1) NOT NULL DEFAULT 1;
```

Si lo ejecutas dos veces por error no pasa nada: la segunda vez no hace cambios.

### Paso 2. Verificar

```sql
SELECT categoria, vence, COUNT(*) AS productos
FROM productos
GROUP BY categoria, vence;
```

Debe salir **una sola fila**: `pulperia`, `1` y el total de productos.

### Paso 3. Copiar los archivos nuevos del sistema

Reemplaza la carpeta del sistema por la nueva, **conservando del cliente**:

- `config/db_config.php` (sus credenciales)
- `uploads/` (las fotos de sus productos)

### Paso 4. Probar

1. Crear un producto de prueba con categoría **Librería**: debe marcarse solo "No vence".
2. Registrarle un lote: no debe pedir fecha.
3. Buscarlo en **Venta**, venderlo y luego anular esa venta: el stock debe volver.
4. Registrar un lote de un producto normal: la fecha debe seguir siendo obligatoria.

### Si algo sale mal

Vuelve a poner la carpeta anterior del sistema. Las columnas nuevas no le molestan,
así que no hace falta tocar la base de datos.

### Opcional: ver lotes con fechas imposibles

Solo consulta, no cambia nada. Muestra los lotes con stock cuya fecha parece inventada
o mal escrita (año 3000, 0026, etc.):

```sql
SELECT p.id, p.nombre, l.id AS lote, l.fecha_vencimiento, l.cantidad_unidades
FROM lotes l
JOIN productos p ON p.id = l.producto_id
WHERE l.activo = 1
  AND l.cantidad_unidades > 0
  AND (l.fecha_vencimiento > '2040-01-01' OR l.fecha_vencimiento < '2020-01-01')
ORDER BY p.nombre;
```

- Si el producto **no vence** (pilas, encendedores…): Productos → Editar → "No vence" → Guardar.
  El sistema quita la fecha de sus lotes con stock.
- Si **sí vence**: corrige la fecha en Lotes → Editar.

---

## Cambio 2: corregir y anular retiros de caja

Agrega cuatro columnas a la tabla `retiros_caja`. No borra ni modifica retiros, ventas ni turnos.

- `anulado`, `anulado_por`, `anulado_en`: si el retiro se anuló, quién y cuándo.
- `corrige_a`: a qué retiro reemplaza una corrección.

> Ejecútalo **antes** de copiar los archivos nuevos: sin estas columnas, la **caja no abre**.
> Los cambios 1 y 2 se pueden aplicar el mismo día, uno después del otro, y copiar los archivos una sola vez.

### Paso 1. Ejecutar

En phpMyAdmin: clic en la base **`tienda`** → pestaña **SQL** → pega esto → **Continuar**.

```sql
ALTER TABLE retiros_caja
  ADD COLUMN IF NOT EXISTS anulado TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS anulado_por INT(11) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS anulado_en DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS corrige_a INT(11) NULL DEFAULT NULL;
```

Si lo ejecutas dos veces por error no pasa nada.

### Paso 2. Verificar

```sql
SHOW COLUMNS FROM retiros_caja;
```

Al final de la lista deben salir `anulado`, `anulado_por`, `anulado_en` y `corrige_a`.

### Paso 3. Probar (con los archivos nuevos ya copiados)

1. En **Caja**, con un turno abierto, registra un retiro de prueba de Bs 1.
2. Como admin: **Usuarios → Retiros de caja → Corregir → Anular retiro**.
3. En la caja, el efectivo esperado debe volver al monto de antes.

### Si algo sale mal

Vuelve a poner la carpeta anterior del sistema. Las columnas nuevas no le molestan,
solo que el sistema viejo volvería a restar los retiros anulados.

---

## Cambio 3: evitar la venta doble

Agrega la columna `clave` a la tabla `ventas`. Si se corta la conexión al cobrar y vuelven a
confirmar, la base reconoce que es el mismo cobro y no lo guarda dos veces.
No modifica las ventas que ya existen.

> Ejecútalo **antes** de copiar los archivos nuevos: sin esta columna **no se puede vender**.
> Hazlo con la tienda cerrada. Después, recarga la página de la caja con **Ctrl + F5**.

### Paso 1. Ejecutar

```sql
ALTER TABLE ventas
  ADD COLUMN IF NOT EXISTS clave CHAR(32) CHARACTER SET ascii NULL DEFAULT NULL,
  ADD UNIQUE INDEX IF NOT EXISTS uq_ventas_clave (clave);
```

Si lo ejecutas dos veces por error no pasa nada.

### Paso 2. Verificar

```sql
SHOW COLUMNS FROM ventas LIKE 'clave';
```

Debe salir una fila con `UNI` en la columna **Key**.

### Si algo sale mal

Vuelve a poner la carpeta anterior del sistema. La columna nueva no le molesta.
