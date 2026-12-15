[CmdletBinding()]
param([string]$Dist)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'frontend-package.ps1')
. (Join-Path $PSScriptRoot 'release-archive.ps1')
Add-Type -AssemblyName System.IO.Compression.FileSystem

function Assert-True([bool]$Condition, [string]$Message) {
    if (-not $Condition) { throw $Message }
}

$imagePaths = @(
    'yoga/principal.jpg', 'yoga/Constelaciones4.jpg', 'yoga/CuencoAgua.png',
    'yoga/Cuencoterapia4.jpg', 'yoga/logo_yoga.png', 'muebles-led/logo_muebles_led.png',
    'muebles-led/.gitkeep', 'compartidas/logo_principal.jpg', 'compartidas/logo_luz.jpg',
    'compartidas/Logo-gota-de-Agua.jpg'
)
$requiredPaths = @($imagePaths | Where-Object { $_ -notin @('muebles-led/.gitkeep', 'compartidas/logo_luz.jpg', 'compartidas/Logo-gota-de-Agua.jpg') })
$sourceImages = Join-Path (Split-Path -Parent $PSScriptRoot) 'React.js/un_toque_de_luz/public/imagenes-sitio'
$temp = Join-Path ([System.IO.Path]::GetTempPath()) ("frontend-package-test-" + [guid]::NewGuid().ToString('N'))
try {
    New-Item -ItemType Directory -Path $temp | Out-Null
    if (-not $Dist) {
        $Dist = Join-Path $temp 'dist'
        New-Item -ItemType Directory -Path $Dist -Force | Out-Null
        Copy-Item -LiteralPath $sourceImages -Destination (Join-Path $Dist 'imagenes-sitio') -Recurse
        Set-Content -LiteralPath (Join-Path $Dist 'index.html') -Value 'frontend'
        Set-Content -LiteralPath (Join-Path $Dist '.htaccess') -Value 'fallback'
    }

    $frontend = Join-Path $temp 'frontend'
    $images = Join-Path $temp 'images'
    Copy-FrontendReleaseContent -Dist $Dist -FrontendPackage $frontend -ImagesPackage $images
    $frontendZip = Join-Path $temp 'frontend.zip'
    $imagesZip = Join-Path $temp 'images.zip'
    New-ReleaseArchive -Source $frontend -Path $frontendZip
    New-ReleaseArchive -Source $images -Path $imagesZip

    $archive = [System.IO.Compression.ZipFile]::OpenRead($frontendZip)
    try {
        $names = @($archive.Entries | ForEach-Object { $_.FullName })
        Assert-True ($names -contains 'index.html') 'Frontend ZIP lacks index.html.'
        Assert-True ($names -contains '.htaccess') 'Frontend ZIP lacks .htaccess.'
        Assert-True (@($names | Where-Object { $_.Contains('\') }).Count -eq 0) 'Frontend ZIP contains Windows path separators.'
        Assert-True (@($names | Where-Object { $_ -match '^imagenes-sitio/' }).Count -eq 0) 'Frontend ZIP contains managed images.'
    } finally { $archive.Dispose() }
    $archive = [System.IO.Compression.ZipFile]::OpenRead($imagesZip)
    try {
        $names = @($archive.Entries | ForEach-Object { $_.FullName })
        Assert-True (@($names | Where-Object { $_.Contains('\') }).Count -eq 0) 'Initial images ZIP contains Windows path separators.'
        foreach ($path in $imagePaths) {
            Assert-True (@($names | Where-Object { $_ -ceq "imagenes-sitio/$path" }).Count -eq 1) "Initial images ZIP lacks imagenes-sitio/$path with exact case."
        }
    } finally { $archive.Dispose() }

    $initial = Join-Path $temp 'initial-install'
    [System.IO.Compression.ZipFile]::ExtractToDirectory($imagesZip, $initial)
    $sha = [System.Security.Cryptography.SHA256]::Create()
    try {
        foreach ($path in $imagePaths) {
            $sourceHash = [Convert]::ToBase64String($sha.ComputeHash([System.IO.File]::ReadAllBytes((Join-Path $Dist "imagenes-sitio/$path"))))
            $installedHash = [Convert]::ToBase64String($sha.ComputeHash([System.IO.File]::ReadAllBytes((Join-Path $initial "imagenes-sitio/$path"))))
            Assert-True ($sourceHash -eq $installedHash) "Initial installation changed $path."
        }
    } finally { $sha.Dispose() }

    $live = Join-Path $temp 'live'
    New-Item -ItemType Directory -Path (Join-Path $live 'imagenes-sitio\yoga'), (Join-Path $live 'imagenes-sitio\muebles-led') -Force | Out-Null
    Set-Content -LiteralPath (Join-Path $live 'imagenes-sitio\yoga\principal.jpg') -Value 'custom yoga'
    Set-Content -LiteralPath (Join-Path $live 'imagenes-sitio\muebles-led\custom.jpg') -Value 'custom furniture'
    [System.IO.Compression.ZipFile]::ExtractToDirectory($frontendZip, $live)
    Assert-True ((Get-Content -Raw (Join-Path $live 'imagenes-sitio\yoga\principal.jpg')).Trim() -eq 'custom yoga') 'Frontend deployment changed yoga image.'
    Assert-True ((Get-Content -Raw (Join-Path $live 'imagenes-sitio\muebles-led\custom.jpg')).Trim() -eq 'custom furniture') 'Frontend deployment changed furniture image.'

    $apiFixture = Join-Path $temp 'api-fixture'
    New-Item -ItemType Directory -Path (Join-Path $apiFixture 'public\storage\img') -Force | Out-Null
    Set-Content -LiteralPath (Join-Path $apiFixture 'public\index.php') -Value 'fixture'
    $apiZip = Join-Path $temp 'api.zip'
    New-ReleaseArchive -Source $apiFixture -Path $apiZip
    $apiExtracted = Join-Path $temp 'api-extracted'
    [System.IO.Compression.ZipFile]::ExtractToDirectory($apiZip, $apiExtracted)
    Assert-True (Test-Path (Join-Path $apiExtracted 'public\storage\img') -PathType Container) 'API ZIP lost empty storage directory.'
    Assert-True (Test-Path (Join-Path $apiExtracted 'public\index.php') -PathType Leaf) 'API ZIP lost nested file.'

    $missing = Join-Path $temp 'missing'
    New-Item -ItemType Directory -Path $missing | Out-Null
    Copy-Item -LiteralPath $sourceImages -Destination (Join-Path $missing 'imagenes-sitio') -Recurse
    foreach ($path in $requiredPaths) {
        $file = Join-Path $missing "imagenes-sitio/$path"
        Remove-Item -LiteralPath $file
        $failed = $false
        try {
            Copy-FrontendReleaseContent -Dist $missing -FrontendPackage (Join-Path $temp 'bad-frontend') -ImagesPackage (Join-Path $temp 'bad-images')
        } catch { $failed = $_.Exception.Message -like "*imagenes-sitio/$path*" }
        Assert-True $failed "Missing $path did not fail packaging with the expected path."
        Copy-Item -LiteralPath (Join-Path $sourceImages $path) -Destination $file
    }
    Write-Output 'Frontend packaging checks passed.'
} finally {
    if (Test-Path $temp) { Remove-Item -LiteralPath $temp -Recurse -Force }
}
