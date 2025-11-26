<?php
session_start();
// Include the database connection file
include 'db_connect.php'; 

$error = '';

// Check if the form was submitted
if (isset($_POST['login'])) {
    $username_input = $_POST['username'];
    $password_input = $_POST['password'];

    // Prepare SQL statement to fetch user by username
    $stmt = $conn->prepare("SELECT user_id, username, password_hash, role FROM tb_users_v2 WHERE username = ?");
    $stmt->bind_param("s", $username_input);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        
        // **CRITICAL STEP**: Verify the entered password against the stored hash
        if (password_verify($password_input, $user['password_hash'])) {
            // Success: Password is correct
            $_SESSION['user'] = $user['username'];
            $_SESSION['user_type'] = $user['role'];
            
            // Redirect to home page
            header("Location: home.php");
            exit();
        } else {
            // Failure: Password does not match the hash
            $error = "Invalid Username or Password.";
        }
    } else {
        // Failure: Username not found
        $error = "Invalid Username or Password.";
    }

    $stmt->close();
}
// Note: You would likely also close the connection here if your script ends, 
// but often connections are left open until the end of execution.
// $conn->close(); 
?>

<!DOCTYPE html>
<html>
<head>
    <title>Login - CampusCare</title>
    <!-- Assuming your CSS path is correct for the login page -->
    <link rel="stylesheet" href="css/style.css"> 
    <!-- Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body class="auth-body">
    <div class="container">
        <!-- Logo Section -->
        <div class="logo">
            <i class="fa-solid fa-graduation-cap icon" style="color: #2b3a67; font-size: 3rem;"></i>
        </div>
        
        <h2>Welcome Back</h2>
        <p class="sub-heading">Sign in to manage your aid requests or donations.</p>

        <form method="POST">
            <!-- Username/YSU ID -->
            <div class="form-group">
                <label for="username"><i class="fa-solid fa-user"></i> Username / YSU ID</label>
                <input type="text" id="username" name="username" placeholder="Enter your ID or username" required>
            </div>

            <!-- Password -->
            <div class="form-group">
                <label for="password"><i class="fa-solid fa-lock"></i> Password</label>
                <input type="password" id="password" name="password" placeholder="Your secret password" required>
            </div>

            <button type="submit" name="login" class="btn btn-action">Log In</button>
            
            <!-- Link to Sign Up -->
            <div class="switch-link">
                <p>Don't have an account? <a href="signup.php">Sign up here</a></p>
                <!-- Display Error -->
                <p class="error"><?php echo $error; ?></p>
            </div>
        </form>
    </div>
</body>
</html>
