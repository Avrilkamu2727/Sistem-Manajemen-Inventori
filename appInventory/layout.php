<?php
require_once __DIR__ . '/auth.php';
$cfg = get_config();
$base = rtrim($cfg['app']['base_url'], '/');
$appName = $cfg['app']['name'];
$user = current_user();
$script = basename($_SERVER['SCRIPT_NAME'] ?? '');
$showSidebar = $user && !in_array($script, ['login.php']);

// Get current page for active menu highlighting
$currentPage = $_SERVER['REQUEST_URI'] ?? '';
$currentPage = str_replace($base, '', $currentPage);
$currentPage = ltrim($currentPage, '/');
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($appName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?= $base ?>/static/app.css" rel="stylesheet">
</head>
<body>
  <!-- Fixed White Header -->
  <header class="bg-white border-bottom py-3" style="position: fixed; top: 0; left: 0; right: 0; z-index: 1050;">
    <div class="container-fluid d-flex align-items-center justify-content-between">
      <!-- Page Title -->
      <h4 class="mb-0 fw-bold text-dark">
        <?php
        $pageNames = [
          'index.php' => 'Dashboard',
          'admin/users.php' => 'User Management',
          'admin/logs.php' => 'Activity Logs',
          'notifications.php' => 'Notifications',
          'storage/stock.php' => 'Stock On Hand',
          'storage/products.php' => 'Product Data',
          'storage/inbound.php' => 'Incoming Goods',
          'storage/outbound.php' => 'Outgoing Goods',
          'storage/suppliers.php' => 'Supplier',
          'storage/purchase_request.php' => 'Purchase Request',
          'storage/receivingreport.php' => 'Receiving Report',
          'storage/expiring.php' => 'Expiring',
          'storage/reports.php' => 'Laporan Gudang',
          'finance/stock_on_hand.php' => 'Stock on Hand',
          'finance/incoming_goods.php' => 'Incoming Goods',
          'finance/outgoing_goods.php' => 'Outgoing Goods',
          'finance/suppliers_finance.php' => 'Supplier',
          'finance/payments.php' => 'Pembayaran',
          'finance/reports.php' => 'Financial Report',
          'finance/purchase_order.php' => 'Create Purchase Order',
          'finance/purchaseorder_records.php' => 'Purchase Order Records',
          'manager/stock.php' => 'Stock On Hand',
          'manager/po_approval.php' => 'PO Approval',
          'manager/reports.php' => 'Financial Report',
        ];
        $currentPageName = 'Dashboard';
        foreach ($pageNames as $page => $name) {
          if (strpos($currentPage, $page) !== false) {
            $currentPageName = $name;
            break;
          }
        }
        // Hide "Dashboard" header for admin users
        if ($user && strtolower($user['role']) === 'admin' && $currentPageName === 'Dashboard') {
          echo 'Admin Panel';
        } else {
          echo $currentPageName;
        }
        ?>
      </h4>
      
      <!-- Right Side - Notifications & Profile -->
      <div class="d-flex align-items-center gap-3">
        <?php if ($user): ?>
          <?php 
          // Check if user role should show notifications
          $showNotifications = in_array(strtolower($user['role'] ?? ''), ['storage', 'finance', 'manager']);
          ?>
          <?php if ($showNotifications): ?>
          <!-- Notification Bell -->
          <div class="position-relative">
            <i class="bi bi-bell fs-5 text-dark" style="cursor: pointer;" id="notificationBell" data-bs-toggle="dropdown" aria-expanded="false"></i>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="notificationBadge" style="font-size: 0.6rem; display: none;">
              0
            </span>
            <ul class="dropdown-menu dropdown-menu-end" id="notificationDropdown" style="min-width: 350px; max-height: 400px; overflow-y: auto;">
              <li><h6 class="dropdown-header">Notifikasi</h6></li>
              <li><div id="notificationList" class="px-3 py-2 text-center text-muted">
                <div class="spinner-border spinner-border-sm" role="status">
                  <span class="visually-hidden">Loading...</span>
                </div>
              </div></li>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item text-center text-primary" href="#" id="viewAllNotifications">Lihat Semua Notifikasi</a></li>
            </ul>
          </div>
          <?php endif; ?>
          
          <!-- Profile Section -->
          <div class="d-flex align-items-center gap-2" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#profileModal">
            <div class="bg-light border rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
              <i class="bi bi-person text-dark fs-5"></i>
            </div>
            <div>
              <div class="fw-bold text-dark"><?= htmlspecialchars($user['name'] ?: $user['username']) ?></div>
              <small class="text-muted"><?= htmlspecialchars($user['role']) ?></small>
            </div>
          </div>
        <?php else: ?>
          <a class="btn btn-primary btn-sm" href="<?= $base ?>/login.php">Login</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <?php if ($user && in_array(strtolower($user['role'] ?? ''), ['storage','finance','manager'])): ?>
  <!-- In-App Toast Notification Container (Storage & Finance only) -->
  <div id="toastContainer" class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1080;"></div>
  <?php endif; ?>

  <div class="d-flex" style="min-height: calc(100vh - 80px);">
    <?php if ($showSidebar): ?>
    <aside class="sidebar p-0 d-flex flex-column" style="width: 250px; height: calc(100vh - 80px); position: fixed; left: 0; top: 80px; z-index: 1000; overflow-y: auto; background-color: #4c5aff;">
        <!-- Department Header -->
        <div class="p-3 text-white">
          <h5 class="mb-0"><?= htmlspecialchars($user['role']) ?></h5>
        </div>
        <!-- Navigation Menu -->
        <div class="flex-grow-1">
          <div class="list-group list-group-flush">
                    <!-- Dashboard -->
                    <?php if ($user && !in_array(strtolower($user['role']), ['admin', 'manager'])): ?>
                    <a href="<?= $base ?>/index.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= ($currentPage === 'index.php' || $currentPage === '') ? 'fw-bold' : '' ?>" data-tooltip="Dashboard" style="background-color: #4c5aff;">
                      <i class="bi bi-speedometer2"></i> <span class="sidebar-text">Dashboard</span>
                    </a>
                    <?php endif; ?>
            
            
            
            <?php if ($user && (strtolower($user['role']) === 'admin')): ?>
              <!-- Admin Section -->
              <a href="<?= $base ?>/admin/users.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'admin/users.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="User Management" style="background-color: #4c5aff;">
                <i class="bi bi-people"></i> <span class="sidebar-text">User Management</span>
              </a>
              <a href="<?= $base ?>/admin/logs.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'admin/logs.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Activity Logs" style="background-color: #4c5aff;">
                <i class="bi bi-clock-history"></i> <span class="sidebar-text">Activity Logs</span>
              </a>
            <?php endif; ?>
            
            <?php if ($user && in_array(strtolower($user['role']), ['storage'])): ?>
              <!-- Storage Section -->
              <a href="<?= $base ?>/storage/stock.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'storage/stock.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Stock On Hand" style="background-color: #4c5aff;">
                <i class="bi bi-box"></i> <span class="sidebar-text">Stock On Hand</span>
              </a>
              <a href="<?= $base ?>/storage/inbound.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'storage/inbound.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Incoming Goods" style="background-color: #4c5aff;">
                <i class="bi bi-arrow-down-square"></i> <span class="sidebar-text">Incoming Goods</span>
              </a>
              <a href="<?= $base ?>/storage/outbound.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'storage/outbound.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Outgoing Goods" style="background-color: #4c5aff;">
                <i class="bi bi-arrow-up-square"></i> <span class="sidebar-text">Outgoing Goods</span>
              </a>
              <a href="<?= $base ?>/storage/suppliers.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'storage/suppliers.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Supplier" style="background-color: #4c5aff;">
                <i class="bi bi-truck"></i> <span class="sidebar-text">Supplier</span>
              </a>
              <a href="<?= $base ?>/storage/products.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'storage/products.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Product Data" style="background-color: #4c5aff;">
                <i class="bi bi-box-seam"></i> <span class="sidebar-text">Product Data</span>
              </a>
              <a href="<?= $base ?>/storage/purchase_request.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'storage/purchase_request.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Purchase Request" style="background-color: #4c5aff;">
                <i class="bi bi-clipboard-check"></i> <span class="sidebar-text">Purchase Request</span>
              </a>
              <a href="<?= $base ?>/storage/receivingreport.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'storage/receivingreport.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Pembayaran" style="background-color: #4c5aff;">
                <i class="bi bi-credit-card"></i> <span class="sidebar-text">Receiving Report</span>
              </a>

            <?php endif; ?>
            
            <?php if ($user && in_array(strtolower($user['role']), ['finance'])): ?>
              <!-- Finance Section -->
              <a href="<?= $base ?>/finance/stock_on_hand.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'finance/stock_on_hand.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Stock on Hand" style="background-color: #4c5aff;">
                <i class="bi bi-box-seam"></i> <span class="sidebar-text">Stock on Hand</span>
              </a>
              <a href="<?= $base ?>/finance/incoming_goods.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'finance/incoming_goods.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Incoming Goods" style="background-color: #4c5aff;">
                <i class="bi bi-clipboard-check"></i> <span class="sidebar-text">Incoming Goods</span>
              </a>
              <a href="<?= $base ?>/finance/outgoing_goods.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'finance/outgoing_goods.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Outgoing Goods" style="background-color: #4c5aff;">
                <i class="bi bi-clipboard-check"></i> <span class="sidebar-text">Outgoing Goods</span>
              </a>
              <a href="<?= $base ?>/finance/suppliers_finance.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'finance/suppliers_finance.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Supplier" style="background-color: #4c5aff;">
                <i class="bi bi-truck"></i> <span class="sidebar-text">Supplier</span>
              </a>
              <!-- Purchase Order Section -->
              <div class="list-group-item text-white border-0" style="background-color: #4c5aff;">
                <div class="d-flex align-items-center gap-2" onclick="toggleSubmenu('purchase-order-submenu')" style="cursor: pointer;">
                  <i class="bi bi-file-text"></i> 
                  <span class="sidebar-text">Purchase Order</span>
                </div>
                <div id="purchase-order-submenu" class="mt-2" style="display: none;">
                  <a href="<?= $base ?>/finance/purchase_order.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'finance/purchase_order.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Create Purchase Order" style="background-color: transparent; transition: background-color 0.2s ease;">
                    <i class="bi bi-plus-circle"></i> <span class="sidebar-text">Create Purchase Order</span>
                  </a>
                  <a href="<?= $base ?>/finance/purchaseorder_records.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'finance/purchaseorder_records.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Purchase Order Records" style="background-color: transparent; transition: background-color 0.2s ease;">
                    <i class="bi bi-file-earmark-text"></i> <span class="sidebar-text">Purchase Order Records</span>
                  </a>
                </div>
              </div>
              <a href="<?= $base ?>/finance/reports.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'finance/reports.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Financial Report" style="background-color: #4c5aff;">
                <i class="bi bi-graph-up"></i> <span class="sidebar-text">Financial Report</span>
              </a>
            <?php endif; ?>
            
            <?php if ($user && in_array(strtolower($user['role']), ['manager'])): ?>
              <!-- Manager Section -->
              <a href="<?= $base ?>/manager/stock.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'manager/stock.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Stock On Hand" style="background-color: #4c5aff;">
                <i class="bi bi-box-seam"></i> <span class="sidebar-text">Stock On Hand</span>
              </a>
              <a href="<?= $base ?>/manager/po_approval.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'manager/po_approval.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="PO Approval" style="background-color: #4c5aff;">
                <i class="bi bi-clipboard-check"></i> <span class="sidebar-text">PO Approval</span>
              </a>
              <a href="<?= $base ?>/manager/reports.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2 <?= strpos($currentPage, 'manager/reports.php') !== false ? 'fw-bold' : '' ?>" data-tooltip="Financial Report" style="background-color: #4c5aff;">
                <i class="bi bi-graph-up"></i> <span class="sidebar-text">Financial Report</span>
              </a>
            <?php endif; ?>
          </div>
        </div>
        
        <!-- Bottom Section - Setting & Logout -->
        <div class="mt-auto">
          <div class="list-group list-group-flush">
            <a href="<?= $base ?>/logout.php" class="list-group-item list-group-item-action text-white border-0 d-flex align-items-center gap-2" data-tooltip="Logout" style="background-color: #4c5aff;">
              <i class="bi bi-box-arrow-right"></i> <span class="sidebar-text">LogOut</span>
            </a>
          </div>
        </div>
    </aside>
    <?php endif; ?>
    
    <!-- Main Content Area -->
    <main class="<?= $showSidebar ? 'flex-grow-1 main-with-sidebar' : 'col-12' ?> bg-light" style="<?= $showSidebar ? 'min-width: 0;' : '' ?>">
      <div class="p-4">
        <?php if (isset($GLOBALS['flash'])): ?>
            <div class="alert alert-info"><?= htmlspecialchars($GLOBALS['flash']) ?></div>
        <?php endif; ?>
        <?php if (isset($GLOBALS['content'])): echo $GLOBALS['content']; endif; ?>
      </div>
    </main>
  </div>

  <!-- Footer -->
  <footer style="text-align:center; padding:10px; background-color:#f8f8f8; font-size:14px; color:#555;">
    © Klabat University | Kanaya and Avril
  </footer>


  <!-- Profile Modal -->
  <div class="modal fade" id="profileModal" tabindex="-1" aria-labelledby="profileModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header border-0 pb-0">
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body text-center">
          <div class="mb-3">
            <div class="text-muted small">Manage by PJP</div>
          </div>
          
          <div class="mb-3">
            <div class="rounded-circle d-flex align-items-center justify-content-center mx-auto" style="width: 80px; height: 80px; background-color: #4c5aff;">
              <i class="bi bi-person text-white" style="font-size: 2rem;"></i>
            </div>
          </div>
          
          <h5 class="mb-2">Hi, <?= htmlspecialchars($user['name'] ?: $user['username']) ?>!</h5>
          <div class="text-muted mb-4"><?= htmlspecialchars($user['role']) ?></div>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const sidebar = document.getElementById('sidebar');
      const sidebarToggle = document.getElementById('sidebarToggle');
      const sidebarCollapse = document.getElementById('sidebarCollapse');
      const mobileSidebarClose = document.getElementById('mobileSidebarClose');
      const mainContent = document.querySelector('.main-with-sidebar');
      
      // Mobile sidebar toggle
      if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function() {
          sidebar.classList.toggle('show');
          // Prevent body scroll when sidebar is open on mobile
          if (sidebar.classList.contains('show')) {
            document.body.style.overflow = 'hidden';
          } else {
            document.body.style.overflow = '';
          }
        });
      }
      
      // Mobile sidebar close button
      if (mobileSidebarClose) {
        mobileSidebarClose.addEventListener('click', function() {
          sidebar.classList.remove('show');
          document.body.style.overflow = '';
        });
      }
      
      // Desktop sidebar collapse/expand
      if (sidebarCollapse) {
        sidebarCollapse.addEventListener('click', function() {
          sidebar.classList.toggle('collapsed');
          // Save state to localStorage
          const isCollapsed = sidebar.classList.contains('collapsed');
          localStorage.setItem('sidebarCollapsed', isCollapsed);
        });
      }
      
      // Restore sidebar state from localStorage
      const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
      if (isCollapsed && window.innerWidth >= 992) {
        sidebar.classList.add('collapsed');
      }
      
      // Handle window resize
      window.addEventListener('resize', function() {
        if (window.innerWidth < 992) {
          // Mobile: remove collapsed state and restore body scroll
          sidebar.classList.remove('collapsed');
          document.body.style.overflow = '';
        } else {
          // Desktop: restore collapsed state if it was saved
          const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
          if (isCollapsed) {
            sidebar.classList.add('collapsed');
          } else {
            sidebar.classList.remove('collapsed');
          }
        }
      });
      
      // Close mobile sidebar when clicking outside
      document.addEventListener('click', function(e) {
        if (window.innerWidth < 992 && 
            sidebar.classList.contains('show') && 
            !sidebar.contains(e.target) && 
            !sidebarToggle.contains(e.target)) {
          sidebar.classList.remove('show');
          document.body.style.overflow = '';
        }
      });
      
      // Close mobile sidebar when clicking on menu items
      const menuItems = document.querySelectorAll('.sidebar .list-group-item');
      menuItems.forEach(function(item) {
        item.addEventListener('click', function() {
          if (window.innerWidth < 992) {
            sidebar.classList.remove('show');
            document.body.style.overflow = '';
          }
        });
      });
      
      // Handle escape key to close mobile sidebar
      document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && window.innerWidth < 992 && sidebar.classList.contains('show')) {
          sidebar.classList.remove('show');
          document.body.style.overflow = '';
        }
      });
    });
  </script>
  
  <style>
    /* Fixed Header Styles */
    body {
      padding-top: 80px;
    }
    
    /* Fixed Sidebar Styles */
    .sidebar {
      position: fixed !important;
      top: 80px;
      left: 0;
      height: calc(100vh - 80px) !important;
      z-index: 1000;
      overflow-y: auto;
      overflow-x: hidden;
      transition: width 0.3s ease, transform 0.3s ease;
      box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
    }
    
    /* Sidebar collapsed state */
    .sidebar.collapsed {
      width: 70px !important;
    }
    
    .sidebar.collapsed .sidebar-text {
      opacity: 0;
      visibility: hidden;
      width: 0;
      transition: all 0.3s ease;
    }
    
    .sidebar.collapsed .list-group-item {
      justify-content: flex-start;
      padding-left: 0.75rem;
      padding-right: 0.75rem;
      text-align: left;
    }
    
    .sidebar.collapsed .list-group-item i {
      margin-right: 0.5rem;
      font-size: 1.1rem;
    }
    
    .sidebar.collapsed .list-group-item {
      position: relative;
    }
    
    /* Purchase Order Submenu Hover Effect */
    #purchase-order-submenu .list-group-item:hover {
      background-color: rgba(255,255,255,0.1) !important;
    }
    
    .sidebar.collapsed .list-group-item:hover::after {
      content: attr(data-tooltip);
      position: absolute;
      left: 100%;
      top: 50%;
      transform: translateY(-50%);
      background: rgba(0, 0, 0, 0.8);
      color: white;
      padding: 0.5rem 0.75rem;
      border-radius: 0.25rem;
      font-size: 0.875rem;
      white-space: nowrap;
      z-index: 1001;
      margin-left: 0.5rem;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
    }
    
    /* Main content with sidebar */
    .main-with-sidebar {
      margin-left: 250px;
      min-height: calc(100vh - 80px);
      transition: margin-left 0.3s ease;
    }
    
    /* Footer with sidebar */
    footer {
      margin-left: 0;
      transition: margin-left 0.3s ease;
    }
    
    @media (min-width: 992px) {
      footer {
        margin-left: 250px;
      }
    }
    
    /* Responsive adjustments */
    @media (max-width: 991.98px) {
      .sidebar {
        transform: translateX(-100%);
        width: 280px !important;
        box-shadow: 2px 0 15px rgba(0, 0, 0, 0.2);
      }
      
      .sidebar.show {
        transform: translateX(0);
      }
      
      .main-with-sidebar {
        margin-left: 0;
        transition: margin-left 0.3s ease;
      }
      
      /* Mobile overlay */
      .sidebar.show::before {
        content: '';
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: -1;
      }
      
      /* Ensure header stays fixed on mobile */
      header {
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        z-index: 1050 !important;
      }
    }
    
    /* Tablet adjustments */
    @media (min-width: 768px) and (max-width: 991.98px) {
      .sidebar {
        width: 250px !important;
      }
    }
    
    /* Sidebar text transition */
    .sidebar-text {
      transition: all 0.3s ease;
      white-space: nowrap;
    }
    
    /* Hover effects for menu items */
    .list-group-item:hover {
      background-color: rgba(255, 255, 255, 0.1) !important;
      transform: translateX(2px);
      transition: all 0.2s ease;
    }
    
    /* Active menu item styling */
    .list-group-item.active {
      background-color: rgba(255, 255, 255, 0.2) !important;
      border-left: 3px solid #fff !important;
    }
    
    /* Submenu toggle functionality */
    function toggleSubmenu(submenuId) {
      const submenu = document.getElementById(submenuId);
      const chevron = document.getElementById(submenuId.replace('-submenu', '-chevron'));
      
      if (submenu.style.display === 'none' || !submenu.style.display) {
        submenu.style.display = 'block';
        chevron.classList.remove('bi-chevron-down');
        chevron.classList.add('bi-chevron-up');
      } else {
        submenu.style.display = 'none';
        chevron.classList.remove('bi-chevron-up');
        chevron.classList.add('bi-chevron-down');
      }
    }
    
    /* Custom scrollbar for sidebar */
    .sidebar::-webkit-scrollbar {
      width: 6px;
    }
    
    .sidebar::-webkit-scrollbar-track {
      background: rgba(255, 255, 255, 0.1);
    }
    
    .sidebar::-webkit-scrollbar-thumb {
      background: rgba(255, 255, 255, 0.3);
      border-radius: 3px;
    }
    
    .sidebar::-webkit-scrollbar-thumb:hover {
      background: rgba(255, 255, 255, 0.5);
    }
    
    /* Collapse button animation */
    #sidebarCollapse i {
      transition: transform 0.3s ease;
    }
    
    .sidebar.collapsed #sidebarCollapse i {
      transform: rotate(180deg);
    }
  </style>
  
  <script>
    /* Submenu toggle functionality */
    function toggleSubmenu(submenuId) {
      const submenu = document.getElementById(submenuId);
      
      if (submenu.style.display === 'none' || !submenu.style.display) {
        submenu.style.display = 'block';
      } else {
        submenu.style.display = 'none';
      }
    }
    
    /* Notification System */
    <?php if (isset($showNotifications) && $showNotifications): ?>
    let notificationInterval;
    const toastShownKey = 'pjp_shown_toast_keys';
    const seenNotifKey = 'pjp_seen_notifs';
    function getShownToastKeys() {
      try { return JSON.parse(sessionStorage.getItem(toastShownKey) || '[]'); } catch (_) { return []; }
    }
    function setShownToastKeys(keys) {
      try { sessionStorage.setItem(toastShownKey, JSON.stringify(keys.slice(-50))); } catch (_) {}
    }
    function getSeenNotifKeys() {
      try { return JSON.parse(sessionStorage.getItem(seenNotifKey) || '[]'); } catch (_) { return []; }
    }
    function setSeenNotifKeys(keys) {
      try { sessionStorage.setItem(seenNotifKey, JSON.stringify(keys.slice(-200))); } catch (_) {}
    }
    function buildToast(notif) {
      const container = document.getElementById('toastContainer');
      if (!container) return;
      const bg = notif.type === 'danger' ? 'bg-danger text-white' : (notif.type === 'warning' ? 'bg-warning text-dark' : 'bg-info text-dark');
      const icon = notif.icon ? `bi-${notif.icon}` : 'bi-info-circle';
      const toast = document.createElement('div');
      toast.className = 'toast align-items-center show border-0 shadow';
      toast.setAttribute('role','alert');
      toast.setAttribute('aria-live','assertive');
      toast.setAttribute('aria-atomic','true');
      toast.innerHTML = `
        <div class="toast-header ${bg}">
          <i class="bi ${icon} me-2"></i>
          <strong class="me-auto">${notif.title || 'Notification'}</strong>
          <small>Just now</small>
          <button type="button" class="btn-close ms-2" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
        <div class="toast-body">
          ${notif.message || ''}
          ${notif.link ? `<div class=\"mt-2 pt-2 border-top\"><a href=\"${notif.link}\" class=\"btn btn-sm btn-primary\">View</a></div>` : ''}
        </div>`;
      container.appendChild(toast);
      const t = new bootstrap.Toast(toast, { delay: 6000 });
      t.show();
      toast.addEventListener('hidden.bs.toast', () => toast.remove());
    }
    
    async function loadNotifications() {
      try {
        const response = await fetch('<?= $base ?>/notifications.php?ajax=1');
        const data = await response.json();
        
        if (data.ok) {
          const notifications = data.notifications || [];
          const count = data.count || 0;
          const badge = document.getElementById('notificationBadge');
          const list = document.getElementById('notificationList');
          
          // Update badge (unseen only)
          const seen = new Set(getSeenNotifKeys());
          const notifKey = (n) => `${n.type}|${n.title}|${n.message}`;
          const unseenCount = (notifications || []).filter(n => !seen.has(notifKey(n))).length;
          if (unseenCount > 0) {
            badge.textContent = unseenCount > 99 ? '99+' : unseenCount;
            badge.style.display = 'block';
          } else {
            badge.style.display = 'none';
          }
          
          // Update notification list
          if (notifications.length === 0) {
            list.innerHTML = '<div class="text-center py-2 text-muted"><small>Tidak ada notifikasi</small></div>';
          } else {
            let html = '';
            notifications.forEach(notif => {
              const typeClass = notif.type === 'danger' ? 'text-danger' : notif.type === 'warning' ? 'text-warning' : 'text-info';
              const iconClass = `bi-${notif.icon}`;
              const key = `${notif.type}|${notif.title}|${notif.message}`;
              const itemSeen = seen.has(key);
              html += `
                <a href="${notif.link || '#'}" class="dropdown-item py-2 ${itemSeen ? 'opacity-75' : ''}" data-notif-key="${key}">
                  <div class="d-flex align-items-start">
                    <i class="bi ${iconClass} ${typeClass} me-2 mt-1"></i>
                    <div class="flex-grow-1">
                      <div class="fw-bold small ${typeClass}">${notif.title}</div>
                      <div class="small text-muted">${notif.message}</div>
                    </div>
                  </div>
                </a>
              `;
            });
            list.innerHTML = html;

            // Attach click handler to mark as seen per item
            list.querySelectorAll('a.dropdown-item').forEach(function(a){
              a.addEventListener('click', function(e){
                const key = this.getAttribute('data-notif-key');
                if (key) {
                  const keys = getSeenNotifKeys();
                  if (!keys.includes(key)) { keys.push(key); setSeenNotifKeys(keys); }
                }
              });
            });
          }

          // Show pop-up toasts for new notifications (danger/warning only)
          try {
            const keys = getShownToastKeys();
            const known = new Set(keys);
            const newlyShown = [];
            const isSummary = (n) => {
              if (!n || !n.title) return false;
              const t = String(n.title).toLowerCase();
              return t === 'stok habis' || t === 'stok menipis' || t === 'barang kadaluarsa' || t === 'akan kadaluarsa' || t === 'purchase request baru';
            };
            notifications
              .filter(n => n && (n.type === 'danger' || n.type === 'warning' || n.type === 'info'))
              .filter(isSummary)
              .forEach(n => {
                const key = `${n.type}|${n.title}|${n.message}|${n.link || ''}`;
                if (!known.has(key)) {
                  buildToast(n);
                  newlyShown.push(key);
                }
              });
            if (newlyShown.length) setShownToastKeys(keys.concat(newlyShown));
          } catch (e) { /* ignore */ }
        }
      } catch (error) {
        console.error('Error loading notifications:', error);
        const list = document.getElementById('notificationList');
        list.innerHTML = '<div class="text-center py-2 text-danger"><small>Gagal memuat notifikasi</small></div>';
      }
    }
    
    // Load notifications on page load
    document.addEventListener('DOMContentLoaded', function() {
      loadNotifications();
      
      // Auto-refresh notifications every 30 seconds
      notificationInterval = setInterval(loadNotifications, 30000);
      
      // Load notifications when dropdown is opened
      const notificationBell = document.getElementById('notificationBell');
      if (notificationBell) {
        notificationBell.addEventListener('click', function() {
          loadNotifications();
          // Mark all currently loaded as seen when opening dropdown
          const list = document.getElementById('notificationList');
          if (list) {
            const keys = getSeenNotifKeys();
            const current = new Set(keys);
            list.querySelectorAll('a.dropdown-item[data-notif-key]').forEach(function(a){
              const k = a.getAttribute('data-notif-key');
              if (k && !current.has(k)) { keys.push(k); }
            });
            setSeenNotifKeys(keys);
            // Hide badge immediately
            const badge = document.getElementById('notificationBadge');
            if (badge) badge.style.display = 'none';
          }
        });
      }
      
      // Handle "View All" link
      const viewAllLink = document.getElementById('viewAllNotifications');
      if (viewAllLink) {
        viewAllLink.addEventListener('click', function(e) {
          e.preventDefault();
          // Navigate to notifications list page (single file)
          window.location.href = '<?= $base ?>/notifications.php';
        });
      }
      
      // Refresh notifications when page gains focus
      document.addEventListener('visibilitychange', function() {
        if (!document.hidden) {
          loadNotifications();
        }
      });
    });
    
    // Cleanup interval on page unload
    window.addEventListener('beforeunload', function() {
      if (notificationInterval) {
        clearInterval(notificationInterval);
      }
    });
    <?php endif; ?>
  </script>
</body>
</html>

