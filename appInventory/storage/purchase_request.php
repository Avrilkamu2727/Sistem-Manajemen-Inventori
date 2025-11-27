<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Storage']);
require_once __DIR__ . '/../lib/item_code_helper.php';

// Lightweight AJAX search for products by code or name
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'search_items') {
    header('Content-Type: application/json');
    $q = trim($_GET['q'] ?? '');
    $results = [];
    if ($q !== '') {
        try {
            // Prioritize exact match for code
            $exactCode = query('SELECT i.sku, i.name, COALESCE(c.name, "-") AS category, i.unit FROM items i LEFT JOIN categories c ON c.id = i.category_id WHERE i.sku = ? LIMIT 1', [$q])->fetch();
            if ($exactCode) {
                $results[] = [
                    'sku' => $exactCode['sku'], 
                    'name' => $exactCode['name'],
                    'category' => $exactCode['category'],
                    'unit' => $exactCode['unit'],
                    'exact' => true
                ];
            }
            
            // Then search by code or name (exclude exact match if already found)
            $like = '%' . $q . '%';
            $excludeSku = $exactCode ? $exactCode['sku'] : null;
            if ($excludeSku) {
                $rows = query('SELECT i.sku, i.name, COALESCE(c.name, "-") AS category, i.unit FROM items i LEFT JOIN categories c ON c.id = i.category_id WHERE (i.sku LIKE ? OR i.name LIKE ?) AND i.sku != ? ORDER BY 
                    CASE WHEN i.sku LIKE ? THEN 1 ELSE 2 END, i.name LIMIT 11', 
                    [$like, $like, $excludeSku, $q . '%'])->fetchAll();
            } else {
                $rows = query('SELECT i.sku, i.name, COALESCE(c.name, "-") AS category, i.unit FROM items i LEFT JOIN categories c ON c.id = i.category_id WHERE i.sku LIKE ? OR i.name LIKE ? ORDER BY 
                    CASE WHEN i.sku LIKE ? THEN 1 ELSE 2 END, i.name LIMIT 12', 
                    [$like, $like, $q . '%'])->fetchAll();
            }
            
            foreach ($rows as $r) {
                if (!isset($r['exact'])) {
                    $results[] = [
                        'sku' => $r['sku'], 
                        'name' => $r['name'],
                        'category' => $r['category'],
                        'unit' => $r['unit']
                    ];
                }
            }
        } catch (Throwable $e) {}
    }
    echo json_encode(['items' => $results]);
    exit;
}

// Sample data for demonstration
$samplePurchaseRequests = [
    [
        'date' => '4 July 2025',
        'po' => '1',
        'pr_no' => 'PR250401',
        'title_note' => 'ASAP',
        'issued_for' => 'ALL',
        'delivery_date' => '12 July 2025',
        'stock_code' => 'FA0015',
        'stock_name' => 'BEEF KNUCKLE',
        'category' => 'Frozen Meats',
        'unit' => 'KG',
        'quantity' => 30000,
        'price' => 37000000,
        'total' => 1110000000
    ],
    [
        'date' => '4 July 2025',
        'po' => '2',
        'pr_no' => 'PR250402',
        'title_note' => 'ASAP',
        'issued_for' => 'ALL',
        'delivery_date' => '12 July 2025',
        'stock_code' => 'FA0016',
        'stock_name' => 'AYAM UTUH',
        'category' => 'Frozen Meats',
        'unit' => 'KG',
        'quantity' => 25000,
        'price' => 25000000,
        'total' => 625000000
    ],
    [
        'date' => '4 July 2025',
        'po' => '3',
        'pr_no' => 'PR250403',
        'title_note' => 'ASAP',
        'issued_for' => 'ALL',
        'delivery_date' => '12 July 2025',
        'stock_code' => 'FA0017',
        'stock_name' => 'IKAN FILET',
        'category' => 'Frozen Meats',
        'unit' => 'KG',
        'quantity' => 20000,
        'price' => 45000000,
        'total' => 900000000
    ],
    [
        'date' => '4 July 2025',
        'po' => '4',
        'pr_no' => 'PR250404',
        'title_note' => 'ASAP',
        'issued_for' => 'ALL',
        'delivery_date' => '12 July 2025',
        'stock_code' => 'FA0018',
        'stock_name' => 'KAKAP STEAK',
        'category' => 'Frozen Meats',
        'unit' => 'KG',
        'quantity' => 15000,
        'price' => 55000000,
        'total' => 825000000
    ],
    [
        'date' => '4 July 2025',
        'po' => '5',
        'pr_no' => 'PR250405',
        'title_note' => 'ASAP',
        'issued_for' => 'ALL',
        'delivery_date' => '12 July 2025',
        'stock_code' => 'FA0019',
        'stock_name' => 'BANDENG LAUT',
        'category' => 'Frozen Meats',
        'unit' => 'KG',
        'quantity' => 18000,
        'price' => 30000000,
        'total' => 540000000
    ],
    [
        'date' => '4 July 2025',
        'po' => '6',
        'pr_no' => 'PR250406',
        'title_note' => 'ASAP',
        'issued_for' => 'ALL',
        'delivery_date' => '12 July 2025',
        'stock_code' => 'FA0020',
        'stock_name' => 'IKAN NILA',
        'category' => 'Frozen Meats',
        'unit' => 'KG',
        'quantity' => 22000,
        'price' => 28000000,
        'total' => 616000000
    ],
    [
        'date' => '4 July 2025',
        'po' => '7',
        'pr_no' => 'PR250407',
        'title_note' => 'ASAP',
        'issued_for' => 'ALL',
        'delivery_date' => '12 July 2025',
        'stock_code' => 'FA0021',
        'stock_name' => 'BAWAL HITAM',
        'category' => 'Frozen Meats',
        'unit' => 'KG',
        'quantity' => 12000,
        'price' => 40000000,
        'total' => 480000000
    ],
    [
        'date' => '4 July 2025',
        'po' => '8',
        'pr_no' => 'PR250408',
        'title_note' => 'ASAP',
        'issued_for' => 'ALL',
        'delivery_date' => '12 July 2025',
        'stock_code' => 'FA0022',
        'stock_name' => 'CHIKEN BEAST',
        'category' => 'Frozen Meats',
        'unit' => 'KG',
        'quantity' => 25000,
        'price' => 32000000,
        'total' => 800000000
    ],
    [
        'date' => '4 July 2025',
        'po' => '9',
        'pr_no' => 'PR250409',
        'title_note' => 'ASAP',
        'issued_for' => 'ALL',
        'delivery_date' => '12 July 2025',
        'stock_code' => 'FA0023',
        'stock_name' => 'IKAN TUNA UTUH',
        'category' => 'Frozen Meats',
        'unit' => 'KG',
        'quantity' => 10000,
        'price' => 65000000,
        'total' => 650000000
    ],
    [
        'date' => '4 July 2025',
        'po' => '10',
        'pr_no' => 'PR250410',
        'title_note' => 'ASAP',
        'issued_for' => 'ALL',
        'delivery_date' => '12 July 2025',
        'stock_code' => 'FA0024',
        'stock_name' => 'MUMARA STEAK',
        'category' => 'Frozen Meats',
        'unit' => 'KG',
        'quantity' => 8000,
        'price' => 75000000,
        'total' => 600000000
    ],
    [
        'date' => '4 July 2025',
        'po' => '11',
        'pr_no' => 'PR250411',
        'title_note' => 'ASAP',
        'issued_for' => 'ALL',
        'delivery_date' => '12 July 2025',
        'stock_code' => 'FA0025',
        'stock_name' => 'BEEF LIFER',
        'category' => 'Frozen Meats',
        'unit' => 'KG',
        'quantity' => 5000,
        'price' => 45000000,
        'total' => 225000000
    ]
];

// AJAX endpoints
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');
    try {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $action = $_GET['action'] ?? '';
            if ($action === 'get_pr') {
                $prNo = trim($_GET['pr_no'] ?? '');
                if ($prNo === '') { echo json_encode(['ok'=>false,'message'=>'Missing pr_no']); exit; }
                $pr = query('SELECT id, pr_no, pr_date, title_note, issued_for, delivery_date, location, status FROM purchase_requests WHERE pr_no = ? LIMIT 1', [$prNo])->fetch();
                if (!$pr) { echo json_encode(['ok'=>false,'message'=>'PR not found']); exit; }
                $items = query('SELECT stock_code, stock_name, category, unit, quantity, price, total FROM purchase_request_items WHERE pr_id = ? ORDER BY id', [(int)$pr['id']])->fetchAll();
                echo json_encode(['ok'=>true,'pr'=>$pr,'items'=>$items]);
                exit;
            }
            echo json_encode(['ok'=>false,'message'=>'Unknown action']); exit;
        }

        $raw = file_get_contents('php://input');
        $payload = json_decode($raw, true);
        if (!$payload) { echo json_encode(['ok'=>false,'message'=>'Invalid payload']); exit; }
        $pAction = $payload['action'] ?? '';
        if ($pAction === 'delete_pr') {
            $prNo = trim($payload['pr_no'] ?? '');
            if ($prNo === '') { echo json_encode(['ok'=>false,'message'=>'Missing pr_no']); exit; }
            $pr = query('SELECT id FROM purchase_requests WHERE pr_no = ? LIMIT 1', [$prNo])->fetch();
            if ($pr) {
                $id = (int)$pr['id'];
                query('DELETE FROM purchase_request_items WHERE pr_id = ?', [$id]);
                query('DELETE FROM purchase_requests WHERE id = ?', [$id]);
            }
            echo json_encode(['ok'=>true]);
            exit;
        }
        if ($pAction !== 'save_pr') { echo json_encode(['ok'=>false,'message'=>'Unknown action']); exit; }
        $data = $payload['data'] ?? [];

        $prNo = trim($data['prNo'] ?? '');
        // Date must be today only (not past, not future)
        $today = date('Y-m-d');
        
        $titleNote = trim($data['note'] ?? '');
        $issuedFor = trim($data['issuedFor'] ?? '');
        $deliveryDate = trim($data['deliveryDate'] ?? null);
        $location = trim($data['location'] ?? null);
        $items = $data['items'] ?? [];

        if ($prNo === '') {
            $prefix = 'PR' . date('Ymd');
            $seq = (int)(query('SELECT COALESCE(MAX(CAST(SUBSTRING(pr_no, 11) AS UNSIGNED)),0) m FROM purchase_requests WHERE pr_no LIKE ?', [$prefix.'-%'])->fetch()['m'] ?? 0) + 1;
            $prNo = $prefix . '-' . str_pad((string)$seq, 3, '0', STR_PAD_LEFT);
        }
        
        // Validate that date sent from client is today only (security check)
        $clientDate = trim($data['date'] ?? '');
        if ($clientDate) {
            if (strpos($clientDate, '/') !== false) { 
                $p = explode('/', $clientDate); 
                $clientDate = sprintf('%04d-%02d-%02d', (int)$p[2], (int)$p[1], (int)$p[0]); 
            }
            if ($clientDate !== $today) {
                echo json_encode(['ok' => false, 'message' => 'Date pada Purchase Request hanya boleh sesuai dengan tanggal hari ini.']);
                exit;
            }
        }
        
        // Force date to today
        $prDate = $today;
        
        if ($deliveryDate && strpos($deliveryDate, '/') !== false) { 
            $p = explode('/', $deliveryDate); 
            $deliveryDate = sprintf('%04d-%02d-%02d', (int)$p[2], (int)$p[1], (int)$p[0]); 
        }

        // Validate delivery date is not in the past
        if ($deliveryDate) {
            $today = date('Y-m-d');
            if ($deliveryDate < $today) {
                echo json_encode(['ok' => false, 'message' => 'Delivery Date tidak boleh tanggal yang sudah lewat.']);
                exit;
            }
        }

        $exists = query('SELECT id FROM purchase_requests WHERE pr_no = ? LIMIT 1', [$prNo])->fetch();
        if ($exists) {
            $prId = (int)$exists['id'];
            query('UPDATE purchase_requests SET pr_date=?, title_note=?, issued_for=?, delivery_date=?, location=? WHERE id=?', [
                $today, $titleNote, $issuedFor, $deliveryDate, $location, $prId
            ]);
            query('DELETE FROM purchase_request_items WHERE pr_id=?', [$prId]);
        } else {
            query('INSERT INTO purchase_requests(pr_no, pr_date, title_note, issued_for, delivery_date, location, status, created_by, created_at) VALUES(?,?,?,?,?,?,"draft",?,?)', [
                $prNo, $today, $titleNote, $issuedFor, $deliveryDate, $location, ($user['id'] ?? null), now()
            ]);
            $prId = (int)db()->lastInsertId();
        }

        foreach ($items as $it) {
            $stockCode = trim($it['stockCode'] ?? '');
            $stockName = trim($it['stockName'] ?? '');
            
            // Validate that stock code exists in Product Data
            if ($stockCode) {
                $itemCheck = query('SELECT id, sku, name, COALESCE(c.name, "-") AS category, unit FROM items i LEFT JOIN categories c ON c.id = i.category_id WHERE i.sku = ? LIMIT 1', [$stockCode])->fetch();
                if (!$itemCheck) {
                    echo json_encode(['ok'=>false,'message'=>'Stock Code "' . htmlspecialchars($stockCode) . '" tidak terdaftar di Product Data.']);
                    exit;
                }
                // Use data from Product Data
                $stockCode = $itemCheck['sku'];
                $stockName = $itemCheck['name'];
                $category = $itemCheck['category'];
                $unit = $itemCheck['unit'];
            } elseif ($stockName) {
                // If only stock name provided, try to find by name
                $itemCheck = query('SELECT id, sku, name, COALESCE(c.name, "-") AS category, unit FROM items i LEFT JOIN categories c ON c.id = i.category_id WHERE i.name = ? LIMIT 1', [$stockName])->fetch();
                if (!$itemCheck) {
                    echo json_encode(['ok'=>false,'message'=>'Stock Name "' . htmlspecialchars($stockName) . '" tidak terdaftar di Product Data.']);
                    exit;
                }
                // Use data from Product Data
                $stockCode = $itemCheck['sku'];
                $stockName = $itemCheck['name'];
                $category = $itemCheck['category'];
                $unit = $itemCheck['unit'];
            } else {
                echo json_encode(['ok'=>false,'message'=>'Stock Code atau Stock Name harus diisi.']);
                exit;
            }
            
            query('INSERT INTO purchase_request_items(pr_id, stock_code, stock_name, category, unit, quantity, price, total) VALUES(?,?,?,?,?,?,?,?)', [
                $prId,
                $stockCode,
                $stockName,
                $category,
                $unit,
                (int)($it['quantity'] ?? 0),
                (float)($it['price'] ?? 0),
                (float)($it['total'] ?? 0)
            ]);
        }

        echo json_encode(['ok'=>true,'pr_no'=>$prNo,'id'=>$prId]);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);
        exit;
    }
}

// Persist sample PRs to DB if tables exist and empty, then reload from DB
try {
    // Ensure tables exist by attempting a simple count
    $hasTable = query('SELECT COUNT(*) AS c FROM purchase_requests')->fetch();
    // Seed if empty
    if ((int)$hasTable['c'] === 0) {
        foreach ($samplePurchaseRequests as $row) {
            $prNo = $row['pr_no'];
            $pr = query('SELECT id FROM purchase_requests WHERE pr_no = ? LIMIT 1', [$prNo])->fetch();
            if (!$pr) {
                $prDate = date('Y-m-d', strtotime($row['date']));
                $delivDate = date('Y-m-d', strtotime($row['delivery_date']));
                query('INSERT INTO purchase_requests(pr_no, pr_date, title_note, issued_for, delivery_date, location, status, created_by, created_at) VALUES(?,?,?,?,?,?,"draft",?,?)', [
                    $prNo, $prDate, $row['title_note'], $row['issued_for'], $delivDate, null, (current_user()['id'] ?? null), now()
                ]);
                $prId = (int)db()->lastInsertId();
            } else {
                $prId = (int)$pr['id'];
            }
            // Insert item if not exists for this PR and stock_code
            $existsItem = query('SELECT id FROM purchase_request_items WHERE pr_id = ? AND stock_code = ? LIMIT 1', [$prId, $row['stock_code']])->fetch();
            if (!$existsItem) {
                query('INSERT INTO purchase_request_items(pr_id, stock_code, stock_name, category, unit, quantity, price, total) VALUES(?,?,?,?,?,?,?,?)', [
                    $prId, $row['stock_code'], $row['stock_name'], $row['category'], $row['unit'], (int)$row['quantity'], (float)$row['price'], (float)$row['total']
                ]);
            }
        }
    }

    // Reload from DB into the array structure expected below
    $dbRows = query(
        'SELECT DATE_FORMAT(pr.pr_date, "%e %M %Y") AS date, pr.pr_no, COALESCE(pr.status, "draft") AS status, pr.title_note AS title_note, pr.issued_for, DATE_FORMAT(pr.delivery_date, "%e %M %Y") AS delivery_date,
                pri.stock_code, pri.stock_name, pri.category, pri.unit, pri.quantity, pri.price, pri.total
         FROM purchase_requests pr
         LEFT JOIN purchase_request_items pri ON pri.pr_id = pr.id
         ORDER BY pr.pr_date DESC, pr.id DESC'
    )->fetchAll();
    if ($dbRows) {
        $samplePurchaseRequests = [];
        foreach ($dbRows as $r) {
            $status = trim(strtolower($r['status'] ?? 'draft'));
            $samplePurchaseRequests[] = [
                'date' => $r['date'],
                'po' => '-',
                'pr_no' => $r['pr_no'],
                'status' => $status,
                'title_note' => $r['title_note'] ?? '',
                'issued_for' => $r['issued_for'] ?? '',
                'delivery_date' => $r['delivery_date'],
                'stock_code' => $r['stock_code'],
                'stock_name' => $r['stock_name'],
                'category' => $r['category'] ?? '-',
                'unit' => $r['unit'],
                'quantity' => (int)$r['quantity'],
                'price' => (float)$r['price'],
                'total' => (float)$r['total'],
            ];
        }
    }
} catch (Throwable $e) {
    // If tables don't exist yet, keep using sample data without failing the page
}

ob_start();
?>

<!-- Purchase Request Card -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold">Purchase Request</h5>
            <div class="d-flex gap-2">
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createRequestModal">
                    <i class="bi bi-plus-circle me-2"></i>Create Request
                </button>
                <button class="btn btn-success" id="printGoodBtn" onclick="togglePrintMode()">
                    <i class="bi bi-printer me-2"></i>Print good
                </button>
    </div>
  </div>
</div>

<script>
// Save PR via AJAX (call with your requestData object)
window.savePurchaseRequest = async function(requestData) {
  try {
    const res = await fetch('purchase_request.php?ajax=1', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'save_pr', data: requestData })
    });
    const json = await res.json();
    if (!json.ok) { alert('Failed to save: ' + (json.message || 'Unknown error')); return false; }
    location.reload();
    return true;
  } catch (e) {
    alert('Error: ' + e.message);
    return false;
  }
}
</script>
</div>

<!-- Purchase Request List Table -->
<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="d-flex justify-content-between align-items-center p-3 border-bottom">
            <h5 class="card-title fw-bold mb-0">Purchase Request List</h5>
            <div class="d-flex gap-2">
                <div class="input-group" style="width: 250px;">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="searchInput" placeholder="Search...">
                </div>
            </div>
        </div>
        <div class="table-responsive" style="max-height: 500px; overflow-y: auto; overflow-x: auto; width: 100%;">
            <table class="table table-hover mb-0" style="min-width: 1650px; table-layout: fixed; width: 100%;">
                <thead class="table-primary sticky-top">
                    <tr>
                        <th class="text-white fw-bold text-center" style="width: 100px;">Date</th>
                        <th class="text-white fw-bold text-center" style="width: 80px;">Status</th>
                        <th class="text-white fw-bold text-center" style="width: 100px;">PR No</th>
                        <th class="text-white fw-bold text-center" style="width: 80px;">Title Note</th>
                        <th class="text-white fw-bold text-center" style="width: 80px;">Issued For</th>
                        <th class="text-white fw-bold text-center" style="width: 120px;">Delivery Date</th>
                        <th class="text-white fw-bold text-center" style="width: 100px;">Stock Code</th>
                        <th class="text-white fw-bold text-center" style="width: 180px;">Stock Name</th>
                        <th class="text-white fw-bold text-center" style="width: 120px;">Category</th>
                        <th class="text-white fw-bold text-center" style="width: 60px;">Unit</th>
                        <th class="text-white fw-bold text-center" style="width: 100px;">Quantity</th>
                        <th class="text-white fw-bold text-center" style="width: 120px;">Price</th>
                        <th class="text-white fw-bold text-center" style="width: 150px;">Total</th>
                        <th class="text-white fw-bold text-center" style="width: 120px;">Action</th>
                        <th class="text-white fw-bold text-center print-checkbox-column" style="width: 50px; display: none;">
                            <input type="checkbox" id="selectAllCheckbox" onchange="toggleSelectAll()">
                        </th>
                    </tr>
                </thead>
                <tbody id="purchaseRequestTableBody">
                    <?php foreach ($samplePurchaseRequests as $index => $request): ?>
                    <tr class="<?= $index % 2 === 0 ? 'table-light' : '' ?>">
                        <td class="text-center" style="width: 100px;"><?= htmlspecialchars($request['date']) ?></td>
                        <td class="text-center" style="width: 80px;">
                            <?php 
                            $st = strtolower(trim($request['status'] ?? 'draft')); 
                            $badge = 'bg-secondary';
                            $statusText = 'Draft';
                            
                            if ($st === 'approved') {
                                $badge = 'bg-success';
                                $statusText = 'Approved';
                            } elseif ($st === 'converted') {
                                $badge = 'bg-info';
                                $statusText = 'Converted';
                            } elseif ($st === 'cancelled') {
                                $badge = 'bg-danger';
                                $statusText = 'Cancelled';
                            } else {
                                $statusText = ucfirst($st);
                            }
                            ?>
                            <span class="badge <?= $badge ?>"><?= htmlspecialchars($statusText) ?></span>
                        </td>
                        <td class="text-center fw-bold text-primary" style="width: 100px;">&<?= 'nbsp;' ?><?= htmlspecialchars($request['pr_no']) ?></td>
                        <td class="text-center" style="width: 80px;">
                            <span class="badge bg-warning text-dark"><?= htmlspecialchars($request['title_note']) ?></span>
                        </td>
                        <td class="text-center" style="width: 80px;"><?= htmlspecialchars($request['issued_for']) ?></td>
                        <td class="text-center" style="width: 120px;"><?= htmlspecialchars($request['delivery_date']) ?></td>
                        <td class="text-center fw-bold text-info" style="width: 100px;"><?= htmlspecialchars($request['stock_code']) ?></td>
                        <td class="fw-bold text-truncate" style="width: 180px;" title="<?= htmlspecialchars($request['stock_name']) ?>"><?= htmlspecialchars($request['stock_name']) ?></td>
                        <td class="text-center" style="width: 120px;">
                            <span class="badge bg-secondary"><?= htmlspecialchars($request['category']) ?></span>
                        </td>
                        <td class="text-center fw-bold" style="width: 60px;"><?= htmlspecialchars($request['unit']) ?></td>
                        <td class="text-end fw-bold" style="width: 100px;"><?= number_format($request['quantity']) ?></td>
                        <td class="text-end text-nowrap" style="width: 120px; white-space: nowrap;">Rp. <?= number_format($request['price'], 0, ',', '.') ?></td>
                        <td class="text-end fw-bold text-success text-nowrap" style="width: 150px; white-space: nowrap;">Rp. <?= number_format($request['total'], 0, ',', '.') ?></td>
                        <td class="text-center" style="width: 80px;">
                            <div class="btn-group" role="group">
                                <button class="btn btn-primary btn-sm" onclick="viewPurchaseRequest(<?= $index ?>, '<?= htmlspecialchars($request['pr_no']) ?>')" title="Lihat Detail Purchase Request">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <button class="btn btn-danger btn-sm" onclick="deletePurchaseRequest('<?= htmlspecialchars($request['pr_no']) ?>')" title="Hapus Purchase Request">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                        </td>
                        <td class="text-center print-checkbox-column" style="width: 50px; display: none;">
                            <input type="checkbox" class="pr-checkbox" value="<?= htmlspecialchars($request['pr_no']) ?>" data-index="<?= $index ?>">
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="p-3 border-top bg-light">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <small class="text-muted">
                        Showing <strong id="showingCount"><?= count($samplePurchaseRequests) ?></strong> of <strong id="totalCount"><?= count($samplePurchaseRequests) ?></strong> entries
                    </small>
                </div>
                <div class="col-md-6 text-end">
                    <small class="text-muted">
                        Total Value: <strong class="text-success" id="totalValue">Rp. <?= number_format(array_sum(array_column($samplePurchaseRequests, 'total')), 0, ',', '.') ?></strong>
                    </small>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Create Request Modal -->
<div class="modal fade" id="createRequestModal" tabindex="-1" aria-labelledby="createRequestModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="createRequestModalLabel">
                    <i class="bi bi-file-earmark-plus me-2"></i>Create Purchase Request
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
                                <label class="form-label fw-bold">PR No</label>
                                <input type="text" class="form-control" id="prNumber" readonly>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- PR Form Information -->
                <div class="card mb-4">
                    <div class="card-header bg-light">
                        <h6 class="mb-0 fw-bold">Purchase Request Information</h6>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label fw-bold">Note</label>
                                <input type="text" class="form-control" id="prNote" placeholder="Add Note">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold">Issued For</label>
                                <select class="form-select" id="issuedFor">
                                    <option value="ALL">ALL</option>
                                    <option value="ADMIN">ADMIN</option>
                                    <option value="STORAGE">STORAGE</option>
                                    <option value="FINANCE">FINANCE</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold">Location</label>
                                <input type="text" class="form-control" id="location" placeholder="SP-3">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold">Date</label>
                                <input type="date" class="form-control" id="prDate" min="" max="">
                                <div class="invalid-feedback" id="prDateError" style="display: none;">
                                    Date pada Purchase Request hanya boleh sesuai dengan tanggal hari ini.
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Delivery Date</label>
                                <input type="date" class="form-control" id="deliveryDate" min="">
                                <div class="invalid-feedback" id="deliveryDateError" style="display: none;">
                                    Delivery Date tidak boleh tanggal yang sudah lewat.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Items Table -->
                <div class="card mb-4">
                    <div class="card-header bg-light d-flex justify-content-between align-items-center">
                        <h6 class="mb-0 fw-bold">Request Items</h6>
                        <button type="button" class="btn btn-success btn-sm" onclick="addItem()">
                            <i class="bi bi-plus-circle me-1"></i>Add Item
                        </button>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-primary">
                                    <tr>
                                        <th class="text-white fw-bold text-center" style="width: 80px;">NO</th>
                                        <th class="text-white fw-bold text-center" style="width: 100px;">Stock Code</th>
                                        <th class="text-white fw-bold text-center" style="width: 200px;">Stock Name</th>
                                        <th class="text-white fw-bold text-center" style="width: 120px;">Category</th>
                                        <th class="text-white fw-bold text-center" style="width: 80px;">Unit</th>
                                        <th class="text-white fw-bold text-center" style="width: 100px;">Quantity</th>
                                        <th class="text-white fw-bold text-center" style="width: 120px;">Price</th>
                                        <th class="text-white fw-bold text-center" style="width: 150px;">Total</th>
                                        <th class="text-white fw-bold text-center" style="width: 80px;">Action</th>
                                    </tr>
                                </thead>
                                <tbody id="itemsTableBody">
                                    <!-- Items will be added dynamically -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Grand Total -->
                <div class="row">
                    <div class="col-md-8"></div>
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <h5 class="mb-0 fw-bold">Grand Total:</h5>
                                    <h4 class="mb-0 fw-bold text-success" id="grandTotal">Rp. 0</h4>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="resetForm()">
                    <i class="bi bi-arrow-clockwise me-1"></i>Reset
                </button>
                <button type="button" class="btn btn-danger" data-bs-dismiss="modal">
                    <i class="bi bi-x-circle me-1"></i>Cancel
                </button>
                <button type="button" class="btn btn-success" onclick="saveRequest()">
                    <i class="bi bi-check-circle me-1"></i>Save Request
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteConfirmModal" tabindex="-1" aria-labelledby="deleteConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="deleteConfirmModalLabel">
                    <i class="bi bi-exclamation-triangle me-2"></i>Konfirmasi Hapus
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="deleteConfirmMessage">Apakah Anda yakin ingin menghapus Purchase Request <strong id="deletePrNumber"></strong>?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-circle me-1"></i>Tidak
                </button>
                <button type="button" class="btn btn-danger" onclick="confirmDelete()">
                    <i class="bi bi-trash me-1"></i>Ya, Hapus
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Hidden inputs to store delete info -->
<input type="hidden" id="deleteIndex" value="">
<input type="hidden" id="deletePrNo" value="">

<!-- View Purchase Request Modal -->
<div class="modal fade" id="viewRequestModal" tabindex="-1" aria-labelledby="viewRequestModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="viewRequestModalLabel">
                    <i class="bi bi-eye me-2"></i>Detail Purchase Request
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="viewRequestContent">
                <!-- Content will be populated by JavaScript -->
            </div>
            <!-- Modal footer removed -->
        </div>
    </div>
</div>

<style>
/* Ensure only table scrolls horizontally */
.table-responsive {
    border-radius: 0.375rem;
    overflow-x: auto;
    overflow-y: auto;
    max-width: 100%;
}

/* Table styling */
.table {
    margin-bottom: 0;
}

.table th {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    position: sticky;
    top: 0;
    z-index: 10;
}

.table td {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.table td.text-truncate {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.badge {
    font-size: 0.75em;
    padding: 0.25em 0.5em;
}

/* View Modal Header Styling */
#viewRequestModal .modal-body {
    padding: 1.5rem;
}

#viewRequestModal .company-header {
    margin-bottom: 1.5rem;
}

#viewRequestModal .pr-number {
    background-color: #f8f9fa;
    border: 1px solid #dee2e6;
    border-radius: 0.375rem;
    padding: 0.5rem;
    font-size: 1.1rem;
    font-weight: bold;
}

/* Enhanced UI Styling */
#viewRequestModal .card {
    transition: all 0.3s ease;
    border-radius: 0.75rem;
}

/* Removed hover animation for purchase request details cards */

#viewRequestModal .card-header {
    border-radius: 0.75rem 0.75rem 0 0 !important;
    border: none;
}

#viewRequestModal .bg-light {
    background-color: #f8f9fa !important;
    border-radius: 0.375rem;
    transition: all 0.2s ease;
    min-height: 60px;
}

/* Removed hover animation for purchase request details cards */

#viewRequestModal .table-hover tbody tr:hover {
    background-color: rgba(13, 110, 253, 0.05);
    transform: scale(1.01);
    transition: all 0.2s ease;
}

#viewRequestModal .badge {
    font-size: 0.8em;
    padding: 0.4em 0.8em;
    border-radius: 0.5rem;
}

#viewRequestModal .fs-4 {
    font-size: 1.5rem !important;
}

#viewRequestModal .fs-5 {
    font-size: 1.25rem !important;
}

#viewRequestModal .fs-6 {
    font-size: 1rem !important;
}

/* Compact table row height */
#viewRequestModal .table-sm th,
#viewRequestModal .table-sm td {
    padding: 0.2rem 0.5rem;
    line-height: 1.2;
}

#viewRequestModal .table-sm .badge {
    font-size: 0.75em;
    padding: 0.2em 0.4em;
    line-height: 1;
}

/* Unit badge now uses same styling as Category badge */

#viewRequestModal .card-header {
    padding: 0.5rem 1rem;
}

#viewRequestModal .card-body {
    padding: 0.5rem;
}

.table-hover tbody tr:hover {
    background-color: rgba(0, 123, 255, 0.075);
}
</style>

<script>
// Global variables for Create Request
let itemCounter = 0;
let items = [];

document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('searchInput');
    
    // Initialize Create Request form
    initializeCreateRequestForm();
    
    // Reset delete modal state every time it is closed so actions can be clicked repeatedly
    const deleteModalEl = document.getElementById('deleteConfirmModal');
    if (deleteModalEl) {
        deleteModalEl.addEventListener('hidden.bs.modal', function() {
            // Reset all form fields
            const idxEl = document.getElementById('deleteIndex');
            const prEl = document.getElementById('deletePrNo');
            const prNumberEl = document.getElementById('deletePrNumber');
            const messageEl = document.getElementById('deleteConfirmMessage');
            const confirmBtn = deleteModalEl.querySelector('.btn-danger');
            
            if (idxEl) idxEl.value = '';
            if (prEl) prEl.value = '';
            if (prNumberEl) prNumberEl.textContent = '';
            if (messageEl) messageEl.innerHTML = '';
            
            // Reset button state if it was disabled
            if (confirmBtn) {
                confirmBtn.disabled = false;
                confirmBtn.innerHTML = '<i class="bi bi-trash me-1"></i>Ya, Hapus';
            }
            
            // Dispose modal instance to ensure clean state
            const existingModal = bootstrap.Modal.getInstance(deleteModalEl);
            if (existingModal) {
                existingModal.dispose();
            }
        });
        
        // Also reset when modal is shown to ensure fresh state
        deleteModalEl.addEventListener('show.bs.modal', function() {
            // Reset button state when modal is shown
            const confirmBtn = deleteModalEl.querySelector('.btn-danger');
            if (confirmBtn) {
                confirmBtn.disabled = false;
                confirmBtn.innerHTML = '<i class="bi bi-trash me-1"></i>Ya, Hapus';
            }
        });
    }

    // Load purchase requests from localStorage (legacy demo data)
    loadPurchaseRequests();
    
    searchInput.addEventListener('input', function() {
        const searchTerm = this.value.toLowerCase();
        const tableRows = document.querySelectorAll('tbody tr');
        
        tableRows.forEach(row => {
            const cells = row.querySelectorAll('td');
            let found = false;
            
            cells.forEach(cell => {
                if (cell.textContent.toLowerCase().includes(searchTerm)) {
                    found = true;
                }
            });
            
            if (found) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    });
});

// Initialize Create Request Form
function initializeCreateRequestForm() {
    // Generate PR Number based on sequence
    generatePRNumber();
    
    // Set current date as default (but user can change it)
    const today = new Date();
    const todayString = today.toISOString().split('T')[0];
    const prDateInput = document.getElementById('prDate');
    // Set date to today and restrict selection to today only
    prDateInput.setAttribute('min', todayString);
    prDateInput.setAttribute('max', todayString);
    prDateInput.value = todayString;
    
    // Add event listener to validate date is today only
    prDateInput.addEventListener('change', function(e) {
        const today = new Date().toISOString().split('T')[0];
        if (this.value !== today) {
            this.value = today;
            this.classList.add('is-invalid');
            const errorDiv = document.getElementById('prDateError');
            if (errorDiv) {
                errorDiv.style.display = 'block';
            }
            alert('Date pada Purchase Request hanya boleh sesuai dengan tanggal hari ini.');
        } else {
            this.classList.remove('is-invalid');
            const errorDiv = document.getElementById('prDateError');
            if (errorDiv) errorDiv.style.display = 'none';
        }
    });
    
    prDateInput.addEventListener('input', function(e) {
        const today = new Date().toISOString().split('T')[0];
        if (this.value !== today) {
            this.value = today;
            this.classList.add('is-invalid');
            const errorDiv = document.getElementById('prDateError');
            if (errorDiv) {
                errorDiv.style.display = 'block';
            }
        } else {
            this.classList.remove('is-invalid');
            const errorDiv = document.getElementById('prDateError');
            if (errorDiv) errorDiv.style.display = 'none';
        }
    });
    
    // Set default delivery date (7 days from now)
    const deliveryDate = new Date(today);
    deliveryDate.setDate(today.getDate() + 7);
    const deliveryDateInput = document.getElementById('deliveryDate');
    deliveryDateInput.setAttribute('min', todayString);
    deliveryDateInput.value = deliveryDate.toISOString().split('T')[0];
    
    // Add validation event listeners for delivery date
    deliveryDateInput.addEventListener('change', validateDeliveryDate);
    deliveryDateInput.addEventListener('input', validateDeliveryDate);
}

// Generate PR Number based on sequence
function generatePRNumber() {
    // Get current sequence from localStorage or start from 1
    let currentSequence = parseInt(localStorage.getItem('prSequence')) || 0;
    currentSequence++;
    
    // Save updated sequence
    localStorage.setItem('prSequence', currentSequence.toString());
    
    // Generate PR Number with format: PR-YYMMDD-XXXX
    const today = new Date();
    const year = today.getFullYear().toString().slice(-2);
    const month = (today.getMonth() + 1).toString().padStart(2, '0');
    const day = today.getDate().toString().padStart(2, '0');
    const sequence = currentSequence.toString().padStart(4, '0');
    
    const prNumber = `PR-${year}${month}${day}-${sequence}`;
    document.getElementById('prNumber').value = prNumber;
    
    return prNumber;
}


// Add new item to the table
function addItem() {
    itemCounter++;
    const item = {
        id: itemCounter,
        po: itemCounter,
        stockCode: '',
        stockName: '',
        category: '',
        unit: '',
        quantity: 0,
        price: 0,
        total: 0
    };
    
    items.push(item);
    renderItemsTable();
}

// Remove item from table
function removeItem(itemId) {
    items = items.filter(item => item.id !== itemId);
    renderItemsTable();
}

// Render items table
function renderItemsTable() {
    const tbody = document.getElementById('itemsTableBody');
    tbody.innerHTML = '';
    
    if (items.length === 0) {
        tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-3">No items added yet. Click "Add Item" to start.</td></tr>';
        return;
    }
    
    items.forEach(item => {
        const row = document.createElement('tr');
        const stockCodeId = `stockCode_${item.id}`;
        const stockNameId = `stockName_${item.id}`;
        const categoryId = `category_${item.id}`;
        const unitId = `unit_${item.id}`;
        const productsListId = `productsList_${item.id}`;
        
        row.innerHTML = `
            <td class="text-center fw-bold">${item.po}</td>
            <td>
                <input type="text" class="form-control form-control-sm" id="${stockCodeId}" 
                       value="${item.stockCode}" 
                       list="${productsListId}"
                       onchange="handleStockCodeChange(${item.id}, this.value)"
                       oninput="handleStockCodeInput(${item.id}, this.value)"
                       onblur="handleStockCodeChange(${item.id}, this.value)"
                       placeholder="Kode barang">
                <datalist id="${productsListId}"></datalist>
                <div class="invalid-feedback" id="${stockCodeId}_error" style="display: none;"></div>
            </td>
            <td>
                <input type="text" class="form-control form-control-sm" id="${stockNameId}" 
                       value="${item.stockName}" 
                       list="${productsListId}"
                       onchange="handleStockNameChange(${item.id}, this.value)"
                       oninput="handleStockNameInput(${item.id}, this.value)"
                       onblur="handleStockNameChange(${item.id}, this.value)"
                       placeholder="Nama barang">
                <div class="invalid-feedback" id="${stockNameId}_error" style="display: none;"></div>
            </td>
            <td>
                <input type="text" class="form-control form-control-sm" id="${categoryId}" 
                       value="${item.category}" 
                       readonly
                       placeholder="Kategori">
            </td>
            <td>
                <input type="text" class="form-control form-control-sm" id="${unitId}" 
                       value="${item.unit}" 
                       readonly
                       placeholder="Unit">
            </td>
            <td>
                <input type="number" class="form-control form-control-sm" value="${item.quantity}" 
                       onchange="updateItem(${item.id}, 'quantity', this.value)" min="0">
            </td>
            <td>
                <div class="input-group input-group-sm">
                    <span class="input-group-text">Rp</span>
                    <input type="text" class="form-control" value="${formatNumber(item.price)}" 
                           onchange="updateItem(${item.id}, 'price', this.value)" 
                           onkeyup="formatPriceInput(this)" 
                           onfocus="this.select()" 
                           placeholder="0">
                </div>
            </td>
            <td class="text-end fw-bold text-success">Rp. ${formatNumber(item.total)}</td>
            <td class="text-center">
                <button class="btn btn-danger btn-sm" onclick="removeItem(${item.id})">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        `;
        tbody.appendChild(row);
    });
    
    calculateGrandTotal();
}

// Update item data
function updateItem(itemId, field, value) {
    const item = items.find(item => item.id === itemId);
    if (item) {
        if (field === 'quantity') {
            item[field] = parseFloat(value) || 0;
        } else if (field === 'price') {
            // Use parseNumber to handle formatted price input
            item[field] = parseNumber(value) || 0;
        } else {
            item[field] = value;
        }
        
        // Auto calculate total
        if (field === 'quantity' || field === 'price') {
            item.total = item.quantity * item.price;
        }
        
        renderItemsTable();
    }
}

// Handle stock code input (autocomplete)
let searchTimers = {};
function handleStockCodeInput(itemId, value) {
    const code = value.trim();
    if (searchTimers[itemId]) clearTimeout(searchTimers[itemId]);
    
    const stockCodeInput = document.getElementById(`stockCode_${itemId}`);
    const stockCodeError = document.getElementById(`stockCode_${itemId}_error`);
    const productsList = document.getElementById(`productsList_${itemId}`);
    
    if (stockCodeInput) {
        stockCodeInput.classList.remove('is-invalid', 'is-valid');
    }
    if (stockCodeError) {
        stockCodeError.style.display = 'none';
        stockCodeError.textContent = '';
    }
    
    if (code.length < 1) {
        if (productsList) productsList.innerHTML = '';
        // Clear category and unit if code is empty
        const categoryInput = document.getElementById(`category_${itemId}`);
        const unitInput = document.getElementById(`unit_${itemId}`);
        const stockNameInput = document.getElementById(`stockName_${itemId}`);
        if (categoryInput) categoryInput.value = '';
        if (unitInput) unitInput.value = '';
        if (stockNameInput) stockNameInput.value = '';
        const item = items.find(item => item.id === itemId);
        if (item) {
            item.stockCode = '';
            item.stockName = '';
            item.category = '';
            item.unit = '';
        }
        return;
    }
    
    searchTimers[itemId] = setTimeout(() => {
        fetch('?action=search_items&q=' + encodeURIComponent(code))
            .then(r => r.json())
            .then(({items: results}) => {
                if (productsList) {
                    productsList.innerHTML = '';
                    (results || []).forEach(it => {
                        const opt = document.createElement('option');
                        opt.value = it.sku;
                        opt.label = it.sku + ' - ' + it.name;
                        productsList.appendChild(opt);
                    });
                }
                
                // If exact match found, auto-fill
                const exactMatch = results.find(it => it.exact && it.sku === code);
                if (exactMatch) {
                    handleProductSelect(itemId, exactMatch);
                }
            })
            .catch(() => {});
    }, 200);
}

// Handle stock code change (selection from datalist or blur)
function handleStockCodeChange(itemId, value) {
    const code = value.trim();
    if (!code) {
        // Clear category and unit if code is empty
        const categoryInput = document.getElementById(`category_${itemId}`);
        const unitInput = document.getElementById(`unit_${itemId}`);
        const stockNameInput = document.getElementById(`stockName_${itemId}`);
        if (categoryInput) categoryInput.value = '';
        if (unitInput) unitInput.value = '';
        if (stockNameInput) stockNameInput.value = '';
        const item = items.find(item => item.id === itemId);
        if (item) {
            item.stockCode = '';
            item.stockName = '';
            item.category = '';
            item.unit = '';
        }
        return;
    }
    
    fetch('?action=search_items&q=' + encodeURIComponent(code))
        .then(r => r.json())
        .then(({items: results}) => {
            const found = results.find(it => it.sku === code);
            if (found) {
                handleProductSelect(itemId, found);
            } else {
                showStockCodeError(itemId, 'Stock Code tidak terdaftar di Product Data.');
                // Clear category and unit if code not found
                const categoryInput = document.getElementById(`category_${itemId}`);
                const unitInput = document.getElementById(`unit_${itemId}`);
                const stockNameInput = document.getElementById(`stockName_${itemId}`);
                if (categoryInput) categoryInput.value = '';
                if (unitInput) unitInput.value = '';
                if (stockNameInput) stockNameInput.value = '';
                const item = items.find(item => item.id === itemId);
                if (item) {
                    item.stockCode = code;
                    item.stockName = '';
                    item.category = '';
                    item.unit = '';
                }
            }
        })
        .catch(() => {
            showStockCodeError(itemId, 'Stock Code tidak terdaftar di Product Data.');
        });
}

// Handle stock name input (autocomplete)
function handleStockNameInput(itemId, value) {
    const name = value.trim();
    if (searchTimers[itemId]) clearTimeout(searchTimers[itemId]);
    
    const stockNameInput = document.getElementById(`stockName_${itemId}`);
    const stockNameError = document.getElementById(`stockName_${itemId}_error`);
    const productsList = document.getElementById(`productsList_${itemId}`);
    
    if (stockNameInput) {
        stockNameInput.classList.remove('is-invalid', 'is-valid');
    }
    if (stockNameError) {
        stockNameError.style.display = 'none';
        stockNameError.textContent = '';
    }
    
    if (name.length < 1) {
        if (productsList) productsList.innerHTML = '';
        return;
    }
    
    searchTimers[itemId] = setTimeout(() => {
        fetch('?action=search_items&q=' + encodeURIComponent(name))
            .then(r => r.json())
            .then(({items: results}) => {
                if (productsList) {
                    productsList.innerHTML = '';
                    (results || []).forEach(it => {
                        const opt = document.createElement('option');
                        opt.value = it.sku;
                        opt.label = it.sku + ' - ' + it.name;
                        productsList.appendChild(opt);
                    });
                }
            })
            .catch(() => {});
    }, 200);
}

// Handle stock name change (selection from datalist or blur)
function handleStockNameChange(itemId, value) {
    const name = value.trim();
    if (!name) {
        // Clear category and unit if name is empty
        const categoryInput = document.getElementById(`category_${itemId}`);
        const unitInput = document.getElementById(`unit_${itemId}`);
        const stockCodeInput = document.getElementById(`stockCode_${itemId}`);
        if (categoryInput) categoryInput.value = '';
        if (unitInput) unitInput.value = '';
        if (stockCodeInput) stockCodeInput.value = '';
        const item = items.find(item => item.id === itemId);
        if (item) {
            item.stockCode = '';
            item.stockName = '';
            item.category = '';
            item.unit = '';
        }
        return;
    }
    
    // Find by name
    fetch('?action=search_items&q=' + encodeURIComponent(name))
        .then(r => r.json())
        .then(({items: results}) => {
            const found = results.find(it => it.name.toLowerCase() === name.toLowerCase());
            if (found) {
                // Update stock code input
                const stockCodeInput = document.getElementById(`stockCode_${itemId}`);
                if (stockCodeInput) {
                    stockCodeInput.value = found.sku;
                }
                handleProductSelect(itemId, found);
            } else {
                showStockNameError(itemId, 'Stock Name tidak terdaftar di Product Data.');
                // Clear category and unit if name not found
                const categoryInput = document.getElementById(`category_${itemId}`);
                const unitInput = document.getElementById(`unit_${itemId}`);
                const stockCodeInput = document.getElementById(`stockCode_${itemId}`);
                if (categoryInput) categoryInput.value = '';
                if (unitInput) unitInput.value = '';
                if (stockCodeInput) stockCodeInput.value = '';
                const item = items.find(item => item.id === itemId);
                if (item) {
                    item.stockCode = '';
                    item.stockName = name;
                    item.category = '';
                    item.unit = '';
                }
            }
        })
        .catch(() => {
            showStockNameError(itemId, 'Stock Name tidak terdaftar di Product Data.');
        });
}

// Handle product selection (auto-fill category and unit)
function handleProductSelect(itemId, product) {
    const item = items.find(item => item.id === itemId);
    if (!item) return;
    
    // Update item data
    item.stockCode = product.sku;
    item.stockName = product.name;
    item.category = product.category || '';
    item.unit = product.unit || '';
    
    // Update UI
    const stockCodeInput = document.getElementById(`stockCode_${itemId}`);
    const stockNameInput = document.getElementById(`stockName_${itemId}`);
    const categoryInput = document.getElementById(`category_${itemId}`);
    const unitInput = document.getElementById(`unit_${itemId}`);
    
    if (stockCodeInput) {
        stockCodeInput.value = product.sku;
        stockCodeInput.classList.add('is-valid');
        stockCodeInput.classList.remove('is-invalid');
    }
    if (stockNameInput) {
        stockNameInput.value = product.name;
        stockNameInput.classList.add('is-valid');
        stockNameInput.classList.remove('is-invalid');
    }
    if (categoryInput) {
        categoryInput.value = product.category || '';
    }
    if (unitInput) {
        unitInput.value = product.unit || '';
    }
    
    // Clear errors
    const stockCodeError = document.getElementById(`stockCode_${itemId}_error`);
    const stockNameError = document.getElementById(`stockName_${itemId}_error`);
    if (stockCodeError) {
        stockCodeError.style.display = 'none';
        stockCodeError.textContent = '';
    }
    if (stockNameError) {
        stockNameError.style.display = 'none';
        stockNameError.textContent = '';
    }
    
    // Update item in items array
    updateItem(itemId, 'stockCode', product.sku);
    updateItem(itemId, 'stockName', product.name);
    updateItem(itemId, 'category', product.category || '');
    updateItem(itemId, 'unit', product.unit || '');
}

// Show error for stock code
function showStockCodeError(itemId, message) {
    const stockCodeInput = document.getElementById(`stockCode_${itemId}`);
    const stockCodeError = document.getElementById(`stockCode_${itemId}_error`);
    
    if (stockCodeInput) {
        stockCodeInput.classList.add('is-invalid');
        stockCodeInput.classList.remove('is-valid');
    }
    if (stockCodeError) {
        stockCodeError.textContent = message;
        stockCodeError.style.display = 'block';
    }
}

// Show error for stock name
function showStockNameError(itemId, message) {
    const stockNameInput = document.getElementById(`stockName_${itemId}`);
    const stockNameError = document.getElementById(`stockName_${itemId}_error`);
    
    if (stockNameInput) {
        stockNameInput.classList.add('is-invalid');
        stockNameInput.classList.remove('is-valid');
    }
    if (stockNameError) {
        stockNameError.textContent = message;
        stockNameError.style.display = 'block';
    }
}

// Calculate grand total
function calculateGrandTotal() {
    const grandTotal = items.reduce((sum, item) => sum + (item.total || 0), 0);
    document.getElementById('grandTotal').textContent = `Rp. ${formatNumber(grandTotal)}`;
}

// Format number with thousand separators (Indonesian format)
function formatNumber(num) {
    if (num === 0 || num === '' || isNaN(num)) return '0';
    return parseFloat(num).toLocaleString('id-ID');
}

// Parse number from formatted string (Indonesian format)
function parseNumber(str) {
    if (!str || str === '') return 0;
    
    // Remove all non-numeric characters except decimal separators
    let cleaned = str.replace(/[^\d.,]/g, '');
    
    // Handle Indonesian number format (dot for thousands, comma for decimal)
    if (cleaned.includes(',')) {
        // Has decimal part - comma is decimal separator
        const parts = cleaned.split(',');
        if (parts.length === 2) {
            // Remove dots from integer part and add decimal part
            const integerPart = parts[0].replace(/\./g, '');
            const decimalPart = parts[1];
            cleaned = integerPart + '.' + decimalPart;
        }
    } else {
        // No decimal part - dots are thousand separators
        cleaned = cleaned.replace(/\./g, '');
    }
    
    return parseFloat(cleaned) || 0;
}

// Format price input as user types (Indonesian format)
function formatPriceInput(input) {
    const cursorPos = input.selectionStart;
    const value = input.value;
    
    // Remove all non-numeric characters except decimal separators
    let cleaned = value.replace(/[^\d.,]/g, '');
    
    // Handle decimal part if exists
    let integerPart = cleaned;
    let decimalPart = '';
    
    if (cleaned.includes(',')) {
        const parts = cleaned.split(',');
        if (parts.length === 2) {
            integerPart = parts[0];
            decimalPart = ',' + parts[1];
        }
    }
    
    // Format integer part with thousand separators (dots)
    const formattedInteger = integerPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    
    // Combine formatted integer with decimal part
    const formatted = formattedInteger + decimalPart;
    
    // Update input value
    input.value = formatted;
    
    // Restore cursor position
    const newCursorPos = cursorPos + (formatted.length - value.length);
    input.setSelectionRange(newCursorPos, newCursorPos);
}

// Reset form
function resetForm() {
    if (confirm('Are you sure you want to reset the form? All data will be lost.')) {
        items = [];
        itemCounter = 0;
        document.getElementById('prNote').value = '';
        document.getElementById('issuedFor').value = 'ALL';
        document.getElementById('location').value = '';
        document.getElementById('titleNote').value = '';
        
        // Generate new PR Number for reset
        generatePRNumber();
        
        // Reset PR Date to current date
        const today = new Date();
        const todayString = today.toISOString().split('T')[0];
        const prDateInput = document.getElementById('prDate');
        // Reset date to today and set min/max to today only
        prDateInput.setAttribute('min', todayString);
        prDateInput.setAttribute('max', todayString);
        prDateInput.value = todayString;
        prDateInput.classList.remove('is-invalid');
        
        // Reset delivery date to 7 days from now
        const deliveryDate = new Date(today);
        deliveryDate.setDate(today.getDate() + 7);
        const deliveryDateInput = document.getElementById('deliveryDate');
        deliveryDateInput.setAttribute('min', todayString);
        deliveryDateInput.value = deliveryDate.toISOString().split('T')[0];
        deliveryDateInput.classList.remove('is-invalid');
        
        renderItemsTable();
    }
}

// Save request
function saveRequest() {
    if (items.length === 0) {
        alert('Please add at least one item to the request.');
        return;
    }
    
    // Validate required fields
    const prNote = document.getElementById('prNote').value.trim();
    const location = document.getElementById('location').value.trim();
    const prDateInput = document.getElementById('prDate');
    const today = new Date().toISOString().split('T')[0];
    const prDate = prDateInput.value;
    
    const deliveryDateInput = document.getElementById('deliveryDate');
    const deliveryDate = deliveryDateInput.value;
    
    // Validate that date is today only
    if (prDate !== today) {
        alert('Date pada Purchase Request hanya boleh sesuai dengan tanggal hari ini.');
        prDateInput.value = today;
        prDateInput.classList.add('is-invalid');
        const errorDiv = document.getElementById('prDateError');
        if (errorDiv) {
            errorDiv.style.display = 'block';
        }
        return;
    }
    
    if (!prNote || !location || !prDate || !deliveryDate) {
        alert('Please fill in all required fields (Note, Location, Date, Delivery Date).');
        return;
    }
    
    // Validate date is not in the past
    if (!validateDate()) {
        return;
    }
    
    // Validate delivery date is not in the past
    if (!validateDeliveryDate()) {
        return;
    }
    
    // Validate items
    for (let item of items) {
        if (!item.stockCode || !item.stockName || !item.category || !item.unit || item.quantity <= 0 || item.price <= 0) {
            alert('Please fill in all item details correctly.');
            return;
        }
        
        // Validate that stock code exists in Product Data
        const stockCodeInput = document.getElementById(`stockCode_${item.id}`);
        if (stockCodeInput && stockCodeInput.classList.contains('is-invalid')) {
            alert('Stock Code atau Stock Name tidak terdaftar di Product Data.');
            stockCodeInput.focus();
            return;
        }
        
        // Validate that stock name exists in Product Data
        const stockNameInput = document.getElementById(`stockName_${item.id}`);
        if (stockNameInput && stockNameInput.classList.contains('is-invalid')) {
            alert('Stock Code atau Stock Name tidak terdaftar di Product Data.');
            stockNameInput.focus();
            return;
        }
    }
    
    // Build payload and save to server
    const payload = {
        prNo: document.getElementById('prNumber').value,
        date: document.getElementById('prDate').value,
        note: prNote,
        issuedFor: document.getElementById('issuedFor').value,
        location: location,
        deliveryDate: deliveryDate,
        items: items.map(i => ({
            stockCode: i.stockCode,
            stockName: i.stockName,
            category: i.category,
            unit: i.unit,
            quantity: i.quantity,
            price: i.price,
            total: i.total
        }))
    };
    savePurchaseRequest(payload);
}

// Validate date - must be today or future date
function validateDate() {
    const dateInput = document.getElementById('prDate');
    if (!dateInput) return true;
    
    const today = new Date().toISOString().split('T')[0];
    const date = dateInput.value;
    const errorDiv = document.getElementById('prDateError');
    
    // Date must be today only (not past, not future)
    if (date !== today) {
        dateInput.value = today; // Force to today
        dateInput.classList.add('is-invalid');
        if (errorDiv) {
            errorDiv.textContent = 'Date pada Purchase Request hanya boleh sesuai dengan tanggal hari ini.';
            errorDiv.style.display = 'block';
        }
        alert('Date pada Purchase Request hanya boleh sesuai dengan tanggal hari ini.');
        return false;
    } else {
        dateInput.classList.remove('is-invalid');
        if (errorDiv) {
            errorDiv.style.display = 'none';
        }
        return true;
    }
}

// Validate delivery date - must be today or future date
function validateDeliveryDate() {
    const deliveryDateInput = document.getElementById('deliveryDate');
    if (!deliveryDateInput) return true;
    
    const deliveryDate = deliveryDateInput.value;
    const errorDiv = document.getElementById('deliveryDateError');
    
    if (!deliveryDate) {
        // Empty date is handled by required validation
        deliveryDateInput.classList.remove('is-invalid');
        if (errorDiv) {
            errorDiv.style.display = 'none';
        }
        return true;
    }
    
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const selectedDate = new Date(deliveryDate);
    selectedDate.setHours(0, 0, 0, 0);
    
    if (selectedDate < today) {
        deliveryDateInput.classList.add('is-invalid');
        if (errorDiv) {
            errorDiv.style.display = 'block';
        }
        alert('Delivery Date tidak boleh tanggal yang sudah lewat.');
        return false;
    } else {
        deliveryDateInput.classList.remove('is-invalid');
        if (errorDiv) {
            errorDiv.style.display = 'none';
        }
        return true;
    }
}

// Load purchase requests from localStorage and display in table
function loadPurchaseRequests() {
    // Disabled: table rendered from backend DB
    return;
    const savedRequests = [];
    const tbody = document.querySelector('tbody');
    const sampleData = [
        {
            date: '4 July 2025',
            po: '1',
            prNo: 'PR250401',
            titleNote: 'ASAP',
            issuedFor: 'ALL',
            deliveryDate: '12 July 2025',
            stockCode: 'FA0015',
            stockName: 'BEEF KNUCKLE',
            category: 'Frozen Meats',
            unit: 'KG',
            quantity: '30,000',
            price: '37.000',
            total: '1.110.000.000'
        },
        {
            date: '4 July 2025',
            po: '2',
            prNo: 'PR250402',
            titleNote: 'ASAP',
            issuedFor: 'ALL',
            deliveryDate: '12 July 2025',
            stockCode: 'FA0016',
            stockName: 'AYAM UTUH',
            category: 'Frozen Meats',
            unit: 'KG',
            quantity: '25,000',
            price: '25.000',
            total: '625.000.000'
        },
        {
            date: '4 July 2025',
            po: '3',
            prNo: 'PR250403',
            titleNote: 'ASAP',
            issuedFor: 'ALL',
            deliveryDate: '12 July 2025',
            stockCode: 'FA0017',
            stockName: 'IKAN FILET',
            category: 'Frozen Meats',
            unit: 'KG',
            quantity: '20,000',
            price: '45.000',
            total: '900.000.000'
        },
        {
            date: '4 July 2025',
            po: '4',
            prNo: 'PR250404',
            titleNote: 'ASAP',
            issuedFor: 'ALL',
            deliveryDate: '12 July 2025',
            stockCode: 'FA0018',
            stockName: 'KAKAP STEAK',
            category: 'Frozen Meats',
            unit: 'KG',
            quantity: '15,000',
            price: '55.000',
            total: '825.000.000'
        },
        {
            date: '4 July 2025',
            po: '5',
            prNo: 'PR250405',
            titleNote: 'ASAP',
            issuedFor: 'ALL',
            deliveryDate: '12 July 2025',
            stockCode: 'FA0019',
            stockName: 'BANDENG LAUT',
            category: 'Frozen Meats',
            unit: 'KG',
            quantity: '18,000',
            price: '30.000',
            total: '540.000.000'
        },
        {
            date: '4 July 2025',
            po: '6',
            prNo: 'PR250406',
            titleNote: 'ASAP',
            issuedFor: 'ALL',
            deliveryDate: '12 July 2025',
            stockCode: 'FA0020',
            stockName: 'IKAN NILA',
            category: 'Frozen Meats',
            unit: 'KG',
            quantity: '22,000',
            price: '28.000',
            total: '616.000.000'
        },
        {
            date: '4 July 2025',
            po: '7',
            prNo: 'PR250407',
            titleNote: 'ASAP',
            issuedFor: 'ALL',
            deliveryDate: '12 July 2025',
            stockCode: 'FA0021',
            stockName: 'BAWAL HITAM',
            category: 'Frozen Meats',
            unit: 'KG',
            quantity: '12,000',
            price: '40.000',
            total: '480.000.000'
        }
    ];
    
    // Clear existing rows
    tbody.innerHTML = '';
    
    // Combine sample data with saved requests
    const allRequests = [...sampleData, ...savedRequests];
    
    if (allRequests.length === 0) {
        tbody.innerHTML = '<tr><td colspan="14" class="text-center text-muted py-3">No purchase requests found. Create your first request!</td></tr>';
        return;
    }
    
    // Add each request to the table
    allRequests.forEach((request, index) => {
        const row = document.createElement('tr');
        
        // Add alternating row colors
        if (index % 2 === 0) {
            row.classList.add('table-light');
        }
        
        // Check if it's a saved request (has prNumber) or sample data
        if (request.prNumber) {
            // Format date for saved requests
            const formattedDate = new Date(request.prDate).toLocaleDateString('en-GB');
            const formattedDeliveryDate = new Date(request.deliveryDate).toLocaleDateString('en-GB');
            
            // Get first item details for display
            const firstItem = request.items[0] || {};
            
            // Determine badge color based on status
            const status = (request.status || 'draft').toLowerCase();
            let statusBadge = 'bg-secondary';
            if (status === 'approved') {
                statusBadge = 'bg-success';
            } else if (status === 'converted') {
                statusBadge = 'bg-info';
            } else if (status === 'cancelled') {
                statusBadge = 'bg-danger';
            }
            
            row.innerHTML = `
                <td class="text-center" style="width: 100px;">${formattedDate}</td>
                <td class="text-center" style="width: 80px;">
                    <span class="badge ${statusBadge}">${(request.status || 'Draft')}</span>
                </td>
                <td class="text-center fw-bold text-primary" style="width: 100px;">${request.prNumber}</td>
                <td class="text-center" style="width: 80px;">
                    <span class="badge bg-warning text-dark">${request.titleNote || '-'}</span>
                </td>
                <td class="text-center" style="width: 80px;">${request.issuedFor}</td>
                <td class="text-center" style="width: 120px;">${formattedDeliveryDate}</td>
                <td class="text-center fw-bold text-dark" style="width: 100px;">${firstItem.stockCode || '-'}</td>
                <td class="fw-bold text-truncate" style="width: 180px;" title="${firstItem.stockName || '-'}">${firstItem.stockName || '-'}</td>
                <td class="text-center" style="width: 120px;">
                    <span class="badge bg-secondary">${firstItem.category || '-'}</span>
                </td>
                <td class="text-center fw-bold" style="width: 60px;">${firstItem.unit || '-'}</td>
                <td class="text-end fw-bold" style="width: 100px;">${formatNumber(firstItem.quantity || 0)}</td>
                <td class="text-end" style="width: 120px;">Rp. ${formatNumber(firstItem.price || 0)}</td>
                <td class="text-end fw-bold text-success" style="width: 150px;">Rp. ${formatNumber(request.grandTotal)}</td>
                <td class="text-center" style="width: 120px;">
                    <div class="btn-group" role="group">
                        <button class="btn btn-primary btn-sm" onclick="viewPurchaseRequest(${index}, '${request.prNumber}')" title="Lihat Detail Purchase Request">
                            <i class="bi bi-eye"></i>
                        </button>
                        <button class="btn btn-danger btn-sm" onclick="deletePurchaseRequest('${request.prNumber}')" title="Hapus Purchase Request">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </td>
                <td class="text-center print-checkbox-column" style="width: 50px; display: none;">
                    <input type="checkbox" class="pr-checkbox" value="${request.prNumber}" data-index="${index}">
                </td>
            `;
        } else {
            // Sample data
            // Determine badge color based on status for sample data
            const statusSample = (request.status || 'draft').toLowerCase();
            let statusBadgeSample = 'bg-secondary';
            if (statusSample === 'approved') {
                statusBadgeSample = 'bg-success';
            } else if (statusSample === 'converted') {
                statusBadgeSample = 'bg-info';
            } else if (statusSample === 'cancelled') {
                statusBadgeSample = 'bg-danger';
            }
            
            row.innerHTML = `
                <td class="text-center" style="width: 100px;">${request.date}</td>
                <td class="text-center" style="width: 80px;">
                    <span class="badge ${statusBadgeSample}">${request.status || 'Draft'}</span>
                </td>
                <td class="text-center fw-bold text-primary" style="width: 100px;">${request.prNo}</td>
                <td class="text-center" style="width: 80px;">
                    <span class="badge bg-warning text-dark">${request.titleNote}</span>
                </td>
                <td class="text-center" style="width: 80px;">${request.issuedFor}</td>
                <td class="text-center" style="width: 120px;">${request.deliveryDate}</td>
                <td class="text-center fw-bold text-dark" style="width: 100px;">${request.stockCode}</td>
                <td class="fw-bold text-truncate" style="width: 180px;" title="${request.stockName}">${request.stockName}</td>
                <td class="text-center" style="width: 120px;">
                    <span class="badge bg-secondary">${request.category}</span>
                </td>
                <td class="text-center fw-bold" style="width: 60px;">${request.unit}</td>
                <td class="text-end fw-bold" style="width: 100px;">${request.quantity}</td>
                <td class="text-end" style="width: 120px;">Rp. ${request.price}</td>
                <td class="text-end fw-bold text-success" style="width: 150px;">Rp. ${request.total}</td>
                <td class="text-center" style="width: 120px;">
                    <div class="btn-group" role="group">
                        <button class="btn btn-primary btn-sm" onclick="viewPurchaseRequest(${index}, '${request.prNo}')" title="Lihat Detail Purchase Request">
                            <i class="bi bi-eye"></i>
                        </button>
                        <button class="btn btn-danger btn-sm" onclick="deletePurchaseRequest('${request.prNo}')" title="Hapus Purchase Request">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </td>
                <td class="text-center print-checkbox-column" style="width: 50px; display: none;">
                    <input type="checkbox" class="pr-checkbox" value="${request.prNo}" data-index="${index}">
                </td>
            `;
        }
        
        tbody.appendChild(row);
    });
    
    // Update summary
    updateSummary(allRequests);
}

// Update summary information
function updateSummary(requests) {
    const totalRequests = requests.length;
    
    // Calculate total value - handle both sample data and saved requests
    const totalValue = requests.reduce((sum, request) => {
        if (request.grandTotal) {
            // Saved request with grandTotal
            return sum + request.grandTotal;
        } else if (request.total) {
            // Sample data with total as string
            const numericTotal = parseFloat(request.total.replace(/[^\d]/g, ''));
            return sum + numericTotal;
        }
        return sum;
    }, 0);
    
    // Update summary elements
    const showingCountElement = document.getElementById('showingCount');
    const totalCountElement = document.getElementById('totalCount');
    const totalValueElement = document.getElementById('totalValue');
    
    if (showingCountElement) showingCountElement.textContent = totalRequests;
    if (totalCountElement) totalCountElement.textContent = totalRequests;
    if (totalValueElement) totalValueElement.textContent = `Rp. ${formatNumber(totalValue)}`;
}

// View Purchase Request function
async function viewPurchaseRequest(index, prNumber) {
    let requestData;
    // Always try to load from database by PR number first
    try {
        const res = await fetch('purchase_request.php?ajax=1&action=get_pr&pr_no=' + encodeURIComponent(prNumber));
        const json = await res.json();
        if (json.ok) {
            requestData = {
                prDate: json.pr.pr_date,
                prNumber: json.pr.pr_no,
                titleNote: json.pr.title_note,
                issuedFor: json.pr.issued_for,
                deliveryDate: json.pr.delivery_date,
                status: json.pr.status || 'draft',
                items: (json.items || []).map(it => ({
                    stockCode: it.stock_code,
                    stockName: it.stock_name,
                    category: it.category,
                    unit: it.unit,
                    quantity: it.quantity,
                    price: it.price,
                    total: it.total
                })),
                grandTotal: (json.items || []).reduce((s, it) => s + parseFloat(it.total || 0), 0)
            };
        }
    } catch (e) {
        // ignore and fallback to sample/local if exists
    }
    
    if (!requestData) {
        // Fallback to embedded sample dataset for demo rows
        const sampleData = [
            {
                date: '4 July 2025',
                po: '1',
                prNo: 'PR250401',
                titleNote: 'ASAP',
                issuedFor: 'ALL',
                deliveryDate: '12 July 2025',
                stockCode: 'FA0015',
                stockName: 'BEEF KNUCKLE',
                category: 'Frozen Meats',
                unit: 'KG',
                quantity: 30000,
                price: 37000000,
                total: 1110000000
            },
            {
                date: '4 July 2025',
                po: '2',
                prNo: 'PR250402',
                titleNote: 'ASAP',
                issuedFor: 'ALL',
                deliveryDate: '12 July 2025',
                stockCode: 'FA0016',
                stockName: 'AYAM UTUH',
                category: 'Frozen Meats',
                unit: 'KG',
                quantity: 25000,
                price: 25000000,
                total: 625000000
            },
            {
                date: '4 July 2025',
                po: '3',
                prNo: 'PR250403',
                titleNote: 'ASAP',
                issuedFor: 'ALL',
                deliveryDate: '12 July 2025',
                stockCode: 'FA0017',
                stockName: 'IKAN FILET',
                category: 'Frozen Meats',
                unit: 'KG',
                quantity: 20000,
                price: 45000000,
                total: 900000000
            },
            {
                date: '4 July 2025',
                po: '4',
                prNo: 'PR250404',
                titleNote: 'ASAP',
                issuedFor: 'ALL',
                deliveryDate: '12 July 2025',
                stockCode: 'FA0018',
                stockName: 'KAKAP STEAK',
                category: 'Frozen Meats',
                unit: 'KG',
                quantity: 15000,
                price: 55000000,
                total: 825000000
            },
            {
                date: '4 July 2025',
                po: '5',
                prNo: 'PR250405',
                titleNote: 'ASAP',
                issuedFor: 'ALL',
                deliveryDate: '12 July 2025',
                stockCode: 'FA0019',
                stockName: 'BANDENG LAUT',
                category: 'Frozen Meats',
                unit: 'KG',
                quantity: 18000,
                price: 30000000,
                total: 540000000
            },
            {
                date: '4 July 2025',
                po: '6',
                prNo: 'PR250406',
                titleNote: 'ASAP',
                issuedFor: 'ALL',
                deliveryDate: '12 July 2025',
                stockCode: 'FA0020',
                stockName: 'IKAN NILA',
                category: 'Frozen Meats',
                unit: 'KG',
                quantity: 22000,
                price: 28000000,
                total: 616000000
            },
            {
                date: '4 July 2025',
                po: '7',
                prNo: 'PR250407',
                titleNote: 'ASAP',
                issuedFor: 'ALL',
                deliveryDate: '12 July 2025',
                stockCode: 'FA0021',
                stockName: 'BAWAL HITAM',
                category: 'Frozen Meats',
                unit: 'KG',
                quantity: 12000,
                price: 40000000,
                total: 480000000
            }
        ];
        
        // Try find by prNumber in sample list
        requestData = sampleData.find(x => x.prNo === prNumber) || sampleData[index] || sampleData[0];
        requestData.items = [requestData];
    }
    
    // Populate modal content
    const modalContent = `
        <!-- Company Header -->
        <div class="row mb-4">
            <div class="col-md-8">
                <div class="d-flex align-items-center">
                    <div class="me-3" style="width: 60px; height: 60px;">
                        <img src="../assets/img/PJP logo.png" alt="PJP Logo" class="img-fluid" style="width: 100%; height: 100%; object-fit: contain;">
                    </div>
                    <div>
                        <h4 class="mb-0 fw-bold text-dark">PT Pengembangan Jaya Papua</h4>
                        <small class="text-muted">Jl. Cendrawasih SP 3, Timika – Papua</small>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="text-end d-flex flex-column align-items-end justify-content-end h-100">
                    <div class="d-flex align-items-center mb-2">
                        <label class="form-label fw-bold mb-0 me-2 text-dark">PR No</label>
                        <div class="pr-number">${requestData.prNumber || requestData.prNo}</div>
                    </div>
                    <div class="d-flex align-items-center">
                        <label class="form-label fw-bold mb-0 me-2 text-dark">Status</label>
                        ${(() => {
                            const status = (requestData.status || 'draft').toLowerCase().trim();
                            let statusBadge = 'bg-secondary';
                            let statusText = 'Draft';
                            
                            if (status === 'approved') {
                                statusBadge = 'bg-success';
                                statusText = 'Approved';
                            } else if (status === 'converted') {
                                statusBadge = 'bg-info';
                                statusText = 'Converted';
                            } else if (status === 'cancelled') {
                                statusBadge = 'bg-danger';
                                statusText = 'Cancelled';
                            } else {
                                statusText = (requestData.status || 'Draft').charAt(0).toUpperCase() + (requestData.status || 'Draft').slice(1).toLowerCase();
                            }
                            return `<span class="badge ${statusBadge}">${statusText}</span>`;
                        })()}
                    </div>
                </div>
            </div>
        </div>
        
        <hr class="my-4">
        
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-primary text-white">
                <h6 class="mb-0 fw-bold">
                    <i class="bi bi-info-circle me-2"></i>Purchase Request Details
                </h6>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <div class="d-flex align-items-center p-2 bg-white rounded border">
                            <div class="me-2">
                                <i class="bi bi-calendar-date text-primary"></i>
                            </div>
                            <div class="flex-grow-1">
                                <small class="text-muted d-block">Date</small>
                                <span class="fw-bold small">${requestData.prDate ? new Date(requestData.prDate).toLocaleDateString('en-GB') : requestData.date}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="d-flex align-items-center p-2 bg-white rounded border">
                            <div class="me-2">
                                <i class="bi bi-tag text-warning"></i>
                            </div>
                            <div class="flex-grow-1">
                                <small class="text-muted d-block">Title Note</small>
                                <span class="badge bg-warning text-dark small">${requestData.titleNote || '-'}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="d-flex align-items-center p-2 bg-white rounded border">
                            <div class="me-2">
                                <i class="bi bi-person-check text-info"></i>
                            </div>
                            <div class="flex-grow-1">
                                <small class="text-muted d-block">Issued For</small>
                                <span class="fw-bold small">${requestData.issuedFor || '-'}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="d-flex align-items-center p-2 bg-white rounded border">
                            <div class="me-2">
                                <i class="bi bi-truck text-success"></i>
                            </div>
                            <div class="flex-grow-1">
                                <small class="text-muted d-block">Delivery Date</small>
                                <span class="fw-bold small">${requestData.deliveryDate ? new Date(requestData.deliveryDate).toLocaleDateString('en-GB') : requestData.deliveryDate}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="d-flex align-items-center p-2 bg-white rounded border">
                            <div class="me-2">
                                <i class="bi bi-box-seam text-primary"></i>
                            </div>
                            <div class="flex-grow-1">
                                <small class="text-muted d-block">Total Items</small>
                                <span class="fw-bold">${requestData.items ? requestData.items.length : 1}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="d-flex align-items-center p-2 bg-white rounded border">
                            <div class="me-2">
                                <i class="bi bi-currency-dollar text-success"></i>
                            </div>
                            <div class="flex-grow-1">
                                <small class="text-muted d-block">Grand Total</small>
                                <span class="fw-bold text-success">Rp. ${formatNumber(requestData.grandTotal || requestData.total)}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <hr class="my-4">
        
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-primary text-white py-2">
                <h6 class="mb-0 fw-bold">
                    <i class="bi bi-list-ul me-2"></i>Items Detail
                </h6>
            </div>
            <div class="card-body p-2">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width: 50px;">#</th>
                                <th style="width: 100px;">Stock Code</th>
                                <th style="width: 150px;">Stock Name</th>
                                <th style="width: 80px;">Category</th>
                                <th class="text-center" style="width: 60px;">Unit</th>
                                <th class="text-end" style="width: 80px;">Quantity</th>
                                <th class="text-end" style="width: 100px;">Price</th>
                                <th class="text-end" style="width: 120px;">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${requestData.items ? requestData.items.map((item, idx) => `
                                <tr>
                                    <td class="text-center">
                                        <span class="badge bg-primary">${idx + 1}</span>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-dark">${item.stockCode || '-'}</span>
                                    </td>
                                    <td>
                                        <span class="fw-bold">${item.stockName || '-'}</span>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary">${item.category || '-'}</span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-secondary">${item.unit || '-'}</span>
                                    </td>
                                    <td class="text-end">
                                        <span class="fw-bold text-primary">${formatNumber(item.quantity || 0)}</span>
                                    </td>
                                    <td class="text-end">
                                        <span class="text-muted">Rp. ${formatNumber(item.price || 0)}</span>
                                    </td>
                                    <td class="text-end">
                                        <span class="fw-bold text-success">Rp. ${formatNumber(item.total || 0)}</span>
                                    </td>
                                </tr>
                            `).join('') : `
                                <tr>
                                    <td class="text-center">
                                        <span class="badge bg-primary">1</span>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-dark">${requestData.stockCode || '-'}</span>
                                    </td>
                                    <td>
                                        <span class="fw-bold">${requestData.stockName || '-'}</span>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary">${requestData.category || '-'}</span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-secondary">${requestData.unit || '-'}</span>
                                    </td>
                                    <td class="text-end">
                                        <span class="fw-bold text-primary">${formatNumber(requestData.quantity || 0)}</span>
                                    </td>
                                    <td class="text-end">
                                        <span class="text-muted">Rp. ${formatNumber(requestData.price || 0)}</span>
                                    </td>
                                    <td class="text-end">
                                        <span class="fw-bold text-success">Rp. ${formatNumber(requestData.total || 0)}</span>
                                    </td>
                                </tr>
                            `}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    `;
    
    document.getElementById('viewRequestContent').innerHTML = modalContent;
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('viewRequestModal'));
    modal.show();
}

// Delete Purchase Request function
function deletePurchaseRequest(prNumber) {
    // Get or dispose existing modal instance
    const modalEl = document.getElementById('deleteConfirmModal');
    let modal = bootstrap.Modal.getInstance(modalEl);
    
    // Dispose existing instance if any to ensure clean state
    if (modal) {
        modal.dispose();
    }
    
    // Create fresh modal instance
    modal = new bootstrap.Modal(modalEl, {
        backdrop: true,
        keyboard: true,
        focus: true
    });
    
    // Reset and set values
    document.getElementById('deletePrNumber').textContent = prNumber;
    document.getElementById('deletePrNo').value = prNumber;
    document.getElementById('deleteConfirmMessage').innerHTML = 
        'Apakah Anda yakin ingin menghapus Purchase Request <strong>' + prNumber + '</strong>?<br><small class="text-muted">Tindakan ini tidak dapat dibatalkan.</small>';
    
    // Show modal
    modal.show();
}

// Confirm delete function
async function confirmDelete() {
    const prNo = document.getElementById('deletePrNo').value;
    if (!prNo) {
        alert('PR Number tidak ditemukan');
        return;
    }
    
    // Disable button to prevent double-click
    const confirmBtn = document.querySelector('#deleteConfirmModal .btn-danger');
    const originalText = confirmBtn?.innerHTML;
    if (confirmBtn) {
        confirmBtn.disabled = true;
        confirmBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menghapus...';
    }
    
    try {
        const res = await fetch('purchase_request.php?ajax=1', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete_pr', pr_no: prNo })
        });
        const json = await res.json();
        if (!json.ok) {
            alert('Gagal menghapus: ' + (json.message || 'Unknown error'));
            // Re-enable button on error
            if (confirmBtn) {
                confirmBtn.disabled = false;
                confirmBtn.innerHTML = originalText;
            }
        } else {
            // Close modal first
            const modalEl = document.getElementById('deleteConfirmModal');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) {
                modal.hide();
            }
            // Reload page to refresh the table
            location.reload();
        }
    } catch (e) {
        alert('Error: ' + e.message);
        // Re-enable button on error
        if (confirmBtn) {
            confirmBtn.disabled = false;
            confirmBtn.innerHTML = originalText;
        }
    }
}

// Print Good functionality
let printMode = false;

function togglePrintMode() {
    printMode = !printMode;
    const printBtn = document.getElementById('printGoodBtn');
    const checkboxColumns = document.querySelectorAll('.print-checkbox-column');
    
    if (printMode) {
        // Enter print mode
        printBtn.innerHTML = '<i class="bi bi-check-square me-1"></i>Print Selected';
        printBtn.className = 'btn btn-success';
        printBtn.onclick = printSelectedPRs;
        
        // Show checkboxes
        checkboxColumns.forEach(col => {
            col.style.display = 'table-cell';
        });
        
        // Update table width
        const table = document.querySelector('.table');
        if (table) {
            const currentWidth = parseInt(table.style.minWidth) || 1520;
            table.style.minWidth = (currentWidth + 50) + 'px';
        }
    } else {
        // Exit print mode
        printBtn.innerHTML = '<i class="bi bi-printer me-1"></i>Print Good';
        printBtn.className = 'btn btn-success';
        printBtn.onclick = togglePrintMode;
        
        // Hide checkboxes
        checkboxColumns.forEach(col => {
            col.style.display = 'none';
        });
        
        // Uncheck all checkboxes
        document.querySelectorAll('.pr-checkbox').forEach(cb => cb.checked = false);
        document.getElementById('selectAllCheckbox').checked = false;
        
        // Reset table width
        const table = document.querySelector('.table');
        if (table) {
            table.style.minWidth = '1520px';
        }
    }
}

function toggleSelectAll() {
    const selectAll = document.getElementById('selectAllCheckbox');
    const checkboxes = document.querySelectorAll('.pr-checkbox');
    
    checkboxes.forEach(cb => {
        cb.checked = selectAll.checked;
    });
}

async function printSelectedPRs() {
    const selectedCheckboxes = document.querySelectorAll('.pr-checkbox:checked');
    
    if (selectedCheckboxes.length === 0) {
        alert('Pilih minimal satu PR untuk dicetak.');
        return;
    }
    
    const selectedPRs = Array.from(selectedCheckboxes).map(cb => ({
        prNumber: cb.value,
        index: parseInt(cb.dataset.index)
    }));
    
    // Show loading indicator
    const printBtn = document.getElementById('printGoodBtn');
    const originalText = printBtn.innerHTML;
    printBtn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i>Loading...';
    printBtn.disabled = true;
    
    try {
        // Export to PDF and Excel
        await exportSelectedPRs(selectedPRs);
        
        // Exit print mode after printing
        togglePrintMode();
    } catch (error) {
        console.error('Error printing PRs:', error);
        alert('Terjadi kesalahan saat mencetak PR. Silakan coba lagi.');
    } finally {
        printBtn.innerHTML = originalText;
        printBtn.disabled = false;
    }
}

async function exportSelectedPRs(selectedPRs) {
    // Fetch data from database for each selected PR
    const selectedData = [];
    
    for (const pr of selectedPRs) {
        try {
            const res = await fetch('purchase_request.php?ajax=1&action=get_pr&pr_no=' + encodeURIComponent(pr.prNumber));
            const json = await res.json();
            
            if (json.ok && json.pr) {
                // Format dates
                const prDate = json.pr.pr_date ? new Date(json.pr.pr_date).toLocaleDateString('en-GB', {
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric'
                }) : '';
                
                const deliveryDate = json.pr.delivery_date ? new Date(json.pr.delivery_date).toLocaleDateString('en-GB', {
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric'
                }) : '';
                
                // Map items
                const items = (json.items || []).map(it => ({
                    stockCode: it.stock_code,
                    stockName: it.stock_name,
                    category: it.category || '-',
                    unit: it.unit,
                    quantity: parseInt(it.quantity) || 0,
                    price: parseFloat(it.price) || 0,
                    total: parseFloat(it.total) || 0
                }));
                
                // Calculate grand total
                const grandTotal = items.reduce((sum, it) => sum + (parseFloat(it.total) || 0), 0);
                
                selectedData.push({
                    prNumber: json.pr.pr_no,
                    prDate: prDate,
                    date: prDate,
                    titleNote: json.pr.title_note || '',
                    issuedFor: json.pr.issued_for || '',
                    deliveryDate: deliveryDate,
                    location: json.pr.location || 'SP-3',
                    items: items,
                    grandTotal: grandTotal
                });
            }
        } catch (e) {
            console.error('Error fetching PR data:', e);
        }
    }
    
    if (selectedData.length === 0) {
        alert('Gagal mengambil data PR. Pastikan data PR tersedia di database.');
        return;
    }
    
    // Create and download PDF only
    downloadPDF(selectedData);
}

function downloadPDF(data) {
    // Create a new window for PDF generation
    const printWindow = window.open('', '_blank');
    
    let content = `
        <!DOCTYPE html>
        <html>
        <head>
            <title>Purchase Request</title>
            <style>
                @page {
                    size: A4;
                    margin: 1cm;
                }
                body { 
                    font-family: Arial, sans-serif; 
                    margin: 0; 
                    padding: 20px;
                    font-size: 12px;
                    color: #000;
                }
                .header {
                    display: flex;
                    justify-content: space-between;
                    align-items: flex-start;
                    margin-bottom: 20px;
                }
                .company-info {
                    display: flex;
                    align-items: center;
                }
                .logo {
                    width: 60px;
                    height: 60px;
                    margin-right: 15px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                .logo img {
                    width: 100%;
                    height: 100%;
                    object-fit: contain;
                }
                .company-details h1 {
                    color: #dc3545;
                    font-size: 18px;
                    font-weight: bold;
                    margin: 0 0 5px 0;
                }
                .company-details p {
                    color: #000;
                    font-size: 12px;
                    margin: 0;
                }
                .pr-number {
                    text-align: right;
                }
                .pr-number label {
                    color: #000;
                    font-weight: bold;
                    font-size: 14px;
                }
                .pr-number .pr-value {
                    background: #007bff;
                    color: white;
                    padding: 5px 10px;
                    border-radius: 3px;
                    font-weight: bold;
                    font-size: 16px;
                    display: inline-block;
                    margin-top: 5px;
                }
                .separator {
                    border-bottom: 2px solid #000;
                    margin: 20px 0;
                }
                .title {
                    text-align: center;
                    color: #007bff;
                    font-size: 24px;
                    font-weight: bold;
                    margin: 20px 0;
                }
                .details-container {
                    display: flex;
                    gap: 20px;
                    margin-bottom: 30px;
                }
                .detail-box {
                    flex: 1;
                    background: #e3f2fd;
                    border: 2px solid #007bff;
                    padding: 15px;
                    border-radius: 5px;
                }
                .detail-item {
                    margin-bottom: 8px;
                    display: flex;
                    align-items: center;
                }
                .detail-label {
                    font-weight: bold;
                    color: #000;
                    min-width: 100px;
                }
                .detail-value {
                    font-weight: bold;
                    color: #000;
                    margin-left: 10px;
                }
                table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 20px;
                }
                th {
                    background: #e3f2fd;
                    border: 1px solid #000;
                    padding: 8px;
                    font-weight: bold;
                    color: #000;
                    text-align: center;
                }
                td {
                    border: 1px solid #000;
                    padding: 8px;
                    color: #000;
                }
                .text-center { text-align: center; }
                .text-right { text-align: right; }
                .text-left { text-align: left; }
                .total-section {
                    text-align: right;
                    margin-top: 20px;
                    font-size: 14px;
                    font-weight: bold;
                }
                @media print {
                    body { margin: 0; }
                    .no-print { display: none; }
                }
            </style>
        </head>
        <body>
    `;
    
    data.forEach((request, index) => {
        if (index > 0) {
            content += '<div style="page-break-before: always;"></div>';
        }
        
        content += `
            <div class="header">
                <div class="company-info">
                    <div class="logo">
                        <img src="../assets/img/PJP logo.png" alt="PJP Logo">
                    </div>
                    <div class="company-details">
                        <h1>PT Pengembangan Jaya Papua</h1>
                        <p>Jl Cendrawasih SP 3<br>Timika - Papua</p>
                    </div>
                </div>
                <div class="pr-number">
                    <label>PR No</label>
                    <div class="pr-value">${request.prNumber}</div>
                </div>
            </div>
            
            <div class="separator"></div>
            
            <div class="title">PURCHASE REQUEST</div>
            
            <div class="details-container">
                <div class="detail-box">
                    <div class="detail-item">
                        <span class="detail-label">Note :</span>
                        <span class="detail-value">${request.titleNote || ''}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Issued for :</span>
                        <span class="detail-value">${request.issuedFor || ''}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Location :</span>
                        <span class="detail-value">${request.location || 'SP-3'}</span>
                    </div>
                </div>
                <div class="detail-box">
                    <div class="detail-item">
                        <span class="detail-label">Date :</span>
                        <span class="detail-value">${request.date || request.prDate || ''}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Delivery Date :</span>
                        <span class="detail-value">${request.deliveryDate || ''}</span>
                    </div>
                </div>
            </div>
            
            <table>
                <thead>
                    <tr>
                        <th style="width: 8%;">No.</th>
                        <th style="width: 40%;">PRODUCT DESCRIPTION</th>
                        <th style="width: 10%;">QTY</th>
                        <th style="width: 10%;">UoM</th>
                        <th style="width: 16%;">Price</th>
                        <th style="width: 16%;">Total Price</th>
                    </tr>
                </thead>
                <tbody>
        `;
        
        request.items.forEach((item, itemIndex) => {
            content += `
                <tr>
                    <td class="text-center">${itemIndex + 1}</td>
                    <td class="text-left">${item.stockName}</td>
                    <td class="text-center">${formatNumber(item.quantity)}</td>
                    <td class="text-center">${item.unit}</td>
                    <td class="text-right">Rp ${formatNumber(item.price)}</td>
                    <td class="text-right">Rp ${formatNumber(item.total)}</td>
                </tr>
            `;
        });
        
        // Add empty rows to match the design
        for (let i = request.items.length; i < 10; i++) {
            content += `
                <tr>
                    <td class="text-center">${i + 1}</td>
                    <td class="text-left"></td>
                    <td class="text-center"></td>
                    <td class="text-center"></td>
                    <td class="text-right"></td>
                    <td class="text-right"></td>
                </tr>
            `;
        }
        
        // Add total row
        const grandTotal = request.grandTotal || request.items.reduce((sum, item) => sum + (parseFloat(item.total) || 0), 0);
        content += `
                </tbody>
                <tfoot>
                    <tr style="background-color: #f8f9fa; font-weight: bold;">
                        <td colspan="5" class="text-right" style="text-align: right; padding: 10px;">Total :</td>
                        <td class="text-right" style="padding: 10px;">Rp ${formatNumber(grandTotal)}</td>
                    </tr>
                </tfoot>
            </table>
        `;
    });
    
    content += `
        </body>
        </html>
    `;
    
    printWindow.document.write(content);
    printWindow.document.close();
    
    // Wait for content to load, then trigger print
    printWindow.onload = function() {
        printWindow.print();
        printWindow.close();
    };
}

/* function downloadExcel(data) {
    // Create Excel content with proper formatting
    let excelContent = `
        <html xmlns:o="urn:schemas-microsoft-com:office:office" 
              xmlns:x="urn:schemas-microsoft-com:office:excel" 
              xmlns="http://www.w3.org/TR/REC-html40">
        <head>
            <meta charset="utf-8">
            <!--[if gte mso 9]>
            <xml>
                <x:ExcelWorkbook>
                    <x:ExcelWorksheets>
                        <x:ExcelWorksheet>
                            <x:Name>Purchase Request</x:Name>
                            <x:WorksheetOptions>
                                <x:DefaultRowHeight>285</x:DefaultRowHeight>
                            </x:WorksheetOptions>
                        </x:ExcelWorksheet>
                    </x:ExcelWorksheets>
                </x:ExcelWorkbook>
            </xml>
            <![endif]-->
            <style>
                body { 
                    font-family: Arial, sans-serif; 
                    font-size: 12px; 
                    color: #000;
                    margin: 0;
                    padding: 20px;
                }
                .header {
                    display: flex;
                    justify-content: space-between;
                    align-items: flex-start;
                    margin-bottom: 20px;
                }
                .company-info {
                    display: flex;
                    align-items: center;
                }
                .logo {
                    width: 60px;
                    height: 60px;
                    margin-right: 15px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                .logo img {
                    width: 100%;
                    height: 100%;
                    object-fit: contain;
                }
                .company-details {
                    flex: 1;
                }
                .company-details h1 {
                    color: #dc3545;
                    font-size: 18px;
                    font-weight: bold;
                    margin: 0 0 5px 0;
                }
                .company-details p {
                    color: #000;
                    font-size: 12px;
                    margin: 0;
                    line-height: 1.4;
                }
                .pr-number {
                    text-align: right;
                }
                .pr-number label {
                    color: #000;
                    font-weight: bold;
                    font-size: 14px;
                }
                .pr-number .pr-value {
                    background: #007bff;
                    color: white;
                    padding: 5px 10px;
                    border-radius: 3px;
                    font-weight: bold;
                    font-size: 16px;
                    display: inline-block;
                    margin-top: 5px;
                }
                .separator {
                    border-bottom: 2px solid #000;
                    margin: 20px 0;
                }
                .title {
                    text-align: center;
                    color: #007bff;
                    font-size: 24px;
                    font-weight: bold;
                    margin: 20px 0;
                }
                .details-container {
                    display: flex;
                    gap: 20px;
                    margin-bottom: 30px;
                }
                .detail-box {
                    flex: 1;
                    background: #e3f2fd;
                    border: 2px solid #007bff;
                    padding: 15px;
                    border-radius: 5px;
                }
                .detail-item {
                    margin-bottom: 8px;
                    display: flex;
                    align-items: center;
                }
                .detail-label {
                    font-weight: bold;
                    color: #000;
                    min-width: 100px;
                }
                .detail-value {
                    font-weight: bold;
                    color: #000;
                    margin-left: 10px;
                }
                table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 20px;
                }
                th {
                    background: #e3f2fd;
                    border: 1px solid #000;
                    padding: 8px;
                    font-weight: bold;
                    color: #000;
                    text-align: center;
                }
                td {
                    border: 1px solid #000;
                    padding: 8px;
                    color: #000;
                }
                .text-center { text-align: center; }
                .text-right { text-align: right; }
                .text-left { text-align: left; }
            </style>
        </head>
        <body>
    `;
    
    data.forEach((request, index) => {
            excelContent += `
            <div class="header">
                <div class="company-info">
                    <div class="logo">
                        <img src="../assets/img/PJP logo.png" alt="PJP Logo">
                    </div>
                    <div class="company-details">
                        <h1>PT Pengembangan Jaya Papua</h1>
                        <p>Jl Cendrawasih SP 3<br>Timika - Papua</p>
                    </div>
                </div>
                <div class="pr-number">
                    <label>PR No</label>
                    <div class="pr-value">${request.prNumber}</div>
                </div>
            </div>
            
            <div class="separator"></div>
            
            <div class="title">PURCHASE REQUEST</div>
            
            <div class="details-container">
                <div class="detail-box">
                    <div class="detail-item">
                        <span class="detail-label">Note :</span>
                        <span class="detail-value">${request.titleNote || ''}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Issued for :</span>
                        <span class="detail-value">${request.issuedFor || ''}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Location :</span>
                        <span class="detail-value">${request.location || 'SP-3'}</span>
                    </div>
                </div>
                <div class="detail-box">
                    <div class="detail-item">
                        <span class="detail-label">Date :</span>
                        <span class="detail-value">${request.date || request.prDate || ''}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Delivery Date :</span>
                        <span class="detail-value">${request.deliveryDate || ''}</span>
                    </div>
                </div>
            </div>
            
            <table>
                <thead>
                    <tr>
                        <th style="width: 8%;">No.</th>
                        <th style="width: 40%;">PRODUCT DESCRIPTION</th>
                        <th style="width: 10%;">QTY</th>
                        <th style="width: 10%;">UoM</th>
                        <th style="width: 16%;">Price</th>
                        <th style="width: 16%;">Total Price</th>
                    </tr>
                </thead>
                <tbody>
        `;
        
        request.items.forEach((item, itemIndex) => {
            excelContent += `
                <tr>
                    <td class="text-center">${itemIndex + 1}</td>
                    <td class="text-left">${item.stockName || '-'}</td>
                    <td class="text-center">${formatNumber(item.quantity || 0)}</td>
                    <td class="text-center">${item.unit || '-'}</td>
                    <td class="text-right">Rp ${formatNumber(item.price || 0)}</td>
                    <td class="text-right">Rp ${formatNumber(item.total || 0)}</td>
                </tr>
            `;
        });
        
        // Add empty rows to match the design (10 rows total)
        for (let i = request.items.length; i < 10; i++) {
            excelContent += `
                <tr>
                    <td class="text-center">${i + 1}</td>
                    <td class="text-left"></td>
                    <td class="text-center"></td>
                    <td class="text-center"></td>
                    <td class="text-right"></td>
                    <td class="text-right"></td>
                </tr>
            `;
        }
        
        // Add total row
        const grandTotal = request.grandTotal || request.items.reduce((sum, item) => sum + (parseFloat(item.total) || 0), 0);
        excelContent += `
                </tbody>
                <tfoot>
                    <tr style="background-color: #f8f9fa; font-weight: bold;">
                        <td colspan="5" class="text-right" style="text-align: right; padding: 10px; border: 1px solid #000;">Total :</td>
                        <td class="text-right" style="padding: 10px; border: 1px solid #000;">Rp ${formatNumber(grandTotal)}</td>
                    </tr>
                </tfoot>
            </table>
        `;
    });
    
    excelContent += `
        </body>
        </html>
    `;
    
    // Create blob and download
    const blob = new Blob([excelContent], { 
        type: 'application/vnd.ms-excel;charset=utf-8' 
    });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `Purchase_Request_${new Date().toISOString().split('T')[0]}.xls`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
} */
</script>

<?php
$GLOBALS['content'] = ob_get_clean();
require __DIR__ . '/../layout.php';
?>

