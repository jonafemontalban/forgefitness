<?php
require_once __DIR__ . '/php/bootstrap.php';

if (!function_exists('imagecreatetruecolor')) {
    http_response_code(500);
    exit('GD library is not enabled.');
}

// No 0/O/1/I so people do not mix them up
$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
$len   = 6;
$code  = '';
for ($i = 0; $i < $len; $i++) {
    $code .= $chars[random_int(0, strlen($chars) - 1)];
}
$_SESSION['captcha'] = $code;   // the answer lives on the SERVER only

$w = 200;
$h = 60;
$img = imagecreatetruecolor($w, $h);
$bg  = imagecolorallocate($img, 245, 245, 240);
imagefilledrectangle($img, 0, 0, $w, $h, $bg);

// Noise lines
for ($i = 0; $i < 7; $i++) {
    $c = imagecolorallocate($img, random_int(80, 200), random_int(80, 200), random_int(80, 200));
    imageline($img, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $c);
}

// Each letter is drawn small, then stretched to a random size and height
for ($i = 0; $i < $len; $i++) {
    $tmp  = imagecreatetruecolor(14, 18);
    $tbg  = imagecolorallocate($tmp, 245, 245, 240);
    imagefilledrectangle($tmp, 0, 0, 14, 18, $tbg);
    $fg   = imagecolorallocate($tmp, random_int(0, 90), random_int(0, 90), random_int(0, 90));
    imagestring($tmp, 5, 2, 1, $code[$i], $fg);
    imagecopyresampled($img, $tmp, 12 + $i * 30, random_int(4, 10), 0, 0, random_int(24, 29), random_int(38, 46), 14, 18);
    imagedestroy($tmp);
}

// Noise dots
for ($i = 0; $i < 150; $i++) {
    $c = imagecolorallocate($img, random_int(0, 200), random_int(0, 200), random_int(0, 200));
    imagesetpixel($img, random_int(0, $w - 1), random_int(0, $h - 1), $c);
}

header('Content-Type: image/png');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
imagepng($img);
imagedestroy($img);