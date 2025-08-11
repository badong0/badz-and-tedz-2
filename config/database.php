<?php
/**
 * File: /badz-tedz-payroll/config/database.php
 * Database Configuration and Connection Class
 * Badz/Tedz Payroll System - Phase 1
 */

class Database {
    // Database configuration
    private $host = 'localhost';
    private $port = '5432';
    private $dbname = 'badz-and-tedz-1';
    private $username = 'postgres';
    private $password = 'Steph&zsa04';
    private $charset = 'utf8';
    
    // Connection instance
    private $pdo;
    private static $instance = null;
    
    /**
     * Private constructor for singleton pattern
     */
    private function __construct() {
        $this->connect();
    }
    
    /**
     * Get singleton instance
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Establish database connection
     */
    private function connect() {
        try {
            $dsn = "pgsql:host={$this->host};port={$this->port};dbname={$this->dbname};options='--client_encoding={$this->charset}'";
            
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_PERSISTENT => false,
                PDO::ATTR_TIMEOUT => 30
            ];
            
            $this->pdo = new PDO($dsn, $this->username, $this->password, $options);
            
            // Log successful connection
            $this->logSystemEvent(null, 'database_connection', 'system', null, [], ['status' => 'connected'], 'Database connection established');
            
        } catch (PDOException $e) {
            // Log connection error
            error_log("Database Connection Error: " . $e->getMessage());
            
            // Show user-friendly error in development
            if ($this->isDevelopmentMode()) {
                die("Database Connection Failed: " . $e->getMessage());
            } else {
                die("Database connection failed. Please contact system administrator.");
            }
        }
    }
    
    /**
     * Get PDO connection
     */
    public function getConnection() {
        return $this->pdo;
    }
    
    /**
     * Execute a prepared statement
     */
    public function execute($sql, $params = []) {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            error_log("Database Query Error: " . $e->getMessage() . " | SQL: " . $sql);
            throw new Exception("Database query failed: " . $e->getMessage());
        }
    }
    
    /**
     * Fetch single row
     */
    public function fetchOne($sql, $params = []) {
        $stmt = $this->execute($sql, $params);
        return $stmt->fetch();
    }
    
    /**
     * Fetch multiple rows
     */
    public function fetchAll($sql, $params = []) {
        $stmt = $this->execute($sql, $params);
        return $stmt->fetchAll();
    }
    
    /**
     * Get last inserted ID
     */
    public function getLastInsertId($sequence = null) {
        return $this->pdo->lastInsertId($sequence);
    }
    
    /**
     * Begin transaction
     */
    public function beginTransaction() {
        return $this->pdo->beginTransaction();
    }
    
    /**
     * Commit transaction
     */
    public function commit() {
        return $this->pdo->commit();
    }
    
    /**
     * Rollback transaction
     */
    public function rollback() {
        return $this->pdo->rollback();
    }
    
    /**
     * Check if in transaction
     */
    public function inTransaction() {
        return $this->pdo->inTransaction();
    }
    
    /**
     * Test database connection
     */
    public function testConnection() {
        try {
            $result = $this->fetchOne("SELECT 1 as test, NOW() as current_time");
            return [
                'success' => true,
                'message' => 'Database connection successful',
                'server_time' => $result['current_time']
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Database connection failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Initialize database with schema
     */
    public function initializeDatabase() {
        try {
            // Read and execute schema file
            $schemaFile = __DIR__ . '/../docs/database_schema.sql';
            
            if (!file_exists($schemaFile)) {
                throw new Exception("Database schema file not found: " . $schemaFile);
            }
            
            $schema = file_get_contents($schemaFile);
            
            // Split by semicolon and execute each statement
            $statements = array_filter(array_map('trim', explode(';', $schema)));
            
            $this->beginTransaction();
            
            foreach ($statements as $statement) {
                if (!empty($statement) && !str_starts_with(trim($statement), '--')) {
                    $this->pdo->exec($statement);
                }
            }
            
            $this->commit();
            
            return [
                'success' => true,
                'message' => 'Database schema initialized successfully'
            ];
            
        } catch (Exception $e) {
            if ($this->inTransaction()) {
                $this->rollback();
            }
            
            return [
                'success' => false,
                'message' => 'Database initialization failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Log system events to system_logs table
     */
    public function logSystemEvent($userId, $actionType, $tableName = null, $recordId = null, $oldValues = [], $newValues = [], $description = null) {
        try {
            $sql = "INSERT INTO system_logs (user_id, action_type, table_name, record_id, old_values, new_values, ip_address, user_agent, session_id, description) 
                    VALUES (:user_id, :action_type, :table_name, :record_id, :old_values, :new_values, :ip_address, :user_agent, :session_id, :description)";
            
            $params = [
                'user_id' => $userId,
                'action_type' => $actionType,
                'table_name' => $tableName,
                'record_id' => $recordId,
                'old_values' => !empty($oldValues) ? json_encode($oldValues) : null,
                'new_values' => !empty($newValues) ? json_encode($newValues) : null,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                'session_id' => session_id() ?: null,
                'description' => $description
            ];
            
            $this->execute($sql, $params);
            
        } catch (Exception $e) {
            // Don't throw exception for logging errors to prevent infinite loops
            error_log("System logging error: " . $e->getMessage());
        }
    }
    
    /**
     * Check if running in development mode
     */
    private function isDevelopmentMode() {
        return $_SERVER['SERVER_NAME'] === 'localhost' || 
               $_SERVER['SERVER_NAME'] === '127.0.0.1' ||
               str_contains($_SERVER['SERVER_NAME'], '.local');
    }
    
    /**
     * Clean up expired sessions
     */
    public function cleanupExpiredSessions() {
        try {
            $sql = "DELETE FROM user_sessions WHERE expires_at < NOW() OR is_active = FALSE";
            $stmt = $this->execute($sql);
            
            $deletedCount = $stmt->rowCount();
            
            $this->logSystemEvent(null, 'session_cleanup', 'user_sessions', null, [], ['deleted_sessions' => $deletedCount], "Cleaned up {$deletedCount} expired sessions");
            
            return $deletedCount;
            
        } catch (Exception $e) {
            error_log("Session cleanup error: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Get database statistics
     */
    public function getDatabaseStats() {
        try {
            $stats = [];
            
            // Count records in main tables
            $tables = ['users', 'payslips', 'digital_signatures', 'hr_payroll_uploads', 'system_logs'];
            
            foreach ($tables as $table) {
                $result = $this->fetchOne("SELECT COUNT(*) as count FROM {$table}");
                $stats[$table] = $result['count'];
            }
            
            // Active sessions
            $result = $this->fetchOne("SELECT COUNT(*) as count FROM user_sessions WHERE is_active = TRUE AND expires_at > NOW()");
            $stats['active_sessions'] = $result['count'];
            
            return $stats;
            
        } catch (Exception $e) {
            error_log("Database stats error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Prevent cloning
     */
    private function __clone() {}
    
    /**
     * Prevent unserialization
     */
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }
}

// Global function to get database instance
function getDB() {
    return Database::getInstance();
}

// Global function for quick database operations
function dbFetchOne($sql, $params = []) {
    return getDB()->fetchOne($sql, $params);
}

function dbFetchAll($sql, $params = []) {
    return getDB()->fetchAll($sql, $params);
}

function dbExecute($sql, $params = []) {
    return getDB()->execute($sql, $params);
}

function logEvent($userId, $actionType, $tableName = null, $recordId = null, $oldValues = [], $newValues = [], $description = null) {
    return getDB()->logSystemEvent($userId, $actionType, $tableName, $recordId, $oldValues, $newValues, $description);
}
?>