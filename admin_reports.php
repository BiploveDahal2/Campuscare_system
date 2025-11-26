<?php
session_start();
require_once 'db_connect.php';

// Check admin authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin_login.php");
    exit();
}

// Get date range filters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01'); // First day of current month
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t'); // Last day of current month

// Validate dates
if (!strtotime($start_date) || !strtotime($end_date)) {
    $start_date = date('Y-m-01');
    $end_date = date('Y-m-t');
}

// Ensure end date is not before start date
if (strtotime($end_date) < strtotime($start_date)) {
    $end_date = $start_date;
}

// Get summary statistics
$summary_stats = [];

// Total donations
$stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_count,
        COALESCE(SUM(amount), 0) as total_amount
    FROM tb_transactions_v2 
    WHERE transaction_type = 'Donation' 
    AND admin_verified = 1
    AND DATE(transaction_date) BETWEEN ? AND ?
");
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();
$summary_stats['donations'] = $result->fetch_assoc();

// Total requests
$stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_count,
        COALESCE(SUM(amount_requested), 0) as total_amount
    FROM tb_requests_v2 
    WHERE DATE(date_submitted) BETWEEN ? AND ?
");
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();
$summary_stats['requests'] = $result->fetch_assoc();

// Total users
$stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_count,
        SUM(CASE WHEN role = 'student' THEN 1 ELSE 0 END) as students,
        SUM(CASE WHEN role = 'donor' THEN 1 ELSE 0 END) as donors,
        SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admins
    FROM tb_users_v2 
    WHERE DATE(created_at) BETWEEN ? AND ?
");
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();
$summary_stats['users'] = $result->fetch_assoc();

// Request status distribution
$stmt = $conn->prepare("
    SELECT 
        status,
        COUNT(*) as count,
        COALESCE(SUM(amount_requested), 0) as total_amount
    FROM tb_requests_v2 
    WHERE DATE(date_submitted) BETWEEN ? AND ?
    GROUP BY status
");
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();
$request_statuses = [];
while ($row = $result->fetch_assoc()) {
    $request_statuses[] = $row;
}

// Monthly donation trends (last 6 months)
$monthly_donations = [];
$stmt = $conn->prepare("
    SELECT 
        DATE_FORMAT(transaction_date, '%Y-%m') as month,
        COUNT(*) as count,
        COALESCE(SUM(amount), 0) as total_amount
    FROM tb_transactions_v2 
    WHERE transaction_type = 'Donation' 
    AND admin_verified = 1
    AND transaction_date >= DATE_SUB(LAST_DAY(?), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(transaction_date, '%Y-%m')
    ORDER BY month ASC
");
$stmt->bind_param("s", $end_date);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $monthly_donations[] = $row;
}

// --- FIX 1: REPLACED 'Donation Trends' (placeholder) WITH 'User Growth' QUERY ---
$monthly_users = [];
$stmt = $conn->prepare("
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as month,
        COUNT(CASE WHEN role = 'student' THEN 1 END) as students,
        COUNT(CASE WHEN role = 'donor' THEN 1 END) as donors
    FROM tb_users_v2 
    WHERE created_at >= DATE_SUB(LAST_DAY(?), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month ASC
");
$stmt->bind_param("s", $end_date);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $monthly_users[] = $row;
}

// Top donors
$top_donors = [];
$stmt = $conn->prepare("
    SELECT 
        u.full_name,
        u.email,
        COUNT(t.transaction_id) as donation_count,
        COALESCE(SUM(t.amount), 0) as total_donated
    FROM tb_transactions_v2 t
    JOIN tb_users_v2 u ON t.source_user_id = u.user_id
    WHERE t.transaction_type = 'Donation' 
    AND t.admin_verified = 1
    AND DATE(t.transaction_date) BETWEEN ? AND ?
    GROUP BY u.user_id
    ORDER BY total_donated DESC
    LIMIT 10
");
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $top_donors[] = $row;
}

// Category-wise distribution
$category_stats = [];
$stmt = $conn->prepare("
    SELECT 
        c.category_name,
        COUNT(r.request_id) as request_count,
        COALESCE(SUM(r.amount_requested), 0) as total_requested,
        COALESCE(SUM(
            (SELECT COALESCE(SUM(t.amount), 0) 
             FROM tb_transactions_v2 t 
             WHERE t.request_id = r.request_id 
             AND t.transaction_type = 'Donation' 
             AND t.admin_verified = 1)
        ), 0) as total_raised
    FROM tb_categories_v2 c
    LEFT JOIN tb_requests_v2 r ON c.category_id = r.category_id
    AND DATE(r.date_submitted) BETWEEN ? AND ?
    GROUP BY c.category_id, c.category_name
    ORDER BY request_count DESC
");
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $category_stats[] = $row;
}

// Success rate (requests that reached funding goal)
$stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_requests,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed_requests
    FROM tb_requests_v2 
    WHERE DATE(date_submitted) BETWEEN ? AND ?
");
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();
$success_stats = $result->fetch_assoc();
$success_rate = $success_stats['total_requests'] > 0 ? 
    ($success_stats['completed_requests'] / $success_stats['total_requests']) * 100 : 0;

// Recent activity
$recent_activity = [];
$stmt = $conn->prepare("
    (SELECT 
        'donation' as type,
        CONCAT('$', amount, ' donation') as description,
        transaction_date as activity_date,
        u.full_name
    FROM tb_transactions_v2 t
    JOIN tb_users_v2 u ON t.source_user_id = u.user_id
    WHERE t.transaction_type = 'Donation' 
    AND t.admin_verified = 1
    AND DATE(t.transaction_date) BETWEEN ? AND ?)
    
    UNION ALL
    
    (SELECT 
        'request' as type,
        CONCAT('$', amount_requested, ' request') as description,
        date_submitted as activity_date,
        u.full_name
    FROM tb_requests_v2 r
    JOIN tb_users_v2 u ON r.student_user_id = u.user_id
    WHERE DATE(r.date_submitted) BETWEEN ? AND ?)
    
    ORDER BY activity_date DESC
    LIMIT 10
");
$stmt->bind_param("ssss", $start_date, $end_date, $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $recent_activity[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics & Reports - CampusCare</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        
        /* Filter Card */
        .filter-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        
        /* Stats Grid */
        .stats-grid {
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
            border-left: 4px solid;
            transition: transform 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-card.donations { border-left-color: #28a745; }
        .stat-card.requests { border-left-color: #007bff; }
        .stat-card.users { border-left-color: #6f42c1; }
        .stat-card.success { border-left-color: #ffc107; }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        .stat-card.donations .stat-number { color: #28a745; }
        .stat-card.requests .stat-number { color: #007bff; }
        .stat-card.users .stat-number { color: #6f42c1; }
        .stat-card.success .stat-number { color: #ffc107; }
        
        .stat-label {
            color: #666;
            font-weight: 600;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }
        .stat-subtext {
            color: #999;
            font-size: 0.8rem;
        }
        
        /* Charts Grid */
        .charts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        .chart-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            padding: 1.5rem;
        }
        .chart-header {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 1rem;
        }
        .chart-title {
            color: #2c3e50;
            font-size: 1.2rem;
            font-weight: 600;
        }
        
        /* Tables */
        .table-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 2rem;
        }
        .table-wrapper {
            overflow-x: auto;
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
        
        /* Forms */
        .form-group {
            margin-bottom: 1rem;
        }
        label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #495057;
        }
        input, select {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-family: inherit;
        }
        
        /* Buttons */
        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .btn-primary {
            background: #7289da;
            color: white;
        }
        .btn-success {
            background: #28a745;
            color: white;
        }
        .btn-secondary {
             background: #6c757d;
             color: white;
        }
        
        /* Progress Bar */
        .progress-bar {
            width: 100%;
            height: 8px;
            background: #e9ecef;
            border-radius: 4px;
            overflow: hidden;
            margin-top: 0.5rem;
        }
        .progress-fill {
            height: 100%;
            background: #28a745;
            border-radius: 4px;
            transition: width 0.3s ease;
        }
        
        /* Badges */
        .badge {
            padding: 0.3rem 0.6rem;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
        }
        .badge-donation { background: #d4edda; color: #155724; }
        .badge-request { background: #d1ecf1; color: #0c5460; }
        
        /* Export Section */
        .export-section {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #6c757d;
        }
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #dee2e6;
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
            <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="admin_requests.php"><i class="fas fa-list"></i> Manage Requests</a></li>
            <li><a href="admin_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
            <li><a href="admin_users.php"><i class="fas fa-users"></i> Manage Users</a></li>
            <li><a href="admin_donations.php"><i class="fas fa-donate"></i> Donations</a></li>
            <li class="active"><a href="admin_reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <div style="display: flex; justify-content: between; align-items: center; margin-bottom: 2rem;">
            <h1 style="color: #2c3e50;">Analytics & Reports</h1>
        </div>

        <div class="filter-card">
            <h3 style="color: #2c3e50; margin-bottom: 1.5rem;">
                <i class="fas fa-calendar-alt"></i> Report Period
            </h3>
            <form method="GET" style="display: grid; grid-template-columns: 1fr 1fr auto auto; gap: 1rem; align-items: end;">
                <div class="form-group">
                    <label for="start_date">Start Date</label>
                    <input type="date" id="start_date" name="start_date" value="<?php echo $start_date; ?>" required>
                </div>
                <div class="form-group">
                    <label for="end_date">End Date</label>
                    <input type="date" id="end_date" name="end_date" value="<?php echo $end_date; ?>" required>
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-filter"></i> Apply Filter
                    </button>
                </div>
                <div class="form-group">
                    <a href="admin_reports.php" class="btn btn-secondary">
                        <i class="fas fa-sync"></i> Reset
                    </a>
                </div>
            </form>
        </div>

        <div class="stats-grid">
            <div class="stat-card donations">
                <div class="stat-number">$<?php echo number_format($summary_stats['donations']['total_amount'], 0); ?></div>
                <div class="stat-label">Total Donations</div>
                <div class="stat-subtext"><?php echo number_format($summary_stats['donations']['total_count']); ?> transactions</div>
            </div>
            
            <div class="stat-card requests">
                <div class="stat-number">$<?php echo number_format($summary_stats['requests']['total_amount'], 0); ?></div>
                <div class="stat-label">Total Requests</div>
                <div class="stat-subtext"><?php echo number_format($summary_stats['requests']['total_count']); ?> requests</div>
            </div>
            
            <div class="stat-card users">
                <div class="stat-number"><?php echo number_format($summary_stats['users']['total_count']); ?></div>
                <div class="stat-label">New Users</div>
                <div class="stat-subtext">
                    <?php echo number_format($summary_stats['users']['students']); ?> students, 
                    <?php echo number_format($summary_stats['users']['donors']); ?> donors
                </div>
            </div>
            
            <div class="stat-card success">
                <div class="stat-number"><?php echo number_format($success_rate, 1); ?>%</div>
                <div class="stat-label">Success Rate</div>
                <div class="stat-subtext">Requests completed vs total</div>
                <div class="progress-bar">
                    <div class="progress-fill" style="width: <?php echo $success_rate; ?>%"></div>
                </div>
            </div>
        </div>

        <div class="charts-grid">
            <div class="chart-card">
                <div class="chart-header">
                    <h3 class="chart-title">Donation Trends (Last 6 Months)</h3>
                </div>
                <canvas id="donationTrendsChart" height="250"></canvas>
            </div>

            <div class="chart-card">
                <div class="chart-header">
                    <h3 class="chart-title">Request Status Distribution</h3>
                </div>
                <canvas id="requestStatusChart" height="250"></canvas>
            </div>

            <div class="chart-card">
                <div class="chart-header">
                    <h3 class="chart-title">Requests by Category</h3>
                </div>
                <canvas id="categoryChart" height="250"></canvas>
            </div>

            <div class="chart-card">
                <div class="chart-header">
                    <h3 class="chart-title">User Growth</h3>
                </div>
                <canvas id="userGrowthChart" height="250"></canvas>
            </div>
        </div>

        <div class="table-container">
            <div class="chart-header" style="padding: 1.5rem 1.5rem 0;">
                <h3 class="chart-title">Top Donors</h3>
            </div>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>Donor Name</th>
                            <th>Email</th>
                            <th>Donations</th>
                            <th>Total Amount</th>
                            <th>Avg. Donation</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($top_donors)): ?>
                            <?php foreach ($top_donors as $index => $donor): ?>
                                <tr>
                                    <td><strong>#<?php echo $index + 1; ?></strong></td>
                                    <td><?php echo htmlspecialchars($donor['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($donor['email']); ?></td>
                                    <td><?php echo number_format($donor['donation_count']); ?></td>
                                    <td><strong>$<?php echo number_format($donor['total_donated'], 2); ?></strong></td>
                                    <td>$<?php echo number_format($donor['total_donated'] / max($donor['donation_count'], 1), 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="empty-state">
                                    <i class="fas fa-donate"></i>
                                    <div>No donation data found for the selected period</div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="table-container">
            <div class="chart-header" style="padding: 1.5rem 1.5rem 0;">
                <h3 class="chart-title">Recent Activity</h3>
            </div>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Description</th>
                            <th>User</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($recent_activity)): ?>
                            <?php foreach ($recent_activity as $activity): ?>
                                <tr>
                                    <td>
                                        <span class="badge badge-<?php echo $activity['type']; ?>">
                                            <?php echo ucfirst($activity['type']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($activity['description']); ?></td>
                                    <td><?php echo htmlspecialchars($activity['full_name']); ?></td>
                                    <td><?php echo date('M d, Y H:i', strtotime($activity['activity_date'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="empty-state">
                                    <i class="fas fa-clock"></i>
                                    <div>No recent activity found</div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="export-section">
            <h3 style="color: #2c3e50; margin-bottom: 1.5rem;">
                <i class="fas fa-download"></i> Export Reports
            </h3>
            <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
                <button class="btn btn-success" onclick="exportReport('pdf')">
                    <i class="fas fa-file-pdf"></i> Export as PDF
                </button>
                
                <button class="btn btn-primary" 
                        onclick="window.location.href='export_donations_csv.php?start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>'">
                    <i class="fas fa-file-excel"></i> Export as Excel (CSV)
                </button>

                <button class="btn btn-secondary" onclick="printReport()">
                    <i class="fas fa-print"></i> Print Report
                </button>
            </div>
        </div>
    </div>

    <script>
        // Chart.js Initialization
        document.addEventListener('DOMContentLoaded', function() {
            // Donation Trends Chart
            const donationCtx = document.getElementById('donationTrendsChart').getContext('2d');
            new Chart(donationCtx, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode(array_column($monthly_donations, 'month')); ?>,
                    datasets: [{
                        label: 'Donation Amount',
                        data: <?php echo json_encode(array_column($monthly_donations, 'total_amount')); ?>,
                        borderColor: '#28a745',
                        backgroundColor: 'rgba(40, 167, 69, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return '$' + value.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });

            // Request Status Chart
            const statusCtx = document.getElementById('requestStatusChart').getContext('2d');
            new Chart(statusCtx, {
                type: 'doughnut',
                data: {
                    labels: <?php echo json_encode(array_column($request_statuses, 'status')); ?>,
                    datasets: [{
                        data: <?php echo json_encode(array_column($request_statuses, 'count')); ?>,
                        backgroundColor: [
                            '#ffc107', '#17a2b8', '#6f42c1', '#28a745', '#007bff', '#dc3545', '#6c757d'
                        ],
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });

            // Category Chart
            const categoryCtx = document.getElementById('categoryChart').getContext('2d');
            new Chart(categoryCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode(array_column($category_stats, 'category_name')); ?>,
                    datasets: [{
                        label: 'Requests',
                        data: <?php echo json_encode(array_column($category_stats, 'request_count')); ?>,
                        backgroundColor: '#7289da',
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });

            // --- FIX 2: REPLACED CHART.JS FOR 'userGrowthChart' ---
            // This is now a stacked bar chart using the new $monthly_users data
            const userCtx = document.getElementById('userGrowthChart').getContext('2d');
            new Chart(userCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode(array_column($monthly_users, 'month')); ?>,
                    datasets: [
                        {
                            label: 'New Students',
                            data: <?php echo json_encode(array_column($monthly_users, 'students')); ?>,
                            backgroundColor: '#7289da'
                        },
                        {
                            label: 'New Donors',
                            data: <?php echo json_encode(array_column($monthly_users, 'donors')); ?>,
                            backgroundColor: '#28a745'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: { position: 'bottom' }
                    },
                    scales: {
                        x: { stacked: true },
                        y: { stacked: true, beginAtZero: true }
                    }
                }
            });
        });

        // Export Functions
        function exportReport(format) {
            // This is just a placeholder for PDF, as it requires a server-side library
            if (format === 'pdf') {
                alert(`Exporting PDF... (This requires a library like FPDF or dompdf to be installed on the server)`);
            }
        }

        function printReport() {
            window.print();
        }

        // Auto-update end date min based on start date
        document.getElementById('start_date').addEventListener('change', function() {
            document.getElementById('end_date').min = this.value;
        });

        // Set initial min for end date
        document.getElementById('end_date').min = document.getElementById('start_date').value;
    </script>
</body>
</html>