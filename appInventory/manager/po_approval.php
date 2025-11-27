<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Manager']);
require_once __DIR__ . '/../lib/pagination.php';

$user = current_user();

// Handle approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    $poNo = trim($_POST['po_no'] ?? '');
    $action = $_POST['action']; // 'approve' or 'reject'
    $cancellationReason = trim($_POST['cancellation_reason'] ?? '');
    
    if (empty($poNo)) {
        echo json_encode(['ok' => false, 'message' => 'PO number is required']);
        exit;
    }
    
    // Validate cancellation reason if rejecting
    if ($action === 'reject' && empty($cancellationReason)) {
        echo json_encode(['ok' => false, 'message' => 'Alasan cancellation wajib diisi']);
        exit;
    }
    
    try {
        // Check if PO exists and is pending
        $po = query('SELECT id, po_no, status FROM purchase_orders WHERE po_no = ? LIMIT 1', [$poNo])->fetch();
        if (!$po) {
            echo json_encode(['ok' => false, 'message' => 'Purchase Order not found']);
            exit;
        }
        
        if ($po['status'] !== 'pending') {
            echo json_encode(['ok' => false, 'message' => 'Purchase Order is not pending approval']);
            exit;
        }
        
        // Get PR number from PO
        $poData = query('SELECT pr_no FROM purchase_orders WHERE po_no = ? LIMIT 1', [$poNo])->fetch();
        
        // Update PO status
        if ($action === 'approve') {
            query('UPDATE purchase_orders SET status = "approved" WHERE po_no = ?', [$poNo]);
            // Update PR status to 'approved' when PO is approved
            if ($poData && $poData['pr_no']) {
                query('UPDATE purchase_requests SET status = "approved" WHERE pr_no = ?', [$poData['pr_no']]);
            }
            log_activity($user['id'], 'po_approval', 'Approved PO: ' . $poNo);
            echo json_encode(['ok' => true, 'message' => 'Purchase Order approved successfully']);
        } elseif ($action === 'reject') {
            query('UPDATE purchase_orders SET status = "cancelled", cancellation_reason = ? WHERE po_no = ?', [$cancellationReason, $poNo]);
            // Update PR status to 'cancelled' when PO is rejected
            if ($poData && $poData['pr_no']) {
                query('UPDATE purchase_requests SET status = "cancelled" WHERE pr_no = ?', [$poData['pr_no']]);
            }
            log_activity($user['id'], 'po_approval', 'Rejected PO: ' . $poNo . ' - Reason: ' . $cancellationReason);
            echo json_encode(['ok' => true, 'message' => 'Purchase Order rejected successfully']);
        } else {
            echo json_encode(['ok' => false, 'message' => 'Invalid action']);
        }
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// AJAX endpoint to get approved/cancelled Purchase Orders
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');
    try {
        // Get pagination parameters
        $paginationParams = get_pagination_params();
        $page = $paginationParams['page'];
        $perPage = $paginationParams['per_page'];
        
        // Get filter parameters
        $statusFilter = $_GET['status'] ?? ''; // 'approved' or 'cancelled' or empty for all
        
        // Build WHERE clause
        $whereClause = '';
        $params = [];
        
        if ($statusFilter === 'approved') {
            $whereClause = 'WHERE po.status = "approved"';
        } elseif ($statusFilter === 'cancelled') {
            $whereClause = 'WHERE po.status = "cancelled"';
        } else {
            // Show both approved and cancelled
            $whereClause = 'WHERE po.status IN ("approved", "cancelled")';
        }
        
        // Get total count
        $countQuery = 'SELECT COUNT(*) AS c FROM purchase_orders po ' . $whereClause;
        $totalItems = (int) query($countQuery, $params)->fetch()['c'];
        
        // Calculate pagination info
        $paginationInfo = calculate_pagination($totalItems, $page, $perPage);
        
        // Fetch PO headers with pagination
        $poHeaders = query(
            'SELECT po.id, po.po_no, po.pr_no, po.supplier, po.location,
                    DATE_FORMAT(po.order_date, "%Y-%m-%d") AS order_date,
                    DATE_FORMAT(po.delivery_date, "%Y-%m-%d") AS delivery_date,
                    DATE_FORMAT(po.due_date, "%Y-%m-%d") AS due_date,
                    DATE_FORMAT(po.order_date, "%e %M %Y") AS order_date_formatted,
                    DATE_FORMAT(po.delivery_date, "%e %M %Y") AS delivery_date_formatted,
                    DATE_FORMAT(po.due_date, "%e %M %Y") AS due_date_formatted,
                    po.status, po.grand_total, po.created_at, po.notes, po.cancellation_reason,
                    (SELECT u.full_name FROM activity_logs al 
                     JOIN users u ON u.id = al.user_id 
                     WHERE al.action = "po_approval" 
                     AND (al.details LIKE CONCAT("%Approved PO: ", po.po_no, "%") OR al.details LIKE CONCAT("%Rejected PO: ", po.po_no, "%"))
                     ORDER BY al.created_at DESC LIMIT 1) AS approved_by_name
             FROM purchase_orders po
             ' . $whereClause . '
             ORDER BY po.created_at DESC, po.id DESC
             LIMIT ? OFFSET ?',
            array_merge($params, [$perPage, $paginationInfo['offset']])
        )->fetchAll();
        
        $poList = [];
        foreach ($poHeaders as $header) {
            $poId = (int)$header['id'];
            $items = query(
                'SELECT stock_code, stock_name, category, unit, quantity, price, total
                 FROM purchase_order_items
                 WHERE po_id = ?
                 ORDER BY id',
                [$poId]
            )->fetchAll();
            
            $poList[] = [
                'poNumber' => $header['po_no'],
                'prNumber' => $header['pr_no'],
                'supplier' => $header['supplier'],
                'location' => $header['location'] ?? '',
                'orderDate' => $header['order_date'],
                'orderDateFormatted' => $header['order_date_formatted'],
                'deliveryDate' => $header['delivery_date'],
                'deliveryDateFormatted' => $header['delivery_date_formatted'],
                'dueDate' => $header['due_date'],
                'dueDateFormatted' => $header['due_date_formatted'],
                'status' => $header['status'] ?? 'pending',
                'grandTotal' => (float)$header['grand_total'],
                'createdAt' => $header['created_at'],
                'notes' => $header['notes'] ?? '',
                'approvedByName' => $header['approved_by_name'] ?? null,
                'cancellationReason' => $header['cancellation_reason'] ?? null,
                'items' => array_map(function($item) {
                    return [
                        'stockCode' => $item['stock_code'],
                        'stockName' => $item['stock_name'],
                        'category' => $item['category'] ?? '-',
                        'unit' => $item['unit'],
                        'quantity' => (int)$item['quantity'],
                        'price' => (float)$item['price'],
                        'total' => (float)$item['total']
                    ];
                }, $items)
            ];
        }
        
        echo json_encode([
            'ok' => true, 
            'poList' => $poList,
            'pagination' => $paginationInfo
        ]);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// Get pending Purchase Orders
$pendingPOs = [];
try {
    $poHeaders = query(
        'SELECT po.id, po.po_no, po.pr_no, po.supplier, po.location,
                DATE_FORMAT(po.order_date, "%Y-%m-%d") AS order_date,
                DATE_FORMAT(po.delivery_date, "%Y-%m-%d") AS delivery_date,
                DATE_FORMAT(po.due_date, "%Y-%m-%d") AS due_date,
                DATE_FORMAT(po.order_date, "%e %M %Y") AS order_date_formatted,
                DATE_FORMAT(po.delivery_date, "%e %M %Y") AS delivery_date_formatted,
                DATE_FORMAT(po.due_date, "%e %M %Y") AS due_date_formatted,
                po.status, po.grand_total, po.created_at, po.notes, po.cancellation_reason
         FROM purchase_orders po
         WHERE po.status = "pending"
         ORDER BY po.created_at ASC, po.id ASC'
    )->fetchAll();
    
    foreach ($poHeaders as $header) {
        $poId = (int)$header['id'];
        $items = query(
            'SELECT stock_code, stock_name, category, unit, quantity, price, total
             FROM purchase_order_items
             WHERE po_id = ?
             ORDER BY id',
            [$poId]
        )->fetchAll();
        
        $pendingPOs[] = [
            'poNumber' => $header['po_no'],
            'prNumber' => $header['pr_no'],
            'supplier' => $header['supplier'],
            'location' => $header['location'] ?? '',
            'orderDate' => $header['order_date'],
            'orderDateFormatted' => $header['order_date_formatted'],
            'deliveryDate' => $header['delivery_date'],
            'deliveryDateFormatted' => $header['delivery_date_formatted'],
            'dueDate' => $header['due_date'],
            'dueDateFormatted' => $header['due_date_formatted'],
            'status' => $header['status'] ?? 'pending',
            'grandTotal' => (float)$header['grand_total'],
            'createdAt' => $header['created_at'],
            'notes' => $header['notes'] ?? '',
            'cancellationReason' => $header['cancellation_reason'] ?? '',
            'items' => array_map(function($item) {
                return [
                    'stockCode' => $item['stock_code'],
                    'stockName' => $item['stock_name'],
                    'category' => $item['category'] ?? '-',
                    'unit' => $item['unit'],
                    'quantity' => (int)$item['quantity'],
                    'price' => (float)$item['price'],
                    'total' => (float)$item['total']
                ];
            }, $items)
        ];
    }
} catch (Throwable $e) {
    // If query fails, pendingPOs will remain empty
}

ob_start();
?>

<style>
  .po-approval-card {
    border: 1px solid #dee2e6;
    border-radius: 8px;
    margin-bottom: 20px;
    transition: all 0.3s ease;
  }
  
  .po-approval-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    border-color: #ffc107;
  }
  
  .po-header {
    padding: 15px 20px;
    background-color: #fff3cd;
    border-bottom: 2px solid #ffc107;
    border-radius: 8px 8px 0 0;
  }
  
  .po-body {
    padding: 20px;
  }
  
  .po-items-table {
    margin-top: 15px;
  }
  
  .action-buttons {
    margin-top: 20px;
    padding-top: 20px;
    border-top: 1px solid #dee2e6;
  }
  
  .badge-pending {
    background-color: #ffc107;
    color: #000;
    padding: 6px 12px;
    border-radius: 20px;
    font-weight: 600;
  }
  
  .po-record-card {
    border: 1px solid #dee2e6;
    border-radius: 8px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
    background-color: #ffffff;
  }
  
  .po-record-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    border-color: #0d6efd;
  }
  
  .po-record-card .po-header {
    background-color: #ffffff;
    border-bottom: 1px solid #dee2e6;
    padding: 15px;
  }
  
  .po-status {
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 600;
  }
  
  .status-pending {
    background-color: #ffffff;
    color: #6c757d;
    border: 1px solid #dee2e6;
  }
  
  .status-approved {
    background-color: #d1edff;
    color: #0c5460;
  }
  
  .status-completed {
    background-color: #d4edda;
    color: #155724;
  }
  
  .status-cancelled {
    background-color: #f8d7da;
    color: #721c24;
  }
</style>

<div class="card border-0 shadow-sm mb-4">
  <div class="card-body">
    <h5 class="mb-0 fw-bold">
      <i class="bi bi-clipboard-check me-2"></i>Purchase Order Approval
    </h5>
    <p class="text-muted mb-0 mt-2">Review and approve pending Purchase Orders</p>
  </div>
</div>

<?php if (empty($pendingPOs)): ?>
<div class="card border-0 shadow-sm">
  <div class="card-body text-center py-5">
    <i class="bi bi-check-circle text-success" style="font-size: 4rem;"></i>
    <h5 class="mt-3">No Pending Purchase Orders</h5>
    <p class="text-muted">All Purchase Orders have been processed.</p>
  </div>
</div>
<?php else: ?>
  <?php foreach ($pendingPOs as $po): ?>
  <div class="po-approval-card">
    <div class="po-header">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <h6 class="mb-1 fw-bold">PO Number: <?= htmlspecialchars($po['poNumber']) ?></h6>
          <small class="text-muted">PR Number: <?= htmlspecialchars($po['prNumber']) ?></small>
        </div>
        <span class="badge-pending">Pending Approval</span>
      </div>
    </div>
    
    <div class="po-body">
      <div class="row mb-3">
        <div class="col-md-6">
          <strong>Supplier:</strong> <?= htmlspecialchars($po['supplier']) ?><br>
          <strong>Location:</strong> <?= htmlspecialchars($po['location'] ?: '-') ?><br>
          <strong>Order Date:</strong> <?= htmlspecialchars($po['orderDateFormatted']) ?>
        </div>
        <div class="col-md-6">
          <strong>Delivery Date:</strong> <?= htmlspecialchars($po['deliveryDateFormatted'] ?: '-') ?><br>
          <strong>Due Date:</strong> <?= htmlspecialchars($po['dueDateFormatted'] ?: '-') ?><br>
          <strong>Created:</strong> <?= date('d/m/Y H:i', strtotime($po['createdAt'])) ?>
        </div>
      </div>
      
      <?php if ($po['notes']): ?>
      <div class="alert alert-info mb-3">
        <strong>Notes:</strong> <?= htmlspecialchars($po['notes']) ?>
      </div>
      <?php endif; ?>
      
      <div class="po-items-table">
        <h6 class="mb-3">Items:</h6>
        <div class="table-responsive">
          <table class="table table-bordered table-sm">
            <thead class="table-light">
              <tr>
                <th>Code</th>
                <th>Product Name</th>
                <th>Category</th>
                <th>Unit</th>
                <th class="text-end">Quantity</th>
                <th class="text-end">Price</th>
                <th class="text-end">Total</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($po['items'] as $item): ?>
              <tr>
                <td class="fw-bold"><?= htmlspecialchars($item['stockCode']) ?></td>
                <td><?= htmlspecialchars($item['stockName']) ?></td>
                <td><?= htmlspecialchars($item['category']) ?></td>
                <td><?= htmlspecialchars($item['unit']) ?></td>
                <td class="text-end"><?= number_format($item['quantity']) ?></td>
                <td class="text-end">Rp <?= number_format($item['price'], 0, ',', '.') ?></td>
                <td class="text-end fw-bold">Rp <?= number_format($item['total'], 0, ',', '.') ?></td>
              </tr>
              <?php endforeach; ?>
              <tr class="table-primary">
                <td colspan="6" class="text-end fw-bold">Grand Total:</td>
                <td class="text-end fw-bold">Rp <?= number_format($po['grandTotal'], 0, ',', '.') ?></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      
      <?php if ($po['cancellationReason']): ?>
      <div class="alert alert-danger mb-3">
        <strong><i class="bi bi-exclamation-triangle me-2"></i>Alasan Ditolak:</strong><br>
        <?= nl2br(htmlspecialchars($po['cancellationReason'])) ?>
      </div>
      <?php endif; ?>
      
      <div class="action-buttons">
        <div class="d-flex gap-2 justify-content-end">
          <button class="btn btn-danger" onclick="rejectPO('<?= htmlspecialchars($po['poNumber']) ?>')">
            <i class="bi bi-x-circle me-2"></i>Reject
          </button>
          <button class="btn btn-success" onclick="approvePO('<?= htmlspecialchars($po['poNumber']) ?>')">
            <i class="bi bi-check-circle me-2"></i>Approve
          </button>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
<?php endif; ?>

<!-- PO Records Section (Approved & Cancelled) -->
<div class="card border-0 shadow-sm mt-5">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <div>
        <h5 class="mb-0 fw-bold">
          <i class="bi bi-list-check me-2"></i>Purchase Order Records
        </h5>
        <p class="text-muted mb-0 mt-2">View approved and cancelled Purchase Orders</p>
      </div>
      <div class="d-flex gap-2 align-items-center">
        <select class="form-select" id="statusFilter" style="width: auto;">
          <option value="">All Status</option>
          <option value="approved">Approved</option>
          <option value="cancelled">Cancelled</option>
        </select>
      </div>
    </div>
    
    <!-- PO Records List -->
    <div id="poRecordsList"></div>
    <div id="poPagination"></div>
  </div>
</div>

<!-- Modal for Rejection Reason -->
<div class="modal fade" id="rejectPOModal" tabindex="-1" aria-labelledby="rejectPOModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title" id="rejectPOModalLabel">
          <i class="bi bi-x-circle me-2"></i>Tolak Purchase Order
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="rejectPO_no" value="">
        <div class="alert alert-warning">
          <i class="bi bi-exclamation-triangle me-2"></i>
          <strong>Peringatan:</strong> Tindakan ini tidak dapat dibatalkan. Purchase Order akan ditolak dan status Purchase Request terkait akan diubah menjadi "Cancelled".
        </div>
        <div class="mb-3">
          <label for="cancellation_reason" class="form-label">
            <strong>Alasan Penolakan <span class="text-danger">*</span></strong>
          </label>
          <textarea 
            class="form-control" 
            id="cancellation_reason" 
            rows="4" 
            placeholder="Masukkan alasan mengapa Purchase Order ini ditolak..."
            required
          ></textarea>
          <small class="text-muted">Alasan penolakan wajib diisi untuk dokumentasi dan audit.</small>
        </div>
        <div id="rejectErrorMsg" class="alert alert-danger d-none" role="alert"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
          <i class="bi bi-x me-2"></i>Batal
        </button>
        <button type="button" class="btn btn-danger" onclick="confirmRejectPO()">
          <i class="bi bi-x-circle me-2"></i>Konfirmasi Tolak
        </button>
      </div>
    </div>
  </div>
</div>

<script>
function approvePO(poNo) {
    if (!confirm('Are you sure you want to approve this Purchase Order?')) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'approve');
    formData.append('po_no', poNo);
    
    fetch('', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.ok) {
            alert('Purchase Order approved successfully!');
            location.reload();
        } else {
            alert('Error: ' + (data.message || 'Failed to approve Purchase Order'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Error approving Purchase Order');
    });
}

function rejectPO(poNo) {
    // Show modal for cancellation reason
    const modal = document.getElementById('rejectPOModal');
    const poNoInput = document.getElementById('rejectPO_no');
    const reasonTextarea = document.getElementById('cancellation_reason');
    
    poNoInput.value = poNo;
    reasonTextarea.value = '';
    
    // Clear any previous error messages
    const errorMsg = document.getElementById('rejectErrorMsg');
    if (errorMsg) {
        errorMsg.textContent = '';
        errorMsg.classList.add('d-none');
    }
    
    // Show modal
    const bsModal = new bootstrap.Modal(modal);
    bsModal.show();
}

function confirmRejectPO() {
    const poNo = document.getElementById('rejectPO_no').value;
    const cancellationReason = document.getElementById('cancellation_reason').value.trim();
    const errorMsg = document.getElementById('rejectErrorMsg');
    
    // Validate reason
    if (!cancellationReason) {
        if (errorMsg) {
            errorMsg.textContent = 'Alasan cancellation wajib diisi';
            errorMsg.classList.remove('d-none');
        }
        return;
    }
    
    // Hide error message
    if (errorMsg) {
        errorMsg.classList.add('d-none');
    }
    
    // Confirm action
    if (!confirm('Apakah Anda yakin ingin menolak Purchase Order ini? Tindakan ini tidak dapat dibatalkan.')) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'reject');
    formData.append('po_no', poNo);
    formData.append('cancellation_reason', cancellationReason);
    
    fetch('', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.ok) {
            alert('Purchase Order berhasil ditolak!');
            // Hide modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('rejectPOModal'));
            if (modal) {
                modal.hide();
            }
            location.reload();
        } else {
            if (errorMsg) {
                errorMsg.textContent = data.message || 'Gagal menolak Purchase Order';
                errorMsg.classList.remove('d-none');
            } else {
                alert('Error: ' + (data.message || 'Failed to reject Purchase Order'));
            }
        }
    })
    .catch(error => {
        console.error('Error:', error);
        if (errorMsg) {
            errorMsg.textContent = 'Terjadi kesalahan saat menolak Purchase Order';
            errorMsg.classList.remove('d-none');
        } else {
            alert('Error rejecting Purchase Order');
        }
    });
}

// PO Records functionality
let poRecordsData = [];
let currentPage = 1;
let totalPages = 1;
let currentStatusFilter = '';

function formatCurrency(amount) {
  return new Intl.NumberFormat('id-ID').format(Number(amount) || 0);
}

function getStatusClass(status) {
  const statusLower = (status || '').toLowerCase();
  switch(statusLower) {
    case 'pending': return 'status-pending';
    case 'approved': return 'status-approved';
    case 'completed': return 'status-completed';
    case 'cancelled': return 'status-cancelled';
    default: return 'status-pending';
  }
}

function formatStatus(status) {
  const statusLower = (status || '').toLowerCase();
  switch(statusLower) {
    case 'pending': return 'Pending';
    case 'approved': return 'Approved';
    case 'completed': return 'Completed';
    case 'cancelled': return 'Cancelled';
    default: return 'Pending';
  }
}

function renderPORecords() {
  const container = document.getElementById('poRecordsList');
  container.innerHTML = '';
  
  if (poRecordsData.length === 0) {
    container.innerHTML = `
      <div class="text-center py-5">
        <i class="bi bi-inbox display-1 text-muted"></i>
        <h5 class="text-muted mt-3">No Purchase Orders Found</h5>
        <p class="text-muted">No approved or cancelled purchase orders found</p>
      </div>
    `;
    return;
  }
  
  poRecordsData.forEach(po => {
    const cardHTML = `
      <div class="po-record-card" onclick="viewPODetails('${po.poNumber}')" style="cursor: pointer;">
        <div class="po-header" style="background-color: #ffffff; border-bottom: 1px solid #dee2e6;">
          <div class="row align-items-center">
            <div class="col-md-8">
              <div class="d-flex align-items-center gap-3">
                <div>
                  <h6 class="mb-1 fw-bold text-dark">${po.poNumber}</h6>
                  <small class="text-muted">PR: ${po.prNumber} | Supplier: ${po.supplier}</small>
                  ${po.approvedByName ? `<br><small class="text-muted"><i class="bi bi-person-check me-1"></i>${po.approvedByName}</small>` : ''}
                </div>
              </div>
            </div>
            <div class="col-md-4 text-end">
              <div class="d-flex align-items-center justify-content-end gap-3">
                <span class="po-status ${getStatusClass(po.status)}">${formatStatus(po.status)}</span>
                <strong class="text-primary">Rp ${formatCurrency(po.grandTotal)}</strong>
              </div>
            </div>
          </div>
        </div>
        
        ${po.status === 'cancelled' && po.cancellationReason ? `
        <div class="card-body border-top">
          <div class="alert alert-danger mb-0 py-2">
            <small>
              <strong><i class="bi bi-exclamation-triangle me-1"></i>Ditolak:</strong> 
              ${po.cancellationReason.length > 100 ? po.cancellationReason.substring(0, 100) + '...' : po.cancellationReason}
            </small>
          </div>
        </div>
        ` : ''}
      </div>
    `;
    
    container.innerHTML += cardHTML;
  });
}

function viewPODetails(poNumber) {
  const po = poRecordsData.find(p => p.poNumber === poNumber);
  if (!po) {
    alert('Purchase Order not found');
    return;
  }
  
  // Create modal HTML
  const modalHTML = `
    <div class="modal fade" id="poDetailModal" tabindex="-1" aria-labelledby="poDetailModalLabel" aria-hidden="true">
      <div class="modal-dialog modal-xl">
        <div class="modal-content">
          <div class="modal-header bg-primary text-white">
            <h5 class="modal-title" id="poDetailModalLabel">
              <i class="bi bi-file-earmark-text me-2"></i>Purchase Order Details
            </h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body" style="max-height: 80vh; overflow-y: auto;">
            <!-- Company Header -->
            <div class="company-header" style="padding-bottom: 5px; margin-bottom: 8px;">
              <div class="row align-items-center">
                <div class="col-md-8">
                  <div class="d-flex align-items-center gap-3">
                    <div class="logo-container" style="width: 75px; height: 75px;">
                      <img src="../assets/img/PJP logo.png" alt="PJP Logo" class="img-fluid" style="width: 100%; height: 100%; object-fit: contain;">
                    </div>
                    <div>
                      <div class="company-name" style="font-size: 20px; font-weight: bold; color: rgb(0, 0, 0);">PT Pengembangan Jaya Papua</div>
                      <div class="company-address" style="font-size: 16px; color: #6c757d;">JI Cendrawasih SP 3 Timika - Papua</div>
                    </div>
                  </div>
                </div>
                <div class="col-md-4 pr-number-header" style="text-align: right; font-size: 14px;">
                  <strong>PO No: ${po.poNumber}</strong>
                </div>
              </div>
            </div>
            
            <!-- Document Title -->
            <div class="document-title" style="text-align: center; font-size: 18px; font-weight: bold; color: #0d6efd; margin: 8px 0; padding: 5px 0;">
              PURCHASE ORDER
            </div>
            
            <!-- PO Details Boxes -->
            <div class="row mb-3">
              <!-- Left Box -->
              <div class="col-md-7">
                <div class="request-details-box" style="border: 1px solid #4c5aff; border-radius: 6px; padding: 8px 12px; background-color: #ffffff; margin-bottom: 15px;">
                  <div class="mb-2" style="font-size: 16px;">
                    Supplier: <strong style="font-size: 16px;">${po.supplier}</strong>
                  </div>
                  <div class="mb-2" style="font-size: 16px;">
                    PR No: <strong style="font-size: 16px;">${po.prNumber}</strong>
                  </div>
                  <div class="mb-0" style="font-size: 16px;">
                    Location: <strong style="font-size: 16px;">${po.location || '-'}</strong>
                  </div>
                </div>
              </div>
              
              <!-- Right Box -->
              <div class="col-md-5">
                <div class="request-details-box" style="border: 1px solid #4c5aff; border-radius: 6px; padding: 8px 12px; background-color: #ffffff; margin-bottom: 15px;">
                  <div class="mb-2" style="font-size: 16px;">
                    Date: <strong style="font-size: 16px;">${po.orderDateFormatted || po.orderDate || '-'}</strong>
                  </div>
                  <div class="mb-2" style="font-size: 16px;">
                    Delivery Date: <strong style="font-size: 16px;">${po.deliveryDateFormatted || po.deliveryDate || '-'}</strong>
                  </div>
                  <div class="mb-0" style="font-size: 16px;">
                    Due Date: <strong style="font-size: 16px;">${po.dueDateFormatted || po.dueDate || '-'}</strong>
                  </div>
                </div>
              </div>
            </div>
            
            ${po.status === 'approved' && po.approvedByName ? `
            <!-- Approved By Section -->
            <div class="alert alert-success mb-3">
              <h6 class="alert-heading">
                <i class="bi bi-check-circle me-2"></i>Purchase Order Disetujui
              </h6>
              <hr>
              <p class="mb-0"><strong>Disetujui oleh:</strong> ${po.approvedByName}</p>
            </div>
            ` : ''}
            
            ${po.status === 'cancelled' && po.cancellationReason ? `
            <!-- Cancellation Reason Alert -->
            <div class="alert alert-danger mb-3">
              <h6 class="alert-heading">
                <i class="bi bi-exclamation-triangle me-2"></i>Purchase Order Ditolak
              </h6>
              <hr>
              <p class="mb-0"><strong>Alasan Penolakan:</strong></p>
              <p class="mb-0" style="white-space: pre-wrap;">${po.cancellationReason}</p>
            </div>
            ` : ''}
            
            <hr class="my-3">
            
            <!-- Items Table -->
            <div class="table-responsive">
              <table class="table table-bordered">
                <thead class="table-light">
                  <tr>
                    <th>Stock Code</th>
                    <th>Stock Name</th>
                    <th>Category</th>
                    <th class="text-center">Unit</th>
                    <th class="text-end">Quantity</th>
                    <th class="text-end">Price</th>
                    <th class="text-end">Total</th>
                  </tr>
                </thead>
                <tbody>
                  ${po.items.map(item => `
                    <tr>
                      <td class="fw-bold">${item.stockCode}</td>
                      <td>${item.stockName}</td>
                      <td>${item.category}</td>
                      <td class="text-center">${item.unit}</td>
                      <td class="text-end">${formatCurrency(item.quantity)}</td>
                      <td class="text-end">Rp ${formatCurrency(item.price)}</td>
                      <td class="text-end fw-bold">Rp ${formatCurrency(item.total)}</td>
                    </tr>
                  `).join('')}
                  <tr class="table-primary">
                    <td colspan="6" class="text-end fw-bold">Grand Total:</td>
                    <td class="text-end fw-bold">Rp ${formatCurrency(po.grandTotal)}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            <button type="button" class="btn btn-primary" onclick="printPO('${po.poNumber}')">
              <i class="bi bi-printer me-2"></i>Print
            </button>
          </div>
        </div>
      </div>
    </div>
  `;
  
  // Remove existing modal if any
  const existingModal = document.getElementById('poDetailModal');
  if (existingModal) {
    existingModal.remove();
  }
  
  // Add modal to body
  document.body.insertAdjacentHTML('beforeend', modalHTML);
  
  // Show modal
  const modal = new bootstrap.Modal(document.getElementById('poDetailModal'));
  modal.show();
}

function printPO(poNumber) {
  const po = poRecordsData.find(p => p.poNumber === poNumber);
  if (!po) {
    alert('Purchase Order not found');
    return;
  }
  
  // Create print window
  const printWindow = window.open('', '_blank');
  const printContent = `
    <!DOCTYPE html>
    <html>
    <head>
      <title>Purchase Order - ${po.poNumber}</title>
      <style>
        @media print {
          @page { margin: 1cm; }
          body { margin: 0; }
        }
        body { font-family: Arial, sans-serif; margin: 20px; }
        .company-header { padding-bottom: 5px; margin-bottom: 8px; }
        .company-name { font-size: 20px; font-weight: bold; }
        .company-address { font-size: 16px; color: #6c757d; }
        .document-title { text-align: center; font-size: 18px; font-weight: bold; color: #0d6efd; margin: 8px 0; padding: 5px 0; }
        .request-details-box { border: 1px solid #4c5aff; border-radius: 6px; padding: 8px 12px; background-color: #ffffff; margin-bottom: 15px; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; font-weight: bold; }
        .text-end { text-align: right; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }
        .approved-section { margin: 20px 0; padding: 15px; background-color: #d1edff; border: 1px solid #0c5460; border-radius: 5px; }
      </style>
    </head>
    <body>
      <div class="company-header">
        <div style="display: flex; align-items: center; gap: 15px; margin-bottom: 10px;">
          <div style="width: 75px; height: 75px;">
            <img src="../assets/img/PJP logo.png" alt="PJP Logo" style="width: 100%; height: 100%; object-fit: contain;">
          </div>
          <div>
            <div class="company-name">PT Pengembangan Jaya Papua</div>
            <div class="company-address">JI Cendrawasih SP 3 Timika - Papua</div>
          </div>
        </div>
        <div style="text-align: right; font-size: 14px;">
          <strong>PO No: ${po.poNumber}</strong>
        </div>
      </div>
      
      <div class="document-title">PURCHASE ORDER</div>
      
      <div style="display: flex; gap: 20px; margin-bottom: 20px;">
        <div style="flex: 1;">
          <div class="request-details-box">
            <div style="margin-bottom: 8px; font-size: 16px;">Supplier: <strong>${po.supplier}</strong></div>
            <div style="margin-bottom: 8px; font-size: 16px;">PR No: <strong>${po.prNumber}</strong></div>
            <div style="font-size: 16px;">Location: <strong>${po.location || '-'}</strong></div>
          </div>
        </div>
        <div style="flex: 1;">
          <div class="request-details-box">
            <div style="margin-bottom: 8px; font-size: 16px;">Date: <strong>${po.orderDateFormatted || po.orderDate || '-'}</strong></div>
            <div style="margin-bottom: 8px; font-size: 16px;">Delivery Date: <strong>${po.deliveryDateFormatted || po.deliveryDate || '-'}</strong></div>
            <div style="font-size: 16px;">Due Date: <strong>${po.dueDateFormatted || po.dueDate || '-'}</strong></div>
          </div>
        </div>
      </div>
      
      ${po.status === 'approved' && po.approvedByName ? `
      <div class="approved-section">
        <strong>Approved by Manager:</strong> ${po.approvedByName}
      </div>
      ` : ''}
      
      <table>
        <thead>
          <tr>
            <th>Stock Code</th>
            <th>Stock Name</th>
            <th>Category</th>
            <th class="text-center">Unit</th>
            <th class="text-end">Quantity</th>
            <th class="text-end">Price</th>
            <th class="text-end">Total</th>
          </tr>
        </thead>
        <tbody>
          ${po.items.map(item => `
            <tr>
              <td class="fw-bold">${item.stockCode}</td>
              <td>${item.stockName}</td>
              <td>${item.category}</td>
              <td class="text-center">${item.unit}</td>
              <td class="text-end">${formatCurrency(item.quantity)}</td>
              <td class="text-end">Rp ${formatCurrency(item.price)}</td>
              <td class="text-end fw-bold">Rp ${formatCurrency(item.total)}</td>
            </tr>
          `).join('')}
          <tr style="background-color: #e7f3ff;">
            <td colspan="6" class="text-end fw-bold">Grand Total:</td>
            <td class="text-end fw-bold">Rp ${formatCurrency(po.grandTotal)}</td>
          </tr>
        </tbody>
      </table>
    </body>
    </html>
  `;
  
  printWindow.document.write(printContent);
  printWindow.document.close();
  printWindow.focus();
  
  setTimeout(() => {
    printWindow.print();
  }, 500);
}

// Load PO Records from database
async function loadPORecordsFromDatabase(page = 1, statusFilter = '') {
  try {
    const url = new URL('po_approval.php', window.location.href);
    url.searchParams.set('ajax', '1');
    url.searchParams.set('page', page);
    if (statusFilter) {
      url.searchParams.set('status', statusFilter);
    }
    
    const response = await fetch(url);
    const data = await response.json();
    
    if (data.ok && data.poList) {
      poRecordsData = data.poList;
      currentPage = page;
      if (data.pagination) {
        totalPages = data.pagination.total_pages;
      }
      renderPORecords();
      renderPagination();
    } else {
      console.error('Error loading PO records:', data.message || 'Unknown error');
      document.getElementById('poRecordsList').innerHTML = `
        <div class="text-center py-5">
          <i class="bi bi-exclamation-triangle display-1 text-warning"></i>
          <h5 class="text-muted mt-3">Error Loading Purchase Orders</h5>
          <p class="text-muted">${data.message || 'Failed to load data from database'}</p>
        </div>
      `;
    }
  } catch (error) {
    console.error('Error fetching PO records:', error);
    document.getElementById('poRecordsList').innerHTML = `
      <div class="text-center py-5">
        <i class="bi bi-exclamation-triangle display-1 text-danger"></i>
        <h5 class="text-muted mt-3">Error Loading Purchase Orders</h5>
        <p class="text-muted">Network error: ${error.message}</p>
      </div>
    `;
  }
}

// Render pagination controls
function renderPagination() {
  const container = document.getElementById('poPagination');
  if (totalPages <= 1) {
    container.innerHTML = '';
    return;
  }
  
  let paginationHTML = '<nav aria-label="PO Records pagination"><ul class="pagination justify-content-center">';
  
  // First page
  if (currentPage > 1) {
    paginationHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadPORecordsFromDatabase(1, currentStatusFilter); return false;" aria-label="First">&laquo;&laquo;</a></li>`;
  } else {
    paginationHTML += '<li class="page-item disabled"><span class="page-link">&laquo;&laquo;</span></li>';
  }
  
  // Previous
  if (currentPage > 1) {
    paginationHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadPORecordsFromDatabase(${currentPage - 1}, currentStatusFilter); return false;" aria-label="Previous">&laquo;</a></li>`;
  } else {
    paginationHTML += '<li class="page-item disabled"><span class="page-link">&laquo;</span></li>';
  }
  
  // Page numbers
  const startPage = Math.max(1, currentPage - 2);
  const endPage = Math.min(totalPages, currentPage + 2);
  
  for (let i = startPage; i <= endPage; i++) {
    if (i === currentPage) {
      paginationHTML += `<li class="page-item active"><span class="page-link">${i}</span></li>`;
    } else {
      paginationHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadPORecordsFromDatabase(${i}, currentStatusFilter); return false;">${i}</a></li>`;
    }
  }
  
  // Next
  if (currentPage < totalPages) {
    paginationHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadPORecordsFromDatabase(${currentPage + 1}, currentStatusFilter); return false;" aria-label="Next">&raquo;</a></li>`;
  } else {
    paginationHTML += '<li class="page-item disabled"><span class="page-link">&raquo;</span></li>';
  }
  
  // Last page
  if (currentPage < totalPages) {
    paginationHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadPORecordsFromDatabase(${totalPages}, currentStatusFilter); return false;" aria-label="Last">&raquo;&raquo;</a></li>`;
  } else {
    paginationHTML += '<li class="page-item disabled"><span class="page-link">&raquo;&raquo;</span></li>';
  }
  
  paginationHTML += '</ul></nav>';
  container.innerHTML = paginationHTML;
}

// Initialize PO Records on page load
document.addEventListener('DOMContentLoaded', function() {
  loadPORecordsFromDatabase();
  
  // Status filter change
  const statusFilter = document.getElementById('statusFilter');
  if (statusFilter) {
    statusFilter.addEventListener('change', function() {
      currentStatusFilter = this.value;
      loadPORecordsFromDatabase(1, currentStatusFilter);
    });
  }
});
</script>

<?php 
$GLOBALS['content'] = ob_get_clean(); 
require __DIR__.'/../layout.php'; 
?>

