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

// Load incoming goods from database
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
                COALESCE(c.name, "-") AS category, i.unit, DATE_FORMAT(im.moved_at, "%d/%m/%Y") AS date,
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


<!-- Card 1 - Incoming Goods Actions -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold">Incoming Goods</h5>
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
                            <button class="btn btn-sm btn-outline-primary" onclick="showProductDetail('<?= htmlspecialchars($item['code']) ?>', '<?= htmlspecialchars($item['product']) ?>', '<?= htmlspecialchars($item['category']) ?>', '<?= htmlspecialchars($item['supplier']) ?>', <?= $item['amount'] ?>)">
                                <i class="bi bi-eye me-1"></i>View
                            </button>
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
                            <label for="productName" class="form-label">Product Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="productName" name="product_name" placeholder="e.g., Aqua 1.5L" required>
                        </div>
                        <div class="col-md-6">
                            <label for="supplier" class="form-label">Supplier <span class="text-danger">*</span></label>
                            <select class="form-select" id="supplier" name="supplier" required>
                                <option value="">Select Supplier</option>
                                <option value="Kios Amanah">Kios Amanah</option>
                                <option value="Supplier ABC">Supplier ABC</option>
                                <option value="Supplier XYZ">Supplier XYZ</option>
                                <option value="PT Maju Jaya">PT Maju Jaya</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="category" class="form-label">Category <span class="text-danger">*</span></label>
                            <select class="form-select" id="category" name="category" required>
                                <option value="">Select Category</option>
                                <option value="Beverages & Juice">Beverages & Juice</option>
                                <option value="Cleaning Material">Cleaning Material</option>
                                <option value="Dry Goods">Dry Goods</option>
                                <option value="Stationery">Stationery</option>
                                <option value="Maintenance">Maintenance</option>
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
                                <option value="Box">Box</option>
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
    
    // Reset form
    resetBtn.addEventListener('click', function() {
        addIncomingForm.reset();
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
    
    // Save incoming goods
    saveBtn.addEventListener('click', function() {
        // Validate date
        if (!validateDate(dateInput, 'dateError')) {
            alert('Date tidak boleh tanggal yang sudah lewat.');
            return;
        }
        
        if (addIncomingForm.checkValidity()) {
            // Submit the form
            addIncomingForm.submit();
        } else {
            addIncomingForm.reportValidity();
        }
    });
    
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
        
        // Remove action column for PDF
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
                <title>Incoming Goods Report</title>
                <style>
                    body { font-family: Arial, sans-serif; margin: 20px; }
                    h1 { color: #333; text-align: center; margin-bottom: 30px; }
                    table { width: 100%; border-collapse: collapse; margin-top: 20px; }
                    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                    th { background-color: #f2f2f2; font-weight: bold; }
                    .footer { margin-top: 30px; text-align: center; font-size: 12px; color: #666; }
                </style>
            </head>
            <body>
                <h1>Incoming Goods Report</h1>
                <p><strong>Generated on:</strong> ${new Date().toLocaleDateString()}</p>
                ${tableClone.outerHTML}
                <div class="footer">
                    <p>This report was generated from the Inventory Management System</p>
                </div>
            </body>
            </html>
        `);
        
        printWindow.document.close();
        printWindow.focus();
        
        // Wait for content to load, then print
        setTimeout(() => {
            printWindow.print();
            printWindow.close();
        }, 500);
    };
});
</script>

<?php 
$GLOBALS['content'] = ob_get_clean(); 
require __DIR__.'/../layout.php'; 
?>