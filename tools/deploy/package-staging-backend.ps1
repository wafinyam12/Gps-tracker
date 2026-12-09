param(
    [string]$SourceBackend = 'D:/sales daily staging/gps-tracker'
)

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

$repoRoot = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '../..')).Path
$backendRoot = (Resolve-Path -LiteralPath $SourceBackend).Path
if (!(Test-Path -LiteralPath (Join-Path $backendRoot 'artisan'))) { throw 'Source backend staging harus memiliki file artisan.' }
$outputDirectory = Join-Path $repoRoot 'tmp'
New-Item -ItemType Directory -Path $outputDirectory -Force | Out-Null
$archivePath = Join-Path $outputDirectory ('sales-daily-backend-staging-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.zip')
$entries = [System.Collections.Generic.SortedDictionary[string,string]]::new([StringComparer]::Ordinal)

Push-Location $repoRoot
try {
    $sourceDirectories = @('app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'scripts') |
        ForEach-Object { Join-Path $backendRoot $_ }
    $sourceFiles = @(& rg --files --hidden --no-ignore -g '!**/bootstrap/cache/**' -g '!**/public/storage/**' -g '!**/*.sqlite*' @sourceDirectories)
    if ($LASTEXITCODE -ne 0 -or $sourceFiles.Count -eq 0) { throw 'Tidak dapat membaca source backend.' }

    foreach ($path in $sourceFiles) {
        $absolutePath = (Resolve-Path -LiteralPath $path).Path
        $entry = $absolutePath.Substring($backendRoot.Length + 1).Replace('\', '/')
        if ($entry -match '(^|/)(\.env[^/]*|auth\.json|credentials\.json|[^/]+\.(key|pem|jks|keystore|p12|sqlite|bak))($|/)') {
            throw "Berkas privat tidak boleh masuk paket: $entry"
        }
        if (((Get-Item -LiteralPath $absolutePath).Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) {
            throw "Symlink tidak boleh masuk paket: $entry"
        }
        $entries.Add($entry, $absolutePath)
    }
    foreach ($name in @('artisan', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json', 'postcss.config.js', 'tailwind.config.js', 'vite.config.js', '.env.example')) {
        $entries.Add($name, (Join-Path $backendRoot $name))
    }
    $stageLoadTester = Join-Path $backendRoot 'tools/loadtest/location-ping.php'
    if (!(Test-Path -LiteralPath $stageLoadTester)) { throw 'Alat load test tidak tersedia pada source staging.' }
    $entries.Add('tools/loadtest/location-ping.php', $stageLoadTester)
    $entries.Add('STAGING-DEPLOY.md', (Join-Path $PSScriptRoot 'STAGING-DEPLOY.md'))
    $entries.Add('docs/release/staging-isolated-1.1.7.md', (Join-Path $repoRoot 'docs/release/staging-isolated-1.1.7.md'))
    $entries.Add('docs/operations/location-load-test.md', (Join-Path $repoRoot 'docs/operations/location-load-test.md'))
    foreach ($reportName in @('staging-to-production.md', 'staging-backend-diff.md', 'staging-mobile-diff.md')) {
        $entries.Add("docs/release/$reportName", (Join-Path $repoRoot "docs/release/$reportName"))
    }

    $manifest = @($entries.GetEnumerator() | ForEach-Object {
        [ordered]@{ path = $_.Key; sha256 = (Get-FileHash -LiteralPath $_.Value -Algorithm SHA256).Hash.ToLowerInvariant() }
    })
    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $archive = [IO.Compression.ZipFile]::Open($archivePath, [IO.Compression.ZipArchiveMode]::Create)
    try {
        foreach ($entry in $entries.GetEnumerator()) {
            [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, $entry.Value, $entry.Key, [IO.Compression.CompressionLevel]::Optimal) | Out-Null
        }
        $manifestEntry = $archive.CreateEntry('deployment-manifest.json')
        $writer = [IO.StreamWriter]::new($manifestEntry.Open(), [Text.UTF8Encoding]::new($false))
        try { $writer.Write(($manifest | ConvertTo-Json -Depth 4)) } finally { $writer.Dispose() }
    } finally { $archive.Dispose() }

    $verificationArchive = [IO.Compression.ZipFile]::OpenRead($archivePath)
    try {
        $paths = @($verificationArchive.Entries | ForEach-Object { $_.FullName })
        foreach ($required in @('artisan', 'public/.htaccess', 'bootstrap/app.php', 'app/Services/LocationPingRecorder.php', 'database/migrations/2026_12_08_000000_add_delivery_identity_to_location_pings.php', 'tools/loadtest/location-ping.php')) {
            if ($paths -notcontains $required) { throw "Berkas wajib tidak ada dalam ZIP: $required" }
        }
        $forbidden = @($paths | Where-Object {
            $_ -match '^(vendor|storage|node_modules|bootstrap/cache|public/storage)/' -or
            ($_ -match '(^|/)\.env' -and $_ -ne '.env.example')
        })
        if ($forbidden.Count -gt 0) { throw ('Isi paket tidak sesuai: ' + ($forbidden -join ', ')) }
        [pscustomobject]@{
            path = $archivePath
            files = $paths.Count
            bytes = (Get-Item -LiteralPath $archivePath).Length
            sha256 = (Get-FileHash -LiteralPath $archivePath -Algorithm SHA256).Hash.ToLowerInvariant()
        } | ConvertTo-Json
    } finally { $verificationArchive.Dispose() }
} finally { Pop-Location }
