<?php
$auth_name = 'login';
require '../inc.php';

csrfCheck();

// set vars
$display = cleanvar(filter_input(INPUT_POST, 'name'));
$email = cleanvar(filter_input(INPUT_POST, 'email'));
$cur_pw = cleanSecret(filter_input(INPUT_POST, 'password')); // passwords are never HTML-encoded
$change_pw = filter_input(INPUT_POST, 'change-pw'); // password is being hashed no need to validate
$timezone = cleanvar(filter_input(INPUT_POST, 'timezone')); 

$pass1 = (string) filter_input(INPUT_POST, 'pass1');
$pass2 = (string) filter_input(INPUT_POST, 'pass2');

if($pass1 !== '') { // check to see if the password is to be changed

    if(!testPW($pass1)) {
        sendBack('Your new password contains illegal characters: = \' " or space');
    }

    if($pass1 != $pass2) { // if the passwords don't match send them back
        sendBack('The supplied passwords to do match');
    }

    emptyInput($pass1, 'your new password');
    $is_change_pw = true; // this is a change password request aswell

} else { // this request requires no password change
    $is_change_pw = false;
}

// check for empty inputs
emptyInput($display, 'display name');
emptyInput($email, 'email');
emptyInput($cur_pw, 'your current password');

// check the new email address is a valid email address
if(!filter_var($email,FILTER_VALIDATE_EMAIL)) {
    sendBack('That email is not valid');
}

// the time zone must be a real PHP time zone (or empty to use the site default)
if($timezone !== '' && !in_array($timezone, timezone_identifiers_list(), true)) {
    sendBack('That time zone is not valid. Use a name like Europe/Berlin or America/New_York.');
}

// every change on this page needs the current password
$mem->reAuthUser($cur_pw, $dbl);

// check to see by comparing to session vars if the display name and email have been changed
if($display != $mem->name || $email != $mem->email || $timezone != $_SESSION['timezone']) { // sent display name does not match session and same with email
    $is_change_display_email = true; // this is a change request
}
else {
    $is_change_display_email = false; // this is not a change request
}

// if display/email not changed and its not a change pw request then return
if( (!$is_change_display_email) && (!$is_change_pw) ) {
    sendBack('You didn\'t change anything, so Echelon has done nothing');
}

## Query Section ##

if($is_change_display_email) : // if the display or email have been altered edit them if not skip this section
    // update display name and email
    $results = $dbl->editMe($display, $email, $timezone, $mem->id);
    if(!$results) { // if false (if nothing happened)
        sendBack('There was an error updating your email and display name');
    } else { // its been changed so we must update the session vars
        $_SESSION['email'] = $email;
        $_SESSION['name'] = $display;
        $_SESSION['timezone'] = $timezone;
        $mem->setName($display);
        $mem->setEmail($email);
    }
endif;

## if a change pw request ##
if($is_change_pw) : 

    $result = $mem->genAndSetNewPW($pass1, $mem->id, $min_pw_len); // function to generate and set a new password

    if(is_string($result)) { // result is either true (success) or an error message (string)
        sendBack($result);
    }
endif;

 ## return good ##
sendGood('Your user information has been successfully updated');
