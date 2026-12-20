# Changelog

All notable changes to Open Inventory. Version numbers follow
[Semantic Versioning](https://semver.org): bug fixes raise the last number, new features the
middle one, and changes that need action when updating (or break compatibility) the first one.

## 1.0.0 (2026-12-20)

First public release.

- Counting screen with one article at a time: reservations so that nothing is counted twice, skipping, list filter, adding missing articles and correcting own counts.
- Templates with top-lists and articles; inventories are started from a template, completed inventories can become new templates.
- Inventories in progress and completed, reopening and deleting, CSV import into templates.
- Prices per article or per list, adoption from a previous inventory with a surcharge in percent and/or a fixed amount.
- Exports as PDF, ODS, XLSX and CSV, blank counting sheets for templates.
- User administration with fine-grained rights, credentials and password reset by e-mail.
- Settings for company name, logo (optionally on PDF exports), language (English, German) and currency, activity log.
- Light and dark mode, chosen by every user or following the device.
- Installation on shared webhosting with PHP 8.2 or newer (SQLite or MySQL/MariaDB), or with Docker.
