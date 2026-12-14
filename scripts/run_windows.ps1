# Script khởi chạy nhanh trên Windows PowerShell (cho nhóm phát triển cục bộ)
$ErrorActionPreference = "Stop"
$RootDir = Split-Path -Parent $PSScriptRoot
Set-Location $RootDir

$env:Path = [System.Environment]::GetEnvironmentVariable("Path","Machine") + ";" + [System.Environment]::GetEnvironmentVariable("Path","User")

Write-Host "=== 1. Khởi động dịch vụ Python AI (SigLIP Multilingual) tại http://127.0.0.1:8001 ===" -ForegroundColor Cyan
$pyProc = Start-Process -FilePath "python" -ArgumentList "-m", "uvicorn", "app.main:app", "--host", "127.0.0.1", "--port", "8001" -WorkingDirectory (Join-Path $RootDir "python-service") -PassThru

for ($i = 0; $i -lt 90; $i++) {
    try {
        $h = Invoke-RestMethod -Uri "http://127.0.0.1:8001/health" -TimeoutSec 2
        if ($h.status -eq "ok") {
            Write-Host "[OK] Python AI đã sẵn sàng ($($h.model), indexed=$($h.indexed_count))" -ForegroundColor Green
            break
        }
    } catch {
        Start-Sleep -Seconds 1
    }
}

Write-Host "=== 2. Nạp dữ liệu mẫu & đồng bộ chỉ mục ===" -ForegroundColor Cyan
& php "database/seed.php"

Write-Host "=== 3. Khởi động ứng dụng PHP tại http://127.0.0.1:8080 ===" -ForegroundColor Cyan
Write-Host "  Web chính:       http://127.0.0.1:8080"
Write-Host "  Quản trị:        http://127.0.0.1:8080/login (admin / admin123)"
Write-Host "  Trang nhúng:     http://127.0.0.1:8080/embed"
Write-Host "  Ví dụ độc lập:   examples/embed-demo.html"
Write-Host "Nhấn Ctrl+C để dừng ứng dụng PHP (và tự dừng Python)." -ForegroundColor Yellow

try {
    & php -S 127.0.0.1:8080 -t php-app/public php-app/public/index.php
} finally {
    if ($pyProc -and -not $pyProc.HasExited) {
        Stop-Process -Id $pyProc.Id -Force -ErrorAction SilentlyContinue
    }
}
