$ErrorActionPreference = 'Stop'

$phpExecutable = 'C:\xampp\php\php.exe'
$setupScript = Join-Path $PSScriptRoot 'setup-database.php'

if (-not (Test-Path -LiteralPath $phpExecutable)) {
    throw 'PHP CLI introuvable dans C:\xampp\php\php.exe.'
}

$adminUser = Read-Host 'Utilisateur administrateur MySQL (root par defaut)'
if ([string]::IsNullOrWhiteSpace($adminUser)) {
    $adminUser = 'root'
}

$securePassword = Read-Host 'Mot de passe MySQL administrateur (laisser vide si root XAMPP sans mot de passe)' -AsSecureString
$passwordPointer = [IntPtr]::Zero
try {
    $password = ''
    if ($securePassword.Length -gt 0) {
        $passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
        $password = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)
    }

    [Environment]::SetEnvironmentVariable('DB_ADMIN_USER', $adminUser, 'Process')
    [Environment]::SetEnvironmentVariable('DB_ADMIN_PASSWORD', $password, 'Process')
    & $phpExecutable $setupScript
    if ($LASTEXITCODE -ne 0) {
        throw 'La creation de la base a echoue.'
    }
} finally {
    [Environment]::SetEnvironmentVariable('DB_ADMIN_USER', $null, 'Process')
    [Environment]::SetEnvironmentVariable('DB_ADMIN_PASSWORD', $null, 'Process')
    $password = $null
    if ($passwordPointer -ne [IntPtr]::Zero) {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
    }
}
