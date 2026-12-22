# Guía para la máquina del cliente

| # | Paso | Script | Probado en mi máquina | Hecho en el cliente |
|---|------|--------|-----------------------|---------------------|
| 1 | Proteger MySQL (línea `console`) | `proteger_mysql.ps1` | 22/12/2026 | ⬜ pendiente |
| 2 | Respaldo y columnas nuevas | `preparar_base.ps1` | 22/12/2026, en copia con datos del cliente | ⬜ pendiente |
| 3 | `git pull --ff-only` | — | 22/12/2026, en repositorios de prueba | ⬜ pendiente |
| 4 | Arranque con Windows | `arranque_windows.ps1` | 22/12/2026, con reinicio real | ⬜ pendiente |

El orden importa: las columnas van **antes** del `git pull`.

Para deshacer el arranque con Windows (PowerShell como administrador):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File "C:\xampp\htdocs\PULPERIA-chebs\instalador\arranque_windows.ps1" -Quitar
```

Los pasos detallados están en `PASO A PASO.txt`, en la carpeta "actualizar cliente" del escritorio.
