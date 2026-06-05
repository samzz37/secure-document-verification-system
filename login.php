<?php
session_start();
require_once 'db_connect.php';

// If already logged in, redirect to appropriate dashboard
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    switch($_SESSION['role']) {
        case 'admin':
            header("Location: admin_dashboard.php");
            exit();
        case 'manager':
            header("Location: manager_dashboard.php");
            exit();
        case 'staff':
            header("Location: staff_dashboard.php");
            exit();
    }
}

$conn = db();
$error = '';
$success = '';

// Check for logout or registration success messages
if (isset($_GET['msg'])) {
    if ($_GET['msg'] == 'loggedout') {
        $success = "You have been successfully logged out.";
    } elseif ($_GET['msg'] == 'registered') {
        $success = "Registration successful! Please login with your credentials.";
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST["username"] ?? '');
    $password = $_POST["password"] ?? '';
    $role = $_POST["role"] ?? '';
    
    // Validate inputs
    if (empty($username) || empty($password) || empty($role)) {
        $error = "All fields are required";
    } else {
        // Use prepared statement to prevent SQL injection
        $stmt = $conn->prepare("SELECT id, username, password, role FROM users WHERE username = ? AND role = ?");
        $stmt->bind_param("ss", $username, $role);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $result->num_rows == 1) {
            $row = $result->fetch_assoc();
            
            // Direct password comparison (plain text as requested)
            if ($password === $row['password']) {
                // Set session variables
                $_SESSION["user_id"] = $row['id'];
                $_SESSION["username"] = $row['username'];
                $_SESSION["role"] = $row['role'];
                
                // Log login attempt (optional)
                error_log("User {$username} logged in as {$role}");
                
                // Redirect based on role
                switch($row['role']) {
                    case "admin":
                        header("Location: admin_dashboard.php");
                        break;
                    case "manager":
                        header("Location: manager_dashboard.php");
                        break;
                    default:
                        header("Location: staff_dashboard.php");
                }
                exit();
            } else {
                $error = "Invalid username or password";
                error_log("Failed login attempt for username: {$username}");
            }
        } else {
            $error = "Invalid username or password";
            error_log("Failed login attempt - user not found: {$username}");
        }
        $stmt->close();
    }
}

// Get current year for footer
$current_year = date('Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Data Vault Access Manager</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        /* Login Container */
        .login-container {
            width: 100%;
            max-width: 450px;
            animation: fadeIn 0.5s ease-out;
        }
        
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Login Card */
        .login-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
            overflow: hidden;
        }
        
        /* Card Header */
        .card-header {
            background: linear-gradient(135deg, #1a237e 0%, #283593 100%);
            color: white;
            padding: 40px 30px;
            text-align: center;
        }
        
        .header-icon {
            font-size: 60px;
            margin-bottom: 15px;
        }
        
        .card-header h1 {
            font-size: 28px;
            font-weight: 600;
            margin-bottom: 5px;
        }
        
        .card-header p {
            opacity: 0.9;
            font-size: 14px;
        }
        
        /* Card Body */
        .card-body {
            padding: 40px 30px;
        }
        
        /* Alert Messages */
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .alert.error {
            background: #fee;
            color: #c0392b;
            border-left: 4px solid #c0392b;
        }
        
        .alert.success {
            background: #e8f5e9;
            color: #27ae60;
            border-left: 4px solid #27ae60;
        }
        
        .alert-icon {
            font-size: 20px;
        }
        
        /* Form Groups */
        .form-group {
            margin-bottom: 25px;
        }
        
        .form-label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 600;
            font-size: 14px;
        }
        
        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }
        
        .input-icon {
            position: absolute;
            left: 15px;
            color: #999;
            font-size: 18px;
        }
        
        .form-control {
            width: 100%;
            padding: 14px 15px 14px 45px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 15px;
            transition: all 0.3s;
            background: white;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #1a237e;
            box-shadow: 0 0 0 3px rgba(26, 35, 126, 0.1);
        }
        
        /* Password field specific */
        .password-wrapper {
            position: relative;
        }
        
        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #999;
            font-size: 18px;
            padding: 5px;
        }
        
        .password-toggle:hover {
            color: #1a237e;
        }
        
        /* Select field */
        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 15px center;
            background-size: 15px;
            padding-right: 45px;
        }
        
        /* Role badges in select options */
        .role-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            margin-left: 8px;
            color: white;
        }
        
        .role-admin { background: #8e44ad; }
        .role-manager { background: #e67e22; }
        .role-staff { background: #1a237e; }
        
        /* Login Button */
        .login-btn {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, #1a237e 0%, #283593 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(26, 35, 126, 0.3);
        }
        
        .login-btn:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }
        
        /* Links */
        .links-container {
            text-align: center;
            margin-top: 20px;
        }
        
        .link-item {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #666;
            text-decoration: none;
            font-size: 14px;
            padding: 8px 15px;
            border-radius: 5px;
            transition: all 0.3s;
            margin: 0 5px;
        }
        
        .link-item:hover {
            background: #f5f5f5;
            color: #1a237e;
        }
        
        .link-item.register {
            background: #1a237e;
            color: white;
        }
        
        .link-item.register:hover {
            background: #283593;
        }
        
        .divider {
            text-align: center;
            margin: 20px 0;
            position: relative;
        }
        
        .divider::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 1px;
            background: #e0e0e0;
            z-index: 1;
        }
        
        .divider span {
            background: white;
            padding: 0 15px;
            color: #999;
            font-size: 12px;
            position: relative;
            z-index: 2;
        }
        
        /* Footer */
        .login-footer {
            text-align: center;
            margin-top: 20px;
            color: rgba(255, 255, 255, 0.8);
            font-size: 13px;
        }
        
        .login-footer a {
            color: white;
            text-decoration: none;
        }
        
        .login-footer a:hover {
            text-decoration: underline;
        }
        
        /* Loading Spinner */
        .spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        /* Responsive */
        @media (max-width: 480px) {
            .card-header {
                padding: 30px 20px;
            }
            
            .card-body {
                padding: 30px 20px;
            }
            
            .header-icon {
                font-size: 50px;
            }
            
            .card-header h1 {
                font-size: 24px;
            }
        }
    </style>
</head>
<body>
    <!-- Login Container -->
    <div class="login-container">
        <div class="login-card">
            <!-- Header -->
            <div class="card-header">
                <div class="header-icon">🔐</div>
                <h1>Welcome Back</h1>
                <p>Data Vault Access Manager</p>
            </div>
            
            <!-- Body -->
            <div class="card-body">
                <!-- Error/Success Messages -->
                <?php if (!empty($error)): ?>
                    <div class="alert error">
                        <span class="alert-icon">❌</span>
                        <div style="flex:1;">
                            <div style="font-weight:600; margin-bottom:2px;">Login Failed</div>
                            <div style="font-size:14px;"><?php echo htmlspecialchars($error); ?></div>
                        </div>
                    </div>
                <?php endif; ?>
                
                <?php if (!empty($success)): ?>
                    <div class="alert success">
                        <span class="alert-icon">✅</span>
                        <div style="flex:1;">
                            <div style="font-weight:600; margin-bottom:2px;">Success</div>
                            <div style="font-size:14px;"><?php echo htmlspecialchars($success); ?></div>
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- Login Form -->
                <form method="POST" id="loginForm">
                    <!-- Username Field -->
                    <div class="form-group">
                        <label class="form-label">Username</label>
                        <div class="input-wrapper">
                            <span class="input-icon">👤</span>
                            <input type="text" 
                                   name="username" 
                                   class="form-control" 
                                   placeholder="Enter your username"
                                   value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                                   required 
                                   autofocus>
                        </div>
                    </div>
                    
                    <!-- Password Field -->
                    <div class="form-group">
                        <label class="form-label">Password</label>
                        <div class="input-wrapper password-wrapper">
                            <span class="input-icon">🔒</span>
                            <input type="password" 
                                   name="password" 
                                   class="form-control" 
                                   id="password"
                                   placeholder="Enter your password"
                                   required>
                            <button type="button" 
                                    class="password-toggle" 
                                    onclick="togglePassword()"
                                    tabindex="-1">
                                👁️
                            </button>
                        </div>
                    </div>
                    
                    <!-- Role Selection -->
                    <div class="form-group">
                        <label class="form-label">Login as</label>
                        <select name="role" class="form-control" required>
                            <option value="" disabled <?php echo empty($_POST['role']) ? 'selected' : ''; ?>>Select your role</option>
                            <option value="admin" <?php echo ($_POST['role'] ?? '') == 'admin' ? 'selected' : ''; ?>>
                                Administrator
                            </option>
                            <option value="manager" <?php echo ($_POST['role'] ?? '') == 'manager' ? 'selected' : ''; ?>>
                                Manager
                            </option>
                            <option value="staff" <?php echo ($_POST['role'] ?? '') == 'staff' ? 'selected' : ''; ?>>
                                Staff
                            </option>
                        </select>
                    </div>
                    
                    <!-- Login Button -->
                    <button type="submit" class="login-btn" id="loginBtn">
                        <span>🔓</span>
                        Login
                    </button>
                    
                    <!-- Links -->
                    <div class="links-container">
                        <a href="lhome.php" class="link-item">
                            <span>🏠</span>
                            Home
                        </a>
                        <span style="color: #ddd;">|</span>
                        <a href="register.php" class="link-item register">
                            <span>📝</span>
                            Register
                        </a>
                    </div>
                    
                    <div class="divider">
                        <span>SECURE LOGIN</span>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="login-footer">
            &copy; <?php echo $current_year; ?> Data Vault Access Manager
        </div>
    </div>
    
    <script>
        // Toggle password visibility
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleBtn = event.currentTarget;
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleBtn.textContent = '🔒';
            } else {
                passwordInput.type = 'password';
                toggleBtn.textContent = '👁️';
            }
        }
        
        // Form validation and loading state
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const username = document.querySelector('input[name="username"]').value.trim();
            const password = document.querySelector('input[name="password"]').value;
            const role = document.querySelector('select[name="role"]').value;
            
            if (!username || !password || !role) {
                e.preventDefault();
                alert('Please fill in all fields');
                return false;
            }
            
            // Show loading state
            const loginBtn = document.getElementById('loginBtn');
            loginBtn.disabled = true;
            loginBtn.innerHTML = '<span class="spinner"></span> Logging in...';
            
            return true;
        });
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => {
                    alert.style.display = 'none';
                }, 500);
            });
        }, 5000);
    </script>
</body>
</html>