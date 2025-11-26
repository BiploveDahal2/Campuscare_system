<?php
session_start();
include 'db_connect.php'; 

// Ensure user is logged in
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$user_role = $_SESSION['user_type'];
$error = "";
$requests = [];
$categories = [];
$category_filter = isset($_GET['category']) ? $_GET['category'] : 'all';

// --- 1. Fetch Categories for Filter Dropdown ---
$stmt_cat = $conn->prepare("SELECT category_id, category_name FROM tb_categories_v2 ORDER BY category_name");
if ($stmt_cat) {
    $stmt_cat->execute();
    $result_cat = $stmt_cat->get_result();
    while ($row = $result_cat->fetch_assoc()) {
        $categories[] = $row;
    }
    $stmt_cat->close();
}

// --- 2. Fetch Live Requests ('Needs Funding') ---
$sql = "
    SELECT 
        r.request_id,
        r.request_title, 
        r.request_description, 
        r.amount_requested, 
        r.funding_deadline,
        c.category_name,
        (
            SELECT COALESCE(SUM(amount), 0) 
            FROM tb_transactions_v2 
            WHERE request_id = r.request_id AND transaction_type = 'Donation' AND admin_verified = 1
        ) as amount_raised
    FROM 
        tb_requests_v2 r
    JOIN 
        tb_categories_v2 c ON r.category_id = c.category_id
    WHERE 
        r.status = 'Needs Funding'
";

// Apply category filter
if ($category_filter != 'all' && is_numeric($category_filter)) {
    $sql .= " AND r.category_id = ?";
    $stmt_req = $conn->prepare($sql . " ORDER BY r.date_submitted DESC");
    $stmt_req->bind_param("i", $category_filter);
} else {
    $sql .= " ORDER BY r.date_submitted DESC";
    $stmt_req = $conn->prepare($sql);
}

if ($stmt_req) {
    $stmt_req->execute();
    $result_req = $stmt_req->get_result();
    while ($row = $result_req->fetch_assoc()) {
        // Calculate funding progress
        $raised = $row['amount_raised'];
        $requested = $row['amount_requested'];
        $progress_percent = ($requested > 0) ? min(100, round(($raised / $requested) * 100)) : 0;
        $row['progress_percent'] = $progress_percent;
        $row['amount_remaining'] = $requested - $raised;
        
        $requests[] = $row;
    }
    $stmt_req->close();
} else {
    $error = "Failed to retrieve live requests: " . $conn->error;
}

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Browse Requests - CampusCare</title>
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
                <li><a href="view_requests.php" style="display: flex; align-items: center; gap: 8px; color: white; padding: 12px 20px; text-decoration: none; font-weight: 600; border-radius: 8px; transition: all 0.3s ease; background: linear-gradient(135deg, #7289da, #5b6fb8); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(114, 137, 218, 0.3);"><i class="fas fa-search"></i> Browse Requests</a></li>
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
                    transform: translateY(-2px); 
                    box-shadow: 0 4px 12px rgba(40, 167, 69, 0.3);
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
        <h1 style="font-size: 2.2rem; margin-bottom: 10px; font-weight: 700;">Active Funding Campaigns</h1>
        <p style="opacity: 0.9; font-size: 1.1rem;">Support a student in need. All requests listed below have been verified by the YSU administration.</p>
    </div>

    <?php if (!empty($error)): ?>
        <div style="padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; display: flex; align-items: center; font-size: 0.95rem; background-color: #ff55551a; color: #ff5555; border: 1px solid #ff5555;">
            <i class="fa-solid fa-exclamation-triangle" style="margin-right: 10px; font-size: 1.2rem;"></i> <?php echo $error; ?>
        </div>
    <?php endif; ?>

    <div style="background: white; padding: 20px; border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.08); margin-bottom: 30px; display: flex; align-items: center; gap: 20px;">
        <i class="fas fa-filter" style="color: #7289da; font-size: 1.5rem;"></i>
        <form method="GET" style="display: flex; gap: 15px; align-items: center;">
            <label for="category" style="font-weight: 600; color: #555;">Filter by Category:</label>
            <select id="category" name="category" onchange="this.form.submit()" 
                    style="padding: 10px; border: 1px solid #ccc; border-radius: 8px; min-width: 150px; font-family: inherit;">
                <option value="all">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo $cat['category_id']; ?>" 
                            <?php echo ($category_filter == $cat['category_id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($cat['category_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if (!empty($requests)): ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 30px;">
            <?php foreach ($requests as $request): ?>
                <div style="background: white; padding: 30px; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); border-top: 5px solid #7289da; transition: transform 0.3s ease;">
                    
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                        <h3 style="color: #1a1a2e; font-size: 1.4rem; font-weight: 700; margin: 0; line-height: 1.3;">
                            <?php echo htmlspecialchars($request['request_title']); ?>
                        </h3>
                        <span style="background: #f0f4ff; color: #7289da; padding: 6px 12px; border-radius: 15px; font-size: 0.8rem; font-weight: 600;">
                            <?php echo htmlspecialchars($request['category_name']); ?>
                        </span>
                    </div>

                    <p style="color: #666; margin-bottom: 20px; line-height: 1.6; font-size: 0.95rem;">
                        <?php echo htmlspecialchars(substr($request['request_description'], 0, 150)) . (strlen($request['request_description']) > 150 ? '...' : ''); ?>
                    </p>

                    <div style="margin-bottom: 20px;">
                        <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 0.9rem; font-weight: 600;">
                            <span style="color: #28a745;">Raised: $<?php echo number_format($request['amount_raised'], 2); ?></span>
                            <span style="color: #666;">Goal: $<?php echo number_format($request['amount_requested'], 2); ?></span>
                        </div>
                        <div style="height: 10px; background-color: #e9ecef; border-radius: 5px; overflow: hidden;">
                            <div style="width: <?php echo $request['progress_percent']; ?>%; height: 100%; background: linear-gradient(90deg, #7289da, #5b6fb8); transition: width 0.5s ease;"></div>
                        </div>
                        <div style="text-align: center; margin-top: 10px; font-size: 0.9rem; color: #7289da; font-weight: 600;">
                            <?php echo $request['progress_percent']; ?>% Funded
                        </div>
                    </div>
                    
                    <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid #eee; padding-top: 20px;">
                        <div>
                            <p style="margin: 0; font-size: 0.85rem; color: #888;">Deadline:</p>
                            <p style="margin: 0; font-weight: 600; color: #dc3545; display: flex; align-items: center; gap: 5px;">
                                <i class="fas fa-calendar-times"></i> <?php echo date('M j, Y', strtotime($request['funding_deadline'])); ?>
                            </p>
                        </div>
                        <a href="donate.php?request_id=<?php echo $request['request_id']; ?>" 
                           style="display: inline-flex; align-items: center; gap: 8px; padding: 12px 20px; border-radius: 8px; cursor: pointer; font-size: 1rem; font-weight: 600; text-align: center; border: none; transition: all 0.3s ease; text-decoration: none; background: linear-gradient(135deg, #28a745, #20c997); color: white;">
                            <i class="fas fa-donate"></i> Donate Now
                        </a>
                    </div>

                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="background: white; padding: 60px 40px; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); text-align: center; border: 1px solid rgba(0,0,0,0.05);">
            <i class="fas fa-hand-holding-usd" style="font-size: 3rem; color: #dee2e6; margin-bottom: 20px;"></i>
            <h2 style="color: #1a1a2e; font-weight: 700; margin-bottom: 15px; font-size: 1.8rem;">No Active Campaigns</h2>
            <p style="color: #666; margin-bottom: 30px; font-size: 1.1rem;">There are currently no active requests for funding. Check back soon!</p>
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
    
    /* Add hover effect for cards */
    div[style*="border-top: 5px solid #7289da;"]:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 35px rgba(0,0,0,0.15) !important;
    }
    /* Add button hover effects */
    a[href*="donate.php"]:hover {
        transform: scale(1.02);
        box-shadow: 0 5px 15px rgba(40, 167, 69, 0.4);
    }
</style>
</body>
</html>