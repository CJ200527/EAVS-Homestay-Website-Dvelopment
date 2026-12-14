# build-deploy.ps1 - rebuilds deploy\eavs-homestay with runtime files only.
# Double-click build-deploy.bat, or run:
#   powershell -NoProfile -ExecutionPolicy Bypass -File tools\build-deploy.ps1
$ErrorActionPreference = 'Stop'
$src  = Split-Path -Parent $PSScriptRoot
$out  = Join-Path $src 'deploy\eavs-homestay'

if (-not $out.StartsWith((Join-Path $src 'deploy') + [IO.Path]::DirectorySeparatorChar)) {
    throw "Refusing to write outside the deploy folder: $out"
}
if (Test-Path -LiteralPath $out) { Remove-Item -LiteralPath $out -Recurse -Force }
New-Item -ItemType Directory -Path $out -Force | Out-Null

$files = @(
    '.htaccess',
    'index.php', 'rooms.php', 'room-details.php', 'booking.php',
    'booking-success.php', 'check-availability.php', 'terms.php',
    'checkin-cron.php', 'find-booking.php', 'contact.php', 'sitemap.php', 'robots.txt'
)
foreach ($f in $files) { Copy-Item -LiteralPath (Join-Path $src $f) -Destination $out }

foreach ($dir in @('admin', 'config', 'includes', 'assets')) {
    Copy-Item -LiteralPath (Join-Path $src $dir) -Destination $out -Recurse
}

# Uploads ship empty: the folder + its guards, never local guest files.
New-Item -ItemType Directory -Path (Join-Path $out 'uploads\proofs') -Force | Out-Null
Copy-Item -LiteralPath (Join-Path $src 'uploads\.htaccess') -Destination (Join-Path $out 'uploads\.htaccess')
New-Item -ItemType Directory -Path (Join-Path $out 'assets\images\rooms'), (Join-Path $out 'assets\images\profiles') -Force | Out-Null

# Runtime never loads FullCalendar (its <script> tag was removed), so it is not shipped.
$dead = @('assets\vendor\fullcalendar.min.js')
foreach ($d in $dead) {
    $p = Join-Path $out $d
    if (Test-Path -LiteralPath $p) { Remove-Item -LiteralPath $p -Force }
}

$all  = Get-ChildItem $out -Recurse -File
$size = [math]::Round(($all | Measure-Object Length -Sum).Sum / 1MB, 1)
Write-Host ''
Write-Host "Deploy package ready: $out" -ForegroundColor Green
Write-Host "  $($all.Count) files, $size MB"
Write-Host '  Upload the CONTENTS of this folder to the host web root (public_html).'
Write-Host '  Never upload install.php, script/, tools/, docs/ or database.sql.'