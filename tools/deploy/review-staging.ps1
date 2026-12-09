param(
    [string]$StagingBackend = 'D:/sales daily staging/gps-tracker',
    [string]$StagingMobile = 'D:/sales daily staging/gps-tracker-mobile'
)

$ErrorActionPreference = 'Stop'
$repoRoot = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '../..')).Path
$productionBackend = Join-Path $repoRoot 'gps-tracker'
$productionMobile = Join-Path $repoRoot 'gps-tracker-mobile'
$python = (Get-Command python -ErrorAction Stop).Source
Push-Location $repoRoot
try {
    & $python "$PSScriptRoot/compare-sources.py" --production $productionBackend --staging $StagingBackend --output 'docs/release/staging-backend-diff.md' --json-output 'tmp/staging-backend-diff.json'
    if ($LASTEXITCODE -ne 0) { throw 'Perbandingan backend gagal.' }
    & $python "$PSScriptRoot/compare-sources.py" --component mobile --production $productionMobile --staging $StagingMobile --output 'docs/release/staging-mobile-diff.md' --json-output 'tmp/staging-mobile-diff.json'
    if ($LASTEXITCODE -ne 0) { throw 'Perbandingan mobile gagal.' }
    & $python "$PSScriptRoot/snapshot-sources.py" --production-backend $productionBackend --staging-backend $StagingBackend --production-mobile $productionMobile --staging-mobile $StagingMobile --record 'tmp/source-comparison-refs.json'
    if ($LASTEXITCODE -ne 0) { throw 'Pencatatan snapshot Git gagal.' }
    $stagingParent = Split-Path -Parent (Resolve-Path -LiteralPath $StagingMobile).Path
    Copy-Item -LiteralPath (Join-Path $repoRoot 'docs/release/staging-to-production.md') -Destination (Join-Path $stagingParent 'STAGING-TO-PRODUCTION.md')
    foreach ($reportName in @('staging-backend-diff.md', 'staging-mobile-diff.md')) {
        Copy-Item -LiteralPath (Join-Path $repoRoot "docs/release/$reportName") -Destination (Join-Path $stagingParent $reportName)
    }
    git diff --stat refs/compare/production-source refs/compare/staging-source
    if ($LASTEXITCODE -ne 0) { throw 'Pembacaan diff Git gagal.' }
    'Laporan dan salinan catatan diperbarui. Persetujuan tidak diubah otomatis; tidak ada push atau deployment.'
} finally { Pop-Location }
