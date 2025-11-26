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

// Handle appointment actions
if (isset($_GET['action']) && isset($_GET['id'])) {
    $appointment_id = intval($_GET['id']);
    $action = $_GET['action'];
    
    switch ($action) {
        case 'complete':
            // --- UPDATED LOGIC: Mark Appointment Complete & Set Request for Final Decision ---
            
            // 1. Get request_id first
            $stmt_get_req = $conn->prepare("SELECT request_id FROM tb_appointments WHERE appointment_id = ?");
            $stmt_get_req->bind_param("i", $appointment_id);
            $stmt_get_req->execute();
            $result_get_req = $stmt_get_req->get_result();
            if ($result_get_req->num_rows === 0) {
                $error = "Appointment not found.";
                break;
            }
            $request_id = $result_get_req->fetch_assoc()['request_id'];
            $stmt_get_req->close();

            $conn->begin_transaction();
            
            try {
                // 2. Update appointment status
                $stmt_appt = $conn->prepare("UPDATE tb_appointments SET status = 'completed' WHERE appointment_id = ?");
                $stmt_appt->bind_param("i", $appointment_id);
                if (!$stmt_appt->execute()) {
                    throw new Exception("Error updating appointment status: " . $stmt_appt->error);
                }

                // 3. Update request status to prompt final decision (NEW STATUS)
                $new_status = 'Ready for Final Decision';
                $default_note = ''; // --- FIX: Use an empty string instead of NULL ---
                
                $stmt_req = $conn->prepare("UPDATE tb_requests_v2 SET status = ?, called_by_admin = ?, admin_notes = ? WHERE request_id = ?");
                $stmt_req->bind_param("sisi", $new_status, $admin_id, $default_note, $request_id); // --- FIX: Changed types to "sisi" ---
                
                if (!$stmt_req->execute()) {
                    throw new Exception("Error updating request status: " . $stmt_req->error);
                }
                
                $conn->commit();
                
                // 4. Redirect to the detail page for the final action
                header("Location: admin_request_detail.php?id=$request_id&action_required=final_decision");
                exit();
                
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Error finalizing appointment or updating request: " . $e->getMessage();
            }
            break; // This break is now hit ONLY if the try...catch fails
            
        case 'cancel':
            $stmt = $conn->prepare("UPDATE tb_appointments SET status = 'cancelled' WHERE appointment_id = ?");
            $stmt->bind_param("i", $appointment_id);
            if ($stmt->execute()) {
                $success = "Appointment cancelled";
            } else {
                $error = "Error cancelling appointment: " . $stmt->error;
            }
            break;
            
        case 'delete':
            $stmt = $conn->prepare("DELETE FROM tb_appointments WHERE appointment_id = ?");
            $stmt->bind_param("i", $appointment_id);
            if ($stmt->execute()) {
                $success = "Appointment deleted";
            } else {
                $error = "Error deleting appointment: " . $stmt->error;
            }
            break;
    }
    
    // This redirect is now correctly used as a fallback for all cases
    header("Location: admin_appointments.php?success=" . urlencode($success) . "&error=" . urlencode($error));
    exit();
}

// Handle new appointment creation
if (isset($_POST['create_appointment'])) {
    $request_id = intval($_POST['request_id']);
    $appointment_date = $_POST['appointment_date'];
    $appointment_notes = trim($_POST['appointment_notes']);
    
    $conn->begin_transaction();
    
    try {
        // Check if the request exists
        $check_stmt = $conn->prepare("SELECT request_id, status FROM tb_requests_v2 WHERE request_id = ?");
        $check_stmt->bind_param("i", $request_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows === 1) {
            $request_data = $check_result->fetch_assoc();
            
            // If request is in Pending Review, update status to Called for Appointment
            if ($request_data['status'] == 'Pending Review') {
                $update_stmt = $conn->prepare("UPDATE tb_requests_v2 SET status = 'Called for Appointment', called_by_admin = ? WHERE request_id = ?");
                $update_stmt->bind_param("ii", $admin_id, $request_id);
                if(!$update_stmt->execute()) {
                    throw new Exception("Error updating request status: " . $update_stmt->error);
                }
            }
            
            // Create appointment record
            $stmt = $conn->prepare("INSERT INTO tb_appointments (request_id, admin_id, appointment_date, appointment_notes, status) VALUES (?, ?, ?, ?, 'scheduled')");
            $stmt->bind_param("isss", $request_id, $admin_id, $appointment_date, $appointment_notes);
            
            if ($stmt->execute()) {
                $conn->commit();
                $success = "Appointment scheduled successfully!";
            } else {
                throw new Exception("Error scheduling appointment: " . $stmt->error);
            }
        } else {
            throw new Exception("Invalid request ID");
        }
    } catch (Exception $e) {
        $conn->rollback();
        $error = $e->getMessage();
    }
}

// Get success/error messages from URL
if (isset($_GET['success'])) {
    $success = $_GET['success'];
}
if (isset($_GET['error'])) {
    $error = $_GET['error'];
}

// Get pre-filled request ID if coming from request detail
$prefill_request_id = isset($_GET['request_id']) ? intval($_GET['request_id']) : null;

// Get filter
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';

// Build query based on filter
$where_clause = "WHERE 1=1";
if ($status_filter != 'all') {
    $where_clause .= " AND a.status = '" . $conn->real_escape_string($status_filter) . "'";
}

// Get appointments
$appointments = [];
$sql = "
    SELECT 
        a.appointment_id, a.appointment_date, a.appointment_notes, a.status, a.created_at,
        r.request_id, r.request_title, r.amount_requested,
        u.full_name, u.email, u.phone,
        c.category_name,
        admin_user.full_name as admin_name
    FROM tb_appointments a
    JOIN tb_requests_v2 r ON a.request_id = r.request_id
    JOIN tb_users_v2 u ON r.student_user_id = u.user_id
    JOIN tb_categories_v2 c ON r.category_id = c.category_id
    LEFT JOIN tb_admins adm ON a.admin_id = adm.admin_id
    LEFT JOIN tb_users_v2 admin_user ON adm.user_id = admin_user.user_id
    $where_clause
    ORDER BY a.appointment_date ASC
";

$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $appointments[] = $row;
    }
} else {
    $error = "Database error: " . $conn->error;
}

// Get requests that need appointments
$pending_requests = [];
$requests_result = $conn->query("
    SELECT r.request_id, r.request_title, r.status, u.full_name, u.phone, u.email
    FROM tb_requests_v2 r
    JOIN tb_users_v2 u ON r.student_user_id = u.user_id
    WHERE r.status IN ('Called for Appointment', 'Pending Review')
    AND r.request_id NOT IN (SELECT request_id FROM tb_appointments WHERE status = 'scheduled')
    ORDER BY r.date_submitted DESC
");

if ($requests_result) {
    while ($row = $requests_result->fetch_assoc()) {
        $pending_requests[] = $row;
    }
}

// Get appointment counts for filter
$appointment_counts = [
    'all' => 0,
    'scheduled' => 0,
    'completed' => 0,
    'cancelled' => 0
];

$count_result = $conn->query("SELECT status, COUNT(*) as count FROM tb_appointments GROUP BY status");
if ($count_result) {
    while ($row = $count_result->fetch_assoc()) {
        if (isset($appointment_counts[$row['status']])) {
            $appointment_counts[$row['status']] = $row['count'];
        }
    }
    $appointment_counts['all'] = array_sum($appointment_counts);
}

// Set default values for missing statuses
foreach (['scheduled', 'completed', 'cancelled'] as $status) {
    if (!isset($appointment_counts[$status])) {
        $appointment_counts[$status] = 0;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Appointments - CampusCare</title>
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

        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            padding: 1.5rem;
            margin-bottom: 2rem;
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
        }
        
        .status-badge {
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .status-scheduled { background: #fff3cd; color: #856404; }
        .status-completed { background: #d4edda; color: #155724; }
        .status-cancelled { background: #f8d7da; color: #721c24; }

        .btn { 
            padding: 0.4rem 0.8rem; 
            border: none; 
            border-radius: 6px; 
            cursor: pointer; 
            text-decoration: none; 
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            font-size: 0.8rem; 
            font-weight: 600;
            transition: all 0.3s ease;
            white-space: nowrap;
        }
        .btn-primary { background: #7289da; color: white; }
        .btn-success { background: #28a745; color: white; }
        .btn-warning { background: #ffc107; color: black; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-info { background: #17a2b8; color: white; }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }

        .form-group {
            margin-bottom: 1rem;
        }
        label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #495057;
        }
        input, select, textarea {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-family: inherit;
        }
        textarea {
            resize: vertical;
            min-height: 80px;
        }

        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            font-weight: 600;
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
        
        .admin-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #e7f3ff;
            color: #0066cc;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
            margin-top: 4px;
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
            <li class="active"><a href="admin_appointments.php"><i class="fas fa-calendar-check"></i> Appointments</a></li>
            <li><a href="admin_users.php"><i class="fas fa-users"></i> Manage Users</a></li>
            <li><a href="admin_donations.php"><i class="fas fa-donate"></i> Donations</a></li>
            <li><a href="admin_reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <div style="display: flex; justify-content: between; align-items: center; margin-bottom: 2rem;">
            <h1 style="color: #2c3e50;">Manage Appointments</h1>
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

        <?php if (!empty($pending_requests)): ?>
        <div class="card">
            <h3 style="color: #2c3e50; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.5rem;">
                <i class="fas fa-calendar-plus"></i> Schedule New Appointment
            </h3>
            
            <form method="POST">
                <?php if ($prefill_request_id): ?>
                <div style="background: #e7f3ff; padding: 1rem; border-radius: 8px; margin-bottom: 1rem; border-left: 4px solid #007bff;">
                    <i class="fas fa-info-circle"></i> 
                    <strong>Pre-filled from request:</strong> Request #<?php echo $prefill_request_id; ?> is selected below.
                </div>
                <?php endif; ?>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr auto; gap: 1rem; align-items: end;">
                    <div class="form-group">
                        <label>Select Request</label>
                        <select name="request_id" required id="requestSelect">
                            <option value="">Choose a request...</option>
                            <?php foreach ($pending_requests as $request): ?>
                                <option value="<?php echo $request['request_id']; ?>" 
                                    <?php echo ($prefill_request_id == $request['request_id']) ? 'selected' : ''; ?>>
                                    #<?php echo $request['request_id']; ?> - <?php echo htmlspecialchars($request['full_name']); ?> - <?php echo htmlspecialchars($request['request_title']); ?>
                                    (<?php echo $request['status']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Appointment Date & Time</label>
                        <input type="datetime-local" name="appointment_date" required id="appointmentDate">
                    </div>
                    
                    <div class="form-group">
                        <label>Notes</label>
                        <textarea name="appointment_notes" placeholder="Meeting purpose, location, instructions..."><?php echo $prefill_request_id ? "Appointment for request #{$prefill_request_id}" : ''; ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <button type="submit" name="create_appointment" class="btn btn-success" style="height: fit-content;">
                            <i class="fas fa-calendar-plus"></i> Schedule
                        </button>
                    </div>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="filter-tabs">
            <div class="filter-tab <?php echo $status_filter == 'all' ? 'active' : ''; ?>" onclick="window.location.href='admin_appointments.php?status=all'">
                All Appointments <span class="tab-count"><?php echo $appointment_counts['all']; ?></span>
            </div>
            <div class="filter-tab <?php echo $status_filter == 'scheduled' ? 'active' : ''; ?>" onclick="window.location.href='admin_appointments.php?status=scheduled'">
                Scheduled <span class="tab-count"><?php echo $appointment_counts['scheduled']; ?></span>
            </div>
            <div class="filter-tab <?php echo $status_filter == 'completed' ? 'active' : ''; ?>" onclick="window.location.href='admin_appointments.php?status=completed'">
                Completed <span class="tab-count"><?php echo $appointment_counts['completed']; ?></span>
            </div>
            <div class="filter-tab <?php echo $status_filter == 'cancelled' ? 'active' : ''; ?>" onclick="window.location.href='admin_appointments.php?status=cancelled'">
                Cancelled <span class="tab-count"><?php echo $appointment_counts['cancelled']; ?></span>
            </div>
        </div>

        <div class="table-container">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Appointment ID</th>
                            <th>Student</th>
                            <th>Request</th>
                            <th>Date & Time</th>
                            <th>Status</th>
                            <th>Notes</th>
                            <th>Scheduled By</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($appointments)): ?>
                            <?php foreach ($appointments as $appointment): ?>
                                <tr>
                                    <td><strong>#<?php echo $appointment['appointment_id']; ?></strong></td>
                                    <td>
                                        <div><strong><?php echo htmlspecialchars($appointment['full_name']); ?></strong></div>
                                        <div style="font-size: 0.8rem; color: #6c757d;"><?php echo htmlspecialchars($appointment['email']); ?></div>
                                        <?php if ($appointment['phone']): ?>
                                            <div style="font-size: 0.8rem; color: #6c757d;">📞 <?php echo htmlspecialchars($appointment['phone']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div><strong><?php echo htmlspecialchars($appointment['request_title']); ?></strong></div>
                                        <div style="font-size: 0.8rem; color: #6c757d;">$<?php echo number_format($appointment['amount_requested'], 2); ?></div>
                                        <a href="admin_request_detail.php?id=<?php echo $appointment['request_id']; ?>" style="font-size: 0.7rem; color: #7289da;">View Request</a>
                                    </td>
                                    <td>
                                        <strong><?php echo date('M j, Y', strtotime($appointment['appointment_date'])); ?></strong>
                                        <div style="font-size: 0.8rem; color: #6c757d;"><?php echo date('g:i A', strtotime($appointment['appointment_date'])); ?></div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo $appointment['status']; ?>">
                                            <?php echo ucfirst($appointment['status']); ?>
                                        </span>
                                    </td>
                                    <td style="max-width: 200px; white-space: normal;">
                                        <?php echo htmlspecialchars($appointment['appointment_notes'] ?: 'No notes'); ?>
                                    </td>
                                    <td>
                                        <div style="font-size: 0.8rem;">
                                            <?php echo htmlspecialchars($appointment['admin_name'] ?: 'System'); ?>
                                        </div>
                                    </td>
                                    <td><?php echo date('M j, Y', strtotime($appointment['created_at'])); ?></td>
                                    <td>
                                        <div style="display: flex; gap: 0.3rem; flex-wrap: nowrap;">
                                            <?php if ($appointment['status'] == 'scheduled'): ?>
                                                <a href="admin_appointments.php?action=complete&id=<?php echo $appointment['appointment_id']; ?>" class="btn btn-success" title="Mark as Completed" onclick="return confirm('Mark this appointment as completed? You will be redirected to the final decision screen.')">
                                                    <i class="fas fa-check"></i>
                                                </a>
                                                <a href="admin_appointments.php?action=cancel&id=<?php echo $appointment['appointment_id']; ?>" class="btn btn-warning" title="Cancel Appointment" onclick="return confirm('Cancel this appointment?')">
                                                    <i class="fas fa-times"></i>
                                                </a>
                                            <?php endif; ?>
                                            <a href="admin_appointments.php?action=delete&id=<?php echo $appointment['appointment_id']; ?>" class="btn btn-danger" title="Delete Appointment" onclick="return confirm('Are you sure you want to delete this appointment?')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" class="empty-state">
                                    <i class="fas fa-calendar-times"></i>
                                    <div>No appointments found for this filter</div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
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
        
        // Set min date for appointment scheduling to current time
        document.addEventListener('DOMContentLoaded', function() {
            const now = new Date();
            now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
            const dateInput = document.getElementById('appointmentDate');
            if (dateInput) {
                dateInput.min = now.toISOString().slice(0, 16);
            }
            
            <?php if ($prefill_request_id): ?>
                // Auto-scroll to appointment form if pre-filled
                document.querySelector('.card').scrollIntoView({ behavior: 'smooth' });
            <?php endif; ?>
        });
    </script>
</body>
</html>