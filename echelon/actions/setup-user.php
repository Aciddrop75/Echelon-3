<?php
$auth_user_here = false;
$pagination = false;
$b3_conn = false;
require '../inc.php';

if(!$allow_registration) { // if the admin has disabled registration
	sendBack('Registration is currently disabled, please contact the site admin.');
}

// set and clean vars of unwanted materials
$username = cleanvar(filter_input(INPUT_POST, 'username'));
$display = cleanvar(filter_input(INPUT_POST, 'display'));
$pw1 = cleanSecret(filter_input(INPUT_POST, 'pw1')); // passwords are never HTML-encoded
$pw2 = cleanSecret(filter_input(INPUT_POST, 'pw2'));

$key = cleanvar(filter_input(INPUT_POST, 'key'));
$email = cleanvar(filter_input(INPUT_POST, 'email'));

if($pw1 != $pw2) { // if the passwords don't match send them back
    sendBack('The supplied passwords to do match');
}

// check for empty inputs
emptyInput($display, 'display name');
emptyInput($username, 'username');
emptyInput($pw1, 'your new password');

// the same password rules as everywhere else (the browser only suggests them, the server decides)
if(!testPW($pw1)) {
    sendBack('Your new password contains illegal characters: = \' " or space');
}
if(!$mem->pwStrength($pw1, $min_pw_len)) {
    sendBack('The password you supplied is not strong enough, a password must be at least '. $min_pw_len .' characters long and mix upper and lower case letters, numbers or symbols.');
}
if(strlen($username) > 32 || strlen($display) > 32) {
    sendBack('The username and display name can be 32 characters at most.');
}

// check the new email address is a valid email address
if(!filter_var($email,FILTER_VALIDATE_EMAIL)) {
    sendBack('That email address is not valid');
}

## Check if key and email are valid ##
$valid_key = $dbl->verifyRegKey($key, $email, $key_expire);
if(!$valid_key) { // if the key sent is a valid one
    sendBack('The key or email you submitted are not valid.');
}

## Add user to users table ##
// generate a new salt for the user
$salt = genSalt();

// the password is stored as a bcrypt hash
$password = hashNewPassword($pw1);

$results = $dbl->getGroupAndIdWithKey($key); // find the permissions for the user that are assoc with the sent key
$group = $results[0]; // perms for user
$admin_id = $results[1]; // id of the admin who added this user

// username, display, email, password, salt, permissions, admin_id
$result = $dbl->addUser($username, $display, $email, $password, $salt, $group, $admin_id);
if($result == false) { // if user was not added to the Db
    sendBack('There was an error, account not setup.');
}
	
## Update user_keys table to deactive key ##
$update = $dbl->deactiveKey($key);

// If we have gotten this far then nothing should of gone wrong so we send backa good message
set_good('Your account has been created, you can now login.');
send('../login.php');
exit;