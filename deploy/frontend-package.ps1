function Copy-FrontendReleaseContent {
    param(
        [Parameter(Mandatory = $true)][string]$Dist,
        [Parameter(Mandatory = $true)][string]$FrontendPackage,
        [Parameter(Mandatory = $true)][string]$ImagesPackage
    )

    $images = Join-Path $Dist 'imagenes-sitio'
    $requiredImages = @(
        'yoga/principal.jpg',
        'yoga/Constelaciones4.jpg',
        'yoga/CuencoAgua.png',
        'yoga/Cuencoterapia4.jpg',
        'yoga/logo_yoga.png',
        'muebles-led/logo_muebles_led.png',
        'compartidas/logo_principal.jpg'
    )
    foreach ($image in $requiredImages) {
        if (-not (Test-Path -LiteralPath (Join-Path $images $image) -PathType Leaf)) {
            throw "The production frontend build is missing imagenes-sitio/$image."
        }
    }

    New-Item -ItemType Directory -Path $FrontendPackage, $ImagesPackage -Force | Out-Null
    Get-ChildItem -LiteralPath $Dist -Force | Where-Object { $_.Name -ne 'imagenes-sitio' } |
        Copy-Item -Destination $FrontendPackage -Recurse -Force
    Copy-Item -LiteralPath $images -Destination $ImagesPackage -Recurse -Force
}
