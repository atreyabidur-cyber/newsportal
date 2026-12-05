$ErrorActionPreference = 'Stop'
$project = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$php = 'C:\xampp\php\php.exe'
$dump = $env:NISKARSHA_WP_DUMP
if ([string]::IsNullOrWhiteSpace($dump)) { throw 'Set NISKARSHA_WP_DUMP to the path of your WordPress SQL backup before running this script.' }
$sourceDb = 'niskarsha_wp_source'
$targetDb = 'niskarsha_redesign'

foreach ($path in @($mysql,$php,$dump)) {
    if (-not (Test-Path -LiteralPath $path)) { throw "Required file not found: $path" }
}

& $mysql -u root -N -e 'SELECT 1' 2>$null | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Start MySQL in the XAMPP Control Panel, then run this script again.' }

$sourceExists = (@(& $mysql -u root -N -e "SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME='$sourceDb'") -join '').Trim()
if (-not $sourceExists) {
    & $mysql -u root -e "CREATE DATABASE $sourceDb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    if ($LASTEXITCODE -ne 0) { throw 'Could not create the separate local source database.' }
}
$hasWpPosts = (@(& $mysql -u root -N -e "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA='$sourceDb' AND TABLE_NAME='wp_posts'") -join '').Trim()
if ($hasWpPosts -ne '1') {
    $tableCount = [int]((@(& $mysql -u root -N -e "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA='$sourceDb'") -join '').Trim())
    if ($tableCount -gt 0) {
        # This reserved local source DB contains an interrupted dump, so rebuild that local copy.
        & $mysql -u root -e "DROP DATABASE $sourceDb; CREATE DATABASE $sourceDb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        if ($LASTEXITCODE -ne 0) { throw 'Could not reset the incomplete local source database.' }
    }
    & $mysql -u root -e 'SET GLOBAL max_allowed_packet=1073741824'
    if ($LASTEXITCODE -ne 0) { throw 'Could not raise the local MariaDB packet limit for the backup import.' }
    $psi = [System.Diagnostics.ProcessStartInfo]::new()
    $psi.FileName = $mysql
    $psi.Arguments = "-u root --default-character-set=utf8mb4 --max_allowed_packet=1G $sourceDb"
    $psi.UseShellExecute = $false; $psi.RedirectStandardInput = $true
    $proc = [System.Diagnostics.Process]::Start($psi)
    $stream = [System.IO.File]::OpenRead($dump)
    try { $stream.CopyTo($proc.StandardInput.BaseStream) } finally { $stream.Dispose(); $proc.StandardInput.Close() }
    $proc.WaitForExit()
    if ($proc.ExitCode -ne 0) { throw "SQL import failed with exit code $($proc.ExitCode). The live site was not contacted." }
}

$targetExists = (@(& $mysql -u root -N -e "SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME='$targetDb'") -join '').Trim()
if ($targetExists) { throw "Local target database '$targetDb' already exists. It was left untouched; rename it or remove it yourself before retrying." }
& $mysql -u root -e "CREATE DATABASE $targetDb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
if ($LASTEXITCODE -ne 0) { throw 'Could not create the separate local target database.' }
$schema = Join-Path $project 'schema.sql'
$psi = [System.Diagnostics.ProcessStartInfo]::new()
$psi.FileName = $mysql; $psi.Arguments = "-u root $targetDb"
$psi.UseShellExecute = $false; $psi.RedirectStandardInput = $true; $psi.RedirectStandardError = $true
$proc = [System.Diagnostics.Process]::Start($psi)
$stream = [System.IO.File]::OpenRead($schema)
try { $stream.CopyTo($proc.StandardInput.BaseStream) } finally { $stream.Dispose(); $proc.StandardInput.Close() }
$stderr = $proc.StandardError.ReadToEnd(); $proc.WaitForExit()
if ($proc.ExitCode -ne 0) { throw "Could not create the new local app schema. $stderr" }

$env:NISKARSHA_CONFIG = Join-Path $project 'config.migrated.php'
Push-Location $project
try { & $php 'bin/import-wordpress.php'; if ($LASTEXITCODE -ne 0) { throw 'WordPress content import failed.' } }
finally { Pop-Location; Remove-Item Env:NISKARSHA_CONFIG -ErrorAction SilentlyContinue }

Write-Host 'Local import complete. Start the rebuilt site with:'
Write-Host "`$env:NISKARSHA_CONFIG='$project\config.migrated.php'"
Write-Host "& '$php' -S 127.0.0.1:8000 -t '$project\public' '$project\public\router.php'"
Write-Host "Then create your local admin in another PowerShell window from the project folder: `$env:NISKARSHA_CONFIG='$project\config.migrated.php'; & '$php' 'bin\create-admin.php'"
