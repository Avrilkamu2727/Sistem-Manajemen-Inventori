<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - App Inventory</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 20px;
        }
        
        .forgot-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            max-width: 400px;
            width: 100%;
            padding: 40px;
        }
        
        .forgot-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .forgot-header h2 {
            margin: 0 0 10px 0;
            font-size: 28px;
            font-weight: 700;
            color: #1f2937;
        }
        
        .forgot-header p {
            margin: 0;
            color: #6b7280;
            font-size: 16px;
        }
        
        .forgot-body {
            padding: 0;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-control {
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 12px 16px;
            font-size: 16px;
            transition: all 0.2s ease;
            width: 100%;
        }
        
        .form-control:focus {
            border-color: #4040FF;
            box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.1);
            outline: none;
        }
        
        .btn-continue {
            background: #4040FF;
            border: none;
            border-radius: 8px;
            padding: 12px 24px;
            font-weight: 600;
            font-size: 16px;
            color: white;
            width: 100%;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        
        .btn-continue:hover {
            background: #4040FF;
        }
        
        .alert {
            border-radius: 8px;
            border: none;
            margin-bottom: 20px;
        }
        
        .alert-danger {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #dc2626;
            padding: 12px;
        }
        
        @media (max-width: 480px) {
            .forgot-container {
                margin: 10px;
                padding: 30px 20px;
            }
        }
    </style>
</head>
<body>
    <div class="forgot-container">
        <?php
        $step = $_GET['step'] ?? '1';
        $email = $_POST['email'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $show_success = false;
        $errors = [];
        
        // Handle form submissions
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($step === '2') {
                // Reset password form submitted
                if (empty($new_password)) {
                    $errors[] = 'Password baru harus diisi';
                } elseif (strlen($new_password) < 6) {
                    $errors[] = 'Password minimal 6 karakter';
                } elseif ($new_password !== $confirm_password) {
                    $errors[] = 'Konfirmasi password tidak sama';
                } else {
                    $show_success = true;
                }
            } else {
                // Email form submitted
                if (empty($email)) {
                    $errors[] = 'Email harus diisi';
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Format email tidak valid';
                } else {
                    // Redirect to step 2 with email
                    header('Location: forgot_password.php?step=2&email=' . urlencode($email));
                    exit;
                }
            }
        }
        ?>
        
        <div class="forgot-header">
            <h2>Forgot Password</h2>
            <p>Enter your email address</p>
        </div>
        
        <div class="forgot-body">
            <?php if ($show_success): ?>
                <!-- Success message for password reset -->
                <div class="text-center">
                    <i class="bi bi-check-circle-fill icon-large text-success"></i>
                    <h4 class="text-success mb-3">Password Berhasil Diubah!</h4>
                    <div class="alert alert-success">
                        <i class="bi bi-shield-check"></i>
                        <strong>Password Anda telah berhasil diubah</strong><br>
                        Silakan login dengan password baru Anda.
                    </div>
                    <a href="login.php" class="btn btn-forgot">
                        <i class="bi bi-box-arrow-in-right"></i> Login Sekarang
                    </a>
                </div>
                
            <?php elseif ($step === '2'): ?>
                <!-- Step 2: Reset password form -->
                <div class="forgot-header">
                    <h2>New Password</h2>
                </div>
                
                <div class="alert alert-info" style="background: #d1fae5; border: 1px solid #a7f3d0; color: #065f46; padding: 12px; border-radius: 8px; margin-bottom: 20px;">
                    Please create a new password that you don't use on any other site.
                </div>
                
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?= htmlspecialchars($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <input type="hidden" name="step" value="2">
                    
                    <div class="form-group">
                        <input type="password" class="form-control" id="new_password" name="new_password" 
                               placeholder="Create new password" required minlength="6">
                    </div>
                    
                    <div class="form-group">
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                               placeholder="Confirm your password" required minlength="6">
                    </div>
                    
                    <button type="submit" class="btn-continue">
                        Change
                    </button>
                </form>
                
            <?php else: ?>
                <!-- Step 1: Email input form -->
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?= htmlspecialchars($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <div class="form-group">
                        <input type="email" class="form-control" id="email" name="email" 
                               placeholder="Enter email address" required value="<?= htmlspecialchars($email) ?>">
                    </div>
                    
                    <button type="submit" class="btn-continue">
                        Continue
                    </button>
                </form>
                
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        // Simple password confirmation validation
        document.addEventListener('DOMContentLoaded', function() {
            const confirmPassword = document.getElementById('confirm_password');
            if (confirmPassword) {
                confirmPassword.addEventListener('input', function() {
                    const password = document.getElementById('new_password').value;
                    const confirm = this.value;
                    
                    if (confirm && password !== confirm) {
                        this.setCustomValidity('Passwords do not match');
                    } else {
                        this.setCustomValidity('');
                    }
                });
            }
        });
    </script>
</body>
</html>
