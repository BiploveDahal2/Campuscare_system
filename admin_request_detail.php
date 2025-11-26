<?php
session_start();
require_once 'db_connect.php';

// Check admin authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin_login.php");
    exit();
}

if (!isset($_GET['id'])) {
    header("Location: admin_requests.php");
    exit();
}

$request_id = intval($_GET['id']);
$admin_id = $_SESSION['admin_id'];
$success = "";
$error = "";

// Check for redirection flag from appointment completion
if (isset($_GET['action_required']) && $_GET['action_required'] == 'final_decision') {
    $success = "Appointment complete! Please make a **final decision** to approve or reject this request for public funding.";
}

// --- Handle final approval action ---
if (isset($_POST['final_approve'])) {
    $conn->begin_transaction();
    try {
        // Update request status to LIVE ('Needs Funding')
        $stmt = $conn->prepare("UPDATE tb_requests_v2 SET status = 'Needs Funding', approved_by_admin = ? WHERE request_id = ?");
        $stmt->bind_param("ii", $admin_id, $request_id);
        
        if ($stmt->execute()) {
            $conn->commit();
            header("Location: admin_request_detail.php?id=$request_id&success=" . urlencode("Request successfully **APPROVED** and is now visible on the Donor Panel (Needs Funding)."));
            exit();
        } else {
            throw new Exception("Error approving request: " . $stmt->error);
        }
    } catch (Exception $e) {
        $conn->rollback();
        $error = $e->getMessage();
    }
}

// --- Handle final rejection action ---
if (isset($_POST['final_reject'])) {
    $rejection_reason = trim($_POST['rejection_reason']);
    
    if (empty($rejection_reason)) {
        $error = "Rejection requires a detailed reason for the student.";
    } else {
        $conn->begin_transaction();
        try {
            // Update request status to Rejected and save the reason in admin_notes
            // admin_notes is used here for the student-facing rejection reason
            $stmt = $conn->prepare("UPDATE tb_requests_v2 SET status = 'Rejected', approved_by_admin = ?, admin_notes = ? WHERE request_id = ?");
            $stmt->bind_param("isi", $admin_id, $rejection_reason, $request_id);
            
            if ($stmt->execute()) {
                // Update any remaining scheduled appointments to cancelled
                $stmt2 = $conn->prepare("UPDATE tb_appointments SET status = 'cancelled' WHERE request_id = ? AND status = 'scheduled'");
                $stmt2->bind_param("i", $request_id);
                $stmt2->execute();
                
                $conn->commit();
                header("Location: admin_request_detail.php?id=$request_id&success=" . urlencode("Request successfully **REJECTED**. The student will be notified of the reason."));
                exit();
            } else {
                throw new Exception("Error rejecting request: " . $stmt->error);
            }
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}

// --- Handle Fund Release ---
if (isset($_POST['release_funds'])) {
    $stmt = $conn->prepare("UPDATE tb_requests_v2 SET status = 'Completed', admin_notes = 'Funds released and request completed.' WHERE request_id = ? AND status = 'Funded - Pending Release'");
    $stmt->bind_param("i", $request_id);
    if ($stmt->execute()) {
        header("Location: admin_request_detail.php?id=$request_id&success=" . urlencode("Funds released. Request marked as Completed."));
        exit();
    } else {
        $error = "Error updating request status: "." - ". $stmt->error;
    }
}
// --- END OF Fund Release BLOCK ---

// Handle admin notes update (Original Logic - kept for general notes)
if (isset($_POST['update_notes'])) {
    $admin_notes = trim($_POST['admin_notes']);
    // Note: If the request is rejected, this will overwrite the rejection reason. 
    // A more robust system would use a separate column, but we'll use admin_notes for all purposes as per existing design.
    $stmt = $conn->prepare("UPDATE tb_requests_v2 SET admin_notes = ? WHERE request_id = ?");
    $stmt->bind_param("si", $admin_notes, $request_id);
    
    if ($stmt->execute()) {
        $success = "Admin notes updated successfully!";
    } else {
        $error = "Error updating notes: " . $stmt->error;
    }
}

// Handle direct appointment creation from detail page (Original Logic)
if (isset($_POST['create_appointment_direct'])) {
    $appointment_date = $_POST['appointment_date'];
    $appointment_notes = trim($_POST['appointment_notes']);
    
    $conn->begin_transaction();
    
    try {
        // Update request status to Called for Appointment
        $stmt = $conn->prepare("UPDATE tb_requests_v2 SET status = 'Called for Appointment', called_by_admin = ? WHERE request_id = ?");
        $stmt->bind_param("ii", $admin_id, $request_id);
        
        if ($stmt->execute()) {
            // Create appointment record
            $stmt2 = $conn->prepare("INSERT INTO tb_appointments (request_id, admin_id, appointment_date, appointment_notes, status) VALUES (?, ?, ?, ?, 'scheduled')");
            $stmt2->bind_param("iiss", $request_id, $admin_id, $appointment_date, $appointment_notes);
            
            if ($stmt2->execute()) {
                $conn->commit();
                $success = "Appointment scheduled successfully and request status updated!";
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
}

// Get request details
$request = [];
$sql = "
    SELECT 
        r.*,
        u.full_name, u.email, u.phone, u.major,
        c.category_name,
        (SELECT COALESCE(SUM(amount), 0) FROM tb_transactions_v2 WHERE request_id = r.request_id AND transaction_type = 'Donation' AND admin_verified = 1) as amount_raised,
        called_admin.full_name as called_by_name,
        approved_admin.full_name as approved_by_name
    FROM tb_requests_v2 r 
    JOIN tb_users_v2 u ON r.student_user_id = u.user_id 
    JOIN tb_categories_v2 c ON r.category_id = c.category_id
    LEFT JOIN tb_admins ca ON r.called_by_admin = ca.admin_id
    LEFT JOIN tb_users_v2 called_admin ON ca.user_id = called_admin.user_id
    LEFT JOIN tb_admins aa ON r.approved_by_admin = aa.admin_id
    LEFT JOIN tb_users_v2 approved_admin ON aa.user_id = approved_admin.user_id
    WHERE r.request_id = ?
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $request_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $request = $result->fetch_assoc();
} else {
    $error = "Request not found!";
    // We keep the error but don't redirect immediately to allow viewing the error message
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Details - CampusCare</title>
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
        
        .detail-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            padding: 2rem;
            margin-bottom: 2rem;
        }
        
        .section-title {
            color: #2c3e50;
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #7289da;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .info-item {
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid #7289da;
        }
        
        .info-label {
            font-weight: 600;
            color: #495057;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }
        
        .info-value {
            color: #212529;
            font-size: 1.1rem;
        }
        
        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .status-pending-review { background: #fff3cd; color: #856404; }
        .status-called-for-appointment { background: #d1ecf1; color: #0c5460; }
        .status-ready-for-final-decision { background: #ffead6; color: #d97706; }
        .status-needs-funding { background: #d4edda; color: #155724; }
        .status-funded-pending-release { background: #cce7ff; color: #004085; }
        .status-completed { background: #e2e3e5; color: #383d41; }
        .status-rejected { background: #f8d7da; color: #721c24; }
        
        .btn {
            padding: 0.5rem 1rem;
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
        .btn-primary { background: #7289da; color: white; }
        .btn-warning { background: #ffc107; color: black; }
        .btn-success { background: #28a745; color: white; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-info { background: #17a2b8; color: white; }
        
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            font-weight: 600;
        }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        textarea, input, select {
            width: 100%;
            padding: 1rem;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-family: inherit;
        }
        textarea {
            resize: vertical;
            min-height: 120px;
        }
        
        .form-group {
            margin-bottom: 1rem;
        }
        
        .appointment-form {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 8px;
            margin-top: 1rem;
            border-left: 4px solid #ffc107;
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
            <li><a href="admin_reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
            <h1 style="color: #2c3e50;">Request Details</h1>
            <a href="admin_requests.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to Requests
            </a>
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

        <?php if (!empty($request)): // Only show cards if request was found ?>
        <div class="detail-card">
            <h2 class="section-title">Request Information</h2>
            
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Request ID</div>
                    <div class="info-value">#<?php echo $request['request_id']; ?></div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">Status</div>
                    <div class="info-value">
                        <?php 
                        $status_class = strtolower(str_replace([' ', '-'], ['-', '-'], $request['status']));
                        ?>
                        <span class="status-badge status-<?php echo $status_class; ?>">
                            <?php echo $request['status']; ?>
                        </span>
                    </div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">Amount Requested</div>
                    <div class="info-value" style="font-size: 1.5rem; font-weight: bold; color: #28a745;">
                        $<?php echo number_format($request['amount_requested'], 2); ?>
                    </div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">Amount Raised</div>
                    <div class="info-value" style="font-size: 1.3rem; font-weight: bold; color: #17a2b8;">
                        $<?php echo number_format($request['amount_raised'], 2); ?>
                    </div>
                </div>
            </div>
            
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Request Title</div>
                    <div class="info-value"><?php echo htmlspecialchars($request['request_title']); ?></div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">Category</div>
                    <div class="info-value"><?php echo htmlspecialchars($request['category_name']); ?></div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">Date Submitted</div>
                    <div class="info-value"><?php echo date('F j, Y g:i A', strtotime($request['date_submitted'])); ?></div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">Funding Deadline</div>
                    <div class="info-value"><?php echo date('F j, Y', strtotime($request['funding_deadline'])); ?></div>
                </div>
            </div>
            
            <div class="info-item" style="grid-column: 1 / -1;">
                <div class="info-label">Request Description</div>
                <div class="info-value" style="line-height: 1.6; white-space: pre-wrap;"><?php echo htmlspecialchars($request['request_description']); ?></div>
            </div>
        </div>

        <div class="detail-card">
            <h2 class="section-title">Student Information</h2>
            
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Full Name</div>
                    <div class="info-value"><?php echo htmlspecialchars($request['full_name']); ?></div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">Email</div>
                    <div class="info-value"><?php echo htmlspecialchars($request['email']); ?></div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">Phone</div>
                    <div class="info-value"><?php echo htmlspecialchars($request['phone'] ?? 'Not provided'); ?></div>
                </div>
                
                <div class="info-item">
                    <div class="info-label">Major</div>
                    <div class="info-value"><?php echo htmlspecialchars($request['major'] ?? 'Not specified'); ?></div>
                </div>
            </div>
        </div>

        <div class="detail-card">
            <h2 class="section-title">Admin Actions</h2>
            
            <?php if ($request['status'] == 'Ready for Final Decision'): ?>
            <div style="background: #fdf3e7; padding: 1.5rem; border-radius: 12px; margin-bottom: 2rem; border: 2px solid #ffc107;">
                <h4 style="margin-bottom: 1rem; color: #856404;"><i class="fas fa-gavel"></i> Final Review & Decision Required</h4>
                <p style="margin-bottom: 1.5rem; color: #856404;">The appointment/verification process is complete. Choose to Approve (set live) or Reject this request.</p>

                <form method="POST" style="margin-bottom: 1rem;">
                    <button type="submit" name="final_approve" class="btn btn-success" 
                            onclick="return confirm('CONFIRM: Approve this request? It will immediately go live on the Donor Panel.')">
                        <i class="fas fa-check-circle"></i> Approve & Set Live (Needs Funding)
                    </button>
                </form>
                
                <form method="POST">
                    <h5 style="margin-top: 20px; color: #dc3545; display: flex; align-items: center; gap: 8px;"><i class="fas fa-times-circle"></i> Reject Request</h5>
                    <div class="form-group" style="margin-top: 10px;">
                        <label>Mandatory Rejection Reason for Student</label>
                        <textarea name="rejection_reason" placeholder="Explain clearly why the request is being rejected. This will be visible to the student." required></textarea>
                    </div>
                    <button type="submit" name="final_reject" class="btn btn-danger" 
                            onclick="return confirm('CONFIRM: Reject this request? The student will see the reason provided.')">
                        <i class="fas fa-times"></i> Reject & Notify Student
                    </button>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($request['status'] == 'Funded - Pending Release'): ?>
            <div style="background: #d4edda; padding: 1.5rem; border-radius: 12px; margin-bottom: 2rem; border: 2px solid #28a745;">
                <h4 style="margin-bottom: 1rem; color: #155724;"><i class="fas fa-check-double"></i> Funds Ready for Release</h4>
                <p style="margin-bottom: 1.5rem; color: #155724;">This request is fully funded. Click to confirm the funds have been released to the student and close the request.</p>
                <form method="POST">
                    <button type="submit" name="release_funds" class="btn btn-success" 
                            onclick="return confirm('CONFIRM: Release funds and mark this request as Completed?')">
                        <i class="fas fa-check-double"></i> Mark as Completed
                    </button>
                </form>
            </div>
            <?php endif; ?>

            <div style="display: flex; gap: 1rem; margin-bottom: 2rem; flex-wrap: wrap;">
                <?php if ($request['status'] == 'Pending Review'): ?>
                    <a href="admin_requests.php?action=call&id=<?php echo $request['request_id']; ?>" class="btn btn-warning">
                        <i class="fas fa-phone"></i> Quick Call for Appointment
                    </a>
                    
                    <button type="button" onclick="toggleAppointmentForm()" class="btn btn-info">
                        <i class="fas fa-calendar-plus"></i> Schedule Appointment
                    </button>
                <?php endif; ?>
                
                <?php if ($request['status'] == 'Called for Appointment'): ?>
                    <a href="admin_appointments.php?request_id=<?php echo $request['request_id']; ?>" class="btn btn-info">
                        <i class="fas fa-calendar-alt"></i> Manage Appointment
                    </a>
                <?php endif; ?>
                
                <?php if ($request['status'] == 'Needs Funding'): ?>
                     <div style="background: #e7f3ff; padding: 0.5rem 1rem; border-radius: 8px; font-weight: 600; color: #0066cc;">
                        <i class="fas fa-info-circle"></i> This request is currently LIVE and accepting donations.
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($request['status'] == 'Pending Review'): ?>
            <div id="appointmentForm" style="display: none;" class="appointment-form">
                <h4 style="margin-bottom: 1rem; color: #856404;">
                    <i class="fas fa-calendar-plus"></i> Schedule Appointment Directly
                </h4>
                <form method="POST">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                        <div class="form-group">
                            <label>Appointment Date & Time</label>
                            <input type="datetime-local" name="appointment_date" required 
                                   min="<?php echo date('Y-m-d\TH:i'); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>Appointment Notes</label>
                            <textarea name="appointment_notes" placeholder="Meeting purpose, location, instructions...">Initial appointment discussion for request #<?php echo $request['request_id']; ?></textarea>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 1rem; margin-top: 1rem;">
                        <button type="submit" name="create_appointment_direct" class="btn btn-success">
                            <i class="fas fa-calendar-check"></i> Schedule Appointment
                        </button>
                        <button type="button" onclick="toggleAppointmentForm()" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>
            
            <form method="POST">
                <div style="margin-bottom: 1rem;">
                    <label style="display: block; margin-bottom: 0.5rem; font-weight: 600;">Admin Notes (Internal Use)</label>
                    <textarea name="admin_notes" placeholder="Add your notes here..."><?php echo htmlspecialchars($request['admin_notes'] ?? ''); ?></textarea>
                </div>
                <button type="submit" name="update_notes" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Notes
                </button>
            </form>
        </div>
        <?php endif; // End check for if request was found ?>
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

        // Toggle appointment form visibility
        function toggleAppointmentForm() {
            const form = document.getElementById('appointmentForm');
            if (form.style.display === 'none') {
                form.style.display = 'block';
            } else {
                form.style.display = 'none';
            }
        }

        // Set minimum date for appointment scheduling to current time
        document.addEventListener('DOMContentLoaded', function() {
            const now = new Date();
            now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
            const dateInput = document.querySelector('input[type="datetime-local"]');
            if(dateInput) {
                dateInput.min = now.toISOString().slice(0, 16);
            }
        });
    </script>
</body>
</html>