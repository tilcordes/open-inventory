<?php

/*
 * Colour scheme chosen by each user: "system" (follow the device), "light" or "dark".
 */

return [
    'sqlite' => [
        "ALTER TABLE users ADD COLUMN theme VARCHAR(10) NOT NULL DEFAULT 'system'",
    ],
    'mysql' => [
        "ALTER TABLE users ADD COLUMN theme VARCHAR(10) NOT NULL DEFAULT 'system' AFTER session_version",
    ],
];
