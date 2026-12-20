# Open Inventory

Open Inventory is a web application for the annual stock-taking of a company. Employees sign in on a phone, tablet or PC and count **one article at a time**. Several people can count simultaneously without counting anything twice. Administrators prepare the lists, set prices and export the finished inventory as PDF, OpenDocument, Excel or CSV.

- Runs on ordinary **shared web hosting** (PHP + SQLite or MySQL) or as a **Docker** container
- **No external dependencies**: no Composer packages, no JavaScript framework, no CDN
- Available in **English and German**, with **light and dark mode**
- Released under the **MIT license**

<p align="center">
  <img src="docs/screenshots/counting-light.png" alt="Counting screen in light mode" width="300">
  &nbsp;
  <img src="docs/screenshots/counting-dark.png" alt="Counting screen in dark mode" width="300">
</p>

![Inventory overview with progress and value per list](docs/screenshots/inventory-light.png)

## Features

**Counting**

- The start page shows the next article that needs to be counted – nothing else. When everything is counted, a "work is done" screen appears.
- Every article shown to a counter is reserved for a few minutes, so two people never count the same article. A quantity can only be stored once per article.
- Counters can limit themselves to one list (e.g. one storage location), skip articles for later, add articles that are missing from the list and correct their own recent counts.
- Decimal quantities (e.g. metres of pipe) with comma or point.

**Templates and inventories**

- *Templates* contain top-lists (article groups such as "HT drainage material" or "Copper press fittings", each with a storage location) and their articles (name, order number, unit, price, remark).
- Starting an inventory copies a template. Changes to the lists of an *inventory in progress* do not affect the template, and vice versa.
- Inventories are either *in progress* or *completed*. Completed inventories are locked, can be reopened if necessary and can be turned into a new template.
- Articles can be imported from CSV files (the CSV export of the application can be imported again).

**Prices**

- Prices can be edited per article or per list.
- Prices can be adopted from a previous inventory with a surcharge in percent and/or a fixed amount per unit – for a single list or the whole inventory. Articles are matched by their origin, order number or name.

**Exports**

- PDF in the classic paper form: numbered sheets per article group with the sum per sheet, followed by a summary page with the grand total, optionally with the company logo.
- OpenDocument spreadsheet (.ods) and Excel (.xlsx) with one sheet per list, formulas for totals and a summary sheet.
- CSV (UTF-8; German exports use semicolons and decimal commas).
- Templates can be exported as blank counting sheets.

<p align="center"><img src="docs/screenshots/pdf-export.png" alt="PDF export of an inventory" width="480"></p>

**Administration**

- User accounts are created by administrators. New users receive their credentials by e-mail and must choose their own password at the first sign-in.
- Fine-grained rights (see below); every right can be granted to every user.
- Company name, logo (optionally shown on PDF exports), language (for all users) and currency can be configured in the browser.
- Activity log of administrative changes.
- Light and dark mode: every user chooses *automatic* (follows the device), *light* or *dark*.

## Rights

Every signed-in user can count. Additional rights:

| Right | Allows |
| --- | --- |
| Manage templates | Create top-lists and articles in templates, import CSV files |
| View current inventories | See lists, progress and quantities of inventories in progress |
| View completed inventories | Open the archive of completed inventories |
| Manage inventories | Start inventories, change their lists and quantities, complete, reopen and delete them |
| Set prices | Edit prices, adopt prices from previous inventories |
| Export | Download PDF, ODS, Excel and CSV files (together with a matching view right) |
| Manage users | Create, edit and remove users who have no more rights than oneself |
| Change rights | Grant and revoke any right |
| Settings | Company name, logo, language, currency, activity log |

## Requirements

- PHP 8.2 or newer (8.4 recommended) with the extensions `pdo`, `pdo_sqlite` (or `pdo_mysql`), `mbstring`, `openssl` (for encrypted SMTP) and `zlib`. `gd` is optional and used to re-encode uploaded logos.
- A web server that can serve PHP: Apache with `mod_rewrite` (configuration files are included), nginx or similar.
- SQLite (no setup needed) or MySQL 5.7+/8 / MariaDB 10.4+.
- An SMTP server (or the PHP `mail()` function) for sending login credentials and password reset links.

## Installation

### Shared web hosting

1. Download the latest release (or the repository as ZIP) and upload all files, e.g. into a directory `inventory` on your web space.
2. **Recommended:** point the document root of your (sub)domain to the `public` directory. If your provider does not allow this, the included `.htaccess` files route all requests into `public` and block access to all other directories (this requires `mod_rewrite`).
3. Copy `config/config.example.php` to `config/config.php` and enter at least the public address (`app.url`) and your SMTP server. SQLite works without further configuration; for MySQL enter the database credentials.
4. Make sure the web server can write to the `storage` directory (usually permissions `750` or `770`, depending on your provider).
5. Open the address in your browser. The setup asks for a **setup key** – you find it in the file `storage/setup-key.txt` (download it via FTP). Then create the first administrator.

### Docker

```sh
cp .env.example .env        # enter address and SMTP server
docker compose up -d
docker compose logs app     # contains the setup key, alternatively:
docker compose exec -u www-data app php bin/console setup:key
```

The application is then available at http://localhost:8080. Data is stored in the volume `open-inventory-data`. For MariaDB use `docker compose -f docker-compose.mariadb.yml up -d`.

When running behind a reverse proxy that terminates TLS, set `OI_TRUSTED_PROXIES` to the proxy's address range so that secure cookies and client addresses are detected correctly.

### Own server (Apache or nginx)

Set the document root to `public`. Example for nginx with PHP-FPM:

```nginx
server {
    listen 443 ssl http2;
    server_name inventory.example.com;
    root /var/www/open-inventory/public;

    client_max_body_size 10m;

    location / {
        try_files $uri /index.php$is_args$args;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }

    location ~ \.php$ {
        return 404;
    }
}
```

PHP-FPM does not pass environment variables by default (`clear_env = yes`), so use `config/config.php` there.

## Configuration

All options are documented in [`config/config.example.php`](config/config.example.php). Every option can also be set through an environment variable (`OI_APP_URL`, `OI_DB_DRIVER`, `OI_MAIL_HOST`, …). For secrets, `<NAME>_FILE` may point to a file that contains the value (e.g. Docker secrets).

Settings that administrators change in the browser (company name, logo, language, currency) are stored in the database.

## Typical workflow

1. **Prepare a template:** *Templates → New template*, add lists (article group + storage location) and articles, or import a CSV file.
2. **Create users** for the employees who will count. They receive their credentials by e-mail.
3. **Start the inventory:** *Inventories → Start inventory*, choose the template and the stock-taking date.
4. **Count:** everybody opens the start page and enters quantities. Articles found in the warehouse that are not on the list can be added directly.
5. **Set prices:** *Prices* – adopt the prices of the last inventory with a surcharge, then fill in missing prices.
6. **Complete** the inventory and **export** it as PDF or spreadsheet.
7. Next year: turn the completed inventory into a new template or keep using the existing one.

### CSV import format

The first row must contain column titles. Recognised titles (English or German, case-insensitive):

| Content | Titles |
| --- | --- |
| Article name (required) | Item, Name, Article, Description, Gegenstand, Bezeichnung, Artikel |
| Article group / list | List, Article group, Category, Artikelgruppe, Warengruppe |
| Storage location | Location, Location/department, Lagerstelle, Lagerort, Abteilung |
| Order number | Order no., Article no., SKU, Bestell-Nr., Artikelnummer |
| Unit | Unit, Einheit, ME |
| Unit price | Price, Unit price, Preis, Einzelpreis |
| Remark | Note, Remark, Comment, Bemerkung |

Semicolons, commas and tabs are recognised as separators; UTF-8 and Windows-1252 encodings are supported. Rows without an article group are put into a list chosen in the import form.

## Command line

Administrators with shell access can use `bin/console`:

```sh
php bin/console migrate                                   # apply database migrations
php bin/console setup:key                                 # show the setup key
php bin/console user:create-admin --email=a@example.com --name="Ada"
php bin/console user:reset-password a@example.com         # new temporary password
php bin/console user:unlock                               # lift login lockouts
php bin/console mail:test a@example.com                   # check the e-mail settings
```

Run the commands as the web server user (e.g. `sudo -u www-data php bin/console …`) so that created files get the right owner.

## Updating and backups

- **Backup:** with SQLite, copy the `storage` directory (database and logo). With MySQL, back up the database (e.g. `mysqldump`) and `storage/uploads`.
- **Update:** replace all files except `config/config.php` and `storage`. Database changes are applied automatically on the next request (or with `php bin/console migrate`).

## Security

- Passwords are stored with bcrypt; sessions use strict, HTTP-only, SameSite cookies; all forms are protected against CSRF.
- Failed logins are rate limited per account and per IP address; password reset links are single-use and expire after 60 minutes.
- A strict Content Security Policy without inline scripts, plus other security headers, is sent with every response.
- Uploaded logos are validated (PNG/JPEG only) and re-encoded when GD is available.
- CSV exports are protected against formula injection.
- Links in e-mails always use the configured address, never the Host header of a request.

Please report vulnerabilities as described in [SECURITY.md](SECURITY.md).

## Development

```sh
php -S 127.0.0.1:8000 -t public public/index.php   # development server
php tests/run.php                                  # test suite (SQLite)
OI_TEST_DB_DRIVER=mysql OI_TEST_DB_NAME=oi_test OI_TEST_DB_USER=root OI_TEST_DB_PASSWORD=secret php tests/run.php
```

The MySQL variant drops all tables of the given test database before every test.

See [CONTRIBUTING.md](CONTRIBUTING.md) for the project structure and coding conventions.

## AI Disclosure

This project was built with assistance from **Claude Code**,
Anthropic's agentic coding tool (model: Claude Opus 5.5).

### How AI was used
- Most of the application code, tests and documentation were generated
  by Claude Code from my prompts and specifications.
- Requirements, architecture and design decisions were made by me.
- I reviewed, tested and adjusted the generated code before committing it.

### What this means for you
- Treat this code like any other third-party code and review it before
  using it in production.
- Commits created with Claude Code carry a `Co-Authored-By: Claude …`
  trailer, so AI-assisted changes are traceable:
  `git log --grep="Co-Authored-By: Claude"`

### Responsibility
I maintain this project and take full responsibility for its contents.
Please report problems via GitHub Issues.

## License

MIT – see [LICENSE](LICENSE).
