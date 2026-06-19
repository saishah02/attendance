<?php
session_start();

// Database Configuration
$host = 'localhost';
$username = 'root'; // Change as needed
$password = ''; // Change as needed
$database = 'attendance_system'; // Change as needed

// Create database connection
try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Check if user is logged in
if (!isset($_SESSION['logged_in'])) {
    header('Location: login.php');
    exit();
}

$user_id = $_SESSION['user_id'] ?? 1; // Default to 1 if not set
$username = $_SESSION['username'] ?? 'john@company.com';

// Handle Attendance Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['attendance_action'])) {
    $action = $_POST['attendance_action'];
    $current_time = date('H:i:s');
    $current_date = date('Y-m-d');
    
    try {
        // Check if record exists for today
        $check_stmt = $pdo->prepare("SELECT * FROM attendance WHERE emp_id = ? AND date = ?");
        $check_stmt->execute([$user_id, $current_date]);
        $existing_record = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($existing_record) {
            // Update existing record
            $update_stmt = $pdo->prepare("UPDATE attendance SET $action = ? WHERE emp_id = ? AND date = ?");
            $update_stmt->execute([$current_time, $user_id, $current_date]);
        } else {
            // Insert new record
            $insert_stmt = $pdo->prepare("INSERT INTO attendance (emp_id, date, $action) VALUES (?, ?, ?)");
            $insert_stmt->execute([$user_id, $current_date, $current_time]);
        }
        
        $_SESSION['success'] = ucfirst(str_replace('_', ' ', $action)) . " recorded successfully!";
        header("Location: ".$_SERVER['PHP_SELF']);
        exit();
        
    } catch(PDOException $e) {
        $_SESSION['error'] = "Error recording attendance: " . $e->getMessage();
    }
}

// Handle Leave Application
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['leave_type'])) {
    $leave_type = $_POST['leave_type'];
    $start_date = $_POST['leave_start'];
    $end_date = $_POST['leave_end'];
    
    try {
        // First try the correct table name
        $stmt = $pdo->prepare("INSERT INTO leave_applications (emp_id, leave_type, start_date, end_date, status) VALUES (?, ?, ?, ?, 'Pending')");
        $stmt->execute([$user_id, $leave_type, $start_date, $end_date]);
        
        $_SESSION['success'] = "Leave application submitted successfully!";
        header("Location: ".$_SERVER['PHP_SELF']);
        exit();
        
    } catch(PDOException $e) {
        // If table doesn't exist, try creating it
        try {
            $create_table = $pdo->exec("CREATE TABLE IF NOT EXISTS leave_applications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                emp_id INT NOT NULL,
                leave_type VARCHAR(50) NOT NULL,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                status ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
                applied_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (emp_id) REFERENCES employee(emp_id)
            )");
            
            // Retry the insert
            $stmt = $pdo->prepare("INSERT INTO leave_applications (emp_id, leave_type, start_date, end_date, status) VALUES (?, ?, ?, ?, 'Pending')");
            $stmt->execute([$user_id, $leave_type, $start_date, $end_date]);
            
            $_SESSION['success'] = "Leave application submitted successfully!";
            header("Location: ".$_SERVER['PHP_SELF']);
            exit();
            
        } catch(PDOException $e2) {
            $_SESSION['error'] = "Error submitting leave application: " . $e2->getMessage();
        }
    }
}

// Handle Profile Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $name = $_POST['profile_name'];
    $email = $_POST['profile_email'];
    $password = $_POST['profile_password'];
    
    try {
        if (!empty($password)) {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE employee SET name = ?, email = ?, password = ? WHERE emp_id = ?");
            $stmt->execute([$name, $email, $hashed_password, $user_id]);
        } else {
            $stmt = $pdo->prepare("UPDATE employee SET name = ?, email = ? WHERE emp_id = ?");
            $stmt->execute([$name, $email, $user_id]);
        }
        
        $_SESSION['success'] = "Profile updated successfully!";
        header("Location: ".$_SERVER['PHP_SELF']);
        exit();
        
    } catch(PDOException $e) {
        $_SESSION['error'] = "Error updating profile: " . $e->getMessage();
    }
}

// Get current employee data
try {
    $stmt = $pdo->prepare("SELECT * FROM employee WHERE emp_id = ?");
    $stmt->execute([$user_id]);
    $employee = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$employee) {
        die("Employee not found");
    }
} catch(PDOException $e) {
    die("Error fetching employee data: " . $e->getMessage());
}

// Get dashboard statistics
try {
    $total_employees_stmt = $pdo->query("SELECT COUNT(*) as total FROM employee WHERE status = 'Active'");
    $total_employees = $total_employees_stmt->fetchColumn();
    
    $today = date('Y-m-d');
    $employees_attended_stmt = $pdo->prepare("SELECT COUNT(DISTINCT emp_id) as attended FROM attendance WHERE date = ? AND clock_in IS NOT NULL");
    $employees_attended_stmt->execute([$today]);
    $employees_attended_today = $employees_attended_stmt->fetchColumn();
    
    $attendance_percentage = $total_employees > 0 ? ($employees_attended_today / $total_employees) * 100 : 0;
    
} catch(PDOException $e) {
    $total_employees = 0;
    $employees_attended_today = 0;
    $attendance_percentage = 0;
}

// Get attendance records for current user
try {
    $attendance_stmt = $pdo->prepare("SELECT * FROM attendance WHERE emp_id = ? ORDER BY date DESC LIMIT 10");
    $attendance_stmt->execute([$user_id]);
    $attendance_records = $attendance_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $attendance_records = [];
}

// Get leave records for current user - FIXED QUERY
try {
    // First try leave_applications table
    $leave_stmt = $pdo->prepare("SELECT * FROM leave_applications WHERE emp_id = ? ORDER BY start_date DESC LIMIT 10");
    $leave_stmt->execute([$user_id]);
    $leave_records = $leave_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // If no records found, try leave_record table (fallback)
    if (empty($leave_records)) {
        $leave_stmt = $pdo->prepare("SELECT * FROM leave_record WHERE emp_id = ? ORDER BY start_date DESC LIMIT 10");
        $leave_stmt->execute([$user_id]);
        $leave_records = $leave_stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch(PDOException $e) {
    // If both tables don't exist, create sample data for demonstration
    $leave_records = [];
    
    // Create sample leave records for demonstration
    $sample_leave_records = [
        [
            'leave_type' => 'Vacation',
            'start_date' => date('Y-m-d', strtotime('-10 days')),
            'end_date' => date('Y-m-d', strtotime('-7 days')),
            'status' => 'Approved'
        ],
        [
            'leave_type' => 'Sick Leave',
            'start_date' => date('Y-m-d', strtotime('-3 days')),
            'end_date' => date('Y-m-d', strtotime('-2 days')),
            'status' => 'Pending'
        ]
    ];
    
    // Use sample data if no real records exist
    if (empty($leave_records)) {
        $leave_records = $sample_leave_records;
    }
}

// Get today's attendance status
try {
    $today_attendance_stmt = $pdo->prepare("SELECT * FROM attendance WHERE emp_id = ? AND date = ?");
    $today_attendance_stmt->execute([$user_id, $today]);
    $today_attendance = $today_attendance_stmt->fetch(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $today_attendance = [];
}

// Initialize session variables for tracking attendance if not set
if (!isset($_SESSION['attendance'])) {
    $_SESSION['attendance'] = [
        'last_clock_in' => $today_attendance['clock_in'] ?? null,
        'last_clock_out' => $today_attendance['clock_out'] ?? null,
        'last_lunch_in' => $today_attendance['lunch_in'] ?? null,
        'last_lunch_out' => $today_attendance['lunch_out'] ?? null
    ];
}

// Get current time
$current_time = date('H:i:s');
$current_date = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: #f5f7fa;
            color: #333;
            line-height: 1.6;
        }
        
        .container {
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar Styles */
        .sidebar {
            width: 250px;
            background: linear-gradient(180deg, #2c3e50, #1a252f);
            color: white;
            padding: 20px 0;
            transition: all 0.3s;
            box-shadow: 3px 0 10px rgba(0, 0, 0, 0.1);
        }
        
        .logo {
            text-align: center;
            padding: 20px 0;
            border-bottom: 1px solid #34495e;
            margin-bottom: 20px;
        }
        
        .logo h2 {
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .nav-links {
            list-style: none;
        }
        
        .nav-links li {
            padding: 15px 25px;
            border-left: 4px solid transparent;
            transition: all 0.3s;
        }
        
        .nav-links li:hover {
            background: #34495e;
            border-left: 4px solid #3498db;
        }
        
        .nav-links li.active {
            background: #34495e;
            border-left: 4px solid #3498db;
        }
        
        .nav-links a {
            color: white;
            text-decoration: none;
            display: flex;
            align-items: center;
            font-weight: 500;
        }
        
        .nav-links i {
            margin-right: 15px;
            font-size: 1.2rem;
            width: 20px;
            text-align: center;
        }
        
        /* Main Content Styles */
        .main-content {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 15px 20px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        
        .header h1 {
            color: #2c3e50;
            font-size: 1.8rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .user-info span {
            font-weight: 500;
            color: #2c3e50;
        }
        
        .btn {
            padding: 8px 15px;
            background: #e74c3c;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            border: none;
            cursor: pointer;
            font-size: 0.9rem;
            transition: background 0.3s;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .btn:hover {
            background: #c0392b;
        }
        
        /* Card Styles */
        .card {
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            padding: 20px;
            margin-bottom: 20px;
            transition: transform 0.3s;
        }
        
        .card:hover {
            transform: translateY(-5px);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        
        .card-header h2 {
            color: #2c3e50;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* Dashboard Stats */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 8px;
            padding: 25px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            text-align: center;
            transition: transform 0.3s;
            border-top: 4px solid #3498db;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-card h3 {
            font-size: 1rem;
            color: #7f8c8d;
            margin-bottom: 10px;
        }
        
        .stat-card .value {
            font-size: 2rem;
            font-weight: bold;
            color: #2c3e50;
            margin: 10px 0;
        }
        
        .attendance-percentage {
            font-size: 2.5rem;
            font-weight: bold;
            color: #27ae60;
            margin: 10px 0;
        }
        
        .stat-icon {
            font-size: 2.5rem;
            color: #3498db;
            margin-bottom: 15px;
        }
        
        /* Attendance Actions */
        .attendance-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .action-btn {
            padding: 15px;
            border: none;
            border-radius: 8px;
            color: white;
            font-weight: bold;
            cursor: pointer;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            transition: all 0.3s;
        }
        
        .action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .action-btn i {
            font-size: 1.5rem;
        }
        
        .clock-in {
            background: #27ae60;
        }
        
        .clock-out {
            background: #e74c3c;
        }
        
        .lunch-in {
            background: #f39c12;
        }
        
        .lunch-out {
            background: #9b59b6;
        }
        
        .last-action {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .last-action h3 {
            margin-bottom: 10px;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .last-action-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .last-action-item {
            background: white;
            padding: 15px;
            border-radius: 5px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        
        .last-action-item .label {
            font-size: 0.9rem;
            color: #7f8c8d;
            margin-bottom: 5px;
        }
        
        .last-action-item .value {
            font-size: 1.1rem;
            font-weight: bold;
            color: #2c3e50;
        }
        
        /* Table Styles */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        
        table th, table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }
        
        table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #2c3e50;
        }
        
        .status-approved {
            background: #d4edda;
            color: #155724;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .status-rejected {
            background: #f8d7da;
            color: #721c24;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .status-present {
            background: #d4edda;
            color: #155724;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        /* Profile Styles */
        .profile-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        .profile-item {
            margin-bottom: 15px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 5px;
        }
        
        .profile-label {
            font-weight: 600;
            color: #7f8c8d;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .profile-value {
            color: #2c3e50;
            padding-left: 26px;
        }
        
        /* Form Styles */
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #2c3e50;
        }
        
        .form-control {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 1rem;
            transition: border 0.3s;
        }
        
        .form-control:focus {
            border-color: #3498db;
            outline: none;
            box-shadow: 0 0 0 2px rgba(52, 152, 219, 0.2);
        }
        
        .btn-primary {
            background: #3498db;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-primary:hover {
            background: #2980b9;
        }
        
        /* Hidden Content */
        .content-section {
            display: none;
            animation: fadeIn 0.5s ease-in-out;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .content-section.active {
            display: block;
        }
        
        /* Alert Styles */
        .alert {
            padding: 12px 15px;
            border-radius: 4px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        
        /* Progress Bar */
        .progress-container {
            margin: 15px 0;
        }
        
        .progress-bar {
            height: 10px;
            background: #ecf0f1;
            border-radius: 5px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: #27ae60;
            border-radius: 5px;
            transition: width 0.5s ease-in-out;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .container {
                flex-direction: column;
            }
            
            .sidebar {
                width: 100%;
                height: auto;
            }
            
            .nav-links {
                display: flex;
                justify-content: space-around;
            }
            
            .nav-links li {
                border-left: none;
                border-bottom: 4px solid transparent;
                padding: 10px 15px;
                flex: 1;
                text-align: center;
            }
            
            .nav-links li:hover, .nav-links li.active {
                border-left: none;
                border-bottom: 4px solid #3498db;
            }
            
            .nav-links a {
                flex-direction: column;
                font-size: 0.8rem;
            }
            
            .nav-links i {
                margin-right: 0;
                margin-bottom: 5px;
                font-size: 1.2rem;
            }
            
            .profile-info {
                grid-template-columns: 1fr;
            }
            
            .header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            
            .stats-container {
                grid-template-columns: 1fr;
            }
            
            .attendance-actions {
                grid-template-columns: 1fr;
            }
            
            .last-action-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="logo">
                <h2><i class="fas fa-user-tie"></i> Staff Portal</h2>
            </div>
            <ul class="nav-links">
                <li class="active" data-target="dashboard">
                    <a href="#"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                </li>
                <li data-target="attendance">
                    <a href="#"><i class="fas fa-calendar-check"></i> Attendance</a>
                </li>
                <li data-target="leave">
                    <a href="#"><i class="fas fa-clipboard-list"></i> Leave Records</a>
                </li>
                <li data-target="profile">
                    <a href="#"><i class="fas fa-user-circle"></i> Profile</a>
                </li>
            </ul>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="header">
                <h1><i class="fas fa-tachometer-alt"></i> Staff Dashboard</h1>
                <div class="user-info">
                    <span><i class="fas fa-user"></i> Welcome, <?php echo htmlspecialchars($employee['name']); ?>!</span>
                    <a href="logout.php" class="btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
            </div>

            <!-- Display Messages -->
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <span><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></span>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></span>
                </div>
            <?php endif; ?>
            
            <!-- Dashboard Section -->
            <div id="dashboard" class="content-section active">
                <div class="stats-container">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <h3>Total Employees</h3>
                        <div class="value"><?php echo $total_employees; ?></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-user-check"></i>
                        </div>
                        <h3>Employees Attended Today</h3>
                        <div class="value"><?php echo $employees_attended_today; ?></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-chart-pie"></i>
                        </div>
                        <h3>Attendance Percentage</h3>
                        <div class="attendance-percentage"><?php echo number_format($attendance_percentage, 1); ?>%</div>
                        <div class="progress-container">
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo $attendance_percentage; ?>%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Attendance Section -->
            <div id="attendance" class="content-section">
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-user-clock"></i> Attendance Actions</h2>
                    </div>
                    
                    <form method="POST" id="attendance-form">
                        <input type="hidden" name="attendance_action" id="attendance_action" value="">
                        <div class="attendance-actions">
                            <button type="button" class="action-btn clock-in" onclick="setAttendanceAction('clock_in')">
                                <i class="fas fa-sign-in-alt"></i>
                                <span>Clock In</span>
                            </button>
                            <button type="button" class="action-btn clock-out" onclick="setAttendanceAction('clock_out')">
                                <i class="fas fa-sign-out-alt"></i>
                                <span>Clock Out</span>
                            </button>
                            <button type="button" class="action-btn lunch-in" onclick="setAttendanceAction('lunch_in')">
                                <i class="fas fa-utensils"></i>
                                <span>Lunch In</span>
                            </button>
                            <button type="button" class="action-btn lunch-out" onclick="setAttendanceAction('lunch_out')">
                                <i class="fas fa-utensils"></i>
                                <span>Lunch Out</span>
                            </button>
                        </div>
                    </form>
                    
                    <div class="last-action">
                        <h3><i class="fas fa-history"></i> Today's Attendance</h3>
                        <div class="last-action-grid">
                            <div class="last-action-item">
                                <div class="label">Clock In</div>
                                <div class="value"><?php echo $today_attendance['clock_in'] ?? 'Not recorded'; ?></div>
                            </div>
                            <div class="last-action-item">
                                <div class="label">Clock Out</div>
                                <div class="value"><?php echo $today_attendance['clock_out'] ?? 'Not recorded'; ?></div>
                            </div>
                            <div class="last-action-item">
                                <div class="label">Lunch In</div>
                                <div class="value"><?php echo $today_attendance['lunch_in'] ?? 'Not recorded'; ?></div>
                            </div>
                            <div class="last-action-item">
                                <div class="label">Lunch Out</div>
                                <div class="value"><?php echo $today_attendance['lunch_out'] ?? 'Not recorded'; ?></div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-history"></i> Attendance History</h2>
                    </div>
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Clock In</th>
                                <th>Clock Out</th>
                                <th>Lunch In</th>
                                <th>Lunch Out</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($attendance_records as $record): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($record['date']); ?></td>
                                <td><?php echo htmlspecialchars($record['clock_in'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($record['clock_out'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($record['lunch_in'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($record['lunch_out'] ?? '-'); ?></td>
                                <td>
                                    <span class="status-present">
                                        <i class="fas fa-check-circle"></i> 
                                        <?php echo (!empty($record['clock_in'])) ? 'Present' : 'Absent'; ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($attendance_records)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center;">No attendance records found.</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Leave Records Section -->
            <div id="leave" class="content-section">
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-edit"></i> Apply for Leave</h2>
                    </div>
                    <form method="POST">
                        <div class="form-group">
                            <label for="leave-type"><i class="fas fa-list-alt"></i> Leave Type</label>
                            <select id="leave-type" name="leave_type" class="form-control" required>
                                <option value="">Select Leave Type</option>
                                <option value="Vacation">Vacation</option>
                                <option value="Sick Leave">Sick Leave</option>
                                <option value="Personal">Personal Leave</option>
                                <option value="Emergency">Emergency Leave</option>
                                <option value="Maternity">Maternity Leave</option>
                                <option value="Paternity">Paternity Leave</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="leave-start"><i class="fas fa-calendar-alt"></i> Start Date</label>
                            <input type="date" id="leave-start" name="leave_start" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label for="leave-end"><i class="fas fa-calendar-alt"></i> End Date</label>
                            <input type="date" id="leave-end" name="leave_end" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Submit Leave Request</button>
                    </form>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-clipboard-list"></i> Leave History</h2>
                    </div>
                    <table>
                        <thead>
                            <tr>
                                <th>Leave Type</th>
                                <th>Start Date</th>
                                <th>End Date</th>
                                <th>Status</th>
                                <th>Applied Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($leave_records as $record): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($record['leave_type'] ?? $record['type'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($record['start_date']); ?></td>
                                <td><?php echo htmlspecialchars($record['end_date']); ?></td>
                                <td>
                                    <span class="status-<?php echo strtolower($record['status'] ?? 'pending'); ?>">
                                        <i class="fas fa-<?php echo ($record['status'] ?? 'pending') == 'Approved' ? 'check-circle' : (($record['status'] ?? 'pending') == 'Rejected' ? 'times-circle' : 'clock'); ?>"></i>
                                        <?php echo htmlspecialchars($record['status'] ?? 'Pending'); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($record['applied_date'] ?? date('Y-m-d', strtotime($record['start_date']))); ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($leave_records)): ?>
                            <tr>
                                <td colspan="5" style="text-align: center;">No leave records found.</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Profile Section -->
            <div id="profile" class="content-section">
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-id-card"></i> Profile Information</h2>
                    </div>
                    <div class="profile-info">
                        <div class="profile-item">
                            <div class="profile-label"><i class="fas fa-user"></i> Full Name</div>
                            <div class="profile-value"><?php echo htmlspecialchars($employee['name']); ?></div>
                        </div>
                        <div class="profile-item">
                            <div class="profile-label"><i class="fas fa-user-tag"></i> Username</div>
                            <div class="profile-value"><?php echo htmlspecialchars($employee['email']); ?></div>
                        </div>
                        <div class="profile-item">
                            <div class="profile-label"><i class="fas fa-envelope"></i> Email</div>
                            <div class="profile-value"><?php echo htmlspecialchars($employee['email']); ?></div>
                        </div>
                        <div class="profile-item">
                            <div class="profile-label"><i class="fas fa-briefcase"></i> Position</div>
                            <div class="profile-value"><?php echo htmlspecialchars($employee['position']); ?></div>
                        </div>
                        <div class="profile-item">
                            <div class="profile-label"><i class="fas fa-circle"></i> Status</div>
                            <div class="profile-value"><?php echo htmlspecialchars($employee['status']); ?></div>
                        </div>
                        <div class="profile-item">
                            <div class="profile-label"><i class="fas fa-calendar-plus"></i> Hire Date</div>
                            <div class="profile-value"><?php echo htmlspecialchars($employee['hire_date']); ?></div>
                        </div>
                        <div class="profile-item">
                            <div class="profile-label"><i class="fas fa-id-badge"></i> Employee ID</div>
                            <div class="profile-value"><?php echo htmlspecialchars($employee['emp_id']); ?></div>
                        </div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-user-edit"></i> Update Profile</h2>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="update_profile" value="1">
                        <div class="form-group">
                            <label for="profile-name"><i class="fas fa-user"></i> Full Name</label>
                            <input type="text" id="profile-name" name="profile_name" class="form-control" value="<?php echo htmlspecialchars($employee['name']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="profile-email"><i class="fas fa-envelope"></i> Email</label>
                            <input type="email" id="profile-email" name="profile_email" class="form-control" value="<?php echo htmlspecialchars($employee['email']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="profile-password"><i class="fas fa-lock"></i> New Password</label>
                            <input type="password" id="profile-password" name="profile_password" class="form-control" placeholder="Enter new password (leave blank to keep current)">
                        </div>
                        <div class="form-group">
                            <label for="profile-confirm-password"><i class="fas fa-lock"></i> Confirm Password</label>
                            <input type="password" id="profile-confirm-password" class="form-control" placeholder="Confirm new password">
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Profile</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Navigation functionality
        document.addEventListener('DOMContentLoaded', function() {
            const navLinks = document.querySelectorAll('.nav-links li');
            const contentSections = document.querySelectorAll('.content-section');
            
            navLinks.forEach(link => {
                link.addEventListener('click', function() {
                    const targetId = this.getAttribute('data-target');
                    
                    // Update active nav link
                    navLinks.forEach(item => item.classList.remove('active'));
                    this.classList.add('active');
                    
                    // Show target section
                    contentSections.forEach(section => {
                        section.classList.remove('active');
                        if (section.id === targetId) {
                            section.classList.add('active');
                        }
                    });
                });
            });
            
            // Password confirmation validation
            const profileForm = document.querySelector('form[method="POST"]');
            if (profileForm) {
                profileForm.addEventListener('submit', function(e) {
                    const password = document.getElementById('profile-password');
                    const confirmPassword = document.getElementById('profile-confirm-password');
                    
                    if (password && confirmPassword && password.value && password.value !== confirmPassword.value) {
                        e.preventDefault();
                        alert('Passwords do not match!');
                        return false;
                    }
                });
            }
        });
        
        // Attendance recording function
        function setAttendanceAction(action) {
            if (confirm(`Are you sure you want to ${action.replace('_', ' ')}?`)) {
                document.getElementById('attendance_action').value = action;
                document.getElementById('attendance-form').submit();
            }
        }
    </script>
</body>
</html>