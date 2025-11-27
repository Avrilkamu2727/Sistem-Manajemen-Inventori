<?php
require_once __DIR__ . '/auth.php';
require_login();

$cfg = get_config();
$base = rtrim($cfg['app']['base_url'], '/');

// AJAX endpoint untuk mendapatkan notifikasi
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');
    
    try {
        $notifications = [];
        $totalCount = 0;
        
        // Check user role
        $user = current_user();
        $userRole = strtolower($user['role'] ?? '');
        
        // Only show notifications for Storage, Finance, and Manager roles
        if (!in_array($userRole, ['storage', 'finance', 'manager'])) {
            echo json_encode(['ok' => true, 'notifications' => [], 'count' => 0]);
            exit;
        }
        
        // 1. Low Stock Notifications
        $lowStockItems = query(
            'SELECT i.id, i.sku, i.name, i.unit, i.stock_min,
                    COALESCE(v.stock, 0) AS stock
             FROM items i
             LEFT JOIN v_item_stock v ON v.item_id = i.id
             WHERE COALESCE(v.stock, 0) <= i.stock_min AND i.stock_min > 0
             ORDER BY v.stock ASC, i.name ASC
             LIMIT 10'
        )->fetchAll();
        
        $outOfStockCount = 0;
        $lowStockCount = 0;
        
        foreach ($lowStockItems as $item) {
            $stock = (float)$item['stock'];
            $minStock = (float)$item['stock_min'];
            
            if ($stock == 0) {
                $outOfStockCount++;
                $totalCount++;
            } elseif ($stock <= $minStock) {
                $lowStockCount++;
                $totalCount++;
            }
        }
        
        // Add summary notifications for low stock
        if ($outOfStockCount > 0) {
            $notifications[] = [
                'type' => 'danger',
                'icon' => 'exclamation-triangle-fill',
                'title' => 'Stok Habis',
                'message' => $outOfStockCount . ' barang dengan stok habis',
                'link' => $base . '/storage/stock.php',
                'timestamp' => date('Y-m-d H:i:s')
            ];
        }
        
        if ($lowStockCount > 0) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => 'exclamation-circle',
                'title' => 'Stok Menipis',
                'message' => $lowStockCount . ' barang dengan stok di bawah minimum',
                'link' => $base . '/storage/stock.php',
                'timestamp' => date('Y-m-d H:i:s')
            ];
        }
        
        // Add top 3 low stock items as individual notifications
        $topLowStock = array_slice($lowStockItems, 0, 3);
        foreach ($topLowStock as $item) {
            $stock = (float)$item['stock'];
            $minStock = (float)$item['stock_min'];
            
            if ($stock == 0) {
                $notifications[] = [
                    'type' => 'danger',
                    'icon' => 'box',
                    'title' => 'Stok Habis: ' . htmlspecialchars($item['name']),
                    'message' => 'SKU: ' . htmlspecialchars($item['sku']) . ' - Stok: 0',
                    'link' => $base . '/storage/stock.php',
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            } elseif ($stock <= $minStock) {
                $notifications[] = [
                    'type' => 'warning',
                    'icon' => 'box-seam',
                    'title' => 'Stok Menipis: ' . htmlspecialchars($item['name']),
                    'message' => 'SKU: ' . htmlspecialchars($item['sku']) . ' - Stok: ' . number_format($stock, 0) . ' / Min: ' . number_format($minStock, 0),
                    'link' => $base . '/storage/stock.php',
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            }
        }
        
        // 2. Expired Items Notifications
        // Get expired items (days_left < 0)
        $expiredItems = query(
            'SELECT i.id, i.sku, i.name, i.unit, i.expire_at,
                    COALESCE(v.stock, 0) AS stock,
                    DATEDIFF(i.expire_at, CURDATE()) AS days_left
             FROM items i
             LEFT JOIN v_item_stock v ON v.item_id = i.id
             WHERE i.expire_at IS NOT NULL 
             AND DATEDIFF(i.expire_at, CURDATE()) < 0
             AND COALESCE(v.stock, 0) > 0
             ORDER BY days_left ASC, i.expire_at ASC
             LIMIT 10'
        )->fetchAll();
        
        // Get expiring soon items (0 <= days_left <= 7)
        $expiringSoonItems = query(
            'SELECT i.id, i.sku, i.name, i.unit, i.expire_at,
                    COALESCE(v.stock, 0) AS stock,
                    DATEDIFF(i.expire_at, CURDATE()) AS days_left
             FROM items i
             LEFT JOIN v_item_stock v ON v.item_id = i.id
             WHERE i.expire_at IS NOT NULL 
             AND DATEDIFF(i.expire_at, CURDATE()) >= 0
             AND DATEDIFF(i.expire_at, CURDATE()) <= 7
             AND COALESCE(v.stock, 0) > 0
             ORDER BY days_left ASC, i.expire_at ASC
             LIMIT 10'
        )->fetchAll();
        
        $expiredCount = count($expiredItems);
        $expiringSoonCount = count($expiringSoonItems);
        
        if ($expiredCount > 0) {
            $totalCount += $expiredCount;
        }
        if ($expiringSoonCount > 0) {
            $totalCount += $expiringSoonCount;
        }
        
        // Add summary notifications for expired items
        if ($expiredCount > 0) {
            $notifications[] = [
                'type' => 'danger',
                'icon' => 'exclamation-triangle-fill',
                'title' => 'Barang Kadaluarsa',
                'message' => $expiredCount . ' barang sudah kadaluarsa',
                'link' => $base . '/storage/expiring.php?within=expired',
                'timestamp' => date('Y-m-d H:i:s')
            ];
        }
        
        if ($expiringSoonCount > 0 && $expiredCount == 0) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => 'clock',
                'title' => 'Akan Kadaluarsa',
                'message' => $expiringSoonCount . ' barang akan kadaluarsa dalam 7 hari',
                'link' => $base . '/storage/expiring.php?within=7',
                'timestamp' => date('Y-m-d H:i:s')
            ];
        }
        
        // Add top 3 expired items as individual notifications
        $topExpired = array_slice($expiredItems, 0, 3);
        foreach ($topExpired as $item) {
            $daysLeft = (int)$item['days_left'];
            $stock = (float)$item['stock'];
            
            // All items in $expiredItems are already expired (days_left < 0)
            $notifications[] = [
                'type' => 'danger',
                'icon' => 'calendar-x',
                'title' => 'Kadaluarsa: ' . htmlspecialchars($item['name']),
                'message' => 'SKU: ' . htmlspecialchars($item['sku']) . ' - Kadaluarsa ' . abs($daysLeft) . ' hari yang lalu',
                'link' => $base . '/storage/expiring.php?within=expired',
                'timestamp' => date('Y-m-d H:i:s')
            ];
        }
        
        // Add top 3 expiring soon items as individual notifications
        $topExpiringSoon = array_slice($expiringSoonItems, 0, 3);
        foreach ($topExpiringSoon as $item) {
            $daysLeft = (int)$item['days_left'];
            $stock = (float)$item['stock'];
            
            // All items in $expiringSoonItems have 0 <= days_left <= 7
            if ($daysLeft <= 3) {
                $notifications[] = [
                    'type' => 'danger',
                    'icon' => 'calendar-check',
                    'title' => 'Akan Kadaluarsa: ' . htmlspecialchars($item['name']),
                    'message' => 'SKU: ' . htmlspecialchars($item['sku']) . ' - Akan kadaluarsa dalam ' . $daysLeft . ' hari',
                    'link' => $base . '/storage/expiring.php?within=' . max($daysLeft, 7),
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            } else {
                $notifications[] = [
                    'type' => 'warning',
                    'icon' => 'calendar-event',
                    'title' => 'Mendekati Kadaluarsa: ' . htmlspecialchars($item['name']),
                    'message' => 'SKU: ' . htmlspecialchars($item['sku']) . ' - Akan kadaluarsa dalam ' . $daysLeft . ' hari',
                    'link' => $base . '/storage/expiring.php?within=7',
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            }
        }
        
        // 3. Purchase Request Notifications (for Finance role only)
        if ($userRole === 'finance') {
            try {
                // Get new Purchase Requests (status = 'draft') created today or in the last 24 hours
                $newPRs = query(
                    'SELECT pr_no, pr_date, title_note, issued_for, created_at
                     FROM purchase_requests
                     WHERE status = "draft"
                     AND DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 1 DAY)
                     ORDER BY created_at DESC
                     LIMIT 10'
                )->fetchAll();
                
                $newPRCount = count($newPRs);
                
                // Add summary notification for new PRs
                if ($newPRCount > 0) {
                    $notifications[] = [
                        'type' => 'info',
                        'icon' => 'file-earmark-text',
                        'title' => 'Purchase Request Baru',
                        'message' => $newPRCount . ' Purchase Request baru dari Storage',
                        'link' => $base . '/finance/purchase_order.php',
                        'timestamp' => date('Y-m-d H:i:s')
                    ];
                    $totalCount += $newPRCount;
                }
                
                // Add top 3 new PRs as individual notifications
                $topNewPRs = array_slice($newPRs, 0, 3);
                foreach ($topNewPRs as $pr) {
                    $prDate = $pr['pr_date'] ? date('d/m/Y', strtotime($pr['pr_date'])) : '-';
                    $notifications[] = [
                        'type' => 'info',
                        'icon' => 'file-earmark-plus',
                        'title' => 'PR Baru: ' . htmlspecialchars($pr['pr_no']),
                        'message' => 'Tanggal: ' . $prDate . ($pr['title_note'] ? ' - ' . htmlspecialchars($pr['title_note']) : ''),
                        'link' => $base . '/finance/purchase_order.php',
                        'timestamp' => $pr['created_at'] ?? date('Y-m-d H:i:s')
                    ];
                }
            } catch (Throwable $e) {
                // Silently ignore if table doesn't exist or query fails
            }
        }
        
        // Sort notifications: expired first, then low stock, then expiring soon, then PRs
        usort($notifications, function($a, $b) {
            if ($a['type'] === 'danger' && $b['type'] !== 'danger') return -1;
            if ($a['type'] !== 'danger' && $b['type'] === 'danger') return 1;
            return 0;
        });
        
        echo json_encode([
            'ok' => true,
            'notifications' => array_slice($notifications, 0, 10), // Max 10 notifications
            'count' => $totalCount
        ]);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => $e->getMessage(), 'notifications' => [], 'count' => 0]);
        exit;
    }
}

// If not AJAX: render notifications list page (single-file view)
ob_start();
?>
<div class="card border-0 shadow-sm">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="mb-0 fw-bold">Daftar Notifikasi</h5>
      <div class="text-muted small">Terakhir diperbarui: <span id="updatedAt">-</span></div>
    </div>

    <div id="notifContainer">
      <div class="text-center py-4 text-muted">
        <div class="spinner-border spinner-border-sm" role="status"></div>
        <div class="small mt-2">Memuat notifikasi...</div>
      </div>
    </div>
  </div>
  <div class="card-footer bg-white d-flex justify-content-end gap-2">
    <button id="refreshBtn" class="btn btn-sm btn-outline-primary">Refresh</button>
  </div>
  </div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const container = document.getElementById('notifContainer');
  const updatedAt = document.getElementById('updatedAt');
  const refreshBtn = document.getElementById('refreshBtn');
  async function loadList() {
    container.innerHTML = '<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm" role="status"></div><div class="small mt-2">Memuat notifikasi...</div></div>';
    try {
      const res = await fetch('<?= $base ?>/notifications.php?ajax=1');
      const data = await res.json();
      updatedAt.textContent = new Date().toLocaleString('id-ID');
      if (!data.ok || !(data.notifications||[]).length) {
        container.innerHTML = '<div class="text-center py-4 text-muted">Tidak ada notifikasi.</div>';
        return;
      }
      const items = data.notifications;
      let html = '<div class="list-group list-group-flush">';
      items.forEach(n => {
        const typeClass = n.type === 'danger' ? 'text-danger' : (n.type === 'warning' ? 'text-warning' : 'text-info');
        const icon = n.icon ? 'bi-'+n.icon : 'bi-info-circle';
        html += `
          <a href="${n.link || '#'}" class="list-group-item list-group-item-action py-3">
            <div class="d-flex align-items-start">
              <i class="bi ${icon} ${typeClass} me-3"></i>
              <div class="flex-grow-1">
                <div class="fw-bold ${typeClass}">${n.title || 'Notifikasi'}</div>
                <div class="small text-muted">${n.message || ''}</div>
              </div>
            </div>
          </a>`;
      });
      html += '</div>';
      container.innerHTML = html;
    } catch (e) {
      container.innerHTML = '<div class="text-center py-4 text-danger">Gagal memuat notifikasi.</div>';
    }
  }
  refreshBtn.addEventListener('click', loadList);
  loadList();
});
</script>
<?php
$GLOBALS['content'] = ob_get_clean();
require __DIR__ . '/layout.php';
exit;

