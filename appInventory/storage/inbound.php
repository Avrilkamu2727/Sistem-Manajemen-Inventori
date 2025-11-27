<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Storage']);
require_once __DIR__ . '/../lib/pagination.php';
require_once __DIR__ . '/../lib/item_code_helper.php';
require_once __DIR__ . '/../lib/item_code_helper.php';

// Lightweight AJAX search for products by code or name
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'search_items') {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    $results = [];
    if ($q !== '') {
        try {
            // Prioritize exact match for code
            $exactCode = query('SELECT sku, name FROM items WHERE sku = ? LIMIT 1', [$q])->fetch();
            if ($exactCode) {
                $results[] = ['sku' => $exactCode['sku'], 'name' => $exactCode['name'], 'exact' => true];
            }
            
            // Then search by code or name (exclude exact match if already found)
            $like = '%' . $q . '%';
            $excludeSku = $exactCode ? $exactCode['sku'] : null;
            if ($excludeSku) {
                $rows = query('SELECT sku, name FROM items WHERE (sku LIKE ? OR name LIKE ?) AND sku != ? ORDER BY 
                    CASE WHEN sku LIKE ? THEN 1 ELSE 2 END, name LIMIT 11', 
                    [$like, $like, $excludeSku, $q . '%'])->fetchAll();
            } else {
                $rows = query('SELECT sku, name FROM items WHERE sku LIKE ? OR name LIKE ? ORDER BY 
                    CASE WHEN sku LIKE ? THEN 1 ELSE 2 END, name LIMIT 12', 
                    [$like, $like, $q . '%'])->fetchAll();
            }
            
            foreach ($rows as $r) {
                if (!isset($r['exact'])) {
                    $results[] = ['sku' => $r['sku'], 'name' => $r['name']];
                }
            }
        } catch (Throwable $e) {}
    }
    echo json_encode(['items' => $results]);
    exit;
}

// Handle form submission
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_incoming') {
    $product_code = trim($_POST['product_code'] ?? '');
    $supplier_name = trim($_POST['supplier'] ?? '');
    $category_name = trim($_POST['category'] ?? '');
    $unit_code = trim($_POST['unit'] ?? '');
    $date_str = trim($_POST['date'] ?? '');
    $expire_date = trim($_POST['expire_date'] ?? '');
    $amount = (int)($_POST['amount'] ?? 0);
    
    // Validate date is not in the past
    if ($date_str !== '') {
        $today = date('Y-m-d');
        // Parse date (accept both YYYY-MM-DD and dd/mm/YYYY format)
        $dateToCheck = $date_str;
        if (strpos($date_str, '/') !== false) {
            $parts = explode('/', $date_str);
            if (count($parts) === 3) {
                $dateToCheck = sprintf('%04d-%02d-%02d', (int)$parts[2], (int)$parts[1], (int)$parts[0]);
            }
        }
        if ($dateToCheck < $today) {
            $_SESSION['error'] = 'Date tidak boleh tanggal yang sudah lewat.';
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }
    }
    
    // Validate expire date is not in the past
    if ($expire_date !== '') {
        $today = date('Y-m-d');
        if ($expire_date < $today) {
            $_SESSION['error'] = 'Date tidak boleh tanggal yang sudah lewat.';
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }
    }
    
    if ($product_code && $supplier_name && $category_name && $unit_code && $date_str && $amount > 0) {
        try {
            // Parse date (accept both YYYY-MM-DD and dd/mm/YYYY format)
            if (strpos($date_str, '/') !== false) {
                $parts = explode('/', $date_str);
                $moved_at = count($parts) === 3 ? sprintf('%04d-%02d-%02d 00:00:00', (int)$parts[2], (int)$parts[1], (int)$parts[0]) : now();
            } else {
                $moved_at = $date_str . ' 00:00:00';
            }

            // Ensure supplier
            $s = query('SELECT id FROM suppliers WHERE name = ? LIMIT 1', [$supplier_name])->fetch();
            $supplier_id = $s ? (int)$s['id'] : 0;
            if (!$supplier_id) {
                query('INSERT INTO suppliers(name) VALUES(?)', [$supplier_name]);
                $supplier_id = (int)db()->lastInsertId();
            }

            // Ensure category
            $c = query('SELECT id FROM categories WHERE name = ? LIMIT 1', [$category_name])->fetch();
            $category_id = $c ? (int)$c['id'] : 0;
            if (!$category_id) {
                query('INSERT INTO categories(name) VALUES(?)', [$category_name]);
                $category_id = (int)db()->lastInsertId();
            }

            // Validate item code format if creating new item
            $i = query('SELECT id, sku, name FROM items WHERE sku = ? LIMIT 1', [$product_code])->fetch();
            if (!$i) {
                // Validate code format before creating new item
                $validation = validate_item_code($product_code, $category_name);
                if (!$validation['valid']) {
                    throw new Exception($validation['message']);
                }
            }
            
            // Ensure item by SKU
            if ($i) {
                $item_id = (int)$i['id'];
            } else {
                // Create minimal product using code as SKU and name
                query('INSERT INTO items(sku, name, category_id, supplier_id, unit, price, stock_min, expire_at) VALUES(?,?,?,?,?,?,?,?)', [
                    $product_code, $product_code, $category_id, $supplier_id, $unit_code, 0, 0, ($expire_date !== '' ? $expire_date : null)
                ]);
                $item_id = (int)db()->lastInsertId();
            }

            // Update expiry if provided
            if ($expire_date !== '') {
                query('UPDATE items SET expire_at = ? WHERE id = ?', [$expire_date, $item_id]);
            }

            // Movement IN
            $u = current_user();
            query('INSERT INTO item_movements(item_id, type, qty, ref_no, notes, supplier_id, moved_by, moved_at) VALUES(?,?,?,?,?,?,?,?)', [
                $item_id, 'IN', $amount, 'GR-' . date('Ymd-His'), 'Incoming via UI', $supplier_id, $u['id'] ?? null, $moved_at
            ]);

            $success_message = 'Data berhasil disimpan!';
        } catch (Throwable $e) {
            $error_message = $e->getMessage();
        }
    }
}

// Handle update incoming (edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_incoming') {
    $movement_id = (int)($_POST['movement_id'] ?? 0);
    $date_str = trim($_POST['edit_date'] ?? '');
    $amount = (int)($_POST['edit_amount'] ?? 0);
    $expire_date = trim($_POST['edit_expire_date'] ?? '');
    $supplier_name = trim($_POST['edit_supplier'] ?? '');
    $category_name = trim($_POST['edit_category'] ?? '');
    
    // Validate date is not in the past
    if ($date_str !== '') {
        $today = date('Y-m-d');
        // Parse date (accept both YYYY-MM-DD and dd/mm/YYYY format)
        $dateToCheck = $date_str;
        if (strpos($date_str, '/') !== false) {
            $parts = explode('/', $date_str);
            if (count($parts) === 3) {
                $dateToCheck = sprintf('%04d-%02d-%02d', (int)$parts[2], (int)$parts[1], (int)$parts[0]);
            }
        }
        if ($dateToCheck < $today) {
            $_SESSION['error'] = 'Date tidak boleh tanggal yang sudah lewat.';
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }
    }
    
    // Validate expire date is not in the past
    if ($expire_date !== '') {
        $today = date('Y-m-d');
        if ($expire_date < $today) {
            $_SESSION['error'] = 'Date tidak boleh tanggal yang sudah lewat.';
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }
    }
    $unit_code = trim($_POST['edit_unit'] ?? '');
    if ($movement_id && $date_str && $amount > 0) {
        try {
            // Parse date (accept both YYYY-MM-DD and dd/mm/YYYY format)
            if (strpos($date_str, '/') !== false) {
                $parts = explode('/', $date_str);
                $moved_at = count($parts) === 3 ? sprintf('%04d-%02d-%02d 00:00:00', (int)$parts[2], (int)$parts[1], (int)$parts[0]) : now();
            } else {
                $moved_at = $date_str . ' 00:00:00';
            }
            // Get item id
            $row = query('SELECT item_id FROM item_movements WHERE id = ? LIMIT 1', [$movement_id])->fetch();
            if ($row) {
                $item_id = (int)$row['item_id'];
                // Update movement
                // Resolve supplier id if provided
                $supplier_id = null;
                if ($supplier_name !== '') {
                    $s = query('SELECT id FROM suppliers WHERE name = ? LIMIT 1', [$supplier_name])->fetch();
                    if ($s) { $supplier_id = (int)$s['id']; } else { query('INSERT INTO suppliers(name) VALUES(?)', [$supplier_name]); $supplier_id = (int)db()->lastInsertId(); }
                }
                query('UPDATE item_movements SET qty = ?, moved_at = ?, supplier_id = COALESCE(?, supplier_id) WHERE id = ?', [$amount, $moved_at, $supplier_id, $movement_id]);
                // Update expiry if provided
                // Update category/unit if provided
                $catId = null;
                if ($category_name !== '') {
                    $c = query('SELECT id FROM categories WHERE name = ? LIMIT 1', [$category_name])->fetch();
                    if ($c) { $catId = (int)$c['id']; } else { query('INSERT INTO categories(name) VALUES(?)', [$category_name]); $catId = (int)db()->lastInsertId(); }
                }
                $updateItemSql = 'UPDATE items SET ';
                $updates = [];
                $params = [];
                if ($catId !== null) { $updates[] = 'category_id = ?'; $params[] = $catId; }
                if ($unit_code !== '') { $updates[] = 'unit = ?'; $params[] = $unit_code; }
                if ($expire_date !== '') { $updates[] = 'expire_at = ?'; $params[] = $expire_date; }
                if ($updates) {
                    $updateItemSql .= implode(', ', $updates) . ' WHERE id = ?';
                    $params[] = $item_id;
                    query($updateItemSql, $params);
                }
                $success_message = 'Data berhasil diperbarui!';
            }
        } catch (Throwable $e) {
            $success_message = 'Gagal memperbarui: ' . $e->getMessage();
        }
    }
}

// Sample data for demonstration

// Build list from DB (IN movements)
$sessionGoods = [];

// Load suppliers from DB; seed with current static list if empty
$suppliers = [];
try {
    $suppliers = query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll();
    if (!$suppliers) {
        $seed = ['Kios Amanah', 'Supplier ABC', 'Supplier XYZ', 'PT Maju Jaya'];
        foreach ($seed as $sname) {
            query('INSERT INTO suppliers(name) VALUES(?)', [$sname]);
        }
        $suppliers = query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll();
    }
} catch (Throwable $e) {
    // fallback to static list if DB not ready
    $suppliers = [
        ['id' => 0, 'name' => 'Kios Amanah'],
        ['id' => 0, 'name' => 'Supplier ABC'],
        ['id' => 0, 'name' => 'Supplier XYZ'],
        ['id' => 0, 'name' => 'PT Maju Jaya'],
    ];
}

// Load categories from DB; seed with extended list if empty and ensure mandatory categories exist
$categories = [];
try {
    $categories = query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
    $catSeed = [
        'Beverages & Juice',
        'Cleaning Material',
        'Dry Goods',
        'Dairy Product',
        'Frozen Meats',
        'Others',
        'Gas',
        'Kitchen Utensil',
        'General Supplies',
        'Stationery',
        'Maintenance'
    ];
    if (!$categories) {
        foreach ($catSeed as $cname) {
            query('INSERT INTO categories(name) VALUES(?)', [$cname]);
        }
        $categories = query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
    } else {
        // Ensure all required categories exist even if table already populated
        $existing = array_map(function($r){ return strtolower(trim($r['name'])); }, $categories);
        foreach ($catSeed as $cname) {
            if (!in_array(strtolower($cname), $existing)) {
                query('INSERT INTO categories(name) VALUES(?)', [$cname]);
            }
        }
        $categories = query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
    }
} catch (Throwable $e) {
    // fallback to static list if DB not ready
    $categories = [
        ['id' => 0, 'name' => 'Beverages & Juice'],
        ['id' => 0, 'name' => 'Cleaning Material'],
        ['id' => 0, 'name' => 'Dry Goods'],
        ['id' => 0, 'name' => 'Dairy Product'],
        ['id' => 0, 'name' => 'Frozen Meats'],
        ['id' => 0, 'name' => 'Others'],
        ['id' => 0, 'name' => 'Gas'],
        ['id' => 0, 'name' => 'Kitchen Utensil'],
        ['id' => 0, 'name' => 'General Supplies'],
        ['id' => 0, 'name' => 'Stationery'],
        ['id' => 0, 'name' => 'Maintenance'],
    ];
}

// Load units from DB; seed with current static list if empty
$units = [];
try {
    $units = query('SELECT id, code, name FROM units ORDER BY name')->fetchAll();
    if (!$units) {
        $unitSeed = [
            ['BTL','Bottle'],
            ['Pack','Pack'],
            ['Kg','Kilogram'],
            ['Pcs','Pieces'],
            ['LOP','LOP'],
            ['GEN','GEN'],
        ];
        foreach ($unitSeed as $u) {
            query('INSERT INTO units(code, name) VALUES(?,?)', [$u[0], $u[1]]);
        }
        $units = query('SELECT id, code, name FROM units ORDER BY name')->fetchAll();
    } else {
        // Ensure LOP and GEN exist even if units table already populated
        $existingCodes = array_map(function($r){ return strtoupper($r['code']); }, $units);
        if (!in_array('LOP', $existingCodes)) { query('INSERT INTO units(code, name) VALUES(?,?)', ['LOP','LOP']); }
        if (!in_array('GEN', $existingCodes)) { query('INSERT INTO units(code, name) VALUES(?,?)', ['GEN','GEN']); }
        $units = query('SELECT id, code, name FROM units ORDER BY name')->fetchAll();
    }
} catch (Throwable $e) {
    // fallback to static list if DB not ready
    $units = [
        ['id' => 0, 'code' => 'BTL', 'name' => 'Bottle'],
        ['id' => 0, 'code' => 'Pack', 'name' => 'Pack'],
        ['id' => 0, 'code' => 'Kg', 'name' => 'Kilogram'],
        ['id' => 0, 'code' => 'Pcs', 'name' => 'Pieces'],
        ['id' => 0, 'code' => 'LOP', 'name' => 'LOP'],
        ['id' => 0, 'code' => 'GEN', 'name' => 'GEN'],
    ];
}

// Get pagination parameters
$paginationParams = get_pagination_params();
$page = $paginationParams['page'];
$perPage = $paginationParams['per_page'];

// Search functionality
$search = $_GET['search'] ?? '';

$allIncomingGoods = [];
try {
    $whereClause = 'WHERE im.type = "IN"';
    $params = [];
    
    if ($search) {
        $whereClause .= ' AND (i.name LIKE ? OR i.sku LIKE ? OR s.name LIKE ? OR c.name LIKE ?)';
        $searchTerm = '%' . $search . '%';
        $params = [$searchTerm, $searchTerm, $searchTerm, $searchTerm];
    }
    
    // Get total count
    $countQuery = 'SELECT COUNT(*) AS c FROM item_movements im 
                   LEFT JOIN items i ON i.id = im.item_id 
                   LEFT JOIN suppliers s ON s.id = im.supplier_id 
                   LEFT JOIN categories c ON c.id = i.category_id 
                   ' . $whereClause;
    $totalItems = (int) query($countQuery, $params)->fetch()['c'];
    
    // Calculate pagination info
    $paginationInfo = calculate_pagination($totalItems, $page, $perPage);
    
    // Fetch items with pagination
    $rows = query(
        'SELECT im.id AS movement_id,
                i.sku AS code, i.name AS product, COALESCE(s.name, "-") AS supplier,
                COALESCE(c.name, "-") AS category, i.unit, 
                DATE_FORMAT(im.moved_at, "%d/%m/%Y") AS date,
                DATE_FORMAT(im.moved_at, "%Y-%m-%d") AS date_raw,
                DATE_FORMAT(i.expire_at, "%Y-%m-%d") AS expire_at,
                im.qty AS amount
         FROM item_movements im
         LEFT JOIN items i ON i.id = im.item_id
         LEFT JOIN suppliers s ON s.id = im.supplier_id
         LEFT JOIN categories c ON c.id = i.category_id
         ' . $whereClause . '
         ORDER BY im.moved_at DESC, im.id DESC
         LIMIT ? OFFSET ?',
        array_merge($params, [$perPage, $paginationInfo['offset']])
    )->fetchAll();
    
    foreach ($rows as $r) {
        $allIncomingGoods[] = [
            'movement_id' => (int)$r['movement_id'],
            'code' => $r['code'],
            'product' => $r['product'],
            'supplier' => $r['supplier'],
            'category' => $r['category'],
            'unit' => $r['unit'],
            'date' => $r['date'],
            'date_raw' => $r['date_raw'] ?? '',
            'expire_at' => $r['expire_at'] ?? '-',
            'amount' => (int)$r['amount'],
        ];
    }
    
    $filteredGoods = $allIncomingGoods;
} catch (Throwable $e) {
    // keep empty if DB not ready
    $filteredGoods = [];
    $totalItems = 0;
    $paginationInfo = calculate_pagination(0, $page, $perPage);
}

ob_start();
?>

<?php if ($error_message): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
    <i class="bi bi-exclamation-triangle me-2"></i><?= htmlspecialchars($error_message) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>
<?php if ($success_message): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($success_message) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<!-- Card 1 - Incoming Goods Actions -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold">Incoming Goods</h5>
            <div class="d-flex gap-2">
                <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addIncomingModal">
                    <i class="bi bi-plus-circle me-2"></i>Add Items
                </button>
                <div class="dropdown">
                    <button class="btn btn-success dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-printer me-2"></i>Print Goods Received
                    </button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="#" onclick="exportToPDF()">
                            <i class="bi bi-file-earmark-pdf me-2 text-danger"></i>Download PDF
                        </a></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Card 2 - Incoming Goods List -->
<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0 fw-bold">Incoming Goods List</h5>
        </div>
        
        <!-- Search Bar -->
        <div class="row mb-3">
            <div class="col-md-6">
                <div class="input-group">
                    <span class="input-group-text">
                        <i class="bi bi-search"></i>
                    </span>
                    <input type="text" class="form-control" id="searchInput" placeholder="Search by code, product, category, or supplier" value="<?= htmlspecialchars($search) ?>">
                </div>
            </div>
        </div>
        
        <!-- Table -->
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-primary">
                    <tr>
                        <th class="text-white fw-bold">Code</th>
                        <th class="text-white fw-bold">Product</th>
                        <th class="text-white fw-bold">Supplier</th>
                        <th class="text-white fw-bold">Category</th>
                        <th class="text-white fw-bold">Unit</th>
                        <th class="text-white fw-bold">Date</th>
                        <th class="text-white fw-bold">Expired</th>
                        <th class="text-white fw-bold">Amount</th>
                        <th class="text-white fw-bold">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($filteredGoods as $item): ?>
                    <tr>
                        <td class="fw-bold"><?= htmlspecialchars($item['code']) ?></td>
                        <td><?= htmlspecialchars($item['product']) ?></td>
                        <td><?= htmlspecialchars($item['supplier']) ?></td>
                        <td><?= htmlspecialchars($item['category']) ?></td>
                        <td><?= htmlspecialchars($item['unit']) ?></td>
                        <td><?= htmlspecialchars($item['date']) ?></td>
                        <td><?= htmlspecialchars($item['expire_at'] ?? '-') ?></td>
                        <td class="fw-bold"><?= number_format($item['amount']) ?></td>
                        <td>
                            <div class="btn-group" role="group">
                                <button class="btn btn-sm btn-outline-primary" onclick="showProductDetail('<?= htmlspecialchars($item['code']) ?>', '<?= htmlspecialchars($item['product']) ?>', '<?= htmlspecialchars($item['category']) ?>', '<?= htmlspecialchars($item['supplier']) ?>', <?= $item['amount'] ?>)">
                                    <i class="bi bi-eye me-1"></i>View
                                </button>
                                <button class="btn btn-sm btn-outline-warning" onclick="openEditIncoming(<?= (int)$item['movement_id'] ?>, '<?= htmlspecialchars($item['code']) ?>', '<?= htmlspecialchars($item['product']) ?>', '<?= htmlspecialchars($item['supplier']) ?>', '<?= htmlspecialchars($item['category']) ?>', '<?= htmlspecialchars($item['unit']) ?>', '<?= htmlspecialchars($item['date_raw'] ?? $item['date']) ?>', <?= (int)$item['amount'] ?>, '<?= htmlspecialchars($item['expire_at'] ?? '-') ?>')">
                                    <i class="bi bi-pencil me-1"></i>Edit
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    
                    <?php if (empty($filteredGoods)): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">
                            <i class="bi bi-search fs-1 d-block mb-2"></i>
                            No items found matching your search
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($paginationInfo['total_pages'] > 1): ?>
        <div class="card-footer">
            <?= render_pagination($paginationInfo, get_current_page_url(), $search ? ['search' => $search] : []) ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Add Incoming Goods Modal -->
<div class="modal fade" id="addIncomingModal" tabindex="-1" aria-labelledby="addIncomingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addIncomingModalLabel">Add Incoming Goods</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="addIncomingForm" method="POST" action="">
                    <input type="hidden" name="action" value="add_incoming">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="productCode" class="form-label">Product Code <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="productCode" name="product_code" list="productsList" placeholder="Ketik kode atau nama produk..." required autocomplete="off">
                            <datalist id="productsList"></datalist>
                        </div>
                        <div class="col-md-6">
                            <label for="supplier" class="form-label">Supplier <span class="text-danger">*</span></label>
                            <select class="form-select" id="supplier" name="supplier" required>
                                <option value="">Select Supplier</option>
                                <?php foreach ($suppliers as $s): ?>
                                    <option value="<?= htmlspecialchars($s['name']) ?>"><?= htmlspecialchars($s['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="category" class="form-label">Category <span class="text-danger">*</span></label>
                            <select class="form-select" id="category" name="category" required>
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= htmlspecialchars($c['name']) ?>"><?= htmlspecialchars($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="unit" class="form-label">Unit <span class="text-danger">*</span></label>
                            <select class="form-select" id="unit" name="unit" required>
                                <option value="">Select Unit</option>
                                <?php foreach ($units as $u): ?>
                                    <option value="<?= htmlspecialchars($u['code']) ?>"><?= htmlspecialchars($u['code']) ?><?= $u['name'] ? ' ('.htmlspecialchars($u['name']).')' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="date" class="form-label">Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="date" name="date" min="" required>
                            <div class="invalid-feedback" id="dateError" style="display: none;">
                                Date tidak boleh tanggal yang sudah lewat.
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="amount" class="form-label">Amount <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="amount" name="amount" placeholder="e.g., 100" min="1" required>
                        </div>
                        <div class="col-md-6">
                            <label for="expire_date" class="form-label">Expire Date</label>
                            <input type="date" class="form-control" id="expire_date" name="expire_date" placeholder="YYYY-MM-DD" min="">
                            <div class="invalid-feedback" id="expireDateError" style="display: none;">
                                Date tidak boleh tanggal yang sudah lewat.
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger" id="resetForm">
                    <i class="bi bi-arrow-clockwise me-1"></i>Reset
                </button>
                <button type="button" class="btn btn-warning" id="saveIncoming">
                    <i class="bi bi-check-circle me-1"></i>Save
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Incoming Goods Modal -->
<div class="modal fade" id="editIncomingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Incoming</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="update_incoming">
                <input type="hidden" name="movement_id" id="edit_movement_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Code (SKU)</label>
                        <input type="text" class="form-control" id="edit_code" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Product</label>
                        <input type="text" class="form-control" id="edit_product" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Supplier</label>
                        <select class="form-select" name="edit_supplier" id="edit_supplier">
                            <option value="">Select Supplier</option>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= htmlspecialchars($s['name']) ?>"><?= htmlspecialchars($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Category</label>
                            <select class="form-select" name="edit_category" id="edit_category">
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= htmlspecialchars($c['name']) ?>"><?= htmlspecialchars($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Unit</label>
                            <select class="form-select" name="edit_unit" id="edit_unit">
                                <option value="">Select Unit</option>
                                <?php foreach ($units as $u): ?>
                                    <option value="<?= htmlspecialchars($u['code']) ?>"><?= htmlspecialchars($u['code']) ?><?= $u['name'] ? ' ('.htmlspecialchars($u['name']).')' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Date</label>
                        <input type="date" class="form-control" id="edit_date" name="edit_date" min="" required>
                        <div class="invalid-feedback" id="editDateError" style="display: none;">
                            Date tidak boleh tanggal yang sudah lewat.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount</label>
                        <input type="number" class="form-control" id="edit_amount" name="edit_amount" min="1" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Expire Date</label>
                        <input type="date" class="form-control" id="edit_expire_date" name="edit_expire_date" min="">
                        <div class="invalid-feedback" id="editExpireDateError" style="display: none;">
                            Date tidak boleh tanggal yang sudah lewat.
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
    </div>


<!-- Product Detail Modal -->
<div class="modal fade" id="productDetailModal" tabindex="-1" aria-labelledby="productDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="productDetailModalLabel">Product Detail</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <!-- Product Image (Left) -->
                    <div class="col-md-5">
                        <div class="text-center">
                            <img id="productImage" src="../assets/img/aqua-1.5l.jpg" alt="Product Image" class="img-fluid rounded shadow-sm" style="max-height: 300px; object-fit: cover;">
                        </div>
                    </div>
                    
                    <!-- Product Information (Right) -->
                    <div class="col-md-7">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Code and Product Name</label>
                            <input type="text" class="form-control" id="productCodeName" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Description</label>
                            <textarea class="form-control" id="productDescription" rows="4" readonly placeholder="Product description will be generated automatically..."></textarea>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Category</label>
                                    <input type="text" class="form-control" id="productCategory" readonly>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Product Supplier</label>
                                    <input type="text" class="form-control" id="productSupplier" readonly>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Product Available (s)</label>
                            <input type="text" class="form-control" id="productAvailable" readonly>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('searchInput');
    const addIncomingForm = document.getElementById('addIncomingForm');
    const resetBtn = document.getElementById('resetForm');
    const saveBtn = document.getElementById('saveIncoming');
    const dateInput = document.getElementById('date');
    const productCodeInput = document.getElementById('productCode');
    const productsList = document.getElementById('productsList');
    
    // Set default date to today
    const today = new Date();
    const todayString = today.toISOString().split('T')[0];
    dateInput.setAttribute('min', todayString);
    dateInput.value = todayString;
    
    // Add validation event listener for date
    dateInput.addEventListener('change', function() { validateDate(this, 'dateError'); });
    dateInput.addEventListener('input', function() { validateDate(this, 'dateError'); });
    
    // Search functionality
    searchInput.addEventListener('input', function() {
        const searchTerm = this.value.toLowerCase();
        const tableRows = document.querySelectorAll('tbody tr');
        
        tableRows.forEach(row => {
            const code = row.cells[0].textContent.toLowerCase();
            const product = row.cells[1].textContent.toLowerCase();
            const supplier = row.cells[2].textContent.toLowerCase();
            const category = row.cells[3].textContent.toLowerCase();
            
            if (code.includes(searchTerm) || product.includes(searchTerm) || 
                supplier.includes(searchTerm) || category.includes(searchTerm)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
        
        // Show "no results" message if all rows are hidden
        const visibleRows = Array.from(tableRows).filter(row => row.style.display !== 'none');
        const noResultsRow = document.querySelector('tbody tr td[colspan="9"]');
        
        if (visibleRows.length === 0 && searchTerm !== '') {
            if (!noResultsRow) {
                const tbody = document.querySelector('tbody');
                const newRow = document.createElement('tr');
                newRow.innerHTML = '<td colspan="9" class="text-center text-muted py-4"><i class="bi bi-search fs-1 d-block mb-2"></i>No items found matching your search</td>';
                tbody.appendChild(newRow);
            }
        } else if (noResultsRow) {
            noResultsRow.parentElement.remove();
        }
    });
    
    // Set min attribute for expire date fields
    const expireDateInput = document.getElementById('expire_date');
    const editExpireDateInput = document.getElementById('edit_expire_date');
    if (expireDateInput) {
        expireDateInput.setAttribute('min', todayString);
        expireDateInput.addEventListener('change', function() { validateExpireDate(this, 'expireDateError'); });
        expireDateInput.addEventListener('input', function() { validateExpireDate(this, 'expireDateError'); });
    }
    if (editExpireDateInput) {
        editExpireDateInput.setAttribute('min', todayString);
        editExpireDateInput.addEventListener('change', function() { validateExpireDate(this, 'editExpireDateError'); });
        editExpireDateInput.addEventListener('input', function() { validateExpireDate(this, 'editExpireDateError'); });
    }
    
    // Reset form
    resetBtn.addEventListener('click', function() {
        addIncomingForm.reset();
        dateInput.value = todayString;
        if (expireDateInput) {
            expireDateInput.value = '';
            expireDateInput.classList.remove('is-invalid');
        }
    });
    
    // Validate date function - must be today or future date
    function validateDate(input, errorId) {
        if (!input || !input.value) {
            input.classList.remove('is-invalid');
            const errorDiv = document.getElementById(errorId);
            if (errorDiv) errorDiv.style.display = 'none';
            return true;
        }
        
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        const selectedDate = new Date(input.value);
        selectedDate.setHours(0, 0, 0, 0);
        
        if (selectedDate < today) {
            input.classList.add('is-invalid');
            const errorDiv = document.getElementById(errorId);
            if (errorDiv) {
                errorDiv.style.display = 'block';
            }
            return false;
        } else {
            input.classList.remove('is-invalid');
            const errorDiv = document.getElementById(errorId);
            if (errorDiv) errorDiv.style.display = 'none';
            return true;
        }
    }
    
    // Validate expire date function
    function validateExpireDate(input, errorId) {
        if (!input || !input.value) {
            input.classList.remove('is-invalid');
            const errorDiv = document.getElementById(errorId);
            if (errorDiv) errorDiv.style.display = 'none';
            return true;
        }
        
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        const selectedDate = new Date(input.value);
        selectedDate.setHours(0, 0, 0, 0);
        
        if (selectedDate < today) {
            input.classList.add('is-invalid');
            const errorDiv = document.getElementById(errorId);
            if (errorDiv) {
                errorDiv.style.display = 'block';
            }
            return false;
        } else {
            input.classList.remove('is-invalid');
            const errorDiv = document.getElementById(errorId);
            if (errorDiv) errorDiv.style.display = 'none';
            return true;
        }
    }
    
    // Save incoming goods
    saveBtn.addEventListener('click', function() {
        // Validate date
        if (!validateDate(dateInput, 'dateError')) {
            alert('Date tidak boleh tanggal yang sudah lewat.');
            return;
        }
        
        // Validate expire date if filled
        if (expireDateInput && expireDateInput.value) {
            if (!validateExpireDate(expireDateInput, 'expireDateError')) {
                alert('Date tidak boleh tanggal yang sudah lewat.');
                return;
            }
        }
        
        if (addIncomingForm.checkValidity()) {
            // Submit the form
            addIncomingForm.submit();
        } else {
            addIncomingForm.reportValidity();
        }
    });

    // Debounced fetch for product search
    let searchTimer = null;
    const productCodeError = document.getElementById('productCodeError');
    
    productCodeInput.addEventListener('input', function() {
        const q = this.value.trim();
        if (searchTimer) clearTimeout(searchTimer);
        
        // Clear error on input
        this.classList.remove('is-invalid');
        if (productCodeError) productCodeError.textContent = '';
        
        // Search from 1 character (especially useful for code search)
        if (q.length < 1) {
            productsList.innerHTML = '';
            return;
        }
        
        searchTimer = setTimeout(() => {
            fetch('?action=search_items&q=' + encodeURIComponent(q))
              .then(r => r.json())
              .then(({items}) => {
                  productsList.innerHTML = '';
                  (items || []).forEach(it => {
                      const opt = document.createElement('option');
                      opt.value = it.sku; // input value will be SKU
                      opt.label = it.sku + ' - ' + it.name;
                      productsList.appendChild(opt);
                  });
                  
                  // If exact match found, highlight it
                  const exactMatch = items.find(it => it.exact);
                  if (exactMatch && q === exactMatch.sku) {
                      productCodeInput.classList.add('is-valid');
                  }
              })
              .catch(() => { /* ignore */ });
        }, 200); // Reduced delay for better responsiveness
    });
    
    // Handle selection from datalist
    productCodeInput.addEventListener('change', function() {
        const selectedValue = this.value;
        if (selectedValue) {
            // Check if it's a valid selection from datalist
            const options = Array.from(productsList.options);
            const isValidSelection = options.some(opt => opt.value === selectedValue);
            if (isValidSelection) {
                this.classList.add('is-valid');
                this.classList.remove('is-invalid');
                if (productCodeError) productCodeError.textContent = '';
            }
        }
    });
    
    // Validate on blur (check if code exists or is valid format)
    productCodeInput.addEventListener('blur', function() {
        const code = this.value.trim();
        if (!code) return;
        
        // Check if code exists
        fetch('?action=search_items&q=' + encodeURIComponent(code))
            .then(r => r.json())
            .then(({items}) => {
                const exists = items.some(it => it.sku === code);
                if (exists) {
                    this.classList.add('is-valid');
                    this.classList.remove('is-invalid');
                    if (productCodeError) productCodeError.textContent = '';
                } else {
                    // Code doesn't exist, validate format if category is selected
                    const categorySelect = document.getElementById('category');
                    if (categorySelect && categorySelect.value) {
                        // Validate format using category (will be validated on submit)
                        this.classList.remove('is-invalid', 'is-valid');
                    }
                }
            })
            .catch(() => { /* ignore */ });
    });
    
    // Category prefix map for validation
    const categoryPrefixMap = <?= json_encode(get_category_prefix_map()) ?>;
    
    // Validate code format before form submit
    const categorySelect = document.getElementById('category');
    if (addIncomingForm && categorySelect) {
        addIncomingForm.addEventListener('submit', function(e) {
            const code = productCodeInput.value.trim();
            const category = categorySelect.value;
            
            if (!code || !category) {
                return; // Let HTML5 validation handle empty fields
            }
            
            // Validate format synchronously (server will also validate)
            const prefix = categoryPrefixMap[category] || '';
            if (!prefix) {
                e.preventDefault();
                productCodeInput.classList.add('is-invalid');
                if (productCodeError) productCodeError.textContent = 'Kategori tidak memiliki prefix yang valid';
                productCodeInput.focus();
                return false;
            }
            
            // Check if code starts with prefix
            if (!code.startsWith(prefix)) {
                e.preventDefault();
                productCodeInput.classList.add('is-invalid');
                if (productCodeError) productCodeError.textContent = 'Kode harus dimulai dengan prefix ' + prefix;
                productCodeInput.focus();
                return false;
            }
            
            // Get number part
            const numberPart = code.substring(prefix.length);
            if (!numberPart || !/^\d+$/.test(numberPart)) {
                e.preventDefault();
                productCodeInput.classList.add('is-invalid');
                if (productCodeError) productCodeError.textContent = 'Setelah prefix, hanya angka yang diperbolehkan';
                productCodeInput.focus();
                return false;
            }
        });
    }

    // Open edit modal with prefilled data
    window.openEditIncoming = function(movementId, code, product, supplier, category, unit, date, amount, expireAt) {
        document.getElementById('edit_movement_id').value = movementId;
        document.getElementById('edit_code').value = code;
        document.getElementById('edit_product').value = product;
        document.getElementById('edit_supplier').value = supplier;
        document.getElementById('edit_category').value = category;
        document.getElementById('edit_unit').value = unit;
        
        // Set date and min attribute
        const editDateInput = document.getElementById('edit_date');
        const todayString = new Date().toISOString().split('T')[0];
        editDateInput.setAttribute('min', todayString);
        editDateInput.value = date;
        
        // Add validation event listener if not already added
        if (!editDateInput.hasAttribute('data-validated')) {
            editDateInput.addEventListener('change', function() { validateDate(this, 'editDateError'); });
            editDateInput.addEventListener('input', function() { validateDate(this, 'editDateError'); });
            editDateInput.setAttribute('data-validated', 'true');
        }
        
        document.getElementById('edit_amount').value = amount;
        document.getElementById('edit_expire_date').value = (expireAt && expireAt !== '-' ? expireAt : '');
        const m = new bootstrap.Modal(document.getElementById('editIncomingModal'));
        m.show();
    };
    
    // Function to generate product descriptions
    function generateProductDescription(product, category) {
        const productLower = product.toLowerCase();
        const categoryLower = category.toLowerCase();
        
        // Beverages & Juice descriptions
        if (categoryLower.includes('beverages') || categoryLower.includes('juice')) {
            if (productLower.includes('aqua')) {
                return 'AQUA 1.5 L adalah air mineral murni dari pegunungan, cocok untuk konsumsi harian dan membantu menjaga hidrasi tubuh. Produk ini dikemas dalam botol plastik berkualitas tinggi yang aman untuk kesehatan.';
            } else if (productLower.includes('buavita')) {
                return 'Buavita Apple 250 ML adalah minuman jus apel segar yang kaya akan vitamin C dan serat alami. Terbuat dari apel pilihan dengan rasa yang segar dan manis, cocok untuk konsumsi sehari-hari dan menambah asupan nutrisi tubuh.';
            } else if (productLower.includes('fanta')) {
                return 'Fanta adalah minuman berkarbonasi dengan rasa buah yang menyegarkan. Minuman ini memiliki rasa manis, cocok untuk dinikmati dalam berbagai kesempatan dan memberikan sensasi segar.';
            } else {
                return `${product} adalah minuman segar dari kategori ${category}. Produk ini diproduksi dengan standar kualitas tinggi dan cocok untuk konsumsi sehari-hari. Minuman ini memberikan kesegaran dan nutrisi yang dibutuhkan tubuh.`;
            }
        }
        
        // Cleaning Material descriptions
        else if (categoryLower.includes('cleaning') || categoryLower.includes('material')) {
            if (productLower.includes('mamalemon')) {
                return 'Mamalemon adalah pembersih serbaguna yang efektif membersihkan berbagai permukaan. Formulasi khusus dengan lemon memberikan aroma segar dan kemampuan membersihkan yang optimal. Aman digunakan untuk peralatan dapur dan area umum.';
            } else if (productLower.includes('sabun')) {
                return `${product} adalah sabun pembersih berkualitas tinggi yang efektif membersihkan dan menghilangkan kotoran. Formulasi khusus memberikan hasil bersih maksimal dengan aroma yang menyegarkan.`;
            } else {
                return `${product} adalah produk pembersih dari kategori ${category}. Produk ini dirancang khusus untuk memberikan hasil pembersihan yang optimal dengan formula yang aman dan efektif.`;
            }
        }
        
        // Dry Goods descriptions
        else if (categoryLower.includes('dry') || categoryLower.includes('goods')) {
            if (productLower.includes('merica')) {
                return 'Merica biji adalah rempah-rempah kering yang memberikan cita rasa pedas dan hangat pada masakan. Merica berkualitas tinggi ini dapat digunakan untuk berbagai jenis masakan dan memberikan aroma khas yang menggugah selera.';
            } else if (productLower.includes('kecap')) {
                return 'Kecap manis ABC adalah saus kecap manis berkualitas tinggi yang terbuat dari kedelai pilihan. Memiliki rasa manis yang khas dan tekstur yang kental, cocok untuk berbagai masakan Indonesia dan memberikan cita rasa autentik.';
            } else if (productLower.includes('gula')) {
                return `${product} adalah gula berkualitas tinggi yang cocok untuk berbagai keperluan memasak dan minuman. Gula ini memberikan rasa manis alami dan mudah larut dalam berbagai jenis minuman dan makanan.`;
            } else if (productLower.includes('beras')) {
                return `${product} adalah beras berkualitas premium yang cocok untuk konsumsi sehari-hari. Beras ini memiliki tekstur yang pulen dan rasa yang enak, memberikan nutrisi penting untuk keluarga.`;
            } else {
                return `${product} adalah produk kering dari kategori ${category}. Produk ini memiliki kualitas tinggi dan cocok untuk berbagai keperluan dapur dan konsumsi sehari-hari.`;
            }
        }
        
        // Default description
        else {
            return `${product} adalah produk berkualitas tinggi dari kategori ${category}. Produk ini diproduksi dengan standar kualitas yang baik dan cocok untuk berbagai keperluan. Dapatkan produk terbaik untuk kebutuhan Anda.`;
        }
    }
    
    // Product Detail Modal function
    window.showProductDetail = function(code, product, category, supplier, amount) {
        // Set product information
        document.getElementById('productCodeName').value = code + ' | ' + product;
        document.getElementById('productCategory').value = category;
        document.getElementById('productSupplier').value = supplier;
        document.getElementById('productAvailable').value = amount.toLocaleString();
        
        // Generate dynamic description based on product
        const description = generateProductDescription(product, category);
        document.getElementById('productDescription').value = description;
        
        // Set product image based on product name
        const productImage = document.getElementById('productImage');
        if (product.toLowerCase().includes('aqua')) {
            // Use a placeholder image for AQUA 1.5L
            productImage.src = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMzAwIiBoZWlnaHQ9IjMwMCIgdmlld0JveD0iMCAwIDMwMCAzMDAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+CjxyZWN0IHdpZHRoPSIzMDAiIGhlaWdodD0iMzAwIiBmaWxsPSIjRjVGNUY1Ii8+CjxyZWN0IHg9IjEwMCIgeT0iNTAiIHdpZHRoPSIxMDAiIGhlaWdodD0iMjAwIiByeD0iMTAiIGZpbGw9IiNFM0Y0RjciLz4KPHJlY3QgeD0iMTA1IiB5PSI1NSIgd2lkdGg9IjkwIiBoZWlnaHQ9IjE5MCIgcng9IjUiIGZpbGw9IndoaXRlIi8+Cjx0ZXh0IHg9IjE1MCIgeT0iMTMwIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBmaWxsPSIjMDA2NkZGIiBmb250LWZhbWlseT0iQXJpYWwiIGZvbnQtc2l6ZT0iMTgiIGZvbnQtd2VpZ2h0PSJib2xkIj5BUVVBPC90ZXh0Pgo8dGV4dCB4PSIxNTAiIHk9IjE1MCIgdGV4dC1hbmNob3I9Im1pZGRsZSIgZmlsbD0iIzAwNjZGRiIgZm9udC1mYW1pbHk9IkFyaWFsIiBmb250LXNpemU9IjE0Ij4xLjUgTDwvdGV4dD4KPHRleHQgeD0iMTUwIiB5PSIxNzAiIHRleHQtYW5jaG9yPSJtaWRkbGUiIGZpbGw9IiM2NjY2NjYiIGZvbnQtZmFtaWx5PSJBcmlhbCIgZm9udC1zaXplPSIxMiI+TWluZXJhbCBXYXRlcjwvdGV4dD4KPC9zdmc+Cg==';
            productImage.alt = 'AQUA 1.5L Mineral Water';
        } else if (product.toLowerCase().includes('buavita')) {
            productImage.src = '../assets/img/buavita-apple.jpg';
            productImage.alt = 'Buavita Apple Juice';
        } else if (product.toLowerCase().includes('mamalemon')) {
            productImage.src = '../assets/img/mamalemon.jpg';
            productImage.alt = 'Mamalemon Cleaning Product';
        } else if (product.toLowerCase().includes('merica')) {
            productImage.src = '../assets/img/merica-biji.jpg';
            productImage.alt = 'Merica Biji (Pepper)';
        } else if (product.toLowerCase().includes('kecap')) {
            productImage.src = '../assets/img/kecap-manis.jpg';
            productImage.alt = 'Kecap Manis ABC';
        } else {
            // Use a placeholder image if specific product image not found
            productImage.src = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMzAwIiBoZWlnaHQ9IjMwMCIgdmlld0JveD0iMCAwIDMwMCAzMDAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+CjxyZWN0IHdpZHRoPSIzMDAiIGhlaWdodD0iMzAwIiBmaWxsPSIjRjVGNUY1Ii8+CjxwYXRoIGQ9Ik0xNTAgMTAwQzEzMy40MzEgMTAwIDEyMCAxMTMuNDMxIDEyMCAxMzBDMTIwIDE0Ni41NjkgMTMzLjQzMSAxNjAgMTUwIDE2MEMxNjYuNTY5IDE2MCAxODAgMTQ2LjU2OSAxODAgMTMwQzE4MCAxMTMuNDMxIDE2Ni41NjkgMTAwIDE1MCAxMDBaIiBmaWxsPSIjQ0NDQ0NDIi8+CjxwYXRoIGQ9Ik0xNTAgMTgwQzEzMy40MzEgMTgwIDEyMCAxOTMuNDMxIDEyMCAyMTBDMTIwIDIyNi41NjkgMTMzLjQzMSAyNDAgMTUwIDI0MEMxNjYuNTY5IDI0MCAxODAgMjI2LjU2OSAxODAgMjEwQzE4MCAxOTMuNDMxIDE2Ni41NjkgMTgwIDE1MCAxODBaIiBmaWxsPSIjQ0NDQ0NDIi8+Cjx0ZXh0IHg9IjE1MCIgeT0iMjgwIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBmaWxsPSIjOTk5OTk5IiBmb250LWZhbWlseT0iQXJpYWwiIGZvbnQtc2l6ZT0iMTQiPk5vIEltYWdlPC90ZXh0Pgo8L3N2Zz4K';
            productImage.alt = 'No Product Image Available';
        }
        
        // Show the modal
        const productDetailModal = new bootstrap.Modal(document.getElementById('productDetailModal'));
        productDetailModal.show();
    };
    
    // Export functions
    
    window.exportToPDF = function() {
        // Create a new window with printable content
        const printWindow = window.open('', '_blank');
        const table = document.querySelector('table');
        const tableClone = table.cloneNode(true);
        
        // Remove action column for print
        const rows = tableClone.querySelectorAll('tr');
        rows.forEach(row => {
            const cells = row.querySelectorAll('td, th');
            if (cells.length > 8) {
                cells[cells.length - 1].remove(); // Remove last column (Action)
            }
        });
        
        printWindow.document.write(`
            <!DOCTYPE html>
            <html>
            <head>
                <title>Incoming Goods Report</title>
                <style>
                    @media print {
                        @page { margin: 1cm; }
                        body { margin: 0; }
                    }
                    body { font-family: Arial, sans-serif; margin: 20px; }
                    .header { text-align: center; margin-bottom: 30px; }
                    .header h1 { color: #333; margin: 0 0 10px 0; }
                    .header p { margin: 5px 0; color: #666; }
                    table { width: 100%; border-collapse: collapse; margin-top: 20px; }
                    th { background-color: #4c5aff; color: white; font-weight: bold; padding: 10px; text-align: center; border: 1px solid #333; }
                    td { padding: 8px; border: 1px solid #ddd; text-align: left; }
                    tr:nth-child(even) { background-color: #f9f9f9; }
                    .text-center { text-align: center; }
                    .text-right { text-align: right; }
                    .fw-bold { font-weight: bold; }
                    .footer { margin-top: 30px; text-align: center; font-size: 12px; color: #666; border-top: 1px solid #ddd; padding-top: 20px; }
                </style>
            </head>
            <body>
                <div class="header">
                    <h1>Incoming Goods Report</h1>
                    <p><strong>Generated on:</strong> ${new Date().toLocaleDateString('id-ID')}</p>
                    <p><strong>PT Pengembangan Jaya Papua</strong></p>
                </div>
                ${tableClone.outerHTML}
                <div class="footer">
                    <p>This report was generated from the Inventory Management System</p>
                    <p>Jl. Cendrawasih SP 3, Timika – Papua</p>
                </div>
            </body>
            </html>
        `);
        
        printWindow.document.close();
        printWindow.focus();
        
        // Wait for content to load, then print
        setTimeout(() => {
            printWindow.print();
        }, 500);
    };
});
</script>

<?php 
$GLOBALS['content'] = ob_get_clean(); 
require __DIR__.'/../layout.php'; 
?>
?>