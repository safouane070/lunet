$project = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $project
php -S 127.0.0.1:8018 -t public public/router.php 2> var/server.log
