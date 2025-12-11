<?php
// ============================================
// DATABASE CONNECTION - HEALTHY ENVIRONMENT
// ============================================
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "cws1";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

session_start();

// Create uploads directory if it doesn't exist
if (!file_exists('uploads')) {
    mkdir('uploads', 0777, true);
}

// ============================================
// GLOBAL FUNCTIONS
// ============================================

// Hash password
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT);
}

// Verify password
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// Sanitize input
function sanitize($input) {
    global $conn;
    return htmlspecialchars(strip_tags($conn->real_escape_string($input)));
}

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Check user role
function getUserRole() {
    return $_SESSION['role'] ?? null;
}

// Redirect if not logged in
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ?action=login");
        exit();
    }
}

// Redirect if not authorized
function requireRole($allowedRoles) {
    if (!isLoggedIn() || !in_array(getUserRole(), $allowedRoles)) {
        header("Location: ?action=dashboard");
        exit();
    }
}

// ============================================
// ACTION HANDLER - MAIN CONTROLLER
// ============================================
$action = $_GET['action'] ?? 'home';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? $action;
}

switch($action) {
    case 'register':
        handleRegister();
        break;
    case 'login':
        handleLogin();
        break;
    case 'logout':
        handleLogout();
        break;
    case 'create_report':
        handleCreateReport();
        break;
    case 'add_comment':
        handleAddComment();
        break;
    case 'update_report_status':
        handleUpdateReportStatus();
        break;
    case 'delete_report':
        handleDeleteReport();
        break;
    case 'update_profile':
        handleUpdateProfile();
        break;
    case 'change_password':
        handleChangePassword();
        break;
    case 'dashboard':
        showDashboard();
        break;
    case 'reports':
        showReports();
        break;
    case 'my_reports':
        showMyReports();
        break;
    case 'report_detail':
        showReportDetail();
        break;
    case 'profile':
        showProfile();
        break;
    case 'manage_users':
        showManageUsers();
        break;
    case 'update_user_status':
        handleUpdateUserStatus();
        break;
    case 'update_user_role':
        handleUpdateUserRole();
        break;
    case 'home':
        showHomePage();
        break;
    default:
        handleLogin();  // Changed from showHomePage() to handleLogin()
        break;
}
// ============================================
// ACTION HANDLERS
// ============================================

function handleRegister() {
    global $conn;
    
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $username = sanitize($_POST['username']);
        $password = $_POST['password'];
        $confirm_password = $_POST['confirm_password'];
        $email = sanitize($_POST['email']);
        $full_name = sanitize($_POST['full_name']);
        $address = sanitize($_POST['address']);
        $role = sanitize($_POST['role'] ?? 'resident'); // Default to resident
        
        // Validate passwords match
        if ($password !== $confirm_password) {
            $_SESSION['error'] = "Passwords do not match!";
            showRegistrationForm();
            return;
        }
        
        // Check if username exists
        $check_sql = "SELECT id FROM users WHERE username = '$username'";
        $result = $conn->query($check_sql);
        if ($result->num_rows > 0) {
            $_SESSION['error'] = "Username already exists!";
            showRegistrationForm();
            return;
        }
        
        // Check if email exists
        $check_sql = "SELECT id FROM users WHERE email = '$email'";
        $result = $conn->query($check_sql);
        if ($result->num_rows > 0) {
            $_SESSION['error'] = "Email already registered!";
            showRegistrationForm();
            return;
        }
        
        // Check admin limit if trying to register as admin
        if ($role == 'admin') {
            $admin_count_sql = "SELECT COUNT(*) as admin_count FROM users WHERE role = 'admin'";
            $result = $conn->query($admin_count_sql);
            $admin_count = $result->fetch_assoc()['admin_count'];
            
            if ($admin_count >= 5) {
                $_SESSION['error'] = "Maximum number of admins (5) reached. Please select a different role.";
                showRegistrationForm();
                return;
            }
        }
        
        $hashed_password = hashPassword($password);
        
        $sql = "INSERT INTO users (username, password, email, full_name, address, role) 
                VALUES ('$username', '$hashed_password', '$email', '$full_name', '$address', '$role')";
        
        if ($conn->query($sql) === TRUE) {
            $_SESSION['success'] = "Registration successful! Please login.";
            header("Location: ?action=login");
            exit();
        } else {
            $_SESSION['error'] = "Registration failed: " . $conn->error;
        }
    }
    showRegistrationForm();
}

function handleLogin() {
    global $conn;
    
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $username = sanitize($_POST['username']);
        $password = $_POST['password'];
        
        $sql = "SELECT * FROM users WHERE username = '$username' AND status = 'active'";
        $result = $conn->query($sql);
        
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            if (verifyPassword($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email'] = $user['email'];
                
                header("Location: ?action=dashboard");
                exit();
            }
        }
        $_SESSION['error'] = "Invalid username or password!";
    }
    showLoginForm();
}

function handleLogout() {
    session_destroy();
    header("Location: ?action=home");
    exit();
}

function handleCreateReport() {
    global $conn;
    requireLogin();
    
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $user_id = $_SESSION['user_id'];
        $title = sanitize($_POST['title']);
        $description = sanitize($_POST['description']);
        $location = sanitize($_POST['location']);
        $waste_type = sanitize($_POST['waste_type']);
        $image_url = '';
        
        // Handle image upload
        if (isset($_FILES['report_image']) && $_FILES['report_image']['error'] == 0) {
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
            $max_size = 5 * 1024 * 1024; // 5MB
            
            if (in_array($_FILES['report_image']['type'], $allowed_types) && 
                $_FILES['report_image']['size'] <= $max_size) {
                
                $target_dir = "uploads/";
                $file_ext = strtolower(pathinfo($_FILES['report_image']['name'], PATHINFO_EXTENSION));
                $filename = "report_" . time() . "_" . $user_id . "." . $file_ext;
                $target_file = $target_dir . $filename;
                
                if (move_uploaded_file($_FILES['report_image']['tmp_name'], $target_file)) {
                    $image_url = $target_file;
                }
            }
        }
        
        $sql = "INSERT INTO waste_reports (user_id, title, description, location, waste_type, image_url) 
                VALUES ('$user_id', '$title', '$description', '$location', '$waste_type', '$image_url')";
        
        if ($conn->query($sql) === TRUE) {
            $_SESSION['success'] = "Report submitted successfully!";
            header("Location: ?action=my_reports");
            exit();
        } else {
            $_SESSION['error'] = "Error submitting report: " . $conn->error;
        }
    }
    showCreateReportForm();
}

function handleAddComment() {
    global $conn;
    requireLogin();
    
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $report_id = sanitize($_POST['report_id']);
        $user_id = $_SESSION['user_id'];
        $comment = sanitize($_POST['comment']);
        $comment_type = $_POST['comment_type'] ?? 'general';
        
        $sql = "INSERT INTO comments (report_id, user_id, comment, comment_type) 
                VALUES ('$report_id', '$user_id', '$comment', '$comment_type')";
        
        if ($conn->query($sql) === TRUE) {
            $_SESSION['success'] = "Comment added successfully!";
        } else {
            $_SESSION['error'] = "Error adding comment: " . $conn->error;
        }
        header("Location: ?action=report_detail&id=$report_id");
        exit();
    }
}

function handleUpdateReportStatus() {
    global $conn;
    requireRole(['staff', 'admin']);
    
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $report_id = sanitize($_POST['report_id']);
        $status = sanitize($_POST['status']);
        $resolved_date = ($status == 'completed') ? "NOW()" : "NULL";
        
        $sql = "UPDATE waste_reports SET status = '$status', resolved_date = $resolved_date WHERE id = '$report_id'";
        
        if ($conn->query($sql) === TRUE) {
            $_SESSION['success'] = "Report status updated!";
        } else {
            $_SESSION['error'] = "Error updating status: " . $conn->error;
        }
        header("Location: ?action=report_detail&id=$report_id");
        exit();
    }
}

function handleDeleteReport() {
    global $conn;
    requireLogin();
    
    $report_id = $_GET['id'] ?? 0;
    $user_id = $_SESSION['user_id'];
    $role = getUserRole();
    
    if ($role == 'admin') {
        $sql = "DELETE FROM waste_reports WHERE id = '$report_id'";
    } else {
        $sql = "DELETE FROM waste_reports WHERE id = '$report_id' AND user_id = '$user_id'";
    }
    
    if ($conn->query($sql) === TRUE) {
        $_SESSION['success'] = "Report deleted successfully!";
    } else {
        $_SESSION['error'] = "Error deleting report: " . $conn->error;
    }
    
    if ($role == 'staff' || $role == 'admin') {
        header("Location: ?action=reports");
    } else {
        header("Location: ?action=my_reports");
    }
    exit();
}

function handleUpdateProfile() {
    global $conn;
    requireLogin();
    
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $user_id = $_SESSION['user_id'];
        $full_name = sanitize($_POST['full_name']);
        $email = sanitize($_POST['email']);
        $address = sanitize($_POST['address']);
        
        // Check if email already exists for another user
        $check_sql = "SELECT id FROM users WHERE email = '$email' AND id != '$user_id'";
        $result = $conn->query($check_sql);
        if ($result->num_rows > 0) {
            $_SESSION['error'] = "Email already registered by another user!";
            header("Location: ?action=profile");
            exit();
        }
        
        $sql = "UPDATE users SET full_name = '$full_name', email = '$email', address = '$address' 
                WHERE id = '$user_id'";
        
        if ($conn->query($sql) === TRUE) {
            $_SESSION['full_name'] = $full_name;
            $_SESSION['email'] = $email;
            $_SESSION['success'] = "Profile updated successfully!";
        } else {
            $_SESSION['error'] = "Error updating profile: " . $conn->error;
        }
        header("Location: ?action=profile");
        exit();
    }
}

function handleChangePassword() {
    global $conn;
    requireLogin();
    
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $user_id = $_SESSION['user_id'];
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Validate passwords
        if ($new_password !== $confirm_password) {
            $_SESSION['error'] = "New passwords do not match!";
            header("Location: ?action=profile");
            exit();
        }
        
        // Get current password hash
        $sql = "SELECT password FROM users WHERE id = '$user_id'";
        $result = $conn->query($sql);
        $user = $result->fetch_assoc();
        
        if (!verifyPassword($current_password, $user['password'])) {
            $_SESSION['error'] = "Current password is incorrect!";
            header("Location: ?action=profile");
            exit();
        }
        
        $hashed_password = hashPassword($new_password);
        $update_sql = "UPDATE users SET password = '$hashed_password' WHERE id = '$user_id'";
        
        if ($conn->query($update_sql) === TRUE) {
            $_SESSION['success'] = "Password changed successfully!";
        } else {
            $_SESSION['error'] = "Error changing password: " . $conn->error;
        }
        header("Location: ?action=profile");
        exit();
    }
}

function handleUpdateUserStatus() {
    global $conn;
    requireRole(['admin']);
    
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $user_id = sanitize($_POST['user_id']);
        $status = sanitize($_POST['status']);
        
        $sql = "UPDATE users SET status = '$status' WHERE id = '$user_id'";
        
        if ($conn->query($sql) === TRUE) {
            $_SESSION['success'] = "User status updated!";
        } else {
            $_SESSION['error'] = "Error updating user status: " . $conn->error;
        }
        header("Location: ?action=manage_users");
        exit();
    }
}

function handleUpdateUserRole() {
    global $conn;
    requireRole(['admin']);
    
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $user_id = sanitize($_POST['user_id']);
        $role = sanitize($_POST['role']);
        
        // Check admin limit if trying to set role to admin
        if ($role == 'admin') {
            $admin_count_sql = "SELECT COUNT(*) as admin_count FROM users WHERE role = 'admin'";
            $result = $conn->query($admin_count_sql);
            $admin_count = $result->fetch_assoc()['admin_count'];
            
            // Check if user is already admin (to avoid counting them twice)
            $current_role_sql = "SELECT role FROM users WHERE id = '$user_id'";
            $current_result = $conn->query($current_role_sql);
            $current_user = $current_result->fetch_assoc();
            
            if ($current_user['role'] != 'admin' && $admin_count >= 5) {
                $_SESSION['error'] = "Cannot set role to Admin. Maximum number of admins (5) reached.";
                header("Location: ?action=manage_users");
                exit();
            }
        }
        
        $sql = "UPDATE users SET role = '$role' WHERE id = '$user_id'";
        
        if ($conn->query($sql) === TRUE) {
            $_SESSION['success'] = "User role updated!";
        } else {
            $_SESSION['error'] = "Error updating user role: " . $conn->error;
        }
        header("Location: ?action=manage_users");
        exit();
    }
}

// ============================================
// VIEW FUNCTIONS
// ============================================

function showHomePage() {
    global $conn;
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Healthy Environment Waste Management System</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            <?php echo getHealthyEnvironmentCSS(); ?>
        </style>
    </head>
    <body class="home-page">
        <!-- Nature Background Elements -->
        <div class="nature-background">
            <div class="leaf leaf1"></div>
            <div class="leaf leaf2"></div>
            <div class="leaf leaf3"></div>
            <div class="bubble bubble1"></div>
            <div class="bubble bubble2"></div>
            <div class="bubble bubble3"></div>
        </div>

        <nav class="navbar">
            <div class="nav-container">
                <div class="logo" onclick="window.location.href='?action=home'">
                    <i class="fas fa-leaf"></i>
                    <span>Healthy Environment<br><small>Waste Management System</small></span>
                </div>
                <div class="nav-links">
                    <a href="?action=home" class="active"><i class="fas fa-home"></i> Home</a>
                    <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                    <?php if (isLoggedIn()): ?>
                        <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                        <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                    <?php else: ?>
                        <a href="?action=login" class="btn-login"><i class="fas fa-sign-in-alt"></i> Login</a>
                        <a href="?action=register" class="btn-register"><i class="fas fa-user-plus"></i> Register</a>
                    <?php endif; ?>
                </div>
                <button class="mobile-menu-btn" onclick="toggleMobileMenu()">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            <div class="mobile-menu" id="mobileMenu">
                <a href="?action=home" class="active"><i class="fas fa-home"></i> Home</a>
                <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                <?php if (isLoggedIn()): ?>
                    <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                    <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                <?php else: ?>
                    <a href="?action=login" class="btn-login"><i class="fas fa-sign-in-alt"></i> Login</a>
                    <a href="?action=register" class="btn-register"><i class="fas fa-user-plus"></i> Register</a>
                <?php endif; ?>
            </div>
        </nav>

        <div class="hero-section">
            <div class="hero-overlay">
                <h1><i class="fas fa-seedling"></i> Community Waste Management</h1>
                <p>Waste Management to Cities</p>
                <p class="tagline">Together for a Cleaner, Healthier, and Greener Community</p>
                <?php if (!isLoggedIn()): ?>
                    <div class="hero-buttons">
                        <a href="?action=register" class="btn btn-primary"><i class="fas fa-user-plus"></i> Join Our Green Community</a>
                        <a href="?action=login" class="btn btn-secondary"><i class="fas fa-sign-in-alt"></i> Login</a>
                    </div>
                <?php else: ?>
                    <div class="hero-buttons">
                        <a href="?action=create_report" class="btn btn-primary"><i class="fas fa-plus-circle"></i> Report Waste Issue</a>
                        <a href="?action=dashboard" class="btn btn-secondary"><i class="fas fa-tachometer-alt"></i> Go to Dashboard</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="container">
            <?php displayMessages(); ?>
            
            <div class="environmental-stats">
                <div class="eco-stat-card" onclick="window.location.href='?action=reports&filter=pending'">
                    <i class="fas fa-clock eco-icon pending"></i>
                    <h3>
                        <?php 
                        $result = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE status = 'pending'");
                        echo $result->fetch_assoc()['count'];
                        ?>
                    </h3>
                    <p>Pending Reports</p>
                    <div class="eco-progress">
                        <div class="eco-progress-bar" style="width: 70%"></div>
                    </div>
                </div>
                <div class="eco-stat-card" onclick="window.location.href='?action=reports&filter=in_progress'">
                    <i class="fas fa-spinner eco-icon progress"></i>
                    <h3>
                        <?php 
                        $result = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE status = 'in_progress'");
                        echo $result->fetch_assoc()['count'];
                        ?>
                    </h3>
                    <p>In Progress</p>
                    <div class="eco-progress">
                        <div class="eco-progress-bar" style="width: 50%"></div>
                    </div>
                </div>
                <div class="eco-stat-card" onclick="window.location.href='?action=reports&filter=completed'">
                    <i class="fas fa-check-circle eco-icon resolved"></i>
                    <h3>
                        <?php 
                        $result = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE status = 'completed'");
                        echo $result->fetch_assoc()['count'];
                        ?>
                    </h3>
                    <p>Clean Areas</p>
                    <div class="eco-progress">
                        <div class="eco-progress-bar" style="width: 85%"></div>
                    </div>
                </div>
                <div class="eco-stat-card" onclick="window.location.href='?action=reports'">
                    <i class="fas fa-users eco-icon community"></i>
                    <h3>
                        <?php 
                        $result = $conn->query("SELECT COUNT(*) as count FROM users WHERE status = 'active'");
                        echo $result->fetch_assoc()['count'];
                        ?>
                    </h3>
                    <p>Eco-Warriors</p>
                    <div class="eco-progress">
                        <div class="eco-progress-bar" style="width: 90%"></div>
                    </div>
                </div>
            </div>

            <div class="environmental-tips">
                <h2><i class="fas fa-lightbulb"></i> Eco-Friendly Tips</h2>
                <div class="tips-grid">
                    <div class="tip-card">
                        <i class="fas fa-recycle"></i>
                        <h4>Proper Segregation</h4>
                        <p>Separate biodegradable, non-biodegradable, and recyclable waste</p>
                    </div>
                    <div class="tip-card">
                        <i class="fas fa-tree"></i>
                        <h4>Plant More Trees</h4>
                        <p>Join community tree planting activities</p>
                    </div>
                    <div class="tip-card">
                        <i class="fas fa-bicycle"></i>
                        <h4>Reduce Carbon</h4>
                        <p>Walk or bike instead of driving short distances</p>
                    </div>
                    <div class="tip-card">
                        <i class="fas fa-tint"></i>
                        <h4>Save Water</h4>
                        <p>Fix leaks and use water efficiently</p>
                    </div>
                </div>
            </div>

            <div class="recent-reports">
                <h2><i class="fas fa-history"></i> Recent Environmental Reports</h2>
                <?php
                $sql = "SELECT wr.*, u.username, u.full_name FROM waste_reports wr 
                        JOIN users u ON wr.user_id = u.id 
                        WHERE wr.status != 'cancelled'
                        ORDER BY wr.reported_at DESC LIMIT 6";
                $result = $conn->query($sql);
                
                if ($result->num_rows > 0) {
                    echo '<div class="reports-grid">';
                    while($row = $result->fetch_assoc()) {
                        echo '<div class="eco-report-card" onclick="window.location.href=\'?action=report_detail&id=' . $row['id'] . '\'">';
                        echo '<div class="report-header">';
                        echo '<span class="report-status ' . $row['status'] . '">' . ucfirst(str_replace('_', ' ', $row['status'])) . '</span>';
                        echo '<span class="waste-type">' . $row['waste_type'] . '</span>';
                        echo '</div>';
                        echo '<h4>' . htmlspecialchars($row['title']) . '</h4>';
                        echo '<p class="report-location"><i class="fas fa-map-marker-alt"></i> ' . htmlspecialchars($row['location']) . '</p>';
                        echo '<p class="report-description">' . substr(htmlspecialchars($row['description']), 0, 100) . '...</p>';
                        echo '<div class="report-footer">';
                        echo '<span><i class="fas fa-user"></i> ' . htmlspecialchars($row['full_name']) . '</span>';
                        echo '<span><i class="fas fa-calendar"></i> ' . date('M d, Y', strtotime($row['reported_at'])) . '</span>';
                        echo '</div>';
                        echo '</div>';
                    }
                    echo '</div>';
                } else {
                    echo '<p class="no-data">No reports yet. Be the first to report a waste issue!</p>';
                }
                ?>
                <div class="view-all">
                    <a href="?action=reports" class="btn btn-primary">View All Environmental Reports <i class="fas fa-arrow-right"></i></a>
                </div>
            </div>

            <div class="community-impact">
                <h2><i class="fas fa-chart-line"></i> Our Environmental Impact</h2>
                <div class="impact-stats">
                    <div class="impact-stat">
                        <i class="fas fa-trash-restore"></i>
                        <div>
                            <h3>
                                <?php 
                                $result = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE status = 'completed'");
                                echo $result->fetch_assoc()['count'];
                                ?>
                            </h3>
                            <p>Areas Cleaned</p>
                        </div>
                    </div>
                    <div class="impact-stat">
                        <i class="fas fa-leaf"></i>
                        <div>
                            <h3>
                                <?php 
                                $carbon_saved = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE status = 'completed'")->fetch_assoc()['count'] * 50;
                                echo $carbon_saved;
                                ?>kg
                            </h3>
                            <p>Carbon Reduced</p>
                        </div>
                    </div>
                    <div class="impact-stat">
                        <i class="fas fa-recycle"></i>
                        <div>
                            <h3>
                                <?php 
                                $result = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE waste_type IN ('plastic', 'paper', 'metal', 'glass') AND status = 'completed'");
                                echo $result->fetch_assoc()['count'];
                                ?>
                            </h3>
                            <p>Items Recycled</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <footer class="footer">
            <div class="footer-content">
                <div class="footer-section">
                    <h3><i class="fas fa-leaf"></i> Healthy Environment</h3>
                    <p>Waste Management System</p>
                    <p>Barangay Lower Calarian</p>
                    <p>Zamboanga City, Philippines</p>
                </div>
                <div class="footer-section">
                    <h3>Green Links</h3>
                    <a href="?action=home">Home</a>
                    <a href="?action=reports">Environmental Reports</a>
                    <?php if (isLoggedIn()): ?>
                        <a href="?action=dashboard">Eco-Dashboard</a>
                    <?php endif; ?>
                </div>
                <div class="footer-section">
                    <h3>Contact Us</h3>
                    <p><i class="fas fa-envelope"></i> eco@lowercalarian.brgy.gov.ph</p>
                    <p><i class="fas fa-phone"></i> (062) 991-1234</p>
                    <p><i class="fas fa-clock"></i> Mon-Fri: 8AM-5PM</p>
                </div>
                <div class="footer-section">
                    <h3>Follow Our Green Journey</h3>
                    <div class="social-icons">
                        <a href="#"><i class="fab fa-facebook"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                        <a href="#"><i class="fab fa-youtube"></i></a>
                    </div>
                </div>
            </div>
            <div class="footer-bottom">
                <p>&copy; 2024 Healthy Environment Initiative. All rights reserved.</p>
                <p class="eco-message"><i class="fas fa-recycle"></i> Together for a cleaner, healthier planet</p>
            </div>
        </footer>
        
        <script>
            <?php echo getHealthyEnvironmentJS(); ?>
        </script>
    </body>
    </html>
    <?php
}

function showDashboard() {
    global $conn;
    requireLogin();
    $user_id = $_SESSION['user_id'];
    $role = getUserRole();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Eco-Dashboard - Healthy Environment Waste Management</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            <?php echo getHealthyEnvironmentCSS(); ?>
        </style>
    </head>
    <body class="dashboard-page">
        <!-- Nature Background Elements -->
        <div class="nature-background">
            <div class="leaf leaf4"></div>
            <div class="leaf leaf5"></div>
            <div class="bubble bubble4"></div>
            <div class="bubble bubble5"></div>
        </div>

        <nav class="navbar">
            <div class="nav-container">
                <div class="logo" onclick="window.location.href='?action=home'">
                    <i class="fas fa-leaf"></i>
                    <span>Eco-Dashboard<br><small>Welcome, <?php echo $_SESSION['full_name']; ?></small></span>
                </div>
                <div class="nav-links">
                    <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                    <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                    <a href="?action=dashboard" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                    <a href="?action=profile"><i class="fas fa-user"></i> Profile</a>
                    <?php if ($role == 'admin' || $role == 'staff'): ?>
                        <a href="?action=manage_users"><i class="fas fa-users-cog"></i> Manage Users</a>
                    <?php endif; ?>
                    <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
                <button class="mobile-menu-btn" onclick="toggleMobileMenu()">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            <div class="mobile-menu" id="mobileMenu">
                <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                <a href="?action=dashboard" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="?action=profile"><i class="fas fa-user"></i> Profile</a>
                <?php if ($role == 'admin' || $role == 'staff'): ?>
                    <a href="?action=manage_users"><i class="fas fa-users-cog"></i> Manage Users</a>
                <?php endif; ?>
                <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </nav>

        <div class="container">
            <?php displayMessages(); ?>
            
            <div class="dashboard-header">
                <h1><i class="fas fa-tachometer-alt"></i> Eco-Dashboard</h1>
                <p>Welcome to your environmental management dashboard, <?php echo $_SESSION['full_name']; ?>!</p>
                <div class="role-badge <?php echo $role; ?>">
                    <i class="fas fa-user-tag"></i> <?php echo ucfirst($role); ?>
                </div>
            </div>

            <div class="dashboard-actions">
                <a href="?action=create_report" class="eco-action-card">
                    <i class="fas fa-plus-circle"></i>
                    <h3>Report Waste Issue</h3>
                    <p>Submit a new environmental report</p>
                </a>
                <a href="?action=my_reports" class="eco-action-card">
                    <i class="fas fa-list"></i>
                    <h3>My Reports</h3>
                    <p>View your submitted environmental reports</p>
                </a>
                <a href="?action=reports" class="eco-action-card">
                    <i class="fas fa-trash-alt"></i>
                    <h3>All Reports</h3>
                    <p>Browse community environmental reports</p>
                </a>
                <a href="?action=profile" class="eco-action-card">
                    <i class="fas fa-user-edit"></i>
                    <h3>Edit Profile</h3>
                    <p>Update your information</p>
                </a>
            </div>

            <div class="eco-dashboard-stats">
                <div class="eco-stat-card" onclick="window.location.href='?action=my_reports'">
                    <i class="fas fa-file-alt"></i>
                    <div>
                        <h3>
                            <?php 
                            $result = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE user_id = '$user_id'");
                            echo $result->fetch_assoc()['count'];
                            ?>
                        </h3>
                        <p>My Environmental Reports</p>
                    </div>
                </div>
                <div class="eco-stat-card" onclick="window.location.href='?action=my_reports&filter=pending'">
                    <i class="fas fa-clock"></i>
                    <div>
                        <h3>
                            <?php 
                            $result = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE user_id = '$user_id' AND status = 'pending'");
                            echo $result->fetch_assoc()['count'];
                            ?>
                        </h3>
                        <p>Pending</p>
                    </div>
                </div>
                <div class="eco-stat-card" onclick="window.location.href='?action=my_reports&filter=completed'">
                    <i class="fas fa-check-circle"></i>
                    <div>
                        <h3>
                            <?php 
                            $result = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE user_id = '$user_id' AND status = 'completed'");
                            echo $result->fetch_assoc()['count'];
                            ?>
                        </h3>
                        <p>Completed</p>
                    </div>
                </div>
                <div class="eco-stat-card">
                    <i class="fas fa-leaf"></i>
                    <div>
                        <h3>
                            <?php 
                            $carbon_saved = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE user_id = '$user_id' AND status = 'completed'")->fetch_assoc()['count'] * 50;
                            echo $carbon_saved;
                            ?>kg
                        </h3>
                        <p>Carbon Reduced</p>
                    </div>
                </div>
            </div>

            <?php if ($role == 'staff' || $role == 'admin'): ?>
            <div class="eco-staff-section">
                <h2><i class="fas fa-tasks"></i> Environmental Actions</h2>
                <div class="eco-staff-actions">
                    <?php
                    $pending_reports = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE status = 'pending'")->fetch_assoc()['count'];
                    $in_progress_reports = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE status = 'in_progress'")->fetch_assoc()['count'];
                    ?>
                    <div class="eco-staff-stat" onclick="window.location.href='?action=reports&filter=pending'">
                        <h3><?php echo $pending_reports; ?></h3>
                        <p>Pending Reports</p>
                    </div>
                    <div class="eco-staff-stat" onclick="window.location.href='?action=reports&filter=in_progress'">
                        <h3><?php echo $in_progress_reports; ?></h3>
                        <p>In Progress</p>
                    </div>
                    <?php if ($role == 'admin'): ?>
                    <div class="eco-staff-stat" onclick="window.location.href='?action=manage_users'">
                        <h3>
                            <?php 
                            $total_users = $conn->query("SELECT COUNT(*) as count FROM users")->fetch_assoc()['count'];
                            echo $total_users;
                            ?>
                        </h3>
                        <p>Eco-Warriors</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="eco-achievements">
                <h2><i class="fas fa-trophy"></i> Your Environmental Achievements</h2>
                <div class="achievements-grid">
                    <?php
                    $user_reports = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE user_id = '$user_id'")->fetch_assoc()['count'];
                    $user_completed = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE user_id = '$user_id' AND status = 'completed'")->fetch_assoc()['count'];
                    ?>
                    <div class="achievement-card <?php echo $user_reports >= 1 ? 'unlocked' : 'locked'; ?>">
                        <i class="fas fa-star"></i>
                        <h4>First Report</h4>
                        <p>Submit your first environmental report</p>
                        <?php if ($user_reports >= 1): ?>
                            <span class="achievement-badge unlocked">Unlocked</span>
                        <?php else: ?>
                            <span class="achievement-badge locked">Locked</span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="achievement-card <?php echo $user_completed >= 5 ? 'unlocked' : 'locked'; ?>">
                        <i class="fas fa-medal"></i>
                        <h4>Clean-up Expert</h4>
                        <p>Complete 5 environmental reports</p>
                        <?php if ($user_completed >= 5): ?>
                            <span class="achievement-badge unlocked">Unlocked</span>
                        <?php else: ?>
                            <span class="achievement-badge locked">Locked</span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="achievement-card <?php echo $user_completed >= 10 ? 'unlocked' : 'locked'; ?>">
                        <i class="fas fa-crown"></i>
                        <h4>Eco-Champion</h4>
                        <p>Complete 10 environmental reports</p>
                        <?php if ($user_completed >= 10): ?>
                            <span class="achievement-badge unlocked">Unlocked</span>
                        <?php else: ?>
                            <span class="achievement-badge locked">Locked</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="recent-activity">
                <h2><i class="fas fa-history"></i> Recent Environmental Activity</h2>
                <?php
                $sql = "SELECT wr.*, u.username FROM waste_reports wr 
                        JOIN users u ON wr.user_id = u.id 
                        WHERE wr.status != 'cancelled'
                        ORDER BY wr.reported_at DESC LIMIT 8";
                $result = $conn->query($sql);
                
                if ($result->num_rows > 0) {
                    echo '<div class="reports-grid">';
                    while($row = $result->fetch_assoc()) {
                        echo '<div class="eco-report-card" onclick="window.location.href=\'?action=report_detail&id=' . $row['id'] . '\'">';
                        echo '<div class="report-header">';
                        echo '<span class="report-status ' . $row['status'] . '">' . ucfirst(str_replace('_', ' ', $row['status'])) . '</span>';
                        echo '<span class="waste-type">' . $row['waste_type'] . '</span>';
                        echo '</div>';
                        echo '<h4>' . htmlspecialchars($row['title']) . '</h4>';
                        echo '<p class="report-location"><i class="fas fa-map-marker-alt"></i> ' . htmlspecialchars($row['location']) . '</p>';
                        echo '<div class="report-footer">';
                        echo '<span><i class="fas fa-user"></i> ' . htmlspecialchars($row['username']) . '</span>';
                        echo '<span><i class="fas fa-calendar"></i> ' . date('M d, Y', strtotime($row['reported_at'])) . '</span>';
                        echo '</div>';
                        echo '</div>';
                    }
                    echo '</div>';
                } else {
                    echo '<p class="no-data">No recent environmental activity</p>';
                }
                ?>
            </div>
        </div>
        
        <script>
            <?php echo getHealthyEnvironmentJS(); ?>
        </script>
    </body>
    </html>
    <?php
}

function showReports() {
    global $conn;
    $filter = $_GET['filter'] ?? 'all';
    $search = $_GET['search'] ?? '';
    $page = $_GET['page'] ?? 1;
    $per_page = 9;
    $offset = ($page - 1) * $per_page;
    
    $sql = "SELECT wr.*, u.username, u.full_name FROM waste_reports wr 
            JOIN users u ON wr.user_id = u.id WHERE 1=1";
    
    if ($filter != 'all') {
        $sql .= " AND wr.status = '$filter'";
    }
    
    if (!empty($search)) {
        $sql .= " AND (wr.title LIKE '%$search%' OR wr.description LIKE '%$search%' OR wr.location LIKE '%$search%' OR u.full_name LIKE '%$search%')";
    }
    
    $sql .= " ORDER BY wr.reported_at DESC";
    
    // Get total count for pagination
    $count_sql = str_replace("SELECT wr.*, u.username, u.full_name", "SELECT COUNT(*) as total", $sql);
    $count_result = $conn->query($count_sql);
    $total_rows = $count_result->fetch_assoc()['total'];
    $total_pages = ceil($total_rows / $per_page);
    
    // Add pagination to main query
    $sql .= " LIMIT $per_page OFFSET $offset";
    $result = $conn->query($sql);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Environmental Reports - Healthy Environment Waste Management</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            <?php echo getHealthyEnvironmentCSS(); ?>
        </style>
    </head>
    <body class="reports-page">
        <!-- Nature Background Elements -->
        <div class="nature-background">
            <div class="leaf leaf6"></div>
            <div class="leaf leaf7"></div>
            <div class="bubble bubble6"></div>
        </div>

        <nav class="navbar">
            <div class="nav-container">
                <div class="logo" onclick="window.location.href='?action=home'">
                    <i class="fas fa-leaf"></i>
                    <span>Environmental Reports<br><small>Community Environmental Reports</small></span>
                </div>
                <div class="nav-links">
                    <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                    <a href="?action=reports" class="active"><i class="fas fa-trash-alt"></i> Reports</a>
                    <?php if (isLoggedIn()): ?>
                        <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                        <a href="?action=create_report" class="btn-new-report"><i class="fas fa-plus-circle"></i> New Report</a>
                        <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                    <?php else: ?>
                        <a href="?action=login" class="btn-login"><i class="fas fa-sign-in-alt"></i> Login</a>
                    <?php endif; ?>
                </div>
                <button class="mobile-menu-btn" onclick="toggleMobileMenu()">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            <div class="mobile-menu" id="mobileMenu">
                <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                <a href="?action=reports" class="active"><i class="fas fa-trash-alt"></i> Reports</a>
                <?php if (isLoggedIn()): ?>
                    <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                    <a href="?action=create_report" class="btn-new-report"><i class="fas fa-plus-circle"></i> New Report</a>
                    <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                <?php else: ?>
                    <a href="?action=login" class="btn-login"><i class="fas fa-sign-in-alt"></i> Login</a>
                <?php endif; ?>
            </div>
        </nav>

        <div class="container">
            <?php displayMessages(); ?>
            
            <div class="page-header">
                <h1><i class="fas fa-trash-alt"></i> Environmental Reports</h1>
                <p>Browse and monitor environmental reports in Barangay Lower Calarian</p>
            </div>

            <div class="eco-filters-section">
                <form method="GET" class="eco-filter-form" id="filterForm">
                    <input type="hidden" name="action" value="reports">
                    <div class="eco-filter-group">
                        <label><i class="fas fa-filter"></i> Filter by Status:</label>
                        <select name="filter" id="filterSelect" class="eco-select">
                            <option value="all" <?php echo $filter == 'all' ? 'selected' : ''; ?>>All Reports</option>
                            <option value="pending" <?php echo $filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="in_progress" <?php echo $filter == 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                            <option value="completed" <?php echo $filter == 'completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="cancelled" <?php echo $filter == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>
                    <div class="eco-search-group">
                        <input type="text" name="search" placeholder="Search environmental reports..." value="<?php echo htmlspecialchars($search); ?>" 
                               id="searchInput" class="eco-search">
                        <button type="submit" class="eco-search-btn"><i class="fas fa-search"></i></button>
                    </div>
                </form>
                <?php if (isLoggedIn()): ?>
                    <a href="?action=create_report" class="btn btn-primary">
                        <i class="fas fa-plus-circle"></i> Submit Environmental Report
                    </a>
                <?php endif; ?>
            </div>

            <div class="eco-reports-grid">
                <?php
                if ($result->num_rows > 0) {
                    while($row = $result->fetch_assoc()) {
                        echo '<div class="eco-report-card-large" onclick="window.location.href=\'?action=report_detail&id=' . $row['id'] . '\'">';
                        if ($row['image_url']) {
                            echo '<div class="eco-report-image" style="background-image: url(\'' . $row['image_url'] . '\')"></div>';
                        }
                        echo '<div class="eco-report-content">';
                        echo '<div class="report-header">';
                        echo '<span class="report-status ' . $row['status'] . '">' . ucfirst(str_replace('_', ' ', $row['status'])) . '</span>';
                        echo '<span class="waste-type">' . $row['waste_type'] . '</span>';
                        echo '</div>';
                        echo '<h4>' . htmlspecialchars($row['title']) . '</h4>';
                        echo '<p class="report-location"><i class="fas fa-map-marker-alt"></i> ' . htmlspecialchars($row['location']) . '</p>';
                        echo '<p class="report-description">' . htmlspecialchars(substr($row['description'], 0, 150)) . '...</p>';
                        echo '<div class="report-footer">';
                        echo '<span><i class="fas fa-user"></i> ' . htmlspecialchars($row['full_name']) . '</span>';
                        echo '<span><i class="fas fa-calendar"></i> ' . date('M d, Y', strtotime($row['reported_at'])) . '</span>';
                        echo '</div>';
                        echo '</div>';
                        echo '</div>';
                    }
                } else {
                    echo '<div class="no-data">';
                    echo '<i class="fas fa-inbox fa-3x"></i>';
                    echo '<h3>No environmental reports found</h3>';
                    echo '<p>Be the first to report an environmental issue in our community!</p>';
                    if (isLoggedIn()) {
                        echo '<a href="?action=create_report" class="btn btn-primary">Submit First Environmental Report</a>';
                    } else {
                        echo '<a href="?action=login" class="btn btn-primary">Login to Report</a>';
                    }
                    echo '</div>';
                }
                ?>
            </div>

            <?php if ($total_pages > 1): ?>
            <div class="eco-pagination">
                <?php if ($page > 1): ?>
                    <a href="?action=reports&filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&page=<?php echo $page-1; ?>" 
                       class="btn btn-secondary">
                        <i class="fas fa-chevron-left"></i> Previous
                    </a>
                <?php endif; ?>
                
                <span class="page-info">Page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
                
                <?php if ($page < $total_pages): ?>
                    <a href="?action=reports&filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&page=<?php echo $page+1; ?>" 
                       class="btn btn-primary">
                        Next <i class="fas fa-chevron-right"></i>
                    </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        
        <script>
            <?php echo getHealthyEnvironmentJS(); ?>
            // Add real-time search functionality
            document.getElementById('filterSelect').addEventListener('change', function() {
                document.getElementById('filterForm').submit();
            });
            
            document.getElementById('searchInput').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    document.getElementById('filterForm').submit();
                }
            });
        </script>
    </body>
    </html>
    <?php
}

function showReportDetail() {
    global $conn;
    $report_id = $_GET['id'] ?? 0;
    
    $sql = "SELECT wr.*, u.username, u.full_name, u.profile_image 
            FROM waste_reports wr 
            JOIN users u ON wr.user_id = u.id 
            WHERE wr.id = '$report_id'";
    $result = $conn->query($sql);
    
    if ($result->num_rows == 0) {
        $_SESSION['error'] = "Environmental report not found!";
        header("Location: ?action=reports");
        exit();
    }
    
    $report = $result->fetch_assoc();
    
    // Get comments for this report
    $comments_sql = "SELECT c.*, u.username, u.full_name, u.profile_image 
                     FROM comments c 
                     JOIN users u ON c.user_id = u.id 
                     WHERE c.report_id = '$report_id' 
                     ORDER BY c.created_at ASC";
    $comments_result = $conn->query($comments_sql);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Environmental Report Details - Healthy Environment Waste Management</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            <?php echo getHealthyEnvironmentCSS(); ?>
        </style>
    </head>
    <body class="report-detail-page">
        <!-- Nature Background Elements -->
        <div class="nature-background">
            <div class="leaf leaf8"></div>
            <div class="leaf leaf9"></div>
            <div class="bubble bubble7"></div>
            <div class="bubble bubble8"></div>
        </div>

        <nav class="navbar">
            <div class="nav-container">
                <div class="logo" onclick="window.location.href='?action=home'">
                    <i class="fas fa-leaf"></i>
                    <span>Report Details<br><small>Environmental Report #<?php echo $report_id; ?></small></span>
                </div>
                <div class="nav-links">
                    <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                    <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                    <?php if (isLoggedIn()): ?>
                        <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                        <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                    <?php else: ?>
                        <a href="?action=login" class="btn-login"><i class="fas fa-sign-in-alt"></i> Login</a>
                    <?php endif; ?>
                </div>
                <button class="mobile-menu-btn" onclick="toggleMobileMenu()">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            <div class="mobile-menu" id="mobileMenu">
                <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                <?php if (isLoggedIn()): ?>
                    <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                    <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                <?php else: ?>
                    <a href="?action=login" class="btn-login"><i class="fas fa-sign-in-alt"></i> Login</a>
                <?php endif; ?>
            </div>
        </nav>

        <div class="container">
            <?php displayMessages(); ?>
            
            <div class="eco-report-detail-container">
                <div class="eco-report-detail-header">
                    <a href="?action=reports" class="btn-back"><i class="fas fa-arrow-left"></i> Back to Environmental Reports</a>
                    <?php if (isLoggedIn() && ($_SESSION['user_id'] == $report['user_id'] || getUserRole() == 'admin')): ?>
                        <button onclick="confirmDelete(<?php echo $report_id; ?>)" class="btn-delete">
                            <i class="fas fa-trash"></i> Delete Report
                        </button>
                    <?php endif; ?>
                </div>

                <div class="eco-report-detail-card">
                    <div class="eco-report-meta">
                        <span class="report-status-large <?php echo $report['status']; ?>">
                            <?php echo ucfirst(str_replace('_', ' ', $report['status'])); ?>
                        </span>
                        <span class="waste-type-large"><?php echo $report['waste_type']; ?></span>
                        <span class="report-date">
                            <i class="fas fa-calendar"></i> <?php echo date('F j, Y g:i A', strtotime($report['reported_at'])); ?>
                        </span>
                        <?php if ($report['resolved_date']): ?>
                            <span class="resolved-date">
                                <i class="fas fa-check-circle"></i> Resolved: <?php echo date('F j, Y', strtotime($report['resolved_date'])); ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <h1 class="eco-report-title"><?php echo htmlspecialchars($report['title']); ?></h1>
                    
                    <div class="eco-report-author">
                        <div class="author-info">
                            <div class="author-avatar">
                                <i class="fas fa-user"></i>
                            </div>
                            <div>
                                <h4><?php echo htmlspecialchars($report['full_name']); ?></h4>
                                <p>@<?php echo htmlspecialchars($report['username']); ?></p>
                            </div>
                        </div>
                        <div class="report-location-detail">
                            <i class="fas fa-map-marker-alt"></i>
                            <span><?php echo htmlspecialchars($report['location']); ?></span>
                        </div>
                    </div>

                    <?php if ($report['image_url']): ?>
                        <div class="eco-report-image-large">
                            <img src="<?php echo $report['image_url']; ?>" alt="Environmental Report Image" onclick="openImageModal('<?php echo $report['image_url']; ?>')">
                        </div>
                    <?php endif; ?>

                    <div class="eco-report-description-full">
                        <h3><i class="fas fa-align-left"></i> Environmental Description</h3>
                        <p><?php echo nl2br(htmlspecialchars($report['description'])); ?></p>
                    </div>

                    <div class="eco-impact-calculator">
                        <h3><i class="fas fa-calculator"></i> Environmental Impact</h3>
                        <div class="impact-calculations">
                            <div class="impact-calculation">
                                <i class="fas fa-tree"></i>
                                <div>
                                    <h4>Carbon Reduced</h4>
                                    <p><?php echo $report['status'] == 'completed' ? '50kg' : '0kg'; ?> CO₂</p>
                                </div>
                            </div>
                            <div class="impact-calculation">
                                <i class="fas fa-recycle"></i>
                                <div>
                                    <h4>Recycling Potential</h4>
                                    <p><?php echo in_array($report['waste_type'], ['plastic', 'paper', 'metal', 'glass']) ? 'High' : 'Medium'; ?></p>
                                </div>
                            </div>
                            <div class="impact-calculation">
                                <i class="fas fa-seedling"></i>
                                <div>
                                    <h4>Eco-Rating</h4>
                                    <p><?php echo $report['status'] == 'completed' ? '★★★★☆' : '★★☆☆☆'; ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if (getUserRole() == 'staff' || getUserRole() == 'admin'): ?>
                    <div class="eco-status-update-section">
                        <h3><i class="fas fa-edit"></i> Update Environmental Status</h3>
                        <form method="POST" action="?action=update_report_status" id="statusForm">
                            <input type="hidden" name="action" value="update_report_status">
                            <input type="hidden" name="report_id" value="<?php echo $report_id; ?>">
                            <div class="eco-status-selector">
                                <select name="status" id="statusSelect" required class="eco-select">
                                    <option value="pending" <?php echo $report['status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="in_progress" <?php echo $report['status'] == 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                    <option value="completed" <?php echo $report['status'] == 'completed' ? 'selected' : ''; ?>>Completed</option>
                                    <option value="cancelled" <?php echo $report['status'] == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                </select>
                                <button type="submit" class="btn btn-primary">Update Environmental Status</button>
                            </div>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="eco-comments-section">
                    <h2><i class="fas fa-comments"></i> Environmental Discussion</h2>
                    
                    <?php if (isLoggedIn()): ?>
                    <div class="eco-comment-form">
                        <form method="POST" action="?action=add_comment" id="commentForm">
                            <input type="hidden" name="action" value="add_comment">
                            <input type="hidden" name="report_id" value="<?php echo $report_id; ?>">
                            <div class="form-group">
                                <select name="comment_type" class="eco-select">
                                    <option value="general">General Comment</option>
                                    <option value="suggestion">Environmental Suggestion</option>
                                    <option value="solution">Clean-up Solution</option>
                                    <option value="appreciation">Appreciation</option>
                                </select>
                            </div>
                            <textarea name="comment" placeholder="Share your environmental thoughts or suggestions..." required id="commentText"></textarea>
                            <button type="submit" class="btn btn-primary">Post Environmental Comment</button>
                        </form>
                    </div>
                    <?php else: ?>
                    <div class="login-prompt">
                        <p><a href="?action=login">Login</a> to join the environmental discussion and post comments.</p>
                    </div>
                    <?php endif; ?>

                    <div class="eco-comments-list" id="commentsList">
                        <?php
                        if ($comments_result->num_rows > 0) {
                            while($comment = $comments_result->fetch_assoc()) {
                                $comment_type_class = '';
                                $comment_type_icon = '';
                                switch($comment['comment_type']) {
                                    case 'suggestion':
                                        $comment_type_class = 'suggestion-comment';
                                        $comment_type_icon = '💡';
                                        break;
                                    case 'solution':
                                        $comment_type_class = 'solution-comment';
                                        $comment_type_icon = '✅';
                                        break;
                                    case 'appreciation':
                                        $comment_type_class = 'appreciation-comment';
                                        $comment_type_icon = '🙏';
                                        break;
                                    default:
                                        $comment_type_class = 'general-comment';
                                        $comment_type_icon = '💬';
                                }
                                
                                echo '<div class="eco-comment-item ' . $comment_type_class . '">';
                                echo '<div class="comment-header">';
                                echo '<div class="comment-author">';
                                echo '<div class="comment-avatar"><i class="fas fa-user"></i></div>';
                                echo '<div>';
                                echo '<h4>' . htmlspecialchars($comment['full_name']) . ' ' . $comment_type_icon . '</h4>';
                                echo '<span class="comment-date">' . date('M j, Y g:i A', strtotime($comment['created_at'])) . '</span>';
                                echo '</div>';
                                echo '</div>';
                                echo '<span class="comment-type">' . ucfirst($comment['comment_type']) . '</span>';
                                echo '</div>';
                                echo '<div class="comment-content">';
                                echo '<p>' . nl2br(htmlspecialchars($comment['comment'])) . '</p>';
                                echo '</div>';
                                echo '</div>';
                            }
                        } else {
                            echo '<div class="no-comments">';
                            echo '<i class="fas fa-comment-slash"></i>';
                            echo '<p>No environmental comments yet. Be the first to contribute!</p>';
                            echo '</div>';
                        }
                        ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Image Modal -->
        <div class="modal" id="imageModal">
            <div class="modal-content">
                <span class="close" onclick="closeImageModal()">&times;</span>
                <img id="modalImage" src="" alt="Full Size Environmental Image">
            </div>
        </div>
        
        <script>
            <?php echo getHealthyEnvironmentJS(); ?>
            
            function confirmDelete(reportId) {
                if (confirm('Are you sure you want to delete this environmental report? This action cannot be undone.')) {
                    window.location.href = '?action=delete_report&id=' + reportId;
                }
            }
            
            function openImageModal(imageSrc) {
                document.getElementById('modalImage').src = imageSrc;
                document.getElementById('imageModal').style.display = 'flex';
            }
            
            function closeImageModal() {
                document.getElementById('imageModal').style.display = 'none';
            }
            
            // Close modal when clicking outside the image
            document.getElementById('imageModal').addEventListener('click', function(e) {
                if (e.target === this) {
                    closeImageModal();
                }
            });
            
            // Add comment form submission
            document.getElementById('commentForm')?.addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(this);
                const commentText = document.getElementById('commentText').value.trim();
                
                if (commentText.length < 3) {
                    alert('Environmental comment must be at least 3 characters long');
                    return;
                }
                
                // Submit the form
                this.submit();
            });
        </script>
    </body>
    </html>
    <?php
}

function showCreateReportForm() {
    requireLogin();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Report Environmental Issue - Healthy Environment Waste Management</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            <?php echo getHealthyEnvironmentCSS(); ?>
        </style>
    </head>
    <body class="create-report-page">
        <!-- Nature Background Elements -->
        <div class="nature-background">
            <div class="leaf leaf10"></div>
            <div class="leaf leaf11"></div>
            <div class="bubble bubble9"></div>
            <div class="bubble bubble10"></div>
        </div>

        <nav class="navbar">
            <div class="nav-container">
                <div class="logo" onclick="window.location.href='?action=home'">
                    <i class="fas fa-leaf"></i>
                    <span>Report Environmental Issue<br><small>Help keep our environment healthy</small></span>
                </div>
                <div class="nav-links">
                    <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                    <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                    <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                    <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
                <button class="mobile-menu-btn" onclick="toggleMobileMenu()">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            <div class="mobile-menu" id="mobileMenu">
                <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </nav>

        <div class="container">
            <?php displayMessages(); ?>
            
            <div class="eco-form-container">
                <div class="eco-form-header">
                    <h1><i class="fas fa-plus-circle"></i> Report Environmental Issue</h1>
                    <p>Submit a report about environmental problems in Barangay Lower Calarian</p>
                </div>

                <form method="POST" action="?action=create_report" enctype="multipart/form-data" class="eco-report-form" id="reportForm">
                    <input type="hidden" name="action" value="create_report">
                    
                    <div class="form-group">
                        <label for="title"><i class="fas fa-heading"></i> Environmental Report Title *</label>
                        <input type="text" id="title" name="title" required placeholder="e.g., Plastic waste accumulation near river"
                               maxlength="200" oninput="updateCharCount('title', 'titleCount', 200)" class="eco-input">
                        <small class="char-count" id="titleCount">0/200 characters</small>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="location"><i class="fas fa-map-marker-alt"></i> Location *</label>
                            <input type="text" id="location" name="location" required placeholder="e.g., Lower Calarian River, Zone 3" class="eco-input">
                        </div>
                        <div class="form-group">
                            <label for="waste_type"><i class="fas fa-trash"></i> Waste Type *</label>
                            <select id="waste_type" name="waste_type" required class="eco-select">
                                <option value="">Select environmental waste type</option>
                                <option value="plastic">Plastic Waste (Bottles, bags, packaging)</option>
                                <option value="organic">Organic Waste (Food waste, leaves)</option>
                                <option value="paper">Paper Waste (Newspapers, cardboard)</option>
                                <option value="metal">Metal Waste (Cans, scraps)</option>
                                <option value="glass">Glass Waste (Bottles, broken glass)</option>
                                <option value="hazardous">Hazardous Waste (Batteries, chemicals)</option>
                                <option value="mixed">Mixed Waste (Various types mixed)</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="description"><i class="fas fa-align-left"></i> Environmental Description *</label>
                        <textarea id="description" name="description" rows="5" required 
                                  placeholder="Describe the environmental issue in detail..." 
                                  maxlength="1000" oninput="updateCharCount('description', 'descCount', 1000)" class="eco-textarea"></textarea>
                        <small class="char-count" id="descCount">0/1000 characters</small>
                    </div>

                    <div class="form-group">
                        <label for="report_image"><i class="fas fa-camera"></i> Upload Environmental Photo (Optional)</label>
                        <div class="eco-file-upload">
                            <input type="file" id="report_image" name="report_image" accept="image/*" 
                                   onchange="previewImage(event)">
                            <label for="report_image" class="eco-file-upload-label">
                                <i class="fas fa-cloud-upload-alt"></i> Choose Environmental Photo
                            </label>
                            <span id="file-name">No file chosen</span>
                        </div>
                        <div id="image-preview" class="eco-image-preview"></div>
                        <small>Upload a photo of the environmental issue (Max: 5MB, JPG, PNG, GIF)</small>
                    </div>

                    <div class="form-actions">
                        <a href="?action=dashboard" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary" id="submitBtn">
                            <i class="fas fa-paper-plane"></i> Submit Environmental Report
                        </button>
                    </div>
                </form>

                <div class="eco-form-help">
                    <h3><i class="fas fa-info-circle"></i> Environmental Reporting Guidelines</h3>
                    <ul>
                        <li><i class="fas fa-check-circle"></i> Be specific about the environmental location</li>
                        <li><i class="fas fa-check-circle"></i> Provide clear environmental descriptions</li>
                        <li><i class="fas fa-check-circle"></i> Upload environmental photos if possible</li>
                        <li><i class="fas fa-check-circle"></i> Report only actual environmental issues</li>
                        <li><i class="fas fa-check-circle"></i> Help us maintain a healthy environment</li>
                    </ul>
                </div>
            </div>
        </div>
        
        <script>
            <?php echo getHealthyEnvironmentJS(); ?>
            
            function updateCharCount(inputId, countId, maxLength) {
                const input = document.getElementById(inputId);
                const count = document.getElementById(countId);
                const length = input.value.length;
                count.textContent = length + '/' + maxLength + ' characters';
                
                if (length > maxLength * 0.9) {
                    count.style.color = '#e74c3c';
                } else if (length > maxLength * 0.75) {
                    count.style.color = '#f39c12';
                } else {
                    count.style.color = '#27ae60';
                }
            }
            
            function previewImage(event) {
                const input = event.target;
                const fileName = input.files[0]?.name || 'No file chosen';
                document.getElementById('file-name').textContent = fileName;
                
                const preview = document.getElementById('image-preview');
                preview.innerHTML = '';
                
                if (input.files && input.files[0]) {
                    const reader = new FileReader();
                    
                    reader.onload = function(e) {
                        const img = document.createElement('img');
                        img.src = e.target.result;
                        img.style.maxWidth = '200px';
                        img.style.maxHeight = '200px';
                        img.style.borderRadius = '10px';
                        img.style.marginTop = '10px';
                        img.style.border = '3px solid #27ae60';
                        preview.appendChild(img);
                    }
                    
                    reader.readAsDataURL(input.files[0]);
                }
            }
            
            // Initialize character counts
            document.addEventListener('DOMContentLoaded', function() {
                updateCharCount('title', 'titleCount', 200);
                updateCharCount('description', 'descCount', 1000);
            });
        </script>
    </body>
    </html>
    <?php
}

function showProfile() {
    global $conn;
    requireLogin();
    
    $user_id = $_SESSION['user_id'];
    $sql = "SELECT * FROM users WHERE id = '$user_id'";
    $result = $conn->query($sql);
    $user = $result->fetch_assoc();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>My Eco-Profile - Healthy Environment Waste Management</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            <?php echo getHealthyEnvironmentCSS(); ?>
        </style>
    </head>
    <body class="profile-page">
        <!-- Nature Background Elements -->
        <div class="nature-background">
            <div class="leaf leaf12"></div>
            <div class="leaf leaf13"></div>
            <div class="bubble bubble11"></div>
        </div>

        <nav class="navbar">
            <div class="nav-container">
                <div class="logo" onclick="window.location.href='?action=home'">
                    <i class="fas fa-leaf"></i>
                    <span>My Eco-Profile<br><small>Environmental Account Settings</small></span>
                </div>
                <div class="nav-links">
                    <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                    <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                    <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                    <a href="?action=profile" class="active"><i class="fas fa-user"></i> Profile</a>
                    <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
                <button class="mobile-menu-btn" onclick="toggleMobileMenu()">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            <div class="mobile-menu" id="mobileMenu">
                <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="?action=profile" class="active"><i class="fas fa-user"></i> Profile</a>
                <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </nav>

        <div class="container">
            <?php displayMessages(); ?>
            
            <div class="eco-profile-container">
                <div class="eco-profile-sidebar">
                    <div class="eco-profile-card">
                        <div class="profile-avatar">
                            <i class="fas fa-user-circle"></i>
                        </div>
                        <h2><?php echo htmlspecialchars($user['full_name']); ?></h2>
                        <p class="profile-role <?php echo $user['role']; ?>">
                            <i class="fas fa-user-tag"></i> <?php echo ucfirst($user['role']); ?>
                        </p>
                        <p class="profile-username">@<?php echo htmlspecialchars($user['username']); ?></p>
                        <p class="profile-join-date">
                            <i class="fas fa-calendar-plus"></i> Eco-Warrior since <?php echo date('F Y', strtotime($user['created_at'])); ?>
                        </p>
                    </div>

                    <div class="eco-profile-stats">
                        <?php
                        $reports_count = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE user_id = '$user_id'")->fetch_assoc()['count'];
                        $comments_count = $conn->query("SELECT COUNT(*) as count FROM comments WHERE user_id = '$user_id'")->fetch_assoc()['count'];
                        $resolved_count = $conn->query("SELECT COUNT(*) as count FROM waste_reports WHERE user_id = '$user_id' AND status = 'completed'")->fetch_assoc()['count'];
                        $carbon_saved = $resolved_count * 50;
                        ?>
                        <div class="stat-item" onclick="window.location.href='?action=my_reports'">
                            <i class="fas fa-flag"></i>
                            <div>
                                <h3><?php echo $reports_count; ?></h3>
                                <p>Environmental Reports</p>
                            </div>
                        </div>
                        <div class="stat-item">
                            <i class="fas fa-comment"></i>
                            <div>
                                <h3><?php echo $comments_count; ?></h3>
                                <p>Environmental Comments</p>
                            </div>
                        </div>
                        <div class="stat-item" onclick="window.location.href='?action=my_reports&filter=completed'">
                            <i class="fas fa-check-circle"></i>
                            <div>
                                <h3><?php echo $resolved_count; ?></h3>
                                <p>Environmental Issues Resolved</p>
                            </div>
                        </div>
                        <div class="stat-item">
                            <i class="fas fa-leaf"></i>
                            <div>
                                <h3><?php echo $carbon_saved; ?>kg</h3>
                                <p>Carbon Reduced</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="eco-profile-content">
                    <div class="profile-header">
                        <h1><i class="fas fa-user-edit"></i> Edit Eco-Profile</h1>
                        <p>Update your environmental information</p>
                    </div>

                    <form method="POST" action="?action=update_profile" class="eco-profile-form" id="profileForm">
                        <input type="hidden" name="action" value="update_profile">
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="full_name"><i class="fas fa-user"></i> Full Name *</label>
                                <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required class="eco-input">
                            </div>
                            <div class="form-group">
                                <label for="email"><i class="fas fa-envelope"></i> Email *</label>
                                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required class="eco-input">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="username"><i class="fas fa-at"></i> Username</label>
                            <input type="text" id="username" value="<?php echo htmlspecialchars($user['username']); ?>" disabled class="eco-input">
                            <small>Username cannot be changed</small>
                        </div>

                        <div class="form-group">
                            <label for="address"><i class="fas fa-home"></i> Environmental Address</label>
                            <textarea id="address" name="address" rows="3" class="eco-textarea"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                        </div>

                        <div class="form-actions">
                            <a href="?action=dashboard" class="btn btn-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Save Environmental Changes
                            </button>
                        </div>
                    </form>

                    <div class="eco-profile-section">
                        <h2><i class="fas fa-shield-alt"></i> Environmental Account Security</h2>
                        <div class="security-actions">
                            <a href="#" class="security-item" onclick="togglePasswordForm()">
                                <i class="fas fa-key"></i>
                                <div>
                                    <h3>Change Environmental Password</h3>
                                    <p>Update your account password</p>
                                </div>
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </div>
                        
                        <div class="password-form" id="passwordForm" style="display: none;">
                            <h3><i class="fas fa-key"></i> Change Environmental Password</h3>
                            <form method="POST" action="?action=change_password" id="passwordChangeForm">
                                <input type="hidden" name="action" value="change_password">
                                
                                <div class="form-group">
                                    <label for="current_password">Current Password *</label>
                                    <input type="password" id="current_password" name="current_password" required class="eco-input">
                                </div>
                                
                                <div class="form-group">
                                    <label for="new_password">New Environmental Password *</label>
                                    <input type="password" id="new_password" name="new_password" required 
                                           pattern=".{6,}" title="Password must be at least 6 characters" class="eco-input">
                                    <small>Minimum 6 characters for environmental security</small>
                                </div>
                                
                                <div class="form-group">
                                    <label for="confirm_password">Confirm New Password *</label>
                                    <input type="password" id="confirm_password" name="confirm_password" required class="eco-input">
                                </div>
                                
                                <div class="form-actions">
                                    <button type="button" class="btn btn-secondary" onclick="togglePasswordForm()">Cancel</button>
                                    <button type="submit" class="btn btn-primary">Change Environmental Password</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <script>
            <?php echo getHealthyEnvironmentJS(); ?>
            
            function togglePasswordForm() {
                const form = document.getElementById('passwordForm');
                form.style.display = form.style.display === 'none' ? 'block' : 'none';
            }
            
            document.getElementById('passwordChangeForm')?.addEventListener('submit', function(e) {
                const newPassword = document.getElementById('new_password').value;
                const confirmPassword = document.getElementById('confirm_password').value;
                
                if (newPassword !== confirmPassword) {
                    e.preventDefault();
                    alert('New environmental passwords do not match!');
                    return;
                }
                
                if (newPassword.length < 6) {
                    e.preventDefault();
                    alert('Environmental password must be at least 6 characters long!');
                    return;
                }
            });
        </script>
    </body>
    </html>
    <?php
}

function showManageUsers() {
    global $conn;
    requireRole(['admin']);
    
    $search = $_GET['search'] ?? '';
    $role_filter = $_GET['role'] ?? 'all';
    $status_filter = $_GET['status'] ?? 'all';
    $page = $_GET['page'] ?? 1;
    $per_page = 10;
    $offset = ($page - 1) * $per_page;
    
    $sql = "SELECT * FROM users WHERE 1=1";
    
    if (!empty($search)) {
        $sql .= " AND (username LIKE '%$search%' OR email LIKE '%$search%' OR full_name LIKE '%$search%')";
    }
    
    if ($role_filter != 'all') {
        $sql .= " AND role = '$role_filter'";
    }
    
    if ($status_filter != 'all') {
        $sql .= " AND status = '$status_filter'";
    }
    
    $sql .= " ORDER BY created_at DESC";
    
    // Get total count for pagination
    $count_sql = str_replace("SELECT *", "SELECT COUNT(*) as total", $sql);
    $count_result = $conn->query($count_sql);
    $total_rows = $count_result->fetch_assoc()['total'];
    $total_pages = ceil($total_rows / $per_page);
    
    // Add pagination to main query
    $sql .= " LIMIT $per_page OFFSET $offset";
    $result = $conn->query($sql);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Manage Eco-Warriors - Healthy Environment Admin Panel</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            <?php echo getHealthyEnvironmentCSS(); ?>
        </style>
    </head>
    <body class="admin-page">
        <!-- Nature Background Elements -->
        <div class="nature-background">
            <div class="leaf leaf14"></div>
            <div class="leaf leaf15"></div>
            <div class="bubble bubble12"></div>
        </div>

        <nav class="navbar">
            <div class="nav-container">
                <div class="logo" onclick="window.location.href='?action=home'">
                    <i class="fas fa-leaf"></i>
                    <span>Environmental Admin Panel<br><small>Eco-Warrior Management</small></span>
                </div>
                <div class="nav-links">
                    <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                    <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                    <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                    <a href="?action=manage_users" class="active"><i class="fas fa-users-cog"></i> Manage Eco-Warriors</a>
                    <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
                <button class="mobile-menu-btn" onclick="toggleMobileMenu()">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            <div class="mobile-menu" id="mobileMenu">
                <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="?action=manage_users" class="active"><i class="fas fa-users-cog"></i> Manage Eco-Warriors</a>
                <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </nav>

        <div class="container">
            <?php displayMessages(); ?>
            
            <div class="eco-admin-header">
                <h1><i class="fas fa-users-cog"></i> Eco-Warrior Management</h1>
                <p>Manage environmental warriors and their permissions</p>
            </div>

            <div class="eco-admin-filters">
                <form method="GET" class="eco-admin-filter-form" id="adminFilterForm">
                    <input type="hidden" name="action" value="manage_users">
                    <div class="filter-row">
                        <div class="filter-group">
                            <input type="text" name="search" placeholder="Search eco-warriors..." value="<?php echo htmlspecialchars($search); ?>" class="eco-input">
                        </div>
                        <div class="filter-group">
                            <select name="role" class="eco-select">
                                <option value="all" <?php echo $role_filter == 'all' ? 'selected' : ''; ?>>All Environmental Roles</option>
                                <option value="admin" <?php echo $role_filter == 'admin' ? 'selected' : ''; ?>>Environmental Admin</option>
                                <option value="staff" <?php echo $role_filter == 'staff' ? 'selected' : ''; ?>>Environmental Staff</option>
                                <option value="resident" <?php echo $role_filter == 'resident' ? 'selected' : ''; ?>>Environmental Resident</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <select name="status" class="eco-select">
                                <option value="all" <?php echo $status_filter == 'all' ? 'selected' : ''; ?>>All Environmental Status</option>
                                <option value="active" <?php echo $status_filter == 'active' ? 'selected' : ''; ?>>Active Eco-Warrior</option>
                                <option value="inactive" <?php echo $status_filter == 'inactive' ? 'selected' : ''; ?>>Inactive Eco-Warrior</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary">Filter Eco-Warriors</button>
                        <a href="?action=manage_users" class="btn btn-secondary">Reset Environmental Filters</a>
                    </div>
                </form>
            </div>

            <div class="eco-users-table-container">
                <table class="eco-users-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Eco-Warrior</th>
                            <th>Email</th>
                            <th>Environmental Role</th>
                            <th>Environmental Status</th>
                            <th>Joined</th>
                            <th>Environmental Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($result->num_rows > 0) {
                            while($user = $result->fetch_assoc()) {
                                echo '<tr>';
                                echo '<td>#' . $user['id'] . '</td>';
                                echo '<td>';
                                echo '<div class="user-cell">';
                                echo '<div class="user-avatar-small"><i class="fas fa-user"></i></div>';
                                echo '<div>';
                                echo '<h4>' . htmlspecialchars($user['full_name']) . '</h4>';
                                echo '<p>@' . htmlspecialchars($user['username']) . '</p>';
                                echo '</div>';
                                echo '</div>';
                                echo '</td>';
                                echo '<td>' . htmlspecialchars($user['email']) . '</td>';
                                echo '<td>';
                                echo '<form method="POST" action="?action=update_user_role" class="inline-form">';
                                echo '<input type="hidden" name="user_id" value="' . $user['id'] . '">';
                                echo '<select name="role" onchange="this.form.submit()" class="eco-role-select">';
                                echo '<option value="resident" ' . ($user['role'] == 'resident' ? 'selected' : '') . '>Environmental Resident</option>';
                                echo '<option value="staff" ' . ($user['role'] == 'staff' ? 'selected' : '') . '>Environmental Staff</option>';
                                echo '<option value="admin" ' . ($user['role'] == 'admin' ? 'selected' : '') . '>Environmental Admin</option>';
                                echo '</select>';
                                echo '</form>';
                                echo '</td>';
                                echo '<td>';
                                echo '<form method="POST" action="?action=update_user_status" class="inline-form">';
                                echo '<input type="hidden" name="user_id" value="' . $user['id'] . '">';
                                echo '<select name="status" onchange="this.form.submit()" class="eco-status-select">';
                                echo '<option value="active" ' . ($user['status'] == 'active' ? 'selected' : '') . '>Active Eco-Warrior</option>';
                                echo '<option value="inactive" ' . ($user['status'] == 'inactive' ? 'selected' : '') . '>Inactive Eco-Warrior</option>';
                                echo '</select>';
                                echo '</form>';
                                echo '</td>';
                                echo '<td>' . date('M d, Y', strtotime($user['created_at'])) . '</td>';
                                echo '<td>';
                                echo '<button onclick="viewUserEnvironmentalReports(' . $user['id'] . ')" class="btn-small btn-view" title="View Environmental Reports">';
                                echo '<i class="fas fa-eye"></i>';
                                echo '</button>';
                                echo '</td>';
                                echo '</tr>';
                            }
                        } else {
                            echo '<tr><td colspan="7" class="no-data">No eco-warriors found</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>

            <?php if ($total_pages > 1): ?>
            <div class="eco-pagination">
                <?php if ($page > 1): ?>
                    <a href="?action=manage_users&search=<?php echo urlencode($search); ?>&role=<?php echo $role_filter; ?>&status=<?php echo $status_filter; ?>&page=<?php echo $page-1; ?>" 
                       class="btn btn-secondary">
                        <i class="fas fa-chevron-left"></i> Previous
                    </a>
                <?php endif; ?>
                
                <span class="page-info">Page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
                
                <?php if ($page < $total_pages): ?>
                    <a href="?action=manage_users&search=<?php echo urlencode($search); ?>&role=<?php echo $role_filter; ?>&status=<?php echo $status_filter; ?>&page=<?php echo $page+1; ?>" 
                       class="btn btn-primary">
                        Next <i class="fas fa-chevron-right"></i>
                    </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="eco-admin-stats">
                <?php
                $total_users = $conn->query("SELECT COUNT(*) as count FROM users")->fetch_assoc()['count'];
                $active_users = $conn->query("SELECT COUNT(*) as count FROM users WHERE status = 'active'")->fetch_assoc()['count'];
                $residents = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'resident'")->fetch_assoc()['count'];
                $staff = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'staff'")->fetch_assoc()['count'];
                $admins = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'admin'")->fetch_assoc()['count'];
                ?>
                <div class="admin-stat-card" onclick="window.location.href='?action=manage_users'">
                    <i class="fas fa-users"></i>
                    <div>
                        <h3><?php echo $total_users; ?></h3>
                        <p>Total Eco-Warriors</p>
                    </div>
                </div>
                <div class="admin-stat-card" onclick="window.location.href='?action=manage_users&status=active'">
                    <i class="fas fa-user-check"></i>
                    <div>
                        <h3><?php echo $active_users; ?></h3>
                        <p>Active Eco-Warriors</p>
                    </div>
                </div>
                <div class="admin-stat-card" onclick="window.location.href='?action=manage_users&role=resident'">
                    <i class="fas fa-home"></i>
                    <div>
                        <h3><?php echo $residents; ?></h3>
                        <p>Environmental Residents</p>
                    </div>
                </div>
                <div class="admin-stat-card" onclick="window.location.href='?action=manage_users&role=staff'">
                    <i class="fas fa-user-shield"></i>
                    <div>
                        <h3><?php echo $staff; ?></h3>
                        <p>Environmental Staff</p>
                    </div>
                </div>
                <div class="admin-stat-card" onclick="window.location.href='?action=manage_users&role=admin'">
                    <i class="fas fa-crown"></i>
                    <div>
                        <h3><?php echo $admins; ?>/5</h3>
                        <p>Environmental Admins</p>
                    </div>
                </div>
            </div>
        </div>
        
        <script>
            <?php echo getHealthyEnvironmentJS(); ?>
            
            function viewUserEnvironmentalReports(userId) {
                window.open('?action=reports&user=' + userId, '_blank');
            }
        </script>
    </body>
    </html>
    <?php
}

function showMyReports() {
    global $conn;
    requireLogin();
    
    $user_id = $_SESSION['user_id'];
    $filter = $_GET['filter'] ?? 'all';
    $search = $_GET['search'] ?? '';
    $page = $_GET['page'] ?? 1;
    $per_page = 8;
    $offset = ($page - 1) * $per_page;
    
    $sql = "SELECT * FROM waste_reports WHERE user_id = '$user_id'";
    if ($filter != 'all') {
        $sql .= " AND status = '$filter'";
    }
    
    if (!empty($search)) {
        $sql .= " AND (title LIKE '%$search%' OR description LIKE '%$search%' OR location LIKE '%$search%')";
    }
    
    $sql .= " ORDER BY reported_at DESC";
    
    // Get total count for pagination
    $count_sql = str_replace("SELECT *", "SELECT COUNT(*) as total", $sql);
    $count_result = $conn->query($count_sql);
    $total_rows = $count_result->fetch_assoc()['total'];
    $total_pages = ceil($total_rows / $per_page);
    
    // Add pagination to main query
    $sql .= " LIMIT $per_page OFFSET $offset";
    $result = $conn->query($sql);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>My Environmental Reports - Healthy Environment Waste Management</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            <?php echo getHealthyEnvironmentCSS(); ?>
        </style>
    </head>
    <body class="my-reports-page">
        <!-- Nature Background Elements -->
        <div class="nature-background">
            <div class="leaf leaf16"></div>
            <div class="leaf leaf17"></div>
            <div class="bubble bubble13"></div>
        </div>

        <nav class="navbar">
            <div class="nav-container">
                <div class="logo" onclick="window.location.href='?action=home'">
                    <i class="fas fa-leaf"></i>
                    <span>My Environmental Reports<br><small>Your submitted environmental reports</small></span>
                </div>
                <div class="nav-links">
                    <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                    <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                    <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                    <a href="?action=my_reports" class="active"><i class="fas fa-list"></i> My Reports</a>
                    <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
                <button class="mobile-menu-btn" onclick="toggleMobileMenu()">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            <div class="mobile-menu" id="mobileMenu">
                <a href="?action=home"><i class="fas fa-home"></i> Home</a>
                <a href="?action=reports"><i class="fas fa-trash-alt"></i> Reports</a>
                <a href="?action=dashboard"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="?action=my_reports" class="active"><i class="fas fa-list"></i> My Reports</a>
                <a href="?action=logout" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </nav>

        <div class="container">
            <?php displayMessages(); ?>
            
            <div class="page-header">
                <h1><i class="fas fa-list"></i> My Environmental Reports</h1>
                <p>View and manage your submitted environmental reports</p>
            </div>

            <div class="eco-my-reports-filters">
                <form method="GET" class="eco-my-reports-filter-form" id="myReportsFilterForm">
                    <input type="hidden" name="action" value="my_reports">
                    <div class="eco-filter-tabs">
                        <button type="button" class="filter-tab <?php echo $filter == 'all' ? 'active' : ''; ?>" 
                                onclick="window.location.href='?action=my_reports&filter=all&search=<?php echo urlencode($search); ?>'">
                            All Environmental Reports
                        </button>
                        <button type="button" class="filter-tab <?php echo $filter == 'pending' ? 'active' : ''; ?>" 
                                onclick="window.location.href='?action=my_reports&filter=pending&search=<?php echo urlencode($search); ?>'">
                            Pending
                        </button>
                        <button type="button" class="filter-tab <?php echo $filter == 'in_progress' ? 'active' : ''; ?>" 
                                onclick="window.location.href='?action=my_reports&filter=in_progress&search=<?php echo urlencode($search); ?>'">
                            In Progress
                        </button>
                        <button type="button" class="filter-tab <?php echo $filter == 'completed' ? 'active' : ''; ?>" 
                                onclick="window.location.href='?action=my_reports&filter=completed&search=<?php echo urlencode($search); ?>'">
                            Completed
                        </button>
                    </div>
                    <div class="eco-search-group">
                        <input type="text" name="search" placeholder="Search my environmental reports..." value="<?php echo htmlspecialchars($search); ?>" class="eco-search">
                        <button type="submit" class="eco-search-btn"><i class="fas fa-search"></i></button>
                    </div>
                </form>
                <a href="?action=create_report" class="btn btn-primary">
                    <i class="fas fa-plus-circle"></i> New Environmental Report
                </a>
            </div>

            <div class="eco-reports-list">
                <?php
                if ($result->num_rows > 0) {
                    while($row = $result->fetch_assoc()) {
                        $carbon_saved = $row['status'] == 'completed' ? '50kg' : '0kg';
                        
                        echo '<div class="eco-my-report-card" onclick="window.location.href=\'?action=report_detail&id=' . $row['id'] . '\'">';
                        echo '<div class="my-report-header">';
                        echo '<h4>' . htmlspecialchars($row['title']) . '</h4>';
                        echo '<span class="report-status ' . $row['status'] . '">' . ucfirst(str_replace('_', ' ', $row['status'])) . '</span>';
                        echo '</div>';
                        echo '<p class="report-location"><i class="fas fa-map-marker-alt"></i> ' . htmlspecialchars($row['location']) . '</p>';
                        echo '<p class="report-description">' . htmlspecialchars(substr($row['description'], 0, 150)) . '...</p>';
                        echo '<div class="my-report-footer">';
                        echo '<div>';
                        echo '<span class="waste-type">' . $row['waste_type'] . '</span>';
                        echo '<span class="report-date"><i class="fas fa-calendar"></i> ' . date('M d, Y', strtotime($row['reported_at'])) . '</span>';
                        echo '<span class="carbon-saved"><i class="fas fa-leaf"></i> ' . $carbon_saved . ' CO₂ saved</span>';
                        echo '</div>';
                      if ($row['status'] == 'pending' || $_SESSION['role'] == 'admin') {
    echo '<div class="report-actions">';
    echo '<button onclick="event.stopPropagation(); confirmDelete(' . $row['id'] . ')" class="btn-small btn-danger">';
    echo '<i class="fas fa-trash"></i> Delete';
    echo '</button>';
    echo '</div>';
}
                        echo '</div>';
                        echo '</div>';
                    }
                } else {
                    echo '<div class="no-data">';
                    echo '<i class="fas fa-inbox fa-3x"></i>';
                    echo '<h3>No environmental reports found</h3>';
                    echo '<p>You haven\'t submitted any environmental reports yet.</p>';
                    echo '<a href="?action=create_report" class="btn btn-primary">Submit First Environmental Report</a>';
                    echo '</div>';
                }
                ?>
            </div>

            <?php if ($total_pages > 1): ?>
            <div class="eco-pagination">
                <?php if ($page > 1): ?>
                    <a href="?action=my_reports&filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&page=<?php echo $page-1; ?>" 
                       class="btn btn-secondary">
                        <i class="fas fa-chevron-left"></i> Previous
                    </a>
                <?php endif; ?>
                
                <span class="page-info">Page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
                
                <?php if ($page < $total_pages): ?>
                    <a href="?action=my_reports&filter=<?php echo $filter; ?>&search=<?php echo urlencode($search); ?>&page=<?php echo $page+1; ?>" 
                       class="btn btn-primary">
                        Next <i class="fas fa-chevron-right"></i>
                    </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        
        <script>
            <?php echo getHealthyEnvironmentJS(); ?>
            
            function confirmDelete(reportId) {
                if (confirm('Are you sure you want to delete this environmental report? This action cannot be undone.')) {
                    window.location.href = '?action=delete_report&id=' + reportId;
                }
            }
        </script>
    </body>
    </html>
    <?php
}

function showLoginForm() {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Login - Healthy Environment Waste Management</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            <?php echo getHealthyEnvironmentCSS(); ?>
        </style>
    </head>
    <body class="login-page">
        <!-- Nature Background Elements -->
        <div class="nature-background">
            <div class="leaf leaf18"></div>
            <div class="leaf leaf19"></div>
            <div class="bubble bubble14"></div>
            <div class="bubble bubble15"></div>
        </div>

        <div class="auth-container">
            <div class="auth-card">
                <div class="auth-header">
                    <div class="auth-logo">
                        <i class="fas fa-leaf"></i>
                        <h2>Healthy Environment</h2>
                        <p>Eco-Warrior Login</p>
                    </div>
                </div>

                <?php displayMessages(); ?>

                <form method="POST" action="?action=login" class="auth-form" id="loginForm">
                    <input type="hidden" name="action" value="login">
                    
                    <div class="form-group">
                        <label for="username"><i class="fas fa-user"></i> Username</label>
                        <input type="text" id="username" name="username" required 
                               placeholder="Enter your environmental username" class="eco-input">
                    </div>

                    <div class="form-group">
                        <label for="password"><i class="fas fa-lock"></i> Password</label>
                        <input type="password" id="password" name="password" required 
                               placeholder="Enter your environmental password" class="eco-input">
                        <div class="password-toggle">
                            <button type="button" onclick="togglePassword('password')">
                                <i class="fas fa-eye" id="passwordEye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary btn-block">
                            <i class="fas fa-sign-in-alt"></i> Login to Environment
                        </button>
                    </div>

                    <div class="auth-footer">
                        <p>Not an environmental warrior yet? <a href="?action=register">Join our green community</a></p>
                        <p><a href="?action=home"><i class="fas fa-home"></i> Back to Environmental Home</a></p>
                    </div>
                </form>
            </div>
        </div>
        
        <script>
            <?php echo getHealthyEnvironmentJS(); ?>
            
            function togglePassword(inputId) {
                const input = document.getElementById(inputId);
                const eyeIcon = document.getElementById(inputId + 'Eye');
                
                if (input.type === 'password') {
                    input.type = 'text';
                    eyeIcon.className = 'fas fa-eye-slash';
                } else {
                    input.type = 'password';
                    eyeIcon.className = 'fas fa-eye';
                }
            }
        </script>
    </body>
    </html>
    <?php
}

function showRegistrationForm() {
    global $conn;
    
    // Get current admin count
    $admin_count_sql = "SELECT COUNT(*) as admin_count FROM users WHERE role = 'admin'";
    $result = $conn->query($admin_count_sql);
    $admin_count = $result->fetch_assoc()['admin_count'];
    $admin_limit_reached = $admin_count >= 5;
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Register - Healthy Environment Waste Management</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            <?php echo getHealthyEnvironmentCSS(); ?>
        </style>
    </head>
    <body class="register-page">
        <!-- Nature Background Elements -->
        <div class="nature-background">
            <div class="leaf leaf20"></div>
            <div class="leaf leaf21"></div>
            <div class="bubble bubble16"></div>
            <div class="bubble bubble17"></div>
        </div>

        <div class="auth-container">
            <div class="auth-card">
                <div class="auth-header">
                    <div class="auth-logo">
                        <i class="fas fa-leaf"></i>
                        <h2>Join Our Green Community</h2>
                        <p>Become an Environmental Warrior</p>
                    </div>
                </div>

                <?php displayMessages(); ?>

                <form method="POST" action="?action=register" class="auth-form" id="registerForm">
                    <input type="hidden" name="action" value="register">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="full_name"><i class="fas fa-user"></i> Full Name *</label>
                            <input type="text" id="full_name" name="full_name" required 
                                   placeholder="Your full name" class="eco-input">
                        </div>
                        <div class="form-group">
                            <label for="username"><i class="fas fa-at"></i> Username *</label>
                            <input type="text" id="username" name="username" required 
                                   placeholder="Choose a username" class="eco-input">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="email"><i class="fas fa-envelope"></i> Email *</label>
                        <input type="email" id="email" name="email" required 
                               placeholder="Your email address" class="eco-input">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="password"><i class="fas fa-lock"></i> Password *</label>
                            <input type="password" id="password" name="password" required 
                                   placeholder="Environmental password" class="eco-input">
                            <div class="password-toggle">
                                <button type="button" onclick="togglePassword('password')">
                                    <i class="fas fa-eye" id="passwordEye"></i>
                                </button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="confirm_password"><i class="fas fa-lock"></i> Confirm Password *</label>
                            <input type="password" id="confirm_password" name="confirm_password" required 
                                   placeholder="Confirm environmental password" class="eco-input">
                            <div class="password-toggle">
                                <button type="button" onclick="togglePassword('confirm_password')">
                                    <i class="fas fa-eye" id="confirm_passwordEye"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="role"><i class="fas fa-user-tag"></i> Role *</label>
                        <select id="role" name="role" required class="eco-select">
                            <option value="resident">Environmental Resident</option>
                            <option value="staff">Environmental Staff</option>
                            <option value="admin" <?php echo $admin_limit_reached ? 'disabled' : ''; ?>>
                                Environmental Admin <?php echo $admin_limit_reached ? '(Limit Reached)' : ''; ?>
                            </option>
                        </select>
                        <small class="role-info">
                            <i class="fas fa-info-circle"></i> 
                            <?php if ($admin_limit_reached): ?>
                                Admin limit reached (<?php echo $admin_count; ?>/5). Please select Resident or Staff role.
                            <?php else: ?>
                                Available roles: Resident (default), Staff (environmental workers), Admin (<?php echo $admin_count; ?>/5 slots used)
                            <?php endif; ?>
                        </small>
                    </div>

                    <div class="form-group">
                        <label for="address"><i class="fas fa-map-marker-alt"></i> Address</label>
                        <textarea id="address" name="address" rows="2" 
                                  placeholder="Your environmental address in Barangay Lower Calarian" 
                                  class="eco-textarea"></textarea>
                    </div>

                    <div class="form-check">
                        <input type="checkbox" id="terms" name="terms" required>
                        <label for="terms">I agree to the <a href="#">Environmental Terms</a> and <a href="#">Privacy Policy</a></label>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary btn-block">
                            <i class="fas fa-user-plus"></i> Join Environmental Community
                        </button>
                    </div>

                    <div class="auth-footer">
                        <p>Already an environmental warrior? <a href="?action=login">Login to your account</a></p>
                        <p><a href="?action=home"><i class="fas fa-home"></i> Back to Environmental Home</a></p>
                    </div>
                </form>
            </div>
        </div>
        
        <script>
            <?php echo getHealthyEnvironmentJS(); ?>
            
            function togglePassword(inputId) {
                const input = document.getElementById(inputId);
                const eyeIcon = document.getElementById(inputId + 'Eye');
                
                if (input.type === 'password') {
                    input.type = 'text';
                    eyeIcon.className = 'fas fa-eye-slash';
                } else {
                    input.type = 'password';
                    eyeIcon.className = 'fas fa-eye';
                }
            }
            
            document.getElementById('registerForm').addEventListener('submit', function(e) {
                const password = document.getElementById('password').value;
                const confirmPassword = document.getElementById('confirm_password').value;
                const roleSelect = document.getElementById('role');
                const selectedRole = roleSelect.options[roleSelect.selectedIndex];
                
                if (password !== confirmPassword) {
                    e.preventDefault();
                    alert('Environmental passwords do not match!');
                    return;
                }
                
                if (password.length < 6) {
                    e.preventDefault();
                    alert('Environmental password must be at least 6 characters long!');
                    return;
                }
                
                if (selectedRole.disabled) {
                    e.preventDefault();
                    alert('Admin role is not available. Maximum 5 admins allowed. Please select another role.');
                    return;
                }
            });
        </script>
    </body>
    </html>
    <?php
}

// ============================================
// HELPER FUNCTIONS
// ============================================

function displayMessages() {
    if (isset($_SESSION['error'])) {
        echo '<div class="alert alert-error">';
        echo '<i class="fas fa-exclamation-circle"></i> ' . $_SESSION['error'];
        echo '<button onclick="this.parentElement.remove()">&times;</button>';
        echo '</div>';
        unset($_SESSION['error']);
    }
    
    if (isset($_SESSION['success'])) {
        echo '<div class="alert alert-success">';
        echo '<i class="fas fa-check-circle"></i> ' . $_SESSION['success'];
        echo '<button onclick="this.parentElement.remove()">&times;</button>';
        echo '</div>';
        unset($_SESSION['success']);
    }
}

function getHealthyEnvironmentCSS() {
    return '
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
        font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
    }

    body {
        background: linear-gradient(135deg, #e0f7e9 0%, #f0f9f4 100%);
        color: #2c3e50;
        min-height: 100vh;
        position: relative;
        overflow-x: hidden;
    }

    /* Nature Background Elements */
    .nature-background {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        pointer-events: none;
        z-index: -1;
        overflow: hidden;
    }

    .leaf {
        position: absolute;
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        width: 40px;
        height: 40px;
        border-radius: 50% 0;
        opacity: 0.1;
        animation: float 20s infinite linear;
    }

    .leaf1 { top: 10%; left: 5%; transform: rotate(45deg); animation-delay: 0s; }
    .leaf2 { top: 20%; right: 10%; transform: rotate(135deg); animation-delay: 5s; }
    .leaf3 { bottom: 15%; left: 15%; transform: rotate(225deg); animation-delay: 10s; }
    .leaf4 { top: 40%; right: 20%; transform: rotate(315deg); animation-delay: 15s; }
    .leaf5 { bottom: 30%; right: 5%; transform: rotate(45deg); animation-delay: 20s; }

    .bubble {
        position: absolute;
        background: rgba(52, 152, 219, 0.1);
        border-radius: 50%;
        animation: bubble 25s infinite linear;
    }

    .bubble1 { width: 60px; height: 60px; top: 5%; right: 15%; animation-delay: 0s; }
    .bubble2 { width: 40px; height: 40px; bottom: 20%; left: 10%; animation-delay: 8s; }
    .bubble3 { width: 50px; height: 50px; top: 30%; left: 20%; animation-delay: 16s; }

    @keyframes float {
        0%, 100% { transform: translateY(0) rotate(45deg); }
        50% { transform: translateY(-20px) rotate(45deg); }
    }

    @keyframes bubble {
        0%, 100% { transform: translate(0, 0); opacity: 0.1; }
        25% { transform: translate(20px, -20px); opacity: 0.2; }
        50% { transform: translate(-15px, -15px); opacity: 0.1; }
        75% { transform: translate(-20px, 20px); opacity: 0.2; }
    }

    /* Navbar */
    .navbar {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(10px);
        box-shadow: 0 4px 20px rgba(46, 204, 113, 0.1);
        position: sticky;
        top: 0;
        z-index: 1000;
        border-bottom: 3px solid #27ae60;
    }

    .nav-container {
        max-width: 1400px;
        margin: 0 auto;
        padding: 15px 30px;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .logo {
        display: flex;
        align-items: center;
        gap: 15px;
        cursor: pointer;
        transition: transform 0.3s ease;
    }

    .logo:hover {
        transform: translateY(-2px);
    }

    .logo i {
        font-size: 2.5rem;
        color: #27ae60;
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    .logo span {
        font-size: 1.4rem;
        font-weight: 700;
        color: #2c3e50;
    }

    .logo small {
        display: block;
        font-size: 0.9rem;
        color: #7f8c8d;
        font-weight: 400;
    }

    .nav-links {
        display: flex;
        gap: 25px;
        align-items: center;
    }

    .nav-links a {
        text-decoration: none;
        color: #34495e;
        font-weight: 600;
        font-size: 1rem;
        padding: 10px 20px;
        border-radius: 25px;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .nav-links a:hover {
        background: linear-gradient(45deg, #e8f6f3, #d1f2eb);
        color: #27ae60;
        transform: translateY(-2px);
    }

    .nav-links a.active {
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        color: white;
        box-shadow: 0 4px 15px rgba(46, 204, 113, 0.3);
    }

    .btn-login, .btn-register, .btn-logout, .btn-new-report {
        padding: 10px 25px !important;
        font-weight: 700 !important;
    }

    .btn-login {
        background: linear-gradient(45deg, #3498db, #2980b9);
        color: white !important;
    }

    .btn-register {
        background: linear-gradient(45deg, #e74c3c, #c0392b);
        color: white !important;
    }

    .btn-logout {
        background: linear-gradient(45deg, #95a5a6, #7f8c8d);
        color: white !important;
    }

    .btn-new-report {
        background: linear-gradient(45deg, #f39c12, #e67e22);
        color: white !important;
    }

    .mobile-menu-btn {
        display: none;
        background: none;
        border: none;
        font-size: 1.5rem;
        color: #27ae60;
        cursor: pointer;
        padding: 10px;
    }

    .mobile-menu {
        display: none;
        flex-direction: column;
        background: white;
        padding: 20px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    }

    /* Container */
    .container {
        max-width: 1400px;
        margin: 0 auto;
        padding: 30px;
        animation: fadeIn 0.5s ease;
    }

    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(20px); }
        to { opacity: 1; transform: translateY(0); }
    }

    /* Hero Section */
    .hero-section {
        background: linear-gradient(rgba(39, 174, 96, 0.9), rgba(46, 204, 113, 0.8)), url(\'https://images.unsplash.com/photo-1542601906990-b4d3fb778b09?ixlib=rb-4.0.3&auto=format&fit=crop&w=2070&q=80\');
        background-size: cover;
        background-position: center;
        padding: 120px 30px;
        text-align: center;
        color: white;
        position: relative;
        overflow: hidden;
    }

    .hero-overlay {
        position: relative;
        z-index: 1;
        max-width: 800px;
        margin: 0 auto;
    }

    .hero-section h1 {
        font-size: 3.5rem;
        margin-bottom: 20px;
        text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        animation: slideInDown 1s ease;
    }

    .hero-section p {
        font-size: 1.3rem;
        margin-bottom: 10px;
        opacity: 0.9;
    }

    .tagline {
        font-size: 1.5rem !important;
        font-weight: 300;
        margin-bottom: 40px !important;
        font-style: italic;
    }

    .hero-buttons {
        display: flex;
        gap: 20px;
        justify-content: center;
        margin-top: 40px;
    }

    /* Buttons */
    .btn {
        padding: 15px 35px;
        border: none;
        border-radius: 50px;
        font-weight: 700;
        font-size: 1.1rem;
        cursor: pointer;
        transition: all 0.3s ease;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    }

    .btn:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 20px rgba(0,0,0,0.15);
    }

    .btn-primary {
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        color: white;
    }

    .btn-secondary {
        background: linear-gradient(45deg, #3498db, #2980b9);
        color: white;
    }

    .btn-danger {
        background: linear-gradient(45deg, #e74c3c, #c0392b);
        color: white;
    }

    .btn-success {
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        color: white;
    }

    .btn-warning {
        background: linear-gradient(45deg, #f39c12, #e67e22);
        color: white;
    }

    .btn-block {
        width: 100%;
    }

    .btn-small {
        padding: 8px 20px;
        font-size: 0.9rem;
    }

    /* Environmental Stats */
    .environmental-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 25px;
        margin: 50px 0;
    }

    .eco-stat-card {
        background: white;
        border-radius: 20px;
        padding: 30px;
        text-align: center;
        cursor: pointer;
        transition: all 0.3s ease;
        border: 2px solid transparent;
        box-shadow: 0 10px 30px rgba(46, 204, 113, 0.1);
        position: relative;
        overflow: hidden;
    }

    .eco-stat-card::before {
        content: "";
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 5px;
        background: linear-gradient(45deg, #27ae60, #2ecc71);
    }

    .eco-stat-card:hover {
        transform: translateY(-10px);
        border-color: #27ae60;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.2);
    }

    .eco-icon {
        font-size: 3rem;
        margin-bottom: 20px;
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    .eco-icon.pending { background: linear-gradient(45deg, #f39c12, #e67e22); }
    .eco-icon.progress { background: linear-gradient(45deg, #3498db, #2980b9); }
    .eco-icon.resolved { background: linear-gradient(45deg, #27ae60, #2ecc71); }
    .eco-icon.community { background: linear-gradient(45deg, #9b59b6, #8e44ad); }

    .eco-stat-card h3 {
        font-size: 3rem;
        color: #2c3e50;
        margin: 10px 0;
    }

    .eco-stat-card p {
        color: #7f8c8d;
        font-size: 1.1rem;
    }

    .eco-progress {
        height: 8px;
        background: #ecf0f1;
        border-radius: 4px;
        margin-top: 20px;
        overflow: hidden;
    }

    .eco-progress-bar {
        height: 100%;
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        border-radius: 4px;
        transition: width 1s ease;
    }

    /* Alerts */
    .alert {
        padding: 20px;
        border-radius: 10px;
        margin-bottom: 30px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        animation: slideInRight 0.5s ease;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    }

    .alert-success {
        background: linear-gradient(45deg, #d5f4e6, #c1e1c1);
        border-left: 5px solid #27ae60;
        color: #155724;
    }

    .alert-error {
        background: linear-gradient(45deg, #fadbd8, #f5b7b1);
        border-left: 5px solid #e74c3c;
        color: #721c24;
    }

    .alert button {
        background: none;
        border: none;
        font-size: 1.5rem;
        cursor: pointer;
        color: inherit;
        opacity: 0.7;
        transition: opacity 0.3s;
    }

    .alert button:hover {
        opacity: 1;
    }

    /* Environmental Tips */
    .environmental-tips {
        margin: 60px 0;
    }

    .environmental-tips h2 {
        text-align: center;
        margin-bottom: 40px;
        color: #2c3e50;
        font-size: 2.5rem;
    }

    .environmental-tips h2 i {
        color: #27ae60;
        margin-right: 15px;
    }

    .tips-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 25px;
    }

    .tip-card {
        background: white;
        border-radius: 15px;
        padding: 30px;
        text-align: center;
        transition: all 0.3s ease;
        border: 2px solid #ecf0f1;
    }

    .tip-card:hover {
        transform: translateY(-5px);
        border-color: #27ae60;
        box-shadow: 0 10px 30px rgba(46, 204, 113, 0.1);
    }

    .tip-card i {
        font-size: 2.5rem;
        color: #27ae60;
        margin-bottom: 20px;
    }

    .tip-card h4 {
        color: #2c3e50;
        margin-bottom: 10px;
        font-size: 1.3rem;
    }

    .tip-card p {
        color: #7f8c8d;
        line-height: 1.6;
    }

    /* Reports Grid */
    .reports-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
        gap: 25px;
        margin: 40px 0;
    }

    .eco-report-card {
        background: white;
        border-radius: 15px;
        padding: 25px;
        cursor: pointer;
        transition: all 0.3s ease;
        border: 2px solid #ecf0f1;
        position: relative;
        overflow: hidden;
    }

    .eco-report-card:hover {
        transform: translateY(-5px);
        border-color: #27ae60;
        box-shadow: 0 15px 35px rgba(46, 204, 113, 0.15);
    }

    .report-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
    }

    .report-status {
        padding: 5px 15px;
        border-radius: 20px;
        font-size: 0.8rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .report-status.pending {
        background: #fef9e7;
        color: #f39c12;
        border: 2px solid #f39c12;
    }

    .report-status.in_progress {
        background: #ebf5fb;
        color: #3498db;
        border: 2px solid #3498db;
    }

    .report-status.completed {
        background: #eafaf1;
        color: #27ae60;
        border: 2px solid #27ae60;
    }

    .report-status.cancelled {
        background: #fdedec;
        color: #e74c3c;
        border: 2px solid #e74c3c;
    }

    .waste-type {
        background: #f8f9fa;
        padding: 5px 15px;
        border-radius: 15px;
        font-size: 0.8rem;
        color: #7f8c8d;
        border: 1px solid #ecf0f1;
    }

    .eco-report-card h4 {
        color: #2c3e50;
        margin-bottom: 10px;
        font-size: 1.2rem;
        line-height: 1.4;
    }

    .report-location {
        color: #3498db;
        font-size: 0.95rem;
        margin-bottom: 10px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .report-description {
        color: #7f8c8d;
        font-size: 0.95rem;
        line-height: 1.6;
        margin-bottom: 15px;
        display: -webkit-box;
        -webkit-line-clamp: 3;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .report-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-top: 15px;
        border-top: 2px solid #ecf0f1;
        color: #95a5a6;
        font-size: 0.85rem;
    }

    .report-footer span {
        display: flex;
        align-items: center;
        gap: 5px;
    }

    /* Forms */
    .eco-form-container {
        background: white;
        border-radius: 20px;
        padding: 40px;
        box-shadow: 0 20px 50px rgba(46, 204, 113, 0.1);
        margin: 40px 0;
    }

    .eco-form-header {
        text-align: center;
        margin-bottom: 40px;
    }

    .eco-form-header h1 {
        color: #2c3e50;
        font-size: 2.5rem;
        margin-bottom: 10px;
    }

    .eco-form-header p {
        color: #7f8c8d;
        font-size: 1.1rem;
    }

    .eco-report-form {
        max-width: 800px;
        margin: 0 auto;
    }

    .form-group {
        margin-bottom: 25px;
    }

    .form-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 20px;
    }

    label {
        display: block;
        margin-bottom: 10px;
        color: #2c3e50;
        font-weight: 600;
        font-size: 1rem;
    }

    label i {
        color: #27ae60;
        margin-right: 10px;
    }

    .eco-input, .eco-textarea, .eco-select {
        width: 100%;
        padding: 15px;
        border: 2px solid #ecf0f1;
        border-radius: 10px;
        font-size: 1rem;
        transition: all 0.3s ease;
        background: white;
    }

    .eco-input:focus, .eco-textarea:focus, .eco-select:focus {
        outline: none;
        border-color: #27ae60;
        box-shadow: 0 0 0 3px rgba(46, 204, 113, 0.1);
    }

    .eco-textarea {
        min-height: 150px;
        resize: vertical;
        font-family: inherit;
    }

    .eco-select {
        cursor: pointer;
        appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'24\' height=\'24\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%232c3e50\' stroke-width=\'2\' stroke-linecap=\'round\' stroke-linejoin=\'round\'%3E%3Cpolyline points=\'6 9 12 15 18 9\'%3E%3C/polyline%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 15px center;
        background-size: 20px;
        padding-right: 45px;
    }

    .char-count {
        display: block;
        text-align: right;
        margin-top: 5px;
        color: #95a5a6;
        font-size: 0.85rem;
    }

    .eco-file-upload {
        position: relative;
        margin-top: 10px;
    }

    .eco-file-upload input[type="file"] {
        position: absolute;
        width: 100%;
        height: 100%;
        opacity: 0;
        cursor: pointer;
    }

    .eco-file-upload-label {
        display: inline-block;
        padding: 15px 30px;
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        color: white;
        border-radius: 10px;
        cursor: pointer;
        font-weight: 600;
        transition: all 0.3s ease;
        text-align: center;
    }

    .eco-file-upload-label:hover {
        background: linear-gradient(45deg, #229954, #27ae60);
        transform: translateY(-2px);
    }

    .eco-file-upload-label i {
        margin-right: 10px;
    }

    #file-name {
        display: block;
        margin-top: 10px;
        color: #7f8c8d;
        font-style: italic;
    }

    .eco-image-preview {
        margin-top: 20px;
    }

    .form-actions {
        display: flex;
        gap: 15px;
        justify-content: flex-end;
        margin-top: 40px;
    }

    .form-check {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 25px 0;
    }

    .form-check input[type="checkbox"] {
        width: 20px;
        height: 20px;
        cursor: pointer;
    }

    .form-check label {
        margin: 0;
        font-weight: normal;
    }

    .form-check a {
        color: #27ae60;
        text-decoration: none;
        font-weight: 600;
    }

    .form-check a:hover {
        text-decoration: underline;
    }

    /* Dashboard Styles */
    .dashboard-header {
        text-align: center;
        margin-bottom: 40px;
    }

    .dashboard-header h1 {
        color: #2c3e50;
        font-size: 2.8rem;
        margin-bottom: 10px;
    }

    .dashboard-header p {
        color: #7f8c8d;
        font-size: 1.2rem;
        margin-bottom: 20px;
    }

    .role-badge {
        display: inline-block;
        padding: 8px 25px;
        border-radius: 25px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-size: 0.9rem;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    }

    .role-badge.resident {
        background: linear-gradient(45deg, #3498db, #2980b9);
        color: white;
    }

    .role-badge.staff {
        background: linear-gradient(45deg, #f39c12, #e67e22);
        color: white;
    }

    .role-badge.admin {
        background: linear-gradient(45deg, #9b59b6, #8e44ad);
        color: white;
    }

    .dashboard-actions {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 25px;
        margin: 40px 0;
    }

    .eco-action-card {
        background: white;
        border-radius: 15px;
        padding: 30px;
        text-align: center;
        text-decoration: none;
        transition: all 0.3s ease;
        border: 2px solid #ecf0f1;
        cursor: pointer;
    }

    .eco-action-card:hover {
        transform: translateY(-10px);
        border-color: #27ae60;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.15);
    }

    .eco-action-card i {
        font-size: 3rem;
        color: #27ae60;
        margin-bottom: 20px;
    }

    .eco-action-card h3 {
        color: #2c3e50;
        margin-bottom: 10px;
        font-size: 1.4rem;
    }

    .eco-action-card p {
        color: #7f8c8d;
        font-size: 0.95rem;
    }

    .eco-dashboard-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 25px;
        margin: 40px 0;
    }

    .eco-stat-card {
        background: white;
        border-radius: 15px;
        padding: 25px;
        display: flex;
        align-items: center;
        gap: 20px;
        cursor: pointer;
        transition: all 0.3s ease;
        border: 2px solid #ecf0f1;
    }

    .eco-stat-card:hover {
        transform: translateY(-5px);
        border-color: #27ae60;
        box-shadow: 0 10px 30px rgba(46, 204, 113, 0.1);
    }

    .eco-stat-card i {
        font-size: 2.5rem;
        color: #27ae60;
    }

    .eco-stat-card h3 {
        color: #2c3e50;
        font-size: 2rem;
        margin-bottom: 5px;
    }

    .eco-stat-card p {
        color: #7f8c8d;
        font-size: 0.9rem;
    }

    /* Role Info */
    .role-info {
        display: block;
        margin-top: 5px;
        color: #7f8c8d;
        font-size: 0.9rem;
        padding: 8px;
        background: #f8f9fa;
        border-radius: 5px;
        border-left: 3px solid #27ae60;
    }

    .role-info i {
        color: #27ae60;
        margin-right: 5px;
    }

    /* Responsive Design */
    @media (max-width: 1024px) {
        .container {
            padding: 20px;
        }
        
        .nav-container {
            padding: 15px 20px;
        }
        
        .hero-section h1 {
            font-size: 2.8rem;
        }
    }

    @media (max-width: 768px) {
        .nav-links {
            display: none;
        }
        
        .mobile-menu-btn {
            display: block;
        }
        
        .mobile-menu.active {
            display: flex;
        }
        
        .hero-section {
            padding: 80px 20px;
        }
        
        .hero-section h1 {
            font-size: 2.2rem;
        }
        
        .hero-buttons {
            flex-direction: column;
        }
        
        .form-row {
            grid-template-columns: 1fr;
        }
        
        .reports-grid {
            grid-template-columns: 1fr;
        }
        
        .environmental-stats {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (max-width: 480px) {
        .environmental-stats {
            grid-template-columns: 1fr;
        }
        
        .eco-form-container {
            padding: 20px;
        }
        
        .dashboard-header h1 {
            font-size: 2rem;
        }
        
        .btn {
            padding: 12px 25px;
            font-size: 1rem;
        }
    }

    /* Auth Pages */
    .auth-container {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }

    .auth-card {
        background: white;
        border-radius: 25px;
        padding: 40px;
        width: 100%;
        max-width: 500px;
        box-shadow: 0 25px 60px rgba(46, 204, 113, 0.15);
        border: 2px solid #ecf0f1;
    }

    .auth-header {
        text-align: center;
        margin-bottom: 40px;
    }

    .auth-logo i {
        font-size: 4rem;
        color: #27ae60;
        margin-bottom: 20px;
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    .auth-logo h2 {
        color: #2c3e50;
        font-size: 2.2rem;
        margin-bottom: 10px;
    }

    .auth-logo p {
        color: #7f8c8d;
        font-size: 1.1rem;
    }

    .auth-form {
        width: 100%;
    }

    .auth-footer {
        text-align: center;
        margin-top: 30px;
        padding-top: 20px;
        border-top: 2px solid #ecf0f1;
        color: #7f8c8d;
    }

    .auth-footer a {
        color: #27ae60;
        text-decoration: none;
        font-weight: 600;
    }

    .auth-footer a:hover {
        text-decoration: underline;
    }

    .password-toggle {
        position: relative;
    }

    .password-toggle button {
        position: absolute;
        right: 15px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        color: #7f8c8d;
        cursor: pointer;
        font-size: 1.1rem;
    }

    /* Report Detail Styles */
    .eco-report-detail-container {
        max-width: 1000px;
        margin: 0 auto;
    }

    .eco-report-detail-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 30px;
    }

    .btn-back {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 12px 25px;
        background: #ecf0f1;
        color: #2c3e50;
        text-decoration: none;
        border-radius: 25px;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .btn-back:hover {
        background: #d5dbdb;
        transform: translateY(-2px);
    }

    .btn-delete {
        padding: 12px 25px;
        background: linear-gradient(45deg, #e74c3c, #c0392b);
        color: white;
        border: none;
        border-radius: 25px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .btn-delete:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(231, 76, 60, 0.3);
    }

    .eco-report-detail-card {
        background: white;
        border-radius: 20px;
        padding: 40px;
        box-shadow: 0 20px 50px rgba(46, 204, 113, 0.1);
        margin-bottom: 40px;
    }

    .eco-report-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 15px;
        margin-bottom: 30px;
        padding-bottom: 20px;
        border-bottom: 2px solid #ecf0f1;
    }

    .report-status-large {
        padding: 10px 25px;
        border-radius: 25px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-size: 0.9rem;
    }

    .waste-type-large {
        padding: 10px 20px;
        background: #f8f9fa;
        border-radius: 15px;
        font-size: 0.9rem;
        color: #7f8c8d;
        border: 1px solid #ecf0f1;
    }

    .report-date, .resolved-date {
        padding: 10px 20px;
        background: #f8f9fa;
        border-radius: 15px;
        font-size: 0.9rem;
        color: #7f8c8d;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .eco-report-title {
        color: #2c3e50;
        font-size: 2.5rem;
        margin-bottom: 30px;
        line-height: 1.3;
    }

    .eco-report-author {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 30px;
        padding: 25px;
        background: #f8f9fa;
        border-radius: 15px;
        border: 2px solid #ecf0f1;
    }

    .author-info {
        display: flex;
        align-items: center;
        gap: 20px;
    }

    .author-avatar {
        width: 60px;
        height: 60px;
        border-radius: 50%;
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 1.5rem;
    }

    .author-info h4 {
        color: #2c3e50;
        font-size: 1.3rem;
        margin-bottom: 5px;
    }

    .author-info p {
        color: #7f8c8d;
        font-size: 0.9rem;
    }

    .report-location-detail {
        display: flex;
        align-items: center;
        gap: 10px;
        color: #3498db;
        font-size: 1.1rem;
        font-weight: 600;
    }

    .eco-report-image-large {
        margin: 30px 0;
        border-radius: 15px;
        overflow: hidden;
        border: 3px solid #ecf0f1;
        cursor: pointer;
        transition: all 0.3s ease;
    }

    .eco-report-image-large:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 35px rgba(0,0,0,0.1);
    }

    .eco-report-image-large img {
        width: 100%;
        height: 400px;
        object-fit: cover;
        display: block;
    }

    .eco-report-description-full {
        margin: 40px 0;
        padding: 30px;
        background: #f8f9fa;
        border-radius: 15px;
        border-left: 5px solid #27ae60;
    }

    .eco-report-description-full h3 {
        color: #2c3e50;
        font-size: 1.5rem;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .eco-report-description-full p {
        color: #2c3e50;
        font-size: 1.1rem;
        line-height: 1.8;
    }

    .eco-impact-calculator {
        margin: 40px 0;
        padding: 30px;
        background: white;
        border-radius: 15px;
        border: 2px solid #ecf0f1;
    }

    .eco-impact-calculator h3 {
        color: #2c3e50;
        font-size: 1.5rem;
        margin-bottom: 25px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .impact-calculations {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 20px;
    }

    .impact-calculation {
        display: flex;
        align-items: center;
        gap: 20px;
        padding: 20px;
        background: #f8f9fa;
        border-radius: 10px;
        border: 2px solid #ecf0f1;
        transition: all 0.3s ease;
    }

    .impact-calculation:hover {
        transform: translateY(-3px);
        border-color: #27ae60;
    }

    .impact-calculation i {
        font-size: 2rem;
        color: #27ae60;
    }

    .impact-calculation h4 {
        color: #2c3e50;
        font-size: 1.1rem;
        margin-bottom: 5px;
    }

    .impact-calculation p {
        color: #27ae60;
        font-size: 1.2rem;
        font-weight: 700;
    }

    .eco-status-update-section {
        margin: 40px 0;
        padding: 30px;
        background: linear-gradient(45deg, #f8f9fa, #ecf0f1);
        border-radius: 15px;
        border: 2px dashed #27ae60;
    }

    .eco-status-update-section h3 {
        color: #2c3e50;
        font-size: 1.5rem;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .eco-status-selector {
        display: flex;
        gap: 15px;
        align-items: center;
    }

    /* Comments Section */
    .eco-comments-section {
        background: white;
        border-radius: 20px;
        padding: 40px;
        box-shadow: 0 20px 50px rgba(46, 204, 113, 0.1);
    }

    .eco-comments-section h2 {
        color: #2c3e50;
        font-size: 2rem;
        margin-bottom: 30px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .eco-comment-form {
        margin-bottom: 40px;
    }

    .login-prompt {
        background: #f8f9fa;
        padding: 30px;
        border-radius: 15px;
        text-align: center;
        margin-bottom: 30px;
        border: 2px solid #ecf0f1;
    }

    .login-prompt p {
        color: #2c3e50;
        font-size: 1.1rem;
    }

    .login-prompt a {
        color: #27ae60;
        text-decoration: none;
        font-weight: 700;
    }

    .login-prompt a:hover {
        text-decoration: underline;
    }

    .eco-comments-list {
        max-height: 600px;
        overflow-y: auto;
        padding-right: 10px;
    }

    .eco-comment-item {
        background: #f8f9fa;
        border-radius: 15px;
        padding: 25px;
        margin-bottom: 20px;
        border: 2px solid #ecf0f1;
        transition: all 0.3s ease;
    }

    .eco-comment-item:hover {
        transform: translateY(-3px);
        box-shadow: 0 5px 20px rgba(0,0,0,0.05);
    }

    .eco-comment-item.suggestion-comment {
        border-left: 5px solid #f39c12;
        background: #fef9e7;
    }

    .eco-comment-item.solution-comment {
        border-left: 5px solid #27ae60;
        background: #eafaf1;
    }

    .eco-comment-item.appreciation-comment {
        border-left: 5px solid #9b59b6;
        background: #f4ecf7;
    }

    .comment-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
    }

    .comment-author {
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .comment-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 1rem;
    }

    .comment-author h4 {
        color: #2c3e50;
        font-size: 1.1rem;
        margin-bottom: 5px;
    }

    .comment-date {
        color: #7f8c8d;
        font-size: 0.85rem;
    }

    .comment-type {
        padding: 5px 15px;
        background: white;
        border-radius: 15px;
        font-size: 0.8rem;
        color: #7f8c8d;
        border: 1px solid #ecf0f1;
        font-weight: 600;
    }

    .comment-content {
        color: #2c3e50;
        line-height: 1.7;
        font-size: 1.05rem;
    }

    .no-comments {
        text-align: center;
        padding: 50px 30px;
        color: #7f8c8d;
    }

    .no-comments i {
        font-size: 4rem;
        color: #ecf0f1;
        margin-bottom: 20px;
    }

    .no-comments p {
        font-size: 1.2rem;
    }

    /* Modal */
    .modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.9);
        z-index: 10000;
        justify-content: center;
        align-items: center;
        animation: fadeIn 0.3s ease;
    }

    .modal-content {
        position: relative;
        max-width: 90%;
        max-height: 90%;
    }

    .modal-content img {
        width: 100%;
        height: auto;
        border-radius: 10px;
        box-shadow: 0 20px 60px rgba(0,0,0,0.3);
    }

    .close {
        position: absolute;
        top: -50px;
        right: 0;
        color: white;
        font-size: 2.5rem;
        cursor: pointer;
        transition: all 0.3s ease;
    }

    .close:hover {
        color: #27ae60;
        transform: rotate(90deg);
    }

    /* Profile Page */
    .eco-profile-container {
        display: grid;
        grid-template-columns: 300px 1fr;
        gap: 30px;
        margin: 40px 0;
    }

    @media (max-width: 768px) {
        .eco-profile-container {
            grid-template-columns: 1fr;
        }
    }

    .eco-profile-sidebar {
        background: white;
        border-radius: 20px;
        padding: 30px;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.1);
        height: fit-content;
    }

    .eco-profile-card {
        text-align: center;
        padding-bottom: 25px;
        border-bottom: 2px solid #ecf0f1;
        margin-bottom: 25px;
    }

    .profile-avatar {
        width: 100px;
        height: 100px;
        border-radius: 50%;
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 3rem;
        margin: 0 auto 20px;
    }

    .eco-profile-card h2 {
        color: #2c3e50;
        font-size: 1.5rem;
        margin-bottom: 10px;
    }

    .profile-role {
        display: inline-block;
        padding: 8px 20px;
        border-radius: 20px;
        font-size: 0.8rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-bottom: 15px;
    }

    .profile-username {
        color: #7f8c8d;
        font-size: 0.9rem;
        margin-bottom: 5px;
    }

    .profile-join-date {
        color: #95a5a6;
        font-size: 0.85rem;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }

    .eco-profile-stats {
        display: flex;
        flex-direction: column;
        gap: 15px;
    }

    .stat-item {
        display: flex;
        align-items: center;
        gap: 15px;
        padding: 15px;
        background: #f8f9fa;
        border-radius: 10px;
        border: 2px solid #ecf0f1;
        cursor: pointer;
        transition: all 0.3s ease;
    }

    .stat-item:hover {
        transform: translateY(-3px);
        border-color: #27ae60;
    }

    .stat-item i {
        font-size: 1.5rem;
        color: #27ae60;
    }

    .stat-item h3 {
        color: #2c3e50;
        font-size: 1.5rem;
        margin-bottom: 5px;
    }

    .stat-item p {
        color: #7f8c8d;
        font-size: 0.85rem;
    }

    .eco-profile-content {
        background: white;
        border-radius: 20px;
        padding: 40px;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.1);
    }

    .profile-header {
        margin-bottom: 40px;
    }

    .profile-header h1 {
        color: #2c3e50;
        font-size: 2.2rem;
        margin-bottom: 10px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .profile-header p {
        color: #7f8c8d;
        font-size: 1.1rem;
    }

    .eco-profile-form {
        max-width: 600px;
    }

    .eco-profile-section {
        margin-top: 50px;
        padding-top: 40px;
        border-top: 2px solid #ecf0f1;
    }

    .eco-profile-section h2 {
        color: #2c3e50;
        font-size: 1.8rem;
        margin-bottom: 25px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .security-actions {
        display: flex;
        flex-direction: column;
        gap: 15px;
    }

    .security-item {
        display: flex;
        align-items: center;
        gap: 20px;
        padding: 20px;
        background: #f8f9fa;
        border-radius: 15px;
        text-decoration: none;
        color: inherit;
        transition: all 0.3s ease;
        cursor: pointer;
        border: 2px solid #ecf0f1;
    }

    .security-item:hover {
        transform: translateY(-3px);
        border-color: #27ae60;
    }

    .security-item i:first-child {
        font-size: 1.5rem;
        color: #27ae60;
    }

    .security-item i:last-child {
        margin-left: auto;
        color: #95a5a6;
    }

    .security-item h3 {
        color: #2c3e50;
        font-size: 1.1rem;
        margin-bottom: 5px;
    }

    .security-item p {
        color: #7f8c8d;
        font-size: 0.9rem;
    }

    .password-form {
        margin-top: 25px;
        padding: 25px;
        background: #f8f9fa;
        border-radius: 15px;
        border: 2px solid #ecf0f1;
    }

    .password-form h3 {
        color: #2c3e50;
        font-size: 1.3rem;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    /* Admin Panel */
    .eco-admin-header {
        text-align: center;
        margin-bottom: 40px;
    }

    .eco-admin-header h1 {
        color: #2c3e50;
        font-size: 2.8rem;
        margin-bottom: 10px;
    }

    .eco-admin-header p {
        color: #7f8c8d;
        font-size: 1.2rem;
    }

    .eco-admin-filters {
        background: white;
        border-radius: 20px;
        padding: 30px;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.1);
        margin-bottom: 40px;
    }

    .eco-admin-filter-form .filter-row {
        display: flex;
        gap: 15px;
        flex-wrap: wrap;
        align-items: center;
    }

    .filter-group {
        flex: 1;
        min-width: 200px;
    }

    .eco-users-table-container {
        background: white;
        border-radius: 20px;
        padding: 30px;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.1);
        margin-bottom: 40px;
        overflow-x: auto;
    }

    .eco-users-table {
        width: 100%;
        border-collapse: collapse;
    }

    .eco-users-table thead {
        background: #f8f9fa;
    }

    .eco-users-table th {
        padding: 20px;
        text-align: left;
        color: #2c3e50;
        font-weight: 700;
        font-size: 1rem;
        text-transform: uppercase;
        letter-spacing: 1px;
        border-bottom: 3px solid #ecf0f1;
    }

    .eco-users-table td {
        padding: 20px;
        border-bottom: 2px solid #ecf0f1;
        color: #2c3e50;
    }

    .eco-users-table tbody tr {
        transition: all 0.3s ease;
    }

    .eco-users-table tbody tr:hover {
        background: #f8f9fa;
        transform: scale(1.01);
    }

    .user-cell {
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .user-avatar-small {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 0.9rem;
    }

    .user-cell h4 {
        color: #2c3e50;
        font-size: 1.1rem;
        margin-bottom: 5px;
    }

    .user-cell p {
        color: #7f8c8d;
        font-size: 0.85rem;
    }

    .inline-form {
        margin: 0;
    }

    .eco-role-select, .eco-status-select {
        padding: 8px 15px;
        border: 2px solid #ecf0f1;
        border-radius: 8px;
        font-size: 0.9rem;
        cursor: pointer;
        background: white;
        transition: all 0.3s ease;
    }

    .eco-role-select:focus, .eco-status-select:focus {
        border-color: #27ae60;
        outline: none;
    }

    .btn-small {
        padding: 8px 15px;
        border-radius: 8px;
        border: none;
        font-size: 0.85rem;
        cursor: pointer;
        transition: all 0.3s ease;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .btn-view {
        background: #3498db;
        color: white;
    }

    .btn-view:hover {
        background: #2980b9;
        transform: translateY(-2px);
    }

    .no-data {
        text-align: center;
        padding: 50px;
        color: #7f8c8d;
    }

    .no-data td {
        border-bottom: none;
    }

    .eco-admin-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 25px;
        margin-top: 40px;
    }

    .admin-stat-card {
        background: white;
        border-radius: 15px;
        padding: 25px;
        display: flex;
        align-items: center;
        gap: 20px;
        cursor: pointer;
        transition: all 0.3s ease;
        border: 2px solid #ecf0f1;
        box-shadow: 0 10px 30px rgba(46, 204, 113, 0.05);
    }

    .admin-stat-card:hover {
        transform: translateY(-5px);
        border-color: #27ae60;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.1);
    }

    .admin-stat-card i {
        font-size: 2rem;
        color: #27ae60;
    }

    .admin-stat-card h3 {
        color: #2c3e50;
        font-size: 1.8rem;
        margin-bottom: 5px;
    }

    .admin-stat-card p {
        color: #7f8c8d;
        font-size: 0.9rem;
    }

    /* Pagination */
    .eco-pagination {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 20px;
        margin-top: 40px;
        padding: 20px;
        background: white;
        border-radius: 15px;
        box-shadow: 0 10px 30px rgba(46, 204, 113, 0.05);
    }

    .page-info {
        color: #7f8c8d;
        font-size: 1rem;
        font-weight: 600;
    }

    /* Footer */
    .footer {
        background: linear-gradient(45deg, #2c3e50, #34495e);
        color: white;
        padding: 60px 0 20px;
        margin-top: 80px;
    }

    .footer-content {
        max-width: 1400px;
        margin: 0 auto;
        padding: 0 30px;
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 40px;
    }

    .footer-section h3 {
        color: #27ae60;
        font-size: 1.5rem;
        margin-bottom: 25px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .footer-section p, .footer-section a {
        color: #ecf0f1;
        line-height: 1.8;
        margin-bottom: 10px;
        text-decoration: none;
        transition: color 0.3s ease;
    }

    .footer-section a:hover {
        color: #27ae60;
    }

    .social-icons {
        display: flex;
        gap: 15px;
        margin-top: 20px;
    }

    .social-icons a {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: rgba(255,255,255,0.1);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        transition: all 0.3s ease;
    }

    .social-icons a:hover {
        background: #27ae60;
        transform: translateY(-3px);
    }

    .footer-bottom {
        text-align: center;
        padding: 25px;
        margin-top: 60px;
        border-top: 1px solid rgba(255,255,255,0.1);
        color: #bdc3c7;
    }

    .eco-message {
        margin-top: 15px;
        color: #27ae60 !important;
        font-style: italic;
        font-size: 1.1rem;
    }

    /* View All Section */
    .view-all {
        text-align: center;
        margin-top: 40px;
    }

    /* Community Impact */
    .community-impact {
        background: white;
        border-radius: 20px;
        padding: 40px;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.1);
        margin: 60px 0;
    }

    .community-impact h2 {
        text-align: center;
        color: #2c3e50;
        font-size: 2.5rem;
        margin-bottom: 40px;
    }

    .impact-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 30px;
    }

    .impact-stat {
        display: flex;
        align-items: center;
        gap: 25px;
        padding: 30px;
        background: #f8f9fa;
        border-radius: 15px;
        border: 2px solid #ecf0f1;
        transition: all 0.3s ease;
        cursor: pointer;
    }

    .impact-stat:hover {
        transform: translateY(-10px);
        border-color: #27ae60;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.15);
    }

    .impact-stat i {
        font-size: 3rem;
        color: #27ae60;
    }

    .impact-stat h3 {
        color: #2c3e50;
        font-size: 2.5rem;
        margin-bottom: 5px;
    }

    .impact-stat p {
        color: #7f8c8d;
        font-size: 1.1rem;
    }

    /* Recent Reports */
    .recent-reports {
        margin: 60px 0;
    }

    .recent-reports h2 {
        text-align: center;
        color: #2c3e50;
        font-size: 2.5rem;
        margin-bottom: 40px;
    }

    /* Achievements */
    .eco-achievements {
        background: white;
        border-radius: 20px;
        padding: 40px;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.1);
        margin: 40px 0;
    }

    .eco-achievements h2 {
        color: #2c3e50;
        font-size: 2rem;
        margin-bottom: 30px;
    }

    .achievements-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 25px;
    }

    .achievement-card {
        background: #f8f9fa;
        border-radius: 15px;
        padding: 30px;
        text-align: center;
        border: 3px solid transparent;
        transition: all 0.3s ease;
        position: relative;
    }

    .achievement-card.unlocked {
        border-color: #27ae60;
        background: #eafaf1;
    }

    .achievement-card.locked {
        border-color: #ecf0f1;
        opacity: 0.7;
    }

    .achievement-card i {
        font-size: 3rem;
        margin-bottom: 20px;
    }

    .achievement-card.unlocked i {
        color: #27ae60;
    }

    .achievement-card.locked i {
        color: #bdc3c7;
    }

    .achievement-card h4 {
        color: #2c3e50;
        font-size: 1.3rem;
        margin-bottom: 10px;
    }

    .achievement-card p {
        color: #7f8c8d;
        font-size: 0.95rem;
        margin-bottom: 15px;
    }

    .achievement-badge {
        display: inline-block;
        padding: 5px 15px;
        border-radius: 15px;
        font-size: 0.8rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .achievement-badge.unlocked {
        background: #27ae60;
        color: white;
    }

    .achievement-badge.locked {
        background: #ecf0f1;
        color: #7f8c8d;
    }

    /* Filter Tabs */
    .eco-filter-tabs {
        display: flex;
        gap: 10px;
        margin-bottom: 20px;
        flex-wrap: wrap;
    }

    .filter-tab {
        padding: 12px 25px;
        background: #f8f9fa;
        border: 2px solid #ecf0f1;
        border-radius: 25px;
        color: #7f8c8d;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
    }

    .filter-tab:hover {
        background: #ecf0f1;
        color: #2c3e50;
    }

    .filter-tab.active {
        background: linear-gradient(45deg, #27ae60, #2ecc71);
        color: white;
        border-color: #27ae60;
    }

    /* Recent Activity */
    .recent-activity {
        background: white;
        border-radius: 20px;
        padding: 40px;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.1);
        margin: 40px 0;
    }

    .recent-activity h2 {
        color: #2c3e50;
        font-size: 2rem;
        margin-bottom: 30px;
    }

    /* Staff Section */
    .eco-staff-section {
        background: linear-gradient(45deg, #f8f9fa, #ecf0f1);
        border-radius: 20px;
        padding: 40px;
        margin: 40px 0;
        border: 2px solid #ecf0f1;
    }

    .eco-staff-section h2 {
        color: #2c3e50;
        font-size: 2rem;
        margin-bottom: 30px;
    }

    .eco-staff-actions {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 25px;
    }

    .eco-staff-stat {
        background: white;
        border-radius: 15px;
        padding: 30px;
        text-align: center;
        cursor: pointer;
        transition: all 0.3s ease;
        border: 2px solid #ecf0f1;
    }

    .eco-staff-stat:hover {
        transform: translateY(-5px);
        border-color: #27ae60;
        box-shadow: 0 10px 30px rgba(46, 204, 113, 0.1);
    }

    .eco-staff-stat h3 {
        color: #2c3e50;
        font-size: 2.5rem;
        margin-bottom: 10px;
    }

    .eco-staff-stat p {
        color: #7f8c8d;
        font-size: 1.1rem;
    }

    /* My Reports Cards */
    .eco-my-report-card {
        background: white;
        border-radius: 15px;
        padding: 25px;
        cursor: pointer;
        transition: all 0.3s ease;
        border: 2px solid #ecf0f1;
        margin-bottom: 20px;
    }

    .eco-my-report-card:hover {
        transform: translateY(-5px);
        border-color: #27ae60;
        box-shadow: 0 15px 35px rgba(46, 204, 113, 0.15);
    }

    .my-report-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
    }

    .my-report-header h4 {
        color: #2c3e50;
        font-size: 1.3rem;
        flex: 1;
    }

    .my-report-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-top: 20px;
        border-top: 2px solid #ecf0f1;
        margin-top: 20px;
    }

    .my-report-footer > div {
        display: flex;
        gap: 15px;
        align-items: center;
        flex-wrap: wrap;
    }

    .carbon-saved {
        display: flex;
        align-items: center;
        gap: 5px;
        color: #27ae60;
        font-weight: 600;
        font-size: 0.9rem;
    }

    .report-actions {
        display: flex;
        gap: 10px;
    }

    /* No Data Message */
    .no-data {
        text-align: center;
        padding: 60px 30px;
        background: white;
        border-radius: 20px;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.1);
        margin: 40px 0;
    }

    .no-data i {
        color: #ecf0f1;
        margin-bottom: 20px;
    }

    .no-data h3 {
        color: #2c3e50;
        font-size: 1.8rem;
        margin-bottom: 15px;
    }

    .no-data p {
        color: #7f8c8d;
        font-size: 1.1rem;
        margin-bottom: 25px;
    }

    /* Eco Search and Filter */
    .eco-filter-form {
        display: flex;
        gap: 20px;
        align-items: center;
        flex-wrap: wrap;
        background: white;
        padding: 25px;
        border-radius: 15px;
        box-shadow: 0 10px 30px rgba(46, 204, 113, 0.05);
        margin-bottom: 30px;
    }

    .eco-filter-group, .eco-search-group {
        flex: 1;
        min-width: 250px;
    }

    .eco-search {
        width: 100%;
        padding: 15px;
        border: 2px solid #ecf0f1;
        border-radius: 25px;
        font-size: 1rem;
        transition: all 0.3s ease;
        padding-right: 50px;
    }

    .eco-search:focus {
        border-color: #27ae60;
        outline: none;
        box-shadow: 0 0 0 3px rgba(46, 204, 113, 0.1);
    }

    .eco-search-btn {
        position: absolute;
        right: 15px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        color: #27ae60;
        cursor: pointer;
        font-size: 1.2rem;
    }

    /* Reports Grid Large */
    .eco-reports-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
        gap: 25px;
        margin: 30px 0;
    }

    .eco-report-card-large {
        background: white;
        border-radius: 15px;
        overflow: hidden;
        box-shadow: 0 10px 30px rgba(46, 204, 113, 0.1);
        transition: all 0.3s ease;
        cursor: pointer;
        border: 2px solid #ecf0f1;
    }

    .eco-report-card-large:hover {
        transform: translateY(-10px);
        border-color: #27ae60;
        box-shadow: 0 15px 40px rgba(46, 204, 113, 0.15);
    }

    .eco-report-image {
        height: 200px;
        background-size: cover;
        background-position: center;
        position: relative;
    }

    .eco-report-content {
        padding: 25px;
    }

    /* Form Help */
    .eco-form-help {
        background: linear-gradient(45deg, #f8f9fa, #ecf0f1);
        border-radius: 15px;
        padding: 30px;
        margin-top: 40px;
        border-left: 5px solid #27ae60;
    }

    .eco-form-help h3 {
        color: #2c3e50;
        font-size: 1.5rem;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .eco-form-help ul {
        list-style: none;
        padding: 0;
    }

    .eco-form-help li {
        color: #2c3e50;
        margin-bottom: 15px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .eco-form-help li i {
        color: #27ae60;
    }

    /* Page Header */
    .page-header {
        text-align: center;
        margin-bottom: 40px;
    }

    .page-header h1 {
        color: #2c3e50;
        font-size: 2.8rem;
        margin-bottom: 10px;
    }

    .page-header p {
        color: #7f8c8d;
        font-size: 1.2rem;
    }

    /* Dashboard Header */
    .dashboard-header {
        text-align: center;
        margin-bottom: 40px;
    }

    .dashboard-header h1 {
        color: #2c3e50;
        font-size: 2.8rem;
        margin-bottom: 10px;
    }

    .dashboard-header p {
        color: #7f8c8d;
        font-size: 1.2rem;
        margin-bottom: 20px;
    }

    /* Form Help Tips */
    .eco-form-help-tips {
        background: #eafaf1;
        border-radius: 15px;
        padding: 25px;
        margin-top: 20px;
        border: 2px solid #27ae60;
    }

    .eco-form-help-tips h4 {
        color: #27ae60;
        margin-bottom: 15px;
        font-size: 1.2rem;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .eco-form-help-tips ul {
        list-style: none;
        padding-left: 0;
    }

    .eco-form-help-tips li {
        color: #2c3e50;
        margin-bottom: 10px;
        display: flex;
        align-items: flex-start;
        gap: 10px;
    }

    .eco-form-help-tips li i {
        color: #27ae60;
        margin-top: 3px;
    }

    /* My Reports Filters */
    .eco-my-reports-filters {
        display: flex;
        flex-direction: column;
        gap: 20px;
        margin-bottom: 30px;
    }

    .eco-my-reports-filter-form {
        display: flex;
        flex-direction: column;
        gap: 20px;
    }

    /* Recent Reports Grid */
    .recent-reports-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
        gap: 25px;
        margin-top: 30px;
    }
    ';
}

function getHealthyEnvironmentJS() {
    return '
    function toggleMobileMenu() {
        const menu = document.getElementById("mobileMenu");
        menu.style.display = menu.style.display === "flex" ? "none" : "flex";
    }

    // Close mobile menu when clicking outside
    document.addEventListener("click", function(event) {
        const menu = document.getElementById("mobileMenu");
        const button = document.querySelector(".mobile-menu-btn");
        
        if (menu.style.display === "flex" && !menu.contains(event.target) && !button.contains(event.target)) {
            menu.style.display = "none";
        }
    });

    // Add smooth scrolling to all links
    document.querySelectorAll(\'a[href^="#"]\').forEach(anchor => {
        anchor.addEventListener("click", function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute("href"));
            if (target) {
                target.scrollIntoView({
                    behavior: "smooth",
                    block: "start"
                });
            }
        });
    });

    // Form validation
    function validateForm(formId) {
        const form = document.getElementById(formId);
        const inputs = form.querySelectorAll("input[required], textarea[required], select[required]");
        let isValid = true;

        inputs.forEach(input => {
            if (!input.value.trim()) {
                input.style.borderColor = "#e74c3c";
                input.parentElement.classList.add("error");
                isValid = false;
            } else {
                input.style.borderColor = "#27ae60";
                input.parentElement.classList.remove("error");
            }
        });

        return isValid;
    }

    // Auto-hide alerts after 5 seconds
    setTimeout(() => {
        const alerts = document.querySelectorAll(".alert");
        alerts.forEach(alert => {
            alert.style.opacity = "0";
            setTimeout(() => alert.remove(), 300);
        });
    }, 5000);

    // Password strength checker
    function checkPasswordStrength(password) {
        let strength = 0;
        
        if (password.length >= 8) strength++;
        if (/[a-z]/.test(password)) strength++;
        if (/[A-Z]/.test(password)) strength++;
        if (/[0-9]/.test(password)) strength++;
        if (/[^a-zA-Z0-9]/.test(password)) strength++;
        
        return strength;
    }

    // Real-time character counter
    function setupCharacterCounters() {
        document.querySelectorAll("input[maxlength], textarea[maxlength]").forEach(input => {
            const maxLength = input.getAttribute("maxlength");
            const counterId = input.id + "Counter";
            
            const counter = document.createElement("small");
            counter.className = "char-counter";
            counter.id = counterId;
            counter.textContent = "0/" + maxLength;
            input.parentNode.appendChild(counter);
            
            input.addEventListener("input", function() {
                const length = this.value.length;
                counter.textContent = length + "/" + maxLength;
                
                if (length > maxLength * 0.9) {
                    counter.style.color = "#e74c3c";
                } else if (length > maxLength * 0.75) {
                    counter.style.color = "#f39c12";
                } else {
                    counter.style.color = "#27ae60";
                }
            });
        });
    }

    // Image preview for file inputs
    function setupImagePreview() {
        document.querySelectorAll("input[type=\'file\']").forEach(input => {
            input.addEventListener("change", function() {
                if (this.files && this.files[0]) {
                    const reader = new FileReader();
                    const previewId = this.id + "Preview";
                    
                    reader.onload = function(e) {
                        let preview = document.getElementById(previewId);
                        if (!preview) {
                            preview = document.createElement("div");
                            preview.id = previewId;
                            preview.className = "image-preview";
                            input.parentNode.appendChild(preview);
                        }
                        
                        preview.innerHTML = \'<img src="\' + e.target.result + \'" alt="Preview">\';
                    };
                    
                    reader.readAsDataURL(this.files[0]);
                }
            });
        });
    }

    // Initialize all JavaScript functionality
    document.addEventListener("DOMContentLoaded", function() {
        setupCharacterCounters();
        setupImagePreview();
        
        // Add loading state to forms
        document.querySelectorAll("form").forEach(form => {
            form.addEventListener("submit", function() {
                const submitBtn = this.querySelector("button[type=\'submit\']");
                if (submitBtn) {
                    submitBtn.innerHTML = \'<i class="fas fa-spinner fa-spin"></i> Processing...\';
                    submitBtn.disabled = true;
                }
            });
        });
    });

    // Copy to clipboard function
    function copyToClipboard(text) {
        navigator.clipboard.writeText(text).then(() => {
            showToast("Copied to clipboard!", "success");
        }).catch(err => {
            showToast("Failed to copy", "error");
        });
    }

    // Toast notification
    function showToast(message, type = "info") {
        const toast = document.createElement("div");
        toast.className = \'toast toast-\' + type;
        toast.innerHTML = \'<span>\' + message + \'</span><button onclick="this.parentElement.remove()">&times;</button>\';
        document.body.appendChild(toast);
        
        setTimeout(() => toast.classList.add("show"), 10);
        setTimeout(() => {
            toast.classList.remove("show");
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    }

    // Add toast styles
    const toastStyles = document.createElement("style");
    toastStyles.textContent = \`
        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: white;
            padding: 15px 25px;
            border-radius: 10px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            z-index: 10000;
            transform: translateY(100px);
            opacity: 0;
            transition: all 0.3s ease;
            min-width: 300px;
            border-left: 4px solid #27ae60;
        }
        .toast.show {
            transform: translateY(0);
            opacity: 1;
        }
        .toast-success { border-color: #27ae60; }
        .toast-error { border-color: #e74c3c; }
        .toast-info { border-color: #3498db; }
        .toast button {
            background: none;
            border: none;
            font-size: 1.2rem;
            cursor: pointer;
            color: #7f8c8d;
        }
    \`;
    document.head.appendChild(toastStyles);

    // Confirmation dialog
    function confirmAction(message, callback) {
        if (confirm(message)) {
            callback();
        }
    }

    // Format dates nicely
    function formatDate(dateString) {
        const date = new Date(dateString);
        return date.toLocaleDateString("en-US", {
            year: "numeric",
            month: "long",
            day: "numeric",
            hour: "2-digit",
            minute: "2-digit"
        });
    }

    // Initialize date formatting
    document.querySelectorAll(".format-date").forEach(element => {
        if (element.dataset.date) {
            element.textContent = formatDate(element.dataset.date);
        }
    });
    ';
}

// ============================================
// DATABASE TABLES CREATION (Run once)
// ============================================
function createDatabaseTables() {
    global $conn;
    
    $sql = "
    -- Create users table
    CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        email VARCHAR(100) UNIQUE NOT NULL,
        full_name VARCHAR(100) NOT NULL,
        address TEXT,
        role ENUM('resident', 'staff', 'admin') DEFAULT 'resident',
        status ENUM('active', 'inactive') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    );

    -- Create waste_reports table
    CREATE TABLE IF NOT EXISTS waste_reports (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        title VARCHAR(200) NOT NULL,
        description TEXT NOT NULL,
        location VARCHAR(200) NOT NULL,
        waste_type ENUM('plastic', 'organic', 'paper', 'metal', 'glass', 'hazardous', 'mixed') DEFAULT 'mixed',
        image_url VARCHAR(500),
        status ENUM('pending', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
        reported_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        resolved_date TIMESTAMP NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    );

    -- Create comments table
    CREATE TABLE IF NOT EXISTS comments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        report_id INT NOT NULL,
        user_id INT NOT NULL,
        comment TEXT NOT NULL,
        comment_type ENUM('general', 'suggestion', 'solution', 'appreciation') DEFAULT 'general',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (report_id) REFERENCES waste_reports(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    );

    -- Create indexes for better performance
    CREATE INDEX idx_user_status ON users(status, role);
    CREATE INDEX idx_report_status ON waste_reports(status, waste_type);
    CREATE INDEX idx_report_user ON waste_reports(user_id);
    CREATE INDEX idx_report_date ON waste_reports(reported_at);
    CREATE INDEX idx_comment_report ON comments(report_id);
    CREATE INDEX idx_comment_user ON comments(user_id);
    ";
    
    // Split the SQL statements and execute them
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    
    foreach ($statements as $statement) {
        if (!empty($statement)) {
            if (!$conn->query($statement . ';')) {
                echo "Error creating table: " . $conn->error . "<br>";
            }
        }
    }
    
    // Create default admin user if no users exist
    $result = $conn->query("SELECT COUNT(*) as count FROM users");
    $row = $result->fetch_assoc();
    
    if ($row['count'] == 0) {
        $admin_password = hashPassword('admin123');
        $sql = "INSERT INTO users (username, password, email, full_name, role) 
                VALUES ('admin', '$admin_password', 'admin@environment.local', 'System Administrator', 'admin')";
        $conn->query($sql);
    }
}

// Uncomment the line below to create tables on first run
// createDatabaseTables();

// Close database connection
$conn->close();
?>