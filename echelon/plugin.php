<?php
$page = "plugin";
$page_title = "Plugin Page";
$auth_name = 'login';
$b3_conn = true; // this page needs to connect to the B3 database
$pagination = false; // this page requires the pagination part of the footer
$query_normal = false;
require 'inc.php';

$plugin = (string) filter_input(INPUT_GET, 'pl');

// no plugin named, or one that is not switched on for this game (eg. after changing game): go to the dashboard
// instead of a blank page
if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $plugin) || !isset($plugins_class) || !isset($plugins_class[$plugin])) {
    if($plugin !== '') {
        set_error('The '. htmlspecialchars($plugin, ENT_QUOTES) .' plugin is not turned on for this game.');
    }
    send('index.php');
    exit;
}
	
$varible = NULL;
if(isset($_GET['v']))
    $varible = cleanvar($_GET['v']);
	
$page = $plugin; // name of the page is the plugin name

$Cplug = $plugin::getInstance();

$page_title = $Cplug->getTitle(); // get the page title from the title of the plugin

## Require Header ##	
require 'inc/header.php';

if($mem->reqLevel($Cplug->getPagePerm())) // name of the plugin is also the name of the premission associated with it
    echo $Cplug->returnPage($varible); // return the relevant page information for this plugin

require 'inc/footer.php'; 
?>