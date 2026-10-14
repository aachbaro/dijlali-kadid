$ErrorActionPreference = 'Stop'
$backupDir = Join-Path $env:LOCALAPPDATA 'DjilaliBackups'
$sshKey = Join-Path $env:USERPROFILE '.ssh/id_ed25519'
$remote = 'pascuans@192.168.1.14'
New-Item -ItemType Directory -Force $backupDir | Out-Null
$latestPath = & ssh -o BatchMode=yes -o ConnectTimeout=15 -i $sshKey $remote 'ls -1 /home/pascuans/.local/share/djilali-backups/archives/site-*.aesgcm | sort | tail -n 1'
if ($LASTEXITCODE -ne 0 -or !$latestPath) { throw 'Serveur indisponible ou sauvegarde introuvable.' }
$latest = ($latestPath.Trim() -split '/')[-1]
if ($LASTEXITCODE -ne 0 -or $latest -notmatch '^site-\d{8}T\d{6}Z\.aesgcm$') { throw 'Serveur indisponible ou sauvegarde introuvable.' }
$target = Join-Path $backupDir $latest
& scp -o BatchMode=yes -o ConnectTimeout=15 -i $sshKey "${remote}:/home/pascuans/.local/share/djilali-backups/archives/$latest.sha256" "$target.sha256"
if ($LASTEXITCODE -ne 0) { throw 'Empreinte de sauvegarde introuvable.' }
$expected = (Get-Content -LiteralPath "$target.sha256" -Raw).Split(' ')[0]
if (!(Test-Path -LiteralPath $target) -or (Get-FileHash -LiteralPath $target -Algorithm SHA256).Hash -ne $expected) {
    $partial = "$target.part"
    & scp -o BatchMode=yes -o ConnectTimeout=15 -i $sshKey "${remote}:/home/pascuans/.local/share/djilali-backups/archives/$latest" $partial
    if ($LASTEXITCODE -ne 0) { throw 'Copie de sauvegarde impossible.' }
    if ((Get-FileHash -LiteralPath $partial -Algorithm SHA256).Hash -ne $expected) { throw 'Copie incomplete ou corrompue.' }
    Move-Item -LiteralPath $partial -Destination $target -Force
}
if ((Get-FileHash -LiteralPath $target -Algorithm SHA256).Hash -ne $expected) { throw 'Sauvegarde copiee incomplete ou corrompue.' }
Set-Content -LiteralPath (Join-Path $backupDir 'derniere-synchronisation.txt') -Value (Get-Date -Format o)
$resolvedBackupDir = (Resolve-Path -LiteralPath $backupDir).Path
$expectedBackupDir = [IO.Path]::GetFullPath((Join-Path $env:LOCALAPPDATA 'DjilaliBackups'))
if ($resolvedBackupDir -ne $expectedBackupDir) { throw 'Dossier de sauvegarde inattendu.' }
Get-ChildItem -LiteralPath $resolvedBackupDir -File | Where-Object {
    $_.Name -match '^site-\d{8}T\d{6}Z\.aesgcm(\.sha256)?$' -and $_.LastWriteTime -lt (Get-Date).AddDays(-60)
} | ForEach-Object { Remove-Item -LiteralPath $_.FullName }
Write-Output 'Copie chiffree synchronisee et empreinte verifiee.'
