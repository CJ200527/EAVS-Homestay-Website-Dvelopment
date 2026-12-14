$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$docx = Join-Path $root 'docs\EAVS_QA_Report_2026-12-14.docx'
$pdf  = Join-Path $root 'docs\EAVS_QA_Report_2026-12-14.pdf'
$word = New-Object -ComObject Word.Application
$word.Visible = $false
try {
    $d = $word.Documents.Open($docx)
    $d.ExportAsFixedFormat($pdf, 17, $false, 0, 0, 1, 1, $false, $true, 0, $true, $true, $false)
    $d.Close(0)
} finally {
    try { $word.Quit() } catch { }
}
Get-Item $pdf | Select-Object Name, Length
