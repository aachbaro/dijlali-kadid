$ErrorActionPreference = 'Stop'
$url = 'http://127.0.0.1:8797/galerie/'
function Test-Apercu {
    try { return (Invoke-WebRequest -UseBasicParsing -Uri $url -TimeoutSec 3).Headers['X-Djilali-V2'] -eq '1' }
    catch { return $false }
}
if (Test-Apercu) { Start-Process $url; exit }
$dossier = Join-Path $env:LOCALAPPDATA 'DjilaliV2'
New-Item -ItemType Directory -Force $dossier | Out-Null
$cle = Join-Path $env:USERPROFILE '.ssh/id_ed25519'
$arguments = @('-N', '-o', 'BatchMode=yes', '-o', 'ExitOnForwardFailure=yes', '-o', 'ServerAliveInterval=30', '-L', '127.0.0.1:8797:127.0.0.1:8797', '-i', ('"' + $cle + '"'), 'pascuans@192.168.1.44')
$tunnel = Start-Process -FilePath 'ssh.exe' -ArgumentList $arguments -WindowStyle Hidden -PassThru -RedirectStandardError (Join-Path $dossier 'tunnel.log')
for ($essai=0; $essai -lt 20; $essai++) {
    if ($tunnel.HasExited) { throw 'Connexion SSH impossible. Vérifie le réseau et la clé SSH du serveur.' }
    if (Test-Apercu) { Start-Process $url; exit }
    Start-Sleep -Milliseconds 500
}
throw "L’aperçu ne répond pas. Vérifie que les conteneurs V2 sont démarrés sur le serveur."
