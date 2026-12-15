$ErrorActionPreference = 'Stop'
$racineProjet = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$dossier = Join-Path $env:LOCALAPPDATA 'DjilaliRendezVous'
$url = 'http://127.0.0.1:8798/'
try {
    $r = Invoke-WebRequest -UseBasicParsing -Uri $url -TimeoutSec 2
    if ($r.Headers['X-Djilali-V2'] -eq '1') { Start-Process $url; exit }
} catch {}
New-Item -ItemType Directory -Force $dossier | Out-Null
$identite = [Security.Principal.WindowsIdentity]::GetCurrent().Name
& icacls $dossier /inheritance:r /grant:r ("${identite}:(OI)(CI)F") | Out-Null
$python = Join-Path $racineProjet 'v2/.venv/Scripts/python.exe'
if (!(Test-Path -LiteralPath $python)) {
    & python -m venv (Join-Path $racineProjet 'v2/.venv')
    if ($LASTEXITCODE -ne 0) { throw 'Python 3.12 est necessaire.' }
    & $python -m pip install -r (Join-Path $racineProjet 'v2/backend/requirements.lock')
    if ($LASTEXITCODE -ne 0) { throw 'Installation impossible. A preparer avec Internet avant le rendez-vous.' }
}
Write-Host 'Preparation de votre atelier local...'
& $python (Join-Path $PSScriptRoot 'preparer-rendez-vous.py')
if ($LASTEXITCODE -ne 0) { throw 'Preparation echouee. Consultez preparation.log dans DjilaliRendezVous.' }
$config = Get-Content -LiteralPath (Join-Path $dossier 'configuration.json') -Raw | ConvertFrom-Json
$config.PSObject.Properties | ForEach-Object { Set-Item -Path ("Env:" + $_.Name) -Value ([string]$_.Value) }
$env:POSTGRES_HOST = ''
$api = Start-Process -FilePath $python -ArgumentList @('manage.py','runserver','127.0.0.1:8008','--noreload') -WorkingDirectory (Join-Path $racineProjet 'v2/backend') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $dossier 'api.log') -RedirectStandardError (Join-Path $dossier 'api-erreurs.log')
$env:DJANGO_SECRET_KEY = ''
$env:EMAIL_HOST_PASSWORD = ''
$env:EMAIL_HOST_USER = ''
$env:WORDPRESS_AUTH_KEY = ''
$env:DJILALI_API_URL = 'http://127.0.0.1:8008'
$env:HOSTNAME = '127.0.0.1'
$env:PORT = '8798'
$env:NODE_ENV = 'production'
$env:NEXT_TELEMETRY_DISABLED = '1'
$site = Start-Process -FilePath 'node.exe' -ArgumentList 'server.js' -WorkingDirectory (Join-Path $racineProjet 'v2/frontend/.next/standalone') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $dossier 'site.log') -RedirectStandardError (Join-Path $dossier 'site-erreurs.log')
@{api=$api.Id;site=$site.Id} | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $dossier 'processus.json')
for ($i=0; $i -lt 40; $i++) {
    if ($api.HasExited -or $site.HasExited) { throw 'Un service local a echoue. Consultez les journaux de DjilaliRendezVous.' }
    try {
        $r = Invoke-WebRequest -UseBasicParsing -Uri $url -TimeoutSec 3
        if ($r.Headers['X-Djilali-V2'] -eq '1') { Start-Process $url; exit }
    } catch {}
    Start-Sleep -Milliseconds 500
}
throw 'Le site local ne repond pas encore.'
