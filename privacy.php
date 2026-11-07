<?php
require_once __DIR__ . '/php/bootstrap.php';
require_once __DIR__ . '/php/layout.php';

page_header('Privacy Notice', 'privacy');
?>
<div class="card">
    <h1>Privacy Notice</h1>
    <p class="sub">In line with the Data Privacy Act of 2012 (Republic Act No. 10173).</p>

    <h2>What we collect</h2>
    <p>Your ID number, full name, birthdate, address, email, username, emergency contact number, fitness goal, preferred start date, and optional medical conditions or injuries. We also keep your hashed password, hashed security answers, and a log of account activity (time, IP address and browser) for security.</p>

    <h2>Why we collect it</h2>
    <p>To create and verify your account, manage your membership and payments, contact you in an emergency, and protect the system from unauthorized access.</p>

    <h2>How we protect it</h2>
    <p>Passwords and security answers are stored as one-way hashes. Your emergency contact number and medical notes are encrypted. Only you and authorized staff can see your data, and we do not sell or share it.</p>

    <h2>How long we keep it</h2>
    <p>For as long as your account is active. Security logs are kept so we can investigate attacks.</p>

    <h2>Your rights</h2>
    <p>You may ask to see, correct or delete your personal data by contacting the gym administrator.</p>
</div>
<?php page_footer(); ?>