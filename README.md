# Lavadera 3.0 (vanilla PHP)

This folder contains separate customer and admin portals that use PHP sessions, MySQLi, and the existing Lavadera database. No Composer install or CodeIgniter runtime is needed.

## VPS deployment with Docker

The Docker setup runs PHP/Apache and MariaDB with Compose. The app listens only on `127.0.0.1:8085` by default, so put your VPS reverse proxy (such as Caddy or Nginx) in front of it for your domain and HTTPS. Apache serves only `client/` and `admin/`; the database dumps and ESP32 firmware are not copied into the web image. Visiting `/` redirects to `/client/`.

Before the first start, decide which database data to deploy. On the first startup of a **new empty database volume**, MariaDB imports `database/lavadera_db.sql` and then applies `database/laundry_booking_workflow.sql`. If you need the latest records from your current machine, make a fresh database export and use that as `database/lavadera_db.sql` before starting Docker. Keep private backups outside the web image. Initialization scripts run only once for a new volume; they do not overwrite or migrate an already-initialized database.

1. Install Docker Engine and the Docker Compose plugin on the VPS, then copy/clone this project there.
2. In the project directory, create and secure the server environment file:

   ```sh
   cp .env.example .env
   chmod 600 .env
   ```

   Edit `.env` and replace both database password placeholders with different long random values. Set `SENSOR_API_KEY` if the ESP32 will send telemetry; configure the same key in the device sketch. Never commit the real `.env` file.
3. Start the stack:

   ```sh
   docker compose up -d --build
   docker compose ps
   ```

4. Point your domain to the VPS and configure your host reverse proxy to send traffic to `127.0.0.1:8085`. For Caddy, the site block for `lavadera.shop` can be:

   ```caddyfile
   lavadera.shop {
       @root path /
       redir @root /client/ 302
       reverse_proxy 127.0.0.1:8085
   }
   ```

   Replace `lavadera.shop` if you use another domain. Caddy provisions HTTPS when DNS points to the VPS and ports 80/443 are reachable.
5. Open `https://lavadera.shop/client/` for customers and `https://lavadera.shop/admin/` for staff. If using the ESP32, point it to `https://lavadera.shop/client/api.php?action=telemetry`.

### phpMyAdmin (optional database administration)

Compose also runs phpMyAdmin on `127.0.0.1:8088` by default; it is not exposed directly to the internet. To make it available safely, add an A record for `pma` pointing to the VPS, then add a separate Caddy site protected by Basic Auth:

```caddyfile
pma.lavadera.shop {
    basic_auth {
        night <paste-the-hash-generated-by-caddy>
    }
    reverse_proxy 127.0.0.1:8088
}
```

Generate the Basic Auth hash on the VPS (use a unique strong password):

```sh
read -rsp 'phpMyAdmin password: ' PMA_PASS; echo
caddy hash-password --plaintext "$PMA_PASS"
unset PMA_PASS
```

Paste the resulting hash in the Caddyfile, validate and reload Caddy. Access phpMyAdmin at `https://pma.lavadera.shop/`; log in with server `db`, username `lavadera_app`, and the `DB_PASSWORD` from `.env`. Do not remove the localhost-only port binding or publish port 8088 publicly. If you choose a different subdomain or host port, update `PMA_ABSOLUTE_URI`, the DNS record, and Caddy upstream to match.

Useful operations:

```sh
docker compose logs -f app db
docker compose up -d --build
```

MariaDB data persists in the `database-data` Docker volume. Do not run `docker compose down -v` unless you intend to delete that database. Back up the database volume regularly and test restoring a backup before relying on the VPS. For schema updates after the initial import, back up first and apply the relevant SQL migration to the existing database deliberately.

## Local setup

1. Put this folder under the web server document root and start Apache and MySQL.
2. Create the `lavadera_db` database, then import `database/lavadera_db.sql` (skip this import if you already have the Lavadera database and its data).
3. Run `database/laundry_booking_workflow.sql` against that database to add the order queue, combined washer/dryer assignment, pickup/delivery, onsite weighing, booking requests, ratings and reviews, and order add-on fields required by the app. It also adds any missing cycle timing and telemetry columns.
4. By default, the app connects to MySQL at `127.0.0.1:3306` as `root` with an empty password. Set `LAVADERA_DB_HOST`, `LAVADERA_DB_PORT`, `LAVADERA_DB_NAME`, `LAVADERA_DB_USER`, and `LAVADERA_DB_PASSWORD` in the PHP/Apache environment to override these settings. Set `SENSOR_API_KEY` to enable authenticated ESP32 telemetry.
5. Open `/lavadera3.0/client/` for the public landing page. Customer sign-in and registration are available at `/lavadera3.0/client/login.php` and `/lavadera3.0/client/signup.php`. The admin portal opens at `/lavadera3.0/admin/` and redirects directly to `/lavadera3.0/admin/login.php`.

Wash, Dry and Fold is ₱190 per 7 kg for clothes and thin pillowcases, or ₱190 per 5 kg for blankets and bed covers. Wash and Dry uses ₱160 per the same package sizes. Partial packages round up to the next package (for example, 8 kg of clothes is charged as two 7 kg packages). Dry Only remains ₱25 per kg.

Bookings reserve a position in one machine's queue, balanced across machines by the shortest queue. A reservation does not change the machine status; staff starting a cycle changes it to In Use.

The admin and client DB configuration read the same connection settings and database. On shared hosting, set the database name to the exact database name assigned by the host (which may include an account prefix).

## Existing database

If you exported the database from XAMPP, import that export first, then run `database/laundry_booking_workflow.sql` once in phpMyAdmin on the imported database. Importing the same data does not add schema changes that were never applied in XAMPP; this migration adds the current booking, combined machine, review, and machine cycle fields.

The ESP32 sketch in `esp32/Machine1Vibration` posts telemetry to the `client/api.php?action=telemetry` endpoint. Before compiling, copy `esp32/Machine1Vibration/secrets.h.example` to `secrets.h` in the same folder, then enter the Wi-Fi name/password, server URL, and the same `SENSOR_API_KEY` configured on the PHP server. `secrets.h` is ignored by Git so device credentials stay local. For local XAMPP, use the server computer's LAN IP; a deployed host must accept direct ESP32 API requests.
