<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Finance']);
require_once __DIR__ . '/../lib/pagination.php';

$user = current_user();

// AJAX endpoint to get Purchase Orders from database
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');
    try {
        // Get pagination parameters
        $paginationParams = get_pagination_params();
        $page = $paginationParams['page'];
        $perPage = $paginationParams['per_page'];
        
        // Get search parameter
        $search = $_GET['search'] ?? '';
        
        // Build WHERE clause for search
        $whereClause = '';
        $params = [];
        
        if ($search) {
            $whereClause = 'WHERE (po.po_no LIKE ? OR po.pr_no LIKE ? OR po.supplier LIKE ?)';
            $searchTerm = '%' . $search . '%';
            $params = [$searchTerm, $searchTerm, $searchTerm];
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
                    po.status, po.grand_total, po.created_at, po.cancellation_reason,
                    (SELECT u.full_name FROM activity_logs al 
                     JOIN users u ON u.id = al.user_id 
                     WHERE al.action = "po_approval" 
                     AND al.details LIKE CONCAT("%Approved PO: ", po.po_no, "%")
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

ob_start();
?>

<style>
  .po-record-card {
    border: 1px solid #dee2e6;
    border-radius: 8px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
  }
  
  .po-record-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    border-color: #0d6efd;
  }
  
  .po-header {
    padding: 15px;
    background-color: #f8f9fa;
    border-bottom: 1px solid #dee2e6;
  }
  
  .po-status {
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 600;
  }
  
  .status-pending {
    background-color: #fff3cd;
    color: #856404;
  }
  
  .status-approved {
    background-color: #d1edff;
    color: #0c5460;
  }
  
  .status-completed {
    background-color: #d4edda;
    color: #155724;
  }
</style>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h3 class="text-dark fw-bold mb-1">Purchase Order Records</h3>
    <p class="text-muted mb-0">View all created purchase orders</p>
  </div>
  <div class="d-flex gap-2">
    <div class="input-group" style="width: 300px;">
      <span class="input-group-text"><i class="bi bi-search"></i></span>
      <input type="text" class="form-control" id="searchInput" placeholder="Search PO records...">
    </div>
  </div>
</div>

<!-- Purchase Order Records List -->
<div class="container-fluid px-0">
  <div id="poRecordsList"></div>
  <div id="poPagination"></div>
</div>

<script>
// PO Records data loaded from database
let poRecordsData = [];
let currentPage = 1;
let totalPages = 1;
let currentSearch = '';

function formatCurrency(amount) {
  return new Intl.NumberFormat('id-ID').format(Number(amount) || 0);
}

function getStatusClass(status) {
  const statusLower = (status || '').toLowerCase();
  switch(statusLower) {
    case 'pending': return 'status-pending';
    case 'approved': return 'status-approved';
    case 'completed': return 'status-completed';
    case 'cancelled': return 'status-pending';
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
        <p class="text-muted">Purchase orders will appear here once created</p>
      </div>
    `;
    return;
  }
  
  poRecordsData.forEach(po => {
    const cardHTML = `
      <div class="po-record-card" onclick="viewPODetails('${po.poNumber}')" style="cursor: pointer;">
        <div class="po-header">
          <div class="row align-items-center">
            <div class="col-md-8">
              <div class="d-flex align-items-center gap-3">
                <div>
                  <h6 class="mb-1 fw-bold text-dark">${po.poNumber}</h6>
                  <small class="text-muted">PR: ${po.prNumber} | Supplier: ${po.supplier}</small>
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
        <div class="card-body">
          <div class="d-flex justify-content-end">
            <button class="btn btn-sm btn-outline-success" onclick="event.stopPropagation(); printPO('${po.poNumber}')">
              <i class="bi bi-printer me-1"></i>Print
            </button>
          </div>
        </div>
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
  
  // Calculate grand total
  const grandTotal = po.items.reduce((sum, item) => sum + (Number(item.total) || 0), 0);
  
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
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            <button type="button" class="btn btn-success" onclick="event.stopPropagation(); printPO('${po.poNumber}')">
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
  
  // Clean up modal when hidden
  const modalElement = document.getElementById('poDetailModal');
  modalElement.addEventListener('hidden.bs.modal', function() {
    modalElement.remove();
  });
}

function printPO(poNumber) {
  const po = poRecordsData.find(p => p.poNumber === poNumber);
  if (!po) {
    alert('Purchase Order not found');
    return;
  }
  
  // Calculate grand total
  const grandTotal = po.items.reduce((sum, item) => sum + (Number(item.total) || 0), 0);
  
  // Create print window
  const printWindow = window.open('', '_blank');
  
  // Build HTML content for PDF
  const content = `
    <!DOCTYPE html>
    <html lang="id">
    <head>
      <meta charset="utf-8">
      <title>Purchase Order - ${po.poNumber}</title>
      <style>
        * {
          margin: 0;
          padding: 0;
          box-sizing: border-box;
        }
        body {
          font-family: Arial, sans-serif;
          padding: 20px;
          color: #333;
        }
        .company-header {
          padding-bottom: 5px;
          margin-bottom: 8px;
          border-bottom: 2px solid #dee2e6;
        }
        .company-header .row {
          display: flex;
          align-items: center;
        }
        .logo-container {
          width: 75px;
          height: 75px;
          margin-right: 15px;
        }
        .logo-container img {
          width: 100%;
          height: 100%;
          object-fit: contain;
        }
        .company-name {
          font-size: 20px;
          font-weight: bold;
          color: #000;
          margin-bottom: 5px;
        }
        .company-address {
          font-size: 16px;
          color: #6c757d;
        }
        .po-number-header {
          text-align: right;
          font-size: 14px;
          font-weight: bold;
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
        .request-details-box div {
          font-size: 16px;
          margin-bottom: 8px;
        }
        .request-details-box div:last-child {
          margin-bottom: 0;
        }
        .request-details-box strong {
          font-size: 16px;
        }
        table {
          width: 100%;
          border-collapse: collapse;
          margin-top: 20px;
        }
        th {
          background-color: #f8f9fa;
          border: 1px solid #dee2e6;
          padding: 10px;
          text-align: left;
          font-weight: bold;
        }
        td {
          border: 1px solid #dee2e6;
          padding: 10px;
        }
        th.text-center, td.text-center {
          text-align: center;
        }
        th.text-end, td.text-end {
          text-align: right;
        }
        td.text-end {
          white-space: nowrap;
          vertical-align: middle;
        }
        .currency {
          display: inline-block;
          vertical-align: baseline;
        }
        tbody tr.table-light {
          background-color: #f8f9fa;
          font-weight: bold;
        }
        .row {
          display: flex;
          flex-wrap: wrap;
          margin: 0 -15px;
        }
        .col-md-7, .col-md-5 {
          padding: 0 15px;
        }
        .col-md-7 {
          width: 58.333333%;
        }
        .col-md-5 {
          width: 41.666667%;
        }
        @media print {
          body {
            padding: 10px;
          }
          .no-print {
            display: none;
          }
        }
      </style>
    </head>
    <body>
      <!-- Company Header -->
      <div class="company-header">
        <div class="row">
          <div style="flex: 0 0 66.666667%; max-width: 66.666667%; padding: 0 15px;">
            <div style="display: flex; align-items: center;">
              <div class="logo-container">
                <img src="${window.location.origin}${window.location.pathname.replace('finance/purchaseorder_records.php', '')}assets/img/PJP logo.png" alt="PJP Logo">
              </div>
              <div>
                <div class="company-name">PT Pengembangan Jaya Papua</div>
                <div class="company-address">JI Cendrawasih SP 3 Timika - Papua</div>
              </div>
            </div>
          </div>
          <div style="flex: 0 0 33.333333%; max-width: 33.333333%; padding: 0 15px; text-align: right;">
            <div class="po-number-header">PO No: ${po.poNumber}</div>
          </div>
        </div>
      </div>
      
      <!-- Document Title -->
      <div class="document-title">PURCHASE ORDER</div>
      
      <!-- PO Details Boxes -->
      <div class="row">
        <!-- Left Box -->
        <div class="col-md-7">
          <div class="request-details-box">
            <div>
              Supplier: <strong>${po.supplier}</strong>
            </div>
            <div>
              PR No: <strong>${po.prNumber}</strong>
            </div>
            <div>
              Location: <strong>${po.location || '-'}</strong>
            </div>
          </div>
        </div>
        
        <!-- Right Box -->
        <div class="col-md-5">
          <div class="request-details-box">
            <div>
              Date: <strong>${po.orderDateFormatted || po.orderDate || '-'}</strong>
            </div>
            <div>
              Delivery Date: <strong>${po.deliveryDateFormatted || po.deliveryDate || '-'}</strong>
            </div>
            <div>
              Due Date: <strong>${po.dueDateFormatted || po.dueDate || '-'}</strong>
            </div>
          </div>
        </div>
      </div>
      
      <!-- Items Table -->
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
              <td>${item.stockCode}</td>
              <td>${item.stockName}</td>
              <td>${item.category}</td>
              <td class="text-center">${item.unit}</td>
              <td class="text-end">${formatCurrency(item.quantity)}</td>
              <td class="text-end"><span class="currency">Rp</span> ${formatCurrency(item.price)}</td>
              <td class="text-end"><strong><span class="currency">Rp</span> ${formatCurrency(item.total)}</strong></td>
            </tr>
          `).join('')}
          <tr class="table-light">
            <td colspan="6" class="text-end" style="font-weight: bold;">Grand Total:</td>
            <td class="text-end" style="font-weight: bold; color: #0d6efd; white-space: nowrap;"><span class="currency">Rp</span> ${formatCurrency(grandTotal)}</td>
          </tr>
        </tbody>
      </table>
      
      ${po.status === 'approved' && po.approvedByName ? `
      <!-- Approval Section -->
      <div style="margin-top: 40px; padding-top: 20px; border-top: 2px solid #dee2e6;">
        <div style="text-align: right; margin-top: 30px;">
          <div style="margin-bottom: 60px;">
            <div style="font-size: 16px; margin-bottom: 5px;">Approved by Manager,</div>
            <div style="font-size: 16px; font-weight: bold; margin-top: 60px;">${po.approvedByName}</div>
          </div>
        </div>
      </div>
      ` : ''}
      
      ${po.status === 'cancelled' && po.cancellationReason ? `
      <!-- Cancellation Section -->
      <div style="margin-top: 40px; padding-top: 20px; border-top: 2px solid #dc3545;">
        <div style="background-color: #f8d7da; border: 1px solid #f5c6cb; border-radius: 6px; padding: 15px; margin-top: 20px;">
          <h6 style="color: #721c24; font-weight: bold; margin-bottom: 10px;">
            <i class="bi bi-x-circle" style="margin-right: 5px;"></i>Purchase Order Ditolak
          </h6>
          <p style="color: #721c24; margin-bottom: 5px;"><strong>Alasan Penolakan:</strong></p>
          <p style="color: #721c24; margin-bottom: 0; white-space: pre-wrap;">${po.cancellationReason}</p>
        </div>
      </div>
      ` : ''}
    </body>
    </html>
  `;
  
  // Write content and trigger print
  printWindow.document.write(content);
  printWindow.document.close();
  printWindow.focus();
  
  // Wait for content to load, then trigger print
  printWindow.onload = function() {
    setTimeout(function() {
      printWindow.print();
      printWindow.close();
    }, 250);
  };
}

// Load PO Records from database
async function loadPORecordsFromDatabase(page = 1, search = '') {
  try {
    const url = new URL('purchaseorder_records.php', window.location.href);
    url.searchParams.set('ajax', '1');
    url.searchParams.set('page', page);
    if (search) {
      url.searchParams.set('search', search);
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
  
  let paginationHTML = '<nav aria-label="Page navigation"><ul class="pagination justify-content-center mb-0">';
  
  // First page
  if (currentPage > 1) {
    paginationHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadPORecordsFromDatabase(1, currentSearch); return false;" aria-label="First"><span aria-hidden="true">&laquo;&laquo;</span></a></li>`;
  } else {
    paginationHTML += '<li class="page-item disabled"><span class="page-link"><span aria-hidden="true">&laquo;&laquo;</span></span></li>';
  }
  
  // Previous
  if (currentPage > 1) {
    paginationHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadPORecordsFromDatabase(${currentPage - 1}, currentSearch); return false;" aria-label="Previous"><span aria-hidden="true">&laquo;</span></a></li>`;
  } else {
    paginationHTML += '<li class="page-item disabled"><span class="page-link"><span aria-hidden="true">&laquo;</span></span></li>';
  }
  
  // Page numbers
  const maxPagesToShow = 7;
  let startPage = Math.max(1, currentPage - Math.floor(maxPagesToShow / 2));
  let endPage = Math.min(totalPages, startPage + maxPagesToShow - 1);
  
  if (endPage - startPage < maxPagesToShow - 1) {
    startPage = Math.max(1, endPage - maxPagesToShow + 1);
  }
  
  for (let i = startPage; i <= endPage; i++) {
    if (i === currentPage) {
      paginationHTML += `<li class="page-item active"><span class="page-link">${i}</span></li>`;
    } else {
      paginationHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadPORecordsFromDatabase(${i}, currentSearch); return false;">${i}</a></li>`;
    }
  }
  
  // Next
  if (currentPage < totalPages) {
    paginationHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadPORecordsFromDatabase(${currentPage + 1}, currentSearch); return false;" aria-label="Next"><span aria-hidden="true">&raquo;</span></a></li>`;
  } else {
    paginationHTML += '<li class="page-item disabled"><span class="page-link"><span aria-hidden="true">&raquo;</span></span></li>';
  }
  
  // Last page
  if (currentPage < totalPages) {
    paginationHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadPORecordsFromDatabase(${totalPages}, currentSearch); return false;" aria-label="Last"><span aria-hidden="true">&raquo;&raquo;</span></a></li>`;
  } else {
    paginationHTML += '<li class="page-item disabled"><span class="page-link"><span aria-hidden="true">&raquo;&raquo;</span></span></li>';
  }
  
  paginationHTML += '</ul></nav>';
  container.innerHTML = paginationHTML;
}

// Initialize the page
document.addEventListener('DOMContentLoaded', function() {
  loadPORecordsFromDatabase();
  
  // Search functionality
  const searchInput = document.getElementById('searchInput');
  let searchTimeout;
  searchInput.addEventListener('input', function() {
    clearTimeout(searchTimeout);
    const searchTerm = this.value.trim();
    currentSearch = searchTerm;
    searchTimeout = setTimeout(() => {
      loadPORecordsFromDatabase(1, searchTerm);
    }, 500);
  });
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../layout.php';
?>
