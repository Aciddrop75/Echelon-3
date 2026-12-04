<?php
$auth_name = 'edit_user';
$b3_conn = true; // this page needs to connect to the B3 database
require '../inc.php';

if(filter_input(INPUT_POST, 't') == 'del') : // delete user

    ## get and clean vars ##
    $token = cleanvar(filter_input(INPUT_POST, 'token'));
    $id = cleanvar(filter_input(INPUT_POST, 'id'));

    ## check numeric id ##
    if(!is_numeric($id)) {
        sendBack('Invalid data sent, request aborted');
    }

    # verify token #
    if(!verifyFormToken('del'.$id, $tokens)) {
        ifTokenBad('Delete Echelon User');
    }

    if((int) $id === (int) $mem->id) {
        sendBack('You cannot delete your own account.');
    }

    // a user who is more powerful than you are can not be deleted by you
    $target = $dbl->getUserDetailsEdit((int) $id);
    if($target === false || !canAssignGroup($dbl, (int) $target[3])) {
        sendBack('You can only delete users whose group has no more permissions than your own.');
    }

    $result = $dbl->delUser($id);
    if($result) {
        sendGood('User has been deleted');
    }
    else {
        sendBack('There is a problem. The user has not been deleted');
    }

    exit;

elseif(filter_input(INPUT_POST, 'ad-edit-user')): // admin edit user

    ## get and clean vars ##
    $username = cleanvar(filter_input(INPUT_POST, 'username'));
    $display = cleanvar(filter_input(INPUT_POST, 'display'));
    $email = cleanvar(filter_input(INPUT_POST, 'email'));
    $group = cleanvar(filter_input(INPUT_POST, 'group'));
    $resetpassword = 'false';
    // it only comes through if it was checked, then the value is the "value" set on the checkbox
    if((filter_input(INPUT_POST, 'resetpassword'))) {
        $resetpassword = cleanvar(filter_input(INPUT_POST, 'resetpassword'));
    }
    $id = cleanvar(filter_input(INPUT_POST, 'id'));

    ## check numeric id ##
    if(!is_numeric($id)) {
        sendBack('Invalid data sent, request aborted');
    }

    # verify token #
    if(!verifyFormToken('adedituser', $tokens)) {
        ifTokenBad('Edit Echelon User');
    }

    // nobody can lift an account above their own level, change their own group, or edit someone more powerful
    $target = $dbl->getUserDetailsEdit((int) $id);
    if($target === false) {
        sendBack('That user does not exist.');
    }
    if(!ctype_digit((string) $group) || !canAssignGroup($dbl, (int) $group) || !canAssignGroup($dbl, (int) $target[3])) {
        sendBack('You can only work with groups that have no more permissions than your own.');
    }
    if((int) $id === (int) $mem->id && (int) $group !== (int) $target[3]) {
        sendBack('You cannot change the group of your own account.');
    }

    $temp_pw = null;
    $result = $dbl->editUser($id, $username, $display, $email, $group, $resetpassword, $temp_pw);

    if($result) {
        if($temp_pw !== null) { // shown once: it is not stored anywhere in clear text
            sendGood(echClean($display)."'s information has been updated. The new temporary password is <code>".htmlspecialchars($temp_pw, ENT_QUOTES)."</code> - give it to the user now, it is not shown again. They should change it under My Account.");
        }
        sendGood(echClean($display)."'s information has been updated.");
    }
    else {
        sendBack('There is a problem. The user information has not been changed.');
    }

    exit;
	        
else :
    set_error('You cannot view this page directly');
    send('sa.php');

endif;
