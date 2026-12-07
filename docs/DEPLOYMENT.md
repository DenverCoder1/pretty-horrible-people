# Deploying Pretty Horrible People on a DigitalOcean Droplet

This guide assumes a new Ubuntu 26.04 LTS server and no existing deployment. Replace these placeholders everywhere; list them here once:

- `<domain>`: public DNS name, for example `play.example.com`
- `<droplet-ip>`: public IPv4 address of the Droplet
- `<user>`: the non-root deployment user
- `<your-public-ip>`: the administrator's public IP
- `<db-private-host>`, `<app-password>`, `<admin-password>`: database values

## 1. Prerequisites

You need a DigitalOcean account, a domain with DNS control, an SSH key, and a database choice. Option A, DigitalOcean Managed MySQL, is recommended. Option B runs MySQL on the Droplet and requires larger memory and operator-managed backups.

## 2. Create the Droplet

In the DigitalOcean control panel create an **Ubuntu 26.04 LTS** Droplet (`ubuntu-26-04-x64`) with your SSH key. Start at 1 vCPU / 1 GB with Managed MySQL, or 2 GB with local MySQL; confirm capacity by load testing. Put it in a region close to players and record its region and VPC. Confirm SSH works:

```bash
ssh <user>@<droplet-ip>
uname -a
```

## 3. DNS

Create an A record for `<domain>` pointing to `<droplet-ip>`. Add an AAAA record only if IPv6 is enabled. Confirm it with:

```bash
getent ahosts <domain>
```

## 4. Secure the server

Create a non-root sudo user if the image does not already provide one, then ensure your key works. In `/etc/ssh/sshd_config`, set `PermitRootLogin no`, `PasswordAuthentication no`, and validate/restart SSH:

```bash
sudo sshd -t
sudo systemctl restart ssh
sudo apt install -y ufw unattended-upgrades
sudo ufw allow 22/tcp
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw enable
sudo ufw status
```

Configure unattended security updates when prompted. Do not open ports 8080 or 3306. A DigitalOcean Cloud Firewall may enforce the same allow-list.

## 5. Install packages

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y apache2 php-fpm php-cli php-mysql php-curl php-mbstring php-xml \
  composer git unzip certbot python3-certbot-apache
php -v
php -m | grep -E 'pcntl|posix|pdo_mysql|curl|mbstring'
```

Each extension must be shown. PHP must be 8.4 or newer.

## 6. Enable Apache modules and PHP-FPM

```bash
sudo a2enmod proxy proxy_http proxy_fcgi setenvif rewrite headers ssl
sudo a2enconf php8.4-fpm
apache2ctl -M | grep mpm
```

The output must show `mpm_event`. Confirm PHP-FPM is active with `systemctl status php8.4-fpm`.

## 7. Deploy the code

```bash
sudo git clone <repository-url> /var/www/pyx
sudo chown -R <user>:<user> /var/www/pyx
cd /var/www/pyx
composer install --no-dev --optimize-autoloader
sudo chown -R root:www-data /var/www/pyx
sudo find /var/www/pyx -type d -exec chmod 750 {} \;
sudo find /var/www/pyx -type f -exec chmod 640 {} \;
sudo install -d -o www-data -g www-data -m 750 /var/www/pyx/storage/{decks,logs,run}
```

The web worker can read code but only write under `storage/`.

## 8. Database Setup on DigitalOcean

Choose exactly one option.

### Option A: DigitalOcean Managed MySQL (recommended)

1. In **Databases → Create Database**, choose MySQL 8.4, select the same region and VPC as the Droplet, and use a name such as `pyx-db`. A Basic single-node plan is a reasonable start but has no standby failover. Wait for "Available."
2. On **Network Access**, add the Droplet as the only trusted source. Do not add `0.0.0.0/0`.
3. On **Users & Databases**, create `pyx`.
4. In **Connection Details**, select private/VPC networking and record the host, port 25060, and `doadmin` password.
5. Download the CA certificate and install it:

```bash
scp ca-certificate.crt <user>@<droplet-ip>:~
ssh <user>@<droplet-ip>
sudo install -D -m 644 ~/ca-certificate.crt /etc/pyx/db-ca.crt
sudo apt install -y mysql-client
mysql -u doadmin -p -h <db-private-host> -P 25060 -D pyx \
  --ssl-mode=VERIFY_IDENTITY --ssl-ca=/etc/pyx/db-ca.crt
```

Successful output is a `mysql>` prompt. Create least-privilege accounts:

```sql
CREATE USER 'pyx_app'@'%' IDENTIFIED BY '<app-password>';
CREATE USER 'pyx_admin'@'%' IDENTIFIED BY '<admin-password>';
GRANT SELECT ON pyx.* TO 'pyx_app'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES
  ON pyx.* TO 'pyx_admin'@'%';
SHOW GRANTS FOR 'pyx_app'@'%';
SHOW GRANTS FOR 'pyx_admin'@'%';
```

Use these settings later:

```ini
DB_HOST=<db-private-host>
DB_PORT=25060
DB_NAME=pyx
DB_USER=pyx_app
DB_PASSWORD=<app-password>
DB_SSL_CA=/etc/pyx/db-ca.crt
DB_ADMIN_USER=pyx_admin
DB_ADMIN_PASSWORD=<admin-password>
```

Backups run daily with a limited retention and point-in-time recovery. Restoring creates a new cluster: add the Droplet as a trusted source, update `DB_HOST`, install/check the restored cluster's CA, verify both accounts, and restart the game server. Destroying a cluster destroys its backups, so keep periodic external exports:

```bash
mysqldump -u pyx_admin -p -h <db-private-host> -P 25060 \
  --ssl-mode=VERIFY_IDENTITY --ssl-ca=/etc/pyx/db-ca.crt \
  --single-transaction --no-tablespaces --set-gtid-purged=OFF \
  --result-file=pyx-export.sql pyx
```

### Option B: MySQL on the Droplet

```bash
sudo apt install -y mysql-server
sudo systemctl enable --now mysql
mysql --version
sudo mysql_secure_installation
sudo ss -ltnp | grep mysql
```

The version must be 8.4 and `ss` must show only loopback (`127.0.0.1` or `::1`). Create the schema and accounts with `sudo mysql`:

```sql
CREATE DATABASE pyx CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER 'pyx_app'@'localhost' IDENTIFIED BY '<app-password>';
CREATE USER 'pyx_admin'@'localhost' IDENTIFIED BY '<admin-password>';
GRANT SELECT ON pyx.* TO 'pyx_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES
  ON pyx.* TO 'pyx_admin'@'localhost';
SHOW GRANTS FOR 'pyx_app'@'localhost';
SHOW GRANTS FOR 'pyx_admin'@'localhost';
```

Set `DB_HOST=localhost`, `DB_PORT=3306`, `DB_SSL_CA=` and the two passwords above. Create encrypted local backups:

```bash
sudo install -d -m 700 /var/backups/pyx
sudo tee /etc/cron.d/pyx-backup >/dev/null <<'EOF'
30 3 * * * root umask 077; mysqldump --single-transaction --no-tablespaces --result-file=/var/backups/pyx/pyx-$(date +\%F).sql pyx
50 3 * * * root find /var/backups/pyx -name 'pyx-*.sql' -mtime +14 -delete
EOF
```

Also enable Droplet backups or copy dumps off-server. Test restoration monthly:

```bash
sudo mysql -e "CREATE DATABASE pyx_restore_test"
sudo sh -c 'mysql pyx_restore_test < /var/backups/pyx/pyx-<date>.sql'
sudo mysql -e "SELECT COUNT(*) FROM pyx_restore_test.white_cards"
sudo mysql -e "DROP DATABASE pyx_restore_test"
```

The count should match the original card table.

## 9. Configure

```bash
cd /var/www/pyx
cp .env.example .env.local
cp .env.admin.example .env.admin
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Edit `.env.local`: set `APP_URL=https://<domain>`, `ALLOWED_ORIGINS` to the same URL, `ADMIN_IPS=<your-public-ip>`, a strong `ADMIN_PASSWORD`, database values, and the generated `APP_SECRET`. Generate another secret for `ID_CODE_SALT`. Put migration and statistics write credentials in `.env.admin`. To replace the localized navbar brand, set `BRAND_TEXT` to one value (for example, `My Cards`) or a locale mapping (for example, `"en,My Cards;he,קלפים שלי"`); leave it empty to use the built-in translations. To use a custom navbar logo, copy it into the ignored `public/assets/branding/` directory and set `LOGO_PATH` to its public URL path (for example, `/assets/branding/logo.png`). Set `NAV_BRAND_MODE` to `text`, `logo`, or `both`; when empty, a configured logo is shown by itself and otherwise the text is shown. To show a navbar call to action, set both `CTA_TEXT` and an HTTP(S) `CTA_URL`; leave either empty to hide it.

```bash
sudo chown <user>:www-data .env.local
sudo chmod 640 .env.local
sudo chown <user>:<user> .env.admin
sudo chmod 600 .env.admin
stat -c '%U:%G %a %n' .env.local .env.admin
```

Neither file may be web-accessible.

## 10. Create tables and load cards

```bash
php bin/migrate.php
php bin/import-deck.php /path/to/base-deck.json --base --weight=100
mysql ... -D pyx -e "SELECT (SELECT COUNT(*) FROM black_cards) black_cards, (SELECT COUNT(*) FROM white_cards) white_cards"
```

Import additional decks similarly. A playable configuration needs at least 50 black and `20 × playerLimit` white cards. Skip imports only when the existing database is already populated.

## 11. Game and statistics daemons

```bash
sudo cp deploy/pyx.service /etc/systemd/system/pyx.service
sudo cp deploy/pyx-stats.service /etc/systemd/system/pyx-stats.service
sudo install -d -o www-data -g www-data -m 0770 /var/www/pyx/storage/stats
sudo systemctl daemon-reload
sudo systemctl enable --now pyx pyx-stats
sudo systemctl status pyx --no-pager
sudo systemctl status pyx-stats --no-pager
sudo ss -ltnp | grep 8080
sudo journalctl -u pyx -n 50 --no-pager
```

Port 8080 must listen only on `127.0.0.1`, and the game log must report loaded card counts. The statistics worker reads the local `storage/stats/` spool and writes it with the `.env.admin` database credentials. A database outage may delay statistics, but it must not interrupt the game daemon. Both automatic restarts should never require a manual step.

The service manager reads `.env.admin` as root and passes only its environment
values to the `www-data` worker, so the worker does not need direct filesystem
read access to that file. The admin dashboard uses the read-only `DB_USER`
account and never loads `.env.admin`.

## 12. Apache site

Edit `ServerName` in `deploy/apache-pyx.conf`, then:

```bash
sudo cp deploy/apache-pyx.conf /etc/apache2/sites-available/pyx.conf
sudo cp deploy/mpm-pyx.conf /etc/apache2/conf-available/mpm-pyx.conf
sudo a2enconf mpm-pyx
sudo a2ensite pyx
sudo a2dissite 000-default
sudo apache2ctl configtest
sudo systemctl restart apache2
curl -I http://<domain>/
```

The configuration test must say `Syntax OK`; the request must return the application rather than an Apache default page.

## 13. HTTPS

```bash
sudo certbot --apache -d <domain>
sudo certbot renew --dry-run
```

Inspect the generated SSL virtual host and ensure the `/ws` `ProxyPass` lines and upgrade argument remain present. A browser request to `https://<domain>/` must redirect or load with a valid certificate.

## 14. Verification checklist

- Home page loads over HTTPS and DevTools shows `/ws` returning **101**.
- Three browsers register, create a game, and complete a round; the statistics appear in the admin dashboard.
- A connected player survives 10 idle minutes.
- Refreshing mid-game restores the same seat.
- `/.env.local`, `/.env.admin`, `/src/`, `/storage/`, and `/composer.json` return 403/404, never source.
- The database is unavailable from the public internet; `pyx_app` cannot `INSERT`.
- A non-admin IP receives access denied; the configured IP can use admin actions.
- After `sudo reboot`, Apache, `pyx`, and `pyx-stats` work without manual steps.

## 15. Updating

First send a wall message. Back up the database, then:

```bash
cd /var/www/pyx
git pull --ff-only
composer install --no-dev --optimize-autoloader
php bin/migrate.php
sudo systemctl restart pyx pyx-stats
sudo systemctl reload php8.4-fpm
```

Static CSS and JavaScript URLs are versioned from their contents. The refreshed
HTML therefore points browsers and CDNs at the new assets automatically; do not
purge the CDN or ask players to hard-refresh after an update.

Restarting the game server ends all games and sessions. Never use Workerman's reload command.

## 16. Rollback

Check out the previous known Git tag, run the update dependency/migration steps again, and restart services. Restore a database export if a migration made incompatible schema/data changes.

## 17. Operations

- Daemon logs: `sudo journalctl -u pyx -f` and `storage/logs/workerman.log`
- Statistics worker logs: `sudo journalctl -u pyx-stats -f`
- Apache logs: `/var/log/apache2/pyx-error.log` and `pyx-access.log`
- PHP-FPM logs: `sudo journalctl -u php8.4-fpm -f`
- MySQL: `sudo journalctl -u mysql` or the managed cluster's Insights/Logs pages

Rotate local logs and retain the managed backups or tested off-server dumps. Keep encrypted, access-controlled copies of `.env.local` and `.env.admin`. Monitor disk, the `storage/stats/` queue size, memory, daemon restarts, HTTP 5xx, WebSocket latency, and database connectivity. Regularly run OS updates and `composer audit`.

## 18. Troubleshooting

| Symptom                             | Likely cause / check                                                                |
| ----------------------------------- | ----------------------------------------------------------------------------------- |
| `/ws` returns 503                   | `systemctl status pyx`; start the daemon                                            |
| `/ws` returns 404 or 400            | Enable proxy modules or confirm `upgrade=websocket`                                 |
| Closed during handshake             | `ALLOWED_ORIGINS` or `APP_SECRET` mismatch                                          |
| Regular disconnects                 | Apache timeout is shorter than heartbeat; use the supplied `timeout=120`            |
| Stops accepting connections         | `MaxRequestWorkers` too low; enable/load `mpm-pyx.conf`                             |
| Everyone/nobody is admin            | Check the real client IP, `TRUSTED_PROXIES`, and `RESTRICT_ADMIN_IPS` / `ADMIN_IPS` |
| PHP source downloads                | PHP-FPM Apache configuration is not enabled                                         |
| `could not find driver`             | Install `php-mysql` and restart PHP-FPM                                             |
| Database timeout                    | Wrong host/port or Droplet missing from trusted sources                             |
| `insecure transport` / SSL failure  | CA path wrong or unreadable; never disable verification                             |
| `Access denied for user`            | Wrong password, account host, or grants                                             |
| Registration returns `SERVER_ERROR` | Cards failed to load; inspect daemon logs                                           |
| Permission denied in logs           | Fix ownership of `storage/`                                                         |
