<?php
require_once __DIR__ . '/../auth.php';
require_login();
require_roles(['Admin']);
require_once __DIR__ . '/../lib/pagination.php';

// Helper to resolve role name to role_id
function get_role_id(string $roleName): ?int {
    $row = query('SELECT id FROM roles WHERE name = ? LIMIT 1', [$roleName])->fetch();
    return $row ? (int)$row['id'] : null;
}

// Get pagination parameters
$paginationParams = get_pagination_params();
$page = $paginationParams['page'];
$perPage = $paginationParams['per_page'];

// Get total count
$totalUsers = (int) query('SELECT COUNT(*) AS c FROM users u WHERE u.is_active = 1')->fetch()['c'];

// Calculate pagination info
$paginationInfo = calculate_pagination($totalUsers, $page, $perPage);

// Fetch users from database with pagination
$users = query(
    'SELECT u.id, u.username, u.full_name, u.is_active, r.name AS role,
            (SELECT MAX(created_at) FROM activity_logs al WHERE al.user_id = u.id AND al.action = "login") AS last_login
     FROM users u
     LEFT JOIN roles r ON r.id = u.role_id
     WHERE u.is_active = 1
     ORDER BY u.id ASC
     LIMIT ? OFFSET ?',
    [$perPage, $paginationInfo['offset']]
)->fetchAll();

// Handle AJAX requests for user management
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    if ($_POST['action'] === 'add_user') {
        $username = trim($_POST['username'] ?? '');
        $fullName = trim($_POST['full_name'] ?? '');
        $roleName = trim($_POST['role'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        if ($username === '' || $fullName === '' || $roleName === '' || $password === '') {
            echo json_encode(['success' => false, 'message' => 'Missing fields']);
            exit;
        }
        // Check if user exists and is active
        $exists = query('SELECT id, is_active FROM users WHERE username = ? LIMIT 1', [$username])->fetch();
        if ($exists) {
            if ($exists['is_active'] == 1) {
                // User exists and is active
                echo json_encode(['success' => false, 'message' => 'Username already exists']);
                exit;
            } else {
                // User exists but is inactive (deleted)
                echo json_encode([
                    'success' => false, 
                    'message' => 'User sudah ada di database tapi sebelumnya dihapus. Apakah ingin mengaktifkan kembali?',
                    'inactive_user' => true,
                    'user_id' => (int)$exists['id']
                ]);
                exit;
            }
        }
        $roleId = get_role_id($roleName);
        if (!$roleId) {
            echo json_encode(['success' => false, 'message' => 'Invalid role']);
            exit;
        }
        $hash = password_hash($password, PASSWORD_BCRYPT);
        query('INSERT INTO users(username, full_name, password_hash, role_id, is_active, created_at) VALUES(?,?,?,?,1,?)', [
            $username, $fullName, $hash, $roleId, now()
        ]);
        $newId = db()->lastInsertId();
        $newUser = [
            'id' => (int)$newId,
            'username' => $username,
            'full_name' => $fullName,
            'role' => $roleName,
            'is_active' => true,
            'last_login' => '-' 
        ];
        echo json_encode(['success' => true, 'user' => $newUser]);
        exit;
    }
    
    if ($_POST['action'] === 'reactivate_user') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $username = trim($_POST['username'] ?? '');
        $fullName = trim($_POST['full_name'] ?? '');
        $roleName = trim($_POST['role'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        
        if (!$userId || $username === '' || $fullName === '' || $roleName === '' || $password === '') {
            echo json_encode(['success' => false, 'message' => 'Missing fields']);
            exit;
        }
        
        // Verify user exists and is inactive
        $user = query('SELECT id, is_active FROM users WHERE id = ? AND username = ? LIMIT 1', [$userId, $username])->fetch();
        if (!$user || $user['is_active'] == 1) {
            echo json_encode(['success' => false, 'message' => 'User not found or already active']);
            exit;
        }
        
        $roleId = get_role_id($roleName);
        if (!$roleId) {
            echo json_encode(['success' => false, 'message' => 'Invalid role']);
            exit;
        }
        
        // Update user: reactivate, update info, and set new password
        $hash = password_hash($password, PASSWORD_BCRYPT);
        query('UPDATE users SET full_name = ?, role_id = ?, password_hash = ?, is_active = 1 WHERE id = ?', [
            $fullName, $roleId, $hash, $userId
        ]);
        
        $reactivatedUser = [
            'id' => $userId,
            'username' => $username,
            'full_name' => $fullName,
            'role' => $roleName,
            'is_active' => true,
            'last_login' => '-' 
        ];
        echo json_encode(['success' => true, 'user' => $reactivatedUser]);
        exit;
    }
    
    if ($_POST['action'] === 'update_user') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $username = trim($_POST['username'] ?? '');
        $fullName = trim($_POST['full_name'] ?? '');
        $roleName = trim($_POST['role'] ?? '');
        $status = ($_POST['status'] ?? '1') === '1' ? 1 : 0;
        $newPassword = trim($_POST['new_password'] ?? '');
        if (!$userId || $username === '' || $fullName === '' || $roleName === '') {
            echo json_encode(['success' => false, 'message' => 'Missing fields']);
            exit;
        }
        // Unique username check (exclude current user)
        $exists = query('SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1', [$username, $userId])->fetch();
        if ($exists) {
            echo json_encode(['success' => false, 'message' => 'Username already exists']);
            exit;
        }
        $roleId = get_role_id($roleName);
        if (!$roleId) {
            echo json_encode(['success' => false, 'message' => 'Invalid role']);
            exit;
        }
        // Update password if provided
        if ($newPassword !== '') {
            $hash = password_hash($newPassword, PASSWORD_BCRYPT);
            query('UPDATE users SET username = ?, full_name = ?, role_id = ?, is_active = ?, password_hash = ? WHERE id = ?', [
                $username, $fullName, $roleId, $status, $hash, $userId
            ]);
        } else {
            query('UPDATE users SET username = ?, full_name = ?, role_id = ?, is_active = ? WHERE id = ?', [
                $username, $fullName, $roleId, $status, $userId
            ]);
        }
        echo json_encode(['success' => true]);
        exit;
    }
    
    if ($_POST['action'] === 'delete_user') {
        $userId = (int)($_POST['user_id'] ?? 0);
        if (!$userId) {
            echo json_encode(['success' => false, 'message' => 'Invalid user']);
            exit;
        }
        try {
            // Always soft-delete for safety
            query('UPDATE users SET is_active = 0 WHERE id = ?', [$userId]);
            echo json_encode(['success' => true, 'soft' => true]);
            exit;
        } catch (Throwable $e) {
            echo json_encode(['success' => false, 'message' => 'Unable to deactivate user']);
            exit;
        }
    }
}

ob_start();
?>
<div class="card border-0 shadow-sm">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="mb-0 fw-bold">User Management</h5>
      <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
        <i class="bi bi-plus-circle me-1"></i>Add User
      </button>
    </div>
    
    <div class="table-responsive">
      <table class="table table-striped">
        <thead class="table-primary">
          <tr>
            <th>ID</th>
            <th>Username</th>
            <th>Full Name</th>
            <th>Role</th>
            <th>Status</th>
            <th>Last Login</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $user): ?>
          <tr data-user-id="<?= $user['id'] ?>">
            <td><?= $user['id'] ?></td>
            <td class="fw-bold"><?= htmlspecialchars($user['username']) ?></td>
            <td><?= htmlspecialchars($user['full_name']) ?></td>
            <td><span class="badge bg-info"><?= htmlspecialchars($user['role']) ?></span></td>
            <td>
              <?php if ($user['is_active']): ?>
                <span class="badge bg-success">Active</span>
              <?php else: ?>
                <span class="badge bg-danger">Inactive</span>
              <?php endif; ?>
            </td>
            <td><?= $user['last_login'] ?></td>
            <td>
              <div class="btn-group" role="group">
                <button class="btn btn-sm btn-outline-primary" title="Edit" onclick="editUser(<?= $user['id'] ?>)">
                  <i class="bi bi-pencil"></i>
                </button>
                <button class="btn btn-sm btn-outline-danger" title="Delete" onclick="deleteUser(<?= $user['id'] ?>)">
                  <i class="bi bi-trash"></i>
                </button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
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

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="addUserModalLabel">Add New User</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form>
          <div class="mb-3">
            <label for="username" class="form-label">Username</label>
            <input type="text" class="form-control" id="username" required>
          </div>
          <div class="mb-3">
            <label for="fullName" class="form-label">Full Name</label>
            <input type="text" class="form-control" id="fullName" required>
          </div>
          <div class="mb-3">
            <label for="role" class="form-label">Role</label>
            <select class="form-select" id="role" required>
              <option value="">Select Role</option>
              <option value="Admin">Admin</option>
              <option value="Storage">Storage</option>
              <option value="Finance">Finance</option>
              <option value="Manager">Manager</option>
            </select>
          </div>
          <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <input type="password" class="form-control" id="password" required>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" onclick="addUser()">Add User</button>
      </div>
    </div>
  </div>
</div>

<!-- Edit User Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1" aria-labelledby="editUserModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="editUserModalLabel">Edit User</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form id="editUserForm">
          <input type="hidden" id="editUserId">
          <div class="mb-3">
            <label for="editUsername" class="form-label">Username</label>
            <input type="text" class="form-control" id="editUsername" required>
          </div>
          <div class="mb-3">
            <label for="editFullName" class="form-label">Full Name</label>
            <input type="text" class="form-control" id="editFullName" required>
          </div>
          <div class="mb-3">
            <label for="editRole" class="form-label">Role</label>
            <select class="form-select" id="editRole" required>
              <option value="">Select Role</option>
              <option value="Admin">Admin</option>
              <option value="Storage">Storage</option>
              <option value="Finance">Finance</option>
              <option value="Manager">Manager</option>
            </select>
          </div>
          <div class="mb-3">
            <label for="editPassword" class="form-label">New Password (leave blank to keep current)</label>
            <input type="password" class="form-control" id="editPassword">
          </div>
          <div class="mb-3">
            <label for="editStatus" class="form-label">Status</label>
            <select class="form-select" id="editStatus">
              <option value="1">Active</option>
              <option value="0">Inactive</option>
            </select>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" onclick="updateUser()">Update User</button>
      </div>
    </div>
  </div>
</div>

<!-- Reactivate User Confirmation Modal -->
<div class="modal fade" id="reactivateUserModal" tabindex="-1" aria-labelledby="reactivateUserModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header bg-warning">
        <h5 class="modal-title" id="reactivateUserModalLabel">
          <i class="bi bi-exclamation-triangle me-2"></i>User Sudah Ada
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-warning">
          <i class="bi bi-info-circle me-2"></i>
          <strong>User sudah ada di database tapi sebelumnya dihapus. Apakah ingin mengaktifkan kembali?</strong>
        </div>
        <p class="mb-0">User akan diaktifkan kembali dengan informasi yang baru diinput.</p>
        <input type="hidden" id="reactivateUserId">
        <input type="hidden" id="reactivateUsername">
        <input type="hidden" id="reactivateFullName">
        <input type="hidden" id="reactivateRole">
        <input type="hidden" id="reactivatePassword">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-primary" onclick="confirmReactivateUser()">
          <i class="bi bi-check-circle me-2"></i>Aktifkan Kembali
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteUserModal" tabindex="-1" aria-labelledby="deleteUserModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="deleteUserModalLabel">Confirm Delete</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p>Are you sure you want to delete this user?</p>
        <p class="text-muted">This action cannot be undone.</p>
        <input type="hidden" id="deleteUserId">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger" onclick="confirmDeleteUser()">Delete User</button>
      </div>
    </div>
  </div>
</div>

<script>
// User management functions
function addUser() {
    const username = document.getElementById('username').value;
    const fullName = document.getElementById('fullName').value;
    const role = document.getElementById('role').value;
    const password = document.getElementById('password').value;
    
    if (!username || !fullName || !role || !password) {
        alert('Please fill in all required fields');
        return;
    }
    
    // Make AJAX request to add user
    const formData = new FormData();
    formData.append('action', 'add_user');
    formData.append('username', username);
    formData.append('full_name', fullName);
    formData.append('role', role);
    formData.append('password', password);
    
    fetch('', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Add new user to table
            addUserToTable(data.user);
            alert('User added successfully!');
            document.getElementById('addUserModal').querySelector('.btn-close').click();
            document.getElementById('addUserModal').querySelector('form').reset();
        } else if (data.inactive_user) {
            // User exists but is inactive - show reactivation modal
            document.getElementById('reactivateUserId').value = data.user_id;
            document.getElementById('reactivateUsername').value = username;
            document.getElementById('reactivateFullName').value = fullName;
            document.getElementById('reactivateRole').value = role;
            document.getElementById('reactivatePassword').value = password;
            
            const reactivateModal = new bootstrap.Modal(document.getElementById('reactivateUserModal'));
            reactivateModal.show();
        } else {
            alert('Error: ' + (data.message || 'Failed to add user'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Error adding user');
    });
}

function confirmReactivateUser() {
    const userId = document.getElementById('reactivateUserId').value;
    const username = document.getElementById('reactivateUsername').value;
    const fullName = document.getElementById('reactivateFullName').value;
    const role = document.getElementById('reactivateRole').value;
    const password = document.getElementById('reactivatePassword').value;
    
    // Make AJAX request to reactivate user
    const formData = new FormData();
    formData.append('action', 'reactivate_user');
    formData.append('user_id', userId);
    formData.append('username', username);
    formData.append('full_name', fullName);
    formData.append('role', role);
    formData.append('password', password);
    
    fetch('', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Add reactivated user to table
            addUserToTable(data.user);
            alert('User berhasil diaktifkan kembali!');
            document.getElementById('reactivateUserModal').querySelector('.btn-close').click();
            document.getElementById('addUserModal').querySelector('.btn-close').click();
            document.getElementById('addUserModal').querySelector('form').reset();
        } else {
            alert('Error: ' + (data.message || 'Failed to reactivate user'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Error reactivating user');
    });
}

function editUser(userId) {
    // Find user data from table
    const row = document.querySelector(`tr[data-user-id="${userId}"]`);
    if (row) {
        const username = row.cells[1].textContent;
        const fullName = row.cells[2].textContent;
        const role = row.cells[3].querySelector('.badge').textContent;
        const isActive = row.cells[4].querySelector('.badge').classList.contains('bg-success');
        
        document.getElementById('editUserId').value = userId;
        document.getElementById('editUsername').value = username;
        document.getElementById('editFullName').value = fullName;
        document.getElementById('editRole').value = role;
        document.getElementById('editStatus').value = isActive ? '1' : '0';
        // Clear password field when opening edit modal
        document.getElementById('editPassword').value = '';
        
        const editModal = new bootstrap.Modal(document.getElementById('editUserModal'));
        editModal.show();
    }
}

function updateUser() {
    const userId = document.getElementById('editUserId').value;
    const username = document.getElementById('editUsername').value;
    const fullName = document.getElementById('editFullName').value;
    const role = document.getElementById('editRole').value;
    const status = document.getElementById('editStatus').value;
    const newPassword = document.getElementById('editPassword').value;
    
    if (!username || !fullName || !role) {
        alert('Please fill in all required fields');
        return;
    }
    
    // Make AJAX request to update user
    const formData = new FormData();
    formData.append('action', 'update_user');
    formData.append('user_id', userId);
    formData.append('username', username);
    formData.append('full_name', fullName);
    formData.append('role', role);
    formData.append('status', status);
    if (newPassword) {
        formData.append('new_password', newPassword);
    }
    
    fetch('', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Update user in table
            updateUserInTable(userId, username, fullName, role, status);
            alert('User updated successfully!');
            document.getElementById('editUserModal').querySelector('.btn-close').click();
            // Clear password field after successful update
            document.getElementById('editPassword').value = '';
        } else {
            alert('Error: ' + (data.message || 'Failed to update user'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Error updating user');
    });
}

function deleteUser(userId) {
    document.getElementById('deleteUserId').value = userId;
    const deleteModal = new bootstrap.Modal(document.getElementById('deleteUserModal'));
    deleteModal.show();
}

function confirmDeleteUser() {
    const userId = document.getElementById('deleteUserId').value;
    
    // Make AJAX request to delete user
    const formData = new FormData();
    formData.append('action', 'delete_user');
    formData.append('user_id', userId);
    
    fetch('', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Remove user from table
            removeUserFromTable(userId);
            alert('User deleted successfully!');
            document.getElementById('deleteUserModal').querySelector('.btn-close').click();
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Error deleting user');
    });
}

// Helper functions to update table
function addUserToTable(user) {
    const tbody = document.querySelector('tbody');
    const newRow = document.createElement('tr');
    newRow.setAttribute('data-user-id', user.id);
    newRow.innerHTML = `
        <td>${user.id}</td>
        <td class="fw-bold">${user.username}</td>
        <td>${user.full_name}</td>
        <td><span class="badge bg-info">${user.role}</span></td>
        <td>
            <span class="badge ${user.is_active ? 'bg-success' : 'bg-danger'}">${user.is_active ? 'Active' : 'Inactive'}</span>
        </td>
        <td>${user.last_login}</td>
        <td>
            <div class="btn-group" role="group">
                <button class="btn btn-sm btn-outline-primary" title="Edit" onclick="editUser(${user.id})">
                    <i class="bi bi-pencil"></i>
                </button>
                <button class="btn btn-sm btn-outline-danger" title="Delete" onclick="deleteUser(${user.id})">
                    <i class="bi bi-trash"></i>
                </button>
            </div>
        </td>
    `;
    tbody.appendChild(newRow);
}

function updateUserInTable(userId, username, fullName, role, status) {
    const row = document.querySelector(`tr[data-user-id="${userId}"]`);
    if (row) {
        row.cells[1].textContent = username;
        row.cells[2].textContent = fullName;
        row.cells[3].querySelector('.badge').textContent = role;
        const statusBadge = row.cells[4].querySelector('.badge');
        if (status === '1') {
            statusBadge.className = 'badge bg-success';
            statusBadge.textContent = 'Active';
        } else {
            statusBadge.className = 'badge bg-danger';
            statusBadge.textContent = 'Inactive';
        }
    }
}

function removeUserFromTable(userId) {
    const row = document.querySelector(`tr[data-user-id="${userId}"]`);
    if (row) {
        row.remove();
    }
}
</script>
<?php
$GLOBALS['content'] = ob_get_clean();
require __DIR__ . '/../layout.php';
?>
