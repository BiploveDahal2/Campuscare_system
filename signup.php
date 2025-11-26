<?php
session_start();
// Include the database connection file
include 'db_connect.php'; 

// Check if the form was submitted
if (isset($_POST['signup'])) {
    $username = $_POST['username'];
    $full_name = $_POST['full_name'];
    $email = $_POST['email'];
    $password = $_POST['password'];
    $role = $_POST['role'];
    // Major is optional (NULLable in DB), only capture if present
    // Note: The Major field is designed to be dynamically hidden/shown via JS/CSS
    $major = ($role === 'student' && !empty($_POST['major'])) ? $_POST['major'] : NULL;

    // Hash password securely
    $password_hash = password_hash($password, PASSWORD_BCRYPT);

    // 1. Check for existing username (YSU ID or Donor/Admin username)
    // IMPORTANT: Ensure your mysql_users_schema.sql (tb_users_v2) is run before this logic!
    $check_user = $conn->prepare("SELECT user_id FROM tb_users_v2 WHERE username = ?");
    $check_user->bind_param("s", $username);
    $check_user->execute();
    $result_user = $check_user->get_result();

    // 2. Check for existing email
    $check_email = $conn->prepare("SELECT user_id FROM tb_users_v2 WHERE email = ?");
    $check_email->bind_param("s", $email);
    $check_email->execute();
    $result_email = $check_email->get_result();

    if ($result_user->num_rows > 0) {
        $error = "The Username (YSU ID or custom name) is already registered!";
    } elseif ($result_email->num_rows > 0) {
        $error = "The Email address is already registered!";
    } else {
        // Prepare SQL statement for insertion into tb_users_v2
        $stmt = $conn->prepare("INSERT INTO tb_users_v2 (username, full_name, password_hash, email, role, major) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $username, $full_name, $password_hash, $email, $role, $major);
        
        if ($stmt->execute()) {
            // Successful registration, set session and redirect
            $_SESSION['user'] = $username;
            $_SESSION['user_type'] = $role;
            // NOTE: The user's ID is the primary key (user_id), but we store username for display
            header("Location: home.php");
            exit();
        } else {
            $error = "Registration failed. Please try again. (" . $conn->error . ")";
        }
        $stmt->close();
    }
    // Note: If you don't close the connection here, it remains open until the script ends. 
    // $conn->close();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Sign Up - CampusCare</title>
    <!-- Correct CSS path -->
    <link rel="stylesheet" href="css/style.css"> 
    <!-- Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body class="auth-body">
    <div class="container signup-container">
        <!-- Logo Section -->
        <div class="logo">
            <i class="fa-solid fa-graduation-cap icon" style="color: #2b3a67; font-size: 3rem;"></i>
        </div>
        
        <h2>Create CampusCare Account</h2>
        <p class="sub-heading">Join us to manage or support student aid requests.</p>

        <form method="POST">
            <!-- Full Name -->
            <div class="form-group">
                <label for="full_name"><i class="fa-solid fa-user"></i> Full Name</label>
                <input type="text" id="full_name" name="full_name" placeholder="John Doe" required>
            </div>

            <!-- Email -->
            <div class="form-group">
                <label for="email"><i class="fa-solid fa-envelope"></i> Email</label>
                <input type="email" id="email" name="email" placeholder="email@campus.edu" required>
            </div>
            
            <!-- User Role Selector -->
            <div class="form-group">
                <label for="role"><i class="fa-solid fa-user-tag"></i> Account Type</label>
                <select id="role" name="role" required onchange="toggleMajorField()">
                    <option value="student">Student (Use YSU ID as Username)</option>
                    <option value="donor">Donor (Use Email or Custom Name as Username)</option>
                    <!-- Admin role removed for public security -->
                </select>
            </div>
            
            <!-- Username (YSU ID or Custom) -->
            <div class="form-group">
                <label for="username"><i class="fa-solid fa-id-card"></i> Username / YSU ID</label>
                <input type="text" id="username" name="username" placeholder="e.g., S12345678 or donor_name" required>
            </div>

            <!-- Major (Dynamically shown for students) -->
            <div class="form-group" id="major-group" style="display: block;">
                <label for="major"><i class="fa-solid fa-book"></i> Major</label>
                <input type="text" id="major" name="major" placeholder="e.e., Computer Science">
            </div>

            <!-- Password -->
            <div class="form-group">
                <label for="password"><i class="fa-solid fa-lock"></i> Password</label>
                <input type="password" id="password" name="password" placeholder="Minimum 8 characters" required>
            </div>

            <button type="submit" name="signup" class="btn">Sign Up</button>
            
            <!-- Link to Login -->
            <div class="switch-link">
                <p>Already have an account? <a href="login.php">Login here</a></p>
                <!-- Display Error -->
                <p class="error"><?php if (isset($error)) echo $error; ?></p>
            </div>
        </form>
    </div>

    <!-- JavaScript to toggle the Major field based on role selection -->
    <script>
        function toggleMajorField() {
            const roleSelect = document.getElementById('role');
            const majorGroup = document.getElementById('major-group');
            
            // Show Major field only if 'student' is selected
            if (roleSelect.value === 'student') {
                majorGroup.style.display = 'block';
                // Major field should not be strictly required here, as it's optional in the DB
            } else {
                majorGroup.style.display = 'none';
            }
        }
        
        // Initialize on load to set the correct state
        window.onload = toggleMajorField;
    </script>
</body>
</html>
