<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Storage']);
require_once __DIR__ . '/../lib/pagination.php';
require_once __DIR__ . '/../lib/item_code_helper.php';

// Load categories for dropdown (ensure mandatory categories exist)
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
        foreach ($catSeed as $cname) { query('INSERT INTO categories(name) VALUES(?)', [$cname]); }
        $categories = query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
    } else {
        $existing = array_map(function($r){ return strtolower(trim($r['name'])); }, $categories);
        foreach ($catSeed as $cname) {
            if (!in_array(strtolower($cname), $existing)) { query('INSERT INTO categories(name) VALUES(?)', [$cname]); }
        }
        $categories = query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
    }
} catch (Throwable $e) {
    $categories = [
        ['id'=>0,'name'=>'Beverages & Juice'],
        ['id'=>0,'name'=>'Cleaning Material'],
        ['id'=>0,'name'=>'Dry Goods'],
        ['id'=>0,'name'=>'Dairy Product'],
        ['id'=>0,'name'=>'Frozen Meats'],
        ['id'=>0,'name'=>'Others'],
        ['id'=>0,'name'=>'Gas'],
        ['id'=>0,'name'=>'Kitchen Utensil'],
        ['id'=>0,'name'=>'General Supplies'],
        ['id'=>0,'name'=>'Stationery'],
        ['id'=>0,'name'=>'Maintenance'],
    ];
}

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

// Handle form submission to database
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_outgoing') {
    $product_code = trim($_POST['product_code'] ?? '');
    $category_name = trim($_POST['category'] ?? '');
    $unit_code = trim($_POST['unit'] ?? '');
    $date_str = trim($_POST['date'] ?? '');
    $amount = (int)($_POST['amount'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    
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
    
    if ($product_code && $category_name && $unit_code && $date_str && $amount > 0) {
        try {
            // Parse date (accept both YYYY-MM-DD and dd/mm/YYYY format)
            if (strpos($date_str, '/') !== false) {
                $parts = explode('/', $date_str);
                $moved_at = count($parts) === 3 ? sprintf('%04d-%02d-%02d 00:00:00', (int)$parts[2], (int)$parts[1], (int)$parts[0]) : now();
            } else {
                $moved_at = $date_str . ' 00:00:00';
            }

            // Ensure category
            $cat = query('SELECT id FROM categories WHERE name = ? LIMIT 1', [$category_name])->fetch();
            $category_id = $cat ? (int)$cat['id'] : 0;
            if (!$category_id) {
                query('INSERT INTO categories(name) VALUES(?)', [$category_name]);
                $category_id = (int)db()->lastInsertId();
            }

            // Validate item code format if creating new item
            $item = query('SELECT id, sku FROM items WHERE sku = ? LIMIT 1', [$product_code])->fetch();
            if (!$item) {
                // Validate code format before creating new item
                $validation = validate_item_code($product_code, $category_name);
                if (!$validation['valid']) {
                    throw new Exception($validation['message']);
                }
            }
            
            // Ensure item by SKU (fallback create with provided category/unit)
            if ($item) {
                $item_id = (int)$item['id'];
            } else {
                query('INSERT INTO items(sku, name, category_id, unit, price, stock_min) VALUES(?,?,?,?,?,?)', [
                    $product_code, $product_code, $category_id, $unit_code, 0, 0
                ]);
                $item_id = (int)db()->lastInsertId();
            }

            // Validate expiration date - reject if item is expired
            $itemData = query('SELECT expire_at, name FROM items WHERE id = ? LIMIT 1', [$item_id])->fetch();
            if ($itemData && $itemData['expire_at']) {
                $expireDate = new DateTime($itemData['expire_at']);
                $today = new DateTime();
                $today->setTime(0, 0, 0); // Set to start of day for comparison
                
                if ($expireDate < $today) {
                    $expireDateFormatted = $expireDate->format('d/m/Y');
                    $itemName = htmlspecialchars($itemData['name'] ?? $product_code);
                    throw new Exception("Barang tidak dapat dikeluarkan karena sudah kedaluwarsa. Barang: {$itemName} (Kode: {$product_code}), Tanggal Expired: {$expireDateFormatted}. Barang yang telah expired tidak boleh digunakan, diproses, atau keluar dari sistem dalam kondisi apa pun.");
                }
            }

            // Validate available stock before OUT
            $available = 0;
            try {
                $rowStock = query('SELECT COALESCE(stock,0) AS s FROM v_item_stock WHERE item_id = ? LIMIT 1', [$item_id])->fetch();
                if ($rowStock) { $available = (float)$rowStock['s']; }
            } catch (Throwable $e) {
                // Fallback compute from movements
                $rowIn = query('SELECT COALESCE(SUM(qty),0) s FROM item_movements WHERE item_id = ? AND type = "IN"', [$item_id])->fetch();
                $rowOut = query('SELECT COALESCE(SUM(qty),0) s FROM item_movements WHERE item_id = ? AND type = "OUT"', [$item_id])->fetch();
                $available = (float)($rowIn['s'] ?? 0) - (float)($rowOut['s'] ?? 0);
            }

            if ($amount > $available) {
                $error_message = 'Stok tidak cukup. Stok tersedia: ' . number_format(max(0,$available));
            } else {
                // Insert OUT movement
                $u = current_user();
                $notes = $description ?: 'Usage via UI';
                query('INSERT INTO item_movements(item_id, type, qty, ref_no, notes, moved_by, moved_at) VALUES(?,?,?,?,?,?,?)', [
                    $item_id, 'OUT', $amount, 'OUT-' . date('Ymd-His'), $notes, $u['id'] ?? null, $moved_at
                ]);

                $success_message = 'Data berhasil disimpan!';
                header('Location: outbound.php?success=1');
                exit;
            }
        } catch (Throwable $e) {
            $error_message = $e->getMessage();
        }
    }
}

// Handle update outgoing (edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_outgoing') {
    $movement_id = (int)($_POST['movement_id'] ?? 0);
    $date_str = trim($_POST['edit_date'] ?? '');
    $amount = (int)($_POST['edit_amount'] ?? 0);
    $category_name = trim($_POST['edit_category'] ?? '');
    $unit_code = trim($_POST['edit_unit'] ?? '');
    $description = trim($_POST['edit_description'] ?? '');
    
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
            $row = query('SELECT item_id, qty FROM item_movements WHERE id = ? LIMIT 1', [$movement_id])->fetch();
            if ($row) {
                $item_id = (int)$row['item_id'];
                $originalQty = (float)($row['qty'] ?? 0);

                // Validate expiration date - reject if item is expired
                $itemData = query('SELECT expire_at, name, sku FROM items WHERE id = ? LIMIT 1', [$item_id])->fetch();
                if ($itemData && $itemData['expire_at']) {
                    $expireDate = new DateTime($itemData['expire_at']);
                    $today = new DateTime();
                    $today->setTime(0, 0, 0); // Set to start of day for comparison
                    
                    if ($expireDate < $today) {
                        $expireDateFormatted = $expireDate->format('d/m/Y');
                        $itemName = htmlspecialchars($itemData['name'] ?? '');
                        $itemSku = htmlspecialchars($itemData['sku'] ?? '');
                        throw new Exception("Barang tidak dapat dikeluarkan karena sudah kedaluwarsa. Barang: {$itemName} (Kode: {$itemSku}), Tanggal Expired: {$expireDateFormatted}. Barang yang telah expired tidak boleh digunakan, diproses, atau keluar dari sistem dalam kondisi apa pun.");
                    }
                }

                // Validate stock: available = current stock + originalQty (since we're editing an OUT)
                $available = 0;
                try {
                    $rowStock = query('SELECT COALESCE(stock,0) AS s FROM v_item_stock WHERE item_id = ? LIMIT 1', [$item_id])->fetch();
                    if ($rowStock) { $available = (float)$rowStock['s']; }
                } catch (Throwable $e) {
                    $rowIn = query('SELECT COALESCE(SUM(qty),0) s FROM item_movements WHERE item_id = ? AND type = "IN"', [$item_id])->fetch();
                    $rowOut = query('SELECT COALESCE(SUM(qty),0) s FROM item_movements WHERE item_id = ? AND type = "OUT"', [$item_id])->fetch();
                    $available = (float)($rowIn['s'] ?? 0) - (float)($rowOut['s'] ?? 0);
                }
                $effectiveAvailable = $available + $originalQty; // allowed maximum after considering current record
                if ($amount > $effectiveAvailable) {
                    $error_message = 'Stok tidak cukup untuk pembaruan. Stok tersedia: ' . number_format(max(0,$effectiveAvailable));
                } else {
                    // Update movement
                    $notes = $description ?: 'Usage via UI';
                    query('UPDATE item_movements SET qty = ?, moved_at = ?, notes = ? WHERE id = ?', [$amount, $moved_at, $notes, $movement_id]);

                // Optional updates to item
                $updates = [];
                $params = [];
                if ($category_name !== '') {
                    $c = query('SELECT id FROM categories WHERE name = ? LIMIT 1', [$category_name])->fetch();
                    $category_id = $c ? (int)$c['id'] : 0;
                    if (!$category_id) { query('INSERT INTO categories(name) VALUES(?)', [$category_name]); $category_id = (int)db()->lastInsertId(); }
                    $updates[] = 'category_id = ?';
                    $params[] = $category_id;
                }
                if ($unit_code !== '') {
                    $updates[] = 'unit = ?';
                    $params[] = $unit_code;
                }
                if ($updates) {
                    $sql = 'UPDATE items SET ' . implode(', ', $updates) . ' WHERE id = ?';
                    $params[] = $item_id;
                    query($sql, $params);
                }
                // Redirect to refresh the page and update dashboard
                header('Location: outbound.php?success=1');
                exit;
                }
            }
        } catch (Throwable $e) {
            $success_message = 'Gagal memperbarui: ' . $e->getMessage();
        }
    }
}

// Check for success parameter from redirect
if (isset($_GET['success']) && $_GET['success'] == '1') {
    $success_message = 'Data berhasil diperbarui!';
}

// Get pagination parameters
$paginationParams = get_pagination_params();
$page = $paginationParams['page'];
$perPage = $paginationParams['per_page'];

// Search functionality
$search = $_GET['search'] ?? '';

// Load outgoing goods from database (item_movements OUT)
$allOutgoingGoods = [];
try {
    $whereClause = 'WHERE im.type = "OUT"';
    $params = [];
    
    if ($search) {
        $whereClause .= ' AND (i.name LIKE ? OR i.sku LIKE ? OR c.name LIKE ? OR im.notes LIKE ?)';
        $searchTerm = '%' . $search . '%';
        $params = [$searchTerm, $searchTerm, $searchTerm, $searchTerm];
    }
    
    // Get total count
    $countQuery = 'SELECT COUNT(*) AS c FROM item_movements im 
                   LEFT JOIN items i ON i.id = im.item_id 
                   LEFT JOIN categories c ON c.id = i.category_id 
                   ' . $whereClause;
    $totalItems = (int) query($countQuery, $params)->fetch()['c'];
    
    // Calculate pagination info
    $paginationInfo = calculate_pagination($totalItems, $page, $perPage);
    
    // Fetch items with pagination
    $rows = query(
        'SELECT im.id AS movement_id, i.sku AS code, i.name AS product, COALESCE(c.name, "-") AS category, i.unit,
                DATE_FORMAT(im.moved_at, "%d/%m/%Y") AS date, 
                DATE_FORMAT(im.moved_at, "%Y-%m-%d") AS date_raw,
                im.qty AS amount, COALESCE(im.notes, "") AS description
         FROM item_movements im
         LEFT JOIN items i ON i.id = im.item_id
         LEFT JOIN categories c ON c.id = i.category_id
         ' . $whereClause . '
         ORDER BY im.moved_at DESC, im.id DESC
         LIMIT ? OFFSET ?',
        array_merge($params, [$perPage, $paginationInfo['offset']])
    )->fetchAll();
    
    foreach ($rows as $r) {
        $allOutgoingGoods[] = [
            'movement_id' => (int)$r['movement_id'],
            'code' => $r['code'],
            'product' => $r['product'],
            'category' => $r['category'],
            'unit' => $r['unit'],
            'date' => $r['date'],
            'date_raw' => $r['date_raw'] ?? '',
            'amount' => (int)$r['amount'],
            'description' => $r['description'] ?? '',
        ];
    }
    
    $filteredGoods = $allOutgoingGoods;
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

<!-- Card 1 - Outgoing Goods Actions -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold">Outgoing Goods</h5>
            <div class="d-flex gap-2">
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addOutgoingModal">
                    <i class="bi bi-arrow-up-circle me-2"></i>Record Usage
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

<!-- Card 2 - Outgoing Goods List -->
<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0 fw-bold">Outgoing Goods List</h5>
        </div>
        
        <!-- Search Bar -->
        <div class="row mb-3">
            <div class="col-md-6">
                <div class="input-group">
                    <span class="input-group-text">
                        <i class="bi bi-search"></i>
                    </span>
                    <input type="text" class="form-control" id="searchInput" placeholder="Search by code, product, or category" value="<?= htmlspecialchars($search) ?>">
                </div>
            </div>
        </div>
        
        <!-- Table -->
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-primary">
                    <tr>
                        <th class="fw-bold">Code</th>
                        <th class="fw-bold">Product</th>
                        <th class="fw-bold">Category</th>
                        <th class="fw-bold">Unit</th>
                        <th class="fw-bold">Date</th>
                        <th class="fw-bold">Amount</th>
                        <th class="fw-bold">Deskripsi</th>
                        <th class="fw-bold">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($filteredGoods as $item): ?>
                    <tr>
                        <td class="fw-bold"><?= htmlspecialchars($item['code']) ?></td>
                        <td><?= htmlspecialchars($item['product']) ?></td>
                        <td><?= htmlspecialchars($item['category']) ?></td>
                        <td><?= htmlspecialchars($item['unit']) ?></td>
                        <td><?= htmlspecialchars($item['date']) ?></td>
                        <td class="fw-bold"><?= number_format($item['amount']) ?></td>
                        <td>
                            <span class="text-muted small" title="<?= htmlspecialchars($item['description']) ?>">
                                <?= !empty($item['description']) ? htmlspecialchars(mb_substr($item['description'], 0, 50)) . (mb_strlen($item['description']) > 50 ? '...' : '') : '<span class="text-muted fst-italic">-</span>' ?>
                            </span>
                        </td>
                        <td>
                            <div class="btn-group" role="group">
                                <button class="btn btn-sm btn-outline-primary" style="border: 1px solid #0d6efd; color: #0d6efd; background-color: white;" onmouseover="this.style.backgroundColor='#0d6efd'; this.style.color='white';" onmouseout="this.style.backgroundColor='white'; this.style.color='#0d6efd';" onclick="showProductDetail('<?= htmlspecialchars($item['code']) ?>', '<?= htmlspecialchars($item['product']) ?>', '<?= htmlspecialchars($item['category']) ?>', '<?= htmlspecialchars($item['unit']) ?>', <?= $item['amount'] ?>, '<?= htmlspecialchars(addslashes($item['description'])) ?>')">
                                    <i class="bi bi-eye me-1"></i>View
                                </button>
                                <button class="btn btn-sm btn-outline-warning" onclick="openEditOutgoing(<?= (int)$item['movement_id'] ?>, '<?= htmlspecialchars($item['code']) ?>', '<?= htmlspecialchars($item['product']) ?>', '<?= htmlspecialchars($item['category']) ?>', '<?= htmlspecialchars($item['unit']) ?>', '<?= htmlspecialchars($item['date_raw'] ?? $item['date']) ?>', <?= (int)$item['amount'] ?>, '<?= htmlspecialchars(addslashes($item['description'])) ?>')">
                                    <i class="bi bi-pencil me-1"></i>Edit
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    
                    <?php if (empty($filteredGoods)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">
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

<!-- Add Outgoing Goods Modal -->
<div class="modal fade" id="addOutgoingModal" tabindex="-1" aria-labelledby="addOutgoingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addOutgoingModalLabel">Record Usage</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="addOutgoingForm" method="POST" action="">
                    <input type="hidden" name="action" value="add_outgoing">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="productCode" class="form-label">Product Code <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="productCode" name="product_code" list="outProductsList" placeholder="Ketik kode atau nama produk..." required autocomplete="off">
                            <datalist id="outProductsList"></datalist>
                            <div class="invalid-feedback" id="productCodeError"></div>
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
                                <option value="BTL">BTL (Botol)</option>
                                <option value="Pack">Pack</option>
                                <option value="Kg">Kg (Kilogram)</option>
                                <option value="Pcs">Pcs (Pieces)</option>
                                <option value="LOP">LOP</option>
                                <option value="GEN">GEN</option>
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
                        <div class="col-12">
                            <label for="description" class="form-label">Deskripsi / Alasan Pengeluaran</label>
                            <textarea class="form-control" id="description" name="description" rows="3" placeholder="Contoh: Untuk kebutuhan operasional harian, maintenance, dll."></textarea>
                            <div class="form-text">Jelaskan alasan atau tujuan pengeluaran barang ini</div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger" id="resetForm">
                    <i class="bi bi-arrow-clockwise me-1"></i>Reset
                </button>
                <button type="button" class="btn btn-warning" id="saveOutgoing">
                    <i class="bi bi-check-circle me-1"></i>Save
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Outgoing Goods Modal -->
<div class="modal fade" id="editOutgoingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Outgoing</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="update_outgoing">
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
                                <option value="BTL">BTL (Botol)</option>
                                <option value="Pack">Pack</option>
                                <option value="Kg">Kg (Kilogram)</option>
                                <option value="Pcs">Pcs (Pieces)</option>
                                <option value="Box">Box</option>
                                <option value="LOP">LOP</option>
                                <option value="GEN">GEN</option>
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
                        <label class="form-label">Deskripsi / Alasan Pengeluaran</label>
                        <textarea class="form-control" id="edit_description" name="edit_description" rows="3" placeholder="Contoh: Untuk kebutuhan operasional harian, maintenance, dll."></textarea>
                        <div class="form-text">Jelaskan alasan atau tujuan pengeluaran barang ini</div>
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
                                    <label class="form-label fw-bold">Unit</label>
                                    <input type="text" class="form-control" id="productUnit" readonly>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Amount Used</label>
                            <input type="text" class="form-control" id="productAmount" readonly>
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
    const addOutgoingForm = document.getElementById('addOutgoingForm');
    const resetBtn = document.getElementById('resetForm');
    const saveBtn = document.getElementById('saveOutgoing');
    const dateInput = document.getElementById('date');
    const productCodeInput = document.getElementById('productCode');
    const outProductsList = document.getElementById('outProductsList');
    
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
            const category = row.cells[2].textContent.toLowerCase();
            
            if (code.includes(searchTerm) || product.includes(searchTerm) || category.includes(searchTerm)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
        
        // Show "no results" message if all rows are hidden
        const visibleRows = Array.from(tableRows).filter(row => row.style.display !== 'none');
        const noResultsRow = document.querySelector('tbody tr td[colspan="7"]');
        
        if (visibleRows.length === 0 && searchTerm !== '') {
            if (!noResultsRow) {
                const tbody = document.querySelector('tbody');
                const newRow = document.createElement('tr');
                newRow.innerHTML = '<td colspan="7" class="text-center text-muted py-4"><i class="bi bi-search fs-1 d-block mb-2"></i>No items found matching your search</td>';
                tbody.appendChild(newRow);
            }
        } else if (noResultsRow) {
            noResultsRow.parentElement.remove();
        }
    });
    
    // Reset form
    resetBtn.addEventListener('click', function() {
        addOutgoingForm.reset();
        dateInput.value = todayString;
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
    
    // Save outgoing goods
    saveBtn.addEventListener('click', function() {
        // Validate date
        if (!validateDate(dateInput, 'dateError')) {
            alert('Date tidak boleh tanggal yang sudah lewat.');
            return;
        }
        
        if (addOutgoingForm.checkValidity()) {
            addOutgoingForm.submit();
        } else {
            addOutgoingForm.reportValidity();
        }
    });

    // Open edit modal with prefilled data
    window.openEditOutgoing = function(movementId, code, product, category, unit, date, amount, description = '') {
        document.getElementById('edit_movement_id').value = movementId;
        document.getElementById('edit_code').value = code;
        document.getElementById('edit_product').value = product;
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
        document.getElementById('edit_description').value = description || '';
        const m = new bootstrap.Modal(document.getElementById('editOutgoingModal'));
        m.show();
    };

    // Debounced fetch for product search (by code or name)
    let outTimer = null;
    const productCodeError = document.getElementById('productCodeError');
    const categorySelect = document.getElementById('category');
    
    productCodeInput.addEventListener('input', function() {
        const q = this.value.trim();
        if (outTimer) clearTimeout(outTimer);
        
        // Clear error on input
        this.classList.remove('is-invalid', 'is-valid');
        if (productCodeError) productCodeError.textContent = '';
        
        // Search from 1 character (especially useful for code search)
        if (q.length < 1) {
            outProductsList.innerHTML = '';
            return;
        }
        
        outTimer = setTimeout(() => {
            fetch('?action=search_items&q=' + encodeURIComponent(q))
              .then(r => r.json())
              .then(({items}) => {
                  outProductsList.innerHTML = '';
                  (items || []).forEach(it => {
                      const opt = document.createElement('option');
                      opt.value = it.sku;
                      opt.label = it.sku + ' - ' + it.name;
                      outProductsList.appendChild(opt);
                  });
                  
                  // If exact match found, highlight it
                  const exactMatch = items.find(it => it.exact);
                  if (exactMatch && q === exactMatch.sku) {
                      productCodeInput.classList.add('is-valid');
                  }
              })
              .catch(() => {});
        }, 200); // Reduced delay for better responsiveness
    });
    
    // Handle selection from datalist
    productCodeInput.addEventListener('change', function() {
        const selectedValue = this.value;
        if (selectedValue) {
            // Check if it's a valid selection from datalist
            const options = Array.from(outProductsList.options);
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
    if (addOutgoingForm && categorySelect) {
        addOutgoingForm.addEventListener('submit', function(e) {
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
    
    // Product Detail Modal function
    window.showProductDetail = function(code, product, category, unit, amount, usageDescription = '') {
        document.getElementById('productCodeName').value = code + ' | ' + product;
        document.getElementById('productCategory').value = category;
        document.getElementById('productUnit').value = unit;
        document.getElementById('productAmount').value = amount.toLocaleString();
        
        // Show usage description if provided, otherwise generate product description
        if (usageDescription && usageDescription.trim() !== '') {
            document.getElementById('productDescription').value = 'Alasan Pengeluaran: ' + usageDescription;
        } else {
            const description = generateProductDescription(product, category);
            document.getElementById('productDescription').value = description;
        }
        
        // Set image
        const productImage = document.getElementById('productImage');
        if (product.toLowerCase().includes('aqua')) {
            productImage.src = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMzAwIiBoZWlnaHQ9IjMwMCIgdmlld0JveD0iMCAwIDMwMCAzMDAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+CjxyZWN0IHdpZHRoPSIzMDAiIGhlaWdodD0iMzAwIiBmaWxsPSIjRjVGNUY1Ii8+CjxyZWN0IHg9IjEwMCIgeT0iNTAiIHdpZHRoPSIxMDAiIGhlaWdodD0iMjAwIiByeD0iMTAiIGZpbGw9IiNFM0Y0RjciLz4KPHJlY3QgeD0iMTA1IiB5PSI1NSIgd2lkdGg9IjkwIiBoZWlnaHQ9IjE5MCIgcng9IjUiIGZpbGw9IndoaXRlIi8+Cjx0ZXh0IHg9IjE1MCIgeT0iMTMwIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBmaWxsPSIjMDA2NkZGIiBmb250LWZhbWlseT0iQXJpYWwiIGZvbnQtc2l6ZT0iMTgiIGZvbnQtd2VpZ2h0PSJib2xkIj5BUVVBPC90ZXh0Pgo8dGV4dCB4PSIxNTAiIHk9IjE1MCIgdGV4dC1hbmNob3I9Im1pZGRsZSIgZmlsbD0iIzAwNjZGRiIgZm9udC1mYW1pbHk9IkFyaWFsIiBmb250LXNpemU9IjE0Ij4xLjUgTDwvdGV4dD4KPHRleHQgeD0iMTUwIiB5PSIxNzAiIHRleHQtYW5jaG9yPSJtaWRkbGUiIGZpbGw9IiM2NjY2NjYiIGZvbnQtZmFtaWx5PSJBcmlhbCIgZm9udC1zaXplPSIxMiI+TWluZXJhbCBXYXRlcjwvdGV4dD4KPC9zdmc+Cg==';
            productImage.alt = 'AQUA 1.5L Mineral Water';
        } else {
            productImage.src = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMzAwIiBoZWlnaHQ9IjMwMCIgdmlld0JveD0iMCAwIDMwMCAzMDAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+CjxyZWN0IHdpZHRoPSIzMDAiIGhlaWdodD0iMzAwIiBmaWxsPSIjRjVGNUY1Ii8+CjxwYXRoIGQ9Ik0xNTAgMTAwQzEzMy40MzEgMTAwIDEyMCAxMTMuNDMxIDEyMCAxMzBDMTIwIDE0Ni41NjkgMTMzLjQzMSAxNjAgMTUwIDE2MEMxNjYuNTY5IDE2MCAxODAgMTQ2LjU2OSAxODAgMTMwQzE4MCAxMTMuNDMxIDE2Ni41NjkgMTAwIDE1MCAxMDBaIiBmaWxsPSIjQ0NDQ0NDIi8+CjxwYXRoIGQ9Ik0xNTAgMTgwQzEzMy40MzEgMTgwIDEyMCAxOTMuNDMxIDEyMCAyMTBDMTIwIDIyNi41NjkgMTMzLjQzMSAyNDAgMTUwIDI0MEMxNjYuNTY5IDI0MCAxODAgMjI2LjU2OSAxODAgMjEwQzE4MCAxOTMuNDMxIDE2Ni41NjkgMTgwIDE1MCAxODBaIiBmaWxsPSIjQ0NDQ0NDIi8+Cjx0ZXh0IHg9IjE1MCIgeT0iMjgwIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBmaWxsPSIjOTk5OTk5IiBmb250LWZhbWlseT0iQXJpYWwiIGZvbnQtc2l6ZT0iMTQiPk5vIEltYWdlPC90ZXh0Pgo8L3N2Zz4K';
            productImage.alt = 'No Product Image Available';
        }
        
        const productDetailModal = new bootstrap.Modal(document.getElementById('productDetailModal'));
        productDetailModal.show();
    };
    
    // Generate product descriptions
    function generateProductDescription(product, category) {
        const productLower = product.toLowerCase();
        const categoryLower = category.toLowerCase();
        
        if (categoryLower.includes('beverages') || categoryLower.includes('juice')) {
            if (productLower.includes('aqua')) {
                return 'AQUA 1.5 L adalah air mineral murni dari pegunungan, cocok untuk konsumsi harian dan membantu menjaga hidrasi tubuh. Produk ini dikemas dalam botol plastik berkualitas tinggi yang aman untuk kesehatan.';
            } else if (productLower.includes('buavita')) {
                return 'Buavita Apple 250 ML adalah minuman jus apel segar yang kaya akan vitamin C dan serat alami. Terbuat dari apel pilihan dengan rasa yang segar dan manis, cocok untuk konsumsi sehari-hari dan menambah asupan nutrisi tubuh.';
            } else {
                return `${product} adalah minuman segar dari kategori ${category}. Produk ini diproduksi dengan standar kualitas tinggi dan cocok untuk konsumsi sehari-hari.`;
            }
        } else if (categoryLower.includes('cleaning') || categoryLower.includes('material')) {
            if (productLower.includes('mamalemon')) {
                return 'Mamalemon adalah pembersih serbaguna yang efektif membersihkan berbagai permukaan. Formulasi khusus dengan lemon memberikan aroma segar dan kemampuan membersihkan yang optimal.';
            } else {
                return `${product} adalah produk pembersih dari kategori ${category}. Produk ini dirancang khusus untuk memberikan hasil pembersihan yang optimal.`;
            }
        } else if (categoryLower.includes('dry') || categoryLower.includes('goods')) {
            if (productLower.includes('kecap')) {
                return 'Kecap manis ABC adalah saus kecap manis berkualitas tinggi yang terbuat dari kedelai pilihan. Memiliki rasa manis yang khas dan tekstur yang kental, cocok untuk berbagai masakan Indonesia.';
            } else {
                return `${product} adalah produk kering dari kategori ${category}. Produk ini memiliki kualitas tinggi dan cocok untuk berbagai keperluan dapur.`;
            }
        } else {
            return `${product} adalah produk berkualitas tinggi dari kategori ${category}. Produk ini diproduksi dengan standar kualitas yang baik dan cocok untuk berbagai keperluan.`;
        }
    }
    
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
            if (cells.length > 6) {
                cells[cells.length - 1].remove(); // Remove last column (Action)
            }
        });
        
        printWindow.document.write(`
            <!DOCTYPE html>
            <html>
            <head>
                <title>Outgoing Goods Report</title>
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
                    <h1>Outgoing Goods Report</h1>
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
