<?php
// Start PHP session and include database config
session_start();
require 'db_config.php';

// Create a MySQLi connection
$mysqli = new mysqli('localhost', 'root', '', 'ATMS');

// Check connection
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

// Process login if form submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $remember = isset($_POST['remember']);

    // Validate input
    if (empty($username) || empty($password)) {
        $error = 'Please fill in all fields';
    } else {
        // Define user tables and their configurations
        $user_tables = [
            'park_officials' => [
                'id_field' => 'official_id',
                'role' => 'official',
                'redirect' => 'official_dashboard.php',
                'display_name' => 'Park Official'
            ],
            'park_secretaries' => [
                'id_field' => 'secretary_id',
                'role' => 'secretary',
                'redirect' => 'park_secretary.php',
                'display_name' => 'Park Secretary'
            ],
            'stage_chairmen' => [
                'id_field' => 'chairman_id',
                'role' => 'chairman',
                'redirect' => 'chairman_dashboard.php',
                'display_name' => 'Stage Chairman'
            ],
            'drivers' => [
                'id_field' => 'driver_id',
                'role' => 'driver',
                'redirect' => 'driver_dashboard.php',
                'display_name' => 'Driver'
            ]
        ];

        $user_found = false;
        $login_successful = false;

        // Check each table for the username
        foreach ($user_tables as $table => $config) {
            $stmt = $mysqli->prepare("SELECT * FROM $table WHERE username = ? AND is_active = 1");
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();

            if ($user) {
                $user_found = true;
                
                // Verify password
                if (password_verify($password, $user['password'])) {
                    $login_successful = true;
                    
                    // Login successful - set session variables
                    $_SESSION['user_id'] = $user[$config['id_field']];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $config['role'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['user_type'] = $config['display_name'];

                    // Set remember me cookie if requested
                    if ($remember) {
                        $cookie_value = json_encode([
                            'user_id' => $user[$config['id_field']],
                            'role' => $config['role'],
                            'token' => bin2hex(random_bytes(16))
                        ]);
                        setcookie('atms_remember', $cookie_value, time() + (86400 * 30), "/");
                    }

                    // Log successful login
                    $log_stmt = $mysqli->prepare("
                        INSERT INTO system_logs 
                        (user_type, user_id, action, description, ip_address)
                        VALUES (?, ?, 'login', ?, ?)
                    ");
                    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
                    $description = "Successful login as {$config['display_name']}";
                    $log_stmt->bind_param("siss", $config['role'], $user[$config['id_field']], $description, $ip_address);
                    $log_stmt->execute();
                    $log_stmt->close();

                    // Redirect to appropriate dashboard
                    header("Location: " . $config['redirect']);
                    exit();
                }
                break; // Username found, no need to check other tables
            }
        }

        // Set appropriate error message
        if (!$user_found) {
            $error = 'Username not found. Please check your username or contact administrator.';
        } elseif (!$login_successful) {
            $error = 'Incorrect password. Please try again.';
            
            // Log failed login attempt
            $log_stmt = $mysqli->prepare("
                INSERT INTO system_logs 
                (user_type, user_id, action, description, ip_address)
                VALUES ('unknown', 0, 'failed_login', ?, ?)
            ");
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            $description = "Failed login attempt for username: $username";
            $log_stmt->bind_param("ss", $description, $ip_address);
            $log_stmt->execute();
            $log_stmt->close();
        }
    }
}

// Check for remember me cookie
if (empty($_SESSION['user_id']) && isset($_COOKIE['atms_remember'])) {
    try {
        $cookie_data = json_decode($_COOKIE['atms_remember'], true);
        
        if ($cookie_data && isset($cookie_data['user_id'], $cookie_data['role'], $cookie_data['token'])) {
            $role = $cookie_data['role'];
            
            // Define user tables for cookie validation
            $user_tables = [
                'official' => ['table' => 'park_officials', 'id_field' => 'official_id', 'redirect' => 'official_dashboard.php'],
                'secretary' => ['table' => 'park_secretaries', 'id_field' => 'secretary_id', 'redirect' => 'park_secretary.php'],
                'chairman' => ['table' => 'stage_chairmen', 'id_field' => 'chairman_id', 'redirect' => 'chairman_dashboard.php'],
                'driver' => ['table' => 'drivers', 'id_field' => 'driver_id', 'redirect' => 'dashboard.php']
            ];
            
            if (isset($user_tables[$role])) {
                $config = $user_tables[$role];
                $stmt = $mysqli->prepare("SELECT * FROM {$config['table']} WHERE {$config['id_field']} = ? AND is_active = 1");
                $stmt->bind_param("i", $cookie_data['user_id']);
                $stmt->execute();
                $result = $stmt->get_result();
                $user = $result->fetch_assoc();
                
                if ($user) {
                    $_SESSION['user_id'] = $user[$config['id_field']];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $role;
                    $_SESSION['full_name'] = $user['full_name'];
                    
                    header("Location: " . $config['redirect']);
                    exit();
                }
                $stmt->close();
            }
        }
    } catch (Exception $e) {
        // Cookie is invalid, clear it
        setcookie('atms_remember', '', time() - 3600, "/");
    }
}

// Close the MySQLi connection
$mysqli->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ATMS - Login</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .login-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            padding: 40px;
            width: 100%;
            max-width: 400px;
            text-align: center;
        }
        
        .logo {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 40px;
            color: white;
        }
        
        .login-title {
            font-size: 28px;
            font-weight: 700;
            color: #2d3748;
            margin-bottom: 10px;
        }
        
        .login-subtitle {
            color: #718096;
            margin-bottom: 30px;
            font-size: 16px;
        }
        
        .form-group {
            margin-bottom: 20px;
            text-align: left;
        }
        
        .form-label {
            display: block;
            font-weight: 600;
            color: #4a5568;
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .form-input {
            width: 100%;
            padding: 15px 20px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: #f7fafc;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .password-container {
            position: relative;
        }
        
        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #a0aec0;
            font-size: 18px;
            user-select: none;
        }
        
        .password-toggle:hover {
            color: #667eea;
        }
        
        .checkbox-container {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
        }
        
        .checkbox {
            width: 18px;
            height: 18px;
            margin-right: 10px;
            accent-color: #667eea;
        }
        
        .checkbox-label {
            color: #4a5568;
            font-size: 14px;
            cursor: pointer;
        }
        
        .login-btn {
            width: 100%;
            padding: 18px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 18px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-bottom: 20px;
        }
        
        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.3);
        }
        
        .login-btn:active {
            transform: translateY(0);
        }
        
        .login-btn:disabled {
            background: #cbd5e0;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-weight: 500;
        }
        
        .alert-error {
            background: #fed7d7;
            color: #c53030;
            border: 1px solid #feb2b2;
        }
        
        .alert-success {
            background: #c6f6d5;
            color: #2f855a;
            border: 1px solid #9ae6b4;
        }
        
        .login-footer {
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #e2e8f0;
        }
        
        .login-footer a {
            color: #667eea;
            text-decoration: none;
            font-weight: 500;
            font-size: 14px;
        }
        
        .login-footer a:hover {
            text-decoration: underline;
        }
        
        .help-text {
            color: #718096;
            font-size: 14px;
            margin-bottom: 10px;
        }
        
        .error-message {
            color: #e53e3e;
            font-size: 12px;
            margin-top: 5px;
            text-align: left;
        }
        
        .loading {
            display: none;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .loading.show {
            display: flex;
        }
        
        .spinner {
            width: 20px;
            height: 20px;
            border: 2px solid #ffffff40;
            border-top: 2px solid #ffffff;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Mobile responsiveness */
        @media (max-width: 480px) {
            .login-container {
                padding: 30px 20px;
                margin: 10px;
            }
            
            .login-title {
                font-size: 24px;
            }
            
            .form-input {
                padding: 12px 15px;
                font-size: 16px; /* Prevents zoom on iOS */
            }
            
            .login-btn {
                padding: 15px;
                font-size: 16px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="logo">
            <img src="taxi.jpeg" alt="Taxi Logo" style="width: 40px; height: auto;">
        </div>

        <h1 class="login-title">Welcome Back</h1>
        <p class="login-subtitle">Sign in to your ATMS account</p>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if (isset($_GET['message']) && $_GET['message'] === 'logged_out'): ?>
            <div class="alert alert-success">You have been successfully logged out.</div>
        <?php endif; ?>
        
        <form id="loginForm" method="POST" action="">
            <div class="form-group">
                <label for="username" class="form-label">Username</label>
                <input 
                    type="text" 
                    class="form-input" 
                    id="username" 
                    name="username" 
                    required
                    autocomplete="username"
                    value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>"
                    placeholder="Enter your username"
                >
                <div id="usernameError" class="error-message"></div>
            </div>
            
            <div class="form-group">
                <label for="password" class="form-label">Password</label>
                <div class="password-container">
                    <input 
                        type="password" 
                        class="form-input" 
                        id="password" 
                        name="password" 
                        required
                        autocomplete="current-password"
                        placeholder="Enter your password"
                    >
                    <span class="password-toggle" id="togglePassword">👁️</span>
                </div>
                <div id="passwordError" class="error-message"></div>
            </div>
            
            <div class="checkbox-container">
                <input 
                    type="checkbox" 
                    class="checkbox" 
                    id="remember" 
                    name="remember" 
                    <?php echo isset($_POST['remember']) ? 'checked' : '' ?>
                >
                <label class="checkbox-label" for="remember">Keep me signed in</label>
            </div>
            
            <button type="submit" class="login-btn" id="loginButton">
                <span id="loginText">Sign In</span>
                <div class="loading" id="loginLoading">
                    <div class="spinner"></div>
                    <span>Signing in...</span>
                </div>
            </button>
        </form>
        
        <div class="login-footer">
            <p class="help-text">Need help accessing your account?</p>
            <a href="#" id="contactAdmin">Contact Administrator</a>
            <br><br>
            <a href="forgot_password.php">Forgot your password?</a>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Elements
            const loginForm = document.getElementById('loginForm');
            const usernameInput = document.getElementById('username');
            const passwordInput = document.getElementById('password');
            const togglePassword = document.getElementById('togglePassword');
            const loginButton = document.getElementById('loginButton');
            const loginText = document.getElementById('loginText');
            const loginLoading = document.getElementById('loginLoading');
            const usernameError = document.getElementById('usernameError');
            const passwordError = document.getElementById('passwordError');
            
            // Password toggle functionality
            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                this.textContent = type === 'password' ? '👁️' : '🙈';
            });
            
            // Form validation
            function validateForm() {
                let isValid = true;
                
                // Clear previous errors
                usernameError.textContent = '';
                passwordError.textContent = '';
                usernameInput.style.borderColor = '#e2e8f0';
                passwordInput.style.borderColor = '#e2e8f0';
                
                // Validate username
                if (usernameInput.value.trim() === '') {
                    usernameError.textContent = 'Username is required';
                    usernameInput.style.borderColor = '#e53e3e';
                    isValid = false;
                } else if (usernameInput.value.length < 3) {
                    usernameError.textContent = 'Username must be at least 3 characters';
                    usernameInput.style.borderColor = '#e53e3e';
                    isValid = false;
                }
                
                // Validate password
                if (passwordInput.value === '') {
                    passwordError.textContent = 'Password is required';
                    passwordInput.style.borderColor = '#e53e3e';
                    isValid = false;
                } else if (passwordInput.value.length < 3) {
                    passwordError.textContent = 'Password must be at least 3 characters';
                    passwordInput.style.borderColor = '#e53e3e';
                    isValid = false;
                }
                
                return isValid;
            }
            
            // Form submission
            loginForm.addEventListener('submit', function(e) {
                if (!validateForm()) {
                    e.preventDefault();
                    return;
                }
                
                // Show loading state
                loginButton.disabled = true;
                loginText.style.display = 'none';
                loginLoading.classList.add('show');
            });
            
            // Real-time validation
            usernameInput.addEventListener('input', function() {
                if (this.value.trim() !== '') {
                    usernameError.textContent = '';
                    this.style.borderColor = '#e2e8f0';
                }
            });
            
            passwordInput.addEventListener('input', function() {
                if (this.value !== '') {
                    passwordError.textContent = '';
                    this.style.borderColor = '#e2e8f0';
                }
            });
            
            // Contact admin functionality
            document.getElementById('contactAdmin').addEventListener('click', function(e) {
                e.preventDefault();
                alert('For account assistance, please contact:\n\nEmail: admin@atms.com\nPhone: +254 700 000000\n\nOffice Hours: Monday - Friday, 8:00 AM - 5:00 PM');
            });
            
            // Focus management
            <?php if (isset($error)): ?>
                <?php if (empty($_POST['username'])): ?>
                    usernameInput.focus();
                <?php elseif (empty($_POST['password'])): ?>
                    passwordInput.focus();
                <?php else: ?>
                    usernameInput.focus();
                    usernameInput.select();
                <?php endif; ?>
            <?php else: ?>
                usernameInput.focus();
            <?php endif; ?>
            
            // Enter key handling
            usernameInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    passwordInput.focus();
                }
            });
            
            // Auto-clear alerts after 5 seconds
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-10px)';
                    setTimeout(() => {
                        alert.remove();
                    }, 300);
                }, 5000);
            });
        });
    </script>
</body>
</html>
