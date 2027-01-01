#!/usr/bin/env bash
# Prints the terminal evidence for one report figure, ready to screenshot.
# Usage: sudo bash tests/evidence.sh 2.6     (figures: 2.3 2.6 5.1 5.2 5.4 5.5 5.7)
# Figure 5.7 deletes the database and restores it from a backup it has just made and checked.
set -uo pipefail
[[ $EUID -eq 0 && -n ${1:-} ]] || { sed -n 2,4p "$0"; exit 1; }
cd /var/www/cdms || exit 1
DB=car_dealership_db
r() { printf '\033[1;34m$\033[0m %s\n' "$*"; eval "$*" 2>&1; }
clear 2>/dev/null
case $1 in
2.3) r "grep -A11 'PDO::ATTR_ERRMODE' src/db.php | head -6" ;;
2.6) r "sudo mysql -t $DB -e 'SELECT vehicle_id, registration_number, brand, model, manufacture_year, price, status FROM Vehicles'"
     r "sudo mysql -t $DB -e \"SELECT TIME(event_time) time, app_user, action, record_id, details FROM AuditLogs WHERE table_name='Vehicles' AND app_user='admin' AND action<>'UPDATE'\"" ;;
5.1) export MYSQL_PWD=$(php -r '$c=require "/etc/cdms/config.php"; echo $c["db"]["accounts"]["Sales Staff"][1];')
     sales() { mysql -h127.0.0.1 -ucdms_sales --ssl-ca=/etc/mysql/cdms-tls/ca.pem -Ne "$1" car_dealership_db; }
     echo "# sales = mysql client logged in as cdms_sales over TLS"
     r 'sales "SHOW GRANTS" | tr -d "\`"'
     r 'sales "SELECT COUNT(*) FROM Vehicles"'
     r 'sales "SELECT username, password_hash FROM Users"'
     r 'sales "DELETE FROM Vehicles WHERE vehicle_id = 1"'
     r 'sales "UPDATE Sales SET selling_price = 1"'
     unset MYSQL_PWD
     r 'sudo mysql -e "DELETE FROM car_dealership_db.AuditLogs WHERE log_id = 1"' ;;
5.2) r "sudo php tests/sqli_demo.php" ;;
5.4) r "sudo mysql -t $DB -e 'SELECT customer_id id, full_name, LEFT(phone,26) phone, LEFT(email,26) email FROM Customers'"
     r "sudo mysql -t $DB -e 'SELECT username, LEFT(password_hash,66) password_hash FROM Users'"
     r "sudo mysql -t -e \"SELECT NAME, ENCRYPTION FROM information_schema.INNODB_TABLESPACES WHERE NAME LIKE 'car_%'\""
     r "sudo grep -c Perodua /var/lib/mysql/$DB/Vehicles.ibd" ;;
5.5) r "sudo ufw status | grep -v '^$'"
     r "sudo ss -ltn | grep -E 'State|:(80|443|3306)\b'"
     r "openssl s_client -connect cardealership.test:443 -CAfile /etc/ssl/cdms/ca.pem </dev/null 2>/dev/null | grep -E 'New,|Verification'"
     export MYSQL_PWD=$(php -r '$c=require "/etc/cdms/config.php"; echo $c["db"]["accounts"]["Sales Staff"][1];')
     r "mysql -t -h127.0.0.1 -ucdms_sales --ssl-mode=VERIFY_CA --ssl-ca=/etc/mysql/cdms-tls/ca.pem -e \"SHOW STATUS LIKE 'Ssl_cipher'\"" ;;
5.7) q='SELECT COUNT(*) vehicles, (SELECT COUNT(*) FROM Customers) customers, (SELECT COUNT(*) FROM Sales) sales FROM Vehicles'
     r 'sudo scripts/backup.sh' || { echo "Backup failed, nothing was deleted."; exit 1; }
     B=$(ls -t /var/backups/cdms/*.enc | head -1)
     openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass file:/etc/cdms/backup.key -in "$B" | gunzip | tail -1 | grep -q 'Dump completed' \
       || { echo "Backup is not complete, nothing was deleted."; exit 1; }
     r "sudo mysql -t $DB -e \"\$q\""
     echo '# Disaster: the whole database is dropped'
     r "sudo mysql -e 'DROP DATABASE $DB'; sudo mysql -e 'USE $DB'"
     r "sudo scripts/restore.sh $B"
     r "sudo mysql -t $DB -e \"\$q\"" ;;
*) sed -n 2,4p "$0"; exit 1 ;;
esac
