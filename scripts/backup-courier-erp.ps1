<#
.SYNOPSIS
Creates a timestamped database dump and storage/configuration backup for Courier & Logistics ERP.
#>
param(
    [string]$BackupRoot = "D:\courier-erp-backups",
    [string]$DbHost = "127.0.0.1",
    [string]$DbPort = "3306",
    [string]$DbName = "courier_erp",
    [string]$DbUser = "root",
    [string]$MySqlDumpBin = "C:\xampp\mysql\bin\mysqldump.exe"
)

$ErrorActionPreference = "Stop"
$stamp = Get-Date -Format "yyyyMMdd_HHmmss"
$dest = Join-Path $BackupRoot $stamp
New-Item -ItemType Directory -Force -Path $dest | Out-Null

$sqlOut = Join-Path $dest "${DbName}_${stamp}.sql"
& $MySqlDumpBin "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" "--single-transaction" "--routines" "--triggers" $DbName | Out-File -FilePath $sqlOut -Encoding utf8

$appRoot = Split-Path -Parent $PSScriptRoot
if (Test-Path (Join-Path $appRoot ".env")) {
    Copy-Item (Join-Path $appRoot ".env") (Join-Path $dest ".env.bak")
}
if (Test-Path (Join-Path $appRoot "storage\app")) {
    Copy-Item (Join-Path $appRoot "storage\app") (Join-Path $dest "storage_app") -Recurse -Force
}

Write-Host "Backup completed cleanly at $dest"
