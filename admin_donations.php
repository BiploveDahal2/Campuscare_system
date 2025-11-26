<?php
session_start();
require_once 'db_connect.php';

// Check admin authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin_login.php");
    exit();
}

$admin_id = $_SESSION['admin_id'];
$success = "";
$error = "";

// --- Handle 'Verify' Action ---
if (isset($_GET['action']) && $_GET['action'] == 'verify' && isset($_GET['id'])) {
    $transaction_id = intval($_GET['id']);
    
    // Set transaction to verified
    $stmt = $conn->prepare("UPDATE tb_transactions_v2 SET admin_verified = 1 WHERE transaction_id = ?");
    $stmt->bind_param("i", $transaction_id);
    
    if ($stmt->execute()) {
        $success = "Transaction #" . $transaction_id . " has been successfully verified.";
    } else {
        $error = "Error verifying transaction: " . $stmt->error;
    }
    // No redirect here to see the message, but a redirect is also fine
}

// --- Get Dashboard Stats ---
$stats = [];
$result_verified = $conn->query("SELECT COALESCE(SUM(amount), 0) as total FROM tb_transactions_v2 WHERE admin_verified = 1 AND transaction_type = 'Donation'");
$stats['total_verified'] = $result_verified->fetch_assoc()['total'];

$result_pending = $conn->query("SELECT COALESCE(SUM(amount), 0) as total FROM tb_transactions_v2 WHERE admin_verified = 0 AND transaction_type = 'Donation'");
$stats['total_pending'] = $result_pending->fetch_assoc()['total'];

$result_count = $conn->query("SELECT COUNT(*) as count FROM tb_transactions_v2 WHERE transaction_type = 'Donation'");
$stats['total_count'] = $result_count->fetch_assoc()['count'];


// --- Get Transactions List ---
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$where_clause = "WHERE t.transaction_type = 'Donation'";

if ($status_filter == 'pending') {
    $where_clause .= " AND t.admin_verified = 0";
} elseif ($status_filter == 'verified') {
    $where_clause .= " AND t.admin_verified = 1";
}

$transactions = [];
$sql = "
    SELECT 
        t.transaction_id,
        t.amount,
        t.transaction_date,
        t.admin_verified,
        r.request_title,
        r.request_id,
        donor.full_name as donor_name,
        donor.email as donor_email
    FROM 
        tb_transactions_v2 t
    JOIN 
        tb_users_v2 donor ON t.source_user_id = donor.user_id
    JOIN 
        tb_requests_v2 r ON t.request_id = r.request_id
    $where_clause
    ORDER BY 
        t.transaction_date DESC
";

$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }
} else {
    $error = "Database error fetching transactions: " . $conn->error;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Donations - CampusCare</title>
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
        
        .filter-tabs {
            display: flex;
            background: white;
            border-radius: 12px;
            padding: 0.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .filter-tab {
            flex: 1;
            text-align: center;
            padding: 1rem;
            cursor: pointer;
            border-radius: 8px;
            transition: all 0.3s ease;
            font-weight: 600;
            color: #6c757d;
        }
        .filter-tab.active {
            background: #7289da;
            color: white;
        }
        
        .table-container { 
            background: white; 
            border-radius: 12px; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.1); 
            overflow: hidden; 
        }
        .table-wrapper {
            overflow-x: auto;
            width: 100%;
        }
        table { 
            width: 100%; 
            border-collapse: collapse;
            min-width: 900px;
        }
        th, td { 
            padding: 1rem 1.5rem; 
            text-align: left; 
            border-bottom: 1px solid #eee; 
            white-space: nowrap;
        }
        th { 
            background: #f8f9fa; 
            font-weight: 600;
            color: #495057;
        }
        
        .status-badge {
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }
        .status-verified { background: #d4edda; color: #155724; }
        .status-pending { background: #fff3cd; color: #856404; }
        
        .btn { 
            padding: 0.5rem 1rem; 
            border: none; 
            border-radius: 6px; 
            cursor: pointer; 
            text-decoration: none; 
            font-size: 0.85rem; 
            font-weight: 600;
        }
        .btn-success { background: #28a745; color: white; }
        
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            font-weight: 600;
        }
        .alert-success {
            background: #d4edda;
            color: #155724;
        }
        .alert-error {
            background: #f8d7da;
            color: #721c24;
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
            <li class="active"><a href="admin_donations.php"><i class="fas fa-donate"></i> Donations</a></li>
            <li><a href="admin_reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1 style="color: #2c3e50; margin-bottom: 2rem;">Manage Donations</h1>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-number">$<?php echo number_format($stats['total_verified'], 2); ?></div>
                <div class="stat-label">Total Verified Donations</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">$<?php echo number_format($stats['total_pending'], 2); ?></div>
                <div class="stat-label">Total Pending Verification</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_count']; ?></div>
                <div class="stat-label">Total Transactions</div>
            </div>
        </div>

        <div class="filter-tabs">
            <div class="filter-tab <?php echo $status_filter == 'all' ? 'active' : ''; ?>" onclick="window.location.href='admin_donations.php?status=all'">
                All
            </div>
            <div class="filter-tab <?php echo $status_filter == 'pending' ? 'active' : ''; ?>" onclick="window.location.href='admin_donations.php?status=pending'">
                Pending
            </div>
            <div class="filter-tab <?php echo $status_filter == 'verified' ? 'active' : ''; ?>" onclick="window.location.href='admin_donations.php?status=verified'">
                Verified
            </div>
        </div>

        <div class="table-container">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Trans ID</th>
                            <th>Date</th>
                            <th>Donor</th>
                            <th>Campaign</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($transactions)): ?>
                            <?php foreach ($transactions as $tx): ?>
                                <tr>
                                    <td><strong>#<?php echo $tx['transaction_id']; ?></strong></td>
                                    <td><?php echo date('M d, Y g:i A', strtotime($tx['transaction_date'])); ?></td>
                                    <td>
                                        <div><?php echo htmlspecialchars($tx['donor_name']); ?></div>
                                        <div style="font-size: 0.8rem; color: #6c757d;"><?php echo htmlspecialchars($tx['donor_email']); ?></div>
                                    </td>
                                    <td>
                                        <a href="admin_request_detail.php?id=<?php echo $tx['request_id']; ?>" style="text-decoration: none; color: #7289da; font-weight: 600;">
                                            <?php echo htmlspecialchars($tx['request_title']); ?>
                                        </a>
                                    </td>
                                    <td style="font-weight: 700; color: #28a745;">$<?php echo number_format($tx['amount'], 2); ?></td>
                                    <td>
                                        <?php if ($tx['admin_verified'] == 1): ?>
                                            <span class="status-badge status-verified">
                                                <i class="fas fa-check-circle"></i> Verified
                                            </span>
                                        <?php else: ?>
                                            <span class="status-badge status-pending">
                                                <i class="fas fa-clock"></i> Pending
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($tx['admin_verified'] == 0): ?>
                                            <a href="admin_donations.php?action=verify&id=<?php echo $tx['transaction_id']; ?>" class="btn btn-success" onclick="return confirm('Verify this transaction?')">
                                                <i class="fas fa-check"></i> Verify
                                            </a>
                                        <?php else: ?>
                                            <span>N/A</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 3rem; color: #6c757d;">
                                    <i class="fas fa-inbox" style="font-size: 2rem; margin-bottom: 1rem; display: block;"></i>
                                    No transactions found for this filter.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>