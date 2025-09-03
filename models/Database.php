<?php
class Database {
    private $connection;
    private $host;
    private $db_name;
    private $username;
    private $password;
    private $port;
    private $isPostgreSQL = false;
    
    public function __construct() {
        // Check if DATABASE_URL is available (Replit/Neon)
        if (!empty($_ENV['DATABASE_URL'])) {
            $this->parseConnectionString($_ENV['DATABASE_URL']);
            $this->isPostgreSQL = true;
        } else {
            // Use MySQL for cPanel
            $this->host = DB_HOST;
            $this->db_name = DB_NAME;
            $this->username = DB_USER;
            $this->password = DB_PASS;
        }
    }
    
    private function parseConnectionString($url) {
        $parsed = parse_url($url);
        $this->host = $parsed['host'];
        $this->port = $parsed['port'] ?? 5432;
        $this->db_name = ltrim($parsed['path'], '/');
        $this->username = $parsed['user'];
        $this->password = $parsed['pass'];
    }
    
    public function getConnection() {
        $this->connection = null;
        
        try {
            if ($this->isPostgreSQL) {
                // PostgreSQL connection for Replit
                $dsn = "pgsql:host={$this->host};port={$this->port};dbname={$this->db_name}";
                $this->connection = new PDO($dsn, $this->username, $this->password);
            } else {
                // MySQL connection for cPanel
                $dsn = "mysql:host={$this->host};dbname={$this->db_name};charset=" . DB_CHARSET;
                $this->connection = new PDO($dsn, $this->username, $this->password);
            }
            
            $this->connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
        } catch(PDOException $exception) {
            echo "Connection error: " . $exception->getMessage();
        }
        
        return $this->connection;
    }
    
    public function generateUUID() {
        if ($this->isPostgreSQL) {
            $stmt = $this->connection->query("SELECT uuid_generate_v4() as uuid");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result['uuid'];
        } else {
            return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                mt_rand(0, 0xffff), mt_rand(0, 0xffff),
                mt_rand(0, 0xffff),
                mt_rand(0, 0x0fff) | 0x4000,
                mt_rand(0, 0x3fff) | 0x8000,
                mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
            );
        }
    }
    
    public function createTables() {
        try {
            if ($this->isPostgreSQL) {
                // PostgreSQL version
                $this->connection->exec("CREATE EXTENSION IF NOT EXISTS \"uuid-ossp\"");
                
                $sql = "
                CREATE TABLE IF NOT EXISTS categories (
                    id VARCHAR(36) PRIMARY KEY DEFAULT uuid_generate_v4(),
                    name TEXT NOT NULL,
                    description TEXT,
                    color VARCHAR(7) DEFAULT '#3b82f6',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );
                
                CREATE TABLE IF NOT EXISTS suppliers (
                    id VARCHAR(36) PRIMARY KEY DEFAULT uuid_generate_v4(),
                    name TEXT NOT NULL,
                    contact_person TEXT,
                    email TEXT,
                    phone TEXT,
                    address TEXT,
                    notes TEXT,
                    is_active BOOLEAN DEFAULT TRUE,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );
                
                CREATE TABLE IF NOT EXISTS products (
                    id VARCHAR(36) PRIMARY KEY DEFAULT uuid_generate_v4(),
                    name TEXT NOT NULL,
                    description TEXT,
                    model TEXT,
                    serial_number TEXT,
                    category_id VARCHAR(36) REFERENCES categories(id),
                    current_stock INTEGER DEFAULT 0,
                    min_stock INTEGER DEFAULT 0,
                    unit_cost DECIMAL(10,2),
                    is_active BOOLEAN DEFAULT TRUE,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );
                
                CREATE TABLE IF NOT EXISTS rentals (
                    id VARCHAR(36) PRIMARY KEY DEFAULT uuid_generate_v4(),
                    product_id VARCHAR(36) REFERENCES products(id),
                    supplier_id VARCHAR(36) REFERENCES suppliers(id),
                    quantity INTEGER DEFAULT 1,
                    daily_rate DECIMAL(10,2) NOT NULL,
                    start_date TIMESTAMP NOT NULL,
                    end_date TIMESTAMP NOT NULL,
                    returned_date TIMESTAMP NULL,
                    total_cost DECIMAL(10,2),
                    status VARCHAR(20) DEFAULT 'active',
                    notes TEXT,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );
                
                CREATE TABLE IF NOT EXISTS inventory_movements (
                    id VARCHAR(36) PRIMARY KEY DEFAULT uuid_generate_v4(),
                    product_id VARCHAR(36) REFERENCES products(id),
                    type VARCHAR(20) NOT NULL,
                    quantity INTEGER NOT NULL,
                    reason TEXT,
                    reference TEXT,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );";
            } else {
                // MySQL version
                $sql = "
                CREATE TABLE IF NOT EXISTS categories (
                    id VARCHAR(36) PRIMARY KEY,
                    name TEXT NOT NULL,
                    description TEXT,
                    color VARCHAR(7) DEFAULT '#3b82f6',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );
                
                CREATE TABLE IF NOT EXISTS suppliers (
                    id VARCHAR(36) PRIMARY KEY,
                    name TEXT NOT NULL,
                    contact_person TEXT,
                    email TEXT,
                    phone TEXT,
                    address TEXT,
                    notes TEXT,
                    is_active BOOLEAN DEFAULT TRUE,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );
                
                CREATE TABLE IF NOT EXISTS products (
                    id VARCHAR(36) PRIMARY KEY,
                    name TEXT NOT NULL,
                    description TEXT,
                    model TEXT,
                    serial_number TEXT,
                    category_id VARCHAR(36),
                    current_stock INT DEFAULT 0,
                    min_stock INT DEFAULT 0,
                    unit_cost DECIMAL(10,2),
                    is_active BOOLEAN DEFAULT TRUE,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (category_id) REFERENCES categories(id)
                );
                
                CREATE TABLE IF NOT EXISTS rentals (
                    id VARCHAR(36) PRIMARY KEY,
                    product_id VARCHAR(36),
                    supplier_id VARCHAR(36),
                    quantity INT DEFAULT 1,
                    daily_rate DECIMAL(10,2) NOT NULL,
                    start_date TIMESTAMP NOT NULL,
                    end_date TIMESTAMP NOT NULL,
                    returned_date TIMESTAMP NULL,
                    total_cost DECIMAL(10,2),
                    status VARCHAR(20) DEFAULT 'active',
                    notes TEXT,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (product_id) REFERENCES products(id),
                    FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
                );
                
                CREATE TABLE IF NOT EXISTS inventory_movements (
                    id VARCHAR(36) PRIMARY KEY,
                    product_id VARCHAR(36),
                    type VARCHAR(20) NOT NULL,
                    quantity INT NOT NULL,
                    reason TEXT,
                    reference TEXT,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (product_id) REFERENCES products(id)
                );";
            }
            
            $this->connection->exec($sql);
            return true;
        } catch(PDOException $exception) {
            echo "Error creating tables: " . $exception->getMessage();
            return false;
        }
    }
}
?>