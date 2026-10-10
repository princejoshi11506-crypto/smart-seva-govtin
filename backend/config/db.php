<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Database Connection & Initialization Layer
 */

class Database {
    private static ?PDO $instance = null;

    public static function getConnection(): PDO {
        if (self::$instance === null) {
            $baseDbPath = __DIR__ . '/../database/smart_seva.db';
            $isServerless = getenv('VERCEL') || !empty($_ENV['VERCEL']) || strpos(__DIR__, '/var/task') !== false;

            // In serverless environments (e.g. Vercel), root filesystem is read-only.
            // Copy seed database to /tmp so SQLite can open, write, and create WAL logs.
            if ($isServerless) {
                $tmpDbPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'smart_seva.db';
                if (!file_exists($tmpDbPath) && file_exists($baseDbPath)) {
                    @copy($baseDbPath, $tmpDbPath);
                }
                $dbPath = file_exists($tmpDbPath) ? $tmpDbPath : $baseDbPath;
            } else {
                $dbPath = $baseDbPath;
            }

            $isNew = !file_exists($dbPath);

            try {
                self::$instance = new PDO("sqlite:" . $dbPath);
                self::$instance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                self::$instance->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                
                // Optimize SQLite for high concurrency in kiosk/counter environments
                try {
                    self::$instance->exec("PRAGMA journal_mode = WAL;");
                } catch (\Throwable $walEx) {
                    @self::$instance->exec("PRAGMA journal_mode = DELETE;");
                }
                @self::$instance->exec("PRAGMA synchronous = NORMAL;");
                @self::$instance->exec("PRAGMA foreign_keys = ON;");
                @self::$instance->exec("PRAGMA secure_delete = ON;");

                if ($isNew) {
                    require_once __DIR__ . '/../database/init_sqlite.php';
                    initializeDatabase(self::$instance);
                }

                // Execute schema migrations idempotently
                require_once __DIR__ . '/../database/migrate.php';
                runMigrations(self::$instance);
            } catch (PDOException $e) {
                http_response_code(500);
                echo json_encode([
                    'success' => false,
                    'error' => 'Database connection failed: ' . $e->getMessage()
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        return self::$instance;
    }
}
