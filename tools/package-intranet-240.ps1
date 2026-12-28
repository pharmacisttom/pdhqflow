param([string]$OutputRoot = (Join-Path $PSScriptRoot '../releases'))
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$source = Join-Path $root 'intranet'
$tag = Get-Date -Format 'yyyyMMdd-HHmmss'
New-Item -ItemType Directory -Force $OutputRoot | Out-Null
$out = (Resolve-Path $OutputRoot).Path
$stage = Join-Path $out ("pdhqflow-intranet-240-" + $tag)
if (Test-Path $stage) { throw 'Release directory already exists' }
$app = Join-Path $stage 'intranet'
New-Item -ItemType Directory -Force $app | Out-Null
# Explicit allowlist. Never copy .env, SQLite, sessions, logs or local config caches.
foreach ($name in @('app','config','routes','resources','contracts','composer.json','composer.lock','artisan')) {
    Copy-Item -LiteralPath (Join-Path $source $name) -Destination $app -Recurse
}
New-Item -ItemType Directory -Force (Join-Path $app 'database') | Out-Null
foreach ($name in @('migrations','factories','seeders')) {
    Copy-Item -LiteralPath (Join-Path $source "database/$name") -Destination (Join-Path $app 'database') -Recurse
}
New-Item -ItemType Directory -Force (Join-Path $app 'bootstrap/cache') | Out-Null
Copy-Item (Join-Path $source 'bootstrap/app.php'),(Join-Path $source 'bootstrap/providers.php') (Join-Path $app 'bootstrap')
New-Item -ItemType Directory -Force (Join-Path $app 'public') | Out-Null
foreach ($name in @('index.php','favicon.ico','robots.txt','ui','manual')) {
    $path = Join-Path $source "public/$name"
    if (Test-Path $path) { Copy-Item -LiteralPath $path -Destination (Join-Path $app 'public') -Recurse }
}
if (!(Test-Path (Join-Path $app 'public/ui/app.js'))) { throw 'Build frontend before packaging' }
Copy-Item (Join-Path $source 'deploy/public-240.htaccess') (Join-Path $app 'public/.htaccess')
Copy-Item (Join-Path $source 'deploy/target.env.example') (Join-Path $app '.env.example')
New-Item -ItemType Directory -Force (Join-Path $app 'deploy') | Out-Null
Copy-Item (Join-Path $source 'deploy/apache-240.conf.example') (Join-Path $app 'deploy')
Copy-Item (Join-Path $source 'deploy/target.env.example') (Join-Path $app 'deploy')
Copy-Item (Join-Path $source 'docs/DEPLOY_240_TH.md') (Join-Path $stage 'DEPLOY_240_TH.md')
foreach ($name in @('storage/app/private','storage/app/public','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs')) {
    New-Item -ItemType Directory -Force (Join-Path $app $name) | Out-Null
}
Push-Location $app
try {
    composer install --no-dev --no-scripts --no-plugins --no-interaction --prefer-dist --optimize-autoloader
    if ($LASTEXITCODE -ne 0) { throw 'Composer install failed' }
} finally { Pop-Location }
$manifest = Join-Path $stage 'SHA256SUMS.txt'
Get-ChildItem $stage -File -Recurse | Sort-Object FullName | ForEach-Object {
    (Get-FileHash $_.FullName -Algorithm SHA256).Hash.ToLower() + '  ' + $_.FullName.Substring($stage.Length+1).Replace('\','/')
} | Set-Content -Encoding utf8NoBOM $manifest
$zip = $stage + '.zip'
Compress-Archive -Path (Join-Path $stage '*') -DestinationPath $zip
$hash = (Get-FileHash $zip -Algorithm SHA256).Hash.ToLower()
Set-Content -Path ($zip + '.sha256') -Value ($hash + '  ' + (Split-Path $zip -Leaf)) -Encoding ascii
Write-Output "SHA256 $hash"
Write-Output "Package: $zip"
