#!/usr/bin/env bash
set -euo pipefail
umask 077
backup_root=/home/pascuans/.local/share/djilali-backups
repo=/home/pascuans/roadToDev/pascuans/site-wordpress-woocommerce
mkdir -p "$backup_root/archives"
exec 9>"$backup_root/backup.lock"
flock -n 9 || exit 0
work=$(mktemp -d "$backup_root/work.XXXXXX")
trap 'rm -rf -- "$work"' EXIT
docker exec djilali-kadid-db-1 sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --single-transaction --hex-blob --routines --triggers --events --set-gtid-purged=OFF --no-tablespaces "$MYSQL_DATABASE"' > "$work/database.sql"
docker cp djilali-kadid-wordpress-1:/var/www/html/wp-content "$work/wp-content"
docker cp djilali-kadid-wordpress-1:/var/www/html/wp-config.php "$work/wp-config.php"
cp "$repo/docker/docker-compose.prod.yml" "$work/compose.yml"
cp "$repo/docker/.env.prod" "$work/configuration-privee.env"
cp "$repo/docker/nginx/default.conf" "$work/nginx.conf"
if [ -d "$backup_root/quarantaine" ]; then cp -a "$backup_root/quarantaine" "$work/quarantaine"; fi
if [ -d "$backup_root/pages-avant-finalisation" ]; then cp -a "$backup_root/pages-avant-finalisation" "$work/pages-avant-finalisation"; fi

v2_prive=/home/pascuans/.local/share/djilali-v2-20261207/app/v2
if [ -f "$v2_prive/.env" ]; then
    mkdir -p "$work/v2"
    docker exec djilali-v2-db-1 sh -c 'exec pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' > "$work/v2/database.sql"
    docker cp djilali-v2-api-1:/uploads "$work/v2/medias"
    docker cp djilali-v2-api-1:/import "$work/v2/import"
    cp "$v2_prive/.env" "$work/v2/configuration-privee.env"
    cp "$v2_prive/compose.yml" "$v2_prive/compose.apercu.yml" "$work/v2/"
    cp "$v2_prive/../REVISION" "$work/v2/REVISION"
    tar -czf "$work/v2/sources.tar.gz" -C "$v2_prive" backend frontend outils README.md
fi
date -u +%FT%TZ > "$work/date.txt"
archive="$backup_root/archives/site-$(date -u +%Y%m%dT%H%M%SZ).aesgcm"
tar -czf - -C "$work" . | python3 "$repo/docker/scripts/backup_crypto.py" encrypt "$backup_root/key.bin" "$archive"
sha256sum "$archive" > "$archive.sha256"
find "$backup_root/archives" -maxdepth 1 -type f \( -name 'site-????????T??????Z.aesgcm' -o -name 'site-????????T??????Z.aesgcm.sha256' \) -mtime +29 -delete
echo "Sauvegarde chiffree creee: $(basename "$archive")"
