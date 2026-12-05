$project = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$env:NISKARSHA_CONFIG = Join-Path $project 'config.migrated.php'
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t (Join-Path $project 'public') (Join-Path $project 'public\router.php')
