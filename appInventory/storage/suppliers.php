<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Storage']);
require_once __DIR__ . '/../lib/pagination.php';

// Sample data for seeding when DB empty
$sampleSuppliers = [
    [
        'code' => 'SA001',
        'name' => 'Alif Fresh',
        'address' => 'Jl. Belilibis Ruko',
        'phone' => '812345678'
    ],
    [
        'code' => 'SA002',
        'name' => 'Atun Peyek',
        'address' => '-',
        'phone' => '-'
    ],
    [
        'code' => 'SA003',
        'name' => 'Aneka Motor',
        'address' => 'Jl. Jend. Ahmad Yani',
        'phone' => '-'
    ],
    [
        'code' => 'SA004',
        'name' => 'PT Auto Samudera',
        'address' => 'Kwamki',
        'phone' => '-'
    ],
    [
        'code' => 'SA005',
        'name' => 'PT Astra Graphia',
        'address' => 'Jl. Megantara',
        'phone' => '-'
    ],
    [
        'code' => 'SB001',
        'name' => 'CV BUMI HARAPAN',
        'address' => 'Jl. Hasanuddin Gang',
        'phone' => '58468462'
    ],
    [
        'code' => 'SC001',
        'name' => 'Toko Cahaya Timika',
        'address' => 'Kwamki',
        'phone' => '-'
    ],
    [
        'code' => 'SC002',
        'name' => 'Cahaya Bone',
        'address' => 'Jl. Budi Utomo',
        'phone' => '-'
    ],
    [
        'code' => 'SC003',
        'name' => 'PT Central Cintra Nusanta',
        'address' => 'Jl. LIP Kuala Tembaga',
        'phone' => '-'
    ],
    [
        'code' => 'SG001',
        'name' => 'Gozali',
        'address' => '-',
        'phone' => '-'
    ]
];

// AJAX endpoint for checking duplicate supplier code
if (isset($_GET['check_duplicate_code']) && isset($_GET['code'])) {
    header('Content-Type: application/json');
    $code = trim($_GET['code'] ?? '');
    $exists = false;
    if ($code) {
        try {
            $row = query('SELECT id FROM suppliers WHERE code = ? LIMIT 1', [$code])->fetch();
            $exists = (bool)$row;
        } catch (Throwable $e) {
            $exists = false;
        }
    }
    echo json_encode(['exists' => $exists]);
    exit;
}

// Handle form submission (DB-backed)
$success_message = '';
$error_message = '';

// Check for success messages from URL parameters
if (isset($_GET['success'])) {
    switch ($_GET['success']) {
        case 'add':
            $success_message = 'Supplier berhasil ditambahkan!';
            break;
        case 'edit':
            $success_message = 'Supplier berhasil diperbarui!';
            break;
        case 'delete':
            $success_message = 'Supplier berhasil dihapus!';
            break;
    }
}

// Clear error message by default - only show errors from actual form submissions
$error_message = '';

// Force clear error message if no form submission
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $error_message = '';
}

// Function to validate supplier code format
function validate_supplier_code($code) {
    // Check if code starts with 'S'
    if (strpos($code, 'S') !== 0) {
        return ['valid' => false, 'message' => 'Kode supplier harus dimulai dengan huruf S'];
    }
    
    // Get the number part after 'S'
    $numberPart = substr($code, 1);
    
    // Check if number part is empty
    if (empty($numberPart)) {
        return ['valid' => false, 'message' => 'Kode supplier harus memiliki angka setelah S'];
    }
    
    // Check if number part contains only digits
    if (!preg_match('/^\d+$/', $numberPart)) {
        return ['valid' => false, 'message' => 'Setelah S, hanya angka yang diperbolehkan'];
    }
    
    return ['valid' => true, 'message' => ''];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && !empty($_POST['action'])) {
    if ($_POST['action'] === 'add_supplier') {
        $code = trim($_POST['code'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        
        if (!$code) {
            $error_message = 'Kode supplier harus diisi!';
        } elseif (!$name) {
            $error_message = 'Nama supplier harus diisi!';
        } else {
            // Validate code format
            $validation = validate_supplier_code($code);
            if (!$validation['valid']) {
                $error_message = $validation['message'];
            } else {
                try {
                    // Check if code already exists
                    $exists = query('SELECT id FROM suppliers WHERE code = ? LIMIT 1', [$code])->fetch();
                    if ($exists) {
                        $error_message = 'Kode supplier sudah terdaftar!';
                    } else {
                        query('INSERT INTO suppliers(code, name, address, phone) VALUES(?,?,?,?)', [
                            $code, $name, ($address !== '' ? $address : null), ($phone !== '' ? $phone : null)
                        ]);
                        header('Location: ' . $_SERVER['PHP_SELF'] . '?success=add');
                        exit;
                    }
                } catch (Throwable $e) {
                    $error_message = 'Gagal menambah supplier: ' . $e->getMessage();
                }
            }
        }
    } elseif ($_POST['action'] === 'edit_supplier') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if ($id && $name) {
            try {
                query('UPDATE suppliers SET name = ?, address = ?, phone = ? WHERE id = ?', [
                    $name, ($address !== '' ? $address : null), ($phone !== '' ? $phone : null), $id
                ]);
                header('Location: ' . $_SERVER['PHP_SELF'] . '?success=edit');
                exit;
            } catch (Throwable $e) {
                $error_message = 'Gagal memperbarui supplier: ' . $e->getMessage();
            }
        } else {
            $error_message = 'Nama supplier harus diisi!';
        }
    } elseif ($_POST['action'] === 'delete_supplier') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            try {
                // First detach references in item_movements to avoid FK error
                try {
                    query('UPDATE item_movements SET supplier_id = NULL WHERE supplier_id = ?', [$id]);
                } catch (Throwable $e) {
                    // ignore; proceed to delete
                }
                query('DELETE FROM suppliers WHERE id = ?', [$id]);
                header('Location: ' . $_SERVER['PHP_SELF'] . '?success=delete');
                exit;
            } catch (Throwable $e) {
                $error_message = 'Gagal menghapus supplier: ' . $e->getMessage();
            }
        } else {
            $error_message = 'ID supplier tidak valid!';
        }
    }
}

// Get pagination parameters
$paginationParams = get_pagination_params();
$page = $paginationParams['page'];
$perPage = $paginationParams['per_page'];

// Search functionality
$search = $_GET['search'] ?? '';

// Load suppliers from DB; seed from sample if table empty
$allSuppliers = [];
try {
    $existing = query('SELECT COUNT(*) AS c FROM suppliers')->fetch();
    if ((int)$existing['c'] === 0) {
        foreach ($sampleSuppliers as $s) {
            query('INSERT INTO suppliers(code, name, address, phone) VALUES(?,?,?,?)', [
                $s['code'], $s['name'], ($s['address'] !== '-' ? $s['address'] : null), ($s['phone'] !== '-' ? $s['phone'] : null)
            ]);
        }
    }
    
    $whereClause = '';
    $params = [];
    
    if ($search) {
        $whereClause = 'WHERE (COALESCE(code, CONCAT("S", LPAD(id, 3, "0"))) LIKE ? OR name LIKE ? OR address LIKE ? OR phone LIKE ?)';
        $searchTerm = '%' . $search . '%';
        $params = [$searchTerm, $searchTerm, $searchTerm, $searchTerm];
    }
    
    // Get total count
    $countQuery = 'SELECT COUNT(*) AS c FROM suppliers ' . $whereClause;
    $totalItems = (int) query($countQuery, $params)->fetch()['c'];
    
    // Calculate pagination info
    $paginationInfo = calculate_pagination($totalItems, $page, $perPage);
    
    // Fetch suppliers with pagination
    $rows = query(
        'SELECT id, COALESCE(code, CONCAT("S", LPAD(id, 3, "0"))) AS code, name, address, phone FROM suppliers ' . $whereClause . ' ORDER BY name LIMIT ? OFFSET ?',
        array_merge($params, [$perPage, $paginationInfo['offset']])
    )->fetchAll();
    
    foreach ($rows as $r) {
        $allSuppliers[] = [
            'id' => (int)$r['id'],
            'code' => $r['code'],
            'name' => $r['name'],
            'address' => $r['address'] ?? '-',
            'phone' => $r['phone'] ?? '-',
        ];
    }
    
    $filteredSuppliers = $allSuppliers;
} catch (Throwable $e) {
    // fallback: show sample only
    foreach ($sampleSuppliers as $s) {
        $allSuppliers[] = [
            'id' => 0,
            'code' => $s['code'],
            'name' => $s['name'],
            'address' => $s['address'],
            'phone' => $s['phone'],
        ];
    }
    $filteredSuppliers = $allSuppliers;
    $totalItems = count($allSuppliers);
    $paginationInfo = calculate_pagination($totalItems, $page, $perPage);
    $filteredSuppliers = paginate_array($filteredSuppliers, $page, $perPage);
}

ob_start();
?>

<?php if ($success_message): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($success_message) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<?php if ($error_message): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
    <i class="bi bi-exclamation-triangle me-2"></i><?= htmlspecialchars($error_message) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<!-- Supplier Navigation -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div class="d-flex gap-2">
        <button class="btn btn-primary" id="dataSupplierBtn">
            <i class="bi bi-table me-1"></i>Data Supplier
        </button>
        <button class="btn btn-secondary" id="addSupplierBtn">
            <i class="bi bi-plus-circle me-1"></i>Add Supplier
        </button>
    </div>
    <div class="col-md-4">
        <div class="input-group">
            <span class="input-group-text">
                <i class="bi bi-search"></i>
            </span>
            <input type="text" class="form-control" id="searchInput" placeholder="Search" value="<?= htmlspecialchars($search) ?>">
        </div>
    </div>
</div>

<!-- Data Supplier Table -->
<div id="dataSupplierSection">
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-primary">
                        <tr>
                            <th class="text-dark fw-bold">Code</th>
                            <th class="text-dark fw-bold">Supplier Name</th>
                            <th class="text-dark fw-bold">Alamat</th>
                            <th class="text-dark fw-bold">No Telp</th>
                            <th class="text-dark fw-bold">Action</th>
                        </tr>
                    </thead>
                    <tbody id="supplierTableBody">
                        <?php foreach ($filteredSuppliers as $supplier): ?>
                        <tr>
                            <td class="fw-bold"><?= htmlspecialchars($supplier['code']) ?></td>
                            <td><?= htmlspecialchars($supplier['name']) ?></td>
                            <td><?= htmlspecialchars($supplier['address']) ?></td>
                            <td><?= htmlspecialchars($supplier['phone']) ?></td>
                            <td>
                                <button class="btn btn-sm btn-success me-1" onclick="editSupplier(<?= (int)$supplier['id'] ?>, '<?= htmlspecialchars($supplier['code']) ?>', '<?= htmlspecialchars($supplier['name']) ?>', '<?= htmlspecialchars($supplier['address']) ?>', '<?= htmlspecialchars($supplier['phone']) ?>')" style="min-width: 35px; min-height: 35px;" title="Edit Supplier">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <button class="btn btn-sm btn-danger" onclick="deleteSupplier(<?= (int)$supplier['id'] ?>, '<?= htmlspecialchars($supplier['name']) ?>')" style="min-width: 35px; min-height: 35px;" title="Delete Supplier">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <?php if (empty($filteredSuppliers)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                <i class="bi bi-search fs-1 d-block mb-2"></i>
                                No suppliers found matching your search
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
</div>

<!-- Add Supplier Form -->
<div id="addSupplierSection" style="display: none;">
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h5 class="card-title text-primary mb-4">+ Add Supplier</h5>
            <form id="addSupplierForm" method="POST" action="">
                <input type="hidden" name="action" value="add_supplier">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="supplierCode" class="form-label">Supplier Code <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text" id="supplierCodePrefix" style="min-width: 40px; font-weight: bold;">S</span>
                            <input type="text" class="form-control" id="supplierCode" name="code" placeholder="001" required>
                        </div>
                        <small class="text-muted">Prefix "S" otomatis. Isi hanya angka setelah S.</small>
                        <div class="invalid-feedback" id="supplierCodeError"></div>
                    </div>
                    <div class="col-md-6">
                        <label for="supplierName" class="form-label">Supplier Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="supplierName" name="name" placeholder="e.g., Kios Amanah" required>
                    </div>
                    <div class="col-md-6">
                        <label for="supplierPhone" class="form-label">No. Tlp</label>
                        <input type="text" class="form-control" id="supplierPhone" name="phone" placeholder="e.g., 812345678">
                    </div>
                    <div class="col-md-6">
                        <label for="supplierAddress" class="form-label">Alamat</label>
                        <input type="text" class="form-control" id="supplierAddress" name="address" placeholder="e.g., Jl. Belilibis Ruko">
                    </div>
                </div>
                <div class="mt-4 d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-danger" onclick="resetAddForm()">
                        <i class="bi bi-trash me-1"></i>Reset
                    </button>
                    <button type="button" class="btn btn-warning" onclick="submitAddForm()">
                        <i class="bi bi-save me-1"></i>Save
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Supplier Modal -->
<div class="modal fade" id="editSupplierModal" tabindex="-1" aria-labelledby="editSupplierModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editSupplierModalLabel">Edit Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="editSupplierForm" method="POST" action="">
                    <input type="hidden" name="action" value="edit_supplier">
                    <input type="hidden" name="id" id="editSupplierId">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="editSupplierName" class="form-label">Supplier Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="editSupplierName" name="name" required>
                        </div>
                        <div class="col-md-6">
                            <label for="editSupplierPhone" class="form-label">No Telp</label>
                            <input type="text" class="form-control" id="editSupplierPhone" name="phone">
                        </div>
                        <div class="col-md-6">
                            <label for="editSupplierAddress" class="form-label">Alamat</label>
                            <input type="text" class="form-control" id="editSupplierAddress" name="address">
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="submitEditForm()">Save Changes</button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteSupplierModal" tabindex="-1" aria-labelledby="deleteSupplierModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteSupplierModalLabel">Delete Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Apakah Anda yakin ingin menghapus supplier <strong id="deleteSupplierName"></strong>?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" onclick="confirmDelete()">Delete</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const dataSupplierBtn = document.getElementById('dataSupplierBtn');
    const addSupplierBtn = document.getElementById('addSupplierBtn');
    const dataSupplierSection = document.getElementById('dataSupplierSection');
    const addSupplierSection = document.getElementById('addSupplierSection');
    const searchInput = document.getElementById('searchInput');
    const supplierTableBody = document.getElementById('supplierTableBody');
    
    let currentDeleteId = null;
    
    // Navigation functionality
    dataSupplierBtn.addEventListener('click', showDataSupplier);
    addSupplierBtn.addEventListener('click', showAddSupplier);
    
    function showDataSupplier() {
        dataSupplierSection.style.display = 'block';
        addSupplierSection.style.display = 'none';
        dataSupplierBtn.classList.remove('btn-secondary');
        dataSupplierBtn.classList.add('btn-primary');
        addSupplierBtn.classList.remove('btn-primary');
        addSupplierBtn.classList.add('btn-secondary');
    }
    
    function showAddSupplier() {
        dataSupplierSection.style.display = 'none';
        addSupplierSection.style.display = 'block';
        addSupplierBtn.classList.remove('btn-secondary');
        addSupplierBtn.classList.add('btn-primary');
        dataSupplierBtn.classList.remove('btn-primary');
        dataSupplierBtn.classList.add('btn-secondary');
    }
    
    // Search functionality
    searchInput.addEventListener('input', function() {
        const searchTerm = this.value.toLowerCase();
        const rows = supplierTableBody.querySelectorAll('tr');
        
        rows.forEach(row => {
            const code = row.cells[0].textContent.toLowerCase();
            const name = row.cells[1].textContent.toLowerCase();
            const address = row.cells[2].textContent.toLowerCase();
            const phone = row.cells[3].textContent.toLowerCase();
            
            if (code.includes(searchTerm) || name.includes(searchTerm) || address.includes(searchTerm) || phone.includes(searchTerm)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
        
        // Show "no results" message if all rows are hidden
        const visibleRows = Array.from(rows).filter(row => row.style.display !== 'none');
        const noResultsRow = document.querySelector('tbody tr td[colspan="5"]');
        
        if (visibleRows.length === 0 && searchTerm !== '') {
            if (!noResultsRow) {
                const tbody = document.querySelector('tbody');
                const newRow = document.createElement('tr');
                newRow.innerHTML = '<td colspan="5" class="text-center text-muted py-4"><i class="bi bi-search fs-1 d-block mb-2"></i>No suppliers found matching your search</td>';
                tbody.appendChild(newRow);
            }
        } else if (noResultsRow) {
            noResultsRow.parentElement.remove();
        }
    });
    
    // Show data supplier by default
    showDataSupplier();
});

// Global functions (outside DOMContentLoaded)
let currentDeleteId = null;
    
    // Edit supplier function
function editSupplier(id, code, name, address, phone) {
    try {
        document.getElementById('editSupplierId').value = id;
        document.getElementById('editSupplierName').value = name;
        document.getElementById('editSupplierPhone').value = phone;
        document.getElementById('editSupplierAddress').value = address;
        
        const editModalElement = document.getElementById('editSupplierModal');
        
        if (editModalElement) {
            if (typeof bootstrap !== 'undefined') {
                const editModal = new bootstrap.Modal(editModalElement);
        editModal.show();
            } else {
                // Fallback: show modal manually
                editModalElement.style.display = 'block';
                editModalElement.classList.add('show');
                document.body.classList.add('modal-open');
            }
        }
    } catch (error) {
        console.error('Error in editSupplier:', error);
    }
}
    
    // Submit edit form
function submitEditForm() {
        document.getElementById('editSupplierForm').submit();
}
    
    // Delete supplier function
function deleteSupplier(id, name) {
    try {
        currentDeleteId = id;
        document.getElementById('deleteSupplierName').textContent = name;
        
        const deleteModalElement = document.getElementById('deleteSupplierModal');
        
        if (deleteModalElement) {
            if (typeof bootstrap !== 'undefined') {
                const deleteModal = new bootstrap.Modal(deleteModalElement);
        deleteModal.show();
            } else {
                // Fallback: show modal manually
                deleteModalElement.style.display = 'block';
                deleteModalElement.classList.add('show');
                document.body.classList.add('modal-open');
            }
        }
    } catch (error) {
        console.error('Error in deleteSupplier:', error);
    }
}
    
    // Confirm delete
function confirmDelete() {
        if (currentDeleteId !== null) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="delete_supplier">
                <input type="hidden" name="id" value="${currentDeleteId}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
}

// Add supplier form functions
function resetAddForm() {
    document.getElementById('addSupplierForm').reset();
    const codeInput = document.getElementById('supplierCode');
    if (codeInput) {
        codeInput.classList.remove('is-invalid');
        const codeError = document.getElementById('supplierCodeError');
        if (codeError) codeError.textContent = '';
    }
}

function submitAddForm() {
    const form = document.getElementById('addSupplierForm');
    const codeInput = document.getElementById('supplierCode');
    const codeError = document.getElementById('supplierCodeError');
    const codeValue = codeInput.value.trim();
    
    // Validate code format
    if (!codeValue) {
        codeInput.classList.add('is-invalid');
        if (codeError) codeError.textContent = 'Kode supplier harus diisi!';
        codeInput.focus();
        return false;
    }
    
    // Check if code contains only digits
    if (!/^\d+$/.test(codeValue)) {
        codeInput.classList.add('is-invalid');
        if (codeError) codeError.textContent = 'Setelah S, hanya angka yang diperbolehkan';
        codeInput.focus();
        return false;
    }
    
    // Construct full code
    const fullCode = 'S' + codeValue;
    
    // Check for duplicate code via AJAX
    fetch('?check_duplicate_code=1&code=' + encodeURIComponent(fullCode))
        .then(response => response.json())
        .then(data => {
            if (data.exists) {
                codeInput.classList.add('is-invalid');
                if (codeError) codeError.textContent = 'Kode supplier sudah terdaftar!';
                codeInput.focus();
            } else {
                // Set full code to hidden input or modify form
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'code';
                hiddenInput.value = fullCode;
                form.appendChild(hiddenInput);
                
                // Remove the visible input from form submission
                codeInput.name = '';
                
                if (form.checkValidity()) {
                    form.submit();
                } else {
                    form.reportValidity();
                }
            }
        })
        .catch(() => {
            // If AJAX fails, proceed with validation
            if (form.checkValidity()) {
                // Set full code
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'code';
                hiddenInput.value = fullCode;
                form.appendChild(hiddenInput);
                codeInput.name = '';
                form.submit();
            } else {
                form.reportValidity();
            }
        });
    
    return false;
}

// Handle supplier code input - only allow numbers
document.addEventListener('DOMContentLoaded', function() {
    const supplierCodeInput = document.getElementById('supplierCode');
    if (supplierCodeInput) {
        supplierCodeInput.addEventListener('input', function() {
            // Remove any non-digit characters
            this.value = this.value.replace(/\D/g, '');
            this.classList.remove('is-invalid');
            const codeError = document.getElementById('supplierCodeError');
            if (codeError) codeError.textContent = '';
        });
    }
});
</script>

<?php 
$GLOBALS['content'] = ob_get_clean(); 
require __DIR__.'/../layout.php'; 
?>