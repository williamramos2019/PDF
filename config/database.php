<?php
// Database configuration for cPanel hosting
define('DB_HOST', $_ENV['DB_HOST'] ?? 'localhost');
define('DB_NAME', $_ENV['DB_NAME'] ?? 'rental_system');
define('DB_USER', $_ENV['DB_USER'] ?? 'root');
define('DB_PASS', $_ENV['DB_PASS'] ?? '');
define('DB_CHARSET', 'utf8mb4');

// For PostgreSQL (if using Replit database)
define('PG_HOST', $_ENV['PGHOST'] ?? 'localhost');
define('PG_PORT', $_ENV['PGPORT'] ?? '5432');
define('PG_NAME', $_ENV['PGDATABASE'] ?? 'rental_system');
define('PG_USER', $_ENV['PGUSER'] ?? 'postgres');
define('PG_PASS', $_ENV['PGPASSWORD'] ?? '');

// Database URL for Replit/Neon
define('DATABASE_URL', $_ENV['DATABASE_URL'] ?? '');
?>