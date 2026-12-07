param(
    [string]$Api = 'http://localhost/Programacion_web_avamzada/buffet-los-pavorreales/backend/public/index.php?route='
)

$ErrorActionPreference = 'Stop'
if (-not $env:TEST_PASSWORD) {
    throw 'Define TEST_PASSWORD para las cuentas del entorno de prueba.'
}

function New-Session([string]$User) {
    $session = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $token = (Invoke-RestMethod -Uri "${Api}auth/csrf" -WebSession $session).data.token
    $result = Invoke-RestMethod -Method Post -Uri "${Api}auth/login" -WebSession $session `
        -Headers @{ 'X-CSRF-Token' = $token } -ContentType 'application/json' `
        -Body (@{ usuario = $User; contrasena = $env:TEST_PASSWORD } | ConvertTo-Json)
    if (-not $result.success) {
        throw "No fue posible iniciar sesión como $User."
    }
    return $session
}

$admin = New-Session 'admin'
$dashboard = Invoke-RestMethod -Uri "${Api}dashboard" -WebSession $admin
if (-not $dashboard.success -or $null -eq $dashboard.data.cards) {
    throw 'El dashboard no devolvió indicadores.'
}

$employee = New-Session 'empleado'
$forbidden = $false
try {
    Invoke-RestMethod -Uri "${Api}usuarios" -WebSession $employee | Out-Null
} catch {
    $forbidden = [int]$_.Exception.Response.StatusCode -eq 403
}
if (-not $forbidden) {
    throw 'El backend permitió al empleado administrar usuarios.'
}

$report = Invoke-RestMethod -Uri "${Api}reportes/ventas&desde=2000-01-01&hasta=2099-12-31" -WebSession $admin
if (-not $report.success -or $null -eq $report.data.filas) {
    throw 'El reporte de ventas no devolvió una respuesta válida.'
}

Write-Host 'Pruebas de humo PHP/API completadas correctamente.' -ForegroundColor Green
