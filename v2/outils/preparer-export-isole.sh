set -euo pipefail
umask 077
racine=/home/pascuans/.local/share/djilali-migration-20261207
stage=/home/pascuans/.local/share/djilali-staging-20261207
work=$(mktemp -d "$racine/export.XXXXXX")
nom=djilali-export-$(python3 -c 'import secrets; print(secrets.token_hex(6))')
reseau=$nom-net
cree=0
net=0
trap 'if [ "$cree" = 1 ]; then docker rm -f -v "$nom" >/dev/null 2>&1 || true; fi; if [ "$net" = 1 ]; then docker network rm "$reseau" >/dev/null 2>&1 || true; fi' EXIT
archive=$(find /home/pascuans/.local/share/djilali-backups/archives -maxdepth 1 -name 'site-*.aesgcm' | sort | tail -n 1)
sha256sum -c "$archive.sha256" > "$work/verification.txt"
DJILALI_BACKUP_ARCHIVE="$archive" python3 /home/pascuans/roadToDev/pascuans/site-wordpress-woocommerce/docker/scripts/backup_crypto.py decrypt /home/pascuans/.local/share/djilali-backups/key.bin "$work/archive.tar.gz"
python3 - "$work" <<'PY'
import secrets,sys,tarfile,shutil
from pathlib import Path
w=Path(sys.argv[1])
with tarfile.open(w/'archive.tar.gz','r:gz') as t:
 with t.extractfile('./database.sql') as f, (w/'database.sql').open('wb') as out:shutil.copyfileobj(f,out)
root=secrets.token_hex(32);password=secrets.token_hex(32)
(w/'mysql.env').write_text(f'MYSQL_ROOT_PASSWORD={root}\nMYSQL_DATABASE=export_wp\nMYSQL_USER=export\nMYSQL_PASSWORD={password}\n')
(w/'wp.env').write_text(f'WORDPRESS_DB_HOST=db\nWORDPRESS_DB_NAME=export_wp\nWORDPRESS_DB_USER=export\nWORDPRESS_DB_PASSWORD={password}\n')
PY
docker network create --internal "$reseau" >/dev/null
net=1
image=$(docker inspect --format '{{.Image}}' djilali-kadid-db-1)
wp_image=$(docker inspect --format '{{.Image}}' djilali-kadid-wordpress-1)
docker run -d --name "$nom" --network "$reseau" --network-alias db --env-file "$work/mysql.env" "$image" >/dev/null
cree=1
for i in $(seq 1 50); do
 if docker exec "$nom" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqladmin ping -uroot --silent' >/dev/null 2>&1; then break; fi
 sleep 2
done
docker exec -i "$nom" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql --binary-mode=1 -uroot "$MYSQL_DATABASE"' < "$work/database.sql" 2>"$work/mysql-erreurs.log"
mkdir "$work/lot"
sudo chown 33:33 "$work/lot"
docker run --rm --user 33:33 --network "$reseau" --env-file "$work/wp.env"  -v "$stage/wordpress:/var/www/html:ro" -v "$stage/wp:/usr/local/bin/wp:ro"  -v /tmp/djilali-exporter-wordpress.php:/tools/export.php:ro -v "$work/lot:/export:rw"  --entrypoint php "$wp_image" /usr/local/bin/wp eval-file /tools/export.php /export --path=/var/www/html --allow-root  > "$work/rapport-export.json" 2> "$work/php-erreurs.log"
sudo chown -R "$(id -u):$(id -g)" "$work/lot"
python3 - "$work" "$archive" <<'PY'
import json,sys,hashlib,tarfile
from pathlib import Path
w=Path(sys.argv[1]);m=w/'lot/manifest.json';d=json.loads(m.read_text())
d['archive_source']=Path(sys.argv[2]).name;d['archive_sha256']=hashlib.file_digest(open(sys.argv[2],'rb'),'sha256').hexdigest()
attendus={f['path'].removeprefix('files/'):f['sha256'] for f in d['files']};verifies=set()
with tarfile.open(w/'archive.tar.gz','r:gz') as archive:
 for membre in archive:
  nom=membre.name.removeprefix('./wp-content/uploads/')
  if nom not in attendus:continue
  with archive.extractfile(membre) as flux:h=hashlib.file_digest(flux,'sha256').hexdigest()
  if h!=attendus[nom]:raise SystemExit('Un fichier exporte differe de la sauvegarde.')
  verifies.add(nom)
if verifies!=set(attendus):raise SystemExit('Un fichier exporte est absent de la sauvegarde.')
d['medias_verifies_dans_archive']=len(verifies)
m.write_text(json.dumps(d,ensure_ascii=False,indent=2))
(w.parent/'dernier-export.txt').write_text(str(w/'lot'))
for f in ['archive.tar.gz','database.sql','mysql.env','wp.env']:(w/f).unlink()
print(json.dumps({'comptages':d['counts'],'fichiers':len(d['files'])}))
PY
