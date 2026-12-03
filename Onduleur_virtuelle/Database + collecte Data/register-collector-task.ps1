$ErrorActionPreference = 'Stop'

$taskName = 'OndulateurCollector'
$collectorCommand = Join-Path $PSScriptRoot 'run-collector.cmd'
$configFile = Join-Path $PSScriptRoot 'collector.env'

if (-not (Test-Path -LiteralPath $collectorCommand) -or -not (Test-Path -LiteralPath $configFile)) {
    throw 'La commande ou collector.env manque. Lancez setup-database.ps1 avant la planification.'
}

if (Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue) {
    throw 'La tache OndulateurCollector existe deja; elle n a pas ete modifiee.'
}

$action = New-ScheduledTaskAction `
    -Execute $env:ComSpec `
    -Argument ('/c ""{0}""' -f $collectorCommand) `
    -WorkingDirectory $PSScriptRoot
$trigger = New-ScheduledTaskTrigger -Daily -At (Get-Date).AddMinutes(1)
$trigger.Repetition = New-CimInstance `
    -Namespace 'Root/Microsoft/Windows/TaskScheduler' `
    -ClassName MSFT_TaskRepetitionPattern `
    -ClientOnly `
    -Property @{
        Interval = 'PT15M'
        Duration = 'P1D'
        StopAtDurationEnd = $false
    }
$principal = New-ScheduledTaskPrincipal `
    -UserId ([System.Security.Principal.WindowsIdentity]::GetCurrent().Name) `
    -LogonType Interactive `
    -RunLevel Limited
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew

Register-ScheduledTask `
    -TaskName $taskName `
    -Action $action `
    -Trigger $trigger `
    -Principal $principal `
    -Settings $settings `
    -Description 'Collecte les donnees HTTP de l onduleur toutes les 15 minutes.' |
    Out-Null

Write-Output 'Collecte planifiee toutes les 15 minutes (lorsque la session Windows est ouverte).'
