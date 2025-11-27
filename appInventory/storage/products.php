<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Storage']);
require_once __DIR__ . '/../lib/pagination.php';
require_once __DIR__ . '/../lib/item_code_helper.php';

// Seed helpers for categories and units (if empty)
function ensure_categories_units(): void {
    try {
        $catSeed = ['Beverages & Juice','Cleaning Material','Dry Goods','Stationery','Maintenance'];
        $cats = query('SELECT COUNT(*) AS c FROM categories')->fetch();
        if ((int)$cats['c'] === 0) {
            foreach ($catSeed as $c) {
                query('INSERT INTO categories(name) VALUES(?)', [$c]);
            }
        } else {
            // Ensure all required categories exist even if table already populated
            $existing = query('SELECT name FROM categories')->fetchAll();
            $existingNames = array_map(function($r){ return strtolower(trim($r['name'])); }, $existing);
            foreach ($catSeed as $cname) {
                if (!in_array(strtolower($cname), $existingNames)) {
                    query('INSERT INTO categories(name) VALUES(?)', [$cname]);
                }
            }
        }
    } catch (Throwable $e) {}
    try {
        $uns = query('SELECT COUNT(*) AS c FROM units')->fetch();
        if ((int)$uns['c'] === 0) {
            foreach ([['BTL','Bottle'],['Pack','Pack'],['Kg','Kilogram'],['Pcs','Pieces'],['Box','Box']] as $u) {
                query('INSERT INTO units(code, name) VALUES(?,?)', [$u[0], $u[1]]);
            }
        }
    } catch (Throwable $e) {}
}

// Use helper for category prefix mapping
$categoryPrefixMap = get_category_prefix_map();

$success = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_product') {
    $sku = trim($_POST['sku'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    if ($sku && $name && $category) {
        try {
            // Validate item code format
            $validation = validate_item_code($sku, $category);
            if (!$validation['valid']) {
                $error = $validation['message'];
            } else {
                ensure_categories_units();
                $cat = query('SELECT id FROM categories WHERE name=? LIMIT 1', [$category])->fetch();
                if (!$cat) { query('INSERT INTO categories(name) VALUES(?)', [$category]); $catId = (int)db()->lastInsertId(); } else { $catId = (int)$cat['id']; }
                $exists = query('SELECT id FROM items WHERE sku=? LIMIT 1', [$sku])->fetch();
                if ($exists) { 
                    $error = 'Kode barang sudah terdaftar.';
                } else {
                    query('INSERT INTO items(sku, name, category_id, unit, price, stock_min) VALUES(?,?,?,?,?,?)', [$sku, $name, $catId, 'pcs', 0, 0]);
                    $success = 'Product added';
                }
            }
        } catch (Throwable $e) { $error = 'Error: '.$e->getMessage(); }
    }
    } elseif ($action === 'update_product') {
        $sku = trim($_POST['sku'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        if ($sku && $name && $category) {
            try {
                $cat = query('SELECT id FROM categories WHERE name=? LIMIT 1', [$category])->fetch();
                if (!$cat) { query('INSERT INTO categories(name) VALUES(?)', [$category]); $catId = (int)db()->lastInsertId(); } else { $catId = (int)$cat['id']; }
                query('UPDATE items SET name = ?, category_id = ? WHERE sku = ? LIMIT 1', [$name, $catId, $sku]);
                $success = 'Product updated';
            } catch (Throwable $e) { $success = 'Error: '.$e->getMessage(); }
        }
    } elseif ($action === 'delete_product') {
        $sku = trim($_POST['sku'] ?? '');
        if ($sku) {
            try {
                // Try hard delete; if blocked, remove dependent movements then delete
                $deleted = false;
                try {
                    query('DELETE FROM items WHERE sku = ? LIMIT 1', [$sku]);
                    $deleted = true;
                } catch (Throwable $e1) {
                    // Resolve item id, delete movements, then delete item
                    $row = query('SELECT id FROM items WHERE sku = ? LIMIT 1', [$sku])->fetch();
                    if ($row) {
                        $itemId = (int)$row['id'];
                        // Delete movements for this item
                        query('DELETE FROM item_movements WHERE item_id = ?', [$itemId]);
                        // Attempt deleting item again
                        query('DELETE FROM items WHERE id = ? LIMIT 1', [$itemId]);
                        $deleted = true;
                    }
                }
                $success = $deleted ? 'Product deleted' : 'Unable to delete product';
            } catch (Throwable $e) {
                $success = 'Unable to delete: ' . $e->getMessage();
            }
        }
    }
}

// AJAX endpoint for checking duplicate code
if (isset($_GET['check_duplicate']) && isset($_GET['code'])) {
    header('Content-Type: application/json');
    $code = trim($_GET['code'] ?? '');
    $exists = false;
    if ($code) {
        try {
            $row = query('SELECT id FROM items WHERE sku = ? LIMIT 1', [$code])->fetch();
            $exists = (bool)$row;
        } catch (Throwable $e) {
            $exists = false;
        }
    }
    echo json_encode(['exists' => $exists]);
    exit;
}

// Get pagination parameters
$paginationParams = get_pagination_params();
$page = $paginationParams['page'];
$perPage = $paginationParams['per_page'];

// Load lists
ensure_categories_units();
$categories = query('SELECT name FROM categories ORDER BY name')->fetchAll();

// Get total count
$totalItems = (int) query('SELECT COUNT(*) AS c FROM items i')->fetch()['c'];

// Calculate pagination info
$paginationInfo = calculate_pagination($totalItems, $page, $perPage);

// Fetch items with pagination
$items = query(
    'SELECT i.sku, i.name, COALESCE(c.name, "-") AS category
     FROM items i 
     LEFT JOIN categories c ON c.id=i.category_id 
     ORDER BY i.name 
     LIMIT ? OFFSET ?',
    [$perPage, $paginationInfo['offset']]
)->fetchAll();

ob_start();
?>
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body d-flex justify-content-between align-items-center">
    <h5 class="mb-0 fw-bold">Product Data</h5>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addProductModal"><i class="bi bi-plus-circle me-1"></i>Add Product</button>
  </div>
</div>

<?php if ($success): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
  <?= htmlspecialchars($success) ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
  <?= htmlspecialchars($error) ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-primary">
          <tr>
            <th class="text-white fw-bold">Code</th>
            <th class="text-white fw-bold">Product</th>
            <th class="text-white fw-bold">Category</th>
            <th class="text-white fw-bold text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$items): ?>
          <tr><td colspan="4" class="text-center text-muted py-4">No products</td></tr>
          <?php else: foreach ($items as $it): ?>
          <tr>
            <td class="fw-bold"><?= htmlspecialchars($it['sku']) ?></td>
            <td><?= htmlspecialchars($it['name']) ?></td>
            <td><?= htmlspecialchars($it['category']) ?></td>
            <td class="text-end">
              <div class="btn-group">
                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editProductModal" data-sku="<?= htmlspecialchars($it['sku']) ?>" data-name="<?= htmlspecialchars($it['name']) ?>" data-category="<?= htmlspecialchars($it['category']) ?>">
                  <i class="bi bi-pencil"></i>
                </button>
                <form method="post" onsubmit="return confirm('Delete this product?');">
                  <input type="hidden" name="action" value="delete_product">
                  <input type="hidden" name="sku" value="<?= htmlspecialchars($it['sku']) ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-trash"></i>
                  </button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    
    <!-- Pagination -->
    <?php if ($paginationInfo['total_pages'] > 1): ?>
    <div class="card-footer">
      <?= render_pagination($paginationInfo, get_current_page_url()) ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<div class="modal fade" id="addProductModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Add Product</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="post" id="addProductForm" onsubmit="return validateAddProductForm()">
        <input type="hidden" name="action" value="add_product">
        <input type="hidden" name="sku" id="addSkuHidden">
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Category <span class="text-danger">*</span></label>
            <select class="form-select" name="category" id="addCategory" required>
              <option value="">Select Category</option>
              <?php foreach ($categories as $c): ?>
              <option value="<?= htmlspecialchars($c['name']) ?>"><?= htmlspecialchars($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <small class="text-muted">Pilih kategori terlebih dahulu untuk mendapatkan prefix kode</small>
          </div>
          <div class="mb-3">
            <label class="form-label">Item Code <span class="text-danger">*</span></label>
            <div class="input-group">
              <span class="input-group-text" id="addPrefixDisplay" style="min-width: 60px; font-weight: bold;">-</span>
              <input type="text" class="form-control" id="addSku" placeholder="001" required>
            </div>
            <small class="text-muted">Prefix akan otomatis terisi berdasarkan kategori. Isi hanya angka setelah prefix.</small>
            <div class="invalid-feedback" id="addSkuError"></div>
          </div>
          <div class="mb-3">
            <label class="form-label">Product Name <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="name" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Add Product</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="editProductModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Edit Product</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="post">
        <input type="hidden" name="action" value="update_product">
        <input type="hidden" name="sku" id="editSku">
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Code (SKU)</label>
            <input type="text" class="form-control" id="editSkuDisplay" readonly>
          </div>
          <div class="mb-3">
            <label class="form-label">Product Name <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="name" id="editName" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Category <span class="text-danger">*</span></label>
            <select class="form-select" name="category" id="editCategory" required>
              <option value="">Select Category</option>
              <?php foreach ($categories as $c): ?>
              <option value="<?= htmlspecialchars($c['name']) ?>"><?= htmlspecialchars($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <small class="text-muted">Catatan: Mengubah kategori tidak akan mengubah kode barang yang sudah ada.</small>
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

<script>
// Category to prefix mapping (from helper)
<?= get_category_prefix_map_js() ?>

// Function to validate item code format
function validateItemCode(code, category) {
    const prefix = categoryPrefixMap[category] || '';
    if (!prefix) {
        return { valid: false, message: 'Kategori tidak memiliki prefix yang valid' };
    }
    
    // Check if code starts with prefix
    if (!code.startsWith(prefix)) {
        return { valid: false, message: 'Kode harus dimulai dengan prefix ' + prefix };
    }
    
    // Get the number part after prefix
    const numberPart = code.substring(prefix.length);
    
    // Check if number part is empty
    if (numberPart === '') {
        return { valid: false, message: 'Kode harus memiliki angka setelah prefix' };
    }
    
    // Check if number part contains only digits
    if (!/^\d+$/.test(numberPart)) {
        return { valid: false, message: 'Setelah prefix, hanya angka yang diperbolehkan' };
    }
    
    return { valid: true, message: '' };
}

// Function to format item code input (only allow numbers after prefix)
function formatItemCodeInput(input, prefix) {
    // Remove any non-digit characters
    let value = input.value.replace(/\D/g, '');
    input.value = value;
    
    // Update the full code display
    const fullCode = prefix + value;
    return fullCode;
}

// Add Product Modal - Category change handler
document.addEventListener('DOMContentLoaded', function() {
    const addCategorySelect = document.getElementById('addCategory');
    const addPrefixDisplay = document.getElementById('addPrefixDisplay');
    const addSkuInput = document.getElementById('addSku');
    const addSkuError = document.getElementById('addSkuError');
    
    if (addCategorySelect && addPrefixDisplay && addSkuInput) {
        // Handle category change
        addCategorySelect.addEventListener('change', function() {
            const category = this.value;
            const prefix = categoryPrefixMap[category] || '';
            
            if (prefix) {
                addPrefixDisplay.textContent = prefix;
                addSkuInput.value = '';
                addSkuInput.placeholder = '001';
                addSkuInput.classList.remove('is-invalid');
                addSkuError.textContent = '';
            } else {
                addPrefixDisplay.textContent = '-';
                addSkuInput.value = '';
                addSkuInput.placeholder = 'Pilih kategori terlebih dahulu';
            }
        });
        
        // Handle SKU input - only allow numbers
        addSkuInput.addEventListener('input', function() {
            const category = addCategorySelect.value;
            const prefix = categoryPrefixMap[category] || '';
            
            if (!prefix) {
                this.value = '';
                return;
            }
            
            // Remove any non-digit characters
            let value = this.value.replace(/\D/g, '');
            this.value = value;
            
            // Validate format
            const fullCode = prefix + value;
            const validation = validateItemCode(fullCode, category);
            
            if (value && !validation.valid) {
                this.classList.add('is-invalid');
                addSkuError.textContent = validation.message;
            } else {
                this.classList.remove('is-invalid');
                addSkuError.textContent = '';
            }
        });
        
        // Check for duplicate code on blur
        addSkuInput.addEventListener('blur', function() {
            const category = addCategorySelect.value;
            const prefix = categoryPrefixMap[category] || '';
            const numberPart = this.value;
            
            if (!prefix || !numberPart) return;
            
            const fullCode = prefix + numberPart;
            
            // Check duplicate via AJAX
            fetch('?check_duplicate=1&code=' + encodeURIComponent(fullCode))
                .then(response => response.json())
                .then(data => {
                    if (data.exists) {
                        addSkuInput.classList.add('is-invalid');
                        addSkuError.textContent = 'Kode barang sudah terdaftar.';
                    }
                })
                .catch(err => console.error('Error checking duplicate:', err));
        });
        
        // Reset form when modal is closed
        const addModal = document.getElementById('addProductModal');
        if (addModal) {
            addModal.addEventListener('hidden.bs.modal', function() {
                addCategorySelect.value = '';
                addPrefixDisplay.textContent = '-';
                addSkuInput.value = '';
                addSkuInput.placeholder = '001';
                addSkuInput.classList.remove('is-invalid');
                addSkuError.textContent = '';
                if (addSkuHidden) addSkuHidden.value = '';
            });
        }
        
        // Validate before form submit
        window.validateAddProductForm = function() {
            const category = addCategorySelect.value;
            const prefix = categoryPrefixMap[category] || '';
            const numberPart = addSkuInput.value;
            
            if (!category) {
                alert('Pilih kategori terlebih dahulu');
                addCategorySelect.focus();
                return false;
            }
            
            if (!prefix) {
                alert('Kategori yang dipilih tidak memiliki prefix yang valid');
                return false;
            }
            
            if (!numberPart) {
                alert('Isi angka setelah prefix');
                addSkuInput.focus();
                return false;
            }
            
            const fullCode = prefix + numberPart;
            const validation = validateItemCode(fullCode, category);
            
            if (!validation.valid) {
                alert(validation.message);
                addSkuInput.focus();
                return false;
            }
            
            // Set the full code to hidden input
            if (addSkuHidden) {
                addSkuHidden.value = fullCode;
            }
            
            return true;
        };
    }
    
    // Edit Product Modal
    var editModal = document.getElementById('editProductModal');
    if (editModal) {
        editModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget;
            var sku = button.getAttribute('data-sku');
            var name = button.getAttribute('data-name');
            var category = button.getAttribute('data-category');

            document.getElementById('editSku').value = sku;
            document.getElementById('editSkuDisplay').value = sku;
            document.getElementById('editName').value = name;
            document.getElementById('editCategory').value = category;
        });
    }
});
</script>

<?php $GLOBALS['content'] = ob_get_clean(); require __DIR__ . '/../layout.php'; ?>


