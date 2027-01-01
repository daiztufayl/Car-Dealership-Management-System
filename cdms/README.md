# Car Dealership Management System

CCS6344 Database & Cloud Security, T2630, Assignment 1, Group 5.
PHP 8.3, Apache 2.4 and MySQL 8.0 on Ubuntu Server 24.04 LTS.

## Install

You need a fresh Ubuntu Server 24.04 virtual machine (2 CPUs, 4 GB RAM is enough) with internet access.
XAMPP will not work: it ships MariaDB, which has no MySQL keyring plugin, roles syntax or TLS setup used here.

```bash
sudo apt update && sudo apt install -y git
git clone <your repository URL> cdms
cd cdms
sudo bash deploy/setup.sh
```

The script prints two temporary passwords at the end. **Write them down: they are not stored.**
Each user must set a new password at first login.

> `setup.sh` resets the UFW firewall to: SSH, HTTP and HTTPS only. Use a new VM, not a server with other services.

### Update an installed system

After changing pages or design, run `sudo bash deploy/update.sh`. It replaces the page files and applies
`database/04_updates.sql`. Your data, passwords, keys and server settings stay as they are.

### Open the site from Windows

1. On the VM, find its address: `ip -4 addr`
2. On Windows, open Notepad **as administrator**, edit `C:\Windows\System32\drivers\etc\hosts` and add
   `<VM address> cardealership.test`
3. Browse to <https://cardealership.test>. The certificate comes from a private authority, so the browser warns
   until you copy `/etc/ssl/cdms/ca.pem` from the VM and import it into *Trusted Root Certification Authorities*.
   Remove it again after the assignment.

## Run the tests

Log in once as `admin` and once as `daniel` to set their passwords first.

```bash
cd /var/www/cdms
sudo ADMIN_PW='<admin password>' STAFF_PW='<daniel password>' tests/security_test.sh   # 26 checks
sudo php tests/sqli_demo.php             # unsafe query vs prepared statement
sudo scripts/backup.sh                   # encrypted backup
sudo scripts/restore.sh /var/backups/cdms/<file>.sql.gz.enc
```

`security_test.sh` adds one cancelled sale and some audit log entries, so take your screenshots before running it.

## Report screenshots

`sudo bash /var/www/cdms/tests/evidence.sh 5.4` prints the terminal output for Figure 5.4. Figures available:
2.3, 2.6, 5.1, 5.2, 5.4, 5.5 and 5.7. For Figure 5.8 use `security_test.sh`. The other figures are browser screenshots.

## Files

| Path | Contents |
| --- | --- |
| `database/01_schema.sql` | Tables, keys, constraints, sample vehicles |
| `database/02_security_objects.sql` | Audit triggers, sale transactions (stored procedures) |
| `database/03_accounts.sql` | MySQL roles, grants and accounts (passwords filled in by `setup.sh`) |
| `database/04_updates.sql` | Later changes: staff audit triggers, tighter audit log rights |
| `src/` | Database connection, login and sessions, encryption, page layout |
| `public/` | Pages; the only folder Apache serves |
| `deploy/` | Installer, Apache, MySQL and firewall settings |
| `scripts/` | Backup, restore, first accounts |
| `tests/` | Security tests |
| `docs/` | Diagrams and full-size screenshots |

## Where the secrets are

`setup.sh` generates every password and key on the server and stores them in `/etc/cdms/`, which only root and the
web server can read. Nothing secret is in this repository. Losing `/etc/cdms/config.php` makes customer phone numbers,
emails and addresses unreadable, and losing `/etc/cdms/backup.key` makes the backups unreadable, so keep a copy offline.

All people and vehicles in the sample data are fictional.
