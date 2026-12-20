<?php

/*
 * Open Inventory configuration
 *
 * Copy this file to "config.php" in the same directory and adjust the values.
 * Every value can also be provided as an environment variable (shown in
 * brackets), which is the preferred way when running in Docker. Environment
 * variables take precedence over this file. For secrets, "<NAME>_FILE" may
 * point to a file containing the value (e.g. Docker secrets).
 */

return [
    'app' => [
        // Public URL of the installation, used for links in e-mails.
        // Example: 'https://inventory.example.com' or 'https://example.com/inventory' [OI_APP_URL]
        'url' => '',

        // Default language before an administrator chooses one: 'en' or 'de' [OI_LANGUAGE]
        'language' => 'en',

        // Time zone used to display dates and times [OI_TIMEZONE]
        'timezone' => 'Europe/Berlin',

        // Set to false if the web server cannot rewrite URLs (mod_rewrite missing).
        // URLs will then look like /index.php/inventories [OI_URL_REWRITE]
        'url_rewrite' => true,

        // URL path prefix when installed in a sub directory. Detected automatically
        // when left empty. Example: '/inventory' [OI_BASE_PATH]
        'base_path' => '',

        // IP addresses or CIDR ranges of reverse proxies whose X-Forwarded-For and
        // X-Forwarded-Proto headers are trusted. Comma separated in the environment
        // variable. Use '*' only if the application is not reachable directly. [OI_TRUSTED_PROXIES]
        'trusted_proxies' => [],

        // Shows error details in the browser. Never enable in production. [OI_DEBUG]
        'debug' => false,
    ],

    // Directory for the SQLite database, sessions, uploads and logs. Must be
    // writable by the web server and must not be publicly accessible. [OI_STORAGE_PATH]
    'storage_path' => dirname(__DIR__) . '/storage',

    'database' => [
        // 'sqlite' (no database server required) or 'mysql' (MySQL / MariaDB) [OI_DB_DRIVER]
        'driver' => 'sqlite',

        // SQLite: path of the database file. Defaults to <storage_path>/database/open-inventory.sqlite [OI_DB_PATH]
        'path' => '',

        // MySQL / MariaDB connection [OI_DB_HOST, OI_DB_PORT, OI_DB_NAME, OI_DB_USER, OI_DB_PASSWORD, OI_DB_SOCKET]
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'open_inventory',
        'user' => '',
        'password' => '',
        'socket' => '',
    ],

    'mail' => [
        // 'smtp' (recommended), 'sendmail' (PHP mail() function) or 'log'
        // ('log' writes messages including passwords to storage/logs/mail.log;
        // only use it for testing) [OI_MAIL_TRANSPORT]
        'transport' => 'smtp',

        // SMTP server [OI_MAIL_HOST, OI_MAIL_PORT]
        'host' => '',
        'port' => 587,

        // 'tls' (STARTTLS, usually port 587), 'ssl' (implicit TLS, usually port 465)
        // or 'none' [OI_MAIL_ENCRYPTION]
        'encryption' => 'tls',

        // SMTP credentials, leave empty if the server needs no authentication
        // [OI_MAIL_USERNAME, OI_MAIL_PASSWORD]
        'username' => '',
        'password' => '',

        // Sender of all e-mails [OI_MAIL_FROM_ADDRESS, OI_MAIL_FROM_NAME]
        'from_address' => '',
        'from_name' => 'Open Inventory',

        // Verify the server's TLS certificate. Only disable for internal servers
        // with self-signed certificates. [OI_MAIL_VERIFY_PEER]
        'verify_peer' => true,

        // Allow sending credentials over an unencrypted connection. [OI_MAIL_ALLOW_INSECURE_AUTH]
        'allow_insecure_auth' => false,

        // Connection timeout in seconds [OI_MAIL_TIMEOUT]
        'timeout' => 15,
    ],

    'security' => [
        // Users are logged out after this many seconds of inactivity [OI_SESSION_IDLE_TIMEOUT]
        'session_idle_timeout' => 7200,

        // Failed logins per e-mail address before a temporary lockout [OI_LOGIN_MAX_ATTEMPTS]
        'login_max_attempts' => 5,

        // Duration of the lockout in minutes [OI_LOGIN_LOCKOUT_MINUTES]
        'login_lockout_minutes' => 15,

        // Minimum password length [OI_PASSWORD_MIN_LENGTH]
        'password_min_length' => 10,

        // An article shown to a counter is reserved for this many minutes so that
        // nobody else counts it at the same time [OI_RESERVATION_MINUTES]
        'reservation_minutes' => 10,
    ],
];
