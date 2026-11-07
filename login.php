<?php
require_once 'config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!empty($email) && !empty($password)) {
        try {
            // Susiha kon locked ba ang account
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user) {
                // Check Lockout Status
                if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
                    $lockTime = date('h:i A', strtotime($user['locked_until']));
                    $error = "Account is locked due to multiple failed attempts. Try again after {$lockTime}.";
                } else {
                    // Password Verification
                    if (password_verify($password, $user['password_hash'])) {
                        // Reset failed attempts upon successful login
                        $resetStmt = $pdo->prepare("UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = :id");
                        $resetStmt->execute([':id' => $user['id']]);

                        session_regenerate_id(true);
                        $_SESSION['user_id']    = $user['id'];
                        $_SESSION['first_name'] = $user['first_name'];
                        $_SESSION['user_name']  = $user['first_name'] . ' ' . $user['last_name'];
                        $_SESSION['role']       = $user['role'] ?? 'member';

                        if ($_SESSION['role'] === 'admin') {
                            header("Location: admin.php");
                        } else {
                            header("Location: dashboard.php");
                        }
                        exit;
                    } else {
                        // Increment failed attempts
                        $attempts = $user['failed_attempts'] + 1;
                        $lockout = null;

                        // Lockout system: Lock for 15 minutes after 5 failed attempts
                        if ($attempts >= 5) {
                            $lockout = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                            $error = "Too many failed attempts. Account locked for 15 minutes.";
                        } else {
                            $error = "Invalid email or password. (Attempt {$attempts} of 5)";
                        }

                        $updateStmt = $pdo->prepare("UPDATE users SET failed_attempts = :attempts, locked_until = :lockout WHERE id = :id");
                        $updateStmt->execute([
                            ':attempts' => $attempts,
                            ':lockout'  => $lockout,
                            ':id'       => $user['id']
                        ]);
                    }
                }
            } else {
                $error = "Invalid email or password.";
            }
        } catch (PDOException $e) {
            $error = "Database Error: " . $e->getMessage();
        }
    } else {
        $error = "Please fill in all fields.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forge — Member Login</title>
    <link href="https://fonts.googleapis.com/css2?family=Teko:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background-color: #0d0d0e; color: #ffffff; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .login-card { display: flex; width: 100%; max-width: 1050px; min-height: 620px; background-color: #1a1c1e; border-radius: 24px; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.7); border: 1px solid #2a2d32; }
        .hero-section { flex: 1; background: linear-gradient(135deg, rgba(0, 0, 0, 0.75) 0%, rgba(0, 0, 0, 0.85) 100%), url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?q=80&w=1200&auto=format&fit=crop'); background-size: cover; background-position: center; padding: 48px; display: flex; flex-direction: column; justify-content: space-between; border-right: 1px solid #2a2d32; }
        .brand-title { font-family: 'Teko', sans-serif; font-size: 42px; letter-spacing: 2px; line-height: 1; }
        .brand-title span { color: #ccff00; }
        .brand-subtitle { font-size: 11px; color: #8e95a2; letter-spacing: 2px; text-transform: uppercase; margin-top: 4px; }
        .big-stat { font-family: 'Teko', sans-serif; font-size: 130px; font-weight: 700; color: #ccff00; line-height: 0.8; margin-bottom: 12px; text-shadow: 0 0 30px rgba(204, 255, 0, 0.25); }
        .hero-desc { font-size: 13px; color: #b3b9c4; max-width: 380px; line-height: 1.5; text-transform: uppercase; letter-spacing: 0.5px; }
        .copyright { font-size: 11px; color: #5c626d; }
        .form-section { flex: 1; padding: 40px; display: flex; align-items: center; justify-content: center; background-color: #141517; }
        .inner-form-box { width: 100%; max-width: 380px; background-color: #1e2024; padding: 32px; border-radius: 20px; border: 1px solid #2d3036; box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.05); }
        .tab-switcher { display: grid; grid-template-columns: 1fr 1fr; background-color: #121315; padding: 4px; border-radius: 12px; margin-bottom: 28px; border: 1px solid #2a2d32; }
        .tab-btn { text-decoration: none; text-align: center; padding: 10px; font-size: 12px; font-weight: 700; border-radius: 8px; color: #717886; text-transform: uppercase; transition: all 0.2s; }
        .tab-btn.active { background-color: #272a30; color: #ccff00; }
        .gym-header-badge { display: inline-block; background: rgba(204, 255, 0, 0.1); color: #ccff00; font-size: 10px; font-weight: 700; letter-spacing: 1.5px; padding: 4px 10px; border-radius: 6px; text-transform: uppercase; margin-bottom: 8px; border: 1px solid rgba(204, 255, 0, 0.2); }
        .form-title { font-size: 26px; font-weight: 800; letter-spacing: -0.5px; margin-bottom: 6px; color: #ffffff; }
        .form-subtitle { font-size: 12px; color: #8e95a2; margin-bottom: 24px; line-height: 1.4; }
        .input-group { margin-bottom: 18px; }
        .input-group label { display: block; font-size: 10px; font-weight: 700; text-transform: uppercase; color: #a0a7b5; margin-bottom: 8px; letter-spacing: 1px; }
        .input-wrapper { position: relative; }
        .input-control { width: 100%; background-color: #121315; border: 1px solid #2d3036; padding: 12px 16px; border-radius: 10px; color: #ffffff; font-size: 13px; outline: none; transition: border-color 0.2s; }
        .input-control:focus { border-color: #ccff00; }
        .toggle-pw { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; color: #8e95a2; font-size: 11px; font-weight: 700; cursor: pointer; }
        .toggle-pw:hover { color: #ccff00; }
        .form-helpers { display: flex; justify-content: space-between; align-items: center; font-size: 11px; color: #8e95a2; margin-bottom: 24px; }
        .remember-me { display: flex; align-items: center; gap: 8px; cursor: pointer; }
        .forgot-link { color: #ccff00; text-decoration: none; font-weight: 600; }
        .forgot-link:hover { text-decoration: underline; }
        .submit-btn { width: 100%; background-color: #ccff00; color: #000000; border: none; padding: 14px; border-radius: 10px; font-weight: 800; font-size: 13px; text-transform: uppercase; letter-spacing: 1px; cursor: pointer; box-shadow: 0 0 20px rgba(204, 255, 0, 0.35); transition: transform 0.1s, box-shadow 0.2s; }
        .submit-btn:hover { box-shadow: 0 0 30px rgba(204, 255, 0, 0.55); }
        .submit-btn:active { transform: scale(0.98); }
        .register-footer { text-align: center; font-size: 12px; color: #8e95a2; margin-top: 20px; }
        .register-footer a { color: #ccff00; font-weight: 700; text-decoration: none; }
        .alert-error { background-color: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 10px; border-radius: 8px; font-size: 12px; margin-bottom: 16px; }
        @media (max-width: 850px) { .login-card { flex-direction: column; } .hero-section { padding: 32px; min-height: 250px; } .big-stat { font-size: 80px; } }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="hero-section">
            <div>
                <div class="brand-title">FORGE<span>.</span></div>
                <div class="brand-subtitle">Fitness & Strength Club</div>
            </div>
            <div>
                <div class="big-stat">24/7</div>
                <p class="hero-desc">Access to every location, every class, every machine — no waiting for a front desk.</p>
            </div>
            <div class="copyright">&copy; <?php echo date('Y'); ?> Forge Fitness. All rights reserved.</div>
        </div>

        <div class="form-section">
            <div class="inner-form-box">
                <div class="tab-switcher">
                    <a href="login.php" class="tab-btn active">Log In</a>
                    <a href="register.php" class="tab-btn">Join Now</a>
                </div>

                <div>
                    <span class="gym-header-badge">Member Portal</span>
                    <h2 class="form-title">PUMP & PROGRESS</h2>
                    <p class="form-subtitle">Enter your credentials to access your workout schedules and membership profile.</p>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="alert-error"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <form action="login.php" method="POST">
                    <div class="input-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" placeholder="you@example.com" class="input-control" required>
                    </div>

                    <div class="input-group">
                        <label for="password">Password</label>
                        <div class="input-wrapper">
                            <input type="password" id="password" name="password" placeholder="Enter your password" class="input-control" required>
                            <button type="button" class="toggle-pw" onclick="togglePassword()">SHOW</button>
                        </div>
                    </div>

                    <div class="form-helpers">
                        <label class="remember-me">
                            <input type="checkbox" name="remember">
                            <span>Keep me logged in</span>
                        </label>
                        <a href="#" class="forgot-link">Forgot password?</a>
                    </div>

                    <button type="submit" class="submit-btn">LOG IN</button>
                </form>

                <div class="register-footer">
                    Not a member yet? <a href="register.php">Join now</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        function togglePassword() {
            const pwInput = document.getElementById('password');
            const btn = document.querySelector('.toggle-pw');
            if (pwInput.type === 'password') {
                pwInput.type = 'text';
                btn.textContent = 'HIDE';
            } else {
                pwInput.type = 'password';
                btn.textContent = 'SHOW';
            }
        }
    </script>
</body>
</html>