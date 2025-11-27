<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Storage']);
require_once __DIR__ . '/../lib/pagination.php';

// Filters
$withinParam = $_GET['within'] ?? 30; // can be 'all', 'expired' or number
$isAllBucket = ($withinParam === 'all');
$isExpiredBucket = ($withinParam === 'expired');
$within = $isExpiredBucket ? 30 : (int)$withinParam; // keep numeric for other buckets
$search = trim($_GET['q'] ?? '');

// Fetch items with expiry dates and compute days_left
$minDays = 0;
$maxDays = (int)$within;
// Bucket mapping: all (no limits), expired (<0), 7 => 0-7, 14 => 8-14, 30 => >=15 (include >30)
if ($isAllBucket) { $minDays = null; $maxDays = null; }
elseif ($isExpiredBucket) { $minDays = null; $maxDays = null; }
elseif ($within == 14) { $minDays = 8; $maxDays = 14; }
elseif ($within == 30) { $minDays = 15; $maxDays = null; }
elseif ($within == 7) { $minDays = 0; $maxDays = 7; }

$params = [];
if ($isAllBucket) {
  $where = 'i.expire_at IS NOT NULL';
} elseif ($isExpiredBucket) {
  $where = 'i.expire_at IS NOT NULL AND DATEDIFF(i.expire_at, CURDATE()) < 0';
} elseif ($maxDays === null) {
  $where = 'i.expire_at IS NOT NULL AND DATEDIFF(i.expire_at, CURDATE()) >= ?';
  $params[] = $minDays;
} else {
  $where = 'i.expire_at IS NOT NULL AND DATEDIFF(i.expire_at, CURDATE()) BETWEEN ? AND ?';
  $params[] = $minDays;
  $params[] = $maxDays;
}
if ($search !== '') { $where .= ' AND (i.sku LIKE ? OR i.name LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; }

// Get pagination parameters
$paginationParams = get_pagination_params();
$page = $paginationParams['page'];
$perPage = $paginationParams['per_page'];

// Get total count
$countQuery = "SELECT COUNT(*) AS c FROM items i LEFT JOIN v_item_stock v ON v.item_id = i.id WHERE $where";
$totalItems = (int) query($countQuery, $params)->fetch()['c'];

// Calculate pagination info
$paginationInfo = calculate_pagination($totalItems, $page, $perPage);

// Fetch items with pagination
$rows = query(
    "SELECT i.id, i.sku, i.name, i.unit, i.expire_at,
            IFNULL(v.stock, 0) AS stock,
            DATEDIFF(i.expire_at, CURDATE()) AS days_left
     FROM items i
     LEFT JOIN v_item_stock v ON v.item_id = i.id
     WHERE $where
     ORDER BY days_left ASC, i.expire_at ASC, i.name ASC
     LIMIT ? OFFSET ?",
    array_merge($params, [$perPage, $paginationInfo['offset']])
)->fetchAll();

// AJAX endpoint for realtime refresh
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo json_encode(['items' => $rows]);
    exit;
}

function getExpiryStatus(int $daysLeft): array {
    // Return [label, class]
    if ($daysLeft < 0) return ['Expired', 'bg-secondary'];
    if ($daysLeft < 7) return ['Expiring Soon', 'bg-danger'];
    if ($daysLeft <= 14) return ['Nearly Expired', 'bg-warning text-dark'];
    if ($daysLeft <= 30) return ['Requires Attention', 'bg-brown'];
    return ['Safe', 'bg-success'];
}

ob_start();
?>

<style>
  .bg-brown { background-color: #8B4513; color: #fff; }
  .card-metric { border: 1px solid #e9ecef; border-radius: 10px; }
  .metric-value { font-size: 1.4rem; font-weight: 700; }
  .metric-label { font-size: .85rem; color: #6c757d; }

  .section-card { border: 1px solid #e9ecef; border-radius: 12px; overflow: hidden; }
  .section-header { padding: 10px 14px; color: #fff; display: flex; align-items: center; justify-content: space-between; }
  .section-body { background: #fff; }
  .section-toggle { color: rgba(255,255,255,.9); text-decoration: none; font-size: .9rem; }
  .badge-chip { 
    border-radius: 999px; 
    padding: .35rem .65rem; 
    font-weight: 600; 
    background-color: white !important;
    color: #333 !important;
    border: 2px solid;
    transition: all 0.2s ease;
  }
  .badge-chip.bg-danger { border-color: #dc3545; }
  .badge-chip.bg-danger:hover { background-color: #dc3545 !important; color: white !important; }
  .badge-chip.bg-warning { border-color: #ffc107; }
  .badge-chip.bg-warning:hover { background-color: #ffc107 !important; color: #000 !important; }
  .badge-chip.bg-brown { border-color: #8B4513; }
  .badge-chip.bg-brown:hover { background-color: #8B4513 !important; color: white !important; }
  .badge-chip.bg-success { border-color: #198754; }
  .badge-chip.bg-success:hover { background-color: #198754 !important; color: white !important; }
  .badge-chip.bg-secondary { border-color: #6c757d; }
  .badge-chip.bg-secondary:hover { background-color: #6c757d !important; color: white !important; }
  .table-expiring tbody tr td { vertical-align: middle; }
  .progress { height: 8px; }
  .muted { color: #6c757d; }
  /* use default bootstrap table-primary like incoming/outgoing/supplier */
</style>

<div class="mb-3">
  <h5 class="mb-2"><b>Expiring Items</b></h5>
  <div class="d-flex gap-2 align-items-center" style="max-width: 100%;">
    <div class="input-group" style="max-width: 420px; width: 100%;">
      <span class="input-group-text"><i class="bi bi-search"></i></span>
      <input type="text" class="form-control" id="qInput" placeholder="Search by code or product" value="<?= htmlspecialchars($search) ?>" autocomplete="off">
    </div>
    <select id="withinInput" class="form-select" style="width: 180px;">
      <option value="all" <?= $isAllBucket ? 'selected' : '' ?>>All (with expiry date)</option>
      <option value="expired" <?= $isExpiredBucket ? 'selected' : '' ?>>Expired</option>
      <?php foreach ([7,14,30] as $opt): ?>
        <option value="<?= $opt ?>" <?= (!$isExpiredBucket && (int)$within === $opt) ? 'selected' : '' ?>>Within <?= $opt ?> days</option>
      <?php endforeach; ?>
    </select>
    </div>
  </div>

<?php
// Compute metrics per bucket
$counts = ['expired'=>0,'soon'=>0,'near'=>0,'attention'=>0,'safe'=>0];
foreach ($rows as $r) {
    $d = (int)$r['days_left'];
    if ($d < 0) $counts['expired']++;
    elseif ($d < 7) $counts['soon']++;
    elseif ($d <= 14) $counts['near']++;
    elseif ($d <= 30) $counts['attention']++;
    else $counts['safe']++;
}
?>

<div class="row g-2 mb-3">
  <div class="col-auto"><span class="badge badge-chip bg-danger">Expiring Soon &lt; 7 days: <?= (int)$counts['soon'] + (int)$counts['expired'] ?></span></div>
  <div class="col-auto"><span class="badge badge-chip bg-warning text-dark">Nearly Expired 8–14 days: <?= (int)$counts['near'] ?></span></div>
  <div class="col-auto"><span class="badge badge-chip bg-brown">Requires Attention 15–30 days: <?= (int)$counts['attention'] ?></span></div>
  <div class="col-auto"><span class="badge badge-chip bg-success">Safe &gt; 30 days: <?= (int)$counts['safe'] ?></span></div>
  <div class="col-auto"><span class="badge badge-chip bg-secondary">Expired</span></div>
  <div class="col-12"><hr class="my-2"></div>
</div>

<?php // removed grouped collapsible sections per request ?>

<!-- Single flat list as requested (no card wrapper) -->
<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-primary">
          <tr>
            <th class="text-dark fw-bold" style="width:140px;">Code</th>
            <th class="text-dark fw-bold">Product</th>
            <th class="text-dark fw-bold text-end" style="width:140px;">Amount</th>
            <th class="text-dark fw-bold text-center" style="width:160px;">Date Exp</th>
            <th class="text-dark fw-bold" style="width:160px;">Status</th>
          </tr>
        </thead>
    <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="5" class="text-center text-muted py-5">No items match the filter.</td></tr>
          <?php else: foreach ($rows as $r): $d=(int)$r['days_left']; $status=getExpiryStatus($d); ?>
            <tr>
              <td class="fw-bold"><?= htmlspecialchars($r['sku']) ?></td>
              <td><?= htmlspecialchars($r['name']) ?></td>
              <td class="text-end fw-semibold"><?= number_format((float)$r['stock']) ?> <span class="text-muted"><?= htmlspecialchars($r['unit']) ?></span></td>
              <td class="text-center"><?= htmlspecialchars($r['expire_at']) ?></td>
              <td>
                <span class="badge <?= $status[1] ?>"><?= $status[0] ?><?= $d>=0? ' ('.$d.' d)': '' ?></span>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    
    <!-- Pagination -->
    <?php if ($paginationInfo['total_pages'] > 1): ?>
    <div class="card-footer">
        <?php 
        $preserveParams = [];
        if ($withinParam !== '30') $preserveParams['within'] = $withinParam;
        if ($search) $preserveParams['q'] = $search;
        echo render_pagination($paginationInfo, get_current_page_url(), $preserveParams);
        ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const tbody = document.querySelector('table tbody');
  const qInput = document.getElementById('qInput');
  const withinInput = document.getElementById('withinInput');

  // Keep URL clean
  if (window.history && window.history.replaceState) {
    history.replaceState(null, '', 'expiring.php');
  }

  function statusFromDays(d) {
    if (d < 0) return {label: 'Expired', cls: 'bg-secondary'};
    if (d < 7) return {label: 'Expiring Soon' + (d >= 0 ? ' ('+d+' d)' : ''), cls: 'bg-danger'};
    if (d <= 14) return {label: 'Nearly Expired ('+d+' d)', cls: 'bg-warning text-dark'};
    if (d <= 30) return {label: 'Requires Attention ('+d+' d)', cls: 'bg-brown'};
    return {label: 'Safe ('+d+' d)', cls: 'bg-success'};
  }

  async function refreshExpiring() {
    try {
      const val = withinInput.value;
      const within = (val === 'expired' || val === 'all') ? val : parseInt(val || '30', 10);
      const q = qInput.value || '';
      const res = await fetch(`expiring.php?within=${within}&q=${encodeURIComponent(q)}&ajax=1`, { cache: 'no-store' });
      const data = await res.json();
      if (!data || !Array.isArray(data.items)) return;
      tbody.innerHTML = '';
      if (data.items.length === 0) {
        const tr = document.createElement('tr');
        tr.innerHTML = '<td colspan="5" class="text-center text-muted py-5">No items match the filter.</td>';
        tbody.appendChild(tr);
        return;
      }
      data.items.forEach(r => {
        const d = parseInt(r.days_left || 0, 10);
        const st = statusFromDays(d);
        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td class="fw-bold">${r.sku}</td>
          <td>${r.name}</td>
          <td class="text-end fw-semibold">${(r.stock||0).toLocaleString()} <span class="text-muted">${r.unit||''}</span></td>
          <td class="text-center">${r.expire_at || '-'}</td>
          <td><span class="badge ${st.cls}">${st.label}</span></td>
        `;
        tbody.appendChild(tr);
      });
    } catch (e) {
      // silent fail
    }
  }

  // Wire realtime filters (no reload & clean URL)
  let t = null;
  qInput.addEventListener('input', () => { clearTimeout(t); t = setTimeout(refreshExpiring, 300); });
  withinInput.addEventListener('change', refreshExpiring);

  // Initial refresh and schedule periodic updates
  refreshExpiring();
  setInterval(refreshExpiring, 10000); // every 10s

  // Refresh immediately when tab/window gains focus
  document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshExpiring(); });
  window.addEventListener('focus', refreshExpiring);
});
</script>

<?php
$GLOBALS['content'] = ob_get_clean();
require __DIR__ . '/../layout.php';
?>

