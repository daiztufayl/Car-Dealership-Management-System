#!/usr/bin/env bash
# Updates the pages and database rules of an installed system. Data, passwords, keys and settings are not touched.
# Usage: sudo bash deploy/update.sh
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo "Run with sudo."; exit 1; }
SRC="$(cd "$(dirname "$0")/.." && pwd)"; APP=/var/www/cdms
[[ -e /etc/cdms/config.php && -d $APP ]] || { echo "Not installed yet. Run deploy/setup.sh first."; exit 1; }
for f in "$SRC"/public/*.php "$SRC"/src/*.php; do php -l "$f" >/dev/null || { echo "Error in $f, nothing changed."; exit 1; }; done
mysql < "$SRC/database/04_updates.sql"
cp -r "$SRC"/{public,src,scripts,tests} "$APP/"
chown -R root:root "$APP"; find "$APP" -type d -exec chmod 755 {} +; find "$APP" -type f -exec chmod 644 {} +
chmod 700 "$APP"/scripts/*.sh "$APP"/tests/*.sh
echo "Update finished. Refresh the browser with Ctrl+F5. Your data and passwords are unchanged."
