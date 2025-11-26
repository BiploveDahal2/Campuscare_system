<?php
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

include 'db_connect.php';

$user_name = $_SESSION['user'];
$user_role = $_SESSION['user_type'];
$user_info = [];
$user_stats = [];
$success_message = "";
$error_message = "";

// Handle profile picture upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['profile_picture'])) {
    $upload_dir = "uploads/profiles/";
    
    // Create uploads directory if it doesn't exist
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
    $max_size = 2 * 1024 * 1024; // 2MB
    
    $file = $_FILES['profile_picture'];
    
    // Check for errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_message = "Error uploading file. Please try again.";
    } 
    // Check file type
    elseif (!in_array($file['type'], $allowed_types)) {
        $error_message = "Only JPG, PNG, and GIF files are allowed.";
    }
    // Check file size
    elseif ($file['size'] > $max_size) {
        $error_message = "File size must be less than 2MB.";
    }
    // Upload file
    else {
        $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $new_filename = "profile_" . $user_name . "_" . time() . "." . $file_extension;
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($file['tmp_name'], $upload_path)) {
            // Update database with new profile picture path
            $stmt = $conn->prepare("UPDATE tb_users_v2 SET profile_picture = ? WHERE username = ?");
            $stmt->bind_param("ss", $upload_path, $user_name);
            
            if ($stmt->execute()) {
                $success_message = "Profile picture updated successfully!";
            } else {
                $error_message = "Error updating profile in database.";
                // Remove uploaded file if database update fails
                unlink($upload_path);
            }
            $stmt->close();
        } else {
            $error_message = "Error saving file. Please try again.";
        }
    }
}

// Handle profile information update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    // Student-only field, check if it was submitted
    $major = isset($_POST['major']) ? trim($_POST['major']) : null;
    
    if (!empty($full_name) && !empty($email)) {
        // Only update major if the user is a student
        if ($user_role == 'student') {
            $stmt = $conn->prepare("UPDATE tb_users_v2 SET full_name = ?, email = ?, major = ? WHERE username = ?");
            $stmt->bind_param("ssss", $full_name, $email, $major, $user_name);
        } else {
            // Don't update major for donors
            $stmt = $conn->prepare("UPDATE tb_users_v2 SET full_name = ?, email = ? WHERE username = ?");
            $stmt->bind_param("sss", $full_name, $email, $user_name);
        }
        
        if ($stmt->execute()) {
            $success_message = "Profile updated successfully!";
        } else {
            $error_message = "Error updating profile: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error_message = "Full name and email are required.";
    }
}

// Fetch user information from database
$stmt = $conn->prepare("SELECT user_id, username, full_name, email, role, major, profile_picture, created_at FROM tb_users_v2 WHERE username = ?");
if ($stmt) {
    $stmt->bind_param("s", $user_name);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 1) {
        $user_info = $result->fetch_assoc();
    }
    $stmt->close();
}

// Fetch user statistics based on role
if ($user_info && $user_role == 'student') {
    // --- FIX 1: Corrected Student 'total_funded' query ---
    $stmt_stats = $conn->prepare("
        SELECT 
            COUNT(r.request_id) as total_requests,
            COUNT(CASE WHEN r.status IN ('Pending Review', 'Under Review', 'Partially Funded', 'Ready for Final Decision') THEN 1 END) as pending_requests,
            COUNT(CASE WHEN r.status = 'Completed' THEN 1 END) as completed_requests,
            COALESCE(SUM(r.amount_requested), 0) as total_requested,
            (
                SELECT COALESCE(SUM(t.amount), 0) 
                FROM tb_transactions_v2 t 
                WHERE t.request_id IN (SELECT r2.request_id FROM tb_requests_v2 r2 WHERE r2.student_user_id = ?)
                AND t.transaction_type = 'Donation' AND t.admin_verified = 1
            ) as total_funded
        FROM tb_requests_v2 r 
        WHERE r.student_user_id = ?
    ");
    // We bind the user_id twice for the main query and the subquery
    $stmt_stats->bind_param("ii", $user_info['user_id'], $user_info['user_id']);
    $stmt_stats->execute();
    $result_stats = $stmt_stats->get_result();
    if ($result_stats->num_rows === 1) {
        $user_stats = $result_stats->fetch_assoc();
    }
    $stmt_stats->close();
    
} elseif ($user_info && $user_role == 'donor') {
    // --- FIX 2: Corrected Donor query ambiguity ---
    $stmt_stats = $conn->prepare("SELECT 
        COUNT(*) as total_donations,
        COUNT(DISTINCT t.request_id) as supported_requests,
        COUNT(DISTINCT r.student_user_id) as students_supported,
        COALESCE(SUM(t.amount), 0) as total_donated
        FROM tb_transactions_v2 t 
        JOIN tb_requests_v2 r ON t.request_id = r.request_id 
        WHERE t.source_user_id = ? AND t.transaction_type = 'Donation' AND t.admin_verified = 1");
    $stmt_stats->bind_param("i", $user_info['user_id']);
    $stmt_stats->execute();
    $result_stats = $stmt_stats->get_result();
    if ($result_stats->num_rows === 1) {
        $user_stats = $result_stats->fetch_assoc();
    }
    $stmt_stats->close();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>My Profile - CampusCare</title>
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
                <li><a href="my_requests.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-list"></i> My Requests</a></li>
            <?php elseif ($user_role == 'donor'): ?>
                <li><a href="view_requests.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-search"></i> Browse Requests</a></li>
                <li><a href="donation_history.php" style="display: flex; align-items: center; gap: 8px; color: #555555; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease;"><i class="fas fa-history"></i> Donation History</a></li>
            <?php endif; ?>
            
            <li><a href="profile.php" class="active" style="display: flex; align-items: center; gap: 8px; color: white; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease; background: linear-gradient(135deg, #7289da, #5b6fb8); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(114, 137, 218, 0.3);"><i class="fas fa-user"></i> Profile</a></li>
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
    <?php if (!empty($success_message)): ?>
        <div style="padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; display: flex; align-items: center; font-size: 0.95rem; background-color: #43b5811a; color: #43b581; border: 1px solid #43b581;">
            <i class="fa-solid fa-check-circle" style="margin-right: 10px; font-size: 1.2rem;"></i> <?php echo $success_message; ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($error_message)): ?>
        <div style="padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; display: flex; align-items: center; font-size: 0.95rem; background-color: #ff55551a; color: #ff5555; border: 1px solid #ff5555;">
            <i class="fa-solid fa-exclamation-triangle" style="margin-right: 10px; font-size: 1.2rem;"></i> <?php echo $error_message; ?>
        </div>
    <?php endif; ?>

    <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 30px;">
        
        <div style="background: white; padding: 30px; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); text-align: center; border: 1px solid rgba(0,0,0,0.05);">
            <div style="position: relative; display: inline-block; margin-bottom: 20px;">
                <?php if (!empty($user_info['profile_picture']) && file_exists($user_info['profile_picture'])): ?>
                    <img src="<?php echo htmlspecialchars($user_info['profile_picture']); ?>" 
                         alt="Profile Picture" 
                         style="width: 120px; height: 120px; border-radius: 50%; object-fit: cover; border: 4px solid #7289da; box-shadow: 0 8px 20px rgba(114, 137, 218, 0.3);">
                <?php else: ?>
                    <div style="width: 120px; height: 120px; background: linear-gradient(135deg, #7289da, #5b6fb8); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto; box-shadow: 0 8px 20px rgba(114, 137, 218, 0.3);">
                        <i class="fas fa-user" style="font-size: 3rem; color: white;"></i>
                    </div>
                <?php endif; ?>
                
                <form id="pictureForm" method="POST" enctype="multipart/form-data" style="margin-top: 15px;">
                    <input type="file" id="profile_picture" name="profile_picture" accept="image/*" style="display: none;" onchange="document.getElementById('pictureForm').submit()">
                    <button type="button" onclick="document.getElementById('profile_picture').click()" style="display: inline-flex; align-items: center; justify-content: center; gap: 5px; padding: 8px 15px; border-radius: 8px; cursor: pointer; font-size: 0.9rem; font-weight: 600; border: none; background: #43b581; color: white; transition: all 0.3s ease;">
                        <i class="fas fa-camera"></i> Change Photo
                    </button>
                </form>
            </div>
            
            <h2 style="color: #1a1a2e; font-weight: 700; margin-bottom: 5px; font-size: 1.5rem;"><?php echo htmlspecialchars($user_info['full_name'] ?? 'User'); ?></h2>
            <p style="color: #666; margin-bottom: 20px; font-size: 1rem;">@<?php echo htmlspecialchars($user_info['username']); ?></p>
            
            <div style="background: linear-gradient(135deg, #7289da, #5b6fb8); color: white; padding: 8px 16px; border-radius: 20px; display: inline-block; font-weight: 600; font-size: 0.9rem; margin-bottom: 25px;">
                <i class="fas fa-shield-alt"></i> <?php echo ucfirst($user_info['role']); ?>
            </div>
            
            <div style="border-top: 1px solid #e2e8f0; padding-top: 20px;">
                <p style="color: #666; margin: 8px 0; display: flex; align-items: center; justify-content: center; gap: 8px;">
                    <i class="fas fa-envelope" style="color: #7289da;"></i>
                    <?php echo htmlspecialchars($user_info['email'] ?? 'Not provided'); ?>
                </p>
                <?php if (!empty($user_info['major'])): ?>
                <p style="color: #666; margin: 8px 0; display: flex; align-items: center; justify-content: center; gap: 8px;">
                    <i class="fas fa-graduation-cap" style="color: #7289da;"></i>
                    <?php echo htmlspecialchars($user_info['major']); ?>
                </p>
                <?php endif; ?>
                <p style="color: #666; margin: 8px 0; display: flex; align-items: center; justify-content: center; gap: 8px;">
                    <i class="fas fa-calendar-alt" style="color: #7289da;"></i>
                    Member since <?php echo date('M Y', strtotime($user_info['created_at'])); ?>
                </p>
            </div>
        </div>

        <div>
            <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; border-radius: 20px; margin-bottom: 30px; position: relative; overflow: hidden;">
                <h1 style="font-size: 2rem; margin-bottom: 10px; font-weight: 700;">Welcome back, <?php echo htmlspecialchars($user_info['full_name'] ?? 'User'); ?>! 👋</h1>
                <p style="opacity: 0.9; font-size: 1.1rem;">Manage your profile information and view your activity.</p>
            </div>

            <div style="background: white; padding: 30px; border-radius: 20px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); margin-bottom: 30px; border: 1px solid rgba(0,0,0,0.05);">
                <h2 style="color: #1a1a2e; font-weight: 700; margin-bottom: 20px; font-size: 1.5rem; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-edit"></i> Edit Profile Information
                </h2>
                
                <form method="POST">
                    <input type="hidden" name="update_profile" value="1">
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                        <div>
                            <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #555555;">Full Name</label>
                            <input type="text" name="full_name" value="<?php echo htmlspecialchars($user_info['full_name'] ?? ''); ?>" required style="width: 100%; padding: 12px; border: 1px solid #cccccc; border-radius: 6px; background-color: #ffffff; color: #333333; font-size: 1rem;">
                        </div>
                        
                        <div>
                            <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #555555;">Email Address</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($user_info['email'] ?? ''); ?>" required style="width: 100%; padding: 12px; border: 1px solid #cccccc; border-radius: 6px; background-color: #ffffff; color: #333333; font-size: 1rem;">
                        </div>
                    </div>
                    
                    <?php if ($user_role == 'student'): ?>
                    <div style="margin-bottom: 25px;">
                        <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #555555;">Major/Field of Study</label>
                        <input type="text" name="major" value="<?php echo htmlspecialchars($user_info['major'] ?? ''); ?>" style="width: 100%; padding: 12px; border: 1px solid #cccccc; border-radius: 6px; background-color: #ffffff; color: #333333; font-size: 1rem;" placeholder="e.g., Computer Science">
                    </div>
                    <?php endif; ?>
                    
                    <button type="submit" style="display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 12px 25px; border-radius: 12px; cursor: pointer; font-size: 1rem; font-weight: 600; text-align: center; border: none; transition: all 0.3s ease; background: linear-gradient(135deg, #7289da, #5b6fb8); color: white;">
                        <i class="fas fa-save"></i> Update Profile
                    </button>
                </form>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;">
                <?php if ($user_role == 'student'): ?>
                    <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #7289da;">
                        <div style="width: 50px; height: 50px; background: rgba(114, 137, 218, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                            <i class="fas fa-paper-plane" style="font-size: 1.5rem; color: #7289da;"></i>
                        </div>
                        <h3 style="font-size: 2rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;"><?php echo $user_stats['total_requests'] ?? 0; ?></h3>
                        <p style="color: #666; margin: 0;">Total Requests</p>
                    </div>

                    <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #ffc107;">
                        <div style="width: 50px; height: 50px; background: rgba(255, 193, 7, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                            <i class="fas fa-clock" style="font-size: 1.5rem; color: #ffc107;"></i>
                        </div>
                        <h3 style="font-size: 2rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;"><?php echo $user_stats['pending_requests'] ?? 0; ?></h3>
                        <p style="color: #666; margin: 0;">Pending</p>
                    </div>

                    <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #28a745;">
                        <div style="width: 50px; height: 50px; background: rgba(40, 167, 69, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                            <i class="fas fa-check-circle" style="font-size: 1.5rem; color: #28a745;"></i>
                        </div>
                        <h3 style="font-size: 2rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;"><?php echo $user_stats['completed_requests'] ?? 0; ?></h3>
                        <p style="color: #666; margin: 0;">Completed</p>
                    </div>

                    <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #43b581;">
                        <div style="width: 50px; height: 50px; background: rgba(67, 181, 129, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                            <i class="fas fa-dollar-sign" style="font-size: 1.5rem; color: #43b581;"></i>
                        </div>
                        <h3 style="font-size: 1.5rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;">$<?php echo number_format($user_stats['total_funded'] ?? 0, 2); ?></h3>
                        <p style="color: #666; margin: 0;">Total Funded</p>
                    </div>

                <?php elseif ($user_role == 'donor'): ?>
                    <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #7289da;">
                        <div style="width: 50px; height: 50px; background: rgba(114, 137, 218, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                            <i class="fas fa-hand-holding-heart" style="font-size: 1.5rem; color: #7289da;"></i>
                        </div>
                        <h3 style="font-size: 2rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;"><?php echo $user_stats['total_donations'] ?? 0; ?></h3>
                        <p style="color: #666; margin: 0;">Total Donations</p>
                    </div>

                    <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #6f42c1;">
                        <div style="width: 50px; height: 50px; background: rgba(111, 66, 193, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                            <i class="fas fa-users" style="font-size: 1.5rem; color: #6f42c1;"></i>
                        </div>
                        <h3 style="font-size: 2rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;"><?php echo $user_stats['students_supported'] ?? 0; ?></h3>
                        <p style="color: #666; margin: 0;">Students Supported</p>
                    </div>

                    <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #e83e8c;">
                        <div style="width: 50px; height: 50px; background: rgba(232, 62, 140, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                            <i class="fas fa-bullseye" style="font-size: 1.5rem; color: #e83e8c;"></i>
                        </div>
                        <h3 style="font-size: 2rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;"><?php echo $user_stats['supported_requests'] ?? 0; ?></h3>
                        <p style="color: #666; margin: 0;">Requests Supported</p>
                    </div>

                    <div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); text-align: center; border-left: 4px solid #43b581;">
                        <div style="width: 50px; height: 50px; background: rgba(67, 181, 129, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                            <i class="fas fa-donate" style="font-size: 1.5rem; color: #43b581;"></i>
                        </div>
                        <h3 style="font-size: 1.5rem; font-weight: 700; color: #1a1a2e; margin-bottom: 5px;">$<?php echo number_format($user_stats['total_donated'] ?? 0, 2); ?></h3>
                        <p style="color: #666; margin: 0;">Total Donated</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
    /* Add active class style for navbar */
    .nav-menu li a.active {
        background: linear-gradient(135deg, #7289da, #5b6fb8);
        color: white;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(114, 137, 218, 0.3);
    }
    
    /* Hover effects for navigation */
    .nav-menu li a:hover:not(.active) {
        background: linear-gradient(135deg, #7289da, #5b6fb8);
        color: white;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(114, 137, 218, 0.3);
    }
    
    /* Button hover effects */
    button:hover, a:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.2);
        text-decoration: none;
    }
    
    /* Input focus effects */
    input:focus {
        border-color: #7289da !important;
        box-shadow: 0 0 5px rgba(114, 137, 218, 0.5) !important;
        outline: none;
    }
    
    /* Card hover effects */
    div[style*="box-shadow: 0 5px 15px rgba(0,0,0,0.1);"]:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 30px rgba(0,0,0,0.15) !important;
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
        
        div[style*="grid-template-columns: 1fr 2fr;"] {
            grid-template-columns: 1fr;
        }
        
        div[style*="grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));"] {
            grid-template-columns: 1fr 1fr;
        }
        
        div[style*="grid-template-columns: 1fr 1fr;"] {
            grid-template-columns: 1fr;
        }
    }
    
    @media (max-width: 480px) {
        div[style*="grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));"] {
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