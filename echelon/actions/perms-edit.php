<?php
$auth_name = 'edit_perms';
require '../inc.php';
##

function getPostsPerms($posts) {

    $data = array();
    foreach($posts as $key => $value) : // get all the checkboxes values and put into an array

        if($value == 'on') { // if checked
            $data[$key] = true; // its true
        }
        else {
            $data[$key] = false;
        }

    endforeach;

    return $data;

} // end function getPostsPerms

if(filter_input(INPUT_GET, 't') == 'add') : // add group perms

    # verify token #
    if(!verifyFormToken('perm-group-add', $tokens)) {
        ifTokenBad('Add group');
    }

    $name = cleanvar(filter_input(INPUT_POST, 'g-name'));

    $data = getPostsPerms(filter_input_array(INPUT_POST));

    $perms_list = $dbl->getPermissions(false); // get a full list of all perms (without desc)

    $list = '';
    $not_mine = array();
    foreach($perms_list as $perm) : // compare the two lists and create a common list of perms
        $perm_id = $perm['id'];
        $perm_name = $perm['name'];

        if(array_key_exists($perm_name, $data) && $data[$perm_name]) {
            $list .= $perm_id . ',';
            if(empty($_SESSION['perms'][$perm_name])) { $not_mine[] = $perm_name; }
        }

    endforeach;

    // a group can not be given a permission that the person making it does not have
    if($not_mine) {
        sendBack('You can only give a group permissions that you have yourself. Not allowed: ' . htmlspecialchars(implode(', ', $not_mine), ENT_QUOTES));
    }

    $perms = rtrim($list, ',');

    ## get slug from name ##
    $name = strtolower(trim($name));
    $slug = preg_replace('/[^a-z0-9-]/', '', $name);

    $result = $dbl->addGroup($name, $slug, $perms);

    if(!$result) {
        sendBack('There was a problem creating the new group');
    }
    else {
        sendGood('The group '. $name .' has been created!');
    }

else : // edit group perms

    # verify token #
    if(!verifyFormToken('perm-group-edit', $tokens)) {
        ifTokenBad('Edit Group Permissions');
    }

    $group_id = cleanvar(filter_input(INPUT_GET, 'gid')); // get the group to update from the URL

    ## check numeric id ##
    if(!is_numeric($group_id)) {
        sendBack('Invalid data sent, request aborted');
    }

    $data = getPostsPerms(filter_input_array(INPUT_POST));

    $perms_list = $dbl->getPermissions(false); // get a full list of all perms (without desc)

    // permissions the group already has may stay as they are; a permission can only be ADDED by someone who holds it
    $current = groupPermIds($dbl, $group_id);
    if($current === false) {
        sendBack('That group does not exist.');
    }

    $list = '';
    $not_mine = array();
    foreach($perms_list as $perm) : // compare the two lists and create a common list of perms
        $perm_id = $perm['id'];
        $perm_name = $perm['name'];

        if(array_key_exists($perm_name, $data) && $data[$perm_name]) {
            $list .= $perm_id . ',';
            if(empty($_SESSION['perms'][$perm_name]) && !in_array((string) $perm_id, $current, true)) { $not_mine[] = $perm_name; }
        }

    endforeach;

    if($not_mine) {
        sendBack('You can only give a group permissions that you have yourself. Not allowed: ' . htmlspecialchars(implode(', ', $not_mine), ENT_QUOTES));
    }

    $perms_new = rtrim($list, ',');

    $result = $dbl->setGroupPerms($group_id, $perms_new); // update the DB

    if(!$result) {
        sendBack('There was an error updating the database with the new information');
    }
    else {
        sendGood('Everything has been updated and saved successfully');
    }
	
endif;