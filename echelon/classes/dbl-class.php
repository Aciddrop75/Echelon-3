<?php
if ('dbl-class.php' === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    die ('Please do not load this page directly. Thanks!');
}

/**
 * class DBL
 * desc: File to deal with the connection and all queries to the Echelon Database 
 * note: this is a singleton type class
 *
 * @var object $mysql - the var that stores the connection to the mysql DB
 * @var object $instance - the pointer to the instance of the class
 * @var bool $dbl_error - holds the db errors if any
 * @var string $install_error - holds any installation test connection errors
 * @var bool $install - is this instance to be a install test connection or a full connection
 */ 

class DbL {

    private $mysql = NULL;
    private $install = false;
    public $install_error = NULL;
    private static $instance;

    public $install_erorr = NULL;
    public $dbl_error = false;
    public $error_on = true;
    public $error_msg = "";

    /**
     * Gets the current instance of the class, there can only be one instance (this make the class a singleton class)
     * 
     * @param bool $install - weather or not this is an install test connection
     * @return object $instance - the current instance of the class
     */
    public static function getInstance($install = false) {
        if (!(self::$instance instanceof self)) {
            self::$instance = new self($install);
        }
 
        return self::$instance;
    }
	
    /**
     * Auto run on creation of instance: attempts to connect to the Echelon DB or dies with the mysql error
     */
    private function __construct($install) {

        if(isset($install)) {
            $this->install = $install;
        }

        try { 
            $this->connectDB(); // try to connect to the database

        } catch (Exception $e) {

            if($this->install) { // if this is an install test return message
                $this->install_error = $e->getMessage();
            }
            else {
                die($e->getMessage());
            }

        } // end try/catch

    } // end construct
	
    // Do not allow the clone operation
    private function __clone() { }

    /**
     * Makes the connection to the DB or throws error
     */
    private function connectDB () {
        if($this->mysql instanceof mysqli) { // if it is set/created (default starts at NULL)
            @$this->mysql->close();
        }

        try {
            $this->mysql = new mysqli(DBL_HOSTNAME, DBL_USERNAME, DBL_PASSWORD, DBL_DB);
        } catch (mysqli_sql_exception $e) { // PHP 8.1+ throws on connect failure

            $detail = htmlspecialchars($e->getMessage());

            if($this->install) :
                $error_msg = '<strong>Database Connection Error</strong>
                    <p>'.$detail.'<br />
                    The connection information you supplied is incorrect. Please try again.</p>';

            elseif(DB_CON_ERROR_SHOW) : // only if settings say show to con error, will we show it, else just say error
                $error_msg = '<h3>Database Connection Error</h3> 
                    <p>'.$detail.'<br />
                    Since we have encountered a database error, Echelon is shutting down.</p>';

            else :
                $error_msg = '<h3>Database Problem</h3>
                    <p>Since we have encountered a database error, Echelon is shutting down.</p>';

            endif;

            throw new Exception($error_msg);
        }

    } // end connect
	
    /**
     * __destruct : Destructor for class, closes the MySQL connection
     */
    public function __destruct() {
        if ($this->mysql instanceof mysqli) { // if it is set/created (defalt starts at NULL)
            @$this->mysql->close(); // close the connection
        }
    }
	
    /**
     * Handy Query function
     *
     * @param string $sql - the SQL query to execute
     * @param bool $fetch - fetch the data rows or not
     * @param string $type - type of query this is 
     */
    private function query($sql, $fetch = true, $type = 'select') {

        $results = array('data' => array(), 'num_rows' => 0);

        if($this->dbl_error) {
            return $results;
        }

        try {
            $res = $this->mysql->query($sql);
            $results['num_rows'] = $res->num_rows;
            if($fetch) {
                $results['data'] = $res->fetch_all(MYSQLI_ASSOC);
            }
            $res->free();

        } catch (mysqli_sql_exception $e) {

            $this->dbl_error = true; // there is an error
            $this->error_msg = $this->error_on
                ? "MySQL Query Error (#". $e->getCode() ."): ". htmlspecialchars($e->getMessage())
                : 'We are having some database problems, please check back later.';
            echLog('mysql', $e->getMessage(), $e->getCode());
            return array('data' => array(), 'num_rows' => 0);
        }

        return $results;

    } // end query()

    /***************************

            Start Query Functions

    ****************************/

	
    /**
     * Gets an array of data for the settings form
     *
     * @param string $cat - category of settings to retrieve
     * @return array
     */
    function getSettings() {
        $query = "SELECT name, value FROM ech_config";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->execute();

        $stmt->store_result();
        $stmt->bind_result($name, $value);

        $settings = array();
		
        while($stmt->fetch()) : // get results
            $settings[$name] = $value;
        endwhile;
		
        $stmt->close();
		
        return $settings;
    }
	
    function getGameInfo($game) {
	
        $query = "SELECT id, game, name, name_short, num_srvs, db_host, db_user, db_pw, db_name, plugins FROM ech_games WHERE id = ?";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('i', $game);
        $stmt->execute();

        $stmt->bind_result($id, $game, $name, $name_short, $num_srvs, $db_host, $db_user, $db_pw, $db_name, $plugins);
        $stmt->fetch(); // get results		
        $stmt->close();
		
        $game = array(
            'id' => $id,
            'game' => $game,
            'name' => $name,
            'name_short' => $name_short,
            'num_srvs' => $num_srvs,
            'db_host' => $db_host,
            'db_user' => $db_user,
            'db_pw' => $db_pw,
            'db_name' => $db_name,
            'plugins' => $plugins
        );

        return $game;
    }
    
    /**
     * Update the settings
     *
     * @param string/int $value - the new value for the setting
     * @param string $name - the name of the settings
     * @param string $value_type - whether the value provided is a string or an int
     * @return bool
     */
    function setSettings($value, $name, $value_type) {

        $query = "UPDATE ech_config SET value = ? WHERE name = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param($value_type.'s', $value, $name);
        $stmt->execute();

        $affect = $stmt->affected_rows;
        $stmt->close();

        if($affect > 0) {
            return true;
        }
        else {
            return false;
        }
    }
    
    /**
     * Create or update one setting in ech_config (unlike setSettings() this also works when the value did not
     * change and when the setting does not exist yet).
     */
    function saveSetting($name, $value) {
        $name = (string) $name;
        $value = (string) $value;
        $stmt = $this->mysql->prepare("SELECT COUNT(*) FROM ech_config WHERE name = ?");
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $stmt->bind_result($n);
        $stmt->fetch();
        $stmt->close();
        if ($n > 0) {
            $stmt = $this->mysql->prepare("UPDATE ech_config SET value = ? WHERE name = ?");
        } else {
            $stmt = $this->mysql->prepare("INSERT INTO ech_config (value, name) VALUES (?, ?)");
        }
        $stmt->bind_param('ss', $value, $name);
        $stmt->execute();
        $stmt->close();
        return true;
    }

    /**
     * How many characters one setting can hold (ech_config.value). Older databases still have 255;
     * the database upgrade (installer/sql/echelon-upgrade.sql) raises it to 500.
     *
     * @return int
     */
    function configValueLimit() {
        try {
            $res = $this->mysql->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ech_config' AND COLUMN_NAME = 'value'");
            $row = $res ? $res->fetch_row() : null;
            if ($row && (int) $row[0] > 0) { return (int) $row[0]; }
        } catch (Throwable $e) { /* use the old limit */ }
        return 255;
    }

    /**
     * Widen ech_config.value to 500 characters, for a site that copied the new files over but has not run the
     * database upgrade. The same change the upgrade script makes; harmless to repeat.
     *
     * @return bool true when the column is now (or already was) wide enough
     */
    function widenConfigValue() {
        if ($this->configValueLimit() >= 500) { return true; }
        try {
            $idx = $this->mysql->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ech_config' AND INDEX_NAME = 'i_config'");
            $has = $idx && (int) $idx->fetch_row()[0] > 0;
            $this->mysql->query($has
                ? "ALTER TABLE ech_config DROP INDEX i_config, MODIFY value VARCHAR(500) NOT NULL, ADD INDEX i_config (name, value(100))"
                : "ALTER TABLE ech_config MODIFY value VARCHAR(500) NOT NULL");
        } catch (Throwable $e) {
            echLog('mysql', 'Could not widen ech_config.value: ' . $e->getMessage(), $e->getCode());
            return false;
        }
        return $this->configValueLimit() >= 500;
    }

    /**
     * The map blacklist (table ech_map_blacklist). The table is created on first use when the database upgrade
     * has not been run yet, so a site that only copied the new files keeps working.
     *
     * @return array|null rows name, note, added_by, added_at - or null when the table cannot be read or created
     */
    function getMapBlacklist() {
        for ($try = 0; $try < 2; $try++) {
            try {
                $res = $this->mysql->query("SELECT name, note, added_by, added_at FROM ech_map_blacklist ORDER BY name ASC");
                return $res->fetch_all(MYSQLI_ASSOC);
            } catch (mysqli_sql_exception $e) {
                if ($try === 1 || (int) $e->getCode() !== 1146) { // 1146 = table does not exist
                    echLog('mysql', 'Map blacklist could not be read: ' . $e->getMessage(), $e->getCode());
                    return null;
                }
                try {
                    $this->mysql->query("CREATE TABLE IF NOT EXISTS ech_map_blacklist (name varchar(60) NOT NULL, note varchar(120) NOT NULL DEFAULT '', added_by int(11) NOT NULL DEFAULT 0, added_at int(11) NOT NULL DEFAULT 0, PRIMARY KEY (name)) ENGINE=MyISAM DEFAULT CHARSET=latin1");
                } catch (mysqli_sql_exception $e2) {
                    echLog('mysql', 'Map blacklist table could not be created: ' . $e2->getMessage(), $e2->getCode());
                    return null;
                }
            }
        }
        return null;
    }

    /**
     * Replace the whole map blacklist.
     *
     * @param array $entries list of [name, note]
     * @param int $admin_id the Echelon user who saved the list
     * @return bool
     */
    function setMapBlacklist(array $entries, $admin_id) {
        if ($this->getMapBlacklist() === null) { return false; } // also creates the table when needed
        $now = time();
        $admin_id = (int) $admin_id;
        try {
            $old = array();
            foreach ($this->mysql->query("SELECT name, note FROM ech_map_blacklist")->fetch_all(MYSQLI_ASSOC) as $r) { $old[$r['name']] = $r['note']; }
            $keep = array();
            foreach ($entries as $e) { $keep[(string) $e[0]] = (string) $e[1]; }
            // only what changed is touched: an entry that stays keeps who added it and when
            $del = $this->mysql->prepare("DELETE FROM ech_map_blacklist WHERE name = ?");
            foreach ($old as $name => $note) {
                if (!isset($keep[$name])) { $del->bind_param('s', $name); $del->execute(); }
            }
            $del->close();
            $ins = $this->mysql->prepare("INSERT INTO ech_map_blacklist (name, note, added_by, added_at) VALUES (?, ?, ?, ?)");
            $upd = $this->mysql->prepare("UPDATE ech_map_blacklist SET note = ? WHERE name = ?");
            foreach ($keep as $name => $note) {
                if (!array_key_exists($name, $old)) { $ins->bind_param('ssii', $name, $note, $admin_id, $now); $ins->execute(); }
                elseif ($old[$name] !== $note) { $upd->bind_param('ss', $note, $name); $upd->execute(); }
            }
            $ins->close(); $upd->close();
        } catch (mysqli_sql_exception $e) {
            echLog('mysql', 'Map blacklist could not be saved: ' . $e->getMessage(), $e->getCode());
            return false;
        }
        return true;
    }

    /**
     * Add new settings to Echelon (ech_config)
     *
     * @param string/int $value - the new value for the setting
     * @param string $name - the name of the settings
     * @param string $value_type - whether the value provided is a string or an int
     * @return bool
     */
    function addSettings($value, $name, $value_type) {
        
        $query = "INSERT INTO ech_config (id, value, name) VALUES (NULL, ?, ?)";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param($value_type.'s', $value, $name);
        $stmt->execute();

        $affect = $stmt->affected_rows;
        $stmt->close();

        if($affect > 0) {
            return true;
        }
        else {
            return false;
        }
    }
	
    /**
     * Update game settings
     *
     * @return bool
     */
    function setGameSettings($game, $name, $name_short, $db_user, $db_host, $db_name, $db_pw, $change_db_pw, $plugins) {
		
        $query = "UPDATE ech_games SET name = ?, name_short = ?, db_host = ?, db_user = ?, db_name = ?, plugins = ?";

        if($change_db_pw) { // if the DB password is to be chnaged
            $query .= ", db_pw = ?";
        }

        $query .= " WHERE id = ? LIMIT 1";

        $stmt = $this->mysql->prepare($query) or die('Database Error');
        if($change_db_pw) { // if change DB PW append var
            $stmt->bind_param('sssssssi', $name, $name_short, $db_host, $db_user, $db_name, $plugins, $db_pw, $game);
        }
        else { // else var info not needed in bind_param
            $stmt->bind_param('ssssssi', $name, $name_short, $db_host, $db_user, $db_name, $plugins, $game);
        }
        $stmt->execute();

        // saving without changing anything affects 0 rows but is not a failure: count the row as matched
        if($stmt->affected_rows > 0 || preg_match('/Rows matched: [1-9]/', (string) $this->mysql->info)) {
            return true;
        }
        else {
            return false;
        }
    }
	
    /**
     * The name and Mapcycle File of every game server of every game (used to find the game folders on this machine)
     */
    function getAllServerFiles() {
        $out = array();
        $stmt = $this->mysql->prepare("SELECT name, mapcyclefile FROM ech_servers WHERE mapcyclefile <> ''");
        if (!$stmt) { return $out; }
        $stmt->execute();
        $stmt->bind_result($name, $mapcyclefile);
        while ($stmt->fetch()) { $out[] = array('name' => $name, 'mapcyclefile' => $mapcyclefile); }
        $stmt->close();
        return $out;
    }

    /**
     * Add a Game to the Echelon list
     *
     * @param string $name - name of the game
     * @param string $game - the game type (eg. cod4, cod2, bfbc2)
     * @param string $name_short - short name for the game
     * @param string $db_host - database host
     * @param string $db_user - database user
     * @param string $db_pw - database password
     * @param string $db_name - database name
     * @return bool
     */
    function addGame($name, $game, $name_short, $db_host, $db_user, $db_pw, $db_name) {
        // id, name, game, name_short, num_srvs, db_host, db_user, db_pw, db_name
        $query = "INSERT INTO ech_games (name, game, name_short, num_srvs, db_host, db_user, db_pw, db_name) VALUES(?, ?, ?, 0, ?, ?, ?, ?)";
        $stmt = $this->mysql->prepare($query) or die('Database Error:'. $this->mysql->error);
        $stmt->bind_param('sssssss', $name, $game, $name_short, $db_host, $db_user, $db_pw, $db_name);
        $stmt->execute();

        if($stmt->affected_rows > 0) {
            return true;
        }
        else {
            return false;
        }
    }
	
    function addGameCount() {
        $query = "UPDATE ech_config SET value = (value + 1) WHERE name = 'num_games' LIMIT 1";
        $result = $this->mysql->query($query) or die('Database Error');

        return $result;
    }
	
    function getServers($cur_game) {
        $query = "SELECT id, name, ip, pb_active, rcon_pass, rcon_ip, rcon_port, mapcyclefile, mapcycleurl FROM ech_servers WHERE game = ?";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('i', $cur_game);
        $stmt->execute();
        $stmt->bind_result($id, $name, $ip, $pb_active, $rcon_pass, $rcon_ip, $rcon_port, $mapcyclefile, $mapcycleurl); // bind results into vars

        $servers = array();
        while($stmt->fetch()) : // get results and store in an array
            $servers[] = array(
                'id' => $id,
                'name' => $name,
                'ip' => $ip,
                'pb_active' => $pb_active,
                'rcon_pass' => $rcon_pass,
                'rcon_ip' => $rcon_ip,
                'rcon_port' => $rcon_port,
                'mapcyclefile' => $mapcyclefile,
                'mapcycleurl' => $mapcycleurl
            );
        endwhile;

        $stmt->close();
        return $servers;
    }
	
    function getServer($id) {
        $query = "SELECT game, name, ip, pb_active, rcon_pass, rcon_ip, rcon_port, mapcyclefile, mapcycleurl FROM ech_servers WHERE id = ?";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->bind_result($game, $name, $ip, $pb_active, $rcon_pass, $rcon_ip, $rcon_port, $mapcyclefile, $mapcycleurl); // bind results into vars

        $server = array();
        while($stmt->fetch()) : // get results and store in an array
            $server = array(
                'game' => $game,
                'name' => $name,
                'ip' => $ip,
                'pb_active' => $pb_active,
                'rcon_pass' => $rcon_pass,
                'rcon_ip' => $rcon_ip,
                'rcon_port' => $rcon_port,
                'mapcyclefile' => $mapcyclefile,
                'mapcycleurl' => $mapcycleurl
            );
        endwhile;

        $stmt->close();
        return $server;
    }
	
    /**
     * Gets a list of all the servers from all the games for the servers table
     *
     * @param string $orderby - what var to order by
     * @param string $order - which way to order (ASC/DESC)
     * @return bool
     */
    function getServerList($orderby, $order) {

        // these are pasted into the SQL, so only known column names / directions are accepted
        $allowed = array('id' => 's.id', 'name' => 's.name', 'ip' => 's.ip', 'game' => 's.game', 'pb_active' => 's.pb_active', 'g_name' => 'g.name');
        $orderby = $allowed[$orderby] ?? 's.id';
        $order = (strtoupper((string) $order) === 'DESC') ? 'DESC' : 'ASC';

        $query = "SELECT s.id, s.name, s.ip, s.game, s.pb_active, g.name as g_name FROM ech_servers s LEFT JOIN ech_games g ON s.game = g.id ORDER BY ".$orderby." ".$order;
        $result = $this->mysql->query($query);
        $num_rows = $result->num_rows;

        if($num_rows > 0) :
            while($row = $result->fetch_object()) : // get results		
                $servers[] = array(
                    'id' => $row->id,
                    'game' => $row->game,
                    'name' => $row->name,
                    'ip' => $row->ip,
                    'pb_active' => $row->pb_active,
                    'game_name' => $row->g_name
                );
            endwhile;

            return $servers; // return the information

        else :
            return false;

        endif;
    }
	
    /**
     * Update server settings
     *
     * @return bool
     */
    function setServerSettings($server_id, $name, $ip, $pb, $rcon_ip, $rcon_port, $mapcyclefile, $mapcycleurl, $rcon_pw, $change_rcon_pw) {
		
        $query = "UPDATE ech_servers SET name = ?, ip = ?, pb_active = ?, rcon_ip = ?, rcon_port = ?, mapcyclefile = ?, mapcycleurl = ?";

        if($change_rcon_pw) { // if the DB password is to be chnaged
            $query .= ", rcon_pass = ?";
        }

        $query .= " WHERE id = ? LIMIT 1";

        $stmt = $this->mysql->prepare($query) or die('Database Error');
        if($change_rcon_pw) { // if change RCON PW append
            $stmt->bind_param('ssisisssi', $name, $ip, $pb, $rcon_ip, $rcon_port, $mapcyclefile, $mapcycleurl, $rcon_pw, $server_id);
        }
        else { // else info not needed in bind_param
            $stmt->bind_param('ssisissi', $name, $ip, $pb, $rcon_ip, $rcon_port, $mapcyclefile, $mapcycleurl, $server_id);
        }
        $stmt->execute();

        // saving without changing anything affects 0 rows but is not a failure: count the row as matched
        if($stmt->affected_rows > 0 || preg_match('/Rows matched: [1-9]/', (string) $this->mysql->info)) {
            return true;
        }
        else {
            return false;
        }
    }
	
    /**
     * Add a server
     *
     * @return bool
     */
    function addServer($game_id, $name, $ip, $pb, $rcon_ip, $rcon_port, $mapcyclefile, $mapcycleurl, $rcon_pw) {
		
        // id, game, name, ip, pb_active, rcon_pass, rcon_ip, rcon_port
        $query = "INSERT INTO ech_servers VALUES(NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('issississ', $game_id, $name, $ip, $pb, $rcon_pw, $rcon_ip, $rcon_port, $mapcyclefile, $mapcycleurl);
        $stmt->execute();

        $affect = $stmt->affected_rows;
        $stmt->close();

        if($affect > 0) {
            return true;
        }
        else {
            return false;
        }
    }
	
    /**
     * After adding a server we need to update the games table to add 1 to num_srvs
     *
     * @param int $game_id - the id of the game that is to be updated
     */
    function addServerUpdateGames($game_id) {
        $query = "UPDATE ech_games SET num_srvs = (select count(*) from ech_servers where game = ?) WHERE id = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error:'. $this->mysql->error);
        $stmt->bind_param('ii', $game_id, $game_id);
        $stmt->execute();

        $affect = $stmt->affected_rows;
        $stmt->close();

        if($affect > 0) {
            return true;
        }
        else {
            return false;
        }
    }

    function delServerUpdateGames($game_id) {
        $query = "UPDATE ech_games SET num_srvs = (select count(*) from ech_servers where game = ?) WHERE id = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error:'. $this->mysql->error);
        $stmt->bind_param('ii', $game_id, $game_id);
        $stmt->execute();

        $affect = $stmt->affected_rows;
        $stmt->close();

        if($affect > 0) {
            return true;
        }
        else {
            return false;
        }
    }
	
    function getGamesList() {
        $query = "SELECT id, name, name_short FROM ech_games ORDER BY id ASC";
        $results = $this->mysql->query($query);

        $games = array();
        while($row = $results->fetch_object()) :	
            $games[] = array(
                'id' => $row->id,
                'name' => $row->name,
                'name_short' => $row->name_short
            );
        endwhile;
        return $games;
    }
	
    /**
     * The stored password and salt of a user, found by user name (for the sign-in check done in PHP)
     *
     * @param string $username
     * @return array|false array(password, salt), false when there is no such user
     */
    function getUserCreds($username) {
        $stmt = $this->mysql->prepare("SELECT id, password, salt FROM ech_users WHERE username = ? LIMIT 1") or die('Database Error');
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $stmt->store_result();
        $stmt->bind_result($id, $password, $salt);
        $found = $stmt->fetch() && $stmt->num_rows == 1;
        $stmt->close();
        return $found ? array('id' => $id, 'password' => $password, 'salt' => $salt) : false;
    }

    /**
     * The stored password and salt of a user, found by id
     *
     * @param int $user_id
     * @return array|false array(password, salt), false when there is no such user
     */
    function getUserCredsById($user_id) {
        $stmt = $this->mysql->prepare("SELECT id, password, salt FROM ech_users WHERE id = ? LIMIT 1") or die('Database Error');
        $uid = (int) $user_id;
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $stmt->store_result();
        $stmt->bind_result($id, $password, $salt);
        $found = $stmt->fetch() && $stmt->num_rows == 1;
        $stmt->close();
        return $found ? array('id' => $id, 'password' => $password, 'salt' => $salt) : false;
    }

    /**
     * Failed sign-ins per address (table ech_login_fail), so that guessing passwords from one address is slowed
     * down even when the attacker throws away his session cookie each time. The table is created on first use when
     * the database upgrade has not been run yet. If the table can not be used the check is skipped (fails open).
     *
     * @param string $ip
     * @param int $window seconds to look back
     * @return int number of failed sign-ins from that address in the window
     */
    function loginFailures($ip, $window = 900) {
        for ($try = 0; $try < 2; $try++) {
            try {
                $since = time() - (int) $window;
                $stmt = $this->mysql->prepare("SELECT COUNT(*) FROM ech_login_fail WHERE ip = ? AND at > ?");
                $stmt->bind_param('si', $ip, $since);
                $stmt->execute();
                $stmt->bind_result($n);
                $stmt->fetch();
                $stmt->close();
                return (int) $n;
            } catch (mysqli_sql_exception $e) {
                if ($try === 1 || (int) $e->getCode() !== 1146) { return 0; }
                try {
                    $this->mysql->query("CREATE TABLE IF NOT EXISTS ech_login_fail (ip varchar(45) NOT NULL, at int(11) NOT NULL, KEY i_ip_at (ip, at)) ENGINE=MyISAM DEFAULT CHARSET=latin1");
                } catch (mysqli_sql_exception $e2) { return 0; }
            }
        }
        return 0;
    }

    /**
     * Remember one failed sign-in from an address (and forget the ones older than a day)
     */
    function addLoginFailure($ip) {
        try {
            $this->loginFailures($ip, 1); // makes sure the table exists
            $now = time();
            $old = $now - 86400;
            $this->mysql->query("DELETE FROM ech_login_fail WHERE at < " . (int) $old);
            $stmt = $this->mysql->prepare("INSERT INTO ech_login_fail (ip, at) VALUES (?, ?)");
            $stmt->bind_param('si', $ip, $now);
            $stmt->execute();
            $stmt->close();
        } catch (mysqli_sql_exception $e) {
            echLog('mysql', 'Failed sign-in could not be recorded: ' . $e->getMessage(), $e->getCode());
        }
    }

    /**
     * This function returns an array of permissions for users
     *
     * @return array
     */
    function getPermissions($get_desc = true) {

        if($get_desc) {
            $query = "SELECT * FROM ech_permissions";
        }
        else {
            $query = "SELECT id, name FROM ech_permissions";
        }

        $query .= " ORDER BY id ASC";

        $results = $this->mysql->query($query);

        $perms = array();
        while($row = $results->fetch_object()) : // get results

            if($get_desc) : // if get desc then return desc in results
                $perms[] = array(
                    'id' => $row->id,
                    'name' => $row->name,
                    'desc' => $row->description
                );

            else : // else dont return the desc of the perm
                $perms[] = array(
                    'id' => $row->id,
                    'name' => $row->name,
                );
            endif;

        endwhile;
        return $perms;
    }
    
    /**
     * This function validates user login info and if correct to return some user info
     *
     * @param string $username - username of user for login validation
     * @param string $pw - password of user for login validation
     * @return array/false
     */
    function login($username, $pw) {

        $query = "SELECT u.id, u.ip, u.last_seen, u.display, u.email, u.ech_group, g.premissions, u.timezone FROM ech_users u LEFT JOIN ech_groups g ON u.ech_group = g.id WHERE u.username = ? AND u.password = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('ss', $username, $pw);
        $stmt->execute(); // run query

        $stmt->store_result(); // store results	
        $stmt->bind_result($id, $ip, $last_seen, $name, $email, $group, $perms, $timezone); // store results
        $stmt->fetch(); // get results

        if($stmt->num_rows == 1):
                $results = array($id, $ip, $last_seen, $name, $email, $group, $perms, $timezone);
                return $results; // yes log them in
        else :
                return false;
        endif;

        $stmt->free_result();
        $stmt->close();
    }

    /**
     * This function updates user records with new IP address and time last seen
     *
     * @param string $ip - current IP address to update DB records
     * @param int $id - id of the current user 
     */
    function newUserInfo($ip, $id) { // updates user records with new IP, time of login and sets active to 1 if needed

        $time = time();
        $query = "UPDATE ech_users SET ip = ?, last_seen = ? WHERE id = ?";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('sii', $ip, $time, $id);
        $stmt->execute(); // run query
        $stmt->close(); // close connection
    }
	
    /**
     * This function checks to see if the current user IP is on the blacklist
     *
     * @param string $ip - IP address of current user to check of current BL
     * @return bool
     */
    function checkBlacklist($ip) {

        $query = "SELECT id FROM ech_blacklist WHERE ip = ? AND active = 1 LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database error');
        $stmt->bind_param('s', $ip);
        $stmt->execute();

        $stmt->store_result();

        if($stmt->num_rows > 0) {
            return true;
        }

        $stmt->free_result();
        $stmt->close();

        return false;
    }

    /**
     * Blacklist a user's IP address
     *
     * @param string $ip - IP address you wish to ban
     * @param string $comment [optional] - Comment about reason for ban
     * @param int $admin - id of the admin who added the ban (0 if auto added)
     */
    function blacklist($ip, $comment = 'Auto Added Ban', $admin = 0) { // add an Ip to the blacklist
        $comment = cleanvar($comment);
        $time = time();
        // id, ip, active, reason, time_add, admin_id
        $query = "INSERT INTO ech_blacklist VALUES(NULL, ?, 1, ?, ?, ?)";
        $stmt = $this->mysql->prepare($query) or die('Database error');
        $stmt->bind_param('ssii', $ip, $comment, $time, $admin);
        $stmt->execute(); // run query

        $affect = $stmt->affected_rows;
        $stmt->close();

        if($affect > 0) {
            return true;
        }
        else {
            return false;
        }
    }
	
    /**
     * Get an array of data about the Blacklist for a table
     *
     * @return array
     */
    function getBL() { // return the rows of info for the BL table

        $query = "SELECT bl.id, bl.ip, bl.active, bl.reason, bl.time_add, u.display
            FROM ech_blacklist bl LEFT JOIN ech_users u ON bl.admin_id = u.id 
            ORDER BY active ASC";	

        $results = $this->query($query);

        return $results;
    }
	
    /**
     * De/Re-actives a Blacklist Ban
     *
     * @param int $id - id of the ban
     * @param bool $active - weather to activate or deactivate
     */
    function BLactive($id, $active = true) {

        if($active == false) {
            $active = 0;
        }
        else {
            $active = 1;
        }

        $query = "UPDATE ech_blacklist SET active = ? WHERE id = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('ii', $active, $id);
        $stmt->execute(); // run query
        $stmt->close(); // close connection

    } // end BLactive

    /**
     * Gets an array of data for the users table
     *
     * @return array
     */
    function getUsers() { // gets an array of all the users basic info

        $query = "SELECT u.id, u.display, u.email, u.ip, u.first_seen, u.last_seen, g.namep FROM ech_users u LEFT JOIN ech_groups g ON u.ech_group = g.id ORDER BY id ASC";

        $users = $this->query($query);

        return $users;
    }

    /**
     * Gets a list of all currently valid registration keys
     *
     * @param $key_expire - the setting for how many days a key is valid for
     * @return array
     */
    function getKeys($key_expire) {
        $limit_seconds = $key_expire*24*60*60; // user_key_limit is sent in days so we must convert it
        $time = time();
        //$expires = $time+$limit_seconds;
        $query = "SELECT k.reg_key, k.email, k.comment, k.time_add, k.admin_id, u.display 
                          FROM ech_user_keys k LEFT JOIN ech_users u ON k.admin_id = u.id
                          WHERE k.active = 1 AND comment != 'PW' ORDER BY time_add ASC";

        $reg_keys = $this->query($query);

        return $reg_keys;
    }

    /**
     * Check a username is not already in use
     *
     * @param string $username - username to check
     * @return bool
     */
    function checkUsername($username) {

        $query = "SELECT username FROM ech_users WHERE username = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('s', $username);
        $stmt->execute(); // run query
        $stmt->store_result(); // store query

        if($stmt->num_rows >= 1) { // if there is a row
            return false;
        }
        else {
            return true;
        }

        $stmt->free_result();
        $stmt->close();
    }

    /**
     * Checks that a users password is correct (needed to verify user identity with edit me page)
     *
     * @param int $user_id - id of the user
     * @param string $hash_pw - hashed version of the pw (including the salt in the hash)
     * @return bool
     */

    /**
     * Allows a user to edit their display name and email
     *
     * @param string $name - new display name
     * @param string $email - new email address
     * @param int $user_id - id of the user to update
     * @return bool
     */
    function editMe($name, $email, $timezone, $user_id) {
        $query = "UPDATE ech_users SET display = ?, email = ?, timezone = ? WHERE id = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('sssi', $name, $email, $timezone, $user_id);
        $stmt->execute();

        if($stmt->affected_rows != 1) {
            return false; // if nothing happened
        }
        else {
            return true; // retrun true (it happened)
        }

        $stmt->close(); // close connection
    }
	
    /**
     * Allows user to edit their password
     *
     * @param string $password_new - new password in hash form
     * @param string $salt_new - the new salt for that user
     * @param int $user_id - id of the user to update
     * @return bool
     */
    function editMePW($password_new, $salt_new, $user_id) { // update a user with a new pw and salt
        $query = "UPDATE ech_users SET password = ?, salt = ? WHERE id = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('ssi', $password_new, $salt_new, $user_id);
        $stmt->execute();

        if($stmt->affected_rows != 1) {
            return false;
        }
        else {
            return true;
        }

        $stmt->close();
    }

    /**
     * Add a key key to the user_keys table to allow registration
     *
     * @param string $user_key - unique key (40 char hash)
     * @param string $email - email address of the user the key is for
     * @param string $comment - comment as to why the user was added
     * @param int $perms - value of perms this user is allowed access to
     * @param int $admin_id - id of the admin who added this key
     * @return bool
     */
    function addEchKey($user_key, $email, $comment, $group, $admin_id) {
        $time = time();
        // key, ech_group, admin_id, comment, time_add, email, active
        $query = "INSERT INTO ech_user_keys VALUES(?, ?, ?, ?, ?, ?, 1)";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('siisis', $user_key, $group, $admin_id, $comment, $time, $email);
        $stmt->execute();

        if($stmt->affected_rows) {
            return true;
        }
        else {
            return false;
        }

        $stmt->close();
    }

    /**
     * Delete a registration key
     *
     * @param string $key - unique key to delete
     * @return bool
     */
    function delKey($key) {

        $query = "DELETE FROM ech_user_keys WHERE reg_key = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query);
        $stmt->bind_param('s', $key);
        $stmt->execute();

        if($stmt->affected_rows) {
            return true;
        }
        else {
            return false;
        }

        $stmt->close();
    }
	
    /**
     * Edit a registration key's comment
     *
     * @param string $key - unique key to delete
     * @param string $comment - the new comment text
     * @param int $admin_id - the admin who created the key is the only person who can edit the key
     * @return bool
     */
    function editKeyComment($key, $comment, $admin_id){

        $query = "UPDATE ech_user_keys SET comment = ? WHERE reg_key = ? AND admin_id = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('ssi', $comment, $key, $admin_id);
        $stmt->execute();

        if($stmt->affected_rows) {
            return true;
        }
        else {
            return false;
        }

        $stmt->close();
    }
	
    /**
     * Verify that the supplied user key, email are valid, that the key has not expired or already been used
     *
     * @param string $key - unique key to search for
     * @param string $email - email address connected with each key
     * @param string $key_expire - length in days of how long a key is active for
     * @return bool
     */
    function verifyRegKey($key, $email, $key_expire) {
        $limit_seconds = $key_expire*24*60*60; // user_key_limit is sent in days so we must convert it
        $time = time();
        $expires = $time+$limit_seconds;

        $query = "SELECT reg_key, email FROM ech_user_keys WHERE reg_key = ? AND email = ? AND active = 1 AND time_add < ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('ssi', $key, $email, $expires);
        $stmt->execute();

        $stmt->store_result(); // store results

        if($stmt->num_rows == 1) {
            return true;
        }
        else {
            return false;
        }

        $stmt->free_result();
        $stmt->close();
    }

    /**
     * Find the perms and admin_id assoc with that unique key
     *
     * @param string $key - unique key to search with
     * @return string
     */
    function getGroupAndIdWithKey($key) {

        $query = "SELECT ech_group, admin_id FROM ech_user_keys WHERE reg_key = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $stmt->bind_result($group, $admin_id); // store results	
        $stmt->fetch();

        $result = array($group, $admin_id);
        $stmt->free_result();
        $stmt->close();

        return $result;
    }

    function getIdWithKey($key) {

        $query = "SELECT admin_id FROM ech_user_keys WHERE reg_key = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $stmt->store_result();

        if($stmt->num_rows == 1) {
            $stmt->bind_result($value); // store results	
            $stmt->fetch();
            $stmt->free_result();
            $stmt->close();
            return $value;
        } else {
            return false;
        }
    }

    /**
     * Gets an array of data for the settings form
     *
     * @param string $key - the key to deactivate
     * @return bool
     */
    function deactiveKey($key) {
        $query = "UPDATE ech_user_keys SET active = 0 WHERE reg_key = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('s', $key);
        $stmt->execute();

        $affect = $stmt->affected_rows;

        $stmt->close();

        if($affect == 1) {
            return true;
        }
        else {
            return false;
        }
    }

    /**
     * Add the user information the users table
     *
     * @param string $username - username of user
     * @param string $display - display name of user
     * @param string $email - email of user
     * @param string $password - password
     * @param string $salt - salt string for the password
     * @param string $group - group for the user
     * @param string $admin_id - id of the admin who added the user key
     * @param string $timezone - timezone support
     * @return bool
     */
    function addUser($username, $display, $email, $password, $salt, $group, $admin_id) {
        $time = time();
        // id, username, display, email, password, salt, ip, group, admin_id, first_seen, last_seen, timezone
        $query = "INSERT INTO ech_users VALUES(NULL, ?, ?, ?, ?, ?, NULL, ?, ?, ?, NULL, NULL)";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('sssssiii', $username, $display, $email, $password, $salt, $group, $admin_id, $time);
        $stmt->execute();

        if($stmt->affected_rows) {
            return true;
        }
        else {
            return false;
        }

        $stmt->close();
    }

    /**
     * Deletes a user
     *
     * @param string $id - id of user to deactivate
     * @return bool
     */
    function delUser($user_id) {
        $query = "DELETE FROM ech_users WHERE id = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('i', $user_id);
        $stmt->execute();

        $affect = $stmt->affected_rows;

        $stmt->close();

        if($affect == 1) {
            return true;
        }
        else {
            return false;
        }
    }

    function editUser($id, $username, $display, $email, $ech_group, $resetpassword, &$temp_pw = null) {
        $result1 = true;
        if ($resetpassword == "true") {
            $oth = new member($id, $display, $email);
            // a new random password for this one reset (never a fixed, publicly known one); it must pass the same
            // strength rules as any other password
            for ($i = 0; $i < 50; $i++) {
                $try = randPass(12);
                if (testPW($try) && $oth->pwStrength($try, 8)) { break; }
            }
            $result1 = $oth->genAndSetNewPW($try, $oth->id, 8);
            // result1 is either true (success) or an error message (string)
            if ($result1 === true) { $temp_pw = $try; }
        }
        $query = "UPDATE ech_users SET username = ?, display = ?, email = ?, ech_group = ? WHERE id = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('sssii', $username, $display, $email, $ech_group, $id);
        $stmt->execute();

        if($stmt->affected_rows == 1 && !is_string($result1)) {
            return true;
        }
        else {
            if ($resetpassword == "true" && !is_string($result1)) {
                return true;
            }
            else {
                return false;
            }
        }

        $stmt->close();
    }
	
    /**
     * Gets a user's details (for SA view/edit)
     *
     * @param string $id - id of user
     * @return array
     */
    function getUserDetails($id) {
        $query = "SELECT u.username, u.display, u.email, u.ip, u.ech_group, u.admin_id, u.first_seen, u.last_seen, a.display 
            FROM ech_users u LEFT JOIN ech_users a ON u.admin_id = a.id WHERE u.id = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('i', $id);
        $stmt->execute();

        $stmt->store_result();
        $stmt->bind_result($username, $display, $email, $ip, $group, $admin_id, $first_seen, $last_seen, $admin_name);
        $stmt->fetch();

        if($stmt->num_rows == 1) :
            $data = array($username, $display, $email, $ip, $group, $admin_id, $first_seen, $last_seen, $admin_name);
            return $data;
        else :
            return false;
        endif;

        $stmt->free_result();
        $stmt->close();
    }

    function getUserDetailsEdit($id) {
        $query = "SELECT username, display, email, ech_group FROM ech_users WHERE id = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('i', $id);
        $stmt->execute();

        $stmt->store_result();
        $stmt->bind_result($username, $display, $email, $group_id);
        $stmt->fetch();

        if($stmt->num_rows == 1) {
            $data = array($username, $display, $email, $group_id);
            return $data;
        } 
        else {
            return false;
        };

        $stmt->free_result();
        $stmt->close();
    }

    /**
     * Verifies if a user name and email exist
     *
     * @param string $name - username of user
     * @param string $email - email address of user
     * @return int($user_id)/bool(false)
     */
    function verifyUser($name, $email) {

        $query = "SELECT id FROM ech_users WHERE username = ? AND email = ? LIMIT 1";
        $stmt =  $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('ss', $name, $email);
        $stmt->execute();

        $stmt->store_result();
        if($stmt->num_rows == 1) {
            $stmt->bind_result($user_id);
            $stmt->fetch();
            return $user_id;
        } else {
            return false;
        }
        $stmt->free_result();
        $stmt->close();
    }

    /**
     * Gets an array of the echelon groups
     *
     * @return array
     */
    function getGroups() {
            $query = "SELECT id, namep FROM ech_groups ORDER BY id ASC";
            $stmt = $this->mysql->prepare($query) or die('Database Error');
            $stmt->execute();
            $stmt->bind_result($id, $display);

            while($stmt->fetch()) :
                $groups[] = array(
                    'id' => $id,
                    'display' => $display
                );
            endwhile;

            $stmt->close();
            return $groups;	
    }

    function getGroupInfo($group_id) {
            $query = "SELECT namep, premissions FROM ech_groups WHERE id = ? LIMIT 1";
            $stmt = $this->mysql->prepare($query) or die('DB Error');
            $stmt->bind_param('i', $group_id);
            $stmt->execute();

            $stmt->bind_result($display, $perms);
            $stmt->fetch();
            $result = array($display, $perms);

            $stmt->close();
            return $result;
    }

    function getEchLogs($id, $game_id = NULL, $type = 'client') {
        $ech_logs = array();
        $query = "SELECT log.id, log.type, log.msg, log.client_id, log.user_id, log.time_add, log.game_id, u.display 
            FROM ech_logs log LEFT JOIN ech_users u ON log.user_id = u.id ";

        if($type == 'admin') {
            $query .= "WHERE user_id = ?";
        }
        else {
            $query .= "WHERE client_id = ? AND game_id = ?";
        }

        $query .= " ORDER BY log.time_add DESC";

        $stmt = $this->mysql->prepare($query) or die('Database Error');
        if($type == 'admin') {
            $stmt->bind_param('i', $id);
        }
        else {
            $stmt->bind_param('ii', $id, $game_id);
        }
        $stmt->execute();

        $stmt->store_result();
        $stmt->bind_result($id, $type, $msg, $client_id, $user_id, $time_add, $game_id, $user_name);

        while($stmt->fetch()) :
            $ech_logs[] = array(
                'id' => $id,
                'type' => $type,
                'msg' => $msg,
                'client_id' => $client_id,
                'user_id' => $user_id,
                'user_name' => $user_name,
                'game_id' => $game_id,
                'time_add' => $time_add
            ); 	
        endwhile;

        $stmt->close();
        return $ech_logs;
    }

    function addEchLog($type, $comment, $cid, $user_id, $game_id) {
        // id, type, msg, client_id, user_id, time_add, game_id
        $query = "INSERT INTO ech_logs VALUES(NULL, ?, ?, ?, ?, UNIX_TIMESTAMP(), ?)";
        $stmt = $this->mysql->prepare($query) or die('Database Error');
        $stmt->bind_param('ssiii', $type, $comment, $cid, $user_id, $game_id);
        $stmt->execute();

        $affect = $stmt->affected_rows;

        $stmt->close();

        if($affect == 1) {
            return true;
        }
        else {
            return false;
        }
    }

    /**
     * Gets an array of the external links from the db
     */

    function setGroupPerms($group_id, $perms) {
        $query = "UPDATE ech_groups SET premissions = ? WHERE id = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('DB Error');
        $stmt->bind_param('si', $perms, $group_id);
        $stmt->execute();

        $affect = $stmt->affected_rows;

        $stmt->close();

        if($affect == 1) {
            return true;
        }
        else {
            return false;
        }
    }

    function addGroup($name, $slug, $perms) {
        $query = "INSERT INTO ech_groups VALUES(NULL, ?, ?, ?)";
        $stmt = $this->mysql->prepare($query) or die('DB Error');
        $stmt->bind_param('sss', $name, $slug, $perms);
        $stmt->execute();

        $affect = $stmt->affected_rows;
        $stmt->close();

        if($affect == 1) {
            return true;
        }
        else {
            return false;
        }
    }

    function delServer($id) {
        $query = "DELETE FROM ech_servers WHERE id = ? LIMIT 1";
        $stmt = $this->mysql->prepare($query) or die('DB Error');
        $stmt->bind_param('i', $id);
        $stmt->execute();

        $affect = $stmt->affected_rows;
        $stmt->close();

        if($affect == 1) {
            return true;
        }
        else {
            return false;
        }
    }


} // end class
