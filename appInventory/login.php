<?php
session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$cfg = get_config();
$base = rtrim($cfg['app']['base_url'], '/');

// Simple logging function
function logActivity($user, $action, $details = '') {
    $logFile = __DIR__ . '/logs/activity.log';
    $logDir = dirname($logFile);
    
    // Create logs directory if it doesn't exist
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $logEntry = [
        'id' => time() . rand(1000, 9999), // Simple ID generation
        'user' => $user,
        'action' => $action,
        'details' => $details,
        'ip_address' => $ip_address,
        'created_at' => date('Y-m-d H:i:s')
    ];
    
    $logLine = json_encode($logEntry) . "\n";
    file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX);
}

// Handle login form submission
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    
    if ($username && $password) {
        if (login($username, $password)) {
            // Log successful login
            logActivity($username, 'login', 'User logged in successfully');
            
            // Redirect to dashboard
            header('Location: ' . $base . '/index.php');
            exit;
        } else {
            // Log failed login attempt
            logActivity($username, 'login_failed', 'Invalid username or password');
            $error_message = 'Invalid username or password';
        }
    } else {
        $error_message = 'Please enter both username and password';
    }
}

// If user is already logged in, redirect to dashboard
if (current_user()) {
    header('Location: ' . $base . '/index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - <?= htmlspecialchars($cfg['app']['name']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            height: 100vh;
            overflow: hidden;
        }
        
        .login-container {
            display: flex;
            height: 100vh;
            width: 100vw;
        }
        
        .left-panel {
            background: #4c5aff;
            flex: 0.8;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            position: relative;
            border-radius: 0 0 50px 0;
        }
        
        .logo-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin-bottom: 2rem;
        }
        
        .logo {
            width: 250px;
            height: 250px;
            background: transparent;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 2rem;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.4);
        }
        
        .logo img {
            width: 250px;
            height: 250px;
            object-fit: contain;
        }
        
        .system-title {
            color: white;
            font-size: 1.5rem;
            font-weight: 600;
            text-align: center;
            margin: 0;
        }
        
        .right-panel {
            flex: 1.2;
            background: white;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 2rem;
        }
        
        .login-form-container {
            width: 100%;
            max-width: 400px;
        }
        
        .welcome-title {
            font-size: 2.5rem;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 0.5rem;
        }
        
        .welcome-subtitle {
            font-size: 1.1rem;
            color: #6b7280;
            margin-bottom: 2.5rem;
            line-height: 1.5;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-control {
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 0.875rem 1rem;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: #f9fafb;
        }
        
        .form-control:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
            background: white;
        }
        
        .password-container {
            position: relative;
        }
        
        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #6b7280;
            cursor: pointer;
            font-size: 1.2rem;
        }
        
        .password-toggle:hover {
            color: #374151;
        }
        
        
        
        .login-btn {
            width: 100%;
            background: #4c5aff;
            border: none;
            border-radius: 12px;
            padding: 0.875rem 1.5rem;
            font-size: 1.1rem;
            font-weight: 600;
            color: white;
            transition: all 0.3s ease;
            margin-top: 1rem;
        }
        
        .login-btn:hover {
            background: #4c5aff;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
        }
        
        .login-btn:active {
            transform: translateY(0);
        }
        
        .alert {
            border-radius: 12px;
            border: none;
            margin-bottom: 1.5rem;
        }
        
        .alert-danger {
            background: #fef2f2;
            color: #dc2626;
            border-left: 4px solid #dc2626;
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .login-container {
                flex-direction: column;
            }
            
            .left-panel {
                flex: 0.6;
                border-radius: 0 0 0 0;
                padding: 1.5rem 1rem;
            }
            
            .right-panel {
                flex: 1.4;
            }
            
            .logo {
                width: 200px;
                height: 200px;
            }
            
            .logo img {
                width: 200px;
                height: 200px;
            }
            
            .system-title {
                font-size: 1.3rem;
            }
            
            .welcome-title {
                font-size: 2rem;
            }
            
            .right-panel {
                padding: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <!-- Left Panel - Logo and System Info -->
        <div class="left-panel">
            <div class="logo-container">
                <div class="logo">
                    <img src="<?= $base ?>/assets/img/PJP logo.png" alt="PJP Logo" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                    <div style="display: none; flex-direction: column; align-items: center; justify-content: center; width: 100%; height: 100%;">
                        <div style="width: 250px; height: 250px; background: transparent; border-radius: 50%; display: flex; align-items: center; justify-content: center; position: relative; box-shadow: 0 15px 50px rgba(0, 0, 0, 0.4);">
                            <svg width="250" height="250" viewBox="0 0 250 250" style="position: absolute;">
                                <!-- Red outer octagonal ring -->
                                <path d="M125 20 L200 50 L200 150 L125 180 L50 150 L50 50 Z" fill="#dc2626" stroke="#dc2626" stroke-width="2"/>
                                
                                <!-- White arrows on red ring -->
                                <path d="M170 60 L180 50 L185 55 L175 65 Z" fill="white"/>
                                <path d="M80 190 L70 200 L65 195 L75 185 Z" fill="white"/>
                                
                                <!-- Blue inner circle -->
                                <circle cx="125" cy="125" r="80" fill="#1e40af"/>
                                
                                <!-- Green landmass shape -->
                                <path d="M60 100 Q80 80 100 90 Q120 85 140 95 Q150 100 160 110 Q155 120 150 130 Q140 135 130 140 Q110 145 90 140 Q70 135 60 125 Q55 115 60 100 Z" fill="#10b981"/>
                                
                                <!-- PJP Text -->
                                <text x="125" y="135" text-anchor="middle" fill="#1f2937" font-family="Arial, sans-serif" font-weight="900" font-size="28" text-shadow="1px 1px 2px rgba(0,0,0,0.3)">PJP</text>
                            </svg>
                        </div>
                    </div>
                </div>
                <h1 class="system-title">Sistem Manajemen Inventori</h1>
            </div>
        </div>
        
        <!-- Right Panel - Login Form -->
        <div class="right-panel">
            <div class="login-form-container">
                <h2 class="welcome-title">Welcome,</h2>
                <p class="welcome-subtitle">PJP Teams. Let’s work together to keep everything running smoothly</p>
                
                <?php if ($error_message): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    <?= htmlspecialchars($error_message) ?>
                </div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <div class="form-group">
                        <input type="text" class="form-control" name="username" placeholder="Username" required autocomplete="username">
                    </div>
                    
                    <div class="form-group">
                        <div class="password-container">
                            <input type="password" class="form-control" name="password" id="password" placeholder="Password" required autocomplete="current-password">
                            <button type="button" class="password-toggle" onclick="togglePassword()">
                                <i class="bi bi-eye-slash" id="toggleIcon"></i>
                            </button>
                        </div>
                        
                    </div>
                    
                    <button type="submit" class="login-btn">
                        Log In
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.className = 'bi bi-eye';
            } else {
                passwordInput.type = 'password';
                toggleIcon.className = 'bi bi-eye-slash';
            }
        }
        
        // Add some interactive effects
        document.addEventListener('DOMContentLoaded', function() {
            const inputs = document.querySelectorAll('.form-control');
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'translateY(-2px)';
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'translateY(0)';
                });
            });
        });
    </script>
</body>
</html>