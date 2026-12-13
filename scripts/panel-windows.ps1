<#
  Lavender admin panel launcher for the operational laptop.

    panel-windows.ps1            start the server, report pending updates (autostart)
    panel-windows.ps1 -Update    pull, install, migrate, rebuild assets, restart
    panel-windows.ps1 -Open      start if needed, then open the browser

  Update is `git merge --ff-only` only and rolls back on any failed step, so the
  panel never ends up half-updated. A non-fast-forward or dirty tree refuses to
  update instead of guessing.
#>
param([switch]$Update, [switch]$Open)

$ErrorActionPreference = 'Stop'
$app = (Resolve-Path (Join-Path $PSScriptRoot '..\apps\lavender-admin')).Path
$log = Join-Path $app 'storage\logs\panel-windows.log'
$base = 'http://127.0.0.1:8000'
$code = 0
Set-Location $app

function Write-Log([string]$message) {
    $line = '{0} {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $message
    Write-Host $line
    Add-Content -Path $log -Value $line
}

function Test-Panel {
    try {
        return (Invoke-WebRequest "$base/admin/login" -UseBasicParsing -TimeoutSec 2).StatusCode -eq 200
    } catch {
        return $false
    }
}

function Invoke-Git([string[]]$gitArgs) {
    $out = & git -C $app @gitArgs 2>&1
    if ($LASTEXITCODE -ne 0) {
        throw "git $($gitArgs -join ' ') gagal: $out"
    }
    return ($out -join "`n").Trim()
}

function Start-Panel {
    if (Test-Panel) {
        Write-Log 'server sudah jalan'
        return
    }

    $listening = Get-NetTCPConnection -LocalPort 8000 -State Listen -ErrorAction SilentlyContinue
    if ($listening) {
        throw "port 8000 dipakai proses lain (PID $($listening.OwningProcess))"
    }

    $out = Join-Path $app 'storage\logs\serve-out.log'
    $err = Join-Path $app 'storage\logs\serve-err.log'
    Start-Process -FilePath 'php' `
        -ArgumentList 'artisan', 'serve', '--host=127.0.0.1', '--port=8000' `
        -WorkingDirectory $app -WindowStyle Hidden `
        -RedirectStandardOutput $out -RedirectStandardError $err

    for ($i = 0; $i -lt 30; $i++) {
        Start-Sleep -Milliseconds 500
        if (Test-Panel) {
            Write-Log 'server jalan'
            return
        }
    }

    throw "server tidak merespons dalam 15 detik - lihat $err"
}

function Stop-Panel {
    $listening = Get-NetTCPConnection -LocalPort 8000 -State Listen -ErrorAction SilentlyContinue
    if (-not $listening) {
        return
    }
    Stop-Process -Id $listening.OwningProcess -Force -ErrorAction SilentlyContinue
    Start-Sleep -Milliseconds 500
}

function Update-Panel {
    $before = Invoke-Git @('rev-parse', 'HEAD')
    Invoke-Git @('fetch', '--quiet', 'origin') | Out-Null
    $behind = [int](Invoke-Git @('rev-list', '--count', 'HEAD..@{u}'))
    if ($behind -eq 0) {
        Write-Log 'sudah terbaru'
        return
    }
    $dirty = Invoke-Git @('status', '--porcelain')
    if ($dirty) {
        throw "working tree kotor, update dibatalkan:`n$dirty"
    }

    try {
        Invoke-Git @('merge', '--ff-only', '@{u}') | Out-Null
        Write-Log "update: $behind commit, sekarang $(Invoke-Git @('rev-parse', '--short', 'HEAD'))"
        & composer install --no-dev --no-interaction --prefer-dist --quiet
        if ($LASTEXITCODE -ne 0) { throw 'composer install gagal' }
        & php artisan optimize:clear | Out-Null
        & php artisan migrate --force --no-interaction | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'migrate gagal' }
        & php artisan filament:assets | Out-Null
        & php artisan optimize | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'optimize gagal' }
    } catch {
        Write-Log "update GAGAL ($_) - rollback ke $before"
        Invoke-Git @('reset', '--hard', $before) | Out-Null
        & composer install --no-dev --no-interaction --prefer-dist --quiet
        & php artisan optimize:clear | Out-Null
        & php artisan optimize | Out-Null
        throw
    }
}

Write-Log "start (update=$Update open=$Open)"

try {
    if ($Update) {
        Update-Panel
        Stop-Panel
        Start-Panel
    } else {
        try {
            Invoke-Git @('fetch', '--quiet', 'origin') | Out-Null
            $behind = [int](Invoke-Git @('rev-list', '--count', 'HEAD..@{u}'))
            if ($behind -gt 0) {
                Write-Log "ada $behind commit baru di origin - jalankan shortcut Update Panel"
            } else {
                Write-Log 'kode terbaru'
            }
        } catch {
            Write-Log "cek update gagal, server tetap dijalankan: $_"
        }
        Start-Panel
    }

    if ($Open) {
        Start-Process "$base/admin"
    }
} catch {
    Write-Log "ERROR: $_"
    $code = 1
} finally {
    if ($Update) {
        Read-Host 'Selesai. Enter untuk menutup'
    }
}

exit $code
