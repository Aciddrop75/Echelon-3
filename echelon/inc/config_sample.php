<?php
if (!empty(($_SERVER['SCRIPT_FILENAME'] ?? null)) && "config.php" == basename(($_SERVER['SCRIPT_FILENAME'] ?? null))) {
    die ("Please do not load this page directly. Thanks!"); // do not edit
}

##### Start Editing From below here #####
define("DB_CON_ERROR_SHOW", TRUE); // show DB connection error if any (values: TRUE/FALSE)
define("DB_B3_ERROR_ON", TRUE); // show detailed error messages on B3 DB query failure (values TRUE/FALSE)
#############
## General ##
$path = "/echelon/"; // path to echelon from root of web directory. include starting and trailing (eg. "/echelon/" )
define("PATH", $path);

## Connection info to connect to the database containing the echelon tables
define("DBL_HOSTNAME", "127.0.0.1"); // hostname of where the server is located
define("DBL_USERNAME", "echelon"); // username that can connect to that DB
define("DBL_PASSWORD", "ECHELON_PASSWORD"); // Password for that user
define("DBL_DB", "echelon"); // database name

#############################
///// IGNORE BELOW HERE /////
define("SALT", '14_CHAR_GIBBERISH'); // do not change ever, this is salt for hashes

$supported_games = array( // supported games
    "q3a" => "Quake 3 Arena", 
    "cod" => "Call of Duty", 
    "cod2" => "Call of Duty 2", 
    "cod4" => "Call of Duty 4 MW", 
    "cod5" => "Call of Duty: World at War", 
    "iourt41" => "Urban Terror", 
    "wop" => "World of Padman"
);

// OPTIONAL: the GitHub repository whose releases Settings > Updates installs. Only change it if you run your own fork.
// define("ECH_UPDATE_REPO", "Aciddrop75/Echelon-3");

// OPTIONAL: addresses of reverse proxies / load balancers whose X-Forwarded-For header may be believed when working out a
// visitor's IP address (single addresses or ranges). By default only a proxy on the same machine or a private network is trusted.
// Set it when a public proxy such as Cloudflare sits in front of Echelon; use array() to never trust the header.
// define("ECH_TRUSTED_PROXIES", array("203.0.113.10", "173.245.48.0/20"));

// OPTIONAL: fixed address of this Echelon (used in e-mailed links instead of the address the visitor typed).
// define("ECH_BASE_URL", "https://echelon.example.com/echelon/");

// Do not touch this varible
define("INSTALLED", 'yes');

// Do not touch this varible either
define("SES_SALT", '6CHAR_GIBBERISH');

// OPTIONAL settings (the defaults live in inc/defaults.php). Uncomment to change them.
// NOTE: the log file needs to be writable by the website user. It is rotated at 1 MB.
// define("ECH_LOG", __DIR__."/../lib/log.txt");
// define("ECH_DEBUG", false);          // true = show PHP warnings on screen while troubleshooting (never on a live site)
// define("MAP_PK3_DIR", "/home/urt/.q3a/q3ut4"); // folder(s) with your map .pk3 files (a path, or an array of paths); the normal way is Settings > Maps & World Map > Game folders (default: the folder of the Mapcycle File)
// define("B3_DB_CHARSET", "utf8mb4");  // charset of your B3 database if it is not latin1/utf8

// ProxyCheck.io Key
define("PROXYCHECKioKEY", "HASH_KEY_HERE");


// E-mail settings - see the notes in install/config.txt. Leave smtp_host empty to use PHP mail().
if(!isset($email_config)) {
    $email_config = array();
    $email_config['board_email'] = 'echelon@example.com';       // the From address - a real mailbox on your mail server
    $email_config['board_contact_name'] = 'Echelon';            // the sender name
    $email_config['admin_email'] = 'you@example.com';           // replies go here
    $email_config['email_enable'] = true;                       // turn email on/off  (true/false)

    $email_config['smtp_host'] = '';                            // e.g. 'mail.example.com' (empty = PHP mail())
    $email_config['smtp_port'] = '587';                         // 587 = STARTTLS, 465 = SSL, 25 = plain
    $email_config['smtp_secure'] = '';                          // '' = automatic, 'ssl' = implicit SSL
    $email_config['smtp_username'] = '';                        // the mailbox login (usually the full address)
    $email_config['smtp_password'] = '';
    $email_config['smtp_auth_method'] = 'LOGIN';                // LOGIN or PLAIN
    $email_config['smtp_verify_peer'] = true;                   // false only for a self-signed certificate
    $email_config['smtp_verify_peer_name'] = true;
    $email_config['smtp_allow_self_signed'] = false;
}

if(!isset($getipintel_email)) {
    $getipintel_email = "SOMETHING@mail.com";
}

# server_action_path should contain ending slash. path must have Write permissions.
$server_action_path = "../../echelonv1/files/";
#define("SERVER_ACTION_PATH", $server_action_path);
# the map cycle file. must have Write permissions.
$mapcycleFile = "../../echelonv1/files/mapcycle.txt";
#define("MAPCYCLE_FILE", $mapcycleFile);
