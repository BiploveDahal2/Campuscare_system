<?php
session_start();

// Check if the user was just redirected from a successful submission
$is_successful = isset($_SESSION['request_submitted']) && $_SESSION['request_submitted'] === true;
$request_title = $_SESSION['last_request_title'] ?? 'Your Recent Request';

// Clear the session flags so the user doesn't see the success message again on refresh
if ($is_successful) {
    unset($_SESSION['request_submitted']);
    unset($_SESSION['last_request_title']);
}

// If not a successful submission redirect, show nothing or redirect to home
if (!$is_successful) {
    header("Location: home.php");
    exit();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Request Submitted - CampusCare</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body style="font-family: 'Poppins', sans-serif; background-color: #f8f8f8; color: #333333; min-height: 100vh; margin: 0; padding: 0; display: flex; justify-content: center; align-items: center;">

<div style="background: white; padding: 50px 40px; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); max-width: 500px; width: 90%; text-align: center; border: 1px solid rgba(0,0,0,0.05);">
    <!-- Success State -->
    <div style="width: 100px; height: 100px; background: linear-gradient(135deg, #28a745, #20c997); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 25px; box-shadow: 0 8px 20px rgba(40, 167, 69, 0.3);">
        <i class="fa-solid fa-circle-check" style="font-size: 3rem; color: white;"></i>
    </div>
    
    <h1 style="color: #1a1a2e; font-weight: 700; margin-bottom: 20px; font-size: 2rem;">Request Submitted Successfully!</h1>
    
    <div style="background: #f0fff4; padding: 20px; border-radius: 12px; margin: 25px 0; border-left: 4px solid #28a745;">
        <p style="margin: 0; color: #2d7d4d; font-size: 1.1rem; line-height: 1.6;">
            You have successfully submitted your donation request. Please wait for an admin to verify your request.
        </p>
    </div>
    
    <div style="display: flex; gap: 15px; margin-top: 30px; justify-content: center;">
        <a href="home.php" style="display: inline-flex; align-items: center; justify-content: center; gap: 10px; padding: 12px 25px; border-radius: 12px; cursor: pointer; font-size: 1rem; font-weight: 600; text-align: center; border: none; transition: all 0.3s ease; text-decoration: none; background: linear-gradient(135deg, #7289da, #5b6fb8); color: white;">
            <i class="fas fa-home"></i> Go to Dashboard
        </a>
    </div>
</div>

<style>
    /* Button hover effects */
    a:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.2);
        text-decoration: none;
    }
    
    /* Animation for the success icon */
    @keyframes bounceIn {
        0% { transform: scale(0.3); opacity: 0; }
        50% { transform: scale(1.05); }
        70% { transform: scale(0.9); }
        100% { transform: scale(1); opacity: 1; }
    }
    
    .success-icon-container {
        animation: bounceIn 0.6s ease-out;
    }
    
    /* Fade in animation for content */
    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(30px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    
    .content-animate {
        animation: fadeInUp 0.6s ease-out 0.3s both;
    }
</style>

<script>
    // Add animations when page loads
    document.addEventListener('DOMContentLoaded', function() {
        // Add bounce animation to success icon
        const successIcon = document.querySelector('.fa-circle-check');
        if (successIcon) {
            successIcon.parentElement.classList.add('success-icon-container');
        }
        
        // Add fade in animation to content
        const content = document.querySelector('div');
        if (content) {
            content.classList.add('content-animate');
        }
    });
</script>

</body>
</html>