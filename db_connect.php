<?php
/**
 * Unified Database Connection Class
 * Optimized with singleton pattern and prepared statements
 */
class Database {
    private static $instance = null;
    private $connection;
    
    private $host = 'localhost';
    private $user = 'root';
    private $pass = '';
    private $name = 'digital';
    
    private function __construct() {
        $this->connection = new mysqli($this->host, $this->user, $this->pass, $this->name);
        
        if ($this->connection->connect_error) {
            error_log("DB Connection Error: " . $this->connection->connect_error);
            die("Database connection failed. Please try again later.");
        }
        
        $this->connection->set_charset("utf8mb4");
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->connection;
    }
    
    public function prepare($sql) {
        return $this->connection->prepare($sql);
    }
    
    public function realEscapeString($string) {
        return $this->connection->real_escape_string($string);
    }
    
    public function __destruct() {
        if ($this->connection) {
            $this->connection->close();
        }
    }
}

/**
 * Helper function for quick DB access
 */
function db() {
    return Database::getInstance()->getConnection();
}
?>