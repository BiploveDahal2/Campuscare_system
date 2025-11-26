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

// Handle actions
if (isset($_GET['action']) && isset($_GET['id'])) {
    $request_id = intval($_GET['id']);
    $action = $_GET['action'];
    
    switch ($action) {
        case 'call':
            // Call for appointment AND create appointment record
            $conn->begin_transaction();
            
            try {
                // Update request status
                $stmt = $conn->prepare("UPDATE tb_requests_v2 SET status = 'Called for Appointment', called_by_admin = ? WHERE request_id = ?");
                $stmt->bind_param("ii", $admin_id, $request_id);
                
                if ($stmt->execute()) {
                    // Create appointment record
                    $appointment_notes = "Student called for initial appointment discussion for request #" . $request_id;
                    $appointment_date = date('Y-m-d H:i:s', strtotime('+1 day')); // Default to tomorrow
                    
                    $stmt2 = $conn->prepare("INSERT INTO tb_appointments (request_id, admin_id, appointment_date, appointment_notes, status) VALUES (?, ?, ?, ?, 'scheduled')");
                    $stmt2->bind_param("iiss", $request_id, $admin_id, $appointment_date, $appointment_notes);
                    
                    if ($stmt2->execute()) {
                        $conn->commit();
                        $success = "Request marked as 'Called for Appointment' and appointment scheduled!";
                    } else {
                        throw new Exception("Error creating appointment: " . $stmt2->error);
                    }
                } else {
                    throw new Exception("Error updating request status: " . $stmt->error);
                }
            } catch (Exception $e) {
                $conn->rollback();
                $error = $e->getMessage();
            }
            break;
            
        case 'approve':
            // Approve request and make it live
            $conn->begin_transaction();
            
            try {
                // Update request status
                $stmt = $conn->prepare("UPDATE tb_requests_v2 SET status = 'Needs Funding', approved_by_admin = ? WHERE request_id = ?");
                $stmt->bind_param("ii", $admin_id, $request_id);
                
                if ($stmt->execute()) {
                    // Update any existing appointments to completed
                    $stmt2 = $conn->prepare("UPDATE tb_appointments SET status = 'completed' WHERE request_id = ? AND status = 'scheduled'");
                    $stmt2->bind_param("i", $request_id);
                    $stmt2->execute();
                    
                    $conn->commit();
                    $success = "Request approved and set to 'Needs Funding'";
                } else {
                    throw new Exception("Error approving request: " . $stmt->error);
                }
            } catch (Exception $e) {
                $conn->rollback();
                $error = $e->getMessage();
            }
            break;
            
        case 'reject':
            // Reject request
            $conn->begin_transaction();
            
            try {
                // Update request status
                $stmt = $conn->prepare("UPDATE tb_requests_v2 SET status = 'Rejected', approved_by_admin = ? WHERE request_id = ?");
                $stmt->bind_param("ii", $admin_id, $request_id);
                
                if ($stmt->execute()) {
                    // Update any existing appointments to cancelled
                    $stmt2 = $conn->prepare("UPDATE tb_appointments SET status = 'cancelled' WHERE request_id = ? AND status = 'scheduled'");
                    $stmt2->bind_param("i", $request_id);
                    $stmt2->execute();
                    
                    $conn->commit();
                    $success = "Request rejected";
                } else {
                    throw new Exception("Error rejecting request: " . $stmt->error);
                }
            } catch (Exception $e) {
                $conn->rollback();
                $error = $e->getMessage();
            }
            break;

        // --- NEW CASE ADDED ---
        case 'release':
            // Mark request as completed and funds released
            $stmt = $conn->prepare("UPDATE tb_requests_v2 SET status = 'Completed', admin_notes = 'Funds released and request completed.' WHERE request_id = ? AND status = 'Funded - Pending Release'");
            $stmt->bind_param("i", $request_id);
            if ($stmt->execute()) {
                $success = "Funds released. Request marked as Completed.";
            } else {
                $error = "Error updating request status: " . $stmt->error;
            }
            // No transaction needed for a single update
            break;
        // --- END OF NEW CASE ---
            
    }
    
    // Redirect to avoid form resubmission
    header("Location: admin_requests.php?success=" . urlencode($success) . "&error=" . urlencode($error));
    exit();
}

// Get success/error messages from URL
if (isset($_GET['success'])) {
    $success = $_GET['success'];
}
if (isset($_GET['error'])) {
    $error = $_GET['error'];
}

// Get filter status
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';

// Build query based on filter - FIXED: Added proper WHERE clause construction
$where_clause = "";
if ($status_filter != 'all') {
    $where_clause = "WHERE r.status = '" . $conn->real_escape_string($status_filter) . "'";
}

// Get requests based on filter - Using only columns that exist in your table
$requests = [];
$sql = "
    SELECT 
        r.request_id, r.request_title, r.amount_requested, r.date_submitted, 
        r.status, r.called_by_admin, r.approved_by_admin, r.admin_notes,
        u.full_name, u.email, u.phone,
        c.category_name,
        (SELECT COALESCE(SUM(amount), 0) FROM tb_transactions_v2 WHERE request_id = r.request_id AND transaction_type = 'Donation' AND admin_verified = 1) as amount_raised,
        (SELECT COUNT(*) FROM tb_appointments a WHERE a.request_id = r.request_id AND a.status = 'scheduled') as has_scheduled_appointment
    FROM tb_requests_v2 r 
    JOIN tb_users_v2 u ON r.student_user_id = u.user_id 
    JOIN tb_categories_v2 c ON r.category_id = c.category_id
    $where_clause
    ORDER BY r.date_submitted DESC
";

$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $requests[] = $row;
    }
} else {
    $error = "Database error: " . $conn->error;
}

// Get status counts for filter tabs - FIXED: Added proper error handling
$status_counts = [];
try {
    $count_result = $conn->query("SELECT status, COUNT(*) as count FROM tb_requests_v2 GROUP BY status");
    if ($count_result) {
        while ($row = $count_result->fetch_assoc()) {
            $status_counts[$row['status']] = $row['count'];
        }
        $status_counts['all'] = array_sum($status_counts);
    }
} catch (Exception $e) {
    // If query fails, set default counts
    $status_counts = [
        'all' => 0,
        'Pending Review' => 0,
        'Called for Appointment' => 0,
        'Ready for Final Decision' => 0, // Added this status
        'Needs Funding' => 0,
        'Funded - Pending Release' => 0,
        'Completed' => 0,
        'Rejected' => 0
    ];
}

// Set default values for any missing status counts
$default_statuses = ['Pending Review', 'Called for Appointment', 'Ready for Final Decision', 'Needs Funding', 'Funded - Pending Release', 'Completed', 'Rejected'];
foreach ($default_statuses as $status) {
    if (!isset($status_counts[$status])) {
        $status_counts[$status] = 0;
    }
}
if (!isset($status_counts['all'])) {
    $status_counts['all'] = array_sum($status_counts);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Requests - CampusCare</title>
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
            width: calc(100% - 250px);
        }
        
        /* Filter Tabs */
        .filter-tabs {
            display: flex;
            background: white;
            border-radius: 12px;
            padding: 0.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            width: 100%;
            overflow-x: auto; /* Allow horizontal scroll on small screens */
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
            white-space: nowrap;
            min-width: 120px; /* Ensure tabs don't get too small */
        }
        .filter-tab.active {
            background: #7289da;
            color: white;
        }
        .filter-tab:hover:not(.active) {
            background: #f8f9fa;
        }
        .tab-count {
            background: #e9ecef;
            color: #495057;
            padding: 0.2rem 0.5rem;
            border-radius: 12px;
            font-size: 0.8rem;
            margin-left: 0.5rem;
        }
        .filter-tab.active .tab-count {
            background: rgba(255,255,255,0.2);
            color: white;
        }

        /* Table Container with Horizontal Scroll */
        .table-container { 
            background: white; 
            border-radius: 12px; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.1); 
            overflow: hidden; 
            width: 100%;
        }
        .table-wrapper {
            overflow-x: auto;
            width: 100%;
        }
        table { 
            width: 100%; 
            border-collapse: collapse;
            min-width: 1000px;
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
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            position: sticky;
            top: 0;
        }
        
        /* Status Badges */
        .status-badge {
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }
        .status-pending-review { background: #fff3cd; color: #856404; }
        .status-called-for-appointment { background: #d1ecf1; color: #0c5460; }
        .status-ready-for-final-decision { background: #ffead6; color: #d97706; } /* Added */
        .status-needs-funding { background: #d4edda; color: #155724; }
        .status-funded-pending-release { background: #cce7ff; color: #004085; } /* Added */
        .status-completed { background: #e2e3e5; color: #383d41; }
        .status-rejected { background: #f8d7da; color: #721c24; }
        

        /* Buttons */
        .btn { 
            padding: 0.5rem 1rem; 
            border: none; 
            border-radius: 6px; 
            cursor: pointer; 
            text-decoration: none; 
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.85rem; 
            font-weight: 600;
            transition: all 0.3s ease;
            white-space: nowrap;
        }
        .btn-primary { 
            background: #7289da; 
            color: white; 
        }
        .btn-success { 
            background: #28a745; 
            color: white; 
        }
        .btn-warning { 
            background: #ffc107; 
            color: black; 
        }
        .btn-danger { 
            background: #dc3545; 
            color: white; 
        }
        .btn-info { 
            background: #17a2b8; 
            color: white; 
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }

        /* Messages */
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            font-weight: 600;
            width: 100%;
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
        
        /* Appointment indicator */
        .appointment-indicator {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #e7f3ff;
            color: #0066cc;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
            margin-left: 8px;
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
            <li class="active"><a href="admin_requests.php"><i class="fas fa-list"></i> Manage Requests</a></li>
            <li><a href="admin_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
            <li><a href="admin_users.php"><i class="fas fa-users"></i> Manage Users</a></li>
            <li><a href="admin_donations.php"><i class="fas fa-donate"></i> Donations</a></li>
            <li><a href="admin_reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <div style="display: flex; justify-content: between; align-items: center; margin-bottom: 2rem;">
            <h1 style="color: #2c3e50;">Manage Requests</h1>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $success; ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-triangle"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <div class="filter-tabs">
            <div class="filter-tab <?php echo $status_filter == 'all' ? 'active' : ''; ?>" onclick="window.location.href='admin_requests.php?status=all'">
                All Requests <span class="tab-count"><?php echo $status_counts['all']; ?></span>
            </div>
            <div class="filter-tab <?php echo $status_filter == 'Pending Review' ? 'active' : ''; ?>" onclick="window.location.href='admin_requests.php?status=Pending Review'">
                Pending <span class="tab-count"><?php echo $status_counts['Pending Review']; ?></span>
            </div>
            <div class="filter-tab <?php echo $status_filter == 'Called for Appointment' ? 'active' : ''; ?>" onclick="window.location.href='admin_requests.php?status=Called for Appointment'">
                Appointment <span class="tab-count"><?php echo $status_counts['Called for Appointment']; ?></span>
            </div>
            <div class="filter-tab <?php echo $status_filter == 'Ready for Final Decision' ? 'active' : ''; ?>" onclick="window.location.href='admin_requests.php?status=Ready for Final Decision'">
                Decision <span class="tab-count"><?php echo $status_counts['Ready for Final Decision']; ?></span>
            </div>
            <div class="filter-tab <?php echo $status_filter == 'Needs Funding' ? 'active' : ''; ?>" onclick="window.location.href='admin_requests.php?status=Needs Funding'">
                Live <span class="tab-count"><?php echo $status_counts['Needs Funding']; ?></span>
            </div>
            <div class="filter-tab <?php echo $status_filter == 'Funded - Pending Release' ? 'active' : ''; ?>" onclick="window.location.href='admin_requests.php?status=Funded - Pending Release'">
                Funded <span class="tab-count"><?php echo $status_counts['Funded - Pending Release']; ?></span>
            </div>
            <div class="filter-tab <?php echo $status_filter == 'Completed' ? 'active' : ''; ?>" onclick="window.location.href='admin_requests.php?status=Completed'">
                Completed <span class="tab-count"><?php echo $status_counts['Completed']; ?></span>
            </div>
            <div class="filter-tab <?php echo $status_filter == 'Rejected' ? 'active' : ''; ?>" onclick="window.location.href='admin_requests.php?status=Rejected'">
                Rejected <span class="tab-count"><?php echo $status_counts['Rejected']; ?></span>
            </div>
        </div>

        <div class="table-container">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Student</th>
                            <th>Request</th>
                            <th>Category</th>
                            <th>Amount</th>
                            <th>Raised</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($requests)): ?>
                            <?php foreach ($requests as $request): ?>
                                <tr>
                                    <td><strong>#<?php echo $request['request_id']; ?></strong></td>
                                    <td>
                                        <div><strong><?php echo htmlspecialchars($request['full_name']); ?></strong></div>
                                        <div style="font-size: 0.8rem; color: #6c757d;"><?php echo htmlspecialchars($request['email']); ?></div>
                                        <?php if ($request['phone']): ?>
                                            <div style="font-size: 0.8rem; color: #6c757d;">📞 <?php echo htmlspecialchars($request['phone']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="min-width: 200px;"><?php echo htmlspecialchars($request['request_title']); ?></td>
                                    <td><?php echo htmlspecialchars($request['category_name']); ?></td>
                                    <td><strong>$<?php echo number_format($request['amount_requested'], 2); ?></strong></td>
                                    <td><strong>$<?php echo number_format($request['amount_raised'], 2); ?></strong></td>
                                    <td>
                                        <?php 
                                        $status_class = 'status-' . strtolower(preg_replace('/[\s_]+/', '-', $request['status']));
                                        ?>
                                        <span class="status-badge <?php echo $status_class; ?>">
                                            <?php echo $request['status']; ?>
                                        </span>
                                        <?php if ($request['has_scheduled_appointment'] > 0): ?>
                                            <span class="appointment-indicator" title="Has scheduled appointment">
                                                <i class="fas fa-calendar-check"></i>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($request['date_submitted'])); ?></td>
                                    <td>
                                        <div style="display: flex; gap: 0.5rem; flex-wrap: nowrap;">
                                            <a href="admin_request_detail.php?id=<?php echo $request['request_id']; ?>" class="btn btn-primary" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            
                                            <?php if ($request['status'] == 'Pending Review'): ?>
                                                <a href="admin_requests.php?action=call&id=<?php echo $request['request_id']; ?>" class="btn btn-warning" title="Call for Appointment" onclick="return confirm('Call this student for appointment? This will create a scheduled appointment.')">
                                                    <i class="fas fa-phone"></i>
                                                </a>
                                            <?php endif; ?>
                                            
                                            <?php if ($request['status'] == 'Called for Appointment' || $request['status'] == 'Ready for Final Decision'): ?>
                                                <?php if ($request['has_scheduled_appointment'] > 0): ?>
                                                    <a href="admin_appointments.php?request_id=<?php echo $request['request_id']; ?>" class="btn btn-info" title="Manage Appointment">
                                                        <i class="fas fa-calendar-alt"></i>
                                                    </a>
                                                <?php endif; ?>
                                            <?php endif; ?>

                                            <?php if ($request['status'] == 'Funded - Pending Release'): ?>
                                                <a href="admin_requests.php?action=release&id=<?php echo $request['request_id']; ?>" class="btn btn-success" title="Release Funds" onclick="return confirm('Are you sure you want to mark these funds as released and complete this request?')">
                                                    <i class="fas fa-check-double"></i>
                                                </a>
                                            <?php endif; ?>
                                            </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" style="text-align: center; padding: 3rem; color: #6c757d;">
                                    <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 1rem; display: block; color: #dee2e6;"></i>
                                    No requests found for this filter
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <script>
        // Auto-hide success messages after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>