import contextlib
import hashlib
import json
import os
from pathlib import Path
import secrets
import shutil
import subprocess
import sys
import tarfile

DEPOT=Path(__file__).resolve().parents[2]
RACINE=Path(os.environ['LOCALAPPDATA'])/'DjilaliRendezVous'
RACINE.mkdir(parents=True,exist_ok=True)
archive=RACINE/'peintures-publiques.tar.gz'
if not archive.is_file():raise SystemExit('Copie publique locale absente. La preparer avant le rendez-vous.')
sha=hashlib.file_digest(archive.open('rb'),'sha256').hexdigest()
lot=RACINE/('peintures-'+sha[:12])
if not lot.exists():
    lot.mkdir()
    with tarfile.open(archive,'r:gz')as t:t.extractall(lot,filter='data')
lot=lot/'lot'
config_file=RACINE/'configuration.json'
config=json.loads(config_file.read_text(encoding='utf-8')) if config_file.exists() else {'DJANGO_SECRET_KEY':secrets.token_urlsafe(64),'DJILALI_STUDIO_TOKEN':secrets.token_urlsafe(48)}
config.update(DJILALI_SQLITE_PATH=str(RACINE/'atelier.sqlite3'),DJILALI_EXPORT_ROOT=str(lot),DJILALI_STUDIO_LOCAL='1',DJANGO_SETTINGS_MODULE='config.settings')
config.setdefault('DJILALI_CONTACT_TOKEN',secrets.token_urlsafe(48))
config.setdefault('DJILALI_ADMIN_TOKEN',secrets.token_urlsafe(48))
config['DJILALI_UPLOAD_ROOT']=str(RACINE/'medias-v2')
Path(config['DJILALI_UPLOAD_ROOT']).mkdir(exist_ok=True)
config_file.write_text(json.dumps(config),encoding='utf-8')
for k in list(os.environ):
    if k.startswith('POSTGRES_'):os.environ.pop(k)
os.environ.update(config)
sys.path.insert(0,str(DEPOT/'v2/backend'))
import django
django.setup()
from django.core.management import call_command
from migration_wp.models import EtatVisuel,RevisionVisuelle,LotImport
from migration_wp.design import verifier
with (RACINE/'preparation.log').open('w',encoding='utf-8')as log,contextlib.redirect_stdout(log),contextlib.redirect_stderr(log):
    call_command('migrate',interactive=False)
    source=json.loads((lot/'manifest.json').read_text(encoding='utf-8'))['source_uuid']
    if not LotImport.objects.filter(source=source).exists():call_command('importer_wordpress',str(lot),dry_run=False)
    if not EtatVisuel.objects.filter(pk=1).exists():
        valeurs=verifier(json.loads((lot/'design.json').read_text(encoding='utf-8')))
        r=RevisionVisuelle.objects.create(nom='Version de départ du rendez-vous',valeurs=valeurs)
        EtatVisuel.objects.create(pk=1,revision=r)
    frontend=DEPOT/'v2/frontend'
    if not (frontend/'node_modules').is_dir():
        subprocess.run([shutil.which('npm.cmd')or'npm','ci','--no-audit','--no-fund'],cwd=frontend,stdout=log,stderr=log,check=True)
    subprocess.run([shutil.which('npm.cmd')or'npm','run','build'],cwd=frontend,stdout=log,stderr=log,check=True)
    autonome=frontend/'.next/standalone'
    shutil.copytree(frontend/'public',autonome/'public',dirs_exist_ok=True)
    shutil.copytree(frontend/'.next/static',autonome/'.next/static',dirs_exist_ok=True)
print('Copie locale prete : peintures publiques uniquement, aucun message ni compte client.')
