#!/usr/bin/env bash
# Default deny. Only SSH, HTTP (redirect) and HTTPS are reachable. MySQL is not.
set -euo pipefail
ufw --force reset >/dev/null
ufw default deny incoming
ufw default allow outgoing
ufw limit 22/tcp   comment 'SSH, rate limited'
ufw allow 80/tcp   comment 'HTTP redirect'
ufw allow 443/tcp  comment 'HTTPS'
ufw deny  3306/tcp comment 'MySQL never exposed'
ufw logging low
ufw --force enable
ufw status verbose
