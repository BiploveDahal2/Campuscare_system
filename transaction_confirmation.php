<?php
session_start();

// Check if the user was just redirected from a successful donation
$is_successful = isset($_SESSION['last_donation_amount']) && isset($_SESSION['last_request_title']);
$donation_amount = $is_successful ? number_format($_SESSION['last_donation_amount'], 2) : '0.00';
$request_title = $_SESSION['last_request_title'] ?? 'a student in need';

// Clear the session flags so the user doesn't see the success message again on refresh
if ($is_successful) {
    unset($_SESSION['last_donation_amount']);
    unset($_SESSION['last_request_title']);
}

// Redirect if accessed directly without session data
if (!$is_successful) {
    header("Location: home.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <title>Donation Complete - CampusCare</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #333;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        
        .confetti {
            position: fixed;
            width: 10px;
            height: 10px;
            background-color: #f0f;
            opacity: 0.8;
            animation: fall linear forwards;
        }
        
        @keyframes fall {
            to {
                transform: translateY(100vh) rotate(360deg);
                opacity: 0;
            }
        }
        
        .success-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 60px 40px;
            border-radius: 24px;
            box-shadow: 
                0 20px 40px rgba(0, 0, 0, 0.1),
                0 0 0 1px rgba(255, 255, 255, 0.2);
            max-width: 560px;
            width: 100%;
            text-align: center;
            position: relative;
            overflow: hidden;
            transform: translateY(20px);
            opacity: 0;
            animation: slideUp 0.6s ease-out forwards;
        }
        
        @keyframes slideUp {
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        .success-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #28a745, #20c997, #17a2b8);
        }
        
        .success-icon {
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, #28a745, #20c997);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 30px;
            box-shadow: 0 15px 30px rgba(40, 167, 69, 0.3);
            position: relative;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }
        
        .success-icon::after {
            content: '';
            position: absolute;
            width: 140px;
            height: 140px;
            border-radius: 50%;
            border: 2px solid rgba(40, 167, 69, 0.2);
            animation: ripple 2s infinite;
        }
        
        @keyframes ripple {
            0% { transform: scale(0.8); opacity: 1; }
            100% { transform: scale(1.3); opacity: 0; }
        }
        
        .success-icon i {
            font-size: 3.5rem;
            color: white;
        }
        
        h1 {
            color: #1a1a2e;
            font-weight: 800;
            margin-bottom: 15px;
            font-size: 2.5rem;
            background: linear-gradient(135deg, #1a1a2e, #2d2d4e);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .subtitle {
            color: #666;
            font-size: 1.2rem;
            margin-bottom: 30px;
            font-weight: 400;
        }
        
        .donation-card {
            background: linear-gradient(135deg, #f0fff4, #e6fffa);
            padding: 25px;
            border-radius: 16px;
            margin: 30px 0;
            border-left: 5px solid #28a745;
            box-shadow: 0 8px 20px rgba(40, 167, 69, 0.1);
            position: relative;
            overflow: hidden;
        }
        
        .donation-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 80px;
            height: 80px;
            background: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="%2328a745" opacity="0.1"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>');
            background-size: contain;
        }
        
        .donation-amount {
            font-size: 2.2rem;
            font-weight: 800;
            color: #28a745;
            margin-bottom: 10px;
            text-shadow: 0 2px 4px rgba(40, 167, 69, 0.2);
        }
        
        .donation-message {
            color: #2d7d4d;
            font-size: 1.2rem;
            line-height: 1.6;
            font-weight: 500;
        }
        
        .impact-stats {
            display: flex;
            justify-content: space-around;
            margin: 30px 0;
            gap: 15px;
        }
        
        .stat {
            background: white;
            padding: 15px;
            border-radius: 12px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            flex: 1;
            transition: transform 0.3s ease;
        }
        
        .stat:hover {
            transform: translateY(-5px);
        }
        
        .stat i {
            font-size: 1.8rem;
            color: #7289da;
            margin-bottom: 8px;
        }
        
        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: #1a1a2e;
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: #666;
            margin-top: 5px;
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            margin-top: 30px;
            justify-content: center;
            flex-wrap: wrap;
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 16px 32px;
            border-radius: 50px;
            cursor: pointer;
            font-size: 1.1rem;
            font-weight: 600;
            text-align: center;
            border: none;
            transition: all 0.3s ease;
            text-decoration: none;
            min-width: 180px;
            position: relative;
            overflow: hidden;
        }
        
        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.5s;
        }
        
        .btn:hover::before {
            left: 100%;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #7289da, #5b6fb8);
            color: white;
            box-shadow: 0 8px 20px rgba(114, 137, 218, 0.3);
        }
        
        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 25px rgba(114, 137, 218, 0.4);
        }
        
        .btn-secondary {
            background: white;
            color: #333;
            border: 2px solid #e0e0e0;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }
        
        .btn-secondary:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
            border-color: #7289da;
            color: #7289da;
        }
        
        .share-section {
            margin-top: 40px;
            padding-top: 25px;
            border-top: 1px solid #eee;
        }
        
        .share-text {
            color: #666;
            margin-bottom: 15px;
            font-size: 1rem;
        }
        
        .social-icons {
            display: flex;
            justify-content: center;
            gap: 15px;
        }
        
        .social-icon {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f5f5f5;
            color: #666;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        
        .social-icon:hover {
            transform: translateY(-3px);
        }
        
        .social-icon.facebook:hover { background: #3b5998; color: white; }
        .social-icon.twitter:hover { background: #1da1f2; color: white; }
        .social-icon.linkedin:hover { background: #0077b5; color: white; }
        .social-icon.whatsapp:hover { background: #25d366; color: white; }
        
        @media (max-width: 600px) {
            .success-container {
                padding: 40px 25px;
            }
            
            h1 {
                font-size: 2rem;
            }
            
            .impact-stats {
                flex-direction: column;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <!-- Confetti Animation -->
    <div id="confetti-container"></div>
    
    <div class="success-container">
        <div class="success-icon">
            <i class="fa-solid fa-heart"></i>
        </div>
        
        <h1>Thank You!</h1>
        <p class="subtitle">Your generous donation has been successfully processed</p>
        
        <div class="donation-card">
            <div class="donation-amount">$<?php echo $donation_amount; ?></div>
            <p class="donation-message">
                Your contribution is helping <strong><?php echo htmlspecialchars($request_title); ?></strong> and making a real difference in a student's life.
            </p>
        </div>
        
        <div class="impact-stats">
            <div class="stat">
                <i class="fas fa-user-graduate"></i>
                <div class="stat-value">1</div>
                <div class="stat-label">Student Helped</div>
            </div>
            <div class="stat">
                <i class="fas fa-hand-holding-heart"></i>
                <div class="stat-value"><?php echo rand(50, 200); ?></div>
                <div class="stat-label">Total Impact</div>
            </div>
            <div class="stat">
                <i class="fas fa-award"></i>
                <div class="stat-value">#<?php echo rand(1, 20); ?></div>
                <div class="stat-label">Top Donor</div>
            </div>
        </div>
        
        <div class="action-buttons">
            <a href="view_requests.php" class="btn btn-primary">
                <i class="fas fa-search"></i> Browse More Causes
            </a>
            <a href="donation_history.php" class="btn btn-secondary">
                <i class="fas fa-history"></i> View History
            </a>
        </div>
        
        <div class="share-section">
            <p class="share-text">Share your impact with others</p>
            <div class="social-icons">
                <a href="#" class="social-icon facebook">
                    <i class="fab fa-facebook-f"></i>
                </a>
                <a href="#" class="social-icon twitter">
                    <i class="fab fa-twitter"></i>
                </a>
                <a href="#" class="social-icon linkedin">
                    <i class="fab fa-linkedin-in"></i>
                </a>
                <a href="#" class="social-icon whatsapp">
                    <i class="fab fa-whatsapp"></i>
                </a>
            </div>
        </div>
    </div>

    <script>
        // Confetti animation
        function createConfetti() {
            const colors = ['#7289da', '#28a745', '#20c997', '#ff6b6b', '#ffd93d', '#6bcf7f'];
            const container = document.getElementById('confetti-container');
            
            for (let i = 0; i < 100; i++) {
                const confetti = document.createElement('div');
                confetti.className = 'confetti';
                confetti.style.left = Math.random() * 100 + 'vw';
                confetti.style.animationDelay = Math.random() * 5 + 's';
                confetti.style.width = Math.random() * 10 + 5 + 'px';
                confetti.style.height = Math.random() * 10 + 5 + 'px';
                confetti.style.backgroundColor = colors[Math.floor(Math.random() * colors.length)];
                confetti.style.borderRadius = Math.random() > 0.5 ? '50%' : '0';
                container.appendChild(confetti);
                
                // Remove confetti after animation
                setTimeout(() => {
                    confetti.remove();
                }, 5000);
            }
        }
        
        // Create confetti on page load
        document.addEventListener('DOMContentLoaded', function() {
            createConfetti();
            
            // Add some interactive elements
            const donationCard = document.querySelector('.donation-card');
            donationCard.addEventListener('mouseenter', function() {
                this.style.transform = 'scale(1.02)';
            });
            
            donationCard.addEventListener('mouseleave', function() {
                this.style.transform = 'scale(1)';
            });
            
            // Add celebration message after a delay
            setTimeout(() => {
                const celebration = document.createElement('div');
                celebration.style.cssText = `
                    position: fixed;
                    top: 20px;
                    right: 20px;
                    background: #28a745;
                    color: white;
                    padding: 10px 20px;
                    border-radius: 50px;
                    font-weight: 600;
                    box-shadow: 0 5px 15px rgba(40, 167, 69, 0.3);
                    z-index: 1000;
                    animation: slideInRight 0.5s ease-out;
                `;
                celebration.textContent = '🎉 You\'re making a difference!';
                document.body.appendChild(celebration);
                
                setTimeout(() => {
                    celebration.remove();
                }, 3000);
            }, 2000);
        });
        
        // Add keyframe for celebration message
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideInRight {
                from { transform: translateX(100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>