<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Finance']);

$user = current_user();

// AJAX endpoint to update payment status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['ajax']) && $_GET['ajax'] == 'update_payment') {
    header('Content-Type: application/json');
    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        $data = $payload['data'] ?? [];
        
        $poNo = trim($data['poNo'] ?? '');
        $paidAmount = (float)($data['paidAmount'] ?? 0);
        $paymentDate = trim($data['paymentDate'] ?? date('Y-m-d'));
        $isFullPayment = isset($data['isFullPayment']) ? (bool)$data['isFullPayment'] : false;
        
        if (empty($poNo)) {
            echo json_encode(['ok' => false, 'message' => 'PO number is required']);
            exit;
        }
        
        // Check if payment columns exist
        $checkCols = query("SHOW COLUMNS FROM purchase_orders LIKE 'payment_status'")->fetch();
        if (!$checkCols) {
            echo json_encode(['ok' => false, 'message' => 'Payment columns not found. Please run migration first.']);
            exit;
        }
        
        // Get current PO data
        $po = query('SELECT po_no, grand_total, paid_amount, payment_status, status FROM purchase_orders WHERE po_no = ? LIMIT 1', [$poNo])->fetch();
        if (!$po) {
            echo json_encode(['ok' => false, 'message' => 'Purchase Order not found']);
            exit;
        }
        
        // Check if PO is cancelled/rejected
        if ($po['status'] === 'cancelled') {
            echo json_encode(['ok' => false, 'message' => 'Cannot update payment for rejected Purchase Order']);
            exit;
        }
        
        $currentPaid = (float)($po['paid_amount'] ?? 0);
        $grandTotal = (float)$po['grand_total'];
        $outstandingAmount = $grandTotal - $currentPaid;
        
        // Calculate new paid amount
        if ($isFullPayment) {
            // Pay full = pay the outstanding amount
            $newPaidAmount = $outstandingAmount;
        } else {
            $newPaidAmount = $paidAmount;
        }
        
        // Calculate total paid amount (add to existing)
        $totalPaid = $currentPaid + $newPaidAmount;
        
        if ($totalPaid > $grandTotal) {
            echo json_encode(['ok' => false, 'message' => 'Payment amount exceeds grand total']);
            exit;
        }
        
        // Determine payment status
        if ($totalPaid >= $grandTotal) {
            $paymentStatus = 'paid';
            $finalPaidAmount = $grandTotal;
        } elseif ($totalPaid > 0) {
            $paymentStatus = 'partial';
            $finalPaidAmount = $totalPaid;
        } else {
            $paymentStatus = 'unpaid';
            $finalPaidAmount = 0;
        }
        
        // Parse payment date
        if ($paymentDate && strpos($paymentDate, '/') !== false) {
            $p = explode('/', $paymentDate);
            $paymentDate = sprintf('%04d-%02d-%02d', (int)$p[2], (int)$p[1], (int)$p[0]);
        }
        
        // Update PO payment status
        query(
            'UPDATE purchase_orders SET payment_status = ?, paid_amount = ?, paid_at = ? WHERE po_no = ?',
            [$paymentStatus, $finalPaidAmount, $paymentDate ?: date('Y-m-d'), $poNo]
        );
        
        echo json_encode(['ok' => true, 'message' => 'Payment status updated successfully']);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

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
        // If query fails, use empty array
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
        // If query fails, use empty array
        $outstandingDebts = [];
    }
} else {
    // Fallback: show all POs as unpaid if payment columns don't exist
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
  
  .total-row td {
    padding: 15px 8px;
    font-size: 1rem;
    vertical-align: middle;
    line-height: 1.5;
  }
  
  .total-row .text-end {
    vertical-align: middle;
  }
  
  .total-row .text-end strong {
    display: inline-block;
    vertical-align: middle;
    line-height: 1.5;
  }
  
  .overdue {
    color: #dc3545;
    font-weight: bold;
  }
  
  .days-overdue {
    color: #dc3545;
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
  
  .payment-modal .form-label {
    font-weight: 600;
  }
  
  .card-header {
    padding: 15px 20px;
    font-size: 1.1rem;
  }
  
  .card-body {
    padding: 20px;
  }
  
  .table {
    margin-bottom: 0;
  }
  
  .table thead th {
    background-color: #f8f9fa;
    border-bottom: 2px solid #dee2e6;
    font-weight: 600;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 12px 8px;
    color: #495057;
  }
  
  .table tbody td {
    padding: 12px 8px;
    vertical-align: middle;
  }
  
  .table tbody tr:hover {
    background-color: #f8f9fa;
  }
  
  .table-striped tbody tr:nth-of-type(odd) {
    background-color: rgba(0,0,0,.02);
  }
  
  .table-striped tbody tr:nth-of-type(odd):hover {
    background-color: #f8f9fa;
  }
  
  .btn-sm {
    padding: 6px 12px;
    font-size: 0.875rem;
  }
  
  .form-control {
    border-radius: 6px;
  }
  
  .badge {
    padding: 6px 10px;
    font-weight: 600;
  }
  
  @media (max-width: 768px) {
    .table-responsive {
      font-size: 0.85rem;
    }
    
    .table thead th,
    .table tbody td {
      padding: 8px 4px;
      font-size: 0.85rem;
    }
    
    .status-badge {
      font-size: 0.75rem;
      padding: 4px 8px;
    }
  }
</style>

<!-- Payment Modal -->
<div class="modal fade" id="paymentModal" tabindex="-1" aria-labelledby="paymentModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title" id="paymentModalLabel">
          <i class="bi bi-cash-coin me-2"></i>Update Pembayaran
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body payment-modal">
        <form id="paymentForm">
          <input type="hidden" id="paymentPoNo" name="poNo">
          
          <div class="mb-3">
            <label class="form-label">PO Number</label>
            <input type="text" class="form-control" id="paymentPoNoDisplay" readonly>
          </div>
          
          <div class="mb-3">
            <label class="form-label">Supplier</label>
            <input type="text" class="form-control" id="paymentSupplier" readonly>
          </div>
          
          <div class="mb-3">
            <label class="form-label">Total PO</label>
            <input type="text" class="form-control" id="paymentGrandTotal" readonly>
          </div>
          
          <div class="mb-3">
            <label class="form-label">Sudah Dibayar</label>
            <input type="text" class="form-control" id="paymentAlreadyPaid" readonly>
          </div>
          
          <div class="mb-3">
            <label class="form-label">Sisa Utang</label>
            <input type="text" class="form-control" id="paymentOutstanding" readonly>
          </div>
          
          <div class="mb-3">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="paymentFullPayment" onchange="togglePaymentAmount()">
              <label class="form-check-label" for="paymentFullPayment">
                Bayar Lunas (Sesuai Sisa Utang)
              </label>
            </div>
          </div>
          
          <div class="mb-3">
            <label class="form-label">Jumlah Pembayaran <span class="text-danger">*</span></label>
            <input type="number" class="form-control" id="paymentAmount" name="paidAmount" min="0" step="0.01" required>
            <small class="text-muted">Masukkan jumlah yang akan dibayar</small>
          </div>
          
          <div class="mb-3">
            <label class="form-label">Tanggal Pembayaran <span class="text-danger">*</span></label>
            <input type="date" class="form-control" id="paymentDate" name="paymentDate" value="<?= date('Y-m-d') ?>" required>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-primary" onclick="submitPayment()">
          <i class="bi bi-check-circle me-2"></i>Update Pembayaran
        </button>
      </div>
    </div>
  </div>
</div>

<script>
let currentDebtData = null;

function openPaymentModal(poNo, debtData) {
  currentDebtData = debtData;
  const outstandingAmount = parseFloat(debtData.outstanding_amount || debtData.grand_total);
  const alreadyPaid = parseFloat(debtData.paid_amount || 0);
  const grandTotal = parseFloat(debtData.grand_total);
  
  document.getElementById('paymentPoNo').value = poNo;
  document.getElementById('paymentPoNoDisplay').value = poNo;
  document.getElementById('paymentSupplier').value = debtData.supplier || '-';
  document.getElementById('paymentGrandTotal').value = formatCurrency(grandTotal);
  document.getElementById('paymentAlreadyPaid').value = formatCurrency(alreadyPaid);
  document.getElementById('paymentOutstanding').value = formatCurrency(outstandingAmount);
  document.getElementById('paymentAmount').value = '';
  document.getElementById('paymentAmount').max = outstandingAmount;
  document.getElementById('paymentDate').value = new Date().toISOString().split('T')[0];
  document.getElementById('paymentFullPayment').checked = false;
  
  const modal = new bootstrap.Modal(document.getElementById('paymentModal'));
  modal.show();
}

function togglePaymentAmount() {
  const isFullPayment = document.getElementById('paymentFullPayment').checked;
  const outstandingInput = document.getElementById('paymentOutstanding');
  const amountInput = document.getElementById('paymentAmount');
  
  if (isFullPayment) {
    // Parse currency format (Rp 1.000.000 -> 1000000)
    const outstandingText = outstandingInput.value.replace(/[^\d]/g, '');
    const outstandingAmount = parseFloat(outstandingText) || 0;
    amountInput.value = outstandingAmount;
    amountInput.readOnly = true;
  } else {
    amountInput.value = '';
    amountInput.readOnly = false;
  }
}

function formatCurrency(amount) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0
  }).format(amount);
}

async function submitPayment() {
  const form = document.getElementById('paymentForm');
  if (!form.checkValidity()) {
    form.reportValidity();
    return;
  }
  
  const poNo = document.getElementById('paymentPoNo').value;
  const paidAmount = parseFloat(document.getElementById('paymentAmount').value);
  const paymentDate = document.getElementById('paymentDate').value;
  const isFullPayment = document.getElementById('paymentFullPayment').checked;
  
  if (paidAmount <= 0) {
    alert('Jumlah pembayaran harus lebih dari 0');
    return;
  }
  
  try {
    const response = await fetch('reports.php?ajax=update_payment', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        data: {
          poNo: poNo,
          paidAmount: paidAmount,
          paymentDate: paymentDate,
          isFullPayment: isFullPayment
        }
      })
    });
    
    const result = await response.json();
    
    if (result.ok) {
      alert('Pembayaran berhasil diupdate!');
      
      // Close modal
      const modal = bootstrap.Modal.getInstance(document.getElementById('paymentModal'));
      modal.hide();
      
      // Reload page to refresh data
      location.reload();
    } else {
      alert('Error: ' + (result.message || 'Unknown error'));
    }
  } catch (error) {
    console.error('Error updating payment:', error);
    alert('Network error: ' + error.message);
  }
}
</script>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h3 class="text-dark fw-bold mb-1">Financial Report</h3>
  </div>
</div>

<!-- Date Filter -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <form class="row g-3" method="GET">
      <div class="col-md-4">
        <label class="form-label fw-bold">
          <i class="bi bi-calendar-event me-2"></i>Dari Tanggal
        </label>
        <input type="date" name="from" class="form-control" value="<?= htmlspecialchars($from) ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label fw-bold">
          <i class="bi bi-calendar-check me-2"></i>Sampai Tanggal
        </label>
        <input type="date" name="to" class="form-control" value="<?= htmlspecialchars($to) ?>">
      </div>
      <div class="col-md-4 d-flex align-items-end">
        <button type="submit" class="btn btn-primary w-100">
          <i class="bi bi-filter me-2"></i>Terapkan Filter
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Cash Outflow Section -->
<div class="report-section">
  <div class="card shadow-sm">
    <div class="card-header bg-primary text-white">
      <h5 class="mb-0">
        <i class="bi bi-cash-coin me-2"></i>Cash Outflow
      </h5>
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-hover table-striped">
          <thead class="table-light">
            <tr>
              <th>Tanggal Pembayaran</th>
              <th>PO No</th>
              <th>PR No</th>
              <th>Supplier</th>
              <th>Tanggal PO</th>
              <th class="text-end">Total PO</th>
              <th class="text-end">Jumlah Dibayar</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($cashOutflow)): ?>
              <tr>
                <td colspan="8" class="text-center text-muted py-4">
                  <i class="bi bi-inbox display-6 d-block mb-2"></i>
                  Tidak ada arus kas keluar dalam periode ini
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($cashOutflow as $co): ?>
                <tr>
                  <td><?= htmlspecialchars(($co['paid_at'] ?? '') ? date('d M Y', strtotime($co['paid_at'])) : date('d M Y', strtotime($co['order_date']))) ?></td>
                  <td><strong><?= htmlspecialchars($co['po_no']) ?></strong></td>
                  <td><?= htmlspecialchars($co['pr_no']) ?></td>
                  <td><?= htmlspecialchars($co['supplier']) ?></td>
                  <td><?= htmlspecialchars(date('d M Y', strtotime($co['order_date']))) ?></td>
                  <td class="text-end">Rp <?= number_format((float)$co['grand_total'], 0, ',', '.') ?></td>
                  <td class="text-end"><strong class="text-danger">Rp <?= number_format((float)($co['paid_amount'] ?? 0), 0, ',', '.') ?></strong></td>
                  <td>
                    <span class="status-badge <?= ($co['payment_status'] ?? 'paid') == 'paid' ? 'status-paid' : 'status-partial' ?>">
                      <?= ($co['payment_status'] ?? 'paid') == 'paid' ? 'Lunas' : 'Sebagian' ?>
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
              <tr class="total-row">
                <td colspan="6" class="text-end align-middle">
                  <strong style="font-size: 1.05rem;">Total Arus Kas Keluar:</strong>
                </td>
                <td class="text-end align-middle">
                  <strong class="text-danger" style="font-size: 1.1rem;">Rp <?= number_format($totalOutflow, 0, ',', '.') ?></strong>
                </td>
                <td></td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Outstanding Debts Section -->
<div class="report-section">
  <div class="card shadow-sm">
    <div class="card-header bg-danger text-white">
      <h5 class="mb-0">
        <i class="bi bi-exclamation-triangle me-2"></i>Outstanding Debts
      </h5>
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-hover table-striped">
          <thead class="table-light">
            <tr>
              <th>PO No</th>
              <th>PR No</th>
              <th>Supplier</th>
              <th>Tanggal PO</th>
              <th>Jatuh Tempo</th>
              <th class="text-end">Total PO</th>
              <th class="text-end">Sudah Dibayar</th>
              <th class="text-end">Sisa Utang</th>
              <th>Status</th>
              <th>Action</th>
              <th>Keterlambatan</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($outstandingDebts)): ?>
              <tr>
                <td colspan="11" class="text-center text-muted py-4">
                  <i class="bi bi-check-circle display-6 d-block mb-2"></i>
                  Tidak ada utang yang belum dibayar
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($outstandingDebts as $debt): ?>
                <?php 
                $isOverdue = $debt['due_date'] && strtotime($debt['due_date']) < strtotime(date('Y-m-d'));
                $daysOverdue = isset($debt['days_overdue']) ? (int)$debt['days_overdue'] : 0;
                $paymentStatus = $debt['payment_status'] ?? 'unpaid';
                $paidAmount = isset($debt['paid_amount']) ? (float)$debt['paid_amount'] : 0;
                ?>
                <tr class="<?= $isOverdue ? 'table-danger' : '' ?>">
                  <td><strong><?= htmlspecialchars($debt['po_no']) ?></strong></td>
                  <td><?= htmlspecialchars($debt['pr_no']) ?></td>
                  <td><?= htmlspecialchars($debt['supplier']) ?></td>
                  <td><?= htmlspecialchars(date('d M Y', strtotime($debt['order_date']))) ?></td>
                  <td class="<?= $isOverdue ? 'overdue' : '' ?>">
                    <?= $debt['due_date'] ? htmlspecialchars(date('d M Y', strtotime($debt['due_date']))) : '-' ?>
                  </td>
                  <td class="text-end">Rp <?= number_format((float)$debt['grand_total'], 0, ',', '.') ?></td>
                  <td class="text-end">Rp <?= number_format($paidAmount, 0, ',', '.') ?></td>
                  <td class="text-end"><strong class="text-danger">Rp <?= number_format((float)($debt['outstanding_amount'] ?? $debt['grand_total']), 0, ',', '.') ?></strong></td>
                  <td>
                    <span class="status-badge <?= $paymentStatus == 'unpaid' ? 'status-unpaid' : 'status-partial' ?>">
                      <?= $paymentStatus == 'unpaid' ? 'Belum Bayar' : 'Sebagian' ?>
                    </span>
                  </td>
                  <td>
                    <button class="btn btn-sm btn-primary" onclick="openPaymentModal('<?= htmlspecialchars($debt['po_no'], ENT_QUOTES) ?>', <?= htmlspecialchars(json_encode($debt)) ?>)">
                      <i class="bi bi-pencil me-1"></i>Update
                    </button>
                  </td>
                  <td class="<?= $isOverdue ? 'days-overdue' : '' ?>">
                    <?php if ($isOverdue): ?>
                      <span class="badge bg-danger">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        <?= abs($daysOverdue) ?> hari
                      </span>
                    <?php elseif ($debt['due_date']): ?>
                      <?php 
                      $daysUntilDue = (int)round((strtotime($debt['due_date']) - strtotime(date('Y-m-d'))) / (60 * 60 * 24));
                      if ($daysUntilDue >= 0): ?>
                        <span class="text-muted"><?= $daysUntilDue ?> hari lagi</span>
                      <?php else: ?>
                        <span class="text-danger">Terlambat <?= abs($daysUntilDue) ?> hari</span>
                      <?php endif; ?>
                    <?php else: ?>
                      <span class="text-muted">-</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              <tr class="total-row">
                <td colspan="8" class="text-end align-middle">
                  <strong style="font-size: 1.05rem;">Total Utang Belum Dibayar:</strong>
                </td>
                <td class="text-end align-middle">
                  <strong class="text-danger" style="font-size: 1.1rem;">Rp <?= number_format($totalDebts, 0, ',', '.') ?></strong>
                </td>
                <td colspan="2"></td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../layout.php';
?>
