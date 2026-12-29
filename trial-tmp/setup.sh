#!/usr/bin/env bash
# Trial only (never merged): one made-up company made by the real tools/new_company.sh, on nginx + PHP-FPM + HTTPS, with a stand-in for
# CloudPanel's clpctl. Every mail is caught in /srv/mail. Usage: REPO=... bash setup.sh   (MYSQL="mysql ...", WP_COPY=<folder> when wordpress.org is out of reach)
set -euo pipefail
HERE=$(cd "$(dirname "$0")" && pwd); REPO=${REPO:?}; export MYSQL=${MYSQL:-mysql} WP_COPY=${WP_COPY:-}
D=nour.wfo-trial.test
install -d -m 1777 /srv/mail; mkdir -p /srv/tls
grep -q "$D" /etc/hosts || echo "127.0.0.1 $D" >> /etc/hosts
[[ -f /srv/tls/k.pem ]] || openssl req -x509 -newkey rsa:2048 -nodes -days 30 -subj "/CN=$D" -addext "subjectAltName=DNS:$D" -keyout /srv/tls/k.pem -out /srv/tls/c.pem 2>/dev/null
cat > /usr/local/bin/mailcatch <<'M'
#!/bin/sh
cat > "/srv/mail/$(date +%s%N)-$$.eml"
M
chmod 755 /usr/local/bin/mailcatch
cat > /usr/local/bin/clpctl <<C
#!/usr/bin/env bash
MYSQL="$MYSQL"
C
cat >> /usr/local/bin/clpctl <<'C'
cmd=$1; shift; for a in "$@"; do k=${a%%=*}; declare "${k#--}=${a#*=}"; done
case "$cmd" in
vhost-templates:list) echo WordPress;;
site:add:php)
  useradd -m -s /bin/bash "$siteUser"; chmod 755 "/home/$siteUser"; R=/home/$siteUser/htdocs/$domainName; install -d -o "$siteUser" -g "$siteUser" "/home/$siteUser/htdocs" "$R"
  cat > "/etc/php/$phpVersion/fpm/pool.d/$siteUser.conf" <<P
[$siteUser]
user = $siteUser
group = $siteUser
listen = /run/php/$siteUser.sock
listen.mode = 0666
pm = static
pm.max_children = 6
php_admin_value[sendmail_path] = /usr/local/bin/mailcatch
php_admin_value[upload_max_filesize] = 64M
php_admin_value[post_max_size] = 64M
P
  cat > "/etc/nginx/conf.d/$domainName.conf" <<N
server { listen 80; server_name $domainName; return 301 https://\$host\$request_uri; }
server { listen 443 ssl; server_name $domainName; ssl_certificate /srv/tls/c.pem; ssl_certificate_key /srv/tls/k.pem; root $R; index index.php; client_max_body_size 64m;
 location ~* ^/wp-content/uploads/.*\.php\$ { deny all; }
 location / { try_files \$uri \$uri/ /index.php?\$args; }
 location ~ \.php\$ { include snippets/fastcgi-php.conf; fastcgi_pass unix:/run/php/$siteUser.sock; fastcgi_read_timeout 120; } }
N
  pkill -x "php-fpm$phpVersion" || true; sleep 1; mkdir -p /run/php; "/usr/sbin/php-fpm$phpVersion" >/dev/null 2>&1; pgrep -x nginx >/dev/null && nginx -s reload || nginx;;
db:add) $MYSQL -e "CREATE DATABASE $databaseName; CREATE USER '$databaseUserName'@'%' IDENTIFIED BY '$databaseUserPassword'; GRANT ALL ON $databaseName.* TO '$databaseUserName'@'%'; CREATE USER IF NOT EXISTS '$databaseUserName'@'localhost' IDENTIFIED BY '$databaseUserPassword'; GRANT ALL ON $databaseName.* TO '$databaseUserName'@'localhost';";;
lets-encrypt:install:certificate) exit 0;;
esac
C
chmod 755 /usr/local/bin/clpctl
if [[ -n $WP_COPY ]]; then cat > /usr/local/bin/wp <<W
#!/bin/bash
for a in "\$@"; do [[ \$a == --path=* ]] && P=\${a#--path=}; done
if [[ " \$* " == *" core download "* ]]; then cp -rL $WP_COPY/. "\$P/"; rm -f "\$P/wp-config.php"; exit 0; fi
exec php -d memory_limit=1G /tmp/wpcli/vendor/wp-cli/wp-cli/php/boot-fs.php "\$@"
W
chmod 755 /usr/local/bin/wp; fi
rm -f /tmp/wfone.zip; git -c safe.directory='*' -C "$REPO" archive --format=zip -o /tmp/wfone.zip HEAD workforce-one
bash "$REPO/tools/new_company.sh" --slug nour --name "شركة نور للتوزيع" --base wfo-trial.test --email owner@nour-dist.example --plugin /tmp/wfone.zip
