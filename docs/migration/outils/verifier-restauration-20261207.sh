set -euo pipefail
umask 077
prive=/home/pascuans/.local/share/djilali-migration-20261207
work=$(mktemp -d "$prive/restauration.XXXXXX")
nom=djilali-audit-restore-$(python3 -c 'import secrets; print(secrets.token_hex(6))')
cree=0
trap 'if [ "$cree" = 1 ]; then docker rm -f -v "$nom" >/dev/null 2>&1 || true; fi' EXIT
archive=$(find /home/pascuans/.local/share/djilali-backups/archives -maxdepth 1 -name 'site-*.aesgcm' | sort | tail -n 1)
sha256sum -c "$archive.sha256" > "$work/empreinte-verifiee.txt"
DJILALI_BACKUP_ARCHIVE="$archive" python3 /home/pascuans/roadToDev/pascuans/site-wordpress-woocommerce/docker/scripts/backup_crypto.py decrypt /home/pascuans/.local/share/djilali-backups/key.bin "$work/restauration.tar.gz"
python3 - "$work" "$archive" <<'PY'
import hashlib,json,secrets,sys,tarfile
from pathlib import Path
work=Path(sys.argv[1]);uploads={};fichiers=0
with tarfile.open(work/'restauration.tar.gz','r:gz') as archive:
 for m in archive:
  if not m.isfile():continue
  with archive.extractfile(m) as f:
   h=hashlib.sha256()
   if m.name.removeprefix('./')=='database.sql':
    with (work/'database.sql').open('wb') as sortie:
     while b:=f.read(1024*1024):sortie.write(b);h.update(b)
   else:
    while b:=f.read(1024*1024):h.update(b)
  fichiers+=1
  if m.name.startswith('./wp-content/uploads/'):
   uploads[m.name.removeprefix('./wp-content/uploads/')]=h.hexdigest()
(work/'uploads.json').write_text(json.dumps(uploads))
(work/'mysql.env').write_text('MYSQL_ROOT_PASSWORD='+secrets.token_hex(32)+'\nMYSQL_DATABASE=restauration\n')
(work/'rapport.json').write_text(json.dumps({'archive':Path(sys.argv[2]).name,'authentification_gcm':True,'fichiers_parcourus':fichiers,'uploads_haches':len(uploads),'date':'2026-12-07'}))
PY
image=$(docker inspect --format '{{.Image}}' djilali-kadid-db-1)
docker run -d --name "$nom" --network none --env-file "$work/mysql.env" "$image" >/dev/null
cree=1
for i in $(seq 1 50); do
 if docker exec "$nom" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqladmin ping -uroot --silent' > /dev/null 2>&1; then break; fi
 sleep 2
done
docker exec -i "$nom" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql --binary-mode=1 -uroot "$MYSQL_DATABASE"' < "$work/database.sql" 2>"$work/import-erreurs.log"
docker exec "$nom" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot -N "$MYSQL_DATABASE" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE(); SELECT COUNT(*) FROM wp_posts WHERE post_type=0x70726f64756374 AND post_status=0x7075626c697368; SELECT COUNT(*) FROM wp_wc_orders;"' > "$work/comptages-restaures.txt"
docker exec djilali-kadid-wordpress-1 find /var/www/html/wp-content/uploads -type f -exec sha256sum '{}' + > "$work/uploads-production.txt"
python3 - "$work" "$prive" <<'PY'
import json,sys
from pathlib import Path
w=Path(sys.argv[1]);r=json.loads((w/'rapport.json').read_text());a=json.loads((w/'uploads.json').read_text());live={}
for ligne in (w/'uploads-production.txt').read_text().splitlines():
 sha,nom=ligne.split(None,1);nom=nom.strip()
 live[nom.removeprefix('/var/www/html/wp-content/uploads/')]=sha
r['uploads_identiques']=sum(live.get(n)==h for n,h in a.items())
r['uploads_absents_ou_differents']=sum(live.get(n)!=h for n,h in a.items())
n=list(map(int,(w/'comptages-restaures.txt').read_text().split()))
r.update(tables_restaurees=n[0],produits_publies_restaures=n[1],commandes_restaurees=n[2],mysql_isole_sans_reseau=True)
(Path(sys.argv[2])/'restauration-rapport.json').write_text(json.dumps(r,indent=2))
print(json.dumps(r))
for nom in ['database.sql','restauration.tar.gz','mysql.env']:(w/nom).unlink()
# Les journaux actifs peuvent evoluer apres la sauvegarde ; les autres ecarts restent bloquants.
ecarts=[nom for nom,h in a.items() if live.get(nom)!=h and Path(nom).suffix.lower()!='.log']
if n[0]!=149 or n[1]!=28 or ecarts:raise SystemExit('Ecart a examiner')
PY