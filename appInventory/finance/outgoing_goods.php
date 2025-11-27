<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Storage','Finance']);
require_once __DIR__ . '/../lib/pagination.php';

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


<!-- Card 1 - Outgoing Goods Actions -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold">Outgoing Goods</h5>
            <div class="d-flex gap-2">
               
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
                    <input type="text" class="form-control" id="searchInput" placeholder="Search by code, product, category, or description" value="<?= htmlspecialchars($search) ?>">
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

<!-- Date Picker Modal -->
<div class="modal fade" id="datePickerModal" tabindex="-1" aria-labelledby="datePickerModalLabel" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-sm modal-dialog-centered d-flex justify-content-center align-items-center" style="min-height: 100vh;">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="datePickerModalLabel">Select Date</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="datePicker"></div>
            </div>
        </div>
    </div>
</div>

<script>
// Generate product descriptions function (must be global)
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
    
// Product Detail Modal function (must be global)
window.showProductDetail = function(code, product, category, unit, amount, usageDescription = '') {
    try {
        const productCodeNameEl = document.getElementById('productCodeName');
        const productCategoryEl = document.getElementById('productCategory');
        const productUnitEl = document.getElementById('productUnit');
        const productAmountEl = document.getElementById('productAmount');
        const productDescriptionEl = document.getElementById('productDescription');
        const productImageEl = document.getElementById('productImage');
        
        if (!productCodeNameEl || !productCategoryEl || !productUnitEl || !productAmountEl || !productDescriptionEl || !productImageEl) {
            console.error('Modal elements not found');
            return;
        }
        
        productCodeNameEl.value = code + ' | ' + product;
        productCategoryEl.value = category;
        productUnitEl.value = unit;
        productAmountEl.value = amount.toLocaleString();
        
        // Show usage description if provided, otherwise generate product description
        if (usageDescription && usageDescription.trim() !== '') {
            productDescriptionEl.value = 'Alasan Pengeluaran: ' + usageDescription;
        } else {
            const description = generateProductDescription(product, category);
            productDescriptionEl.value = description;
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
    } catch (error) {
        console.error('Error showing product detail:', error);
        alert('Error showing product detail: ' + error.message);
    }
};

document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('searchInput');
    
    // Search functionality
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const tableRows = document.querySelectorAll('tbody tr');
            
            tableRows.forEach(row => {
                const code = row.cells[0]?.textContent.toLowerCase() || '';
                const product = row.cells[1]?.textContent.toLowerCase() || '';
                const category = row.cells[2]?.textContent.toLowerCase() || '';
                const description = row.cells[6]?.textContent.toLowerCase() || '';
                
                if (code.includes(searchTerm) || product.includes(searchTerm) || category.includes(searchTerm) || description.includes(searchTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
            
            // Show "no results" message if all rows are hidden
            const visibleRows = Array.from(tableRows).filter(row => row.style.display !== 'none');
            const noResultsRow = document.querySelector('tbody tr td[colspan="8"]');
            
            if (visibleRows.length === 0 && searchTerm !== '') {
                if (!noResultsRow) {
                    const tbody = document.querySelector('tbody');
                    if (tbody) {
                        const newRow = document.createElement('tr');
                        newRow.innerHTML = '<td colspan="8" class="text-center text-muted py-4"><i class="bi bi-search fs-1 d-block mb-2"></i>No items found matching your search</td>';
                        tbody.appendChild(newRow);
                    }
                }
            } else if (noResultsRow) {
                noResultsRow.parentElement.remove();
            }
        });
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
            if (cells.length > 7) {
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
