<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Storage','Finance']);
require_once __DIR__ . '/../lib/pagination.php';

// Function to determine stock status
function getStockStatus($stock, $minStock) {
    if ($stock == 0) {
        return ['status' => 'Out of Stock', 'class' => 'bg-danger'];
    } elseif ($stock <= $minStock) {
        return ['status' => 'Low Stock', 'class' => 'bg-warning'];
    } else {
        return ['status' => 'Good', 'class' => 'bg-success'];
    }
}

// Get pagination parameters
$paginationParams = get_pagination_params();
$page = $paginationParams['page'];
$perPage = $paginationParams['per_page'];

// Search functionality
$search = $_GET['search'] ?? '';

// Load items from database
$items = [];
try {
    $whereClause = '';
    $params = [];
    
    if ($search) {
        $whereClause = 'WHERE (i.name LIKE ? OR i.sku LIKE ? OR c.name LIKE ?)';
        $searchTerm = '%' . $search . '%';
        $params = [$searchTerm, $searchTerm, $searchTerm];
    }
    
    // Get total count
    $countQuery = 'SELECT COUNT(*) AS c FROM items i LEFT JOIN categories c ON c.id = i.category_id LEFT JOIN v_item_stock v ON v.item_id = i.id ' . $whereClause;
    $totalItems = (int) query($countQuery, $params)->fetch()['c'];
    
    // Calculate pagination info
    $paginationInfo = calculate_pagination($totalItems, $page, $perPage);
    
    // Fetch items with pagination
    $rows = query(
        'SELECT i.sku AS code, i.name AS product, COALESCE(c.name, "-") AS category, i.unit,
                COALESCE(v.stock, 0) AS stock, COALESCE(i.stock_min, 0) AS min_stock
         FROM items i
         LEFT JOIN categories c ON c.id = i.category_id
         LEFT JOIN v_item_stock v ON v.item_id = i.id
         ' . $whereClause . '
         ORDER BY i.name
         LIMIT ? OFFSET ?',
        array_merge($params, [$perPage, $paginationInfo['offset']])
    )->fetchAll();
    
    foreach ($rows as $r) {
        $items[] = [
            'code' => $r['code'],
            'product' => $r['product'],
            'category' => $r['category'],
            'unit' => $r['unit'],
            'stock' => (float)$r['stock'],
            'min_stock' => (float)$r['min_stock']
        ];
    }
    
    $filteredItems = $items;
} catch (Throwable $e) {
    // If query fails, items array will remain empty
    $filteredItems = [];
    $totalItems = 0;
    $paginationInfo = calculate_pagination(0, $page, $perPage);
}

ob_start();
?>

<!-- Search Bar -->
<div class="row mb-4">
    <div class="col-md-6">
        <div class="input-group">
            <span class="input-group-text">
                <i class="bi bi-search"></i>
            </span>
            <input type="text" class="form-control" id="searchInput" placeholder="Search" value="<?= htmlspecialchars($search) ?>">
        </div>
    </div>
</div>

<!-- Stock Table -->
<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-primary">
                    <tr>
                        <th class="text-white fw-bold">Code</th>
                        <th class="text-white fw-bold">Product</th>
                        <th class="text-white fw-bold">Category</th>
                        <th class="text-white fw-bold">Unit</th>
                        <th class="text-white fw-bold">Stock on Hand</th>
                        <th class="text-white fw-bold">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($filteredItems as $item): 
                        $status = getStockStatus($item['stock'], $item['min_stock']);
                    ?>
                    <tr>
                        <td class="fw-bold"><?= htmlspecialchars($item['code']) ?></td>
                        <td><?= htmlspecialchars($item['product']) ?></td>
                        <td><?= htmlspecialchars($item['category']) ?></td>
                        <td><?= htmlspecialchars($item['unit']) ?></td>
                        <td class="fw-bold"><?= number_format($item['stock']) ?></td>
                        <td>
                            <span class="badge <?= $status['class'] ?> text-white">
                                <?= $status['status'] ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    
                    <?php if (empty($filteredItems)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">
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

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('searchInput');
    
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
        const noResultsRow = document.querySelector('tbody tr td[colspan="6"]');
        
        if (visibleRows.length === 0 && searchTerm !== '') {
            if (!noResultsRow) {
                const tbody = document.querySelector('tbody');
                const newRow = document.createElement('tr');
                newRow.innerHTML = '<td colspan="6" class="text-center text-muted py-4"><i class="bi bi-search fs-1 d-block mb-2"></i>No items found matching your search</td>';
                tbody.appendChild(newRow);
            }
        } else if (noResultsRow) {
            noResultsRow.parentElement.remove();
        }
    });
});
</script>

<?php 
$GLOBALS['content'] = ob_get_clean(); 
require __DIR__.'/../layout.php'; 
?>