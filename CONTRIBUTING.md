# Contributing

Thank you for helping to improve Open Inventory! Bug reports, translations and pull requests are welcome.

## Principles

- **No runtime dependencies.** The application must run on shared hosting by uploading the files. Please do not add Composer packages or external JavaScript/CSS.
- **Security first.** Escape every output in templates with `e()`, use prepared statements with `?` placeholders only, protect every state-changing request with POST and the CSRF token, and check permissions in the controller (see `src/Service/Access.php`).
- **Portable SQL.** Every query must work on SQLite and MySQL/MariaDB. Store timestamps in UTC as `Y-m-d H:i:s` strings created in PHP (`Support\Clock`), not with database functions.
- **PHP 8.2 compatibility.** Do not use language features of newer PHP versions.
- **No inline JavaScript or CSS** – the Content Security Policy forbids it.

## Project structure

```
public/          Web root: front controller, CSS, JavaScript
src/             Application code (namespace OpenInventory)
  Controller/    HTTP controllers, one action per route
  Repository/    Database access
  Service/       Business logic (counting, pricing, import, access rules)
  Export/        PDF, ODS, XLSX and CSV writers
  Mail/          SMTP client and mailer
  Http/          Request, response, router
  Support/       Small helpers
views/           PHP templates
lang/            Translations (en.php, de.php)
migrations/      Numbered database migrations (one statement list per driver)
config/          Example configuration
storage/         Runtime data (database, sessions, uploads, logs) – never public
bin/console      Command line tool
tests/           Test suite (php tests/run.php)
docker/          Files for the Docker image
docs/            Screenshots used in the README
```

Routes are defined in `src/Routes.php`. Templates and inventories share the list, item, price and export controllers; the route prefix (`/templates/{id}` or `/inventories/{id}`) decides which one is addressed.

## Database changes

Add a new file `migrations/NNNN_description.php` returning statements for `sqlite` and `mysql`. Never change a migration that has been released.

## Translations

Every user-visible text lives in `lang/en.php` and `lang/de.php`. Both files must contain the same keys and placeholders – the test suite checks this. To add a language, copy `lang/en.php`, translate it and register the language in `src/I18n.php`.

## Tests

```sh
php tests/run.php            # all tests
php tests/run.php Prices     # only tests whose name contains "Prices"
```

Please add tests for new behaviour. Pull requests are tested on PHP 8.2–8.5 with SQLite, MariaDB and MySQL.

## Releasing a new version

1. Set the new version in `src/App.php` (`App::VERSION`, [Semantic Versioning](https://semver.org/)).
2. Add a section `## x.y.z (YYYY-MM-DD)` at the top of `CHANGELOG.md` with a short list of the user-visible changes.
3. Commit with the message `open-inventory x.y.z: <summary>`, then create and push the tag:
   ```sh
   git tag -a vx.y.z -m "open-inventory x.y.z"
   git push origin main vx.y.z
   ```
4. The "Release" workflow checks that tag, `App::VERSION` and changelog match, runs the tests and publishes the GitHub release with the download archive (`open-inventory-x.y.z.zip` and its SHA-256 checksum).

## Commit messages

Use the imperative mood ("Add CSV import", "Fix rounding of totals") and describe *why* a change is needed when it is not obvious.
