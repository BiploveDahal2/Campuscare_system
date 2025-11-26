<?php
session_start();
require_once 'db_connect.php';

// Check admin authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin_login.php");
    exit();
}

// We can add role-based security later (e.g., only 'Super Admin' can create users)
// $admin_role = $_SESSION['admin_role']; 

$success = "";
$error = "";

// --- Handle New Admin Creation ---
if (isset($_POST['create_admin'])) {
    $full_name = trim($_POST['full_name']);
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $admin_role = $_POST['admin_role']; // e.g., 'Admin' or 'Super Admin'
    
    // Validate inputs
    if (empty($full_name) || empty($username) || empty($email) || empty($password)) {
        $error = "All fields are required to create an admin.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters long.";
    } else {
        // Hash password
        $password_hash = password_hash($password, PASSWORD_BCRYPT);
        
        $conn->begin_transaction();
        
        try {
            // 1. Check if username or email already exists in tb_users_v2
            $check_stmt = $conn->prepare("SELECT user_id FROM tb_users_v2 WHERE username = ? OR email = ?");
            $check_stmt->bind_param("ss", $username, $email);
            $check_stmt->execute();
            if ($check_stmt->get_result()->num_rows > 0) {
                throw new Exception("Username or Email already exists.");
            }
            $check_stmt->close();
            
            // 2. Insert into tb_users_v2 with role 'admin'
            $stmt_user = $conn->prepare("INSERT INTO tb_users_v2 (username, full_name, password_hash, email, role) VALUES (?, ?, ?, ?, 'admin')");
            $stmt_user->bind_param("ssss", $username, $full_name, $password_hash, $email);
            if (!$stmt_user->execute()) {
                throw new Exception("Error creating user record: " . $stmt_user->error);
            }
            
            // Get the new user_id
            $new_user_id = $conn->insert_id;
            $stmt_user->close();
            
            // 3. Insert into tb_admins
            $stmt_admin = $conn->prepare("INSERT INTO tb_admins (user_id, admin_role, is_active, last_login) VALUES (?, ?, 1, NOW())");
            $stmt_admin->bind_param("is", $new_user_id, $admin_role);
            if (!$stmt_admin->execute()) {
                throw new Exception("Error creating admin record: " . $stmt_admin->error);
            }
            $stmt_admin->close();
            
            // If all good, commit
            $conn->commit();
            $success = "New admin user '$username' created successfully!";
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Failed to create admin: " . $e->getMessage();
        }
    }
}

// --- Fetch All Users for Display ---
$all_users = [];
$sql = "
    SELECT 
        u.user_id, u.username, u.full_name, u.email, u.role, u.major, u.created_at, u.profile_picture,
        a.admin_role, a.is_active
    FROM tb_users_v2 u
    LEFT JOIN tb_admins a ON u.user_id = a.user_id
    ORDER BY u.created_at DESC
";
$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $all_users[] = $row;
    }
} else {
    $error = "Error fetching user list: " . $conn->error;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - CampusCare</title>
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
        
        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        .card-title {
            color: #2c3e50;
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #7289da;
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
            min-width: 800px;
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
        
        /* Role Badges */
        .role-badge {
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .role-student { background: #dbeafe; color: #1d4ed8; }
        .role-donor { background: #d1fae5; color: #065f46; }
        .role-admin { background: #fee2e2; color: #991b1b; }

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
        .btn-success { background: #28a745; color: white; }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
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
        input, select {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-family: inherit;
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
            <li class="active"><a href="admin_users.php"><i class="fas fa-users"></i> Manage Users</a></li>
            <li><a href="admin_donations.php"><i class="fas fa-donate"></i> Donations</a></li>
            <li><a href="admin_reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
        </ul>
    </div>
    
    <div class="main-content">
        <h1 style="color: #2c3e50; margin-bottom: 2rem;">User Management</h1>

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

        <div class="card">
            <h2 class="card-title"><i class="fas fa-user-plus"></i> Create New Admin User</h2>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Full Name</label>
                        <input type="text" name="full_name" required placeholder="John Doe">
                    </div>
                    <div class="form-group">
                        <label>Username</label>
                        <input type="text" name="username" required placeholder="jdoe_admin">
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" required placeholder="jdoe@ysu.edu">
                    </div>
                    <div class="form-group">
                        <label>Password</label>
                        <input type="password" name="password" required placeholder="Min 8 characters">
                    </div>
                    <div class="form-group">
                        <label>Admin Role</label>
                        <select name="admin_role" required>
                            <option value="Admin">Admin</option>
                            <option value="Super Admin">Super Admin</option>
                        </select>
                    </div>
                </div>
                <button type="submit" name="create_admin" class="btn btn-success" style="margin-top: 1rem;">
                    <i class="fas fa-plus-circle"></i> Create Admin
                </button>
            </form>
        </div>

        <div class="table-container">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>User ID</th>
                            <th>Full Name</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Major</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($all_users)): ?>
                            <?php foreach ($all_users as $user): ?>
                                <tr>
                                    <td><strong>#<?php echo $user['user_id']; ?></strong></td>
                                    <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($user['username']); ?></td>
                                    <td><?php echo htmlspecialchars($user['email']); ?></td>
                                    <td>
                                        <?php 
                                        $role_class = 'role-' . $user['role'];
                                        $role_text = ucfirst($user['role']);
                                        if ($user['role'] == 'admin') {
                                            $role_text = htmlspecialchars($user['admin_role']);
                                        }
                                        ?>
                                        <span class="role-badge <?php echo $role_class; ?>">
                                            <?php echo $role_text; ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($user['major'] ?? 'N/A'); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                    <td>
                                        <a href="#" class="btn btn-primary" title="Edit User">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 2rem; color: #6c757d;">
                                    No users found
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