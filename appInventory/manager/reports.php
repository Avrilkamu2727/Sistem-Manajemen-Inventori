<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Manager']);

$user = current_user();

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');

// Check if payment columns exist
$hasPaymentColumns = false;
try {
    $checkCols = query("SHOW COLUMNS FROM purchase_orders LIKE 'payment_status'")->fetch();
    if ($checkCols) {
        $hasPaymentColumns = true;
    }
} catch (Throwable $e) {
    $hasPaymentColumns = false;
}

// Get cash outflow (paid Purchase Orders)
$cashOutflow = [];
$totalOutflow = 0;

if ($hasPaymentColumns) {
    try {
        $cashOutflow = query(
            'SELECT po.po_no, po.pr_no, po.supplier, po.order_date, po.paid_at, po.grand_total, po.paid_amount, po.payment_status
             FROM purchase_orders po
             WHERE po.payment_status IN ("paid", "partial") 
             AND po.status != "cancelled"
             AND DATE(COALESCE(po.paid_at, po.order_date)) BETWEEN ? AND ?
             ORDER BY COALESCE(po.paid_at, po.order_date) DESC',
            [$from, $to]
        )->fetchAll();
        
        foreach ($cashOutflow as $co) {
            $totalOutflow += (float)($co['paid_amount'] ?? 0);
        }
    } catch (Throwable $e) {
        $cashOutflow = [];
    }
}

// Get outstanding debts (unpaid Purchase Orders)
$outstandingDebts = [];
$totalDebts = 0;

if ($hasPaymentColumns) {
    try {
        $outstandingDebts = query(
            'SELECT po.po_no, po.pr_no, po.supplier, po.order_date, po.due_date, po.grand_total, po.paid_amount, po.payment_status,
                    (po.grand_total - COALESCE(po.paid_amount, 0)) AS outstanding_amount,
                    DATEDIFF(CURDATE(), po.due_date) AS days_overdue
             FROM purchase_orders po
             WHERE po.payment_status IN ("unpaid", "partial")
             AND po.status != "cancelled"
             ORDER BY po.due_date ASC, po.order_date DESC'
        )->fetchAll();
        
        foreach ($outstandingDebts as $debt) {
            $totalDebts += (float)($debt['outstanding_amount'] ?? $debt['grand_total']);
        }
    } catch (Throwable $e) {
        $outstandingDebts = [];
    }
} else {
    try {
        $outstandingDebts = query(
            'SELECT po.po_no, po.pr_no, po.supplier, po.order_date, po.due_date, po.grand_total,
                    po.grand_total AS outstanding_amount,
                    DATEDIFF(CURDATE(), po.due_date) AS days_overdue
             FROM purchase_orders po
             WHERE po.status != "cancelled"
             ORDER BY po.due_date ASC, po.order_date DESC'
        )->fetchAll();
        
        foreach ($outstandingDebts as $debt) {
            $totalDebts += (float)$debt['grand_total'];
        }
    } catch (Throwable $e) {
        $outstandingDebts = [];
    }
}

ob_start();
?>

<style>
  .report-section {
    margin-bottom: 30px;
  }
  
  .section-title {
    font-size: 18px;
    font-weight: bold;
    color: #333;
    margin-bottom: 15px;
    padding-bottom: 10px;
    border-bottom: 2px solid #4c5aff;
  }
  
  .total-row {
    background-color: #f8f9fa;
    font-weight: bold;
    border-top: 2px solid #dee2e6;
  }
  
  .overdue {
    color: #dc3545;
    font-weight: bold;
  }
  
  .status-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 600;
    white-space: nowrap;
  }
  
  .status-paid {
    background-color: #d1e7dd;
    color: #0f5132;
  }
  
  .status-partial {
    background-color: #fff3cd;
    color: #856404;
  }
  
  .status-unpaid {
    background-color: #f8d7da;
    color: #842029;
  }
</style>

<!-- Date Range Filter -->
<div class="card border-0 shadow-sm mb-4">
  <div class="card-body">
    <form method="GET" class="row g-3">
      <div class="col-md-4">
        <label class="form-label">From Date</label>
        <input type="date" class="form-control" name="from" value="<?= htmlspecialchars($from) ?>" required>
      </div>
      <div class="col-md-4">
        <label class="form-label">To Date</label>
        <input type="date" class="form-control" name="to" value="<?= htmlspecialchars($to) ?>" required>
      </div>
      <div class="col-md-4 d-flex align-items-end">
        <button type="submit" class="btn btn-primary w-100">
          <i class="bi bi-filter me-2"></i>Filter
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Cash Outflow Section -->
<div class="report-section">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-primary text-white">
      <h5 class="mb-0">
        <i class="bi bi-arrow-down-circle me-2"></i>Cash Outflow (Pengeluaran)
      </h5>
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-striped">
          <thead>
            <tr>
              <th>PO Number</th>
              <th>PR Number</th>
              <th>Supplier</th>
              <th>Order Date</th>
              <th>Payment Date</th>
              <th class="text-end">Grand Total</th>
              <th class="text-end">Paid Amount</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($cashOutflow as $co): ?>
            <tr>
              <td class="fw-bold"><?= htmlspecialchars($co['po_no']) ?></td>
              <td><?= htmlspecialchars($co['pr_no'] ?? '-') ?></td>
              <td><?= htmlspecialchars($co['supplier'] ?? '-') ?></td>
              <td><?= date('d/m/Y', strtotime($co['order_date'])) ?></td>
              <td><?= $co['paid_at'] ? date('d/m/Y', strtotime($co['paid_at'])) : '-' ?></td>
              <td class="text-end">Rp <?= number_format((float)$co['grand_total'], 0, ',', '.') ?></td>
              <td class="text-end fw-bold">Rp <?= number_format((float)($co['paid_amount'] ?? 0), 0, ',', '.') ?></td>
              <td>
                <span class="status-badge status-<?= $co['payment_status'] ?>">
                  <?= ucfirst($co['payment_status']) ?>
                </span>
              </td>
            </tr>
            <?php endforeach; ?>
            
            <?php if (empty($cashOutflow)): ?>
            <tr>
              <td colspan="8" class="text-center text-muted py-4">
                No cash outflow records found for the selected period
              </td>
            </tr>
            <?php endif; ?>
            
            <tr class="total-row">
              <td colspan="6" class="text-end"><strong>Total Cash Outflow:</strong></td>
              <td class="text-end"><strong>Rp <?= number_format($totalOutflow, 0, ',', '.') ?></strong></td>
              <td></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Outstanding Debts Section -->
<div class="report-section">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-danger text-white">
      <h5 class="mb-0">
        <i class="bi bi-exclamation-triangle me-2"></i>Outstanding Debts (Utang Belum Lunas)
      </h5>
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-striped">
          <thead>
            <tr>
              <th>PO Number</th>
              <th>PR Number</th>
              <th>Supplier</th>
              <th>Order Date</th>
              <th>Due Date</th>
              <th class="text-end">Grand Total</th>
              <th class="text-end">Outstanding Amount</th>
              <th>Days Overdue</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($outstandingDebts as $debt): 
              $daysOverdue = (int)($debt['days_overdue'] ?? 0);
              $outstandingAmount = (float)($debt['outstanding_amount'] ?? $debt['grand_total']);
            ?>
            <tr>
              <td class="fw-bold"><?= htmlspecialchars($debt['po_no']) ?></td>
              <td><?= htmlspecialchars($debt['pr_no'] ?? '-') ?></td>
              <td><?= htmlspecialchars($debt['supplier'] ?? '-') ?></td>
              <td><?= date('d/m/Y', strtotime($debt['order_date'])) ?></td>
              <td><?= $debt['due_date'] ? date('d/m/Y', strtotime($debt['due_date'])) : '-' ?></td>
              <td class="text-end">Rp <?= number_format((float)$debt['grand_total'], 0, ',', '.') ?></td>
              <td class="text-end fw-bold">Rp <?= number_format($outstandingAmount, 0, ',', '.') ?></td>
              <td>
                <?php if ($daysOverdue > 0): ?>
                  <span class="overdue"><?= $daysOverdue ?> days</span>
                <?php else: ?>
                  <span class="text-muted"><?= abs($daysOverdue) ?> days left</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
            
            <?php if (empty($outstandingDebts)): ?>
            <tr>
              <td colspan="8" class="text-center text-muted py-4">
                No outstanding debts found
              </td>
            </tr>
            <?php endif; ?>
            
            <tr class="total-row">
              <td colspan="6" class="text-end"><strong>Total Outstanding Debts:</strong></td>
              <td class="text-end"><strong>Rp <?= number_format($totalDebts, 0, ',', '.') ?></strong></td>
              <td></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php 
$GLOBALS['content'] = ob_get_clean(); 
require __DIR__.'/../layout.php'; 
?>

