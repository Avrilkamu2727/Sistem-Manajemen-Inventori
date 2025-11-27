<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Finance']);

$error = '';

if (isset($_GET['approve'])) {
    $id = (int)$_GET['approve'];
    try {
        query('UPDATE approvals SET status="approved", approved_by=?, approved_at=? WHERE id=?', [current_user()['id'], now(), $id]);
        log_activity(current_user()['id'], 'approval', 'Approve ID '.$id);
        header('Location: approvals.php'); exit;
    } catch (Throwable $e) { $error = $e->getMessage(); }
}
if (isset($_GET['reject'])) {
    $id = (int)$_GET['reject'];
    try {
        query('UPDATE approvals SET status="rejected", approved_by=?, approved_at=? WHERE id=?', [current_user()['id'], now(), $id]);
        log_activity(current_user()['id'], 'approval', 'Reject ID '.$id);
        header('Location: approvals.php'); exit;
    } catch (Throwable $e) { $error = $e->getMessage(); }
}

$rows = query('SELECT a.*, m.ref_no, m.type, m.qty, i.sku, i.name item_name FROM approvals a LEFT JOIN item_movements m ON m.id=a.movement_id LEFT JOIN items i ON i.id=m.item_id ORDER BY a.id DESC LIMIT 100')->fetchAll();

ob_start();
?>
<h5 class="mb-3">Approval Pengeluaran</h5>
<?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="card"><div class="card-body">
  <div class="table-responsive"><table class="table table-striped table-sm"><thead><tr><th>ID</th><th>Status</th><th>Ref</th><th>SKU</th><th>Nama</th><th>Jenis</th><th>Qty</th><th>Aksi</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
  <tr><td><?= (int)$r['id'] ?></td><td><?= htmlspecialchars($r['status']) ?></td><td><?= htmlspecialchars($r['ref_no']) ?></td><td><?= htmlspecialchars($r['sku']) ?></td><td><?= htmlspecialchars($r['item_name']) ?></td><td><?= htmlspecialchars($r['type']) ?></td><td><?= (int)$r['qty'] ?></td>
    <td class="form-actions">
      <?php if ($r['status']==='pending'): ?>
        <a class="btn btn-sm btn-success" href="approvals.php?approve=<?= (int)$r['id'] ?>">Setujui</a>
        <a class="btn btn-sm btn-danger" href="approvals.php?reject=<?= (int)$r['id'] ?>">Tolak</a>
      <?php else: ?>
        -
      <?php endif; ?>
    </td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</div></div>
<?php $GLOBALS['content']=ob_get_clean(); require __DIR__.'/../layout.php'; ?>

