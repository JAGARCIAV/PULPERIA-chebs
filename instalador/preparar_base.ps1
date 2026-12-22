# Prepara la base del cliente antes del git pull: respaldo y columnas nuevas.
# No cambia los archivos del sistema ni los datos que ya existen.
param(
  [string]$Xampp = 'C:\xampp',
  [string]$Proyecto = 'C:\xampp\htdocs\PULPERIA-chebs',
  [string]$Respaldos = 'C:\respaldos_chebs',
  [switch]$SinPreguntar
)
$ErrorActionPreference = 'Stop'
$bin = "$Xampp\mysql\bin"; $utf8 = New-Object System.Text.UTF8Encoding($false)
$carpeta = Join-Path $Respaldos ((Get-Date -Format 'yyyy-MM-dd_HHmmss') + '_antes_de_actualizar')
$cred = $null; $salida = 1

function Decir($t, $c = 'Gray') { Write-Host $t -ForegroundColor $c; if (Test-Path $carpeta) { [IO.File]::AppendAllText("$carpeta\informe.txt", "$t`r`n", $utf8) } }
function Correr([string]$exe, [string]$opciones) {
  $i = New-Object Diagnostics.ProcessStartInfo
  $i.FileName = $exe; $i.Arguments = $opciones; $i.UseShellExecute = $false; $i.CreateNoWindow = $true
  $i.RedirectStandardOutput = $true; $i.RedirectStandardError = $true; $i.WorkingDirectory = $carpeta
  $p = [Diagnostics.Process]::Start($i); $e = $p.StandardError.ReadToEndAsync(); $s = $p.StandardOutput.ReadToEnd()
  $p.WaitForExit(); $script:cod = $p.ExitCode
  return (($s + "`n" + $e.Result) -split "`r?`n" | Where-Object { $_ -ne '' })
}
function Consultar($q) { return Correr "$bin\mysql.exe" "--defaults-extra-file=`"$cred`" -N -e `"$q`"" }
function Contar { return (Consultar "select concat((select count(*) from ventas),' ventas, ',(select count(*) from productos),' productos, ',(select count(*) from detalle_venta),' detalles, ',(select coalesce(sum(cantidad_unidades),0) from lotes),' unidades en lotes')") -join ' ' }
function Copiar($de, $a) { $r = Correr "$env:SystemRoot\System32\robocopy.exe" "`"$de`" `"$a`" /E /R:2 /W:1 /NP /NFL /NDL /NJH /NJS"; if ($cod -ge 8) { throw "No se pudo copiar de $de a ${a}: $($r -join ' ')" } }

try {
  Write-Host "`n=== Preparar la base - Pulpería Chebs ===`n" -ForegroundColor Cyan
  $config = "$Proyecto\config\db_config.php"
  foreach ($f in "$bin\mysql.exe", "$PSScriptRoot\columnas_nuevas.sql") { if (-not (Test-Path $f)) { throw "No encuentro $f" } }
  if (-not (Test-Path "$Proyecto\index.php")) { throw "No encuentro el sistema del cliente en $Proyecto" }
  if (-not (Test-Path $config)) { throw "Falta $config. No se cambió nada." }
  if (-not $SinPreguntar) {
    Write-Host "La tienda debe estar CERRADA y el sistema sin usar.`n" -ForegroundColor Yellow
    if ((Read-Host 'Escribe SI para continuar') -notmatch '^\s*s[ií]\s*$') { Write-Host 'Cancelado. No se cambió nada.'; exit 0 }
  }
  New-Item -ItemType Directory -Force $carpeta | Out-Null
  $txt = [IO.File]::ReadAllText($config)
  $v = @{}
  foreach ($k in 'DB_HOST', 'DB_USER', 'DB_PASS', 'DB_NAME', 'DB_PORT') {
    $m = [regex]::Match($txt, "(?m)^\s*define\(\s*['`"]$k['`"]\s*,\s*['`"]?(.*?)['`"]?\s*\)")
    if (-not $m.Success) { throw "Al archivo db_config.php del cliente le falta $k. No se cambió nada." }
    $v[$k] = $m.Groups[1].Value
  }
  $cred = "$carpeta\_acceso.cnf"; $clave = $v.DB_PASS -replace '\\', '\\' -replace '"', '\"'
  [IO.File]::WriteAllText($cred, "[client]`nhost=127.0.0.1`nport=$($v.DB_PORT)`nuser=$($v.DB_USER)`npassword=`"$clave`"`n[mysql]`ndatabase=$($v.DB_NAME)`n", $utf8)

  Decir '1. Revisando...'
  $r = Consultar 'select 1'; if ($cod -ne 0) { throw "MySQL está apagado o no acepta la conexión. No se cambió nada. $($r -join ' ')" }
  $mal = @(Correr "$bin\mysqlcheck.exe" "--defaults-extra-file=`"$cred`" $($v.DB_NAME)" | Where-Object { $_ -notmatch '\sOK$' })
  if ($mal.Count) { Decir ($mal -join "`r`n") 'Red'; throw 'Hay tablas dañadas. No se cambió nada.' }
  $r = Consultar "select count(*) from information_schema.columns where table_schema='$($v.DB_NAME)' and table_name='movimientos_inventario' and column_name in ('referencia_id','referencia_tipo')"
  if ("$r" -ne '2') { throw 'La base del cliente es más antigua de lo esperado (movimientos_inventario). No se cambió nada.' }
  $antes = Contar; if ($cod -ne 0) { throw "No pude leer la base: $antes" }
  Decir "   $antes"

  Decir '2. Guardando respaldo de la base y del sistema actual...'
  $r = Correr "$bin\mysqldump.exe" "--defaults-extra-file=`"$cred`" --single-transaction --routines --triggers --default-character-set=utf8mb4 --result-file=`"$carpeta\$($v.DB_NAME).sql`" $($v.DB_NAME)"
  if ($cod -ne 0 -or -not (Select-String "$carpeta\$($v.DB_NAME).sql" -Pattern '^-- Dump completed' -Quiet)) { throw "El respaldo no se completó: $r" }
  Copiar $Proyecto "$carpeta\sistema_anterior"
  Decir "   Listo: $carpeta"

  Decir '3. Agregando las columnas nuevas...'
  Copy-Item "$PSScriptRoot\columnas_nuevas.sql" "$carpeta\columnas_nuevas.sql"
  $r = Consultar "source $("$carpeta\columnas_nuevas.sql" -replace '\\', '/')"; if ($cod -ne 0) { throw "No se pudieron agregar las columnas: $r" }
  $r = Consultar "select count(*) from information_schema.columns where table_schema='$($v.DB_NAME)' and concat(table_name,'.',column_name) in ('productos.categoria','productos.vence','retiros_caja.anulado','retiros_caja.anulado_por','retiros_caja.anulado_en','retiros_caja.corrige_a','ventas.clave')"
  if ("$r" -ne '7') { throw "Faltan columnas: hay $r de 7." }

  Decir '4. Comprobando...'
  $despues = Contar; if ($antes -ne $despues) { throw "Los datos no coinciden. Antes: $antes. Ahora: $despues" }
  Decir "   $despues"
  Decir "`r`nLISTO. La base está preparada, con los mismos datos de antes." 'Green'
  Decir 'Ahora haz el git pull (ver la guía).' 'Green'
  Decir "Respaldo guardado en: $carpeta" 'Green'; $salida = 0
} catch {
  Decir "`r`nNO SE COMPLETÓ: $($_.Exception.Message)" 'Red'
  if (Test-Path $carpeta) { Decir "Envía este archivo: $carpeta\informe.txt" 'Yellow' }
} finally {
  if ($cred -and (Test-Path $cred)) { Remove-Item $cred -Force }
}
exit $salida
