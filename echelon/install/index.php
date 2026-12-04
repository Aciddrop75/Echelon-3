<?php
	## Never let this wizard run again on a site that is already set up (it would overwrite the config).
	## Only the POST that installs is refused, so the page that shows the new admin login still works.
	$cfgfile = __DIR__ . '/../inc/config.php';
	if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && is_file($cfgfile)
		&& preg_match('/define\(\s*["\']INSTALLED["\']\s*,\s*["\']yes["\']/', (string) file_get_contents($cfgfile))) {
		http_response_code(403);
		die('Echelon is already installed. Delete the install folder from the server.');
	}
	error_reporting(E_ALL ^ E_NOTICE); // show all errors but notices
	
	## since the setup isn't done yet, define these values as garbage for now
	define("SES_SALT", '00001111');
	define("SALT", '00001111');
        define("INSTALLED", 'no');
        
	require '../inc/functions.php';
	require '../inc/mail.php';
	require '../classes/session-class.php';
	require '../classes/members-class.php';
        
	## fire up the Sessions ##
	$ses = new Session(); // create Session instance
	$ses->sesStart('install_echelon'); // start session (name 'echelon', 0 => session cookie, path is echelon path so no access allowed oustide echelon path is allowed)
	
	if(filter_input(INPUT_GET, 't') == 'install' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') :

            ## find the Echelon directory ##
            $install_dir = ($_SERVER['SCRIPT_NAME'] ?? null);
            $echelon_dir = preg_replace('#install/index.php#', '', $install_dir);

            ## Create an Echelon salt 
            $ech_salt = genSalt(16);
            $ses_salt = randPass(6);

            ## Get the form information ##
            $email = cleanvar(filter_input(INPUT_POST, 'email'));
            $db_host = cleanPlain(filter_input(INPUT_POST, 'db-host'));
            $db_user = cleanPlain(filter_input(INPUT_POST, 'db-user'));
            $db_pass = cleanSecret(filter_input(INPUT_POST, 'db-pass')); // a password is used exactly as typed
            $db_name = cleanPlain(filter_input(INPUT_POST, 'db-name'));

            emptyInput($email, 'your email address');
            emptyInput($db_host, 'database hostname');
            emptyInput($db_user, 'database username');
            emptyInput($db_name, 'database name');

            // check the new email address is a valid email address
            if(!filter_var($email,FILTER_VALIDATE_EMAIL)) {
                sendBack('That email is not valid');
            }

            ## test connection is to the Db works ##
            define("DBL_HOSTNAME", $db_host); // hostname of where the server is located
            define("DBL_USERNAME", $db_user); // username that can connect to that DB
            define("DBL_PASSWORD", $db_pass); // Password for that user
            define("DBL_DB", $db_name); // name of the database to connect to
            define("DB_CON_ERROR_SHOW", TRUE);

            // start connectionn to the DB
            require '../classes/dbl-class.php';
            $dbl = DBL::getInstance(true); // test connection if it fails then it dies (install test is true)

            if($dbl->install_error != NULL) {
                sendBack($dbl->install_error);
            }

            ## Read Config ##
            $file_read = 'config.txt';
            $file_write = 'config.php';

            if(file_exists($file_read)) :

                if(is_readable($file_read)) {

                    $fr = fopen($file_read, 'r');

                    // Values are written inside single quotes, where only \ and ' mean anything, so a host name, user name or
                    // password can contain any character without being able to change the code in the file. (str_replace,
                    // not preg_replace: a $1 or \1 in a password must not be treated as a back-reference.)
                    $q = function ($v) { return addcslashes((string) $v, "'\\"); };
                    $from = array('%ech_path%', '%ech_salt%', '%db_host%', '%db_user%', '%db_pass%', '%db_name%', '%ses_salt%');
                    $to = array($q($echelon_dir), $q($ech_salt), $q($db_host), $q($db_user), $q($db_pass), $q($db_name), $q($ses_salt));

                    while (!feof($fr)) :

                        ## get the line
                        $config = fgets($fr, 512); 

                        ## replace anything that needs to be replaced
                        $config = str_replace($from, $to, (string) $config);

                        ## write config ##
                        if(file_exists($file_write)) :

                            if(is_writeable($file_write)) :

                                $fw = fopen($file_write, "a");

                                fwrite($fw, $config);

                                fclose($fw);

                            else:
                                    die("Couldn't write to the config file");

                            endif;

                        else:
                            die("Couldn't find the config file");

                        endif;

                    endwhile;

                    fclose($fr);

                    ## remove the old config if it exists, but only if we have a new one to place
                    if(file_exists($file_write) && file_exists('../inc/config.php')) :
                        if(!unlink('../inc/config.php')) {
                            sendBack('Failed to remove old config file');
                        }
                    endif;

                    if(!rename($file_write, '../inc/config.php')) {
                        sendBack('Failed to move config file');
                    }

                    // the file holds the database password: readable by the owner and the web server group only
                    @chmod('../inc/config.php', 0640);

                } else {
                    if(!is_readable($file_read)) {
                        die('Config file is not readable or writeable');
                    }
                }

            else:
                    die('Config file does not exist');
            endif;


            ## Setup the random information for the original admin user ##
            $user_salt = genSalt(12);
            $user_pw = randPass(10);

            $pass_hash = hashNewPassword($user_pw); // stored as a bcrypt hash

            ## Add user to the database
            $result = $dbl->addUser('admin', 'Admin', $email, $pass_hash, $user_salt, 2, 1);
            if(!$result) {
                sendBack('There was a problem adding the admin user to the admin tables, please check the users table exists in your Echelon database');
            }
                    
            ## Send the admin their email ##
            $body = '<html><body>';
            $body .= '<h2>Echelon Admin User Information</h2>';
            $body .= 'This is the admin user login information.<br />';
            $body .= 'Username: <b>admin</b><br />';	
            $body .= 'Password: <b>' . $user_pw . "</b><br />";
            $body .= 'If you have not already, please entirely remove the install folder from Echelon (/echelon/install/).<br />';
            $body .= 'Thank you for downloading and installing Echelon, <br />';
            $body .= 'The B3 Dev. Team';
            $body .= '</body></html>';

            // send email (no SMTP settings exist yet at install time, so this uses the server's mail program)
            $mailed = echSendMail($email, 'Echelon Admin User Setup', $body, $mail_err);
            $_SESSION['install_mailed'] = $mailed ? 1 : 0;
            if($mailed) {
                set_good('This is your username: admin and your password is: ' . $user_pw);
            } else {
                // the mail could not be sent: show the login on screen instead so nobody is locked out
                set_warning('The login e-mail could not be sent (' . $mail_err . '). WRITE THIS DOWN - username: admin and password: ' . $user_pw . ' (then set up e-mail in inc/config.php).');
            }

            ## Done: the "installed" page shows the login once ##
            send('index.php?t=done');
            exit;

	endif; // end install
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">

    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=iso-8859-1" />
        <title>Echelon 3 Install Package</title>

        <link href="style.css" rel="stylesheet" media="screen" type="text/css" />
    </head>

    <body>

        <div id="wrap">

            <div id="header">
                <h1>Echelon: <small>B3 repository, investigation and control tool</small></h1>
            </div>

            <div id="install-content">

            <?php if(filter_input(INPUT_GET, 't') == 'done') : ?>

                <div id="success">

                    <div class="msg success"><h2>Echelon is Installed</h2></div>

                    <?php errors(); ?>

                    <div id="ilists">

                        <div class="ilist">
                            <h3>Things that are done</h3>
                            <ul>
                                <li>The database information you provided was correct</li>
                                <li>Your config file was written</li>
                                <?php if(!empty($_SESSION['install_mailed'])) : ?>
                                <li>An email was sent, to the email address you supplied, with the user information for your Echelon 'Admin' account</li>
                                <?php else : ?>
                                <li>The e-mail with the login could not be sent: the login is shown above instead. Write it down now, it is not shown again.</li>
                                <?php endif; unset($_SESSION['install_mailed']); ?>
                            </ul>
                        </div>

                        <div class="ilist install-left">
                            <h3>What do I do next?</h3>
                            <ul>
                                <li>You are finished installing Echelon. <span class="imp">Please delete the install directory completely from the Echelon folder.</span> If you did not there are huge security concerns</li>
                                <li>Read the Echelon the <a href="http://echelon.bigbrotherbot.net/help/usage/" title="Learn more about how to use Echelon">how to use Echelon guide</a>.</li>
                                <li>Once you login to Echelon please go the Settings page to config you Echelon site</li>
                                <li><a href="../">ENJOY ECHELON!</a></li>
                            </ul>
                        </div>

                        <br class="clear" />

                    </div><!-- close #ilists -->

                    <p><small>Thank-you for installing Echelon, B3 Dev. Team</small></p>

                </div>

            <?php else : ?>

                <?php errors(); ?>

                <form action="index.php?t=install" method="post">

                    <fieldset>
                        <legend>General information</legend>

                        <div class="float-left">

                            <label>Your Email:</label><?php tooltip('The email to send the login information for your first Echelon user'); ?>
                            <input type="text" name="email" />

                        </div>

                    </fieldset>

                    <fieldset>
                        <legend>Echelon Database Setup</legend>

                        <div class="float-left">

                            <label>Database Host:</label><?php tooltip('The host for the Echelon DB, eg. <strong>localhost</strong> or <strong>mysql.example.com</strong> or <strong>8.8.8.8</strong>'); ?>
                            <input type="text" name="db-host" />

                            <label>Database Username:</label><?php tooltip('Username for the connection; default in setup is <strong>echelon</strong>'); ?>
                            <input type="text" name="db-user" value="echelon" />

                        </div>

                        <div class="float-left install-left">

                            <label>Database Password:</label><?php tooltip('Password for the Echelon database user'); ?>
                            <input type="password" name="db-pass" />

                            <label>Database Name:</label><?php tooltip('Name of the Echelon database, default is <strong>echelon</strong>'); ?>
                            <input type="text" name="db-name" value="echelon" />

                        </div>

                    </fieldset><!-- end db setup fieldset -->

                    <input type="submit" name="install" value="Install Echelon" />

                </form><!-- close install form -->

            <?php endif // close what kind of page ?>

            </div><!-- close #content -->

            <div class="push"></div>

        </div><!-- close #wrap -->

        <div id="footer">
            <p class="links">
                <a href="http://echelon.bigbrotherbot.net/help/" title="Get help with Echelon">Echelon Help</a>
                <a href="http://bigbrotherbot.net/forums/forum/" title="Visit the B3 Forums">B3 Forums</a>
            </p>
        </div>

    <!-- load jQuery off google CDN -->
    <script type="text/javascript" src="../vendor/jquery/jquery.min.js"></script>

    <!-- load main site js -->
    <script src="install.js" type="text/javascript" charset="utf-8"></script>

    </body>

</html>

<?php

?>
