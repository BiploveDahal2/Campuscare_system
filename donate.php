<?php
session_start();
include 'db_connect.php'; 

// 1. Authentication Check
if (!isset($_SESSION['user']) || $_SESSION['user_type'] == 'student') {
    // Only logged-in non-students (Donors/Admins) should be here
    header("Location: home.php");
    exit();
}

$user_name = $_SESSION['user'];
$error = "";
$request = null;
$request_id = isset($_GET['request_id']) ? intval($_GET['request_id']) : 0;
$donor_user_id = null;

// 2. Fetch Donor's User ID
$stmt_donor = $conn->prepare("SELECT user_id FROM tb_users_v2 WHERE username = ?");
if ($stmt_donor) {
    $stmt_donor->bind_param("s", $user_name);
    $stmt_donor->execute();
    $result_donor = $stmt_donor->get_result();
    if ($result_donor->num_rows === 1) {
        $donor_user_id = $result_donor->fetch_assoc()['user_id'];
    }
    $stmt_donor->close();
}

// 3. Fetch Request Details (for display and validation)
if ($request_id > 0) {
    $sql = "
        SELECT 
            r.request_title, 
            r.amount_requested, 
            c.category_name,
            (SELECT COALESCE(SUM(amount), 0) FROM tb_transactions_v2 WHERE request_id = r.request_id AND transaction_type = 'Donation' AND admin_verified = 1) as amount_raised
        FROM 
            tb_requests_v2 r
        JOIN 
            tb_categories_v2 c ON r.category_id = c.category_id
        WHERE 
            r.request_id = ? AND r.status = 'Needs Funding'
    ";
    $stmt_req = $conn->prepare($sql);
    $stmt_req->bind_param("i", $request_id);
    $stmt_req->execute();
    $result_req = $stmt_req->get_result();
    if ($result_req->num_rows === 1) {
        $request = $result_req->fetch_assoc();
        $request['amount_remaining'] = $request['amount_requested'] - $request['amount_raised'];
    }
    $stmt_req->close();
}

// Check if request is valid/active
if (!$request) {
    $error = "Invalid or inactive funding request ID. Please browse active campaigns.";
}


// 4. Handle Donation Submission (Form POST)
if (isset($_POST['submit_donation']) && !$error && $donor_user_id) {
    $donation_amount = floatval($_POST['donation_amount']);
    
    // Re-fetch remaining amount to prevent race condition issues in logic
    $current_amount_remaining = $request['amount_requested'] - $request['amount_raised'];
    
    if ($donation_amount <= 0) {
        $error = "Donation amount must be greater than zero.";
    } elseif ($donation_amount > $current_amount_remaining) {
        $error = "Donation amount exceeds the remaining required amount: $" . number_format($current_amount_remaining, 2);
    } else {
        // SIMULATE SUCCESSFUL TRANSACTION
        $transaction_type = 'Donation';
        $admin_verified = 1; // Auto-verified for simulation purposes
        // $payment_method removed
        
        $conn->begin_transaction();
        
        try {
            // --- FIX: Removed 'payment_method' from the SQL query ---
            $stmt_insert = $conn->prepare("INSERT INTO tb_transactions_v2 (source_user_id, request_id, amount, transaction_type, admin_verified, transaction_date) VALUES (?, ?, ?, ?, ?, NOW())");
            
            if ($stmt_insert) {
                // --- FIX: Removed $payment_method and corrected type string to "iidsi" ---
                // (i) $donor_user_id, (i) $request_id, (d) $donation_amount, (s) $transaction_type, (i) $admin_verified
                $stmt_insert->bind_param("iidsi", 
                    $donor_user_id, 
                    $request_id, 
                    $donation_amount, 
                    $transaction_type, 
                    $admin_verified
                );
                
                if (!$stmt_insert->execute()) {
                    throw new Exception("Transaction failed to record.");
                }
                $stmt_insert->close();
                
                // OPTIONAL: Update request status if fully funded (This is good practice)
                if ($donation_amount == $current_amount_remaining) {
                    $update_status_stmt = $conn->prepare("UPDATE tb_requests_v2 SET status = 'Funded - Pending Release' WHERE request_id = ?");
                    $update_status_stmt->bind_param("i", $request_id);
                    $update_status_stmt->execute();
                    $update_status_stmt->close();
                }
                
                $conn->commit();

                // Success: Redirect to confirmation page
                $_SESSION['last_donation_amount'] = $donation_amount;
                $_SESSION['last_request_title'] = $request['request_title'];
                header("Location: transaction_confirmation.php"); 
                exit();

            } else {
                throw new Exception("Database preparation error: " . $conn->error);
            }
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Donate - CampusCare</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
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
            <?php if ($_SESSION['user_type'] == 'student'): ?>
                <li><a href="request_aid.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-plus-circle"></i> Request Aid</a></li>
                <li><a href="my_requests.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-list"></i> My Requests</a></li>
            <?php elseif ($_SESSION['user_type'] == 'donor'): ?>
                <li><a href="view_requests.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-search"></i> Browse Requests</a></li>
                <li><a href="donation_history.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-history"></i> Donation History</a></li>
            <?php endif; ?>
            <li><a href="profile.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-user"></i> Profile</a></li>
            <li><a href="logout.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            
            <li style="margin-left: 20px;">
                <a href="view_requests.php" style="
                    display: flex; align-items: center; gap: 8px; 
                    padding: 10px 18px; 
                    border-radius: 8px; 
                    font-weight: 700; 
                    background: linear-gradient(135deg, #28a745, #20c997); 
                    color: white;
                    transition: all 0.3s ease;
                    transform: translateY(-2px); 
                    box-shadow: 0 4px 12px rgba(40, 167, 69, 0.3); 
                ">
                    <i class="fas fa-donate"></i> Donate Now
                </a>
            </li>
        </ul>
    </div>
</nav>

<div style="max-width: 1200px; margin: 40px auto; padding: 0 20px;">
    <div style="display: flex; justify-content: center; align-items: flex-start;">
        <div style="background: #ffffff; padding: 40px; border-radius: 12px; box-shadow: 0 5px 15px rgba(0, 0, 0, 0.15); width: 100%; max-width: 600px;">
            
            <h2 style="text-align: center; margin-bottom: 5px; color: #1a1a2e; font-weight: 700; font-size: 1.8rem;">
                <i class="fas fa-hand-holding-usd" style="color: #7289da;"></i> Make a Donation
            </h2>
            <p style="text-align: center; color: #666666; margin-bottom: 25px; font-size: 0.9rem;">
                Your support is highly valued and will directly impact a YSU student.
            </p>

            <?php if (!empty($error)): ?>
                <div style="padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; display: flex; align-items: center; font-size: 0.95rem; background-color: #ff55551a; color: #ff5555; border: 1px solid #ff5555;">
                    <i class="fa-solid fa-exclamation-triangle" style="margin-right: 10px; font-size: 1.2rem;"></i> <?php echo $error; ?>
                </div>
            <?php endif; ?>
            
            <?php if ($request): ?>
                
                <div style="background: #f0f4ff; padding: 20px; border-radius: 10px; margin-bottom: 25px; border-left: 5px solid #7289da;">
                    <h3 style="margin-top: 0; color: #1a1a2e; font-size: 1.3rem;">Supporting: <?php echo htmlspecialchars($request['request_title']); ?></h3>
                    <p style="margin: 5px 0 10px 0; color: #555;">Category: <strong><?php echo htmlspecialchars($request['category_name']); ?></strong></p>
                    <div style="display: flex; justify-content: space-between; font-weight: 600; font-size: 1rem;">
                        <span style="color: #28a745;">Goal: $<?php echo number_format($request['amount_requested'], 2); ?></span>
                        <span style="color: #dc3545;">Remaining: $<?php echo number_format($request['amount_remaining'], 2); ?></span>
                    </div>
                </div>

                <form method="POST" action="donate.php?request_id=<?php echo $request_id; ?>">
                    
                    <div style="margin-bottom: 20px;">
                        <label for="donation_amount" style="display: block; margin-bottom: 8px; font-weight: 600; color: #555555;">
                            <i class="fa-solid fa-dollar-sign"></i> Donation Amount ($)
                        </label>
                        <input type="number" step="0.01" min="1" max="<?php echo number_format($request['amount_remaining'], 2, '.', ''); ?>"
                               id="donation_amount" name="donation_amount" placeholder="e.g., 25.00" required 
                               style="width: 100%; padding: 12px; border: 1px solid #cccccc; border-radius: 6px; background-color: #ffffff; color: #333333; font-size: 1.1rem;">
                        <p style="font-size: 0.8em; color: #666666; margin-top: 5px;">
                            Maximum donation: $<?php echo number_format($request['amount_remaining'], 2); ?>
                        </p>
                    </div>

                    <div style="margin-bottom: 25px;">
                        <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #555555;">
                            <i class="fa-solid fa-credit-card"></i> Payment Method (Simulated)
                        </label>
                        <div style="padding: 12px; border: 1px solid #cccccc; border-radius: 6px; background-color: #f8f8f8; color: #333333; font-size: 1rem;">
                            Simulated Secure Gateway (Placeholder for Stripe/PayPal integration)
                        </div>
                    </div>
                    
                    <button type="submit" name="submit_donation" 
                            style="display: inline-flex; align-items: center; justify-content: center; gap: 10px; padding: 12px 25px; border-radius: 12px; cursor: pointer; font-size: 1rem; font-weight: 600; text-align: center; border: none; transition: all 0.3s ease; background: linear-gradient(135deg, #28a745, #20c997); color: white; width: 100%;">
                        <i class="fa-solid fa-check"></i> Complete Donation
                    </button>
                </form>

            <?php else: ?>
                 <div style="text-align: center; padding: 20px; color: #666;">
                    <i class="fas fa-exclamation-circle" style="font-size: 2.5rem; color: #ff5555; margin-bottom: 15px;"></i>
                    <p>Could not load the donation request details. Please return to the **Browse Requests** page.</p>
                    <a href="view_requests.php" style="display: inline-block; margin-top: 15px; padding: 10px 20px; border-radius: 8px; text-decoration: none; background: #7289da; color: white;">
                         <i class="fas fa-arrow-left"></i> Back to Requests
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
    .nav-menu li a:hover, .nav-menu li a:hover:not(.active) {
        background: linear-gradient(135deg, #7289da, #5b6fb8);
        color: white;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(114, 137, 218, 0.3);
    }
    button[type="submit"]:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(40, 167, 69, 0.4);
    }
</style>
</body>
</html>