<?php
session_start();
include 'db_connect.php'; 

// 1. Authentication Check
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$user_name = $_SESSION['user'];
$user_role = $_SESSION['user_type'];
$error = "";
$donations = [];
$total_donated = 0;
$total_donations_count = 0;
$requests_supported = 0;

// 2. Fetch User ID (for any logged-in user, though this page is for donors)
$user_id = null;
$stmt_user = $conn->prepare("SELECT user_id, full_name FROM tb_users_v2 WHERE username = ?");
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

// 3. Fetch Donation History & Statistics (if user ID is valid)
if ($user_id) {
    $sql = "
        SELECT 
            t.transaction_id,
            t.amount,
            t.transaction_date,
            t.admin_verified,
            r.request_title,
            r.request_id
        FROM 
            tb_transactions_v2 t
        JOIN 
            tb_requests_v2 r ON t.request_id = r.request_id
        WHERE 
            t.source_user_id = ? 
            AND t.transaction_type = 'Donation'
        ORDER BY 
            t.transaction_date DESC
    ";
    
    $stmt_history = $conn->prepare($sql);
    if ($stmt_history) {
        $stmt_history->bind_param("i", $user_id);
        $stmt_history->execute();
        $result_history = $stmt_history->get_result();
        
        $supported_ids = [];
        while ($row = $result_history->fetch_assoc()) {
            $donations[] = $row;
            
            // Calculate stats only from verified transactions
            if ($row['admin_verified'] == 1) {
                $total_donated += $row['amount'];
                $total_donations_count++;
                $supported_ids[$row['request_id']] = true; // Use request_id to count unique requests
            }
        }
        $requests_supported = count($supported_ids);
        $stmt_history->close();
    } else {
        $error = "Failed to retrieve your donation history: " . $conn->error;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Donation History - CampusCare</title>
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
            <?php if ($user_role == 'student'): ?>
                <li><a href="request_aid.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-plus-circle"></i> Request Aid</a></li>
                <li><a href="my_requests.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-list"></i> My Requests</a></li>
            <?php elseif ($user_role == 'donor'): ?>
                <li><a href="view_requests.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-search"></i> Browse Requests</a></li>
                <li><a href="donation_history.php" style="display: flex; align-items: center; gap: 8px; color: white; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease; background: linear-gradient(135deg, #7289da, #5b6fb8); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(114, 137, 218, 0.3);"><i class="fas fa-history"></i> Donation History</a></li>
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
        <h1 style="font-size: 2.2rem; margin-bottom: 10px; font-weight: 700;">My Donation History</h1>
        <p style="opacity: 0.9; font-size: 1.1rem;">Hello <?php echo htmlspecialchars($full_name ?? 'Donor'); ?>! Thank you for your support. Here is a record of your contributions.</p>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;">
        <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #43b581;">
            <div style="width: 50px; height: 50px; background: rgba(67, 181, 129, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                <i class="fas fa-dollar-sign" style="font-size: 1.5rem; color: #43b581;"></i>
            </div>
            <h3 style="font-size: 2rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;">$<?php echo number_format($total_donated, 2); ?></h3>
            <p style="color: #666; margin: 0;">Total Donated</p>
        </div>

        <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #7289da;">
            <div style="width: 50px; height: 50px; background: rgba(114, 137, 218, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                <i class="fas fa-hand-holding-heart" style="font-size: 1.5rem; color: #7289da;"></i>
            </div>
            <h3 style="font-size: 2rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;"><?php echo $total_donations_count; ?></h3>
            <p style="color: #666; margin: 0;">Total Donations</p>
        </div>

        <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #ffc107;">
            <div style="width: 50px; height: 50px; background: rgba(255, 193, 7, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                <i class="fas fa-bullseye" style="font-size: 1.5rem; color: #ffc107;"></i>
            </div>
            <h3 style="font-size: 2rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;"><?php echo $requests_supported; ?></h3>
            <p style="color: #666; margin: 0;">Campaigns Supported</p>
        </div>
    </div>

    <?php if (!empty($error)): ?>
        <div style="padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; display: flex; align-items: center; font-size: 0.95rem; background-color: #ff55551a; color: #ff5555; border: 1px solid #ff5555;">
            <i class="fa-solid fa-exclamation-triangle" style="margin-right: 10px; font-size: 1.2rem;"></i> <?php echo $error; ?>
        </div>
    <?php endif; ?>

    <?php if (empty($donations) && empty($error)): ?>
        <div style="background: white; padding: 60px 40px; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); text-align: center; border: 1px solid rgba(0,0,0,0.05);">
            <div style="width: 80px; height: 80px; background: linear-gradient(135deg, #10b981, #059669); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 25px;">
                <i class="fa-solid fa-folder-open" style="font-size: 2.5rem; color: white;"></i>
            </div>
            <h2 style="color: #1a1a2e; font-weight: 700; margin-bottom: 15px; font-size: 1.8rem;">No Donations Found</h2>
            <p style="color: #666; margin-bottom: 30px; font-size: 1.1rem;">You haven't made any donations yet. Browse active campaigns to make your first contribution!</p>
            <a href="view_requests.php" style="display: inline-flex; align-items: center; justify-content: center; gap: 10px; padding: 15px 30px; border-radius: 12px; cursor: pointer; font-size: 1.1rem; font-weight: 600; text-align: center; border: none; transition: all 0.3s ease; text-decoration: none; background: linear-gradient(135deg, #7289da, #5b6fb8); color: white;">
                <i class="fas fa-search"></i> Browse Campaigns
            </a>
        </div>
    <?php elseif (!empty($donations)): ?>
        <div style="background: white; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); overflow: hidden; border: 1px solid rgba(0,0,0,0.05);">
            <div style="padding: 25px 30px; border-bottom: 1px solid #e5e7eb; background: #f9fafb;">
                <h2 style="color: #1a1a2e; font-weight: 700; margin: 0; font-size: 1.5rem; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-receipt"></i> Transaction History
                </h2>
            </div>
            
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; min-width: 600px;">
                    <thead>
                        <tr style="background-color: #f9fafb;">
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Transaction ID</th>
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Date</th>
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Supported Campaign</th>
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Amount</th>
                            <th style="padding: 18px 20px; text-align: left; color: #374151; font-weight: 600; text-transform: uppercase; font-size: 0.85em; letter-spacing: 0.5px; border-bottom: 1px solid #e5e7eb;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($donations as $donation): ?>
                            <tr style="transition: background-color 0.3s ease;">
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb; color: #4b5563; font-weight: 600;">#<?php echo htmlspecialchars($donation['transaction_id']); ?></td>
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb; color: #4b5563;"><?php echo date('M j, Y g:i A', strtotime($donation['transaction_date'])); ?></td>
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb; color: #4b5563;"><?php echo htmlspecialchars($donation['request_title']); ?></td>
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb; color: #28a745; font-weight: 700; font-size: 1.1rem;">$<?php echo number_format($donation['amount'], 2); ?></td>
                                <td style="padding: 18px 20px; border-bottom: 1px solid #e5e7eb;">
                                    <?php if ($donation['admin_verified'] == 1): ?>
                                        <span style="display: inline-block; padding: 6px 12px; border-radius: 15px; font-weight: 600; font-size: 0.8em; text-transform: uppercase; letter-spacing: 0.5px; background-color: #d1fae5; color: #065f46;">
                                            <i class="fas fa-check-circle"></i> Verified
                                        </span>
                                    <?php else: ?>
                                        <span style="display: inline-block; padding: 6px 12px; border-radius: 15px; font-weight: 600; font-size: 0.8em; text-transform: uppercase; letter-spacing: 0.5px; background-color: #fef3c7; color: #92400e;">
                                            <i class="fas fa-clock"></i> Pending
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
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
            grid-template-columns: 1fr;
        }
    }
</style>

</body>
</html>