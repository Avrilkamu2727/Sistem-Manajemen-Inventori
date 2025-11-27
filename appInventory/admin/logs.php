<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Admin']);
require_once __DIR__ . '/../lib/pagination.php';

// Simple logging system without external files
$logFile = __DIR__ . '/../logs/activity.log';

// Initialize logs array
$logs = [];

// Load existing logs from file
if (file_exists($logFile)) {
    $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $logEntry = json_decode($line, true);
        if ($logEntry) {
            $logs[] = $logEntry;
        }
    }
}

// Sort by created_at descending (newest first)
usort($logs, function($a, $b) {
    return strtotime($b['created_at']) - strtotime($a['created_at']);
});

// Get pagination parameters
$paginationParams = get_pagination_params();
$page = $paginationParams['page'];
$perPage = $paginationParams['per_page'];

// Calculate pagination info
$totalLogs = count($logs);
$paginationInfo = calculate_pagination($totalLogs, $page, $perPage);

// Paginate logs array
$paginatedLogs = paginate_array($logs, $page, $perPage);

// Handle clear logs request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'clear_logs') {
    if (file_exists($logFile)) {
        unlink($logFile);
    }
    $logs = [];
}

ob_start();
?>
<div class="card border-0 shadow-sm">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="mb-0 fw-bold">Activity Logs</h5>
      <button class="btn btn-danger btn-sm" onclick="clearLogs()">
        <i class="bi bi-trash me-1"></i>Clear Logs
      </button>
    </div>
    
    <div class="table-responsive">
      <table class="table table-striped">
        <thead class="table-primary">
          <tr>
            <th>User</th>
            <th>Action</th>
            <th>Details</th>
            <th>Timestamp</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($paginatedLogs)): ?>
          <tr>
            <td colspan="4" class="text-center text-muted py-4">
              <i class="bi bi-info-circle me-2"></i>No activity logs found
            </td>
          </tr>
          <?php else: ?>
          <?php foreach ($paginatedLogs as $log): ?>
          <tr>
            <td class="fw-bold"><?= htmlspecialchars($log['user']) ?></td>
            <td>
              <?php
              $badgeClass = 'bg-secondary';
              switch($log['action']) {
                  case 'login':
                      $badgeClass = 'bg-success';
                      break;
                  case 'logout':
                      $badgeClass = 'bg-warning';
                      break;
                  case 'login_failed':
                      $badgeClass = 'bg-danger';
                      break;
                  case 'add_user':
                  case 'update_user':
                  case 'delete_user':
                      $badgeClass = 'bg-primary';
                      break;
                  default:
                      $badgeClass = 'bg-info';
              }
              ?>
              <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($log['action']) ?></span>
            </td>
            <td><?= htmlspecialchars($log['details']) ?></td>
            <td><?= $log['created_at'] ?></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    
    <!-- Pagination -->
    <?php if ($paginationInfo['total_pages'] > 1): ?>
    <div class="card-footer">
      <?= render_pagination($paginationInfo, get_current_page_url()) ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<script>
function clearLogs() {
    if (confirm('Are you sure you want to clear all activity logs? This action cannot be undone.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = '<input type="hidden" name="action" value="clear_logs">';
        document.body.appendChild(form);
        form.submit();
    }
}
</script>
<?php
$GLOBALS['content'] = ob_get_clean();
require __DIR__ . '/../layout.php';
?>
