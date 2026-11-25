# Deployment Guide

## 1. Server Requirements

| Item | Minimum |
|---|---|
| OS | Ubuntu 22.04 LTS / Debian 11 / AlmaLinux 8 |
| PHP | 8.2 with pdo_mysql, mbstring, openssl, sodium, json, gd, [intl recommended] |
| MySQL | 8.0+ or MariaDB 10.6+ |
| Web server | Nginx 1.22+ or Apache 2.4+ with mod_rewrite |
| Composer | 2.x |
| Disk | ≥ 10 GB (for logs, uploads, telemetry) |
| RAM | ≥ 512 MB (1 GB recommended) |

---

## 2. Fresh Installation

### 2a. Clone the repository

```bash
cd /var/www
git clone <repo-url> wms
cd wms
```

### 2b. Install PHP dependencies

```bash
composer install --no-dev --optimize-autoloader
```

### 2c. Create directories and set permissions

```bash
mkdir -p storage/logs storage/uploads storage/tenants
chmod -R 775 storage
chown -R www-data:www-data storage
```

### 2d. Create the database

```sql
CREATE DATABASE wms
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER 'wms'@'localhost' IDENTIFIED BY 'STRONG_PASSWORD_HERE';
GRANT ALL PRIVILEGES ON wms.* TO 'wms'@'localhost';
FLUSH PRIVILEGES;
```

### 2e. Run the installer

Navigate to `http://your-domain.com/install.php` and follow the 6-step wizard.

**After completion:**
```bash
grep '^INSTALLER_LOCKED=' .env   # installer should have written true
rm public/install.php   # mandatory security step
```

If an existing installation redirects to `install.php` and shows “Already installed,” add `INSTALLER_LOCKED=true` to its `.env` and reload the site. The installer writes this setting for new installations.

---

## 3. Nginx Configuration

```nginx
server {
    listen 80;
    server_name wms.yourdomain.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name wms.yourdomain.com;

    root /var/www/wms/public;
    index index.php;

    # SSL — [VERIFY] certificate paths for your setup
    ssl_certificate     /etc/letsencrypt/live/wms.yourdomain.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/wms.yourdomain.com/privkey.pem;
    ssl_protocols       TLSv1.2 TLSv1.3;

    # Deny direct access to everything except public/
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param PHP_VALUE "upload_max_filesize=10M \n post_max_size=10M";
    }

    # Block access to sensitive files
    location ~ /\.(env|git|htaccess) { deny all; }
    location ~ ^/(app|bootstrap|config|database|lang|routes|storage|tests|vendor)/ { deny all; }

    # Cache static assets
    location ~* \.(css|js|png|jpg|svg|woff2)$ {
        expires 30d;
        add_header Cache-Control "public, immutable";
    }
}
```

---

## 4. Apache Configuration (`.htaccess`)

The `public/.htaccess` is included in the repository. Ensure `AllowOverride All` is set in your virtual host and `mod_rewrite` is enabled:

```bash
a2enmod rewrite
systemctl restart apache2
```

---

## 5. Cron Job

```cron
# Add to www-data's crontab: crontab -u www-data -e
* * * * * php /var/www/wms/bin/cron.php all >> /var/log/wms-cron.log 2>&1
```

Rotate logs to prevent unbounded growth:

```
# /etc/logrotate.d/wms
/var/log/wms-cron.log {
    daily
    rotate 14
    compress
    missingok
    notifempty
}
```

---

## 6. Queue / Webhook Delivery

Webhooks and notifications are processed synchronously by the cron runner (every minute). For high-volume deployments, run the jobs on shorter intervals:

```cron
# Notifications and webhooks every 30 seconds (two cron entries)
* * * * *              php /var/www/wms/bin/cron.php notifications
* * * * * sleep 30 &&  php /var/www/wms/bin/cron.php notifications
```

---

## 7. PHP-FPM Tuning

```ini
; /etc/php/8.2/fpm/pool.d/wms.conf
[wms]
user  = www-data
group = www-data
listen = /var/run/php/php8.2-fpm-wms.sock

pm                   = dynamic
pm.max_children      = 20
pm.start_servers     = 5
pm.min_spare_servers = 2
pm.max_spare_servers = 8
pm.max_requests      = 500

php_admin_value[upload_max_filesize] = 10M
php_admin_value[post_max_size]       = 12M
php_admin_value[memory_limit]        = 256M
php_admin_value[max_execution_time]  = 60
```

---

## 8. Test Database Setup

For the PHPUnit feature tests:

```sql
CREATE DATABASE wms_test
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

GRANT ALL ON wms_test.* TO 'wms'@'localhost';
```

Then apply the schema:

```bash
mysql -u wms -p wms_test < database/schema.sql
```

Run tests:

```bash
vendor/bin/phpunit
```

---

## 9. Updating

```bash
cd /var/www/wms
git pull origin main
composer install --no-dev --optimize-autoloader

# If schema changed, apply new migrations:
php bin/cron.php    # or run MigrationRunner directly
```

---

## 10. Backups

```bash
# Daily DB backup example
mysqldump -u wms -p wms | gzip > /backups/wms-$(date +%Y%m%d).sql.gz

# Storage backups
rsync -az /var/www/wms/storage /backups/wms-storage/
```

[VERIFY] your backup retention policy with the data controller before deploying.

---

## 11. Security Hardening Checklist

- [ ] Delete `public/install.php` after setup
- [ ] Set `APP_ENV=production` in `.env`
- [ ] Rotate `APP_KEY` and `SECRETS_KEY` from installer defaults
- [ ] Set a strong `CRON_SECRET` in `.env`
- [ ] Ensure `storage/` is not publicly accessible
- [ ] Enable HTTPS and HSTS
- [ ] Set `session.cookie_secure = 1` and `session.cookie_httponly = 1` in `php.ini`
- [ ] Review file permissions: `storage/` should be 775, everything else 644/755
- [ ] Configure MySQL `bind-address` to localhost unless remote access is needed
- [ ] Enable MySQL slow query log and monitor for N+1 queries
- [ ] Set up fail2ban or similar for SSH and web
- [ ] Ensure KRA eTIMS private key (`kra_etims_private_key_path`) has `600` permissions and is outside web root
