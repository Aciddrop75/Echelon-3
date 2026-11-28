<?php
$auth_name = 'login';
require '../inc.php';

// The sign out link carries the session's CSRF token, so another website can not sign you out
// by embedding this address in an image or a link. A missing/wrong token just returns to the site.
$sent = $_GET['csrf'] ?? '';
if (is_string($sent) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent)) {
    $ses->logout(); // logut user
    send('../login.php'); // send back to login back
    exit;
}

send('../index.php');
exit;
