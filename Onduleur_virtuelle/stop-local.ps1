$ErrorActionPreference = 'Stop'

$nginxRoot = 'C:\Users\thoma\AppData\Local\Microsoft\WinGet\Packages\nginxinc.nginx_Microsoft.Winget.Source_8wekyb3d8bbwe\nginx-1.31.10'
$nginxExe = Join-Path $nginxRoot 'nginx.exe'
$nginxConfig = Join-Path $PSScriptRoot 'nginx-local.conf'
$phpCgiExe = 'C:\xampp\php\php-cgi.exe'
$phpProcesses = @(
    @{
        PidFile = Join-Path $env:TEMP 'ondulateur-virtuel-php-cgi.pid'
        Port = 9000
        Description = 'PHP-CGI onduleur'
    },
    @{
        PidFile = Join-Path $env:TEMP 'ondulateur-virtuel-collector-php-cgi.pid'
        Port = 9001
        Description = 'PHP-CGI collecteur'
    }
)

& $nginxExe -p "$nginxRoot/" -c $nginxConfig -s quit
Start-Sleep -Seconds 1
$nginxProcesses = Get-CimInstance Win32_Process | Where-Object {
    $_.Name -eq 'nginx.exe' -and $_.CommandLine -and $_.CommandLine.IndexOf($nginxConfig, [System.StringComparison]::OrdinalIgnoreCase) -ge 0
}
foreach ($nginxProcess in $nginxProcesses) {
    Stop-Process -Id $nginxProcess.ProcessId
}

foreach ($phpProcessInfo in $phpProcesses) {
    if (Test-Path -LiteralPath $phpProcessInfo.PidFile) {
        $phpProcessId = 0
        $pidText = (Get-Content -LiteralPath $phpProcessInfo.PidFile -Raw).Trim()
        if ([int]::TryParse($pidText, [ref]$phpProcessId)) {
            $phpProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $phpProcessId"
            if ($phpProcess -and
                $phpProcess.ExecutablePath -eq $phpCgiExe -and
                $phpProcess.CommandLine -like "*-b 127.0.0.1:$($phpProcessInfo.Port)*"
            ) {
                Stop-Process -Id $phpProcessId
                Write-Output "$($phpProcessInfo.Description) arrete."
            } else {
                Write-Warning "$($phpProcessInfo.Description) attendu introuvable; aucun autre processus n''a ete arrete."
            }
        }
        Remove-Item -LiteralPath $phpProcessInfo.PidFile
    }
}
