# Security policy

## Supported versions

Security fixes are provided for the latest release.

## Reporting a vulnerability

Please do **not** open a public issue for security problems. Use the private vulnerability reporting of GitHub ("Security" tab → "Report a vulnerability") and include:

- the affected version,
- a description of the problem and its impact,
- steps to reproduce.

You will receive an answer as soon as possible. Please give us reasonable time to publish a fix before disclosing the issue.

## Hardening checklist for operators

- Serve the application over HTTPS only.
- Point the document root to `public` whenever possible.
- Make sure `config/`, `storage/` and `src/` are not reachable from the web (the included `.htaccess` files block them on Apache).
- Keep `app.debug` disabled in production.
- Use the `log` mail transport for testing only – it writes passwords to `storage/logs/mail.log`.
- Back up the `storage` directory (or the MySQL database) regularly.
