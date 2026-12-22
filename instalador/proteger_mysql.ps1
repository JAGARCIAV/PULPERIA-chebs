# Protege el MySQL de XAMPP: agrega la línea "console" a my.ini.
# Revisa y respalda antes de cambiar. No modifica ventas, productos ni stock.
param(
  [string]$Mysql = 'C:\xampp\mysql',
  [string]$Ini = '',
  [string]$Config = '',
  [string]$Proyecto = '',
  [string]$Respaldos = 'C:\respaldos_chebs',
  [switch]$SinPreguntar
)
$ErrorActionPreference = 'Stop'
if (-not $Ini)    { $Ini = "$Mysql\bin\my.ini" }
if (-not $Proyecto) { $Proyecto = Split-Path $PSScriptRoot; if (-not (Test-Path "$Proyecto\config\db_config.php")) { $Proyecto = 'C:\xampp\htdocs\PULPERIA-chebs' } }
if (-not $Config) { $Config = "$Proyecto\config\db_config.php" }
$bin = "$Mysql\bin"
$utf8 = New-Object System.Text.UTF8Encoding($false)
$latin = [Text.Encoding]::GetEncoding(28591)   # conserva cada byte de my.ini
$carpeta = Join-Path $Respaldos (Get-Date -Format 'yyyy-MM-dd_HHmmss')
$cred = $null; $detenido = $false; $iniCambiado = $false

function Decir($t, $c = 'Gray') { Write-Host $t -ForegroundColor $c; if (Test-Path $carpeta) { [IO.File]::AppendAllText("$carpeta\informe.txt", "$t`r`n", $utf8) } }
# Ejecuta un programa y devuelve su salida; el código queda en $script:cod
function Correr([string]$exe, [string]$opciones) {
  $i = New-Object Diagnostics.ProcessStartInfo
  $i.FileName = $exe; $i.Arguments = $opciones; $i.UseShellExecute = $false; $i.CreateNoWindow = $true
  $i.RedirectStandardOutput = $true; $i.RedirectStandardError = $true; $i.WorkingDirectory = $carpeta
  $p = [Diagnostics.Process]::Start($i); $e = $p.StandardError.ReadToEndAsync(); $s = $p.StandardOutput.ReadToEnd()
  $p.WaitForExit(); $script:cod = $p.ExitCode
  return (($s + "`n" + $e.Result) -split "`r?`n" | Where-Object { $_ -ne '' })
}
function Consultar($q) { return Correr "$bin\mysql.exe" "--defaults-extra-file=`"$cred`" -N -e `"$q`"" }
function Problemas { return @(Correr "$bin\mysqlcheck.exe" "--defaults-extra-file=`"$cred`" --all-databases" | Where-Object { $_ -notmatch '\sOK$' }) }
function Encendido { return [bool](Get-NetTCPConnection -LocalPort $puerto -State Listen -ErrorAction SilentlyContinue) }
function Iniciar {
  $p = Start-Process "$bin\mysqld.exe" -PassThru -WindowStyle Hidden -WorkingDirectory (Split-Path $Mysql) -ArgumentList "--defaults-file=`"$Ini`"", '--standalone', '--console'
  for ($n = 0; $n -lt 60; $n++) { Start-Sleep -Milliseconds 500; $r = Consultar 'select 1'; if ($cod -eq 0) { return $true }; if ($p.HasExited) { return $false } }
  return $false
}
function Contar { return (Consultar "select concat((select count(*) from ventas),' ventas, ',(select count(*) from productos),' productos, ',(select coalesce(sum(cantidad_unidades),0) from lotes),' unidades en lotes')") -join ' ' }

try {
  Write-Host "`n=== Proteger MySQL - Pulpería Chebs ===`n" -ForegroundColor Cyan
  foreach ($f in "$bin\mysqld.exe", "$bin\aria_chk.exe", $Ini, $Config) { if (-not (Test-Path $f)) { throw "No encuentro $f" } }
  $texto = [IO.File]::ReadAllText($Ini, $latin)
  $sec = [regex]::Match($texto, '(?ms)^\[mysqld\][ \t]*\r?$(.*?)(?=^\[|\z)').Groups[1].Value
  $datos = ([regex]::Match($sec, '(?m)^\s*datadir\s*=\s*"?([^"\r\n]+)').Groups[1].Value.Trim()) -replace '/', '\'
  $puerto = [int]('0' + [regex]::Match($sec, '(?m)^\s*port\s*=\s*(\d+)').Groups[1].Value); if (-not $puerto) { $puerto = 3306 }
  if (-not $datos -or -not (Test-Path "$datos\ibdata1")) { throw 'No encuentro la carpeta de datos indicada en my.ini' }
  if ($sec -match '(?m)^\s*console\s*\r?$') { Write-Host 'Este MySQL ya tiene la línea "console". No hay nada que hacer.' -ForegroundColor Green; exit 0 }
  if (-not (Encendido)) { throw 'MySQL está apagado. Préndelo en el panel de XAMPP y vuelve a ejecutar esto.' }

  if (-not $SinPreguntar) {
    Write-Host "La tienda debe estar CERRADA: nadie vendiendo durante unos 2 minutos.`n" -ForegroundColor Yellow
    if ((Read-Host 'Escribe SI para continuar') -notmatch '^\s*s[ií]\s*$') { Write-Host 'Cancelado. No se cambió nada.'; exit 0 }
  }
  New-Item -ItemType Directory -Force $carpeta | Out-Null

  # Usuario y clave salen de config/db_config.php del propio sistema
  $php = [IO.File]::ReadAllText($Config)
  $v = @{}; foreach ($k in 'DB_USER', 'DB_PASS', 'DB_NAME') { $v[$k] = [regex]::Match($php, "define\(\s*['`"]$k['`"]\s*,\s*['`"](.*?)['`"]\s*\)").Groups[1].Value }
  $cred = "$carpeta\_acceso.cnf"
  $clave = $v.DB_PASS -replace '\\', '\\' -replace '"', '\"'
  [IO.File]::WriteAllText($cred, "[client]`nhost=127.0.0.1`nport=$puerto`nuser=$($v.DB_USER)`npassword=`"$clave`"`n[mysql]`ndatabase=$($v.DB_NAME)`n", $utf8)

  Decir '1. Revisando que todas las tablas estén sanas...'
  $r = Consultar 'select 1'; if ($cod -ne 0) { throw "MySQL no acepta la conexión: $($r -join ' ')" }
  $mal = Problemas
  $rotas = @($mal | Where-Object { $_ -match '^[\w-]+\.\S+\s*$' } | ForEach-Object { $_.Trim() })
  if ($mal.Count) {
    Decir ($mal -join "`r`n") 'Yellow'
    if ($mal -match 'Got error: 20') { throw 'MySQL se cortó durante la revisión. No se cambió nada. No lo vuelvas a prender y envía el informe.' }
    if (-not $rotas.Count -or @($rotas | Where-Object { $_ -notmatch '^mysql\.' }).Count) { throw 'Hay tablas dañadas que no son internas de MySQL. No se cambió nada. NO reinicies MySQL.' }
  }
  $antes = Contar; if ($cod -ne 0) { throw "No pude leer la base $($v.DB_NAME): $antes" }
  Decir "   Datos del sistema: $antes"

  Decir '2. Guardando respaldos...'
  Copy-Item $Ini "$carpeta\my.ini"
  $r = Correr "$bin\mysqldump.exe" "--defaults-extra-file=`"$cred`" --single-transaction --routines --triggers --default-character-set=utf8mb4 --result-file=`"$carpeta\$($v.DB_NAME).sql`" $($v.DB_NAME)"
  if ($cod -ne 0 -or -not (Select-String "$carpeta\$($v.DB_NAME).sql" -Pattern '^-- Dump completed' -Quiet)) { throw "El respaldo no se completó: $r" }
  if ($rotas.Count) {
    Decir "   Reparando tablas internas dañadas: $($rotas -join ', ')"
    New-Item -ItemType Directory -Force "$carpeta\internas_danadas" | Out-Null
    Copy-Item "$datos\mysql\*" "$carpeta\internas_danadas" -Recurse
    foreach ($t in $rotas) { $r = Consultar "repair table $t" }
    $mal = Problemas
    if ($mal.Count) { Decir ($mal -join "`r`n") 'Red'; throw 'No se pudieron reparar solas. NO reinicies MySQL.' }
    $r = Consultar "select count(*) from mysql.global_priv where user='$($v.DB_USER)' and host in ('localhost','127.0.0.1')"
    if ($cod -ne 0 -or [int]"$r" -lt 1) { throw 'La reparación no recuperó el usuario de MySQL. NO reinicies MySQL.' }
    Decir '   Reparadas.'
  }
  # Copia de las tablas internas ahora que están sanas: el último apagado
  # sin protección todavía puede dañarlas.
  $r = Consultar 'flush tables'; if ($cod -ne 0) { throw "No pude preparar la copia: $r" }
  $internas = @(Get-ChildItem $datos -Recurse -Filter *.MAI | ForEach-Object { $_.FullName.Substring($datos.Length).TrimStart('\') -replace '\.MAI$', '' })
  foreach ($t in $internas) {
    New-Item -ItemType Directory -Force (Split-Path "$carpeta\internas\$t") | Out-Null
    foreach ($e in 'frm', 'MAD', 'MAI') { Copy-Item "$datos\$t.$e" "$carpeta\internas\$t.$e" }
  }
  foreach ($t in $internas) {
    $r = Correr "$bin\aria_chk.exe" "--no-defaults -h`"$carpeta\internas`" --zerofill `"$carpeta\internas\$t`""
    $r = Correr "$bin\aria_chk.exe" "--no-defaults -h`"$carpeta\internas`" --check `"$carpeta\internas\$t`""
    if ($cod -ne 0) { Decir ($r -join "`r`n"); throw "La copia de $t no salió bien. No se cambió my.ini; ejecuta esto otra vez." }
  }
  Decir "   Listo: $carpeta"

  Decir '3. Apagando MySQL de forma ordenada...'
  $r = Correr "$bin\mysqladmin.exe" "--defaults-extra-file=`"$cred`" shutdown"; if ($cod -ne 0) { throw "No se pudo apagar: $r" }
  $detenido = $true
  for ($n = 0; $n -lt 60; $n++) { try { [IO.File]::Open("$datos\ibdata1", 'Open', 'ReadWrite', 'None').Close(); $libre = $true; break } catch { $libre = $false; Start-Sleep -Milliseconds 500 } }
  if (-not $libre) { throw 'MySQL no terminó de cerrarse.' }

  Decir '4. Agregando la protección...'
  $sal = if ($texto.Contains("`r`n")) { "`r`n" } else { "`n" }
  $nuevo = ([regex]'(?m)^\[mysqld\][ \t]*\r?\n').Replace($texto, "[mysqld]${sal}# No quitar: evita que MySQL escriba sus mensajes dentro de las tablas${sal}console$sal", 1)
  [IO.File]::WriteAllText($Ini, $nuevo, $latin); $iniCambiado = $true
  New-Item -ItemType Directory -Force "$carpeta\aria_anterior" | Out-Null
  Move-Item "$datos\aria_log*" "$carpeta\aria_anterior"
  foreach ($t in $internas) {
    foreach ($e in 'frm', 'MAD', 'MAI') { Copy-Item "$carpeta\internas\$t.$e" "$datos\$t.$e" -Force }
    $r = Correr "$bin\aria_chk.exe" "--no-defaults -h`"$datos`" --zerofill `"$datos\$t`""; if ($cod -ne 0) { throw "No pude preparar $t : $r" }
  }

  Decir '5. Prendiendo MySQL y revisando de nuevo...'
  if (-not (Iniciar)) { throw 'MySQL no volvió a prender.' }
  $detenido = $false
  $mal = Problemas; $despues = Contar
  if ($mal.Count) { Decir ($mal -join "`r`n") 'Red'; throw 'MySQL prendió, pero alguna tabla no está sana. NO lo reinicies.' }
  if ($antes -ne $despues) { throw "Los datos no coinciden. Antes: $antes. Ahora: $despues" }
  Decir "   Todo sano: $despues"
  Decir "`r`nLISTO. MySQL quedó protegido y prendido. Ya puedes usar el sistema." 'Green'
  Decir "Respaldo guardado en: $carpeta" 'Green'
  $salida = 0
} catch {
  Decir "`r`nNO SE COMPLETÓ: $($_.Exception.Message)" 'Red'
  if ($detenido) {
    if (-not (Encendido)) {
      if ($iniCambiado) { Copy-Item "$carpeta\my.ini" $Ini -Force; Decir 'Se volvió a poner el my.ini anterior.' 'Yellow' }
      try { if (Iniciar) { Decir 'MySQL quedó prendido otra vez.' 'Yellow' } else { Decir 'MySQL quedó APAGADO.' 'Red' } } catch { Decir 'MySQL quedó APAGADO.' 'Red' }
    }
  }
  if (Test-Path $carpeta) { Decir "Envía este archivo: $carpeta\informe.txt" 'Yellow' }
  $salida = 1
} finally {
  if ($cred -and (Test-Path $cred)) { Remove-Item $cred -Force }
}
exit $salida
