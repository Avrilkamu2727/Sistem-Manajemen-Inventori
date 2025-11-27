<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['storage']);
require_once __DIR__ . '/../lib/pagination.php';

// Receiving Report (Goods Received)
$suppliers = query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll();

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$supplierId = isset($_GET['supplier_id']) && $_GET['supplier_id'] !== '' ? (int)$_GET['supplier_id'] : null;

// Get pagination parameters
$paginationParams = get_pagination_params();
$page = $paginationParams['page'];
$perPage = $paginationParams['per_page'];

$params = ['IN', $from, $to];
$where = 'm.type = ? AND DATE(m.moved_at) BETWEEN ? AND ?';
if ($supplierId) { $where .= ' AND m.supplier_id = ?'; $params[] = $supplierId; }

// Get total count
$countQuery = "SELECT COUNT(*) AS c FROM item_movements m 
               LEFT JOIN items i ON i.id = m.item_id 
               LEFT JOIN suppliers s ON s.id = m.supplier_id 
               WHERE $where";
$totalItems = (int) query($countQuery, $params)->fetch()['c'];

// Calculate pagination info
$paginationInfo = calculate_pagination($totalItems, $page, $perPage);

// Fetch items with pagination
$rows = query(
  "SELECT m.moved_at, m.ref_no, m.notes, m.qty, i.unit, i.sku, i.name AS item_name, s.name AS supplier, s.id AS supplier_id
   FROM item_movements m
   LEFT JOIN items i ON i.id = m.item_id
   LEFT JOIN suppliers s ON s.id = m.supplier_id
   WHERE $where
   ORDER BY m.moved_at DESC, m.id DESC
   LIMIT ? OFFSET ?",
  array_merge($params, [$perPage, $paginationInfo['offset']])
)->fetchAll();

// Group by date and supplier
$grouped = [];
foreach ($rows as $r) {
    $date = date('Y-m-d', strtotime($r['moved_at']));
    $supplier = $r['supplier'] ?? 'Unknown';
    $supplierId = $r['supplier_id'] ?? 0;
    $key = $date . '|' . $supplierId . '|' . $supplier;
    
    if (!isset($grouped[$key])) {
        $grouped[$key] = [
            'date' => $date,
            'supplier' => $supplier,
            'supplier_id' => $supplierId,
            'total_qty' => 0,
            'items' => []
        ];
    }
    
    $grouped[$key]['items'][] = $r;
    $grouped[$key]['total_qty'] += (float)$r['qty'];
}

// Sort grouped by date descending
uasort($grouped, function($a, $b) {
    return strtotime($b['date']) - strtotime($a['date']);
});

// Get pagination parameters
$paginationParams = get_pagination_params();
$page = $paginationParams['page'];
$perPage = $paginationParams['per_page'];

// Calculate pagination info for grouped data
$totalGroups = count($grouped);
$paginationInfo = calculate_pagination($totalGroups, $page, $perPage);

// Paginate grouped array
$groupedArray = array_values($grouped);
$paginatedGrouped = paginate_array($groupedArray, $page, $perPage);

ob_start();
?>

<style>
  .receiving-group-card {
    border: 1px solid #dee2e6;
    border-radius: 8px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
  }
  
  .receiving-group-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    border-color: #4c5aff;
  }
  
  .receiving-group-header {
    padding: 15px;
    background-color: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
    cursor: pointer;
    transition: background-color 0.2s ease;
  }
  
  .receiving-group-header:hover {
    background-color: #e9ecef;
  }
  
  .receiving-group-header.active {
    background-color: #e7f1ff;
    border-bottom: 2px solid #4c5aff;
  }
  
  .receiving-group-details {
    padding: 20px;
    background-color: #ffffff;
    display: none;
  }
  
  .receiving-group-details.show {
    display: block;
  }
  
  .expand-icon {
    transition: transform 0.3s ease;
  }
  
  .expand-icon.rotated {
    transform: rotate(180deg);
  }
</style>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h5 class="mb-0">Receiving Report</h5>  
</div>

<div class="card mb-3"><div class="card-body">
  <form class="row g-2" method="get">
    <div class="col-md-3">
      <label class="form-label">From</label>
      <input type="date" name="from" value="<?= htmlspecialchars($from) ?>" class="form-control">
    </div>
    <div class="col-md-3">
      <label class="form-label">To</label>
      <input type="date" name="to" value="<?= htmlspecialchars($to) ?>" class="form-control">
    </div>
    <div class="col-md-4">
      <label class="form-label">Supplier</label>
      <select name="supplier_id" class="form-select">
        <option value="">All suppliers</option>
        <?php foreach ($suppliers as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= $supplierId === (int)$s['id'] ? 'selected' : '' ?>><?= htmlspecialchars($s['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2 d-flex align-items-end">
      <button class="btn btn-primary w-100" type="submit">Filter</button>
    </div>
  </form>
</div></div>

<div class="container-fluid px-0">
  <?php if (empty($grouped)): ?>
    <div class="card">
      <div class="card-body text-center py-5">
        <i class="bi bi-inbox display-1 text-muted"></i>
        <h5 class="text-muted mt-3">No Receiving Data</h5>
        <p class="text-muted">No data found for the selected period</p>
      </div>
    </div>
  <?php else: ?>
    <?php foreach ($paginatedGrouped as $group): 
        $key = $group['date'] . '|' . $group['supplier_id'] . '|' . $group['supplier'];
    ?>
      <div class="receiving-group-card">
        <div class="receiving-group-header" onclick="toggleGroupDetails('<?= htmlspecialchars($key, ENT_QUOTES) ?>')">
          <div class="d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-3">
              <i class="bi bi-chevron-down expand-icon" id="icon-<?= htmlspecialchars($key, ENT_QUOTES) ?>"></i>
              <div>
                <h6 class="mb-1 fw-bold text-dark">
                  <?= htmlspecialchars(date('d M Y', strtotime($group['date']))) ?>
                </h6>
                <small class="text-muted">Supplier: <?= htmlspecialchars($group['supplier']) ?></small>
              </div>
            </div>
            <div class="d-flex align-items-center gap-3">
              <div class="text-end">
                <div class="fw-bold text-primary">
                  <?= number_format($group['total_qty'], 0, ',', '.') ?> items
                </div>
                <small class="text-muted">Total Quantity</small>
              </div>
            </div>
          </div>
        </div>
        
        <div class="receiving-group-details" id="details-<?= htmlspecialchars($key, ENT_QUOTES) ?>">
          <div class="table-responsive">
            <table class="table table-hover table-sm">
              <thead class="table-light">
                <tr>
                  <th>GR/Ref No</th>
                  <th>SKU</th>
                  <th>Item</th>
                  <th class="text-end">Qty</th>
                  <th class="text-center">Unit</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($group['items'] as $item): ?>
                  <tr>
                    <td><?= htmlspecialchars($item['ref_no'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($item['sku'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($item['item_name'] ?? '-') ?></td>
                    <td class="text-end"><?= number_format((float)$item['qty'], 0, ',', '.') ?></td>
                    <td class="text-center"><?= htmlspecialchars($item['unit'] ?? '-') ?></td>
                  </tr>
                <?php endforeach; ?>
                <tr class="table-light">
                  <td colspan="3" class="text-end fw-bold">Total:</td>
                  <td class="text-end fw-bold text-primary"><?= number_format($group['total_qty'], 0, ',', '.') ?></td>
                  <td></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
  
  <!-- Pagination -->
  <?php if ($paginationInfo['total_pages'] > 1): ?>
  <div class="card-footer mt-3">
      <?php 
      $preserveParams = [];
      if ($from !== date('Y-m-01')) $preserveParams['from'] = $from;
      if ($to !== date('Y-m-d')) $preserveParams['to'] = $to;
      if ($supplierId) $preserveParams['supplier_id'] = $supplierId;
      echo render_pagination($paginationInfo, get_current_page_url(), $preserveParams);
      ?>
  </div>
  <?php endif; ?>
</div>

<script>
function toggleGroupDetails(key) {
  const detailsDiv = document.getElementById('details-' + key);
  const icon = document.getElementById('icon-' + key);
  const header = detailsDiv.previousElementSibling;
  
  if (detailsDiv.classList.contains('show')) {
    detailsDiv.classList.remove('show');
    icon.classList.remove('rotated');
    header.classList.remove('active');
  } else {
    detailsDiv.classList.add('show');
    icon.classList.add('rotated');
    header.classList.add('active');
  }
}
</script>

<?php $GLOBALS['content']=ob_get_clean(); require __DIR__.'/../layout.php'; ?>
