function New-ReleaseArchive {
    param(
        [Parameter(Mandatory = $true)][string]$Source,
        [Parameter(Mandatory = $true)][string]$Path
    )

    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $root = (Get-Item -LiteralPath $Source).FullName.TrimEnd([char[]]@('\', '/'))
    $archive = [System.IO.Compression.ZipFile]::Open($Path, [System.IO.Compression.ZipArchiveMode]::Create)
    try {
        foreach ($item in Get-ChildItem -LiteralPath $root -Force -Recurse) {
            # Windows PowerShell 5.1 CreateFromDirectory writes backslashes;
            # ZIP paths must use forward slashes for hosting on Unix.
            $name = $item.FullName.Substring($root.Length + 1).Replace('\', '/')
            if ($item.PSIsContainer) {
                [void]$archive.CreateEntry("$name/")
            } else {
                [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, $item.FullName, $name)
            }
        }
    } finally {
        $archive.Dispose()
    }
}
