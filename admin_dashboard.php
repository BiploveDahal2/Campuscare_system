<?php
session_start();
require_once 'db_connect.php';

// Check admin authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin_login.php");
    exit();
}

// Get dashboard statistics
$stats = [];
$result = $conn->query("SELECT COUNT(*) as count FROM tb_requests_v2 WHERE status = 'Pending Review'");
$stats['pending_requests'] = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(*) as count FROM tb_requests_v2 WHERE status = 'Called for Appointment'");
$stats['appointment_requests'] = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(*) as count FROM tb_requests_v2 WHERE status = 'Needs Funding'");
$stats['live_campaigns'] = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(*) as count FROM tb_users_v2 WHERE role = 'student'");
$stats['total_students'] = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(*) as count FROM tb_users_v2 WHERE role = 'donor'");
$stats['total_donors'] = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT SUM(amount) as total FROM tb_transactions_v2 WHERE transaction_type = 'Donation' AND admin_verified = 1");
$stats['total_donations'] = $result->fetch_assoc()['total'] ?? 0;

// Get recent pending requests
$recent_requests = [];
$result = $conn->query("
    SELECT r.request_id, r.request_title, r.amount_requested, r.date_submitted, u.full_name, u.phone 
    FROM tb_requests_v2 r 
    JOIN tb_users_v2 u ON r.student_user_id = u.user_id 
    WHERE r.status = 'Pending Review' 
    ORDER BY r.date_submitted DESC 
    LIMIT 5
");
while ($row = $result->fetch_assoc()) {
    $recent_requests[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - CampusCare</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Poppins', sans-serif; background: #f4f6f9; }
        .header { 
            background: #343a40; 
            color: white; 
            padding: 1rem 2rem; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .sidebar { 
            background: #2c3034; 
            color: white; 
            width: 250px; 
            height: calc(100vh - 70px); 
            position: fixed; 
            padding-top: 1rem;
        }
        .sidebar ul { list-style: none; }
        .sidebar li { border-bottom: 1px solid #3a3f44; }
        .sidebar a { 
            color: #b1b1b1; 
            text-decoration: none; 
            display: block; 
            padding: 1rem 1.5rem;
            transition: all 0.3s ease;
        }
        .sidebar li.active a { 
            background: #7289da; 
            color: white;
            border-left: 4px solid #5b6fb8;
        }
        .sidebar li:hover a { 
            background: #3a3f44; 
            color: white;
        }
        .main-content { 
            margin-left: 250px; 
            padding: 2rem; 
            min-height: calc(100vh - 70px);
        }
        .stats-container { 
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); 
            gap: 1.5rem; 
            margin-bottom: 2rem; 
        }
        .stat-card { 
            background: white; 
            padding: 1.5rem; 
            border-radius: 12px; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border-left: 4px solid #7289da;
            transition: transform 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-number { 
            font-size: 2.5rem; 
            font-weight: bold; 
            color: #7289da; 
            margin-bottom: 0.5rem;
        }
        .stat-label { 
            color: #666; 
            font-weight: 600;
            font-size: 0.9rem;
        }
        .table-container { 
            background: white; 
            border-radius: 12px; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.1); 
            overflow: hidden; 
        }
        table { 
            width: 100%; 
            border-collapse: collapse; 
        }
        th, td { 
            padding: 1rem 1.5rem; 
            text-align: left; 
            border-bottom: 1px solid #eee; 
        }
        th { 
            background: #f8f9fa; 
            font-weight: 600;
            color: #495057;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .btn { 
            padding: 0.5rem 1rem; 
            border: none; 
            border-radius: 6px; 
            cursor: pointer; 
            text-decoration: none; 
            display: inline-block; 
            font-size: 0.85rem; 
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .btn-primary { 
            background: #7289da; 
            color: white; 
        }
        .btn-primary:hover {
            background: #5b6fb8;
            transform: translateY(-2px);
        }
        .status-pending { 
            background: #fff3cd; 
            color: #856404; 
            padding: 0.4rem 0.8rem; 
            border-radius: 20px; 
            font-size: 0.8rem; 
            font-weight: 600;
        }
        .dashboard-header {
            margin-bottom: 2rem;
        }
        .dashboard-header h1 {
            color: #2c3e50;
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }
        .welcome-text {
            color: #6c757d;
            font-size: 1.1rem;
        }
    </style>
</head>
<body>
    <div class="header">
        <h2><i class="fas fa-shield-alt"></i> CampusCare Admin Panel</h2>
        <div>
            <span style="margin-right: 1rem;">Welcome, <?php echo $_SESSION['admin_name']; ?></span>
            <a href="admin_logout.php" style="color: white; text-decoration: none; background: #dc3545; padding: 0.5rem 1rem; border-radius: 5px;">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>
    
    <div class="sidebar">
        <ul>
            <li class="active"><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="admin_requests.php"><i class="fas fa-list"></i> Manage Requests</a></li>
            <li><a href="admin_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
            <li><a href="admin_users.php"><i class="fas fa-users"></i> Manage Users</a></li>
            <li><a href="admin_donations.php"><i class="fas fa-donate"></i> Donations</a></li>
            <li><a href="admin_reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <div class="dashboard-header">
            <h1>Admin Dashboard</h1>
            <p class="welcome-text">Welcome back, <?php echo $_SESSION['admin_name']; ?>! Here's your system overview.</p>
        </div>
        
        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['pending_requests']; ?></div>
                <div class="stat-label">Pending Review Requests</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['appointment_requests']; ?></div>
                <div class="stat-label">Appointment Scheduled</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['live_campaigns']; ?></div>
                <div class="stat-label">Live Campaigns</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_students']; ?></div>
                <div class="stat-label">Total Students</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_donors']; ?></div>
                <div class="stat-label">Total Donors</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">$<?php echo number_format($stats['total_donations'], 2); ?></div>
                <div class="stat-label">Total Donations</div>
            </div>
        </div>
        
        <h2 style="margin-bottom: 1rem; color: #2c3e50;">Recent Pending Requests</h2>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Student Name</th>
                        <th>Request Title</th>
                        <th>Amount</th>
                        <th>Phone</th>
                        <th>Date Submitted</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($recent_requests)): ?>
                        <?php foreach ($recent_requests as $request): ?>
                            <tr>
                                <td><strong>#<?php echo $request['request_id']; ?></strong></td>
                                <td><?php echo htmlspecialchars($request['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($request['request_title']); ?></td>
                                <td><strong>$<?php echo number_format($request['amount_requested'], 2); ?></strong></td>
                                <td><?php echo htmlspecialchars($request['phone'] ?? 'N/A'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($request['date_submitted'])); ?></td>
                                <td>
                                    <a href="admin_requests.php?action=view&id=<?php echo $request['request_id']; ?>" class="btn btn-primary">
                                        <i class="fas fa-eye"></i> Review
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 2rem; color: #6c757d;">
                                <i class="fas fa-inbox" style="font-size: 2rem; margin-bottom: 1rem; display: block; color: #dee2e6;"></i>
                                No pending requests found
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>