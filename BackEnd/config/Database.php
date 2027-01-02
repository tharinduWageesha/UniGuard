<?php

class Database
{
    private $host = "localhost";
    private $port = "3306";
    private $db_name = "uniguard";
    private $username = "root";
    private $password = "";

    public $conn;

    public function __construct()
    {
        // 1. Optional server-only config file (gitignored — ideal for Alwaysdata)
        $localCfg = __DIR__ . DIRECTORY_SEPARATOR . 'db.local.php';
        if (is_file($localCfg)) {
            $cfg = require $localCfg;
            if (is_array($cfg)) {
                if (!empty($cfg['host']))     $this->host     = (string)$cfg['host'];
                if (!empty($cfg['port']))     $this->port     = (string)$cfg['port'];
                if (!empty($cfg['db_name']))  $this->db_name  = (string)$cfg['db_name'];
                if (isset($cfg['username']))  $this->username = (string)$cfg['username'];
                if (isset($cfg['password']))  $this->password = (string)$cfg['password'];
                return;
            }
        }

        // 2. Environment variables fallback (for Alwaysdata env vars, Docker, Render, etc.)
        if (getenv('DB_HOST') !== false && getenv('DB_HOST') !== '') $this->host     = getenv('DB_HOST');
        if (getenv('DB_PORT') !== false && getenv('DB_PORT') !== '') $this->port     = getenv('DB_PORT');
        if (getenv('DB_NAME') !== false && getenv('DB_NAME') !== '') $this->db_name  = getenv('DB_NAME');
        if (getenv('DB_USER') !== false && getenv('DB_USER') !== '') $this->username = getenv('DB_USER');
        if (getenv('DB_PASS') !== false)                             $this->password = getenv('DB_PASS');
    }

    public function connect()
    {
        $this->conn = null;

        try {
            $dsn = "mysql:host={$this->host};port={$this->port};dbname={$this->db_name};charset=utf8mb4";
            $this->conn = new PDO($dsn, $this->username, $this->password, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

            // Keep MySQL NOW() / CURDATE() aligned with Sri Lanka (Asia/Colombo, UTC+05:30)
            try {
                $this->conn->exec("SET time_zone = '+05:30'");
            } catch (Exception $tzEx) {
                // Ignore if restricted by host
            }
        } catch (PDOException $e) {
            error_log("UniGuard DB Connection Error: " . $e->getMessage());
        }

        return $this->conn;
    }
}
