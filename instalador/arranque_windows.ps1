# MySQL y Apache arrancan con Windows (como servicios) y solo aceptan
# conexiones de esta misma máquina. Con -Quitar se deja todo como antes.
param(
  [string]$Xampp = 'C:\xampp',
  [string]$Ini = '',
  [string]$Conf = '',
  [string]$ConfSsl = '',
  [string]$Config = '',
  [string]$Proyecto = '',
  [string]$ServMysql = 'mysql',
  [string]$ServApache = 'Apache2.4',
  [string]$Pagina = '/PULPERIA-CHEBS/',
  [string]$Respaldos = 'C:\respaldos_chebs',
  [switch]$Quitar,
  [switch]$SinPreguntar
)
$ErrorActionPreference = 'Stop'
$Mysql = "$Xampp\mysql"; $bin = "$Mysql\bin"; $httpd = "$Xampp\apache\bin\httpd.exe"
if (-not $Proyecto) { $Proyecto = Split-Path $PSScriptRoot; if (-not (Test-Path "$Proyecto\config\db_config.php")) { $Proyecto = 'C:\xampp\htdocs\PULPERIA-chebs' } }
if (-not $Ini)     { $Ini = "$bin\my.ini" }
if (-not $Conf)    { $Conf = "$Xampp\apache\conf\httpd.conf" }
if (-not $ConfSsl) { $ConfSsl = "$Xampp\apache\conf\extra\httpd-ssl.conf" }
if (-not $Config)  { $Config = "$proyecto\config\db_config.php" }
$utf8 = New-Object System.Text.UTF8Encoding($false)
$latin = [Text.Encoding]::GetEncoding(28591)
$carpeta = Join-Path $Respaldos ((Get-Date -Format 'yyyy-MM-dd_HHmmss') + '_arranque')
$cuenta = 'NT AUTHORITY\LocalService'      # cuenta de Windows con pocos permisos
$cred = $null; $tocado = $false; $salida = 1
$marca = '# Pulperia Chebs: solo esta maquina'
$reglas = "Pulperia Chebs - solo esta maquina ($ServMysql)", "Pulperia Chebs - solo esta maquina ($ServApache)"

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
function Problemas { return @(Correr "$bin\mysqlcheck.exe" "--defaults-extra-file=`"$cred`" --all-databases" | Where-Object { $_ -notmatch '\sOK$' }) }
function Contar { return (Consultar "select concat((select count(*) from ventas),' ventas, ',(select count(*) from productos),' productos, ',(select coalesce(sum(cantidad_unidades),0) from lotes),' unidades en lotes')") -join ' ' }
function EsperarMysql { for ($n = 0; $n -lt 60; $n++) { $r = Consultar 'select 1'; if ($cod -eq 0) { return $true }; Start-Sleep -Milliseconds 500 }; return $false }
function PaginaOk {
  for ($n = 0; $n -lt 20; $n++) {
    try { $w = Invoke-WebRequest "http://localhost:$puertoWeb$Pagina" -UseBasicParsing -TimeoutSec 15; return ($w.StatusCode -eq 200 -and $w.Content -notmatch 'No se pudo conectar') } catch { Start-Sleep -Milliseconds 500 }
  }
  return $false
}
function Libre($puerto) { for ($n = 0; $n -lt 60; $n++) { if (-not (Get-NetTCPConnection -LocalPort $puerto -State Listen -ErrorAction SilentlyContinue)) { return $true }; Start-Sleep -Milliseconds 500 }; return $false }
function ApagarMysql {
  $s = Get-Service $ServMysql -ErrorAction SilentlyContinue
  if ($s -and $s.Status -ne 'Stopped') { Stop-Service $ServMysql }
  elseif (Get-NetTCPConnection -LocalPort $puertoBd -State Listen -ErrorAction SilentlyContinue) { $r = Correr "$bin\mysqladmin.exe" "--defaults-extra-file=`"$cred`" shutdown"; if ($cod -ne 0) { throw "No se pudo apagar MySQL: $r" } }
  if (-not (Libre $puertoBd)) { throw 'MySQL no terminó de cerrarse.' }
  for ($n = 0; $n -lt 60; $n++) { try { [IO.File]::Open("$datos\ibdata1", 'Open', 'ReadWrite', 'None').Close(); return } catch { Start-Sleep -Milliseconds 500 } }
  throw 'MySQL no terminó de cerrarse.'
}
function ApagarApache {
  $s = Get-Service $ServApache -ErrorAction SilentlyContinue
  if ($s -and $s.Status -ne 'Stopped') { Stop-Service $ServApache }
  else {
    foreach ($id in @(Get-NetTCPConnection -LocalPort $puertoWeb -State Listen -ErrorAction SilentlyContinue | Select-Object -ExpandProperty OwningProcess -Unique)) {
      $q = Get-CimInstance Win32_Process -Filter "ProcessId=$id"
      if ($q.ExecutablePath -ne $httpd) { throw "El puerto $puertoWeb lo usa otro programa: $($q.Name). Ciérralo y vuelve a intentar." }
      $padre = Get-CimInstance Win32_Process -Filter "ProcessId=$($q.ParentProcessId)"
      if ($padre -and $padre.ExecutablePath -eq $httpd) { $id = $padre.ProcessId }
      try { [void][Threading.EventWaitHandle]::OpenExisting("ap${id}_shutdown").Set() } catch { Stop-Process -Id $id -Force }
    }
  }
  if (-not (Libre $puertoWeb)) { throw 'Apache no terminó de cerrarse.' }
}
function QuitarTodo {
  ApagarApache; ApagarMysql
  foreach ($s in $ServApache, $ServMysql) { if (Get-Service $s -ErrorAction SilentlyContinue) { $r = Correr "$env:SystemRoot\System32\sc.exe" "delete `"$s`"" } }
  Get-NetFirewallRule -DisplayName $reglas -ErrorAction SilentlyContinue | Remove-NetFirewallRule
  foreach ($f in $Conf, $ConfSsl) {
    if (Test-Path $f) {
      $t = [IO.File]::ReadAllText($f, $latin)
      $n = [regex]::Replace($t, "(?m)^$([regex]::Escape($marca))\r?\nListen 127\.0\.0\.1:(\d+)\r?\nListen \[::1\]:\d+", 'Listen $1')
      if ($n -ne $t) { [IO.File]::WriteAllText($f, $n, $latin) }
    }
  }
}
function PrenderComoAntes {
  Start-Process "$bin\mysqld.exe" -WindowStyle Hidden -WorkingDirectory $Xampp -ArgumentList "--defaults-file=`"$Ini`"", '--standalone', '--console'
  Start-Process $httpd -WindowStyle Hidden -WorkingDirectory $Xampp -ArgumentList '-f', "`"$Conf`""
}

$yo = New-Object Security.Principal.WindowsPrincipal([Security.Principal.WindowsIdentity]::GetCurrent())
if (-not $yo.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
  Write-Host "Falta el permiso de administrador.`nCierra esta ventana, haz clic derecho en el archivo y elige 'Ejecutar como administrador'." -ForegroundColor Red; exit 1
}
try {
  Write-Host "`n=== Arranque con Windows - Pulpería Chebs ===`n" -ForegroundColor Cyan
  foreach ($f in "$bin\mysqld.exe", $httpd, $Ini, $Conf, $Config) { if (-not (Test-Path $f)) { throw "No encuentro $f" } }
  $sec = [regex]::Match([IO.File]::ReadAllText($Ini, $latin), '(?ms)^\[mysqld\][ \t]*\r?$(.*?)(?=^\[|\z)').Groups[1].Value
  $datos = ([regex]::Match($sec, '(?m)^\s*datadir\s*=\s*"?([^"\r\n]+)').Groups[1].Value.Trim()) -replace '/', '\'
  $puertoBd = [int]('0' + [regex]::Match($sec, '(?m)^\s*port\s*=\s*(\d+)').Groups[1].Value); if (-not $puertoBd) { $puertoBd = 3306 }
  $puertoWeb = [int]('0' + [regex]::Match([IO.File]::ReadAllText($Conf, $latin), '(?m)^\s*Listen\s+(?:127\.0\.0\.1:)?(\d+)').Groups[1].Value)
  if (-not $puertoWeb) { throw 'No encuentro el puerto de Apache en httpd.conf' }
  if ($sec -notmatch '(?m)^\s*console\s*\r?$') { throw 'Primero haz el paso 1 (PROTEGER_MYSQL.bat).' }
  $hay = @(Get-Service $ServMysql, $ServApache -ErrorAction SilentlyContinue)
  if (-not $Quitar -and $hay.Count -eq 2) { Write-Host 'Ya está hecho: MySQL y Apache arrancan con Windows.' -ForegroundColor Green; exit 0 }
  if (-not $Quitar -and $hay.Count) { throw "Ya existe el servicio $($hay[0].Name), creado por otro programa. No se cambió nada." }
  if ($Quitar -and -not $hay.Count) { Write-Host 'No hay nada que quitar.' -ForegroundColor Green; exit 0 }
  if ($Quitar -and @($hay | Where-Object { (Get-CimInstance Win32_Service -Filter "Name='$($_.Name)'").PathName -notlike "*$Xampp\*" }).Count) { throw 'Esos servicios no son de este XAMPP. No se cambió nada.' }
  if (-not $SinPreguntar) {
    Write-Host "La tienda debe estar CERRADA: nadie vendiendo durante unos 2 minutos.`n" -ForegroundColor Yellow
    if ((Read-Host 'Escribe SI para continuar') -notmatch '^\s*s[ií]\s*$') { Write-Host 'Cancelado. No se cambió nada.'; exit 0 }
  }
  New-Item -ItemType Directory -Force $carpeta | Out-Null
  $php = [IO.File]::ReadAllText($Config)
  $v = @{}; foreach ($k in 'DB_USER', 'DB_PASS', 'DB_NAME') { $v[$k] = [regex]::Match($php, "define\(\s*['`"]$k['`"]\s*,\s*['`"](.*?)['`"]\s*\)").Groups[1].Value }
  $cred = "$carpeta\_acceso.cnf"; $clave = $v.DB_PASS -replace '\\', '\\' -replace '"', '\"'
  [IO.File]::WriteAllText($cred, "[client]`nhost=127.0.0.1`nport=$puertoBd`nuser=$($v.DB_USER)`npassword=`"$clave`"`n[mysql]`ndatabase=$($v.DB_NAME)`n", $utf8)

  if ($Quitar) {
    Decir 'Quitando el arranque con Windows...'
    QuitarTodo; PrenderComoAntes
    if (-not (EsperarMysql)) { throw 'MySQL no volvió a prender.' }
    Decir 'LISTO. Quedó como antes: MySQL y Apache se prenden desde XAMPP.' 'Green'; $salida = 0
  } else {
    Decir '1. Revisando y guardando un respaldo...'
    $r = Consultar 'select 1'; if ($cod -ne 0) { throw "MySQL está apagado o no acepta la conexión. Préndelo en XAMPP. $($r -join ' ')" }
    $mal = Problemas; if ($mal.Count) { Decir ($mal -join "`r`n") 'Red'; throw 'Hay tablas dañadas. No se cambió nada. NO reinicies MySQL.' }
    $antes = Contar; if ($cod -ne 0) { throw "No pude leer la base: $antes" }
    $r = Correr "$bin\mysqldump.exe" "--defaults-extra-file=`"$cred`" --single-transaction --routines --triggers --default-character-set=utf8mb4 --result-file=`"$carpeta\$($v.DB_NAME).sql`" $($v.DB_NAME)"
    if ($cod -ne 0 -or -not (Select-String "$carpeta\$($v.DB_NAME).sql" -Pattern '^-- Dump completed' -Quiet)) { throw "El respaldo no se completó: $r" }
    Copy-Item $Ini, $Conf $carpeta; if (Test-Path $ConfSsl) { Copy-Item $ConfSsl $carpeta }
    Decir "   Todo sano: $antes"

    Decir '2. Apagando MySQL y Apache de forma ordenada...'
    $tocado = $true
    ApagarApache; ApagarMysql

    Decir '3. Dejando el sistema solo para esta máquina...'
    foreach ($f in $Conf, $ConfSsl) {
      if (Test-Path $f) {
        $t = [IO.File]::ReadAllText($f, $latin); $sal = if ($t.Contains("`r`n")) { "`r`n" } else { "`n" }
        [IO.File]::WriteAllText($f, [regex]::Replace($t, '(?m)^Listen[ \t]+(\d+)[ \t]*(?=\r?$)', "$marca${sal}Listen 127.0.0.1:`$1${sal}Listen [::1]:`$1"), $latin)
      }
    }
    $r = Correr $httpd "-t -f `"$Conf`""; if ($cod -ne 0) { throw "Apache no acepta la configuración: $r" }
    New-NetFirewallRule -DisplayName $reglas[0] -Direction Inbound -Action Block -Program "$bin\mysqld.exe" -Profile Any | Out-Null
    New-NetFirewallRule -DisplayName $reglas[1] -Direction Inbound -Action Block -Program $httpd -Profile Any | Out-Null

    Decir '4. Registrando los servicios de Windows...'
    New-Service -Name $ServMysql -DisplayName "Pulperia Chebs - MySQL ($ServMysql)" -StartupType Automatic -BinaryPathName "`"$bin\mysqld.exe`" --defaults-file=`"$Ini`" $ServMysql" | Out-Null
    $r = Correr $httpd "-k install -n `"$ServApache`" -f `"$Conf`""
    if (-not (Get-Service $ServApache -ErrorAction SilentlyContinue)) { throw "No se pudo registrar Apache: $r" }
    foreach ($d in $datos, "$Xampp\tmp", "$Xampp\apache\logs", "$Xampp\php\logs", "$proyecto\uploads", "$proyecto\logs") {
      if (Test-Path $d) { $r = Correr "$env:SystemRoot\System32\icacls.exe" "`"$d`" /grant *S-1-5-19:(OI)(CI)M /Q"; if ($cod -ne 0) { throw "No pude dar permiso en ${d}: $r" } }
    }
    foreach ($s in $ServMysql, $ServApache) {
      $c = Invoke-CimMethod -InputObject (Get-CimInstance Win32_Service -Filter "Name='$s'") -MethodName Change -Arguments @{ StartName = $cuenta; StartPassword = ''; StartMode = 'Automatic' }
      if ($c.ReturnValue -ne 0) { throw "No pude configurar el servicio $s (código $($c.ReturnValue))" }
      # Si se cae, Windows lo vuelve a prender
      $r = Correr "$env:SystemRoot\System32\sc.exe" "failure `"$s`" reset= 86400 actions= restart/5000/restart/10000/restart/30000"
    }

    Decir '5. Prendiendo y revisando (dos veces)...'
    foreach ($vuelta in 1, 2) {
      Start-Service $ServMysql; Start-Service $ServApache
      if (-not (EsperarMysql)) { throw 'MySQL no prendió como servicio.' }
      $mal = Problemas; if ($mal.Count) { Decir ($mal -join "`r`n") 'Red'; throw 'Alguna tabla no quedó sana.' }
      $despues = Contar; if ($antes -ne $despues) { throw "Los datos no coinciden. Antes: $antes. Ahora: $despues" }
      if (-not (PaginaOk)) { throw 'La página del sistema no abrió.' }
      if ($vuelta -eq 1) { ApagarApache; ApagarMysql }
    }
    Decir "   Todo sano: $despues"
    Decir "`r`nLISTO. MySQL y Apache arrancan solos con Windows. Ya no hace falta abrir XAMPP." 'Green'
    Decir 'Ahora reinicia la computadora y prueba entrar al sistema.' 'Green'
    Decir "Respaldo guardado en: $carpeta" 'Green'; $salida = 0
  }
} catch {
  Decir "`r`nNO SE COMPLETÓ: $($_.Exception.Message)" 'Red'
  if ($tocado) {
    try { QuitarTodo; PrenderComoAntes; if (EsperarMysql) { Decir 'Se dejó todo como estaba antes, y prendido.' 'Yellow' } else { Decir 'Se quitaron los cambios, pero MySQL quedó APAGADO.' 'Red' } }
    catch { Decir "No se pudo volver atrás del todo: $($_.Exception.Message)" 'Red' }
  }
  if (Test-Path $carpeta) { Decir "Envía este archivo: $carpeta\informe.txt" 'Yellow' }
} finally {
  if ($cred -and (Test-Path $cred)) { Remove-Item $cred -Force }
}
exit $salida
