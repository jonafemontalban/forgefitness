<?php
require_once 'config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($first_name) || empty($last_name) || empty($email) || empty($password) || empty($confirm_password)) {
        $error = "Please fill in all required fields.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters long.";
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $error = "Password must contain at least one uppercase letter.";
    } elseif (!preg_match('/[a-z]/', $password)) {
        $error = "Password must contain at least one lowercase letter.";
    } elseif (!preg_match('/[0-9]/', $password)) {
        $error = "Password must contain at least one number.";
    } elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $error = "Password must contain at least one special character (for example: @, #, !, or $).";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        try {
            $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
            $checkStmt->execute([':email' => $email]);

            if ($checkStmt->fetch()) {
                $error = "Email address is already registered.";
            } else {
                $password_hash = password_hash($password, PASSWORD_DEFAULT);

                $insertStmt = $pdo->prepare("
                    INSERT INTO users (first_name, last_name, email, phone, password_hash) 
                    VALUES (:first_name, :last_name, :email, :phone, :password_hash)
                ");

                $inserted = $insertStmt->execute([
                    ':first_name'    => $first_name,
                    ':last_name'     => $last_name,
                    ':email'         => $email,
                    ':phone'         => !empty($phone) ? $phone : null,
                    ':password_hash' => $password_hash
                ]);

                if ($inserted) {
                    $success = "Registration successful! You can now log in.";
                } else {
                    $error = "Registration failed. Please try again.";
                }
            }
        } catch (PDOException $e) {
            $error = "Database Error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forge — Join Now</title>
    <link href="https://fonts.googleapis.com/css2?family=Teko:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background-color: #0d0d0e; color: #ffffff; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .register-card { display: flex; width: 100%; max-width: 1000px; min-height: 620px; background-color: #1a1c1e; border-radius: 24px; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.7); border: 1px solid #2a2d32; }
        .hero-section { flex: 1; background: linear-gradient(135deg, rgba(0, 0, 0, 0.75) 0%, rgba(0, 0, 0, 0.85) 100%), url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?q=80&w=1200&auto=format&fit=crop'); background-size: cover; background-position: center; padding: 48px; display: flex; flex-direction: column; justify-content: space-between; border-right: 1px solid #2a2d32; }
        .brand-title { font-family: 'Teko', sans-serif; font-size: 42px; letter-spacing: 2px; line-height: 1; }
        .brand-title span { color: #ccff00; }
        .brand-subtitle { font-size: 11px; color: #8e95a2; letter-spacing: 2px; text-transform: uppercase; margin-top: 4px; }
        .big-stat { font-family: 'Teko', sans-serif; font-size: 100px; font-weight: 700; color: #ccff00; line-height: 0.85; margin-bottom: 12px; text-shadow: 0 0 30px rgba(204, 255, 0, 0.25); }
        .hero-desc { font-size: 13px; color: #b3b9c4; max-width: 380px; line-height: 1.5; text-transform: uppercase; letter-spacing: 0.5px; }
        .copyright { font-size: 11px; color: #5c626d; }
        .form-section { flex: 1; padding: 32px 40px; display: flex; align-items: center; justify-content: center; background-color: #141517; }
        .inner-form-box { width: 100%; max-width: 420px; background-color: #1e2024; padding: 32px; border-radius: 20px; border: 1px solid #2d3036; box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.05); }
        .gym-header-badge { display: inline-block; background: rgba(204, 255, 0, 0.1); color: #ccff00; font-size: 10px; font-weight: 700; letter-spacing: 1.5px; padding: 4px 10px; border-radius: 6px; text-transform: uppercase; margin-bottom: 12px; border: 1px solid rgba(204, 255, 0, 0.2); }
        .form-title { font-size: 26px; font-weight: 800; letter-spacing: -0.5px; margin-bottom: 4px; color: #ffffff; }
        .form-subtitle { font-size: 12px; color: #8e95a2; margin-bottom: 20px; line-height: 1.4; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .input-group { margin-bottom: 12px; }
        .input-group label { display: block; font-size: 10px; font-weight: 700; text-transform: uppercase; color: #a0a7b5; margin-bottom: 4px; letter-spacing: 1px; }
        .input-control { width: 100%; background-color: #121315; border: 1px solid #2d3036; padding: 10px 12px; border-radius: 8px; color: #ffffff; font-size: 13px; outline: none; transition: border-color 0.2s; }
        .input-control:focus { border-color: #ccff00; }

        /* Added only for the password eye icons */
        .password-wrapper { position: relative; }
        .password-wrapper .input-control { padding-right: 42px; }
        .toggle-password { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; color: #8e95a2; cursor: pointer; font-size: 16px; padding: 4px; line-height: 1; }
        .toggle-password:hover { color: #ccff00; }

        .terms-group { display: flex; align-items: center; gap: 8px; font-size: 11px; color: #8e95a2; margin-bottom: 16px; margin-top: 4px; }
        .terms-group a { color: #ccff00; text-decoration: none; }
        .submit-btn { width: 100%; background-color: #ccff00; color: #000000; border: none; padding: 13px; border-radius: 10px; font-weight: 800; font-size: 13px; text-transform: uppercase; letter-spacing: 1px; cursor: pointer; box-shadow: 0 0 20px rgba(204, 255, 0, 0.35); transition: transform 0.1s, box-shadow 0.2s; }
        .submit-btn:hover { box-shadow: 0 0 30px rgba(204, 255, 0, 0.55); }
        .submit-btn:active { transform: scale(0.98); }
        .login-footer { text-align: center; font-size: 12px; color: #8e95a2; margin-top: 16px; }
        .login-footer a { color: #ccff00; font-weight: 700; text-decoration: none; }
        .alert-error { background-color: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 10px; border-radius: 8px; font-size: 12px; margin-bottom: 16px; }
        .alert-success { background-color: rgba(34, 197, 94, 0.15); border: 1px solid #22c55e; color: #86efac; padding: 10px; border-radius: 8px; font-size: 12px; margin-bottom: 16px; }
        @media (max-width: 850px) { .register-card { flex-direction: column; } .hero-section { padding: 32px; min-height: 220px; } .big-stat { font-size: 70px; } }
    </style>
</head>
<body>
    <div class="register-card">
        <div class="hero-section">
            <div>
                <div class="brand-title">FORGE<span>.</span></div>
                <div class="brand-subtitle">Fitness & Strength Club</div>
            </div>
            <div>
                <div class="big-stat">JOIN THE CLUB</div>
                <p class="hero-desc">Get full access to all equipment, personal training modules, and class schedules.</p>
            </div>
            <div class="copyright">&copy; <?php echo date('Y'); ?> Forge Fitness. All rights reserved.</div>
        </div>

        <div class="form-section">
            <div class="inner-form-box">
                <div>
                    <span class="gym-header-badge">New Membership</span>
                    <h2 class="form-title">START YOUR JOURNEY</h2>
                    <p class="form-subtitle">Create an account to join the community and track your fitness goals.</p>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="alert-error"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                    <div class="alert-success"><?php echo htmlspecialchars($success); ?></div>
                <?php endif; ?>

                <form action="register.php" method="POST">
                    <div class="grid-2">
                        <div class="input-group">
                            <label for="first_name">First Name</label>
                            <input type="text" id="first_name" name="first_name" placeholder="John" class="input-control" required>
                        </div>
                        <div class="input-group">
                            <label for="last_name">Last Name</label>
                            <input type="text" id="last_name" name="last_name" placeholder="Doe" class="input-control" required>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="input-group">
                            <label for="email">Email Address</label>
                            <input type="email" id="email" name="email" placeholder="you@example.com" class="input-control" required>
                        </div>
                        <div class="input-group">
                            <label for="phone">Phone (Optional)</label>
                            <input type="text" id="phone" name="phone" placeholder="09123456789" class="input-control">
                        </div>
                    </div>

                    <div class="input-group">
                        <label for="password">Password</label>
                        <div class="password-wrapper">
                            <input type="password" id="password" name="password" placeholder="Create a password" class="input-control" minlength="8" autocomplete="new-password" required aria-describedby="password-requirements">
                            <button type="button" class="toggle-password" data-target="password" aria-label="Show password" aria-pressed="false">👁</button>
                        </div>

                        <div id="password-requirements" style="display:none; font-size:11px; color:#8e95a2; line-height:1.8; margin-top:8px;">
                            <div id="req-length">○ At least 8 characters</div>
                            <div id="req-upper">○ One uppercase letter (A-Z)</div>
                            <div id="req-lower">○ One lowercase letter (a-z)</div>
                            <div id="req-number">○ One number (0-9)</div>
                            <div id="req-special">○ One special character (e.g. @, #, !)</div>
                            <div id="req-success" style="display:none; color:#ccff00;">✓ All password requirements met!</div>
                        </div>
                    </div>

                    <div class="input-group">
                        <label for="confirm_password">Confirm Password</label>
                        <div class="password-wrapper">
                            <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter password" class="input-control" autocomplete="new-password" required>
                            <button type="button" class="toggle-password" data-target="confirm_password" aria-label="Show confirm password" aria-pressed="false">👁</button>
                        </div>
                    </div>

                    <div class="terms-group">
                        <input type="checkbox" id="terms" name="terms" required>
                        <label for="terms" style="margin-bottom:0;">I agree to the <a href="#">Terms & Conditions</a></label>
                    </div>

                    <button type="submit" class="submit-btn">CREATE ACCOUNT</button>
                </form>

                <div class="login-footer">
                    Already a member? <a href="login.php">Log In</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        const passwordInput = document.getElementById('password');
        const requirements = document.getElementById('password-requirements');
        const successMessage = document.getElementById('req-success');

        const passwordRules = [
            {
                id: 'req-length',
                text: 'At least 8 characters',
                test: value => value.length >= 8
            },
            {
                id: 'req-upper',
                text: 'One uppercase letter (A-Z)',
                test: value => /[A-Z]/.test(value)
            },
            {
                id: 'req-lower',
                text: 'One lowercase letter (a-z)',
                test: value => /[a-z]/.test(value)
            },
            {
                id: 'req-number',
                text: 'One number (0-9)',
                test: value => /[0-9]/.test(value)
            },
            {
                id: 'req-special',
                text: 'One special character (e.g. @, #, !)',
                test: value => /[^A-Za-z0-9]/.test(value)
            }
        ];

        function updateRequirements() {
            const value = passwordInput.value;

            if (value.length === 0) {
                requirements.style.display = 'none';

                passwordRules.forEach(rule => {
                    document.getElementById(rule.id).style.display = 'none';
                });

                successMessage.style.display = 'none';
                return;
            }

            requirements.style.display = 'block';
            successMessage.style.display = 'none';

            // Show only the first requirement that has not been met.
            const nextRule = passwordRules.find(rule => !rule.test(value));

            passwordRules.forEach(rule => {
                document.getElementById(rule.id).style.display = 'none';
            });

            if (nextRule) {
                const item = document.getElementById(nextRule.id);
                item.textContent = '○ ' + nextRule.text;
                item.style.display = 'block';
                item.style.color = '#8e95a2';
            } else {
                successMessage.style.display = 'block';
            }
        }

        passwordInput.addEventListener('focus', updateRequirements);
        passwordInput.addEventListener('input', updateRequirements);

        passwordInput.addEventListener('blur', function () {
            if (passwordInput.value.length === 0) {
                requirements.style.display = 'none';
            }
        });

        // Added: Show/hide password for both password fields.
        document.querySelectorAll('.toggle-password').forEach(button => {
            button.addEventListener('click', function () {
                const target = document.getElementById(this.dataset.target);
                const isHidden = target.type === 'password';

                target.type = isHidden ? 'text' : 'password';
                this.textContent = isHidden ? '◉' : '👁';
                this.setAttribute('aria-pressed', String(isHidden));
                this.setAttribute(
                    'aria-label',
                    isHidden ? 'Hide password' : 'Show password'
                );
            });
        });
    </script>
</body>
</html>