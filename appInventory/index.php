<?php
require_once __DIR__ . '/auth.php';
require_login();
$user = current_user();

// Redirect admin users to User Management page
if ($user && strtolower($user['role']) === 'admin') {
    header('Location: admin/users.php');
    exit;
}
// Redirect Manager to Stock page (no dashboard access)
if ($user && strtolower($user['role']) === 'manager') {
    header('Location: manager/stock.php');
    exit;
}

// Simple stats (safe defaults if tables missing)
$stats = [
    'items' => 0,
    'stock_critical' => 0,
    'in_today' => 0,
    'out_today' => 0,
    'payments_today' => 0,
    'total_expenses' => 0,
    'total_debt' => 0,
    'total_cash' => 0,
];

// Financial stats for Finance dashboard
$financial_stats = [
    'total_expenses' => 0,
    'total_debt' => 0,
    'total_cash' => 0,
    'pending_payments' => 0,
    'approved_prs' => 0,
];

try {
    $stats['items'] = (int) query('SELECT COUNT(*) c FROM items')->fetch()['c'] ?? 0;
    $stats['stock_critical'] = (int) query('SELECT COUNT(*) c FROM items WHERE stock_min IS NOT NULL AND stock_min > 0 AND (SELECT IFNULL(SUM(CASE WHEN type="IN" THEN qty ELSE -qty END),0) FROM item_movements im WHERE im.item_id = items.id) <= stock_min')->fetch()['c'] ?? 0;
    $today = date('Y-m-d');
    // Calculate incoming and outgoing for today - SUM will automatically use latest values after edits
    $stats['in_today'] = (int) query('SELECT IFNULL(SUM(qty),0) s FROM item_movements WHERE type = "IN" AND DATE(moved_at) = ?', [$today])->fetch()['s'] ?? 0;
    $stats['out_today'] = (int) query('SELECT IFNULL(SUM(qty),0) s FROM item_movements WHERE type = "OUT" AND DATE(moved_at) = ?', [$today])->fetch()['s'] ?? 0;
    $stats['payments_today'] = (float) (query('SELECT IFNULL(SUM(amount),0) s FROM payments WHERE DATE(paid_at) = ?', [$today])->fetch()['s'] ?? 0);
    
    // Financial stats - integrated with Financial Report logic
    // Check if payment columns exist in purchase_orders table
    $hasPaymentColumns = false;
    try {
        $checkCols = query("SHOW COLUMNS FROM purchase_orders LIKE 'payment_status'")->fetch();
        if ($checkCols) {
            $hasPaymentColumns = true;
        }
    } catch (Throwable $e) {
        $hasPaymentColumns = false;
    }
    
    if ($hasPaymentColumns) {
        // Total Expenses = Cash Outflow (sum of paid_amount from paid/partial POs)
        // Using current month as default (same as reports.php default)
        $currentMonthStart = date('Y-m-01');
        $currentDate = date('Y-m-d');
        $financial_stats['total_expenses'] = (float) (query(
            'SELECT IFNULL(SUM(po.paid_amount), 0) s 
             FROM purchase_orders po
             WHERE po.payment_status IN ("paid", "partial")
             AND po.status != "cancelled"
             AND DATE(COALESCE(po.paid_at, po.order_date)) BETWEEN ? AND ?',
            [$currentMonthStart, $currentDate]
        )->fetch()['s'] ?? 0);
        
        // Total Debt = Outstanding Debts (sum of outstanding_amount from unpaid/partial POs)
        $financial_stats['total_debt'] = (float) (query(
            'SELECT IFNULL(SUM(po.grand_total - COALESCE(po.paid_amount, 0)), 0) s
             FROM purchase_orders po
             WHERE po.payment_status IN ("unpaid", "partial")
             AND po.status != "cancelled"',
            []
        )->fetch()['s'] ?? 0);
        
        // Count pending payments (unpaid POs)
        $financial_stats['pending_payments'] = (int) query(
            'SELECT COUNT(*) c 
             FROM purchase_orders 
             WHERE payment_status IN ("unpaid", "partial")
             AND status != "cancelled"'
        )->fetch()['c'] ?? 0;
    } else {
        // Fallback if payment columns don't exist
        $financial_stats['total_expenses'] = 0;
        $financial_stats['total_debt'] = (float) (query(
            'SELECT IFNULL(SUM(grand_total), 0) s FROM purchase_orders WHERE status != "cancelled"'
        )->fetch()['s'] ?? 0);
        $financial_stats['pending_payments'] = (int) query('SELECT COUNT(*) c FROM purchase_orders WHERE status != "cancelled"')->fetch()['c'] ?? 0;
    }
    
    $financial_stats['approved_prs'] = (int) query('SELECT COUNT(*) c FROM approvals WHERE status = "approved"')->fetch()['c'] ?? 0;
    
    // Calculate total cash (simplified calculation)
    $financial_stats['total_cash'] = $financial_stats['total_expenses'] * 0.1; // 10% of expenses as cash reserve
    
    // Expiring items for dashboard (within 7 days, but NOT expired) - get all, no limit
    $expiringWithin = 7;
    $expiring = query(
        'SELECT i.sku, i.name, i.unit, i.expire_at,
                IFNULL(v.stock, 0) AS stock,
                DATEDIFF(i.expire_at, CURDATE()) AS days_left
         FROM items i
         LEFT JOIN v_item_stock v ON v.item_id = i.id
         WHERE i.expire_at IS NOT NULL 
           AND DATEDIFF(i.expire_at, CURDATE()) >= 0 
           AND DATEDIFF(i.expire_at, CURDATE()) <= ?
         ORDER BY days_left ASC, i.expire_at ASC, i.name ASC',
        [$expiringWithin]
    )->fetchAll();
    
    // Low stock items for dashboard - get all, no limit
    $lowStockItems = query(
        'SELECT i.sku, i.name, i.unit, i.stock_min,
                IFNULL(v.stock, 0) AS stock
         FROM items i
         LEFT JOIN v_item_stock v ON v.item_id = i.id
         WHERE i.stock_min > 0 
           AND IFNULL(v.stock, 0) > 0 
           AND IFNULL(v.stock, 0) <= i.stock_min
         ORDER BY v.stock ASC, i.name ASC'
    )->fetchAll();
    
} catch (Throwable $e) {
    // ignore if schema not ready
}

// Chart filters for Overview section
$monthLabelsShort = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$monthOptions = [
    'all' => 'All Month',
    '1' => 'January',
    '2' => 'February',
    '3' => 'March',
    '4' => 'April',
    '5' => 'May',
    '6' => 'June',
    '7' => 'July',
    '8' => 'August',
    '9' => 'September',
    '10' => 'October',
    '11' => 'November',
    '12' => 'December',
];

$selectedMonthRaw = $_GET['month'] ?? 'all';
$selectedMonth = 'all';
$selectedMonthInt = null;
if (ctype_digit((string)$selectedMonthRaw)) {
    $monthCandidate = (int)$selectedMonthRaw;
    if ($monthCandidate >= 1 && $monthCandidate <= 12) {
        $selectedMonth = (string)$monthCandidate;
        $selectedMonthInt = $monthCandidate;
    }
}

$currentYear = (int)date('Y');
$selectedYearRaw = $_GET['year'] ?? $currentYear;
$selectedYear = (int)$selectedYearRaw;
if ($selectedYear < 2000 || $selectedYear > 2100) {
    $selectedYear = $currentYear;
}

$yearOptions = [];
for ($y = $currentYear; $y >= $currentYear - 5; $y--) {
    $yearOptions[] = $y;
}
if (!in_array($selectedYear, $yearOptions, true)) {
    $yearOptions[] = $selectedYear;
    rsort($yearOptions);
}

$chartMode = $selectedMonthInt === null ? 'monthly' : 'daily';

if ($chartMode === 'monthly') {
    $labels = $monthLabelsShort;
    $inSeries = array_fill(0, 12, 0);
    $outSeries = array_fill(0, 12, 0);
    $chartTitle = 'Pergerakan Barang Per Bulan - ' . $selectedYear;
} else {
    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $selectedMonthInt, $selectedYear);
    $labels = range(1, $daysInMonth);
    $inSeries = array_fill(0, $daysInMonth, 0);
    $outSeries = array_fill(0, $daysInMonth, 0);
    $chartTitle = 'Pergerakan Barang Per Hari - ' . ($monthOptions[$selectedMonth] ?? 'Month') . ' ' . $selectedYear;
}

try {
    if ($chartMode === 'monthly') {
        $incomingData = query(
            'SELECT MONTH(moved_at) AS month, SUM(qty) AS total_qty
             FROM item_movements
             WHERE type = "IN"
             AND YEAR(moved_at) = ?
             GROUP BY MONTH(moved_at)
             ORDER BY month ASC',
            [$selectedYear]
        )->fetchAll();

        $outgoingData = query(
            'SELECT MONTH(moved_at) AS month, SUM(qty) AS total_qty
             FROM item_movements
             WHERE type = "OUT"
             AND YEAR(moved_at) = ?
             GROUP BY MONTH(moved_at)
             ORDER BY month ASC',
            [$selectedYear]
        )->fetchAll();

        foreach ($incomingData as $row) {
            $monthIndex = (int)$row['month'] - 1;
            if ($monthIndex >= 0 && $monthIndex < 12) {
                $inSeries[$monthIndex] = (int)$row['total_qty'];
            }
        }

        foreach ($outgoingData as $row) {
            $monthIndex = (int)$row['month'] - 1;
            if ($monthIndex >= 0 && $monthIndex < 12) {
                $outSeries[$monthIndex] = (int)$row['total_qty'];
            }
        }
    } else {
        $incomingData = query(
            'SELECT DAY(moved_at) AS day, SUM(qty) AS total_qty
             FROM item_movements
             WHERE type = "IN"
             AND YEAR(moved_at) = ?
             AND MONTH(moved_at) = ?
             GROUP BY DAY(moved_at)
             ORDER BY day ASC',
            [$selectedYear, $selectedMonthInt]
        )->fetchAll();

        $outgoingData = query(
            'SELECT DAY(moved_at) AS day, SUM(qty) AS total_qty
             FROM item_movements
             WHERE type = "OUT"
             AND YEAR(moved_at) = ?
             AND MONTH(moved_at) = ?
             GROUP BY DAY(moved_at)
             ORDER BY day ASC',
            [$selectedYear, $selectedMonthInt]
        )->fetchAll();

        foreach ($incomingData as $row) {
            $dayIndex = (int)$row['day'] - 1;
            if ($dayIndex >= 0 && $dayIndex < count($inSeries)) {
                $inSeries[$dayIndex] = (int)$row['total_qty'];
            }
        }

        foreach ($outgoingData as $row) {
            $dayIndex = (int)$row['day'] - 1;
            if ($dayIndex >= 0 && $dayIndex < count($outSeries)) {
                $outSeries[$dayIndex] = (int)$row['total_qty'];
            }
        }
    }
} catch (Throwable $e) {
    error_log('Error loading overview chart data: ' . $e->getMessage());
}

$safeStock = max(0, (int)$stats['items'] - (int)$stats['stock_critical']);

ob_start();

// Check user role to determine dashboard type
$user_role = strtolower($user['role'] ?? '');
$is_finance = in_array($user_role, ['finance']);

if ($is_finance) {
    // Finance Dashboard
    ?>
    <div class="row g-3">
      <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm stock-card" style="cursor: pointer;" data-url="finance/stock_on_hand.php">
          <div class="card-body d-flex align-items-center">
            <div class="rounded-circle p-3 me-3" style="background-color: #4c5aff;">
              <i class="bi bi-box text-white fs-4"></i>
            </div>
            <div>
              <div class="text-muted">Stock on Hand</div>
              <div class="fs-3 fw-bold"><?= (int)$stats['items'] ?></div>
              <small class="text-muted">Total Items</small>
            </div>
          </div>
        </div>
      </div>
      <div class="col-12 col-md-4">
      <div class="card border-0 shadow-sm inbound-card" style="cursor: pointer;" data-url="finance/incoming_goods.php">
          <div class="card-body d-flex align-items-center">
            <div class="rounded-circle p-3 me-3" style="background-color:#018A0D;">
              <i class="bi bi-arrow-down-square fs-4" style="color: white;"></i>
            </div>
            <div>
              <div class="text-muted">Incoming Goods</div>
              <div class="fs-3 fw-bold"><?= (int)$stats['in_today'] ?></div>
              <small class="text-muted">Today</small>
            </div>
          </div>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm outbound-card" style="cursor: pointer;" data-url="finance/outgoing_goods.php">
          <div class="card-body d-flex align-items-center">
            <div class="bg-danger rounded-circle p-3 me-3">
              <i class="bi bi-arrow-up-square text-white fs-4"></i>
            </div>
            <div>
              <div class="text-muted">Outgoing Goods</div>
              <div class="fs-3 fw-bold"><?= (int)$stats['out_today'] ?></div>
              <small class="text-muted">Today</small>
            </div>
          </div>
        </div>
      </div>
    </div>
    
    <style>
    .stock-card, .inbound-card, .outbound-card, .expiring-card, .financial-report-card{
      transition: all 0.3s ease;
    }

    .stock-card:hover, .inbound-card:hover, .outbound-card:hover, .expiring-card:hover, .financial-report-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 25px rgba(0,0,0,0.15) !important;
    }

    .stock-card:active, .inbound-card:active, .outbound-card:active, .expiring-card:active, .financial-report-card:active {
      transform: translateY(0);
    }

    /* Additional hover effect for financial report card */
    .financial-report-card:hover {
      border-color: #4c5aff !important;
    }
    </style>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
      // Handle Stock on Hand card clicks
      const stockCards = document.querySelectorAll('.stock-card');
      
      stockCards.forEach(function(card) {
        card.addEventListener('click', function() {
          const url = this.getAttribute('data-url');
          if (url) {
            window.location.href = url;
          }
        });
      });
      
      // Handle Incoming Goods card clicks
      const inboundCards = document.querySelectorAll('.inbound-card');
      
      inboundCards.forEach(function(card) {
        card.addEventListener('click', function() {
          const url = this.getAttribute('data-url');
          if (url) {
            window.location.href = url;
          }
        });
      });

      // Handle Outgoing Goods card clicks
      const outboundCards = document.querySelectorAll('.outbound-card');
      
      outboundCards.forEach(function(card) {
        card.addEventListener('click', function() {
          const url = this.getAttribute('data-url');
          if (url) {
            window.location.href = url;
          }
        });
      });

      // Handle Expiring card clicks
      const expiringCards = document.querySelectorAll('.expiring-card');
      expiringCards.forEach(function(card) {
        card.addEventListener('click', function() {
        const url = this.getAttribute('data-url');
        if (url) {
          window.location.href = url;
        }
      });
    });

      // Handle Financial Report Summary card clicks
      const financialReportCards = document.querySelectorAll('.financial-report-card');
      
      financialReportCards.forEach(function(card) {
        card.addEventListener('click', function(e) {
          // Don't navigate if clicking on links, buttons, or their children
          if (e.target.tagName === 'A' || e.target.tagName === 'BUTTON' || 
              e.target.closest('a') || e.target.closest('button') ||
              e.target.closest('.btn') || e.target.closest('.view-full-report-link')) {
            return;
          }
          const url = this.getAttribute('data-url');
          if (url) {
            window.location.href = url;
          }
        });
      });
  });
    </script>
    <?php
} else {
    // Storage Dashboard (default)
    ?>
    <div class="row g-3">
      <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm stock-card" style="cursor: pointer;" data-url="storage/stock.php">
          <div class="card-body d-flex align-items-center">
            <div class="rounded-circle p-3 me-3" style="background-color: #4c5aff;">
              <i class="bi bi-box fs-4" style="color: #ffffff;"></i>
            </div>
            <div>
              <div class="text-muted">Stock on Hand</div>
              <div class="fs-3 fw-bold"><?= (int)$stats['items'] ?></div>
              <small class="text-muted">Total Items</small>
            </div>
          </div>
        </div>
      </div>
      <div class="col-12 col-md-4">
      <div class="card border-0 shadow-sm inbound-card" style="cursor: pointer;" data-url="storage/inbound.php">
          <div class="card-body d-flex align-items-center">
            <div class="rounded-circle p-3 me-3" style="background-color: #018A0D;">
              <i class="bi bi-arrow-down-square fs-4" style="color: white;"></i>
            </div>
            <div>
              <div class="text-muted">Incoming Goods</div>
              <div class="fs-3 fw-bold"><?= (int)$stats['in_today'] ?></div>
              <small class="text-muted">Today</small>
            </div>
          </div>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm outbound-card" style="cursor: pointer;" data-url="storage/outbound.php">
          <div class="card-body d-flex align-items-center">
            <div class="bg-danger rounded-circle p-3 me-3">
              <i class="bi bi-arrow-up-square text-white fs-4"></i>
            </div>
            <div>
              <div class="text-muted">Outgoing Goods</div>
              <div class="fs-3 fw-bold"><?= (int)$stats['out_today'] ?></div>
              <small class="text-muted">Today</small>
            </div>
          </div>
        </div>
      </div>
    </div>
    <?php
}
?>

<?php if ($is_finance): ?>
<!-- Finance Dashboard Content -->
<div class="row g-3 mt-2">
  <div class="col-12">
    <div class="card border-0 shadow-sm h-100 financial-report-card" style="cursor: pointer;" data-url="finance/reports.php">
      <div class="card-body d-flex flex-column">
        <div class="d-flex align-items-center mb-3">
          <i class="bi bi-graph-up text-primary me-2"></i>
          <h6 class="mb-0">Financial Report Summary</h6>
        </div>
        <div class="flex-grow-1">
          <div class="list-group list-group-flush">
            <div class="list-group-item px-0 border-0">
              <div class="d-flex justify-content-between align-items-center">
                <div>
                  <div class="fw-bold text-success">Arus Kas Keluar</div>
                  <small class="text-muted">Cash Outflow (bulan ini)</small>
                </div>
                <div class="text-end">
                  <div class="text-success fw-bold">Rp. <?= number_format($financial_stats['total_expenses'], 0, ',', '.') ?></div>
                </div>
              </div>
            </div>
            <div class="list-group-item px-0 border-0">
              <div class="d-flex justify-content-between align-items-center">
                <div>
                  <div class="fw-bold text-danger">Total Hutang</div>
                  <small class="text-muted">Outstanding Debts</small>
                </div>
                <div class="text-end">
                  <div class="text-danger fw-bold">Rp. <?= number_format($financial_stats['total_debt'], 0, ',', '.') ?></div>
                </div>
              </div>
            </div>
            <div class="list-group-item px-0 border-0">
              <div class="d-flex justify-content-between align-items-center">
                <div>
                  <div class="fw-bold text-primary">Total Cash</div>
                  <small class="text-muted">Available cash</small>
                </div>
                <div class="text-end">
                  <div class="text-primary fw-bold">Rp. <?= number_format($financial_stats['total_cash'], 0, ',', '.') ?></div>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="text-center mt-3">
          <a href="<?= $base ?>/finance/reports.php" class="text-primary text-decoration-none view-full-report-link" style="cursor: pointer; display: inline-block; position: relative; z-index: 1000;">View Full Report</a>
        </div>
      </div>
    </div>
  </div>
</div>
<?php else: ?>
<!-- Storage Dashboard Content -->
<div class="row g-3 mt-2">
  <div class="col-12 col-lg-8">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex flex-column">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h6 class="mb-0">Overview</h6>
          <form class="d-flex gap-2" method="GET" id="overviewFilterForm">
            <?php foreach ($_GET as $key => $value): ?>
              <?php if (!in_array($key, ['month', 'year'], true) && !is_array($value)): ?>
                <input type="hidden" name="<?= htmlspecialchars($key) ?>" value="<?= htmlspecialchars($value) ?>">
              <?php endif; ?>
            <?php endforeach; ?>
            <select class="form-select form-select-sm" style="width: auto;" name="month" onchange="this.form.submit()">
              <?php foreach ($monthOptions as $value => $label): ?>
                <option value="<?= htmlspecialchars($value) ?>" <?= ((string)$value === (string)$selectedMonth) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($label) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width: auto;" name="year" onchange="this.form.submit()">
              <?php foreach ($yearOptions as $yearOption): ?>
                <option value="<?= (int)$yearOption ?>" <?= ((int)$yearOption === (int)$selectedYear) ? 'selected' : '' ?>>
                  <?= (int)$yearOption ?>
                </option>
              <?php endforeach; ?>
            </select>
          </form>
        </div>
        <h6 class="text-muted mb-3" id="overviewChartTitle"><?= htmlspecialchars($chartTitle) ?></h6>
        <div class="flex-grow-1" style="height: 450px; position: relative;">
          <canvas id="chartInOut"></canvas>
        </div>
      </div>
    </div>
  </div>
  <div class="col-12 col-lg-4">
    <div class="d-flex flex-column gap-3" style="height: 450px;">
      <!-- Card 1: Expiring Soon -->
      <div class="card border-0 shadow-sm expiring-card" style="flex: 1 1 50%; min-height: 0; cursor: pointer;" data-url="storage/expiring.php?within=7">
        <div class="card-body d-flex flex-column p-3 h-100">
          <div class="d-flex align-items-center mb-2" style="flex-shrink: 0;">
            <i class="bi bi-exclamation-triangle text-warning me-2"></i>
            <h6 class="mb-0">Expiring soon</h6>
          </div>
          <div class="flex-grow-1" style="overflow-y: auto; min-height: 250px;">
            <div class="list-group list-group-flush">
              <?php if (!empty($expiring)): ?>
                <?php foreach ($expiring as $ex): ?>
                  <div class="list-group-item px-0 border-0 py-2">
                    <div class="d-flex justify-content-between align-items-center">
                      <div>
                        <div class="fw-bold text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($ex['name']) ?>"><?= htmlspecialchars($ex['name']) ?></div>
                        <small class="text-muted"><?= htmlspecialchars($ex['sku']) ?></small>
                      </div>
                      <div class="text-end">
                        <?php 
                          $d = (int)$ex['days_left']; 
                          $label = $d < 0 ? 'Expired' : ($d < 7 ? $d.' day'.($d==1?'':'s').' left' : $d.' days left'); 
                          $cls = $d < 0 ? 'text-muted' : ($d < 7 ? 'text-danger' : 'text-warning'); 
                        ?>
                        <div class="fw-bold small <?= $cls ?>"><?= htmlspecialchars($label) ?></div>
                        <small class="text-muted" style="font-size: 0.7rem;"><?= htmlspecialchars($ex['expire_at']) ?></small>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php else: ?>
                <div class="list-group-item px-0 border-0 text-muted small text-center py-3">No expiring items within 7 days.</div>
              <?php endif; ?>
            </div>
          </div>
          <div class="text-center mt-2 pt-2 border-top" style="flex-shrink: 0;">
            <a href="<?= $base ?>/storage/expiring.php?within=7" class="text-primary text-decoration-none small" onclick="event.stopPropagation()">View All</a>
          </div>
        </div>
      </div>
      
      <!-- Card 2: Low Stock -->
      <div class="card border-0 shadow-sm low-stock-card" style="flex: 1 1 50%; min-height: 0; cursor: pointer;" data-url="storage/stock.php">
        <div class="card-body d-flex flex-column p-3 h-100">
          <div class="d-flex align-items-center mb-2" style="flex-shrink: 0;">
            <i class="bi bi-exclamation-circle text-danger me-2"></i>
            <h6 class="mb-0">Stok yang Menipis</h6>
          </div>
          <div class="flex-grow-1" style="overflow-y: auto; min-height: 250px;">
            <div class="list-group list-group-flush">
              <?php if (!empty($lowStockItems)): ?>
                <?php foreach ($lowStockItems as $item): ?>
                  <?php 
                    $stock = (float)$item['stock'];
                    $minStock = (float)$item['stock_min'];
                    $unit = trim($item['unit'] ?? '');
                    $stockClass = 'bg-warning text-dark';
                    $stockLabel = number_format($stock, 0);
                  ?>
                  <div class="list-group-item px-0 border-0 py-2">
                    <div class="d-flex justify-content-between align-items-center">
                      <div class="me-2">
                        <div class="fw-bold text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($item['name']) ?>"><?= htmlspecialchars($item['name']) ?></div>
                        <small class="text-muted"><?= htmlspecialchars($item['sku']) ?></small>
                      </div>
                      <div class="text-end">
                        <div class="fw-bold" style="color:#f0ad4e;">
                          <?= $stockLabel ?>
                        </div>
                        <div class="small text-muted mt-1" style="font-size: 0.72rem;">Min: <?= number_format($minStock, 0) ?><?= $unit !== '' ? ' • '.$unit : '' ?></div>
                      </div>
                    </div>
                    <div class="border-bottom mt-2" style="opacity:.1;"></div>
                  </div>
                <?php endforeach; ?>
              <?php else: ?>
                <div class="list-group-item px-0 border-0 text-muted small text-center py-3">Tidak ada stok yang menipis.</div>
              <?php endif; ?>
            </div>
          </div>
          
        </div>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>


<?php if (!$is_finance): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
  const labels = <?= json_encode($labels) ?>;
  const inSeries = <?= json_encode($inSeries) ?>;
  const outSeries = <?= json_encode($outSeries) ?>;
  const chartMode = <?= json_encode($chartMode) ?>;
  const chartTitle = <?= json_encode($chartTitle) ?>;

  const overviewTitleEl = document.getElementById('overviewChartTitle');
  if (overviewTitleEl) {
    overviewTitleEl.textContent = chartTitle;
  }

  const scales = {
    x: {
      stacked: false,
      ticks: {}
    },
    y: {
      beginAtZero: true
    }
  };

  if (chartMode === 'daily') {
    scales.x.ticks.autoSkip = false;
    scales.x.ticks.maxRotation = 0;
    scales.x.ticks.stepSize = 1;
  }

  const ctxBar = document.getElementById('chartInOut').getContext('2d');
  new Chart(ctxBar, {
    type: 'bar',
    data: {
      labels,
      datasets: [
        { label: 'Masuk', data: inSeries, backgroundColor: '#4c5aff' },
        { label: 'Keluar', data: outSeries, backgroundColor: '#97b1ff'}
      ]
    },
    options: { 
      responsive: true, 
      maintainAspectRatio: false, 
      animation: false,
      interaction: {
        intersect: false,
        mode: 'index'
      },
      scales,
      plugins: {
        legend: {
          position: 'top'
        }
      }
    }
  });
</script>

<style>
.stock-card, .inbound-card , .outbound-card, .expiring-card, .low-stock-card, .financial-report-card{
  transition: all 0.3s ease;
}

.stock-card:hover, .inbound-card:hover, .outbound-card:hover, .expiring-card:hover, .low-stock-card:hover, .financial-report-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 25px rgba(0,0,0,0.15) !important;
}

.stock-card:active, .inbound-card:active, .outbound-card:active, .expiring-card:active, .low-stock-card:active, .financial-report-card:active{
  transform: translateY(0);
}

/* Additional hover effect for financial report card */
.financial-report-card:hover {
  border-color: #4c5aff !important;
}

.expiring-card .flex-grow-1, .low-stock-card .flex-grow-1 {
  scrollbar-width: thin;
  scrollbar-color: #cbd5e0 #f1f5f9;
}

.expiring-card .flex-grow-1::-webkit-scrollbar, .low-stock-card .flex-grow-1::-webkit-scrollbar {
  width: 6px;
}

.expiring-card .flex-grow-1::-webkit-scrollbar-track, .low-stock-card .flex-grow-1::-webkit-scrollbar-track {
  background: #f1f5f9;
  border-radius: 3px;
}

.expiring-card .flex-grow-1::-webkit-scrollbar-thumb, .low-stock-card .flex-grow-1::-webkit-scrollbar-thumb {
  background: #cbd5e0;
  border-radius: 3px;
}

.expiring-card .flex-grow-1::-webkit-scrollbar-thumb:hover, .low-stock-card .flex-grow-1::-webkit-scrollbar-thumb:hover {
  background: #a0aec0;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
  // Handle Stock on Hand card clicks
  const stockCards = document.querySelectorAll('.stock-card');
  
  stockCards.forEach(function(card) {
    card.addEventListener('click', function() {
      const url = this.getAttribute('data-url');
      if (url) {
        window.location.href = url;
      }
    });
  });
  
  // Handle Incoming Goods card clicks
  const inboundCards = document.querySelectorAll('.inbound-card');
  
  inboundCards.forEach(function(card) {
    card.addEventListener('click', function() {
      const url = this.getAttribute('data-url');
      if (url) {
        window.location.href = url;
      }
    });
  });

  // Handle Outgoing Goods card clicks
  const outboundCards = document.querySelectorAll('.outbound-card');
  
  outboundCards.forEach(function(card) {
    card.addEventListener('click', function() {
      const url = this.getAttribute('data-url');
      if (url) {
        window.location.href = url;
      }
    });
  });

  // Handle Expiring Soon and Low Stock card clicks
  const expiringCards = document.querySelectorAll('.expiring-card, .low-stock-card');
  expiringCards.forEach(function(card) {
    card.addEventListener('click', function(e) {
      // Don't navigate if clicking on links or inside scrollable area
      if (e.target.tagName === 'A' || e.target.closest('a')) {
        return;
      }
      const url = this.getAttribute('data-url');
      if (url) {
        window.location.href = url;
      }
    });
  });

  // Minor UI polish for low-stock list (hover state)
  const lowStockCard = document.querySelector('.low-stock-card');
  if (lowStockCard) {
    lowStockCard.querySelectorAll('.list-group-item').forEach(function(it){
      it.addEventListener('mouseenter', function(){ this.style.backgroundColor = 'rgba(0,0,0,0.02)'; });
      it.addEventListener('mouseleave', function(){ this.style.backgroundColor = 'transparent'; });
    });
  }

  // Handle Financial Report Summary card clicks
  const financialReportCards = document.querySelectorAll('.financial-report-card');
  
  financialReportCards.forEach(function(card) {
    card.addEventListener('click', function(e) {
      // Don't navigate if clicking on links, buttons, or their children
      if (e.target.tagName === 'A' || e.target.tagName === 'BUTTON' || 
          e.target.closest('a') || e.target.closest('button') ||
          e.target.closest('.btn') || e.target.closest('.view-full-report-link')) {
        return;
      }
      const url = this.getAttribute('data-url');
      if (url) {
        window.location.href = url;
      }
    });
  });

  // Ensure "View Full Report" link remains clickable
  document.querySelectorAll('.view-full-report-link').forEach(function(link) {
    link.addEventListener('click', function(e) {
      e.stopPropagation();
      // Let the link work normally, don't prevent default
    });
  });

  

});
</script>
<?php endif; ?>
<?php
$GLOBALS['content'] = ob_get_clean();
require __DIR__ . '/layout.php';
?>

