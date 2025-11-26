<?php
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

// --- FIX: DEFINE USER_ROLE AT THE TOP ---
$user_role = $_SESSION['user_type'];
$user_name = $_SESSION['user'];

// Database connection for dynamic stats
include 'db_connect.php';

// Fetch dynamic data based on user role
$pending_count = 0;
$total_funded = '0.00';
$completed_count = 0;
$students_supported = 0;
$total_donated = '0.00';

// Appointment variables
$appointment_status = "No appointment scheduled";
$appointment_date = "";
$appointment_notes = "";
$has_appointment = false;

if ($user_role == 'student') {
    // Get student statistics
    $user_id = null;
    $stmt_user = $conn->prepare("SELECT user_id FROM tb_users_v2 WHERE username = ? AND role = 'student'");
    if ($stmt_user) {
        $stmt_user->bind_param("s", $user_name);
        $stmt_user->execute();
        $result_user = $stmt_user->get_result();
        if ($result_user->num_rows === 1) {
            $user_row = $result_user->fetch_assoc();
            $user_id = $user_row['user_id'];
        }
        $stmt_user->close();
    }

    if ($user_id) {
        // Count pending requests (Added 'Ready for Final Decision')
        $stmt_pending = $conn->prepare("SELECT COUNT(*) as pending_count FROM tb_requests_v2 WHERE student_user_id = ? AND status IN ('Pending Review', 'Under Review', 'Partially Funded', 'Ready for Final Decision')");
        $stmt_pending->bind_param("i", $user_id);
        $stmt_pending->execute();
        $result_pending = $stmt_pending->get_result();
        $pending_data = $result_pending->fetch_assoc();
        $pending_count = $pending_data['pending_count'];
        $stmt_pending->close();

        // Calculate total funded amount (This query is correct)
        $stmt_funded = $conn->prepare("SELECT COALESCE(SUM(t.amount), 0) as total_funded 
                                      FROM tb_transactions_v2 t 
                                      JOIN tb_requests_v2 r ON t.request_id = r.request_id 
                                      WHERE r.student_user_id = ? AND t.transaction_type = 'Donation' AND t.admin_verified = 1");
        $stmt_funded->bind_param("i", $user_id);
        $stmt_funded->execute();
        $result_funded = $stmt_funded->get_result();
        $funded_data = $result_funded->fetch_assoc();
        $total_funded = number_format($funded_data['total_funded'], 2);
        $stmt_funded->close();

        // Count completed requests
        $stmt_completed = $conn->prepare("SELECT COUNT(*) as completed_count FROM tb_requests_v2 WHERE student_user_id = ? AND status = 'Completed'");
        $stmt_completed->bind_param("i", $user_id);
        $stmt_completed->execute();
        $result_completed = $stmt_completed->get_result();
        $completed_data = $result_completed->fetch_assoc();
        $completed_count = $completed_data['completed_count'];
        $stmt_completed->close();

        // Get appointment status for the student
        $stmt_appointment = $conn->prepare("
            SELECT a.status, a.appointment_date, a.appointment_notes 
            FROM tb_appointments a 
            JOIN tb_requests_v2 r ON a.request_id = r.request_id 
            WHERE r.student_user_id = ? AND a.status = 'scheduled'
            ORDER BY a.appointment_date DESC 
            LIMIT 1
        ");
        $stmt_appointment->bind_param("i", $user_id);
        $stmt_appointment->execute();
        $result_appointment = $stmt_appointment->get_result();
        
        if ($result_appointment->num_rows > 0) {
            $appointment = $result_appointment->fetch_assoc();
            $appointment_status = ucfirst($appointment['status']);
            $appointment_date = date('F j, Y g:i A', strtotime($appointment['appointment_date']));
            $appointment_notes = $appointment['appointment_notes'];
            $has_appointment = true;
        }
        $stmt_appointment->close();
    }
} elseif ($user_role == 'donor') {
    // Get donor statistics
    $user_id = null;
    $stmt_user = $conn->prepare("SELECT user_id FROM tb_users_v2 WHERE username = ? AND role = 'donor'");
    if ($stmt_user) {
        $stmt_user->bind_param("s", $user_name);
        $stmt_user->execute();
        $result_user = $stmt_user->get_result();
        if ($result_user->num_rows === 1) {
            $user_row = $result_user->fetch_assoc();
            $user_id = $user_row['user_id'];
        }
        $stmt_user->close();
    }

    if ($user_id) {
        // Count total donations and students supported
        $stmt_donor = $conn->prepare("SELECT 
                                    COUNT(DISTINCT r.student_user_id) as students_supported,
                                    COALESCE(SUM(t.amount), 0) as total_donated
                                    FROM tb_transactions_v2 t 
                                    JOIN tb_requests_v2 r ON t.request_id = r.request_id 
                                    WHERE t.source_user_id = ? AND t.transaction_type = 'Donation' AND t.admin_verified = 1");
        $stmt_donor->bind_param("i", $user_id);
        $stmt_donor->execute();
        $result_donor = $stmt_donor->get_result();
        $donor_data = $result_donor->fetch_assoc();
        $students_supported = $donor_data['students_supported'];
        $total_donated = number_format($donor_data['total_donated'], 2);
        $stmt_donor->close();
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Dashboard - CampusCare</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <style>
        body {
            font-family: 'Poppins', sans-serif; 
            background-color: #f8f8f8; 
            color: #333333; 
            min-height: 100vh; 
            margin: 0; 
            padding: 0;
        }
        
        /* Navigation Bar */
        .navbar {
            background-color: #ffffff; 
            padding: 15px 0; 
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
        }
        .nav-container {
            max-width: 1200px; 
            margin: 0 auto; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            padding: 0 20px;
        }
        .nav-brand {
            display: flex; 
            align-items: center; 
            gap: 10px; 
            font-size: 1.5rem; 
            font-weight: 700; 
            color: #7289da;
        }
        .nav-menu {
            display: flex; 
            list-style: none; 
            gap: 5px;
            margin: 0;
            padding: 0;
        }
        .nav-menu li a {
            display: flex; 
            align-items: center; 
            gap: 8px; 
            color: #555555; 
            padding: 12px 20px; 
            text-decoration: none; 
            font-weight: 600; 
            border-radius: 8px; 
            transition: all 0.3s ease;
        }
        .nav-menu li a:hover,
        .nav-menu li a.active {
            background: linear-gradient(135deg, #7289da, #5b6fb8);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(114, 137, 218, 0.3);
        }
        
        /* --- NEW: Main Donate Button Hover --- */
        .btn-donate-nav {
            display: flex; align-items: center; gap: 8px; 
            padding: 10px 18px; 
            border-radius: 8px; 
            font-weight: 700; 
            background: linear-gradient(135deg, #28a745, #20c997); 
            color: white;
            transition: all 0.3s ease;
        }
        .btn-donate-nav:hover {
            background: linear-gradient(135deg, #2ddc54, #25e0ad);
            box-shadow: 0 8px 20px rgba(40, 167, 69, 0.4);
            transform: translateY(-3px);
        }
        /* --- End New --- */

        /* Main Content */
        .main-content {
            max-width: 1200px; 
            margin: 40px auto; 
            padding: 0 20px;
        }
        .dashboard-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
            color: white; 
            padding: 30px; 
            border-radius: 20px; 
            margin-bottom: 30px; 
            position: relative; 
            overflow: hidden;
            transition: all 0.3s ease; /* Added for hover */
            animation: fadeInUp 0.5s 0.1s ease-out backwards; /* Added Animation */
        }
        /* --- NEW: Header Hover --- */
        .dashboard-header:hover {
            transform: scale(1.01); /* Subtle grow */
            box-shadow: 0 20px 40px rgba(102, 126, 234, 0.4); /* Nice glow */
        }
        
        .welcome-section {
            margin-bottom: 25px;
        }
        .welcome-heading {
            font-size: 2.2rem; 
            margin-bottom: 10px; 
            font-weight: 700;
        }
        .role-subtext {
            opacity: 0.9; 
            font-size: 1.1rem;
        }
        .role-badge {
            background: rgba(255,255,255,0.2);
            padding: 4px 10px;
            border-radius: 12px;
            font-weight: 600;
        }

        /* Quick Stats */
        .quick-stats {
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); 
            gap: 20px;
        }
        .stat-item {
            background: rgba(255,255,255,0.1);
            padding: 20px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: all 0.3s ease;
            animation: popIn 0.5s ease-out backwards; /* Added Animation */
        }
        /* --- Staggered Animation Delay for Stats --- */
        .stat-item:nth-child(1) { animation-delay: 0.3s; }
        .stat-item:nth-child(2) { animation-delay: 0.4s; }
        .stat-item:nth-child(3) { animation-delay: 0.5s; }
        
        .stat-item:hover {
            background: rgba(255,255,255,0.2);
            transform: translateY(-5px);
        }
        .stat-icon {
            width: 50px; 
            height: 50px; 
            border-radius: 12px; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            font-size: 1.5rem;
        }
        .stat-icon.pending { background: #ffc107; color: #856404; }
        .stat-icon.funded, .stat-icon.donated { background: #28a745; color: #155724; }
        .stat-icon.completed, .stat-icon.active { background: #17a2b8; color: #0c5460; }
        .stat-icon.impact { background: #6f42c1; color: #fff; }
        
        .stat-info h3 {
            font-size: 2rem; 
            font-weight: 700; 
            margin: 0;
        }
        .stat-info p {
            margin: 0;
            opacity: 0.8;
        }

        /* Card Grid */
        .card-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
            margin-bottom: 30px;
        }
        .dashboard-card {
            background: white; 
            padding: 30px; 
            border-radius: 20px; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.1); 
            border: 1px solid rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            animation: fadeInUp 0.5s ease-out backwards; /* Added Animation */
        }
        /* --- Staggered Animation Delay for Cards --- */
        .card-grid .dashboard-card:nth-child(1) { animation-delay: 0.6s; }
        .card-grid .dashboard-card:nth-child(2) { animation-delay: 0.7s; }
        .card-grid .dashboard-card:nth-child(3) { animation-delay: 0.8s; }
        
        /* --- Enhanced Hover for Cards --- */
        .dashboard-card:hover {
            transform: translateY(-5px); /* Made it more subtle */
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
        }
        
        .card-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 15px;
        }
        .card-icon {
            width: 50px; 
            height: 50px; 
            border-radius: 12px; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            font-size: 1.5rem;
        }
        .card-icon.primary { background: linear-gradient(135deg, #7289da, #5b6fb8); color: white; }
        .card-icon.warning { background: linear-gradient(135deg, #ffc107, #ff8f0a); color: white; }
        .card-icon.success { background: linear-gradient(135deg, #28a745, #20c997); color: white; }
        .card-icon.featured { background: linear-gradient(135deg, #e83e8c, #fd6e6a); color: white; }

        .card-header h3 {
            font-size: 1.5rem; 
            font-weight: 600; 
            color: #1a1a2e;
            margin: 0;
        }
        .dashboard-card p {
            color: #666; 
            margin-bottom: 20px; 
            line-height: 1.6;
        }
        .card-features {
            margin-bottom: 25px;
        }
        .card-features span {
            display: block;
            margin-bottom: 8px;
            color: #555;
            font-weight: 500;
        }
        .card-features span i {
            color: #28a745;
            margin-right: 8px;
        }

        /* Buttons */
        .btn {
            display: inline-flex; 
            align-items: center; 
            justify-content: center; 
            gap: 10px; 
            padding: 12px 25px; 
            border-radius: 12px; 
            cursor: pointer; 
            font-size: 1rem; 
            font-weight: 600; 
            text-align: center; 
            border: none; 
            transition: all 0.3s ease; 
            text-decoration: none;
            width: 100%;
        }
        .btn-action { background: linear-gradient(135deg, #7289da, #5b6fb8); color: white; }
        .btn-success { background: linear-gradient(135deg, #28a745, #20c997); color: white; }
        .btn-info { background: linear-gradient(135deg, #17a2b8, #108a9d); color: white; }
        .btn-primary { background: #007bff; color: white; }
        .btn-warning { background: #ffc107; color: black; }
        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.2);
        }
        
        /* Student Specific */
        .appointment-info { margin-top: 15px; }
        .achievement-stats {
            display: grid;
            gap: 15px;
            margin-bottom: 25px;
        }
        .achievement-item {
            display: flex;
            align-items: center;
            gap: 10px;
            background: #f8f9fa;
            padding: 10px;
            border-radius: 8px;
        }
        .achievement-item i {
            font-size: 1.2rem;
            color: #7289da;
        }
        .achievement-item strong {
            display: block;
            color: #333;
        }
        .achievement-item small {
            color: #666;
        }

        /* Donor Specific */
        .impact-stats {
            display: grid;
            gap: 15px;
            margin-bottom: 25px;
        }
        .impact-item {
            display: flex;
            align-items: center;
            gap: 10px;
            background: #f8f9fa;
            padding: 10px;
            border-radius: 8px;
        }
        .impact-item i {
            font-size: 1.2rem;
            color: #28a745;
        }
        .impact-item strong { display: block; color: #333; }
        .impact-item small { color: #666; }
        .featured-list { margin-bottom: 25px; }
        .featured-item {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
        }
        .featured-item i { color: #e83e8c; }

        /* Activity Section */
        .section-title {
            color: #2c3e50; 
            font-weight: 700; 
            margin-bottom: 20px; 
            font-size: 1.8rem;
        }
        .activity-section, .quick-actions {
            background: white; 
            padding: 30px; 
            border-radius: 20px; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            animation: fadeInUp 0.5s 0.9s ease-out backwards; /* Added Animation */
        }
        .activity-list {
            display: grid;
            gap: 15px;
        }
        .activity-item {
            display: flex;
            align-items: center;
            gap: 15px;
            background: #f8f9fa;
            padding: 15px;
            border-radius: 12px;
        }
        .activity-icon {
            width: 40px; 
            height: 40px; 
            border-radius: 10px; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            background: #7289da; 
            color: white;
        }
        .activity-content p {
            margin: 0;
            font-weight: 600;
            color: #333;
        }
        .activity-content small {
            color: #666;
        }

        /* Quick Actions Grid */
        .action-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }
        .action-item {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            text-decoration: none;
            color: #333;
            transition: all 0.3s ease;
        }
        .action-item:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
            background: #7289da;
            color: white;
        }
        .action-item:hover .action-icon {
            background: white;
            color: #7289da;
        }
        .action-item:hover h4, .action-item:hover p {
            color: white;
        }
        .action-icon {
            width: 50px; 
            height: 50px; 
            border-radius: 12px; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            background: #7289da; 
            color: white;
            font-size: 1.5rem;
            margin: 0 auto 15px;
            transition: all 0.3s ease;
        }
        .action-icon.urgent { background: linear-gradient(135deg, #ff6b6b, #ee5a24); }
        .action-icon.history { background: linear-gradient(135deg, #20c997, #12b886); }
        .action-item h4 {
            margin: 0 0 5px 0;
            font-weight: 600;
            color: #1a1a2e;
        }
        .action-item p {
            margin: 0;
            font-size: 0.9rem;
            color: #666;
        }
        
        /* --- NEW: Animation Keyframes --- */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes popIn {
            from {
                opacity: 0;
                transform: scale(0.9);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }
        /* --- End New --- */
    </style>
</head>
<body class="home-body">
<nav class="navbar">
    <div class="nav-container">
        <div class="nav-brand">
            <i class="fas fa-hand-holding-heart"></i>
            <span>CampusCare</span>
        </div>
        <ul class="nav-menu">
            <li><a href="home.php" class="active"><i class="fas fa-home"></i> Dashboard</a></li>
            
            <?php if ($user_role == 'student'): ?>
                <li><a href="request_aid.php"><i class="fas fa-plus-circle"></i> Request Aid</a></li>
                <li><a href="my_requests.php"><i class="fas fa-list"></i> My Requests</a></li>
            <?php elseif ($user_role == 'donor'): ?>
                <li><a href="view_requests.php"><i class="fas fa-search"></i> Browse Requests</a></li>
                <li><a href="donation_history.php"><i class="fas fa-history"></i> Donation History</a></li>
            <?php endif; ?>
            
            <li><a href="profile.php"><i class="fas fa-user"></i> Profile</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            
            <?php if ($user_role != 'student'): ?>
            <li style="margin-left: 20px;">
                <a href="view_requests.php" class="btn-donate-nav">
                    <i class="fas fa-donate"></i> Donate Now
                </a>
            </li>
            <?php endif; ?>
            
        </ul>
    </div>
</nav>

<div class="main-content">
    <div class="dashboard-header">
        <div class="welcome-section">
            <h1 class="welcome-heading">Welcome back, <?php echo htmlspecialchars($user_name); ?>! 👋</h1>
            <p class="role-subtext">You are logged in as a <span class="role-badge"><?php echo ucfirst($user_role); ?></span></p>
        </div>
        <div class="quick-stats">
            <?php if ($user_role == 'student'): ?>
                <div class="stat-item">
                    <div class="stat-icon pending">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $pending_count; ?></h3>
                        <p>Pending</p>
                    </div>
                </div>
                <div class="stat-item">
                    <div class="stat-icon funded">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-info">
                        <h3>$<?php echo $total_funded; ?></h3>
                        <p>Total Funded</p>
                    </div>
                </div>
                <div class="stat-item">
                    <div class="stat-icon completed">
                        <i class="fas fa-graduation-cap"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $completed_count; ?></h3>
                        <p>Completed</p>
                    </div>
                </div>
            <?php elseif ($user_role == 'donor'): ?>
                <div class="stat-item">
                    <div class="stat-icon impact">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $students_supported; ?></h3>
                        <p>Supported</p>
                    </div>
                </div>
                <div class="stat-item">
                    <div class="stat-icon donated">
                        <i class="fas fa-donate"></i>
                    </div>
                    <div class="stat-info">
                        <h3>$<?php echo $total_donated; ?></h3>
                        <p>Total Donated</p>
                    </div>
                </div>
                <div class="stat-item">
                    <div class="stat-icon active">
                        <i class="fas fa-heart"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Active</h3>
                        <p>Donor Status</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($user_role == 'student'): ?>
        <div class="card-grid">
            <div class="dashboard-card action-card">
                <div class="card-header">
                    <div class="card-icon primary">
                        <i class="fas fa-plus-circle"></i>
                    </div>
                    <h3>Submit New Request</h3>
                </div>
                <p>Start your financial aid application and get the support you need for your education.</p>
                <div class="card-features">
                    <span><i class="fas fa-check"></i> Quick process</span>
                    <span><i class="fas fa-check"></i> Secure submission</span>
                    <span><i class="fas fa-check"></i> Fast review</span>
                </div>
                <a href="request_aid.php" class="btn btn-action">
                    <i class="fas fa-rocket"></i> Start Application
                </a>
            </div>

            <div class="dashboard-card status-card">
                <div class="card-header">
                    <div class="card-icon warning">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <h3>Appointment Status</h3>
                </div>
                
                <div class="appointment-info">
                    <?php if ($has_appointment): ?>
                        <div style="background: #e7f3ff; padding: 15px; border-radius: 8px; margin-bottom: 15px;">
                            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px;">
                                <i class="fas fa-calendar-check" style="color: #007bff; font-size: 1.2rem;"></i>
                                <div>
                                    <h4 style="margin: 0; color: #0056b3;">Appointment Scheduled!</h4>
                                    <p style="margin: 5px 0 0 0; color: #0066cc; font-weight: 600;">
                                        <?php echo $appointment_date; ?>
                                    </p>
                                </div>
                            </div>
                            
                            <?php if ($appointment_notes): ?>
                                <div style="background: white; padding: 10px; border-radius: 5px; border-left: 3px solid #007bff;">
                                    <strong>Admin Notes:</strong>
                                    <p style="margin: 5px 0 0 0; color: #495057;"><?php echo htmlspecialchars($appointment_notes); ?></p>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div style="display: flex; gap: 10px;">
                            <button onclick="addToCalendar()" class="btn btn-primary" style="flex: 1; padding: 10px; font-size: 0.9rem;">
                                <i class="fas fa-calendar-plus"></i> Add to Calendar
                            </button>
                            <button onclick="setReminder()" class="btn btn-warning" style="flex: 1; padding: 10px; font-size: 0.9rem;">
                                <i class="fas fa-bell"></i> Set Reminder
                            </button>
                        </div>
                        
                    <?php else: ?>
                        <div style="text-align: center; padding: 20px; color: #6c757d;">
                            <i class="fas fa-calendar-times" style="font-size: 2rem; margin-bottom: 10px; display: block; color: #dee2e6;"></i>
                            <p>No appointment scheduled yet.</p>
                            <p style="font-size: 0.9rem;">The admin will contact you to schedule an appointment if needed.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="dashboard-card completed-card">
                <div class="card-header">
                    <div class="card-icon success">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <h3>Achievements</h3>
                </div>
                <p>Celebrate your successfully funded requests and academic progress.</p>
                <div class="achievement-stats">
                    <div class="achievement-item">
                        <i class="fas fa-check-double"></i>
                        <div>
                            <strong><?php echo $completed_count; ?> Completed</strong>
                            <small>Successful requests</small>
                        </div>
                    </div>
                    <div class="achievement-item">
                        <i class="fas fa-dollar-sign"></i>
                        <div>
                            <strong>$<?php echo $total_funded; ?></strong>
                            <small>Total funded</small>
                        </div>
                    </div>
                </div>
                <a href="my_requests.php" class="btn btn-success">
                    <i class="fas fa-chart-line"></i> View Progress
                </a>
            </div>
        </div>

        <div class="activity-section">
            <h2 class="section-title">Recent Activity</h2>
            <div class="activity-list">
                <?php if ($has_appointment): ?>
                    <div class="activity-item">
                        <div class="activity-icon">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                        <div class="activity-content">
                            <p>You have an appointment scheduled for <?php echo date('F j', strtotime($appointment_date)); ?></p>
                            <small>Time: <?php echo date('g:i A', strtotime($appointment_date)); ?></small>
                        </div>
                    </div>
                <?php endif; ?>
                
                <?php if ($pending_count > 0): ?>
                    <div class="activity-item">
                        <div class="activity-icon">
                            <i class="fas fa-bell"></i>
                        </div>
                        <div class="activity-content">
                            <p>You have <?php echo $pending_count; ?> request(s) awaiting review</p>
                            <small>Last updated: Just now</small>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="activity-item">
                        <div class="activity-icon">
                            <i class="fas fa-info-circle"></i>
                        </div>
                        <div class="activity-content">
                            <p>No pending requests. Ready to submit a new one?</p>
                            <small>Get started with your first application</small>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <?php elseif ($user_role == 'donor'): ?>
        <div class="card-grid">
            <div class="dashboard-card action-card">
                <div class="card-header">
                    <div class="card-icon primary">
                        <i class="fas fa-search"></i>
                    </div>
                    <h3>Browse Requests</h3>
                </div>
                <p>Discover students in need and make a meaningful impact on their education journey.</p>
                <div class="card-features">
                    <span><i class="fas fa-check"></i> Verified students</span>
                    <span><i class="fas fa-check"></i> Real-time updates</span>
                    <span><i class="fas fa-check"></i> Secure donations</span>
                </div>
                <a href="view_requests.php" class="btn btn-action">
                    <i class="fas fa-hand-holding-heart"></i> Start Browsing
                </a>
            </div>

            <div class="dashboard-card impact-card">
                <div class="card-header">
                    <div class="card-icon success">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <h3>Your Impact</h3>
                </div>
                <p>See how your generosity is transforming students' lives and educational opportunities.</p>
                <div class="impact-stats">
                    <div class="impact-item">
                        <i class="fas fa-user-graduate"></i>
                        <div>
                            <strong><?php echo $students_supported; ?> Students</strong>
                            <small>Directly supported</small>
                        </div>
                    </div>
                    <div class="impact-item">
                        <i class="fas fa-donate"></i>
                        <div>
                            <strong>$<?php echo $total_donated; ?></strong>
                            <small>Total contribution</small>
                        </div>
                    </div>
                </div>
                <a href="donation_history.php" class="btn btn-info">
                    <i class="fas fa-history"></i> View History
                </a>
            </div>

            <div class="dashboard-card featured-card">
                <div class="card-header">
                    <div class="card-icon featured">
                        <i class="fas fa-star"></i>
                    </div>
                    <h3>Featured Causes</h3>
                </div>
                <p>Explore urgent and high-impact funding opportunities that need immediate support.</p>
                <div class="featured-list">
                    <div class="featured-item">
                        <i class="fas fa-book"></i>
                        <span>Textbook Assistance</span>
                    </div>
                    <div class="featured-item">
                        <i class="fas fa-laptop"></i>
                        <span>Technology Needs</span>
                    </div>
                    <div class="featured-item">
                        <i class="fas fa-home"></i>
                        <span>Housing Support</span>
                    </div>
                </div>
                <a href="view_requests.php?filter=urgent" class="btn btn-success">
                    <i class="fas fa-bolt"></i> View Urgent Needs
                </a>
            </div>
        </div>

        <div class="quick-actions">
            <h2 class="section-title">Quick Actions</h2>
            <div class="action-grid">
                <a href="view_requests.php" class="action-item">
                    <div class="action-icon">
                        <i class="fas fa-search"></i>
                    </div>
                    <h4>Browse All</h4>
                    <p>View all available requests</p>
                </a>
                <a href="view_requests.php?filter=urgent" class="action-item">
                    <div class="action-icon urgent">
                        <i class="fas fa-exclamation-circle"></i>
                    </div>
                    <h4>Urgent Needs</h4>
                    <p>Time-sensitive requests</p>
                </a>
                <a href="donation_history.php" class="action-item">
                    <div class="action-icon history">
                        <i class="fas fa-chart-bar"></i>
                    </div>
                    <h4>Your Impact</h4>
                    <p>See donation history</p>
                </a>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
// Calendar and reminder functions
function addToCalendar() {
    alert('Calendar integration would be added here.');
}

function setReminder() {
    // ... (existing reminder logic) ...
}
// ... (rest of your existing script) ...
</script>

</body>
</html>