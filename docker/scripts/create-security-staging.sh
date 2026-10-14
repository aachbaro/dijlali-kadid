#!/usr/bin/env bash
set -euo pipefail
umask 077
stage=/home/pascuans/.local/share/djilali-staging
mkdir -p "$stage"
chmod 700 "$stage"
python3 - "$stage" <<'PY'
import secrets, sys
from pathlib import Path
p=Path(sys.argv[1])
if (p/'db.env').exists():
    sys.exit(0)
root=secrets.token_hex(32)
password=secrets.token_hex(32)
(p/'db.env').write_text(f'MYSQL_ROOT_PASSWORD={root}\nMYSQL_DATABASE=djilali_stage\nMYSQL_USER=stage\nMYSQL_PASSWORD={password}\n')
(p/'wp.env').write_text(f'WORDPRESS_DB_HOST=db\nWORDPRESS_DB_NAME=djilali_stage\nWORDPRESS_DB_USER=stage\nWORDPRESS_DB_PASSWORD={password}\n')
PY
chmod 600 "$stage/"*.env
docker network inspect djilali-security-staging >/dev/null 2>&1 || docker network create djilali-security-staging >/dev/null
db_image=$(docker inspect --format '{{.Image}}' djilali-kadid-db-1)
wp_image=$(docker inspect --format '{{.Image}}' djilali-kadid-wordpress-1)
docker inspect djilali-security-staging-db >/dev/null 2>&1 || docker run -d --name djilali-security-staging-db --network djilali-security-staging --network-alias db --env-file "$stage/db.env" -v "$stage/mysql:/var/lib/mysql" "$db_image" >/dev/null
if [ ! -d "$stage/wordpress" ]; then docker cp djilali-kadid-wordpress-1:/var/www/html "$stage/wordpress"; fi
docker cp djilali-kadid-wordpress-1:/usr/local/bin/wp "$stage/wp"
if docker inspect djilali-security-staging-wp >/dev/null 2>&1; then
    docker exec djilali-security-staging-wp chown "$(id -u):$(id -g)" /var/www/html/wp-config.php /var/www/html/wp-content/mu-plugins/djilali-staging-isolation.php
fi
python3 - "$stage" <<'PY'
import re,sys
from pathlib import Path
p=Path(sys.argv[1]); f=p/'wordpress/wp-config.php'; s=f.read_text()
s=re.sub(r"define\('(?:DISABLE_WP_CRON|WP_ENVIRONMENT_TYPE|WP_MEMORY_LIMIT|WP_MAX_MEMORY_LIMIT)',[^;]+;\s*",'',s)
for key,value in {'DB_HOST':"getenv('WORDPRESS_DB_HOST')",'DB_NAME':"getenv('WORDPRESS_DB_NAME')",'DB_USER':"getenv('WORDPRESS_DB_USER')",'DB_PASSWORD':"getenv('WORDPRESS_DB_PASSWORD')",'WP_HOME':"'http://127.0.0.1:8083'",'WP_SITEURL':"'http://127.0.0.1:8083'"}.items():
    s,n=re.subn(r"define\s*\(\s*(['\"])"+key+r"\1\s*,\s*[^;]+;",f"define('{key}', {value});",s,count=1)
    if n!=1:
        if key in ['WP_HOME','WP_SITEURL']: s=s.replace('<?php', f"<?php\ndefine('{key}', {value});",1)
        else: raise RuntimeError('Definition staging introuvable: '+key)
s=s.replace("define('WP_DEBUG', false);", "define('WP_DEBUG', false);\ndefine('DISABLE_WP_CRON', true);\ndefine('WP_ENVIRONMENT_TYPE', 'staging');\ndefine('WP_MEMORY_LIMIT', '512M');\ndefine('WP_MAX_MEMORY_LIMIT', '512M');")
s=re.sub(r"define\s*\(\s*(['\"])FORCE_SSL_ADMIN\1\s*,\s*[^;]+;", "define('FORCE_SSL_ADMIN', false);",s)
f.write_text(s)
mu=p/'wordpress/wp-content/mu-plugins';mu.mkdir(exist_ok=True)
(mu/'djilali-staging-isolation.php').write_text("<?php\nadd_filter('pre_wp_mail', '__return_false');\nadd_filter('pre_http_request', function($r,$a,$u){$h=wp_parse_url($u,PHP_URL_HOST);if(str_contains($h??'', 'stripe.com')||$h==='galerie-djilali-kadid.com') return new WP_Error('staging','Appel production bloque.');return $r;},10,3);\n")
PY
for _ in $(seq 1 40); do
    if docker exec djilali-security-staging-db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqladmin ping -uroot --silent' >/dev/null 2>&1; then break; fi
    sleep 2
done
docker exec djilali-kadid-db-1 sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --single-transaction --hex-blob --set-gtid-purged=OFF --no-tablespaces "$MYSQL_DATABASE"' > "$stage/database.sql"
if ! docker exec -i djilali-security-staging-db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql --binary-mode=1 -uroot "$MYSQL_DATABASE"' < "$stage/database.sql" 2>"$stage/import-errors.log"; then
    echo 'Import de la copie impossible. Diagnostic conserve dans le dossier prive.'
    exit 1
fi
docker inspect djilali-security-staging-wp >/dev/null 2>&1 || docker run -d --name djilali-security-staging-wp --network djilali-security-staging --env-file "$stage/wp.env" -p 127.0.0.1:8083:80 -v "$stage/wordpress:/var/www/html" -v "$stage/wp:/usr/local/bin/wp:ro" "$wp_image" >/dev/null
docker exec djilali-security-staging-wp chown -R www-data:www-data /var/www/html
docker exec -u www-data djilali-security-staging-wp wp search-replace https://galerie-djilali-kadid.com http://127.0.0.1:8083 --all-tables --skip-columns=guid --quiet --allow-root
docker exec -u www-data djilali-security-staging-wp wp plugin update --all --exclude=djilali-suggestions,djilali-stripe-checkout,woo-stripe-payment --allow-root
docker exec -u www-data djilali-security-staging-wp wp theme update --all --allow-root
docker exec -u www-data djilali-security-staging-wp wp wc update --allow-root
echo 'Copie isolee creee et mise a jour. Aucun email ni appel Stripe autorise.'
