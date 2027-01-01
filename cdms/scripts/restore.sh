#!/usr/bin/env bash
# Usage: sudo restore.sh /var/backups/cdms/<file>.sql.gz.enc
# Refuses a file whose HMAC does not match, then replaces the current database.
set -euo pipefail
[[ $EUID -eq 0 && -f ${1:-} ]] || { echo "Usage: sudo $0 <backup file>"; exit 1; }
KEY=/etc/cdms/backup.key
# Keyed checksum. PHP reads the key file itself, so the key never appears in the process list.
hmac() { php -r 'echo hash_hmac_file("sha256", $argv[1], hash_file("sha256", $argv[2], true)), "\n";' "$1" "$KEY"; }
SUM=$(hmac "$1")
[[ $SUM == "$(cat "$1.hmac")" ]] || { echo "REFUSED: integrity check failed, the backup was altered."; exit 2; }
echo "Integrity check passed."
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$KEY" -in "$1" | gunzip | mysql
echo "Restored: $(basename "$1")"
