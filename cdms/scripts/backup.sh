#!/usr/bin/env bash
# Encrypted, integrity-protected backup. Run daily by cron; keeps 14 days.
set -euo pipefail
umask 077
DIR=/var/backups/cdms; KEY=/etc/cdms/backup.key
# Keyed checksum. PHP reads the key file itself, so the key never appears in the process list.
hmac() { php -r 'echo hash_hmac_file("sha256", $argv[1], hash_file("sha256", $argv[2], true)), "\n";' "$1" "$KEY"; }
OUT="$DIR/cdms_$(date +%Y%m%d_%H%M%S).sql.gz.enc"
mysqldump --defaults-extra-file=/etc/cdms/backup.cnf --single-transaction --routines --triggers \
  --no-tablespaces --set-gtid-purged=OFF --databases car_dealership_db \
  | gzip | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$KEY" -out "$OUT.part"
mv "$OUT.part" "$OUT"
hmac "$OUT" > "$OUT.hmac"
find "$DIR" -name 'cdms_*' -mtime +14 -delete
echo "Backup written: $OUT ($(stat -c %s "$OUT") bytes)"
