#!/usr/bin/env bash
# Installs the Car Dealership Management System on a fresh Ubuntu Server 24.04.
# Usage: sudo bash deploy/setup.sh
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo "Run with sudo."; exit 1; }
SRC="$(cd "$(dirname "$0")/.." && pwd)"
APP=/var/www/cdms; ETC=/etc/cdms; DBTLS=/etc/mysql/cdms-tls; WEBTLS=/etc/ssl/cdms
HOST=cardealership.test
say() { printf '\n==> %s\n' "$*"; }
svc() { if [[ -d /run/systemd/system ]]; then systemctl restart "$1"; else service "$1" restart; fi; }
pw()  { echo "$(openssl rand -hex 16)Aa1!"; }
[[ -e $ETC/config.php ]] && { echo "Already installed ($ETC/config.php exists)."; exit 1; }

say "1/8 Installing Apache, PHP and MySQL"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq apache2 php libapache2-mod-php php-mysql php-mbstring mysql-server ufw iproute2 curl openssl cron unattended-upgrades >/dev/null

say "2/8 Creating a private certificate authority and TLS certificates"
umask 077
CA=$(mktemp -d); trap 'rm -rf "$CA"' EXIT
openssl req -x509 -newkey rsa:3072 -nodes -days 825 -subj "/O=CDMS/CN=CDMS Private CA" \
  -addext "basicConstraints=critical,CA:TRUE" -addext "keyUsage=critical,keyCertSign,cRLSign" \
  -keyout "$CA/ca.key" -out "$CA/ca.pem" 2>/dev/null
issue() { # name, common name, subjectAltName
  openssl req -newkey rsa:3072 -nodes -subj "/O=CDMS/CN=$2" -keyout "$CA/$1-key.pem" -out "$CA/$1.csr" 2>/dev/null
  openssl x509 -req -in "$CA/$1.csr" -CA "$CA/ca.pem" -CAkey "$CA/ca.key" -CAcreateserial -days 397 -out "$CA/$1-cert.pem" \
    -extfile <(printf 'subjectAltName=%s\nextendedKeyUsage=serverAuth\n' "$3") 2>/dev/null
}
issue server localhost "DNS:localhost,IP:127.0.0.1"
issue web "$HOST" "DNS:$HOST,DNS:localhost"
install -d -m 755 "$DBTLS" "$WEBTLS"
install -m 644 "$CA/ca.pem" "$DBTLS/ca.pem"; install -m 644 "$CA/ca.pem" "$WEBTLS/ca.pem"
install -m 644 "$CA/server-cert.pem" "$DBTLS/"; install -m 600 -o mysql -g mysql "$CA/server-key.pem" "$DBTLS/"
install -m 644 "$CA/web-cert.pem" "$WEBTLS/"; install -m 600 "$CA/web-key.pem" "$WEBTLS/"
# The CA private key is deleted when this script ends.

say "3/8 Hardening MySQL (TLS, encryption at rest, local access only)"
install -d -m 750 -o mysql -g mysql /var/lib/mysql-keyring
install -m 644 "$SRC/deploy/mysqld-cdms.cnf" /etc/mysql/mysql.conf.d/zz-cdms.cnf
svc mysql
mysql <<'SQL'
DELETE FROM mysql.user WHERE user = '';
DROP DATABASE IF EXISTS test;
FLUSH PRIVILEGES;
SQL
mysql -e "INSTALL COMPONENT 'file://component_validate_password'" 2>/dev/null || true
mysql -e "SET PERSIST validate_password.length = 12; ALTER INSTANCE ROTATE INNODB MASTER KEY;"

say "4/8 Creating the database, triggers, procedures and accounts"
AUTH_PW=$(pw); SALES_PW=$(pw); ADMIN_PW=$(pw); BACKUP_PW=$(pw)
mysql < "$SRC/database/01_schema.sql"
mysql < "$SRC/database/02_security_objects.sql" >/dev/null
sed -e "s/__AUTH_PW__/$AUTH_PW/" -e "s/__SALES_PW__/$SALES_PW/" -e "s/__ADMIN_PW__/$ADMIN_PW/" \
    -e "s/__BACKUP_PW__/$BACKUP_PW/" "$SRC/database/03_accounts.sql" | mysql
mysql < "$SRC/database/04_updates.sql"

say "5/8 Writing secrets outside the web root"
install -d -m 750 -o root -g www-data "$ETC"
cat > "$ETC/config.php" <<PHP
<?php
return [
    'db' => [
        'host' => '127.0.0.1', 'name' => 'car_dealership_db', 'ca' => '$DBTLS/ca.pem',
        'accounts' => [
            'auth'          => ['cdms_auth',  '$AUTH_PW'],
            'Sales Staff'   => ['cdms_sales', '$SALES_PW'],
            'Administrator' => ['cdms_admin', '$ADMIN_PW'],
        ],
    ],
    'data_key'  => '$(openssl rand -base64 32)',
    'index_key' => '$(openssl rand -base64 32)',
];
PHP
chown root:www-data "$ETC/config.php"; chmod 640 "$ETC/config.php"
printf '[client]\nuser=cdms_backup\npassword=%s\n' "$BACKUP_PW" > "$ETC/backup.cnf"
openssl rand -base64 48 > "$ETC/backup.key"
chmod 600 "$ETC/backup.cnf" "$ETC/backup.key"

say "6/8 Deploying the application"
umask 022
install -d "$APP"
cp -r "$SRC"/{public,src,scripts,tests} "$APP/"
chown -R root:root "$APP"; find "$APP" -type d -exec chmod 755 {} +; find "$APP" -type f -exec chmod 644 {} +
chmod 700 "$APP"/scripts/*.sh "$APP"/tests/*.sh
grep -q "$HOST" /etc/hosts || echo "127.0.0.1 $HOST" >> /etc/hosts
APP_ADMIN_PW="Cd-$(openssl rand -hex 5)-Ms9"; APP_STAFF_PW="Cd-$(openssl rand -hex 5)-Ms9"
ADMIN_PASSWORD="$APP_ADMIN_PW" STAFF_PASSWORD="$APP_STAFF_PW" php "$APP/scripts/init_data.php"
install -m 644 "$SRC/deploy/apache-cdms.conf" /etc/apache2/sites-available/cdms.conf
a2enmod -q ssl headers >/dev/null; a2dissite -q 000-default >/dev/null 2>&1 || true; a2ensite -q cdms >/dev/null
apache2ctl configtest 2>&1 | tail -1
svc apache2

say "7/8 Scheduling encrypted backups and security updates"
install -d -m 700 /var/backups/cdms
echo '0 2 * * * root /var/www/cdms/scripts/backup.sh >> /var/log/cdms-backup.log 2>&1' > /etc/cron.d/cdms-backup
printf 'APT::Periodic::Update-Package-Lists "1";\nAPT::Periodic::Unattended-Upgrade "1";\n' > /etc/apt/apt.conf.d/20auto-upgrades

say "8/8 Enabling the firewall"
bash "$SRC/deploy/firewall.sh"

cat <<MSG

Installed. Open https://$HOST
  Administrator : admin   $APP_ADMIN_PW
  Sales Staff   : daniel  $APP_STAFF_PW
Write these down now: they are not saved anywhere, and each user must change
the password at first login.
MSG
