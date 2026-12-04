<?php
#error_reporting(-1);
#ini_set('display_errors', 'On');
#set_error_handler("var_dump");

$auth_name = 'add_user';
$b3_conn = true; // this page needs to connect to the B3 database
require '../inc.php';

## if form is submitted ##	
if(!filter_input(INPUT_POST, 'add-user')) { // if this was not a post request then send back with error 
    sendBack('Please do not access that page directly');
}

## check that the sent form token is corret
if(!verifyFormToken('adduser', $tokens)) { // verify token
    ifTokenBad('Add User');
}

// set email and comment and clean
$email = cleanvar(filter_input(INPUT_POST, 'email'));
$comment = cleanvar(filter_input(INPUT_POST, 'comment'));
$group = cleanvar(filter_input(INPUT_POST, 'group'));

// check the new email address is a valid email address
if(!filter_var($email,FILTER_VALIDATE_EMAIL)) {
    sendBack('That email is not valid');
}

// the new user's group must exist and must not be more powerful than the person adding the user
if(!ctype_digit((string) $group) || !canAssignGroup($dbl, (int) $group)) {
    sendBack('You can only add users to a group that has no more permissions than your own.');
}

// Create a unique key for the user: 40 random hex characters from the operating system's secure random source
$user_key = newKey();

## email user about the key ##
$reg_link = echUrl('register.php?key=' . rawurlencode($user_key) . '&amp;email=' . rawurlencode($email));
$body = '<html><body>';
$body .= '<h2>Echelon User Key</h2>';
$body .= $config['cosmos']['email_header'];
$body .= 'This is the key you will need to use to register on Echelon. 
    <a href="' . $reg_link . '">Register here</a>.<br />';
$body .= 'Registration Key: ' . $user_key . '<br />';
$body .= $config['cosmos']['email_footer'];
$body .= '</body></html>';

// replace %ech_name% in body of email with var from config
$body = preg_replace('#%ech_name%#', $config['cosmos']['name'], $body);
// replace %name%
$body = preg_replace('#%name%#', 'new user', $body);

// send email (a failure does not lose the key - the link is shown so the admin can pass it on)
$mail_ok = echSendMail($email, 'Echelon User Registration', $body, $mail_err);

//echlog("debug", "User-Add " . $user_key . ', ' . $email . ', ' . $comment . ', ' . $group . ', ' . $mem->id);
## run query to add key to the DB ##
$add_user = $dbl->addEchKey($user_key, $email, $comment, $group, $mem->id);
if(!$add_user) {
    sendBack('There was a problem adding the key into the database');
}

// all good send back good message
$reg_off = $allow_registration ? '' : ' Registration is switched off (Settings > Security Settings), so this key will not work until you switch it back on.';
$plain_link = echUrl('register.php?key=' . rawurlencode($user_key) . '&email=' . rawurlencode($email));
if ($mail_ok) {
    sendGood('The key was created and the registration email was sent to ' . htmlspecialchars($email, ENT_QUOTES) . '. Link: ' . htmlspecialchars($plain_link, ENT_QUOTES) . $reg_off);
}
sendGood('The key was created, but the email could not be sent (' . htmlspecialchars((string) $mail_err, ENT_QUOTES) . '). Send this link to the user yourself: ' . htmlspecialchars($plain_link, ENT_QUOTES) . $reg_off);
