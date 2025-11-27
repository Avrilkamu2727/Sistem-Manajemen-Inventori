<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Finance']);

$user = current_user();

// AJAX endpoint to save Purchase Order to database
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['ajax']) && $_GET['ajax'] == 'save_po') {
    header('Content-Type: application/json');
    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        $data = $payload['data'] ?? [];
        
        $poNo = trim($data['poNumber'] ?? '');
        $prNo = trim($data['prNumber'] ?? '');
        $supplier = trim($data['supplier'] ?? '');
        $location = trim($data['location'] ?? '');
        $orderDate = trim($data['orderDate'] ?? date('Y-m-d'));
        $deliveryDate = trim($data['deliveryDate'] ?? null);
        $dueDate = trim($data['dueDate'] ?? null);
        $grandTotal = (float)($data['grandTotal'] ?? 0);
        $items = $data['items'] ?? [];
        
        if ($poNo === '' || $prNo === '' || $supplier === '') {
            echo json_encode(['ok' => false, 'message' => 'Missing required fields']);
            exit;
        }
        
        // Parse dates
        if ($orderDate && strpos($orderDate, '/') !== false) {
            $p = explode('/', $orderDate);
            $orderDate = sprintf('%04d-%02d-%02d', (int)$p[2], (int)$p[1], (int)$p[0]);
        }
        if ($deliveryDate && strpos($deliveryDate, '/') !== false) {
            $p = explode('/', $deliveryDate);
            $deliveryDate = sprintf('%04d-%02d-%02d', (int)$p[2], (int)$p[1], (int)$p[0]);
        }
        if ($dueDate && strpos($dueDate, '/') !== false) {
            $p = explode('/', $dueDate);
            $dueDate = sprintf('%04d-%02d-%02d', (int)$p[2], (int)$p[1], (int)$p[0]);
        }
        
        // Validate due date is not in the past
        if ($dueDate) {
            $today = date('Y-m-d');
            if ($dueDate < $today) {
                echo json_encode(['ok' => false, 'message' => 'Date tidak boleh tanggal yang sudah lewat.']);
                exit;
            }
        }
        
        // Check if PO number already exists
        $exists = query('SELECT id FROM purchase_orders WHERE po_no = ? LIMIT 1', [$poNo])->fetch();
        if ($exists) {
            echo json_encode(['ok' => false, 'message' => 'PO number already exists']);
            exit;
        }
        
        // Get PR ID and update PR status to 'approved'
        $pr = query('SELECT id FROM purchase_requests WHERE pr_no = ? LIMIT 1', [$prNo])->fetch();
        if (!$pr) {
            echo json_encode(['ok' => false, 'message' => 'Purchase Request not found']);
            exit;
        }
        
        // Insert PO with status 'pending' (requires Manager approval)
        $createdAt = date('Y-m-d H:i:s');
        query('INSERT INTO purchase_orders(po_no, pr_no, supplier, location, order_date, delivery_date, due_date, grand_total, status, created_by, created_at) VALUES(?,?,?,?,?,?,?,?,"pending",?,?)', [
            $poNo, $prNo, $supplier, $location, $orderDate ?: date('Y-m-d'), $deliveryDate, $dueDate, $grandTotal, ($user['id'] ?? null), $createdAt
        ]);
        $poId = (int)db()->lastInsertId();
        
        // Insert PO items
        foreach ($items as $it) {
            query('INSERT INTO purchase_order_items(po_id, stock_code, stock_name, category, unit, quantity, price, total) VALUES(?,?,?,?,?,?,?,?)', [
                $poId,
                trim($it['stockCode'] ?? ''),
                trim($it['stockName'] ?? ''),
                trim($it['category'] ?? ''),
                trim($it['unit'] ?? ''),
                (int)($it['quantity'] ?? 0),
                (float)($it['price'] ?? 0),
                (float)($it['total'] ?? 0)
            ]);
        }
        
        // Update PR status to 'approved' only after PO is approved by Manager
        // PR status remains as is until PO is approved
        
        echo json_encode(['ok' => true, 'po_no' => $poNo, 'po_id' => $poId]);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// AJAX endpoint to get Purchase Requests from database
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');
    try {
        // Group PRs by pr_no and get all items for each PR
        // Exclude PRs that already have a PO created
        $prHeaders = query(
            'SELECT DISTINCT pr.id, pr.pr_no, 
                    DATE_FORMAT(pr.pr_date, "%e %M %Y") AS date,
                    pr.pr_date AS date_raw,
                    pr.status, pr.title_note, pr.issued_for, 
                    DATE_FORMAT(pr.delivery_date, "%e %M %Y") AS delivery_date,
                    pr.delivery_date AS delivery_date_raw,
                    pr.location
             FROM purchase_requests pr
             WHERE pr.pr_no NOT IN (
                 SELECT DISTINCT po.pr_no 
                 FROM purchase_orders po 
                 WHERE po.pr_no IS NOT NULL
             )
             ORDER BY pr.pr_date DESC, pr.id DESC'
        )->fetchAll();
        
        $prList = [];
        foreach ($prHeaders as $header) {
            $prId = (int)$header['id'];
            $items = query(
                'SELECT stock_code, stock_name, category, unit, quantity, price, total
                 FROM purchase_request_items
                 WHERE pr_id = ?
                 ORDER BY id',
                [$prId]
            )->fetchAll();
            
            $prList[] = [
                'prNo' => $header['pr_no'],
                'date' => $header['date'],
                'dateRaw' => $header['date_raw'] ?? '',
                'status' => $header['status'] ?? 'draft',
                'titleNote' => $header['title_note'] ?? '',
                'issuedFor' => $header['issued_for'] ?? '',
                'location' => $header['location'] ?? '',
                'deliveryDate' => $header['delivery_date'] ?? '',
                'deliveryDateRaw' => $header['delivery_date_raw'] ?? '',
                'note' => $header['title_note'] ?? '',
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
        
        echo json_encode(['ok' => true, 'prList' => $prList]);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

ob_start();
?>

<style>
  .pr-list-card {
    border: 1px solid #dee2e6;
    border-radius: 8px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
  }
  
  .pr-list-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    border-color: #0d6efd;
  }
  
  .pr-header {
    padding: 15px;
    cursor: pointer;
    border-bottom: 1px solid #dee2e6;
    background-color: #f8f9fa;
  }
  
  .pr-header.active {
    background-color: #e7f1ff;
    border-bottom: 2px solid #0d6efd;
  }
  
  .pr-details {
    padding: 20px;
    background-color: #ffffff;
  }
  
  .company-header {
    padding-bottom: 5px;
    margin-bottom: 8px;
  }
  
  .company-header .logo-container {
    width: 75px;
    height: 75px;
  }
  
  .company-header .company-name {
    font-size: 20px;
    font-weight: bold;
    color:rgb(0, 0, 0);
  }
  
  .company-header .company-address {
    font-size: 16px;
    color: #6c757d;
  }
  
  .pr-number-header {
    text-align: right;
    font-size: 14px;
  }
  
  .document-title {
    text-align: center;
    font-size: 18px;
    font-weight: bold;
    color: #0d6efd;
    margin: 8px 0;
    padding: 5px 0;
  }
  
  .request-details-box {
    border: 1px solid #4c5aff;
    border-radius: 6px;
    padding: 8px 12px;
    background-color: #ffffff;
    margin-bottom: 15px;
  }
  
  .request-details-box small {
    font-size: 16px;
  }
  
  .request-details-box strong {
    font-size: 16px;
  }
  
  .pr-item-row {
    padding: 10px 0;
    border-bottom: 1px solid #f0f0f0;
  }
  
  .pr-item-row:last-child {
    border-bottom: none;
  }
  
  .badge-status-approved {
    background-color: #198754;
    color: white;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
  }
  
  .btn-create-po {
    background: linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%);
    border: none;
    color: white;
    padding: 10px 25px;
    border-radius: 6px;
    font-weight: 600;
    transition: all 0.3s ease;
  }
  
  .btn-create-po:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(13, 110, 253, 0.3);
  }
</style>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h3 class="text-dark fw-bold mb-1">Purchase Order</h3>
  </div>
</div>

<!-- Purchase Request List -->
<div class="container-fluid px-0">
  <!-- Sample PR Data - This would normally come from database -->
  <div id="prList"></div>
</div>

<script>
// PR data loaded from database
let prListData = [];

function togglePRDetails(prNo) {
  const detailsDiv = document.getElementById(`prDetails-${prNo}`);
  
  if (detailsDiv.style.display === 'none' || !detailsDiv.style.display) {
    detailsDiv.style.display = 'block';
  } else {
    detailsDiv.style.display = 'none';
  }
}

function calculateGrandTotal(pr) {
  return pr.items.reduce((sum, item) => sum + (Number(item.total) || 0), 0);
}

function formatCurrency(amount) {
  return new Intl.NumberFormat('id-ID').format(Number(amount) || 0);
}

function renderPRList() {
  const container = document.getElementById('prList');
  container.innerHTML = '';
  
  if (prListData.length === 0) {
    container.innerHTML = `
      <div class="text-center py-5">
        <i class="bi bi-inbox display-1 text-muted"></i>
        <h5 class="text-muted mt-3">No Purchase Requests Available</h5>
        <p class="text-muted">Purchase Requests from Storage will appear here</p>
      </div>
    `;
    return;
  }
  
  prListData.forEach(pr => {
    const grandTotal = calculateGrandTotal(pr);
    const cardHTML = `
      <div class="pr-list-card">
        <div class="pr-header" onclick="togglePRDetails('${pr.prNo}')">
          <div class="d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-3">
              <div>
                <h6 class="mb-1 fw-bold text-dark">${pr.prNo}</h6>
                <small class="text-muted">Date: ${pr.date} | Delivery: ${pr.deliveryDate}</small>
              </div>
            </div>
            <div class="d-flex align-items-center gap-3">
            </div>
          </div>
        </div>
        
        <div class="pr-details" id="prDetails-${pr.prNo}" style="display: none;">
          <!-- Company Header -->
          <div class="company-header">
            <div class="row align-items-center">
              <div class="col-md-8">
                <div class="d-flex align-items-center gap-3">
                  <div class="logo-container">
                    <img src="../assets/img/PJP logo.png" alt="PJP Logo" class="img-fluid" style="width: 100%; height: 100%; object-fit: contain;">
                  </div>
                  <div>
                    <div class="company-name">PT Pengembangan Jaya Papua</div>
                    <div class="company-address">JI Cendrawasih SP 3 Timika - Papua</div>
                  </div>
                </div>
              </div>
              <div class="col-md-4 pr-number-header">
                <strong>PR No: ${pr.prNo}</strong>
              </div>
            </div>
          </div>
          
          <!-- Document Title -->
          <div class="document-title">
            PURCHASE REQUEST
          </div>
          
          <!-- Request Details Boxes -->
          <div class="row mb-3">
            <!-- Left Box -->
            <div class="col-md-7">
              <div class="request-details-box">
                <div class="mb-2">
                  Note: <strong>${pr.titleNote || pr.note || ''}</strong>
                </div>
                <div class="mb-2">
                  Issued for: <strong>${pr.issuedFor}</strong>
                </div>
                <div class="mb-0">
                  Location: <strong>${pr.location}</strong>
                </div>
              </div>
            </div>
            
            <!-- Right Box -->
            <div class="col-md-5">
              <div class="request-details-box">
                <div class="mb-2">
                  Date: <strong>${pr.date}</strong>
                </div>
                <div class="mb-0">
                  Delivery Date: <strong>${pr.deliveryDate}</strong>
                </div>
              </div>
            </div>
          </div>
          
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
                ${pr.items.map(item => `
                  <tr>
                    <td>${item.stockCode}</td>
                    <td>${item.stockName}</td>
                    <td>${item.category}</td>
                    <td class="text-center">${item.unit}</td>
                    <td class="text-end">${formatCurrency(item.quantity)}</td>
                    <td class="text-end">Rp ${formatCurrency(item.price)}</td>
                    <td class="text-end"><strong>Rp ${formatCurrency(item.total)}</strong></td>
                  </tr>
                `).join('')}
                <tr class="table-light">
                  <td colspan="6" class="text-end fw-bold">Grand Total:</td>
                  <td class="text-end fw-bold text-primary">Rp ${formatCurrency(grandTotal)}</td>
                </tr>
              </tbody>
            </table>
          </div>
          
          <!-- Create PO Button -->
          <div class="text-end mt-3">
            <button class="btn btn-create-po" onclick="createPO('${pr.prNo}')">
              <i class="bi bi-plus-circle me-2"></i> Create PO
            </button>
          </div>
        </div>
      </div>
    `;
    
    container.innerHTML += cardHTML;
  });
}

function createPO(prNo) {
  // Find the PR data
  const pr = prListData.find(p => p.prNo === prNo);
  
  if (!pr) {
    alert('Purchase Request not found');
    return;
  }
  
  // Show Create PO Modal
  showCreatePOModal(pr);
}

function showCreatePOModal(pr) {
  // Create modal HTML
  const modalHTML = `
    <div class="modal fade" id="createPOModal" tabindex="-1" aria-labelledby="createPOModalLabel" aria-hidden="true">
      <div class="modal-dialog modal-xl">
        <div class="modal-content">
          <div class="modal-header bg-primary text-white">
            <h5 class="modal-title" id="createPOModalLabel">
              <i class="bi bi-file-earmark-plus me-2"></i>Create Purchase Order
            </h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body" style="max-height: 80vh; overflow-y: auto;">
            <!-- Company Header -->
            <div class="row mb-4">
              <div class="col-md-6">
                <div class="d-flex align-items-center mb-3">
                  <div class="me-3" style="width: 60px; height: 60px;">
                    <img src="../assets/img/PJP logo.png" alt="PJP Logo" class="img-fluid" style="width: 100%; height: 100%; object-fit: contain;">
                  </div>
                  <div>
                    <h4 class="mb-0 fw-bold">PT Pengembangan Jaya Papua</h4>
                    <small class="text-muted">Jl. Cendrawasih SP 3, Timika – Papua</small>
                  </div>
                </div>
              </div>
              <div class="col-md-6">
                <div class="row">
                  <div class="col-12">
                    <label class="form-label fw-bold">PO No</label>
                    <input type="text" class="form-control" id="poNumber" readonly>
                  </div>
                </div>
              </div>
            </div>

            <!-- PO Form Information -->
            <div class="card mb-4">
              <div class="card-header">
                <h6 class="mb-0 fw-bold">Purchase Order Information</h6>
              </div>
              <div class="card-body">
                <div class="row g-3">
                  <div class="col-md-3">
                    <label class="form-label fw-bold">PR No</label>
                    <input type="text" class="form-control" value="${pr.prNo}" readonly>
                  </div>
                  <div class="col-md-3">
                    <label class="form-label fw-bold">Supplier</label>
                    <input type="text" class="form-control" id="supplier" placeholder="Supplier Name">
                  </div>
                  <div class="col-md-3">
                    <label class="form-label fw-bold">Due Date</label>
                    <input type="date" class="form-control" id="dueDate" min="">
                    <div class="invalid-feedback" id="dueDateError" style="display: none;">
                        Date tidak boleh tanggal yang sudah lewat.
                    </div>
                  </div>
                  <div class="col-md-3">
                    <label class="form-label fw-bold">Location</label>
                    <input type="text" class="form-control" id="location" value="${pr.location}" readonly>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label fw-bold">Date</label>
                    <input type="text" class="form-control" id="orderDate" value="${pr.date || pr.dateRaw || ''}" readonly>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label fw-bold">Delivery Date</label>
                    <input type="text" class="form-control" id="deliveryDate" value="${pr.deliveryDate || pr.deliveryDateRaw || ''}" readonly>
                  </div>
                </div>
              </div>
            </div>

            <!-- Items Table -->
            <div class="card mb-4">
              <div class="card-header">
                <h6 class="mb-0 fw-bold">Items from Purchase Request</h6>
              </div>
              <div class="card-body p-0">
                <div class="table-responsive">
                  <table class="table table-bordered mb-0">
                    <thead class="table-light">
                      <tr>
                        <th>Stock Code</th>
                        <th>Stock Name</th>
                        <th>Category</th>
                        <th class="text-center">Unit</th>
                        <th class="text-end">Quantity</th>
                        <th class="text-end">Price per Unit</th>
                        <th class="text-end">Total</th>
                      </tr>
                    </thead>
                    <tbody>
                      ${pr.items.map(item => `
                        <tr>
                          <td>${item.stockCode}</td>
                          <td>${item.stockName}</td>
                          <td>${item.category}</td>
                          <td class="text-center">${item.unit}</td>
                          <td class="text-end">${formatCurrency(item.quantity)}</td>
                          <td class="text-end">Rp ${formatCurrency(item.price)}</td>
                          <td class="text-end"><strong>Rp ${formatCurrency(item.total)}</strong></td>
                        </tr>
                      `).join('')}
                      <tr class="table-light">
                        <td colspan="6" class="text-end fw-bold">Grand Total:</td>
                        <td class="text-end fw-bold text-primary">Rp ${formatCurrency(calculateGrandTotal(pr))}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="savePO('${pr.prNo}')">
              <i class="bi bi-save me-2"></i>Create Purchase Order
            </button>
          </div>
        </div>
      </div>
    </div>
  `;
  
  // Remove existing modal if any
  const existingModal = document.getElementById('createPOModal');
  if (existingModal) {
    existingModal.remove();
  }
  
  // Add modal to body
  document.body.insertAdjacentHTML('beforeend', modalHTML);
  
  // Initialize form
  initializePOForm();
  
  // Show modal
  const modal = new bootstrap.Modal(document.getElementById('createPOModal'));
  modal.show();
}

function initializePOForm() {
  // Generate PO Number
  generatePONumber();
  
  // Set min attribute for due date
  const today = new Date();
  const todayString = today.toISOString().split('T')[0];
  const dueDateInput = document.getElementById('dueDate');
  if (dueDateInput) {
    dueDateInput.setAttribute('min', todayString);
    dueDateInput.addEventListener('change', validateDueDate);
    dueDateInput.addEventListener('input', validateDueDate);
  }
}

// Validate due date - must be today or future date
function validateDueDate() {
  const dueDateInput = document.getElementById('dueDate');
  if (!dueDateInput) return true;
  
  const dueDate = dueDateInput.value;
  const errorDiv = document.getElementById('dueDateError');
  
  if (!dueDate) {
    // Empty date is handled by required validation
    dueDateInput.classList.remove('is-invalid');
    if (errorDiv) {
      errorDiv.style.display = 'none';
    }
    return true;
  }
  
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const selectedDate = new Date(dueDate);
  selectedDate.setHours(0, 0, 0, 0);
  
  if (selectedDate < today) {
    dueDateInput.classList.add('is-invalid');
    if (errorDiv) {
      errorDiv.style.display = 'block';
    }
    alert('Date tidak boleh tanggal yang sudah lewat.');
    return false;
  } else {
    dueDateInput.classList.remove('is-invalid');
    if (errorDiv) {
      errorDiv.style.display = 'none';
    }
    return true;
  }
}

function generatePONumber() {
  // Generate PO number based on current date and sequence
  const today = new Date();
  const year = today.getFullYear();
  const month = String(today.getMonth() + 1).padStart(2, '0');
  const day = String(today.getDate()).padStart(2, '0');
  
  // Get sequence from localStorage or start from 1
  let sequence = parseInt(localStorage.getItem('poSequence')) || 1;
  const poNumber = `PO-${year}${month}${day}${String(sequence).padStart(3, '0')}`;
  
  document.getElementById('poNumber').value = poNumber;
  
  // Increment sequence for next time
  localStorage.setItem('poSequence', sequence + 1);
}

function updateItemPrice(stockCode, newPrice) {
  // Find and update the item price in the current PR data
  const pr = prListData.find(p => p.items.some(item => item.stockCode === stockCode));
  if (pr) {
    const item = pr.items.find(item => item.stockCode === stockCode);
    if (item) {
      item.price = parseFloat(newPrice) || 0;
      item.total = item.quantity * item.price;
      
      // Update the total display
      const row = event.target.closest('tr');
      const totalCell = row.querySelector('td:last-child');
      totalCell.innerHTML = `<strong>Rp ${formatCurrency(item.total)}</strong>`;
      
      // Update grand total
      const grandTotalRow = row.parentElement.querySelector('tr:last-child');
      const grandTotalCell = grandTotalRow.querySelector('td:last-child');
      grandTotalCell.innerHTML = `Rp ${formatCurrency(calculateGrandTotal(pr))}`;
    }
  }
}

async function savePO(prNo) {
  // Validate required fields
  const supplier = document.getElementById('supplier').value.trim();
  const dueDateInput = document.getElementById('dueDate');
  const dueDate = dueDateInput.value;
  
  if (!supplier || !dueDate) {
    alert('Please fill in all required fields (Supplier, Due Date).');
    return;
  }
  
  // Validate due date is not in the past
  if (!validateDueDate()) {
    return;
  }
  
  // Find PR data
  const pr = prListData.find(p => p.prNo === prNo);
  if (!pr) {
    alert('Purchase Request not found');
    return;
  }
  
  // Parse dates properly
  let orderDateValue = pr.dateRaw || pr.date || '';
  let deliveryDateValue = pr.deliveryDateRaw || pr.deliveryDate || '';
  
  // Convert formatted dates back to YYYY-MM-DD if needed
  if (orderDateValue && !/^\d{4}-\d{2}-\d{2}$/.test(orderDateValue)) {
    // Try to parse formatted date like "4 July 2025"
    const dateParts = orderDateValue.match(/(\d+)\s+(\w+)\s+(\d+)/);
    if (dateParts) {
      const months = { 'january': '01', 'february': '02', 'march': '03', 'april': '04', 'may': '05', 'june': '06',
                       'july': '07', 'august': '08', 'september': '09', 'october': '10', 'november': '11', 'december': '12' };
      const monthName = dateParts[2].toLowerCase();
      const month = months[monthName] || '01';
      const day = dateParts[1].padStart(2, '0');
      const year = dateParts[3];
      orderDateValue = `${year}-${month}-${day}`;
    }
  }
  
  if (deliveryDateValue && !/^\d{4}-\d{2}-\d{2}$/.test(deliveryDateValue)) {
    const dateParts = deliveryDateValue.match(/(\d+)\s+(\w+)\s+(\d+)/);
    if (dateParts) {
      const months = { 'january': '01', 'february': '02', 'march': '03', 'april': '04', 'may': '05', 'june': '06',
                       'july': '07', 'august': '08', 'september': '09', 'october': '10', 'november': '11', 'december': '12' };
      const monthName = dateParts[2].toLowerCase();
      const month = months[monthName] || '01';
      const day = dateParts[1].padStart(2, '0');
      const year = dateParts[3];
      deliveryDateValue = `${year}-${month}-${day}`;
    }
  }
  
  // Prepare PO data
  const poData = {
    poNumber: document.getElementById('poNumber').value,
    prNumber: prNo,
    supplier: supplier,
    location: pr.location,
    orderDate: orderDateValue || new Date().toISOString().split('T')[0],
    deliveryDate: deliveryDateValue || null,
    dueDate: dueDate,
    items: pr.items,
    grandTotal: calculateGrandTotal(pr)
  };
  
  try {
    // Save to database via AJAX
    const response = await fetch('purchase_order.php?ajax=save_po', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({ data: poData })
    });
    
    const result = await response.json();
    
    if (result.ok) {
      alert('Purchase Order created successfully!');
      
      // Close modal
      const modal = bootstrap.Modal.getInstance(document.getElementById('createPOModal'));
      if (modal) {
        modal.hide();
      }
      
      // Remove modal from DOM
      const modalElement = document.getElementById('createPOModal');
      if (modalElement) {
        modalElement.remove();
      }
      
      // Remove the PR from list immediately (without reload)
      prListData = prListData.filter(p => p.prNo !== prNo);
      renderPRList();
      
      // Optionally reload PR list from database to ensure consistency
      await loadPRListFromDatabase();
      
      // Redirect to Purchase Order Records page to see the newly created PO
      window.location.href = 'purchaseorder_records.php';
    } else {
      alert('Error creating Purchase Order: ' + (result.message || 'Unknown error'));
    }
  } catch (error) {
    console.error('Error saving PO:', error);
    alert('Network error: ' + error.message);
  }
}

// Load PR data from database
async function loadPRListFromDatabase() {
  try {
    const response = await fetch('purchase_order.php?ajax=1');
    const data = await response.json();
    
    if (data.ok && data.prList) {
      prListData = data.prList;
      renderPRList();
    } else {
      console.error('Error loading PR data:', data.message || 'Unknown error');
      document.getElementById('prList').innerHTML = `
        <div class="text-center py-5">
          <i class="bi bi-exclamation-triangle display-1 text-warning"></i>
          <h5 class="text-muted mt-3">Error Loading Purchase Requests</h5>
          <p class="text-muted">${data.message || 'Failed to load data from database'}</p>
        </div>
      `;
    }
  } catch (error) {
    console.error('Error fetching PR data:', error);
    document.getElementById('prList').innerHTML = `
      <div class="text-center py-5">
        <i class="bi bi-exclamation-triangle display-1 text-danger"></i>
        <h5 class="text-muted mt-3">Error Loading Purchase Requests</h5>
        <p class="text-muted">Network error: ${error.message}</p>
      </div>
    `;
  }
}

// Initialize the page
document.addEventListener('DOMContentLoaded', function() {
  loadPRListFromDatabase();
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../layout.php';
?>

