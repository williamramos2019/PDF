<?php
class ApiController {
    private $db;
    
    public function __construct($database) {
        $this->db = $database;
    }
    
    public function handleRequest($method, $uri) {
        // Remove trailing slash
        $uri = rtrim($uri, '/');
        
        // Parse URI parts
        $parts = explode('/', trim($uri, '/'));
        
        // Check if it's an API request
        if (empty($parts[0]) || $parts[0] !== 'api') {
            $this->serveStaticFile($uri);
            return;
        }
        
        // Remove 'api' from parts
        array_shift($parts);
        
        try {
            switch ($parts[0] ?? '') {
                case 'dashboard':
                    $this->handleDashboard($method, array_slice($parts, 1));
                    break;
                case 'categories':
                    $this->handleCategories($method, array_slice($parts, 1));
                    break;
                case 'suppliers':
                    $this->handleSuppliers($method, array_slice($parts, 1));
                    break;
                case 'products':
                    $this->handleProducts($method, array_slice($parts, 1));
                    break;
                case 'rentals':
                    $this->handleRentals($method, array_slice($parts, 1));
                    break;
                case 'inventory':
                    $this->handleInventory($method, array_slice($parts, 1));
                    break;
                case 'reports':
                    $this->handleReports($method, array_slice($parts, 1));
                    break;
                default:
                    $this->sendResponse(404, ['message' => 'Endpoint not found']);
            }
        } catch (Exception $e) {
            $this->sendResponse(500, ['message' => 'Internal server error: ' . $e->getMessage()]);
        }
    }
    
    private function serveStaticFile($uri) {        
        // For root path, serve the React app
        if ($uri === '/' || $uri === '') {
            header('Content-Type: text/html');
            header('Access-Control-Allow-Origin: *');
            if (file_exists('./dist/public/index.html')) {
                readfile('./dist/public/index.html');
            } else {
                echo '<h1>Frontend not built. Run: npm run build</h1>';
            }
            return;
        }
        
        // For all other routes (SPA routing), serve the React app
        header('Content-Type: text/html'); 
        header('Access-Control-Allow-Origin: *');
        if (file_exists('./dist/public/index.html')) {
            readfile('./dist/public/index.html');
        } else {
            echo '<h1>Page not found</h1>';
        }
    }
    
    private function getMimeType($file) {
        $ext = pathinfo($file, PATHINFO_EXTENSION);
        $mimeTypes = [
            'html' => 'text/html',
            'css' => 'text/css',
            'js' => 'application/javascript',
            'json' => 'application/json',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
        ];
        return $mimeTypes[$ext] ?? 'application/octet-stream';
    }
    
    private function handleDashboard($method, $parts) {
        if ($method !== 'GET') {
            $this->sendResponse(405, ['message' => 'Method not allowed']);
            return;
        }
        
        switch ($parts[0] ?? '') {
            case 'stats':
                $this->getDashboardStats();
                break;
            case 'recent-rentals':
                $this->getRecentRentals();
                break;
            default:
                $this->sendResponse(404, ['message' => 'Dashboard endpoint not found']);
        }
    }
    
    private function getDashboardStats() {
        $database = new Database();
        $isPostgreSQL = !empty($_ENV['DATABASE_URL']);
        
        if ($isPostgreSQL) {
            $sql = "
                SELECT 
                    COUNT(CASE WHEN r.status = 'active' THEN 1 END) as activerentals,
                    COALESCE(SUM(CASE WHEN r.status = 'active' AND EXTRACT(MONTH FROM r.start_date) = EXTRACT(MONTH FROM CURRENT_DATE) THEN r.daily_rate * EXTRACT(DAY FROM (COALESCE(r.end_date, CURRENT_DATE) - r.start_date)) END), 0) as monthlyexpenses,
                    (SELECT COUNT(DISTINCT id) FROM products WHERE is_active = true) as stockitems,
                    (SELECT COUNT(*) FROM products WHERE current_stock <= min_stock AND is_active = true) as lowstockalerts
                FROM rentals r
            ";
        } else {
            $sql = "
                SELECT 
                    COUNT(CASE WHEN r.status = 'active' THEN 1 END) as activerentals,
                    COALESCE(SUM(CASE WHEN r.status = 'active' AND MONTH(r.start_date) = MONTH(NOW()) THEN r.daily_rate * DATEDIFF(COALESCE(r.end_date, NOW()), r.start_date) END), 0) as monthlyexpenses,
                    (SELECT COUNT(DISTINCT id) FROM products WHERE is_active = 1) as stockitems,
                    (SELECT COUNT(*) FROM products WHERE current_stock <= min_stock AND is_active = 1) as lowstockalerts
                FROM rentals r
            ";
        }
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Convert keys to camelCase for consistency
        $formattedStats = [
            'activeRentals' => (int)$stats['activerentals'],
            'monthlyExpenses' => (string)$stats['monthlyexpenses'],
            'stockItems' => (int)$stats['stockitems'],
            'lowStockAlerts' => (int)$stats['lowstockalerts']
        ];
        
        $this->sendResponse(200, $formattedStats);
    }
    
    private function getRecentRentals() {
        $stmt = $this->db->prepare("
            SELECT r.*, p.name as product_name, s.name as supplier_name
            FROM rentals r
            LEFT JOIN products p ON r.product_id = p.id
            LEFT JOIN suppliers s ON r.supplier_id = s.id
            ORDER BY r.created_at DESC
            LIMIT 10
        ");
        $stmt->execute();
        $rentals = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Add status calculations
        foreach ($rentals as &$rental) {
            $now = time();
            $endDate = strtotime($rental['end_date']);
            $timeDiff = $endDate - $now;
            $daysDiff = ceil($timeDiff / (60 * 60 * 24));
            
            if ($rental['status'] === 'active') {
                if ($now > $endDate) {
                    $rental['status'] = 'overdue';
                } elseif ($daysDiff <= 1) {
                    $rental['status'] = 'due_soon';
                }
            }
        }
        
        $this->sendResponse(200, $rentals);
    }
    
    private function handleCategories($method, $parts) {
        $id = $parts[0] ?? null;
        
        switch ($method) {
            case 'GET':
                if ($id) {
                    $this->getCategory($id);
                } else {
                    $this->getCategories();
                }
                break;
            case 'POST':
                $this->createCategory();
                break;
            case 'PUT':
                if ($id) {
                    $this->updateCategory($id);
                } else {
                    $this->sendResponse(400, ['message' => 'ID required']);
                }
                break;
            case 'DELETE':
                if ($id) {
                    $this->deleteCategory($id);
                } else {
                    $this->sendResponse(400, ['message' => 'ID required']);
                }
                break;
            default:
                $this->sendResponse(405, ['message' => 'Method not allowed']);
        }
    }
    
    private function getCategories() {
        $stmt = $this->db->prepare("SELECT * FROM categories ORDER BY name");
        $stmt->execute();
        $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $this->sendResponse(200, $categories);
    }
    
    private function getCategory($id) {
        $stmt = $this->db->prepare("SELECT * FROM categories WHERE id = :id");
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        $category = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($category) {
            $this->sendResponse(200, $category);
        } else {
            $this->sendResponse(404, ['message' => 'Category not found']);
        }
    }
    
    private function createCategory() {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (empty($data['name'])) {
            $this->sendResponse(400, ['message' => 'Name is required']);
            return;
        }
        
        $database = new Database();
        $id = $database->generateUUID();
        
        $stmt = $this->db->prepare("
            INSERT INTO categories (id, name, description, color) 
            VALUES (:id, :name, :description, :color)
        ");
        
        $stmt->bindParam(':id', $id);
        $stmt->bindParam(':name', $data['name']);
        $stmt->bindParam(':description', $data['description'] ?? '');
        $stmt->bindParam(':color', $data['color'] ?? '#3b82f6');
        
        if ($stmt->execute()) {
            $this->getCategory($id);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to create category']);
        }
    }
    
    private function updateCategory($id) {
        $data = json_decode(file_get_contents('php://input'), true);
        
        $fields = [];
        $params = [':id' => $id];
        
        if (isset($data['name'])) {
            $fields[] = "name = :name";
            $params[':name'] = $data['name'];
        }
        if (isset($data['description'])) {
            $fields[] = "description = :description";
            $params[':description'] = $data['description'];
        }
        if (isset($data['color'])) {
            $fields[] = "color = :color";
            $params[':color'] = $data['color'];
        }
        
        if (empty($fields)) {
            $this->sendResponse(400, ['message' => 'No fields to update']);
            return;
        }
        
        $sql = "UPDATE categories SET " . implode(', ', $fields) . " WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        
        if ($stmt->execute($params)) {
            $this->getCategory($id);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to update category']);
        }
    }
    
    private function deleteCategory($id) {
        $stmt = $this->db->prepare("DELETE FROM categories WHERE id = :id");
        $stmt->bindParam(':id', $id);
        
        if ($stmt->execute()) {
            $this->sendResponse(204, null);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to delete category']);
        }
    }
    
    private function handleSuppliers($method, $parts) {
        $id = $parts[0] ?? null;
        
        switch ($method) {
            case 'GET':
                if ($id) {
                    $this->getSupplier($id);
                } else {
                    $this->getSuppliers();
                }
                break;
            case 'POST':
                $this->createSupplier();
                break;
            case 'PUT':
                if ($id) {
                    $this->updateSupplier($id);
                } else {
                    $this->sendResponse(400, ['message' => 'ID required']);
                }
                break;
            case 'DELETE':
                if ($id) {
                    $this->deleteSupplier($id);
                } else {
                    $this->sendResponse(400, ['message' => 'ID required']);
                }
                break;
            default:
                $this->sendResponse(405, ['message' => 'Method not allowed']);
        }
    }
    
    private function getSuppliers() {
        $isPostgreSQL = !empty($_ENV['DATABASE_URL']);
        $activeValue = $isPostgreSQL ? 'true' : '1';
        
        $stmt = $this->db->prepare("SELECT * FROM suppliers WHERE is_active = $activeValue ORDER BY name");
        $stmt->execute();
        $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $this->sendResponse(200, $suppliers);
    }
    
    private function getSupplier($id) {
        $stmt = $this->db->prepare("SELECT * FROM suppliers WHERE id = :id");
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        $supplier = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($supplier) {
            $this->sendResponse(200, $supplier);
        } else {
            $this->sendResponse(404, ['message' => 'Supplier not found']);
        }
    }
    
    private function createSupplier() {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (empty($data['name'])) {
            $this->sendResponse(400, ['message' => 'Name is required']);
            return;
        }
        
        $stmt = $this->db->prepare("
            INSERT INTO suppliers (id, name, contact_person, email, phone, address, notes, is_active) 
            VALUES (UUID(), :name, :contact_person, :email, :phone, :address, :notes, :is_active)
        ");
        
        $stmt->bindParam(':name', $data['name']);
        $stmt->bindParam(':contact_person', $data['contactPerson'] ?? '');
        $stmt->bindParam(':email', $data['email'] ?? '');
        $stmt->bindParam(':phone', $data['phone'] ?? '');
        $stmt->bindParam(':address', $data['address'] ?? '');
        $stmt->bindParam(':notes', $data['notes'] ?? '');
        $stmt->bindParam(':is_active', $data['isActive'] ?? true, PDO::PARAM_BOOL);
        
        if ($stmt->execute()) {
            $id = $this->db->lastInsertId();
            $this->getSupplier($id);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to create supplier']);
        }
    }
    
    private function updateSupplier($id) {
        $data = json_decode(file_get_contents('php://input'), true);
        
        $fields = [];
        $params = [':id' => $id];
        
        foreach (['name', 'contact_person', 'email', 'phone', 'address', 'notes'] as $field) {
            if (isset($data[$field])) {
                $fields[] = "$field = :$field";
                $params[":$field"] = $data[$field];
            }
        }
        
        if (isset($data['isActive'])) {
            $fields[] = "is_active = :is_active";
            $params[':is_active'] = $data['isActive'];
        }
        
        if (empty($fields)) {
            $this->sendResponse(400, ['message' => 'No fields to update']);
            return;
        }
        
        $sql = "UPDATE suppliers SET " . implode(', ', $fields) . " WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        
        if ($stmt->execute($params)) {
            $this->getSupplier($id);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to update supplier']);
        }
    }
    
    private function deleteSupplier($id) {
        $stmt = $this->db->prepare("UPDATE suppliers SET is_active = 0 WHERE id = :id");
        $stmt->bindParam(':id', $id);
        
        if ($stmt->execute()) {
            $this->sendResponse(204, null);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to delete supplier']);
        }
    }
    
    private function handleProducts($method, $parts) {
        $id = $parts[0] ?? null;
        
        switch ($method) {
            case 'GET':
                if ($id) {
                    $this->getProduct($id);
                } else {
                    $this->getProducts();
                }
                break;
            case 'POST':
                $this->createProduct();
                break;
            case 'PUT':
                if ($id) {
                    $this->updateProduct($id);
                } else {
                    $this->sendResponse(400, ['message' => 'ID required']);
                }
                break;
            case 'DELETE':
                if ($id) {
                    $this->deleteProduct($id);
                } else {
                    $this->sendResponse(400, ['message' => 'ID required']);
                }
                break;
            default:
                $this->sendResponse(405, ['message' => 'Method not allowed']);
        }
    }
    
    private function getProducts() {
        $stmt = $this->db->prepare("
            SELECT p.*, c.name as category_name, c.color as category_color
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.is_active = 1
            ORDER BY p.name
        ");
        $stmt->execute();
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Format products with category object
        foreach ($products as &$product) {
            if ($product['category_name']) {
                $product['category'] = [
                    'id' => $product['category_id'],
                    'name' => $product['category_name'],
                    'color' => $product['category_color']
                ];
            }
            unset($product['category_name'], $product['category_color']);
        }
        
        $this->sendResponse(200, $products);
    }
    
    private function getProduct($id) {
        $stmt = $this->db->prepare("
            SELECT p.*, c.name as category_name, c.color as category_color
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.id = :id
        ");
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($product) {
            if ($product['category_name']) {
                $product['category'] = [
                    'id' => $product['category_id'],
                    'name' => $product['category_name'],
                    'color' => $product['category_color']
                ];
            }
            unset($product['category_name'], $product['category_color']);
            
            $this->sendResponse(200, $product);
        } else {
            $this->sendResponse(404, ['message' => 'Product not found']);
        }
    }
    
    private function createProduct() {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (empty($data['name'])) {
            $this->sendResponse(400, ['message' => 'Name is required']);
            return;
        }
        
        $stmt = $this->db->prepare("
            INSERT INTO products (id, name, description, model, serial_number, category_id, current_stock, min_stock, unit_cost, is_active) 
            VALUES (UUID(), :name, :description, :model, :serial_number, :category_id, :current_stock, :min_stock, :unit_cost, :is_active)
        ");
        
        $stmt->bindParam(':name', $data['name']);
        $stmt->bindParam(':description', $data['description'] ?? '');
        $stmt->bindParam(':model', $data['model'] ?? '');
        $stmt->bindParam(':serial_number', $data['serialNumber'] ?? '');
        $stmt->bindParam(':category_id', $data['categoryId'] ?? null);
        $stmt->bindParam(':current_stock', $data['currentStock'] ?? 0, PDO::PARAM_INT);
        $stmt->bindParam(':min_stock', $data['minStock'] ?? 0, PDO::PARAM_INT);
        $stmt->bindParam(':unit_cost', $data['unitCost'] ?? null);
        $stmt->bindParam(':is_active', $data['isActive'] ?? true, PDO::PARAM_BOOL);
        
        if ($stmt->execute()) {
            $id = $this->db->lastInsertId();
            $this->getProduct($id);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to create product']);
        }
    }
    
    private function updateProduct($id) {
        $data = json_decode(file_get_contents('php://input'), true);
        
        $fields = [];
        $params = [':id' => $id];
        
        $fieldMap = [
            'name' => 'name',
            'description' => 'description',
            'model' => 'model',
            'serialNumber' => 'serial_number',
            'categoryId' => 'category_id',
            'currentStock' => 'current_stock',
            'minStock' => 'min_stock',
            'unitCost' => 'unit_cost',
            'isActive' => 'is_active'
        ];
        
        foreach ($fieldMap as $jsonField => $dbField) {
            if (isset($data[$jsonField])) {
                $fields[] = "$dbField = :$dbField";
                $params[":$dbField"] = $data[$jsonField];
            }
        }
        
        if (empty($fields)) {
            $this->sendResponse(400, ['message' => 'No fields to update']);
            return;
        }
        
        $sql = "UPDATE products SET " . implode(', ', $fields) . " WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        
        if ($stmt->execute($params)) {
            $this->getProduct($id);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to update product']);
        }
    }
    
    private function deleteProduct($id) {
        $stmt = $this->db->prepare("UPDATE products SET is_active = 0 WHERE id = :id");
        $stmt->bindParam(':id', $id);
        
        if ($stmt->execute()) {
            $this->sendResponse(204, null);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to delete product']);
        }
    }
    
    private function handleRentals($method, $parts) {
        $id = $parts[0] ?? null;
        $action = $parts[1] ?? null;
        
        if ($id && $action === 'return' && $method === 'POST') {
            $this->returnRental($id);
            return;
        }
        
        switch ($method) {
            case 'GET':
                if ($id) {
                    $this->getRental($id);
                } else {
                    $this->getRentals();
                }
                break;
            case 'POST':
                $this->createRental();
                break;
            case 'PUT':
                if ($id) {
                    $this->updateRental($id);
                } else {
                    $this->sendResponse(400, ['message' => 'ID required']);
                }
                break;
            case 'DELETE':
                if ($id) {
                    $this->deleteRental($id);
                } else {
                    $this->sendResponse(400, ['message' => 'ID required']);
                }
                break;
            default:
                $this->sendResponse(405, ['message' => 'Method not allowed']);
        }
    }
    
    private function getRentals() {
        $stmt = $this->db->prepare("
            SELECT r.*, p.name as product_name, s.name as supplier_name
            FROM rentals r
            LEFT JOIN products p ON r.product_id = p.id
            LEFT JOIN suppliers s ON r.supplier_id = s.id
            ORDER BY r.created_at DESC
        ");
        $stmt->execute();
        $rentals = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Add status calculations and format
        foreach ($rentals as &$rental) {
            $this->formatRental($rental);
        }
        
        $this->sendResponse(200, $rentals);
    }
    
    private function getRental($id) {
        $stmt = $this->db->prepare("
            SELECT r.*, p.name as product_name, s.name as supplier_name
            FROM rentals r
            LEFT JOIN products p ON r.product_id = p.id
            LEFT JOIN suppliers s ON r.supplier_id = s.id
            WHERE r.id = :id
        ");
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        $rental = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($rental) {
            $this->formatRental($rental);
            $this->sendResponse(200, $rental);
        } else {
            $this->sendResponse(404, ['message' => 'Rental not found']);
        }
    }
    
    private function formatRental(&$rental) {
        $now = time();
        $endDate = strtotime($rental['end_date']);
        $timeDiff = $endDate - $now;
        $daysDiff = ceil($timeDiff / (60 * 60 * 24));
        
        if ($rental['status'] === 'active') {
            if ($now > $endDate) {
                $rental['status'] = 'overdue';
            } elseif ($daysDiff <= 1) {
                $rental['status'] = 'due_soon';
            }
        }
        
        if ($rental['product_name']) {
            $rental['product'] = [
                'id' => $rental['product_id'],
                'name' => $rental['product_name']
            ];
        }
        
        if ($rental['supplier_name']) {
            $rental['supplier'] = [
                'id' => $rental['supplier_id'],
                'name' => $rental['supplier_name']
            ];
        }
        
        unset($rental['product_name'], $rental['supplier_name']);
    }
    
    private function createRental() {
        $data = json_decode(file_get_contents('php://input'), true);
        
        $required = ['productId', 'supplierId', 'dailyRate', 'startDate', 'endDate'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                $this->sendResponse(400, ['message' => "$field is required"]);
                return;
            }
        }
        
        // Calculate total cost
        $startDate = strtotime($data['startDate']);
        $endDate = strtotime($data['endDate']);
        $days = ceil(($endDate - $startDate) / (60 * 60 * 24));
        $totalCost = $data['dailyRate'] * $days * ($data['quantity'] ?? 1);
        
        $stmt = $this->db->prepare("
            INSERT INTO rentals (id, product_id, supplier_id, quantity, daily_rate, start_date, end_date, total_cost, status, notes) 
            VALUES (UUID(), :product_id, :supplier_id, :quantity, :daily_rate, :start_date, :end_date, :total_cost, :status, :notes)
        ");
        
        $stmt->bindParam(':product_id', $data['productId']);
        $stmt->bindParam(':supplier_id', $data['supplierId']);
        $stmt->bindParam(':quantity', $data['quantity'] ?? 1, PDO::PARAM_INT);
        $stmt->bindParam(':daily_rate', $data['dailyRate']);
        $stmt->bindParam(':start_date', $data['startDate']);
        $stmt->bindParam(':end_date', $data['endDate']);
        $stmt->bindParam(':total_cost', $totalCost);
        $stmt->bindParam(':status', $data['status'] ?? 'active');
        $stmt->bindParam(':notes', $data['notes'] ?? '');
        
        if ($stmt->execute()) {
            $id = $this->db->lastInsertId();
            $this->getRental($id);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to create rental']);
        }
    }
    
    private function updateRental($id) {
        $data = json_decode(file_get_contents('php://input'), true);
        
        $fields = [];
        $params = [':id' => $id];
        
        $fieldMap = [
            'productId' => 'product_id',
            'supplierId' => 'supplier_id',
            'quantity' => 'quantity',
            'dailyRate' => 'daily_rate',
            'startDate' => 'start_date',
            'endDate' => 'end_date',
            'returnedDate' => 'returned_date',
            'totalCost' => 'total_cost',
            'status' => 'status',
            'notes' => 'notes'
        ];
        
        foreach ($fieldMap as $jsonField => $dbField) {
            if (isset($data[$jsonField])) {
                $fields[] = "$dbField = :$dbField";
                $params[":$dbField"] = $data[$jsonField];
            }
        }
        
        if (empty($fields)) {
            $this->sendResponse(400, ['message' => 'No fields to update']);
            return;
        }
        
        $sql = "UPDATE rentals SET " . implode(', ', $fields) . " WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        
        if ($stmt->execute($params)) {
            $this->getRental($id);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to update rental']);
        }
    }
    
    private function returnRental($id) {
        $stmt = $this->db->prepare("
            UPDATE rentals 
            SET status = 'returned', returned_date = NOW() 
            WHERE id = :id AND status = 'active'
        ");
        $stmt->bindParam(':id', $id);
        
        if ($stmt->execute()) {
            $this->getRental($id);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to return rental']);
        }
    }
    
    private function deleteRental($id) {
        $stmt = $this->db->prepare("DELETE FROM rentals WHERE id = :id");
        $stmt->bindParam(':id', $id);
        
        if ($stmt->execute()) {
            $this->sendResponse(204, null);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to delete rental']);
        }
    }
    
    private function handleInventory($method, $parts) {
        if ($parts[0] === 'movements') {
            switch ($method) {
                case 'GET':
                    $this->getInventoryMovements();
                    break;
                case 'POST':
                    $this->createInventoryMovement();
                    break;
                default:
                    $this->sendResponse(405, ['message' => 'Method not allowed']);
            }
        } else {
            $this->sendResponse(404, ['message' => 'Inventory endpoint not found']);
        }
    }
    
    private function getInventoryMovements() {
        $stmt = $this->db->prepare("
            SELECT im.*, p.name as product_name
            FROM inventory_movements im
            LEFT JOIN products p ON im.product_id = p.id
            ORDER BY im.created_at DESC
        ");
        $stmt->execute();
        $movements = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $this->sendResponse(200, $movements);
    }
    
    private function createInventoryMovement() {
        $data = json_decode(file_get_contents('php://input'), true);
        
        $required = ['productId', 'type', 'quantity'];
        foreach ($required as $field) {
            if (!isset($data[$field])) {
                $this->sendResponse(400, ['message' => "$field is required"]);
                return;
            }
        }
        
        $stmt = $this->db->prepare("
            INSERT INTO inventory_movements (id, product_id, type, quantity, reason, reference) 
            VALUES (UUID(), :product_id, :type, :quantity, :reason, :reference)
        ");
        
        $stmt->bindParam(':product_id', $data['productId']);
        $stmt->bindParam(':type', $data['type']);
        $stmt->bindParam(':quantity', $data['quantity'], PDO::PARAM_INT);
        $stmt->bindParam(':reason', $data['reason'] ?? '');
        $stmt->bindParam(':reference', $data['reference'] ?? '');
        
        if ($stmt->execute()) {
            // Update product stock
            $multiplier = ($data['type'] === 'in') ? 1 : -1;
            $stockChange = $data['quantity'] * $multiplier;
            
            $updateStmt = $this->db->prepare("
                UPDATE products 
                SET current_stock = current_stock + :stock_change 
                WHERE id = :product_id
            ");
            $updateStmt->bindParam(':stock_change', $stockChange, PDO::PARAM_INT);
            $updateStmt->bindParam(':product_id', $data['productId']);
            $updateStmt->execute();
            
            $this->sendResponse(201, ['message' => 'Movement created successfully']);
        } else {
            $this->sendResponse(500, ['message' => 'Failed to create movement']);
        }
    }
    
    private function handleReports($method, $parts) {
        if ($method !== 'GET') {
            $this->sendResponse(405, ['message' => 'Method not allowed']);
            return;
        }
        
        switch ($parts[0] ?? '') {
            case 'expenses':
                $this->getExpenseReport();
                break;
            case 'inventory':
                $this->getInventoryReport();
                break;
            default:
                $this->sendResponse(404, ['message' => 'Report endpoint not found']);
        }
    }
    
    private function getExpenseReport() {
        $period = $_GET['period'] ?? '6months';
        
        $stmt = $this->db->prepare("
            SELECT 
                DATE_FORMAT(start_date, '%Y-%m') as month,
                SUM(total_cost) as total_expense,
                COUNT(*) as rental_count
            FROM rentals 
            WHERE start_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
            GROUP BY DATE_FORMAT(start_date, '%Y-%m')
            ORDER BY month DESC
        ");
        $stmt->execute();
        $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $this->sendResponse(200, $expenses);
    }
    
    private function getInventoryReport() {
        $stmt = $this->db->prepare("
            SELECT 
                p.name,
                p.current_stock,
                p.min_stock,
                CASE 
                    WHEN p.current_stock <= p.min_stock THEN 'low'
                    WHEN p.current_stock = 0 THEN 'out'
                    ELSE 'ok'
                END as stock_status,
                COUNT(r.id) as active_rentals
            FROM products p
            LEFT JOIN rentals r ON p.id = r.product_id AND r.status = 'active'
            WHERE p.is_active = 1
            GROUP BY p.id, p.name, p.current_stock, p.min_stock
            ORDER BY p.name
        ");
        $stmt->execute();
        $inventory = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $this->sendResponse(200, $inventory);
    }
    
    private function sendResponse($statusCode, $data) {
        http_response_code($statusCode);
        
        if ($data !== null) {
            echo json_encode($data);
        }
    }
}
?>