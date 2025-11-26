<?php
session_start();
// IMPORTANT: Assuming 'db_connect.php' exists and provides $conn
// Include the database connection file
include 'db_connect.php'; 

// Redirect non-students or unauthenticated users to home
if (!isset($_SESSION['user']) || $_SESSION['user_type'] !== 'student') {
    header("Location: home.php");
    exit();
}

$user_name = $_SESSION['user'];
$user_role = $_SESSION['user_type'];
$success = "";
$error = "";
$hasPendingRequest = false;
$pendingRequestDetails = null;

// --- 1. Fetch User ID and Categories (PHP Setup) ---

// Fetch the current student's user_id based on the session username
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

if (!$user_id) {
    // Critical failure: user session is invalid or user record is missing.
    $error = "User verification failed. Please try logging in again.";
}

// Check if user has any pending requests
if ($user_id) {
    $stmt_pending = $conn->prepare("SELECT request_id, request_title, status, date_submitted FROM tb_requests_v2 WHERE student_user_id = ? AND status IN ('Pending Review', 'Under Review', 'Partially Funded', 'Needs Funding') ORDER BY date_submitted DESC LIMIT 1");
    if ($stmt_pending) {
        $stmt_pending->bind_param("i", $user_id);
        $stmt_pending->execute();
        $result_pending = $stmt_pending->get_result();
        if ($result_pending->num_rows > 0) {
            $hasPendingRequest = true;
            $pendingRequestDetails = $result_pending->fetch_assoc();
        }
        $stmt_pending->close();
    }
}

// Fetch aid categories for the dropdown
$categories = [];
if (!$hasPendingRequest) {
    $stmt_cat = $conn->prepare("SELECT category_id, category_name FROM tb_categories_v2 ORDER BY category_name");
    if ($stmt_cat) {
        $stmt_cat->execute();
        $result_cat = $stmt_cat->get_result();
        while ($row = $result_cat->fetch_assoc()) {
            $categories[] = $row;
        }
        $stmt_cat->close();
    } else {
        $error = "Error fetching categories: " . $conn->error;
    }
}

// --- 2. Handle Form Submission (triggered by the hidden finalSubmissionForm) ---

if (isset($_POST['final_submit']) && !$error && $user_id && !$hasPendingRequest) {
    // Collect and sanitize inputs from the hidden form
    $category_id = intval($_POST['category_id']);
    $title = trim($_POST['request_title']);
    $description = trim($_POST['request_description']);
    $amount_requested = floatval($_POST['amount_requested']);
    
    // Date fields (These must exist in the database!)
    $student_need_date = trim($_POST['student_need_date']); 
    $funding_deadline = trim($_POST['funding_deadline']); 
    
    $status = 'Pending Review'; // Default status

    // Final server-side validation check
    if (empty($title) || empty($description) || $amount_requested <= 0 || empty($student_need_date) || empty($funding_deadline)) {
        $error = "Server validation failed: Missing required fields.";
    } 
    // Server-side check for date logic
    else if (strtotime($funding_deadline) > strtotime($student_need_date)) {
        $error = "Server validation failed: The Funding Deadline cannot be after the Funds Needed Date.";
    }

    if (!$error) {
        // SQL Query matching the FINAL tb_requests_v2 schema
        // This query expects 'student_need_date' and 'funding_deadline' columns to be present.
        $sql = "INSERT INTO tb_requests_v2 (student_user_id, category_id, request_title, request_description, amount_requested, student_need_date, funding_deadline, status, date_submitted) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";
        
        $stmt = $conn->prepare($sql);
        
        if ($stmt) {
            // Binding 8 parameters: iissdsss
            $stmt->bind_param("iissdsss", 
                $user_id, 
                $category_id, 
                $title, 
                $description, 
                $amount_requested, 
                $student_need_date, 
                $funding_deadline, 
                $status
            );
            
            if ($stmt->execute()) {
                // Success: Redirect to a status page
                $_SESSION['last_request_title'] = $title;
                header("Location: request_status.php");
                exit();
            } else {
                $error = "Database execution failed: " . $stmt->error;
            }
            $stmt->close();
        } else {
            // Error handling for prepare failure
            $error = "Failed to prepare request: " . $conn->error . ". Query tried: " . $sql;
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Request Aid - CampusCare</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body style="font-family: 'Poppins', sans-serif; background-color: #f8f8f8; color: #333333; min-height: 100vh; margin: 0; padding: 0;">

<nav style="background-color: #ffffff; padding: 15px 0; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);">
    <div style="max-width: 1200px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; padding: 0 20px;">
        <div style="display: flex; align-items: center; gap: 10px; font-size: 1.5rem; font-weight: 700; color: #7289da;">
            <i class="fas fa-hand-holding-heart"></i>
            <span>CampusCare</span>
        </div>
        <ul style="display: flex; list-style: none; gap: 5px; margin: 0; padding: 0;">
            <li><a href="home.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-home"></i> Dashboard</a></li>
            <li><a href="request_aid.php" style="display: flex; align-items: center; gap: 8px; color: white; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease; background: linear-gradient(135deg, #7289da, #5b6fb8); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(114, 137, 218, 0.3);"><i class="fas fa-plus-circle"></i> Request Aid</a></li>
            <li><a href="my_requests.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-list"></i> My Requests</a></li>
            <li><a href="profile.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-user"></i> Profile</a></li>
            <li><a href="logout.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
        </ul>
    </div>
</nav>

<div style="max-width: 1200px; margin: 40px auto; padding: 0 20px;">
    <div style="display: flex; justify-content: center; align-items: flex-start;">
        <div style="background: #ffffff; padding: 40px; border-radius: 12px; box-shadow: 0 5px 15px rgba(0, 0, 0, 0.15); width: 100%; max-width: 600px;">
            <h2 style="text-align: center; margin-bottom: 5px; color: #1a1a2e; font-weight: 700; font-size: 1.8rem;">Financial Aid Request</h2>
            <p style="text-align: center; color: #666666; margin-bottom: 25px; font-size: 0.9rem;">Please fill out the form carefully. Your request will be reviewed by the administration and donors.</p>

            <!-- PHP Error Display -->
            <?php if (!empty($success)): ?>
                <div style="padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; display: flex; align-items: center; font-size: 0.95rem; background-color: #43b5811a; color: #43b581; border: 1px solid #43b581;">
                    <i class="fa-solid fa-check-circle" style="margin-right: 10px; font-size: 1.2rem;"></i> <?php echo $success; ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($error)): ?>
                <div style="padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; display: flex; align-items: center; font-size: 0.95rem; background-color: #ff55551a; color: #ff5555; border: 1px solid #ff5555;">
                    <i class="fa-solid fa-exclamation-triangle" style="margin-right: 10px; font-size: 1.2rem;"></i> <?php echo $error; ?>
                </div>
            <?php endif; ?>
            
            <!-- JavaScript Error Placeholder -->
            <div style="padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; display: none; align-items: center; font-size: 0.95rem; background-color: #ff55551a; color: #ff5555; border: 1px solid #ff5555;" id="js-error-alert">
                <i class="fa-solid fa-exclamation-triangle" style="margin-right: 10px; font-size: 1.2rem;"></i> <span id="js-error-message"></span>
            </div>

            <?php if ($hasPendingRequest): ?>
                <!-- Show pending request message instead of form -->
                <div style="text-align: center;">
                    <div style="padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; display: flex; align-items: center; font-size: 0.95rem; background-color: #7289da1a; color: #7289da; border: 1px solid #7289da;">
                        <i class="fa-solid fa-info-circle" style="margin-right: 10px; font-size: 1.2rem;"></i> 
                        You already have a pending aid request.
                    </div>
                    
                    <div style="background: #f8fafc; padding: 20px; border-radius: 8px; margin: 20px 0; border: 1px solid #e2e8f0;">
                        <h3 style="color: #1a1a2e; margin-bottom: 15px; display: flex; align-items: center; justify-content: center; gap: 10px;"><i class="fa-solid fa-clock"></i> Existing Request Details</h3>
                        <div style="text-align: left;">
                            <p style="margin: 10px 0;"><strong>Request Title:</strong> <?php echo htmlspecialchars($pendingRequestDetails['request_title']); ?></p>
                            <p style="margin: 10px 0;"><strong>Status:</strong> <span style="background: #3b82f6; color: white; padding: 4px 8px; border-radius: 4px; font-size: 0.8em;"><?php echo htmlspecialchars($pendingRequestDetails['status']); ?></span></p>
                            <p style="margin: 10px 0;"><strong>Submitted On:</strong> <?php echo date('F j, Y', strtotime($pendingRequestDetails['date_submitted'])); ?></p>
                        </div>
                        
                        <div style="display: flex; gap: 10px; margin-top: 20px;">
                            <button onclick="window.location.href='my_requests.php'" style="display: inline-block; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-size: 1rem; font-weight: 600; text-align: center; border: none; transition: transform 0.2s, box-shadow 0.2s; margin-top: 0; background-color: #bbbbbb; color: #333333; width: auto; flex: 1;">
                                <i class="fa-solid fa-list"></i> View My Requests
                            </button>
                            <button onclick="window.location.href='home.php'" style="display: inline-block; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-size: 1rem; font-weight: 600; text-align: center; border: none; transition: transform 0.2s, box-shadow 0.2s; margin-top: 0; background-color: #43b581; color: white; width: auto; flex: 1;">
                                <i class="fa-solid fa-home"></i> Return to Dashboard
                            </button>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <!-- Primary Form (Only show if no pending requests) -->
                <form id="aidRequestForm" onsubmit="return showConfirmationModal(event);">

                    <!-- Category Dropdown -->
                    <div style="margin-bottom: 20px;">
                        <label for="category_id" style="display: block; margin-bottom: 8px; font-weight: 600; color: #555555;"><i class="fa-solid fa-tag"></i> Aid Category</label>
                        <select id="category_id" name="category_id" required style="width: 100%; padding: 12px; border: 1px solid #cccccc; border-radius: 6px; background-color: #ffffff; color: #333333; font-size: 1rem;">
                            <option value="" disabled selected>Select a Category</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?php echo htmlspecialchars($category['category_id']); ?>">
                                    <?php echo htmlspecialchars($category['category_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Request Title -->
                    <div style="margin-bottom: 20px;">
                        <label for="request_title" style="display: block; margin-bottom: 8px; font-weight: 600; color: #555555;"><i class="fa-solid fa-pencil"></i> Request Title (Brief Summary)</label>
                        <input type="text" id="request_title" name="request_title" placeholder="e.g., Spring 2024 Textbook Costs" required maxlength="255" style="width: 100%; padding: 12px; border: 1px solid #cccccc; border-radius: 6px; background-color: #ffffff; color: #333333; font-size: 1rem;">
                    </div>

                    <!-- Request Description (Full Text) -->
                    <div style="margin-bottom: 20px;">
                        <label for="request_description" style="display: block; margin-bottom: 8px; font-weight: 600; color: #555555;"><i class="fa-solid fa-file-lines"></i> Detailed Description of Need</label>
                        <textarea id="request_description" name="request_description" rows="6" placeholder="Describe your situation, why this aid is needed, and how it will help you continue your studies." required style="width: 100%; padding: 12px; border: 1px solid #cccccc; border-radius: 6px; background-color: #ffffff; color: #333333; font-size: 1rem; resize: vertical;"></textarea>
                    </div>

                    <!-- Amount Requested -->
                    <div style="margin-bottom: 20px;">
                        <label for="amount_requested" style="display: block; margin-bottom: 8px; font-weight: 600; color: #555555;"><i class="fa-solid fa-dollar-sign"></i> Amount Requested ($)</label>
                        <input type="number" step="0.01" min="1" id="amount_requested" name="amount_requested" placeholder="e.g., 500.00" required style="width: 100%; padding: 12px; border: 1px solid #cccccc; border-radius: 6px; background-color: #ffffff; color: #333333; font-size: 1rem;">
                    </div>
                    
                    <div style="display: flex; gap: 20px; margin-bottom: 20px;">
                         <!-- Student Need Date -->
                        <div style="flex: 1;">
                            <label for="student_need_date" style="display: block; margin-bottom: 8px; font-weight: 600; color: #555555;"><i class="fa-solid fa-calendar-alt"></i> Funds Needed By (Student)</label>
                            <input type="date" id="student_need_date" name="student_need_date" required style="width: 100%; padding: 12px; border: 1px solid #cccccc; border-radius: 6px; background-color: #ffffff; color: #333333; font-size: 1rem;">
                            <p style="font-size: 0.8em; color: #666666; margin-top: 5px;">The final date you need the funds to be available.</p>
                        </div>

                        <!-- Funding Deadline -->
                        <div style="flex: 1;">
                            <label for="funding_deadline" style="display: block; margin-bottom: 8px; font-weight: 600; color: #555555;"><i class="fa-solid fa-bullseye"></i> Funding Deadline (Campaign End)</label>
                            <input type="date" id="funding_deadline" name="funding_deadline" required style="width: 100%; padding: 12px; border: 1px solid #cccccc; border-radius: 6px; background-color: #ffffff; color: #333333; font-size: 1rem;">
                            <p style="font-size: 0.8em; color: #666666; margin-top: 5px;">The date by which donations must be completed (must be before or same as needed date).</p>
                        </div>
                    </div>
                    
                    <button type="submit" style="display: inline-block; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-size: 1rem; font-weight: 600; text-align: center; border: none; transition: transform 0.2s, box-shadow 0.2s; margin-top: 15px; background-color: #7289da; color: white; width: 100%;">
                        <i class="fa-solid fa-paper-plane"></i> Submit Request
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Confirmation Modal Structure -->
<div id="confirmationModal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.7); padding-top: 60px;">
    <div style="background: #ffffff; margin: 5% auto; padding: 25px; border-radius: 12px; width: 90%; max-width: 500px; box-shadow: 0 8px 25px rgba(0,0,0,0.5); animation: fadeIn 0.3s ease-out;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 1px solid #eee; padding-bottom: 10px;">
            <h3 style="color: #1a1a2e; margin: 0; font-weight: 600;"><i class="fa-solid fa-circle-question"></i> Confirm Submission</h3>
            <span onclick="closeModal()" style="color: #aaa; float: right; font-size: 28px; font-weight: bold; cursor: pointer;">&times;</span>
        </div>
        <p>Please review the details below before submitting your official aid request:</p>
        
        <div style="background: #f0f0f0; padding: 15px; border-radius: 6px; margin: 20px 0; border: 1px dashed #cccccc;">
            <p style="margin: 8px 0; font-size: 0.95em;"><strong>Category:</strong> <span id="confirm-category"></span></p>
            <p style="margin: 8px 0; font-size: 0.95em;"><strong>Title:</strong> <span id="confirm-title"></span></p>
            <p style="margin: 8px 0; font-size: 0.95em;"><strong>Amount:</strong> <span id="confirm-amount"></span></p>
            <p style="margin: 8px 0; font-size: 0.95em;"><strong>Needed By (Student):</strong> <span id="confirm-student-need-date"></span></p>
            <p style="margin: 8px 0; font-size: 0.95em;"><strong>Funding Deadline:</strong> <span id="confirm-funding-deadline"></span></p>
            <p style="margin: 8px 0; font-size: 0.95em; border-left: 3px solid #10b981; padding-left: 10px; margin-top: 15px;"><strong>Description:</strong> <span id="confirm-description"></span></p>
        </div>
        
        <p style="color: #ef4444; margin-top: 20px; font-weight: 500; text-align: center;">Are you sure you want to submit this request for review?</p>
        
        <!-- Hidden form for final submission -->
        <form id="finalSubmissionForm" method="POST" style="display:none;">
            <input type="hidden" name="category_id" id="final-category-id">
            <input type="hidden" name="request_title" id="final-request-title">
            <input type="hidden" name="request_description" id="final-request-description">
            <input type="hidden" name="amount_requested" id="final-amount-requested">
            <input type="hidden" name="student_need_date" id="final-student-need-date">
            <input type="hidden" name="funding_deadline" id="final-funding-deadline">
            <input type="hidden" name="final_submit" value="1">
        </form>

        <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px;">
            <button onclick="closeModal()" style="display: inline-block; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-size: 1rem; font-weight: 600; text-align: center; border: none; transition: transform 0.2s, box-shadow 0.2s; margin-top: 0; background-color: #bbbbbb; color: #333333; width: auto;">Cancel</button>
            <button onclick="submitFinalRequest()" style="display: inline-block; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-size: 1rem; font-weight: 600; text-align: center; border: none; transition: transform 0.2s, box-shadow 0.2s; margin-top: 0; background-color: #43b581; color: white; width: auto;">Confirm and Submit</button>
        </div>
    </div>
</div>

<!-- Pending Request Modal -->
<div id="pendingRequestModal" style="<?php echo $hasPendingRequest ? 'display: block;' : 'display: none;'; ?> position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.7); padding-top: 60px;">
    <div style="background: #ffffff; margin: 5% auto; padding: 25px; border-radius: 12px; width: 90%; max-width: 500px; box-shadow: 0 8px 25px rgba(0,0,0,0.5);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 1px solid #eee; padding-bottom: 10px;">
            <h3 style="color: #1a1a2e; margin: 0; font-weight: 600;"><i class="fa-solid fa-exclamation-triangle"></i> Existing Request Found</h3>
            <span onclick="closePendingModal()" style="color: #aaa; float: right; font-size: 28px; font-weight: bold; cursor: pointer;">&times;</span>
        </div>
        
        <div>
            <div style="padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; display: flex; align-items: center; font-size: 0.95rem; background-color: #7289da1a; color: #7289da; border: 1px solid #7289da;">
                <i class="fa-solid fa-info-circle" style="margin-right: 10px; font-size: 1.2rem;"></i> 
                You already have a pending aid request that needs to be processed first.
            </div>
            
            <div style="background: #f8fafc; padding: 15px; border-radius: 8px; margin: 15px 0;">
                <p style="margin: 8px 0;"><strong>Request Title:</strong> <?php echo $hasPendingRequest ? htmlspecialchars($pendingRequestDetails['request_title']) : ''; ?></p>
                <p style="margin: 8px 0;"><strong>Current Status:</strong> <span style="background: #3b82f6; color: white; padding: 4px 8px; border-radius: 4px; font-size: 0.8em;"><?php echo $hasPendingRequest ? htmlspecialchars($pendingRequestDetails['status']) : ''; ?></span></p>
                <p style="margin: 8px 0;"><strong>Submitted On:</strong> <?php echo $hasPendingRequest ? date('F j, Y', strtotime($pendingRequestDetails['date_submitted'])) : ''; ?></p>
            </div>
            
            <p style="color: #ef4444; margin-top: 20px; font-weight: 500; text-align: center;">Please wait for your current request to be processed before submitting a new one.</p>
            
            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px;">
                <button onclick="closePendingModal()" style="display: inline-block; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-size: 1rem; font-weight: 600; text-align: center; border: none; transition: transform 0.2s, box-shadow 0.2s; margin-top: 0; background-color: #bbbbbb; color: #333333; width: auto;">Close</button>
                <button onclick="window.location.href='my_requests.php'" style="display: inline-block; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-size: 1rem; font-weight: 600; text-align: center; border: none; transition: transform 0.2s, box-shadow 0.2s; margin-top: 0; background-color: #43b581; color: white; width: auto;">
                    <i class="fa-solid fa-list"></i> View My Requests
                </button>
            </div>
        </div>
    </div>
</div>

<style>
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(-20px); }
        to { opacity: 1; transform: translateY(0); }
    }
    
    /* Hover effects for navigation */
    .nav-menu li a:hover:not(.active) {
        background-color: #eeeeee;
        color: #333333;
    }
    
    /* Button hover effects */
    button:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
    }
    
    /* Input focus effects */
    input:focus, select:focus, textarea:focus {
        border-color: #7289da !important;
        box-shadow: 0 0 5px rgba(114, 137, 218, 0.5) !important;
        outline: none;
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
        
        .date-group-container {
            flex-direction: column;
            gap: 0;
        }
        
        .action-buttons {
            flex-direction: column;
        }
    }
</style>

<script>
    // --- Modal Functions and Debugging ---

    const modal = document.getElementById('confirmationModal');
    const pendingModal = document.getElementById('pendingRequestModal');
    const form = document.getElementById('aidRequestForm');
    const finalForm = document.getElementById('finalSubmissionForm');
    const jsErrorAlert = document.getElementById('js-error-alert');
    const jsErrorMessage = document.getElementById('js-error-message');

    // Function to show JS errors in the designated alert box and console
    function showJsError(message, errorObject) {
        console.error("Client-side Error:", message, errorObject);
        jsErrorMessage.innerHTML = message;
        jsErrorAlert.style.display = 'flex';
    }

    // Function to hide JS errors
    function hideJsError() {
        jsErrorAlert.style.display = 'none';
        jsErrorMessage.textContent = '';
    }

    function showConfirmationModal(event) {
        console.log("Submit button clicked. Starting showConfirmationModal...");
        event.preventDefault(); // Prevent default HTML form submission
        hideJsError(); // Clear any previous errors

        try {
            // 1. Check form validity using built-in browser API
            if (!form.checkValidity()) {
                console.warn("Form validation failed. Browser should show native errors.");
                form.reportValidity();
                return false;
            }
            console.log("Form is valid.");

            // Get values from the main form
            const categorySelect = document.getElementById('category_id');
            const categoryText = categorySelect.options[categorySelect.selectedIndex].text; 
            const categoryValue = categorySelect.value;

            const title = document.getElementById('request_title').value;
            const description = document.getElementById('request_description').value;
            
            const amountValue = document.getElementById('amount_requested').value;
            const amount = parseFloat(amountValue).toFixed(2);
            
            // DATE FIELDS
            const studentNeedDate = document.getElementById('student_need_date').value;
            const fundingDeadline = document.getElementById('funding_deadline').value;

            // 2. Custom date logic check
            const needDate = new Date(studentNeedDate).getTime();
            const deadlineDate = new Date(fundingDeadline).getTime();

            // Check if dates are valid and if deadline is after need date
            if (isNaN(needDate) || isNaN(deadlineDate)) {
                 showJsError("One or both dates are invalid. Please check the date formats.");
                 return false;
            }
            if (deadlineDate > needDate) {
                 showJsError("The **Funding Deadline** cannot be after the **Funds Needed By** date.", null);
                 return false;
            }
            console.log("Date logic passed.");

            // --- All checks passed: Populate and show modal ---

            // Populate modal with review data
            document.getElementById('confirm-category').textContent = categoryText;
            document.getElementById('confirm-title').textContent = title;
            document.getElementById('confirm-amount').textContent = `$${amount}`;
            document.getElementById('confirm-student-need-date').textContent = studentNeedDate; 
            document.getElementById('confirm-funding-deadline').textContent = fundingDeadline; 
            document.getElementById('confirm-description').textContent = description.substring(0, 150) + (description.length > 150 ? '...' : '');

            // Transfer data to the hidden form fields for final submission
            document.getElementById('final-category-id').value = categoryValue;
            document.getElementById('final-request-title').value = title;
            document.getElementById('final-request-description').value = description;
            document.getElementById('final-amount-requested').value = amountValue; 
            document.getElementById('final-student-need-date').value = studentNeedDate; 
            document.getElementById('final-funding-deadline').value = fundingDeadline; 

            // Display the modal
            modal.style.display = 'block';
            console.log("Modal display set to 'block'.");
            return false; // Prevent page navigation
        
        } catch (e) {
            // CATCH ANY UNEXPECTED JS ERRORS
            showJsError("An unexpected script error occurred. Check the console for details: " + e.message, e);
            return false;
        }
    }

    function closeModal() {
        modal.style.display = 'none';
        hideJsError();
    }

    function closePendingModal() {
        if (pendingModal) {
            pendingModal.style.display = 'none';
        }
    }

    function submitFinalRequest() {
        console.log("Final confirmation button clicked. Submitting hidden form...");
        // Trigger the hidden form submission which POSTs to the server
        finalForm.submit();
    }

    // Close the modal if the user clicks outside of it
    window.onclick = function(event) {
        if (event.target == modal) {
            closeModal();
        }
        if (event.target == pendingModal) {
            closePendingModal();
        }
    }
</script>

</body>
</html>