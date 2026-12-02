<?php
/**
 * config.sample.php - FAKE VALUES, safe to commit.
 * Copy to C:\xampp\forge_private\config.php and fill in real values.
 * Make a key:  php -r "echo base64_encode(random_bytes(32));"
 */
return [
    'app_name' => 'Forge Fitness',
    'base_url' => '/forgefitness',
    'owner_name' => 'Your Namr',
    'site_url' => 'http://localhost',

    'db' => [
        'host' => 'localhost',
        'name' => 'forge_db',
        'user' => 'root',
        'pass' => '',
    ],

    'smtp' => [
        'host'      => 'smtp.gmail.com',
        'port'      => 587,
        'user'      => 'your_email@gmail.com',
        'pass'      => 'your_gmail_app_password',
        'from_name' => 'Forge Fitness',
    ],

    'encryption_key' => 'PASTE_BASE64_32_BYTE_KEY_HERE',

    'log_file' => 'C:/xampp/forge_private/logs/error.log',
];