#!/usr/bin/env bash
# Security tests against the running system.
# Usage: sudo ADMIN_PW='...' STAFF_PW='...' tests/security_test.sh   (current passwords of admin and daniel)
set -uo pipefail
[[ $EUID -eq 0 && -n ${ADMIN_PW:-} && -n ${STAFF_PW:-} ]] || { sed -n 2,3p "$0"; exit 1; }
URL=https://cardealership.test; CA=/etc/ssl/cdms/ca.pem; T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
pass=0; bad=0
ok()  { # description, evidence, condition result
  if [[ $3 -eq 0 ]]; then pass=$((pass+1)); r=PASS; else bad=$((bad+1)); r=FAIL; fi
  printf '%-4s %-52s %s\n' "$r" "$1" "$2"; }
is()  { [[ $1 == "$2" ]]; ok "$3" "$4$1" $?; }
web() { curl -s --noproxy '*' --cacert $CA "$@"; }
token() { web -b "$T/$1" -c "$T/$1" "$URL/$2" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | cut -d'"' -f4; }
login() { local c; c=$(token "$1" login.php); web -o /dev/null -w '%{http_code}' -b "$T/$1" -c "$T/$1" "$URL/login.php" \
          --data-urlencode "username=$2" --data-urlencode "password=$3" --data "csrf=$c"; }
sql() { mysql -N car_dealership_db -e "$1" 2>&1; }
as()  { # application account, statement: uses the real password from /etc/cdms/config.php
  local p; p=$(php -r '$c=require "/etc/cdms/config.php"; echo $c["db"]["accounts"][$argv[1]][1];' "$1")
  MYSQL_PWD=$p mysql -N -h 127.0.0.1 -u "$2" --ssl-ca=/etc/mysql/cdms-tls/ca.pem "${@:4}" car_dealership_db -e "$3" 2>&1; }
short() { grep -o 'ERROR [0-9]*' <<<"$1" | head -1; }

echo "--- EXTERNAL ATTACKS (web and network) ---"
is "$(login x "' OR '1'='1' -- " x)" 401 "SQL injection on the login form" "HTTP "
[[ $(login staff daniel "$STAFF_PW") == 302 && $(login admin admin "$ADMIN_PW") == 302 ]] || { echo "Login failed: check ADMIN_PW and STAFF_PW"; exit 1; }
out=$(web -b "$T/staff" -G "$URL/vehicles.php" --data-urlencode "q=' UNION SELECT 1,username,password_hash,4,5,6,7 FROM Users -- ")
! grep -q 'argon2id' <<<"$out" && grep -q '>0 vehicles<' <<<"$out"; ok "UNION injection on vehicle search" "0 vehicles, no data leaked" $?
c=$(token staff customers.php)
web -o /dev/null -b "$T/staff" "$URL/customers.php" --data-urlencode "full_name=<script>alert(1)</script>" -d "phone=0125550100&csrf=$c"
web -b "$T/staff" "$URL/customers.php" | grep -q '&lt;script&gt;alert(1)'; ok "Stored cross-site scripting in customer name" "output escaped" $?
sql "DELETE FROM Customers WHERE full_name LIKE '<script>%'"
is "$(web -o /dev/null -w '%{http_code}' -b "$T/staff" "$URL/customers.php" -d 'full_name=Forged&phone=0125550100')" 403 "Forged form without CSRF token" "HTTP "
# sent at the same moment, because a lockout that only counts one-by-one guesses can be bypassed
for i in $(seq 12); do login "lock$i" daniel "wrong-$i" >/dev/null & done; wait
is "$(login lock daniel "$STAFF_PW")" 401 "Correct password after 5 wrong ones (lockout)" "HTTP "
sql "UPDATE Users SET locked_until=NULL, failed_attempts=0 WHERE username='daniel'"
is "$(web -o /dev/null -w '%{http_code}' http://cardealership.test/)" 301 "Plain HTTP is redirected to HTTPS" "HTTP "
o=$(openssl s_client -connect cardealership.test:443 -tls1_1 -cipher 'DEFAULT@SECLEVEL=0' </dev/null 2>&1); grep -q 'alert protocol version' <<<"$o"; ok "Old TLS 1.1 connection" "refused" $?
v=$(openssl s_client -connect cardealership.test:443 -CAfile $CA </dev/null 2>/dev/null | grep -oE 'TLSv1\.[0-9]' | head -1); is "$v" TLSv1.3 "Browser to web server encryption" ""
h=$(web -D - -o /dev/null -b "$T/none" "$URL/login.php")
[[ $(grep -ciE '^(strict-transport-security|content-security-policy|x-frame-options|x-content-type-options):' <<<"$h") -eq 4 ]]; ok "Security headers" "HSTS, CSP, frame, MIME type" $?
grep -qiE 'set-cookie: __Host-cdms=.*secure.*httponly.*samesite=strict' <<<"$h"; ok "Session cookie flags" "Secure, HttpOnly, SameSite=Strict" $?
l=$(ss -ltnH | awk '{print $4}' | grep ':3306$' | sort -u | xargs); is "$l" 127.0.0.1:3306 "MySQL not reachable from the network" "listens on "

echo "--- INTERNAL ATTACKS (staff and stolen database accounts) ---"
is "$(web -o /dev/null -w '%{http_code}' -b "$T/staff" $URL/staff.php)" 403 "Sales Staff opens staff accounts page" "HTTP "
is "$(web -o /dev/null -w '%{http_code}' -b "$T/staff" $URL/vehicles.php -d "action=delete&vehicle_id=1&csrf=$c")" 403 "Sales Staff sends a delete vehicle request" "HTTP "
vid=$(sql "SELECT MAX(vehicle_id) FROM Vehicles WHERE status='Available'")
sql "CALL sp_record_sale(1,$vid,1,1000,'Pending')"; sid=$(sql "SELECT MAX(sale_id) FROM Sales")
is "$(web -o /dev/null -w '%{http_code}' -b "$T/staff" $URL/sales.php -d "action=payment&sale_id=$sid&payment=Paid&csrf=$c")" 403 "Sales Staff changes a colleague's sale" "HTTP "
is "$(short "$(sql "CALL sp_record_sale(2,$vid,2,1000,'Paid')")")" "ERROR 1644" "Same vehicle sold twice" ""
sql "CALL sp_update_payment($sid,'Cancelled')"
is "$(short "$(as 'Sales Staff' cdms_sales 'SELECT * FROM Users')")" "ERROR 1142" "cdms_sales reads Users table" "denied, "
is "$(short "$(as 'Sales Staff' cdms_sales 'DELETE FROM Vehicles')")" "ERROR 1142" "cdms_sales deletes vehicles" "denied, "
is "$(short "$(as Administrator cdms_admin 'SELECT password_hash FROM Users')")" "ERROR 1143" "cdms_admin reads password hashes" "denied, "
[[ $(as Administrator cdms_admin 'SELECT 1') == 1 ]] || echo "control login over TLS failed"   # same password, so only TLS differs
is "$(short "$(as Administrator cdms_admin 'SELECT 1' --ssl-mode=DISABLED)")" "ERROR 1045" "Database login without TLS" "denied, "
is "$(short "$(sql 'DELETE FROM AuditLogs LIMIT 1')")" "ERROR 1644" "root deletes an audit log entry" "blocked, "
n=$(sql "SELECT COUNT(*) FROM Users WHERE password_hash NOT LIKE '\$argon2id\$%'"); is "$n" 0 "Passwords not hashed with Argon2id" "count "

echo "--- STOLEN DISK, DUMP OR BACKUP ---"
n=$(sql "SELECT COUNT(*) FROM information_schema.INNODB_TABLESPACES WHERE NAME LIKE 'car_dealership_db/%' AND ENCRYPTION='Y'"); is "$n" 7 "Encrypted tables (of 7)" ""
sql "FLUSH TABLES"; ! grep -qa Perodua /var/lib/mysql/car_dealership_db/Vehicles.ibd; ok "Search raw table file for the word Perodua" "not found" $?
n=$(sql "SELECT COUNT(*) FROM Customers WHERE phone REGEXP '^[0-9 +-]+$' OR email LIKE '%@%'"); is "$n" 0 "Customer phone or email readable in a dump" "count "
php -r 'require "/var/www/cdms/src/bootstrap.php"; $c=base64_decode(encrypt_field("012","Customers.phone")); $c[30]=chr(ord($c[30])^1);
  try { decrypt_field(base64_encode($c),"Customers.phone"); exit(1);} catch (RuntimeException) { exit(0);}'; ok "Edited ciphertext is decrypted" "rejected by GCM tag" $?
/var/www/cdms/scripts/backup.sh >/dev/null; b=$(ls -t /var/backups/cdms/*.enc | head -1); cp "$b" "$T/b.enc"; cp "$b.hmac" "$T/b.enc.hmac"; printf X >> "$T/b.enc"
o=$(/var/www/cdms/scripts/restore.sh "$T/b.enc"); grep -q REFUSED <<<"$o"; ok "Restore an altered backup file" "refused" $?
echo; echo "$pass passed, $bad failed"; [[ $bad -eq 0 ]]
