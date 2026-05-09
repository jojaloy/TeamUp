<?php
/**
 * TeamUp – Database Configuration
 * Edit DB_HOST, DB_NAME, DB_USER, DB_PASS to match your XAMPP setup.
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'teamup_db');
define('DB_USER', 'root');
define('DB_PASS', '');          // XAMPP default: empty password
define('DB_CHARSET', 'utf8mb4');

/**
 * Returns a PDO connection (singleton-style).
 * Throws PDOException on failure.
 */
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // In production, log the error instead of displaying it
            die('<div style="font-family:sans-serif;padding:40px;color:#c0392b;">
                    <h2>⚠️ Database Connection Error</h2>
                    <p>Could not connect to MySQL. Please check your XAMPP settings in <code>config/db.php</code>.</p>
                    <pre>' . htmlspecialchars($e->getMessage()) . '</pre>
                 </div>');
        }
    }
    return $pdo;
}
