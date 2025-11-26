<?php
session_start();
include 'db_connect.php'; 

// --- FIX: DEFINE USER_ROLE HERE ---
// Define $user_role immediately to prevent "Undefined variable" warnings in HTML/PHP logic below
$user_role = $_SESSION['user_type'];

// Redirect non-students or unauthenticated users to home
if (!isset($_SESSION['user']) || $user_role !== 'student') {
    // Note: Use $user_role here as it's defined
    header("Location: home.php");
    exit();
}

$user_name = $_SESSION['user'];
$user_id = null;
$requests = [];
$error = "";
$total_requests = 0;
$pending_count = 0;
$completed_count = 0;
$total_requested = 0;
$total_funded = 0;

// --- 1. Fetch User ID ---
$stmt_user = $conn->prepare("SELECT user_id, full_name FROM tb_users_v2 WHERE username = ? AND role = 'student'");
if ($stmt_user) {
    $stmt_user->bind_param("s", $user_name);
    $stmt_user->execute();
    $result_user = $stmt_user->get_result();
    if ($result_user->num_rows === 1) {
        $user_row = $result_user->fetch_assoc();
        $user_id = $user_row['user_id'];
        $full_name = $user_row['full_name'];
    }
    $stmt_user->close();
}

if (!$user_id) {
    $error = "Could not verify your user ID. Please log in again.";
}

// --- 2. Fetch Student's Requests with Appointment Info and ADMIN NOTES ---
if ($user_id) {
    $sql = "SELECT 
                r.request_id,
                r.request_title, 
                r.amount_requested, 
                r.date_submitted, 
                r.status,
                r.student_need_date,
                r.funding_deadline,
                r.admin_notes, /* <--- Used for rejection reason */
                c.category_name,
                a.status as appointment_status,
                a.appointment_date,
                a.appointment_notes,
                (SELECT COALESCE(SUM(amount), 0) FROM tb_transactions_v2 WHERE request_id = r.request_id AND transaction_type = 'Donation' AND admin_verified = 1) as amount_raised
            FROM 
                tb_requests_v2 r
            JOIN 
                tb_categories_v2 c ON r.category_id = c.category_id
            LEFT JOIN
                tb_appointments a ON r.request_id = a.request_id
            WHERE 
                r.student_user_id = ?
            ORDER BY 
                r.date_submitted DESC";
            
    $stmt_req = $conn->prepare($sql);
    if ($stmt_req) {
        $stmt_req->bind_param("i", $user_id);
        $stmt_req->execute();
        $result_req = $stmt_req->get_result();
        while ($row = $result_req->fetch_assoc()) {
            $requests[] = $row;
            
            // Calculate statistics
            $total_requests++;
            $total_requested += $row['amount_requested'];
            $total_funded += $row['amount_raised'];
            
            if ($row['status'] == 'Completed') {
                $completed_count++;
            } elseif (in_array($row['status'], ['Pending Review', 'Called for Appointment', 'Ready for Final Decision', 'Partially Funded'])) {
                $pending_count++;
            }
        }
        $stmt_req->close();
    } else {
        $error = "Failed to retrieve your requests. " . $conn->error;
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>My Requests - CampusCare</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body style="font-family: 'Poppins', sans-serif; background-color: #f8f8f8; color: #333333; min-height: 100vh; margin: 0; padding: 0;">

<nav style="background-color: #ffffff; padding: 15px 0; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);">
    <div class="nav-container" style="max-width: 1200px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; padding: 0 20px;">
        <div class="nav-brand" style="display: flex; align-items: center; gap: 10px; font-size: 1.5rem; font-weight: 700; color: #7289da;">
            <i class="fas fa-hand-holding-heart"></i>
            <span>CampusCare</span>
        </div>
        <ul class="nav-menu" style="display: flex; list-style: none; gap: 5px; margin: 0; padding: 0;">
            <li><a href="home.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-home"></i> Dashboard</a></li>
            
            <?php if ($user_role == 'student'): ?>
                <li><a href="request_aid.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-plus-circle"></i> Request Aid</a></li>
                <li><a href="my_requests.php" style="display: flex; align-items: center; gap: 8px; color: white; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease; background: linear-gradient(135deg, #7289da, #5b6fb8); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(114, 137, 218, 0.3);"><i class="fas fa-list"></i> My Requests</a></li>
            <?php elseif ($user_role == 'donor'): ?>
                <li><a href="view_requests.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-search"></i> Browse Requests</a></li>
                <li><a href="donation_history.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-history"></i> Donation History</a></li>
            <?php endif; ?>
            
            <li><a href="profile.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-user"></i> Profile</a></li>
            <li><a href="logout.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            
            <?php if ($user_role != 'student'): ?>
            <li style="margin-left: 20px;">
                <a href="view_requests.php" style="
                    display: flex; align-items: center; gap: 8px; 
                    padding: 10px 18px; 
                    border-radius: 8px; 
                    font-weight: 700; 
                    background: linear-gradient(135deg, #28a745, #20c997); 
                    color: white;
                    transition: all 0.3s ease;
                ">
                    <i class="fas fa-donate"></i> Donate Now
                </a>
            </li>
            <?php endif; ?>
            
        </ul>
    </div>
</nav>
<div style="max-width: 1200px; margin: 40px auto; padding: 0 20px;">
    <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; border-radius: 20px; margin-bottom: 30px; position: relative; overflow: hidden;">
        <h1 style="font-size: 2.2rem; margin-bottom: 10px; font-weight: 700;">My Aid Requests</h1>
        <p style="opacity: 0.9; font-size: 1.1rem;">Hello <?php echo htmlspecialchars($full_name ?? 'Student'); ?>! Track and manage all your submitted aid requests.</p>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px;">
        <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #7289da;">
            <div style="width: 50px; height: 50px; background: rgba(114, 137, 218, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                <i class="fas fa-paper-plane" style="font-size: 1.5rem; color: #7289da;"></i>
            </div>
            <h3 style="font-size: 2rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;"><?php echo $total_requests; ?></h3>
            <p style="color: #666; margin: 0;">Total Requests</p>
        </div>

        <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #ffc107;">
            <div style="width: 50px; height: 50px; background: rgba(255, 193, 7, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                <i class="fas fa-clock" style="font-size: 1.5rem; color: #ffc107;"></i>
            </div>
            <h3 style="font-size: 2rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;"><?php echo $pending_count; ?></h3>
            <p style="color: #666; margin: 0;">Pending</p>
        </div>

        <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #28a745;">
            <div style="width: 50px; height: 50px; background: rgba(40, 167, 69, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                <i class="fas fa-check-circle" style="font-size: 1.5rem; color: #28a745;"></i>
            </div>
            <h3 style="font-size: 2rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;"><?php echo $completed_count; ?></h3>
            <p style="color: #666; margin: 0;">Completed</p>
        </div>

        <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #43b581;">
            <div style="width: 50px; height: 50px; background: rgba(67, 181, 129, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                <i class="fas fa-dollar-sign" style="font-size: 1.5rem; color: #43b581;"></i>
            </div>
            <h3 style="font-size: 1.5rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;">$<?php echo number_format($total_funded, 2); ?></h3>
            <p style="color: #666; margin: 0;">Total Funded</p>
        </div>
    </div>

    <?php if (!empty($error)): ?>
        <div style="padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; display: flex; align-items: center; font-size: 0.95rem; background-color: #ff55551a; color: #ff5555; border: 1px solid #ff5555;">
            <i class="fa-solid fa-exclamation-triangle" style="margin-right: 10px; font-size: 1.2rem;"></i> <?php echo $error; ?>
        </div>
    <?php endif; ?>

    <?php if (empty($requests) && empty($error)): ?>
        <div style="background: white; padding: 60px 40px; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); text-align: center; border: 1px solid rgba(0,0,0,0.05);">
            <div style="width: 80px; height: 80px; background: linear-gradient(135deg, #10b981, #059669); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 25px;">
                <i class="fa-solid fa-folder-open" style="font-size: 2.5rem; color: white;"></i>
            </div>
            <h2 style="color: #1a1a2e; font-weight: 700; margin-bottom: 15px; font-size: 1.8rem;">No Requests Found</h2>
            <p style="color: #666; margin-bottom: 30px; font-size: 1.1rem;">You haven't submitted any aid requests yet. Get started with your first request!</p>
            <a href="request_aid.php" style="display: inline-flex; align-items: center; justify-content: center; gap: 10px; padding: 15px 30px; border-radius: 12px; cursor: pointer; font-size: 1.1rem; font-weight: 600; text-align: center; border: none; transition: all 0.3s ease; text-decoration: none; background: linear-gradient(135deg, #7289da, #5b6fb8); color: white;">
                <i class="fas fa-plus-circle"></i> Submit Your First Request
            </a>
        </div>
    <?php elseif (!empty($requests)): ?>
        <div style="background: white; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); overflow: hidden; border: 1px solid rgba(0,0,0,0.05);">
            <div style="padding: 25px 30px; border-bottom: 1px solid #e5e7eb; background: #f9fafb;">
                <h2 style="color: #1a1a2e; font-weight: 700; margin: 0; font-size: 1.5rem; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-history"></i> Request History
                </h2>
            </div>
            
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; min-width: 1000px;">
                    <thead>
                        <tr style="background-color: #f9fafb;">
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Request Title</th>
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Category</th>
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Amount Requested</th>
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Amount Raised</th>
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Date Submitted</th>
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Deadline</th>
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Appointment</th>
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requests as $request): ?>
                            <tr style="transition: background-color 0.3s ease;">
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb; color: #4b5563; font-weight: 600;"><?php echo htmlspecialchars($request['request_title']); ?></td>
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb; color: #4b5563;"><?php echo htmlspecialchars($request['category_name']); ?></td>
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb; color: #4b5563; font-weight: 600;">$<?php echo number_format($request['amount_requested'], 2); ?></td>
                                
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb; min-width: 150px;">
                                    <?php
                                    $raised = $request['amount_raised'];
                                    $requested = $request['amount_requested'];
                                    $progress_percent = 0;
                                    if ($requested > 0) {
                                        $progress_percent = min(100, round(($raised / $requested) * 100));
                                    }
                                    ?>
                                    <div style="font-weight: 600; color: #28a745; font-size: 1.1em;">$<?php echo number_format($raised, 2); ?></div>
                                    <div style="font-size: 0.85em; color: #666; margin-top: 4px;">(<?php echo $progress_percent; ?>% Raised)</div>
                                    
                                    <?php if ($request['status'] == 'Needs Funding' || $request['status'] == 'Funded - Pending Release' || $request['status'] == 'Completed'): ?>
                                        <div style="width: 100%; background-color: #e9ecef; border-radius: 10px; overflow: hidden; height: 8px; margin-top: 8px;">
                                            <div style="width: <?php echo $progress_percent; ?>%; height: 100%; background: linear-gradient(135deg, #28a745, #20c997); transition: width 0.5s ease;"></div>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb; color: #4b5563;"><?php echo date('M j, Y', strtotime($request['date_submitted'])); ?></td>
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb; color: #4b5563;"><?php echo date('M j, Y', strtotime($request['funding_deadline'])); ?></td>
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb;">
                                    <?php if ($request['appointment_status']): ?>
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <?php if ($request['appointment_status'] == 'scheduled'): ?>
                                                <i class="fas fa-calendar-check" style="color: #28a745;"></i>
                                                <div>
                                                    <div style="font-weight: 600; color: #28a745;">Scheduled</div>
                                                    <div style="font-size: 0.8rem; color: #6c757d;">
                                                        <?php echo date('M j, Y g:i A', strtotime($request['appointment_date'])); ?>
                                                    </div>
                                                    <?php if ($request['appointment_notes']): ?>
                                                        <div style="font-size: 0.7rem; color: #6c757d; margin-top: 2px;">
                                                            <i class="fas fa-info-circle"></i> <?php echo htmlspecialchars(substr($request['appointment_notes'], 0, 30) . (strlen($request['appointment_notes']) > 30 ? '...' : '')); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php elseif ($request['appointment_status'] == 'completed'): ?>
                                                <i class="fas fa-check-circle" style="color: #17a2b8;"></i>
                                                <span style="color: #17a2b8; font-weight: 600;">Completed</span>
                                            <?php elseif ($request['appointment_status'] == 'cancelled'): ?>
                                                <i class="fas fa-times-circle" style="color: #dc3545;"></i>
                                                <span style="color: #dc3545; font-weight: 600;">Cancelled</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span style="color: #6c757d; font-size: 0.9rem;">Not scheduled</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb;">
                                    <?php 
                                    $status_class = strtolower(preg_replace('/[\s_]+/', '-', $request['status']));
                                    ?>
                                    <span style="display: inline-block; padding: 6px 12px; border-radius: 15px; font-weight: 600; font-size: 0.8em; text-transform: uppercase; letter-spacing: 0.5px; 
                                        <?php 
                                        switch($request['status']) {
                                            case 'Pending Review':
                                                echo 'background-color: #fef3c7; color: #92400e;';
                                                break;
                                            case 'Called for Appointment':
                                                echo 'background-color: #d1ecf1; color: #0c5460;';
                                                break;
                                            case 'Ready for Final Decision':
                                                echo 'background-color: #ffead6; color: #d97706;';
                                                break;
                                            case 'Needs Funding':
                                                echo 'background-color: #dbeafe; color: #1d4ed8;';
                                                break;
                                            case 'Funded - Pending Release':
                                                echo 'background-color: #d1fae5; color: #065f46;';
                                                break;
                                            case 'Completed':
                                                echo 'background-color: #e5e7eb; color: #374151;';
                                                break;
                                            case 'Rejected':
                                                echo 'background-color: #fee2e2; color: #991b1b;';
                                                break;
                                            default:
                                                echo 'background-color: #f3f4f6; color: #6b7280;';
                                        }
                                        ?>">
                                        <?php echo htmlspecialchars($request['status']); ?>
                                    </span>
                                    
                                    <?php if ($request['status'] == 'Rejected' && !empty($request['admin_notes'])): ?>
                                        <button onclick="alert('Admin Rejection Reason:\n\n<?php echo htmlspecialchars(addslashes($request['admin_notes'])); ?>')" 
                                                style="display: block; margin-top: 8px; padding: 5px 12px; border: none; border-radius: 6px; cursor: pointer; background: #dc3545; color: white; font-size: 0.8em; font-weight: 600; transition: all 0.2s ease;">
                                            <i class="fas fa-info-circle"></i> View Note
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php 
        $scheduled_appointments = array_filter($requests, function($req) {
            return $req['appointment_status'] == 'scheduled';
        });
        ?>
        
        <?php if (!empty($scheduled_appointments)): ?>
        <div style="background: white; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); padding: 25px; margin-top: 30px; border: 1px solid rgba(0,0,0,0.05);">
            <h3 style="color: #1a1a2e; font-weight: 700; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-calendar-alt" style="color: #7289da;"></i> Upcoming Appointments
            </h3>
            
            <div style="display: grid; gap: 15px;">
                <?php foreach ($scheduled_appointments as $appointment): ?>
                    <div style="background: #e7f3ff; padding: 20px; border-radius: 12px; border-left: 4px solid #007bff;">
                        <div style="display: flex; justify-content: between; align-items: start; margin-bottom: 10px;">
                            <div>
                                <h4 style="margin: 0; color: #0056b3; font-size: 1.1rem;"><?php echo htmlspecialchars($appointment['request_title']); ?></h4>
                                <p style="margin: 5px 0 0 0; color: #0066cc; font-weight: 600;">
                                    <i class="fas fa-clock"></i> <?php echo date('F j, Y g:i A', strtotime($appointment['appointment_date'])); ?>
                                </p>
                            </div>
                            <span style="background: #007bff; color: white; padding: 4px 12px; border-radius: 15px; font-size: 0.8rem; font-weight: 600;">
                                Scheduled
                            </span>
                        </div>
                        
                        <?php if ($appointment['appointment_notes']): ?>
                            <div style="background: white; padding: 12px; border-radius: 8px; margin-top: 10px;">
                                <strong style="color: #495057;">Admin Notes:</strong>
                                <p style="margin: 8px 0 0 0; color: #6c757d; font-size: 0.9rem;"><?php echo htmlspecialchars($appointment['appointment_notes']); ?></p>
                            </div>
                        <?php endif; ?>
                        
                        <div style="display: flex; gap: 10px; margin-top: 15px;">
                            <button onclick="addToCalendar('<?php echo $appointment['appointment_date']; ?>', '<?php echo htmlspecialchars($appointment['request_title']); ?>')" 
                                    style="display: inline-flex; align-items: center; gap: 5px; padding: 8px 15px; border: none; border-radius: 6px; background: #28a745; color: white; cursor: pointer; font-size: 0.9rem;">
                                <i class="fas fa-calendar-plus"></i> Add to Calendar
                            </button>
                            <button onclick="setReminder('<?php echo $appointment['appointment_date']; ?>')" 
                                    style="display: inline-flex; align-items: center; gap: 5px; padding: 8px 15px; border: none; border-radius: 6px; background: #ffc107; color: black; cursor: pointer; font-size: 0.9rem;">
                                <i class="fas fa-bell"></i> Set Reminder
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
// Calendar and reminder functions
function addToCalendar(appointmentDate, requestTitle) {
    const date = new Date(appointmentDate);
    const formattedDate = date.toLocaleString();
    
    alert(`Add to Calendar:\n\nAppointment for: ${requestTitle}\nDate: ${formattedDate}\n\nIn a real implementation, this would open your calendar app.`);
}

function setReminder(appointmentDate) {
    const appointmentTime = new Date(appointmentDate);
    const now = new Date();
    const timeDiff = appointmentTime - now;
    
    if (timeDiff > 0 && 'Notification' in window && Notification.permission === 'granted') {
        setTimeout(() => {
            new Notification('CampusCare Appointment Reminder', {
                body: 'You have an appointment in 1 hour!',
                icon: '/favicon.ico'
            });
        }, timeDiff - (60 * 60 * 1000));
        
        alert('Reminder set! You will be notified 1 hour before your appointment.');
    } else if ('Notification' in window && Notification.permission !== 'denied') {
        Notification.requestPermission().then(permission => {
            if (permission === 'granted') {
                alert('Reminder set! You will be notified before your appointment.');
            }
        });
    } else {
        alert('Please enable notifications to set reminders.');
    }
}

// Request notification permission on page load
document.addEventListener('DOMContentLoaded', function() {
    if ('Notification' in window && Notification.permission === 'default') {
        Notification.requestPermission();
    }
});

// Auto-hide alerts after 5 seconds
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        alert.style.transition = 'opacity 0.5s ease';
        alert.style.opacity = '0';
        setTimeout(() => alert.remove(), 500);
    });
}, 5000);
</script>

<style>
/* --- ADDED NAV BAR CSS TO PREVENT BREAKAGE --- */
.nav-menu li a:hover,
.nav-menu li a.active {
    background: linear-gradient(135deg, #7289da, #5b6fb8);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(114, 137, 218, 0.3);
}
/* ------------------------------------------- */
    /* Hover effects for navigation */
    .nav-menu li a:hover:not(.active) {
        background: linear-gradient(135deg, #7289da, #5b6fb8);
        color: white;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(114, 137, 218, 0.3);
    }
    
    /* Button hover effects */
    a:hover, button:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        text-decoration: none;
    }
    
    /* Table row hover effects */
    tbody tr:hover {
        background-color: #f9fafb !important;
    }
    
    /* Table responsive design */
    .table-container {
        overflow-x: auto;
        width: 100%;
    }
    
    /* Responsive design */
    @media (max-width: 768px) {
        .nav-container {
            flex-direction: column;
            gap: 15px;
        }
        
        .nav-menu {
            flex-wrap: wrap;
            justify-content: center;
        }
        
        .stats-grid {
            grid-template-columns: 1fr 1fr;
        }
        
        table {
            display: block;
            overflow-x: auto;
            white-space: nowrap;
        }
        
        .appointment-actions {
            flex-direction: column;
        }
    }
    
    @media (max-width: 480px) {
        .stats-grid {
            grid-template-columns: 1fr;
        }
        
        .nav-menu li a {
            padding: 10px 15px;
            font-size: 0.9rem;
        }
    }
</style>

</body>
</html>