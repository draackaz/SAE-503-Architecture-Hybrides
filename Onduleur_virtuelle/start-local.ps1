$ErrorActionPreference = 'Stop'

$projectRoot = $PSScriptRoot
$nginxRoot = 'C:\Users\thoma\AppData\Local\Microsoft\WinGet\Packages\nginxinc.nginx_Microsoft.Winget.Source_8wekyb3d8bbwe\nginx-1.31.10'
$nginxExe = Join-Path $nginxRoot 'nginx.exe'
$nginxConfig = Join-Path $projectRoot 'nginx-local.conf'
$phpCgiExe = 'C:\xampp\php\php-cgi.exe'
$phpPidFile = Join-Path $env:TEMP 'ondulateur-virtuel-php-cgi.pid'
$collectorPhpPidFile = Join-Path $env:TEMP 'ondulateur-virtuel-collector-php-cgi.pid'
$secret = Read-Host 'OpenWeather API key (input hidden)' -AsSecureString

if ($secret.Length -eq 0) {
    throw 'La cle OpenWeather est obligatoire pour le mode automatique.'
}
if ((Get-NetTCPConnection -State Listen -ErrorAction SilentlyContinue | Where-Object { $_.LocalPort -in 8080, 8081, 9000, 9001 }).Count -gt 0) {
    throw 'Le port 8080, 8081, 9000 ou 9001 est deja utilise. Arretez le service en conflit avant de demarrer.'
}

$previousApiKey = [Environment]::GetEnvironmentVariable('OPENWEATHER_API_KEY', 'Process')
$secretPointer = [IntPtr]::Zero
$phpProcess = $null
$collectorPhpProcess = $null
$nginxStarted = $false

try {
    [Environment]::SetEnvironmentVariable('OPENWEATHER_API_KEY', $null, 'Process')
    & $nginxExe -t -p "$nginxRoot/" -c $nginxConfig
    if ($LASTEXITCODE -ne 0) {
        throw 'La configuration Nginx est invalide.'
    }

    $apiKey = ''
    try {
        $secretPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secret)
        $apiKey = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($secretPointer)
        $env:OPENWEATHER_API_KEY = $apiKey
        $env:OPENWEATHER_LAT = '47.5101'
        $env:OPENWEATHER_LON = '6.7984'

        $phpProcess = Start-Process -FilePath $phpCgiExe -ArgumentList '-b 127.0.0.1:9000' -PassThru -WindowStyle Hidden
    } finally {
        $env:OPENWEATHER_API_KEY = $null
        $apiKey = $null
        if ($secretPointer -ne [IntPtr]::Zero) {
            [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($secretPointer)
        }
    }

    $phpReady = $false
    for ($attempt = 0; $attempt -lt 20; $attempt++) {
        Start-Sleep -Milliseconds 250
        if (Get-NetTCPConnection -State Listen -LocalPort 9000 -ErrorAction SilentlyContinue) {
            $phpReady = $true
            break
        }
        if ($phpProcess.HasExited) {
            throw 'PHP-CGI s''est arrete avant d''ouvrir le port 9000.'
        }
    }
    if (-not $phpReady) {
        throw 'PHP-CGI ne repond pas sur le port 9000.'
    }

    $collectorPhpProcess = Start-Process -FilePath $phpCgiExe -ArgumentList '-b 127.0.0.1:9001' -PassThru -WindowStyle Hidden
    $collectorPhpReady = $false
    for ($attempt = 0; $attempt -lt 20; $attempt++) {
        Start-Sleep -Milliseconds 250
        if (Get-NetTCPConnection -State Listen -LocalPort 9001 -ErrorAction SilentlyContinue) {
            $collectorPhpReady = $true
            break
        }
        if ($collectorPhpProcess.HasExited) {
            throw 'PHP-CGI du collecteur s''est arrete avant d''ouvrir le port 9001.'
        }
    }
    if (-not $collectorPhpReady) {
        throw 'PHP-CGI du collecteur ne repond pas sur le port 9001.'
    }

    Set-Content -LiteralPath $phpPidFile -Value $phpProcess.Id -Encoding Ascii
    Set-Content -LiteralPath $collectorPhpPidFile -Value $collectorPhpProcess.Id -Encoding Ascii
    $nginxArguments = '-p "' + $nginxRoot + '/" -c "' + $nginxConfig + '"'
    Start-Process -FilePath $nginxExe -ArgumentList $nginxArguments
    $nginxStarted = $true

    $sourceReady = $false
    $collectorReady = $false
    for ($attempt = 0; $attempt -lt 20; $attempt++) {
        Start-Sleep -Milliseconds 250
        if (Get-NetTCPConnection -State Listen -LocalPort 8080 -ErrorAction SilentlyContinue) {
            $sourceReady = $true
        }
        if (Get-NetTCPConnection -State Listen -LocalPort 8081 -ErrorAction SilentlyContinue) {
            $collectorReady = $true
        }
        if ($sourceReady -and $collectorReady) {
            break
        }
    }
    if (-not $sourceReady -or -not $collectorReady) {
        throw 'Nginx ne repond pas sur les ports 8080 et 8081. Consultez le journal Nginx dans son dossier logs.'
    }

    Write-Output 'Site onduleur : http://127.0.0.1:8080/'
    Write-Output 'Site collecteur : http://127.0.0.1:8081/'
    Write-Output 'Arret : executer .\stop-local.ps1'
} catch {
    if ($nginxStarted) {
        & $nginxExe -p "$nginxRoot/" -c $nginxConfig -s stop
        Start-Sleep -Seconds 1
        $nginxProcesses = Get-CimInstance Win32_Process | Where-Object {
            $_.Name -eq 'nginx.exe' -and $_.CommandLine.IndexOf($nginxConfig, [StringComparison]::OrdinalIgnoreCase) -ge 0
        }
        foreach ($nginxProcess in $nginxProcesses) {
            Stop-Process -Id $nginxProcess.ProcessId
        }
    }
    if ($phpProcess -and -not $phpProcess.HasExited) {
        Stop-Process -Id $phpProcess.Id
    }
    if ($collectorPhpProcess -and -not $collectorPhpProcess.HasExited) {
        Stop-Process -Id $collectorPhpProcess.Id
    }
    if (Test-Path -LiteralPath $phpPidFile) {
        Remove-Item -LiteralPath $phpPidFile
    }
    if (Test-Path -LiteralPath $collectorPhpPidFile) {
        Remove-Item -LiteralPath $collectorPhpPidFile
    }
    throw
} finally {
    [Environment]::SetEnvironmentVariable('OPENWEATHER_API_KEY', $previousApiKey, 'Process')
}
