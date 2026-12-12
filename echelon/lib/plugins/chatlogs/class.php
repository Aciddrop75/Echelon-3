<?php
if (!empty(($_SERVER['SCRIPT_FILENAME'] ?? null)) && 'class.php' == basename(($_SERVER['SCRIPT_FILENAME'] ?? null))) {
    die ('Please do not load this page directly. Thanks!');
}

/**
 * class chatlogs
 * desc: File to deal with Echelon plugin Chatlogger
 *
 */ 

class chatlogs extends plugins {

    public static $instance;
    public $name;

    private function getClass() {
        $name =	get_class($this);
        $this->name = $name;
        return $name;
    }

    /**
     *	You may edit below here
     */

    // Next two vars need to have the same number of items, they should be in the same order as well
    private $tables = 'chatlog';
    private $tables_names = 'Server 1';

    /**
     * Gets the current instance of the class, there can only be one instance (this make the class a singleton class)
     * note: this is needed as a work around for the inc.php file do not change
     * 
     * @return object $instance - the current instance of the class
     */
    public static function getInstance() {
    if (!(self::$instance instanceof self)) {
        self::$instance = new self();
    }

    return self::$instance;
}

    public function __construct() {
        parent::__construct($this->getClass()); // call the parent constructor (var: name)

        global $config; // get the site config
        global $game; // current game id

        // Tables and names come from ech_config (chats_table_<game id> / chats_names_<game id>). Nothing creates
        // those rows when a game is added, so fall back to B3's standard 'chatlog' table when they are missing.
        $tables = self::splitList($config['cosmos']['chats_table_'.$game] ?? '');
        $names = self::splitList($config['cosmos']['chats_names_'.$game] ?? '');

        if(empty($tables)) {
            $tables = array('chatlog');
        }
        if(empty($names)) {
            $default_name = $config['game']['name_short'] ?? ($config['game']['name'] ?? '');
            $names = count($tables) == 1 && $default_name !== '' ? array($default_name) : $tables;
        }

        $this->tables = $tables;
        $this->tables_names = $names;

        parent::setTitle('Chatlogger');
        parent::setVersion(1.0);

        if(count($this->tables) != count($this->tables_names)) {
            parent::error('In your settings, there are not the same number of tables and table names listed.');
        }

    } // end constructor

    public function __destruct() {
        parent::__destruct();
    }

    /**
     * Split a comma separated settings value into a trimmed list, dropping empty entries
     */
    private static function splitList($value) {
        return array_values(array_filter(array_map('trim', explode(',', (string) $value)), 'strlen'));
    }

    /**
     * Is this a safe MySQL table name (letters, digits, underscore, optional db. prefix)?
     * Table names cannot be bound as query parameters, so they are checked before going into SQL.
     */
    public static function validTableName($table) {
        return is_string($table) && preg_match('/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+)?$/', $table) === 1;
    }

    /**
     * Return the table name for a table number, or false if there is no such (valid) table
     */
    private function tableByNum($table_num) {
        $tables = $this->getTables();
        $num = (int) $table_num;
        if(!is_numeric($table_num) && $table_num !== null && $table_num !== '') {
            return false;
        }
        if(!isset($tables[$num]) || !self::validTableName($tables[$num])) {
            return false;
        }
        return $tables[$num];
    }

    protected function getTables() {
        return $this->tables;
    }

    protected function getTablesNames() {
        return $this->tables_names;
    }

    /**
     * Get the title of the plugin
     */
    public function getTitle() {
        return parent::getTitle();
    }

    /**
     * Returns the perm name required to view the plugin page (in this case it is the name of the plugin)
     */
    public function getPagePerm() {
        return $this->getName();
    }

    /**
     * Get the name of the plugin
     */
    protected function getName() {
        return parent::getName();
    }

    public function returnClientNavTabLog() {

        global $mem; // use the member class instance from outside this class

        if($mem->reqLevel(__CLASS__)) {
            return '<a class="nav-link" id="chatlog-tab" href="#chatlog" data-toggle="tab" role="tab" aria-controls="chatlog" aria-selected="false"><h6 class="my-auto">Chatlog</h6></a>';
        }
    }   	

    /**
     * Returns a list of chatlogs of the client
     *
     * @param int $cid - the client id of the user that we need the logs for
     * @param int @chatoffset - the paging offset, 0 on first visit
     */
    public function returnClientLogs($cid, $chatoffset, $chatlimit) {
        $tables_info = $this->getTables(); // get the table information for the chatlogs queries
        $tables_names = $this->getTablesNames();

        global $tformat; // get the time format for use in the logs

        include 'chatlogs-cd.php'; // include the file
    }

    /**
     * Returns the link to the needed in the nav for the full chatlogs page
     */
    public function returnNav() {

        global $mem; // get pointer to the members class

        if($mem->reqLevel(__CLASS__)) :

            global $page; // bring in the current page var from main Echelon

            $data = '<a class="dropdown-item" href="'. PATH .'plugin.php?pl='.__CLASS__.'" title="Chatlogs from the server(s)">Chat Logs</a></li>';

            return $data;

        endif;

    }

    /**
     * Internal logic to get the page information
     *
     * @param string $table_name - name of the table to get records from (default to chatlog, plugin default)
     */
    private function pageLogic($table_num, $chatlimit, $chatoffset) {

        $table_name = $this->tableByNum($table_num);
        if($table_name === false) {
            return false; // no such table configured
        }

        $db = DB_B3::getPointer(); // get the db pointer

        $query = "SELECT id, msg_time, msg_type, client_id, client_name, client_team, msg 
                    FROM ". $table_name ." ORDER BY msg_time DESC LIMIT " . (int) $chatlimit . " OFFSET " . (int) $chatoffset;

        $results = $db->query($query); // run the query

        if($db->error) { // if there is an error (eg. the table does not exist in the B3 database)
            return NULL;
        }

        return $results;

    } // edn pageLogic

    /**
     * Return the fully formatted page content for this plugin (Other - Chat logs)
     */
    public function returnPage($table_num) {

        global $mem;
        global $config; // get the config servers data

        $chatlimit = (int) filter_input(INPUT_GET, 'chatlimit', FILTER_VALIDATE_INT, array('options' => array('min_range' => 1, 'max_range' => 5000)));
        if($chatlimit < 1) {
            $chatlimit = 250;
        }

        $chatoffset = (int) filter_input(INPUT_GET, 'chatoffset', FILTER_VALIDATE_INT, array('options' => array('min_range' => 0)));

        $table_num = (is_numeric($table_num) && (int) $table_num >= 0) ? (int) $table_num : 0;

        $logic = $this->pageLogic($table_num, $chatlimit, $chatoffset);

        // strict checks: a failed query returns NULL, and NULL == false is true in PHP
        if($logic === false) {
            set_error('The chatlogs table you asked for is not in the Chatlogger settings, please select a real table.');
            $logic = array('data' => array(), 'num_rows' => 0);
        }
        elseif($logic === NULL) {
            $db = DB_B3::getPointer();
            set_error('Could not read the chatlog table "'. htmlspecialchars((string) $this->tableByNum($table_num)) .'" from the B3 database. Check the table name in the Chatlogger table settings below.'
                . (!empty($db->error_msg) ? ' ('. $db->error_msg .')' : ''));
            $logic = array('data' => array(), 'num_rows' => 0);
        }

        ## matching up tables
        $tables_names = $this->getTablesNames();
        $num_tables = count($tables_names);

        $content = '
            <div class="container ech-page">
            <div class="card my-2">
            <div class="card-header" title="Change chatlogger settings and check recent chats"><h5 class="my-auto">Chatlogger</h5></div>            
            <div class="card-body">

            <form action="plugin.php" method="get" id="chats-header">
            <h6>Select Chatlog</h6>
            <div class="form-group row">
                <label class="col-sm-4 col-form-label" for="chat-table-select">Select a Table:</label>
            <div class="col-sm-8">
            <div class="input-group">
                <select class="custom-select" name="v" id="chat-table-select">';

        ## select table
        $i = 0;
        while($i < $num_tables) :

            if($table_num == $i) {
                $sel = 'selected="selected"';
            }
            else {
                $sel = NULL;
            }

            $content .= '<option value="'. $i .'" '.$sel.'>'. $tables_names[$i] .'</option>';

            $i++;
        endwhile;

        $content .= '</select>
                <div class="input-group-append">
                    <button class="btn btn-primary" value="Select" type="submit">Select</button>
                </div>
            </div>
            <input type="hidden" name="pl" value="'.__CLASS__.'" />
            </div>
            </div>
            </form>';


        if($mem->reqLevel('chats_edit_tables')) :

            $content .= '
                <form class="my-4" action="'.PATH.'lib/plugins/'.__CLASS__.'/actions.php" method="post" id="c-settings">
                <h6 class="chat-fh">Table Settings</h6>

                <div class="form-group row">
                    <label class="col-sm-4 col-form-label" for="tables">MySQL Table Names</label>
                <div class="col-sm-8">
                    <input type="text" name="tables" id="tables" class="form-control" value="'. htmlspecialchars(implode(',', $this->getTables())) .'" />
                </div>
                </div>

                <div class="form-group row">
                    <label class="col-sm-4 col-form-label" for="table-names">Name</label>
                <div class="col-sm-8">
                    <input type="text" name="table-names" id="table-names" class="form-control" value="'. htmlspecialchars(implode(',', $this->getTablesNames())) .'" />
                    <small class="form-text text-muted">Separate each table with a comma (eg. chatlog,chatlog2), and the names the same way (eg. MW2 Chat, MW3 Chat). Put the names in the same order as the tables.</small>
                </div>
                </div>

                <div class="form-group row">
                <div class="col-sm-8 offset-sm-4 text-right">
                    <button class="btn btn-primary" value="Edit Settings" type="submit">Edit Settings</button>
                </div>
                </div>
                </form>';

        endif;

        if($mem->reqLevel('chats_talk_back')) :	
            $content .= '<hr/><form action="'.PATH.'lib/plugins/'.__CLASS__.'/actions.php" method="post" id="tb-form">

            <div class="form-group row">
                <label class="col-sm-4 col-form-label chat-fh" for="talkback">Talk Back to the server:</label>
            <div class="col-sm-8">
            <div class="input-group">
                <input class="form-control" type="text" name="talkback" id="talkback" required>
                <select class="custom-select" name="srv" id="tb-srv" style="max-width: 40%;">';

            $i = 1;

            foreach($config['game']['servers'] as $server) :

                $content .= '<option value="'.$i.'">'.$server['name'].'</option>';

                $i++;

            endforeach;

            $content .=	'</select>
                <div class="input-group-append">
                    <button id="tb-sub" class="btn btn-primary" value="Talk Back" type="submit">Talk Back</button>
                </div>
            </div>
            </div>
            </div>
                </form>';
        endif;

        $content .= '<span id="refreshcommand"></span>';

        if($logic['num_rows'] > 0) :

            $content .= '	
                <div class="table-responsive">
                <table width="100%" class="table table-hover table-sm" id="chat" rel="'. $table_num .'">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Type</th>
                            <th>Message</th>
                            <th>Time</th>
                        </tr>
                    </thead>
                    <tfoot>
                        <tr>
                            <th colspan="5"></th>
                        </tr>
                    </tfoot>
                    <tbody id="chatlog-body">';

            $content .= $this->buildLines($logic['data']);
  
            $content .= '</tbody></table></div>';
            $content .= '<form id="chatform" name="chatform" action="plugin.php" method="get">';
            
            $content .= '<input type="hidden" id="pl" name="pl" value="chatlogs" />';
            $content .= '<input type="hidden" id="chatoffset" name="chatoffset" value="0" />';
            $content .= '<input type="hidden" id="chatlimit" name="chatlimit" value="' . $chatlimit . '" />';
            $content .= '<script type="text/javascript"> function onChatButtonClick(start, limit) { document.getElementById("chatoffset").value = start; if (limit != "0") { document.getElementById("chatlimit").value = limit; } document.chatform.submit(); } </script>';
            $content .= '<button class="btn btn-primary float-right" type="button" name="chatolder" onclick="onChatButtonClick(\'' . ($chatoffset + $chatlimit) . '\', \'0\')" style="margin-right: 3rem">Older</button>';
            $content .= '<button class="btn btn-primary float-right" type="button" name="chatrecent" onclick="onChatButtonClick(\'' . ($chatoffset - $chatlimit < 0 ? 0 : $chatoffset - $chatlimit) . '\', \'0\')" style="margin-right: 3rem">Recent</button>';

            $content .= '</form><a href="#">Go to top</a></div></div>';

            else:
                $content .= 'There are no chatlog records in the selected table.';

            endif;

            return $content;

    } // end returnPage

    private function buildLines($data_set, $ani = false) {

        global $tformat; // get the standardised time format
        $content = "";

        if($ani == 'tb') {
            $ani = 'tb-row';
        }
        elseif($ani == 'yes') {
            $ani = 'animate';
        }
        else {
            $ani = '';
        }

        if(count($data_set) > 0) :

            foreach($data_set as $data):
                $id = $data['id'];
                $msg_type = $data['msg_type'];
                $msg = cleanvar(removeColorCode($data['msg']));
                $client_link = clientLink($data['client_name'], $data['client_id']);
                $time_read = date($tformat, $data['msg_time']);

                ## Highlight Commands ##
                if (substr($msg, 0,1) == '!' or substr($msg, 0,1) == '@') {
                    $msg = '<span class="chat-cmd">'. $msg ."</span>"; 
                }

                $alter = alter();

                // setup heredoc (table data)			
                $data = <<<EOD
                <tr class="$alter $ani" id="$id">
                    <td>$id</td>
                    <td><strong>$client_link</strong></td>
                    <td>$msg_type</td>
                    <td>$msg</td>
                    <td><em>$time_read</em></td>
                </tr>
EOD;

                $content .= $data;

            endforeach;

        endif;

        return $content;

    } // end buildLines

    private function getLastChatsDB($table_num, $id) {

        $data = array();

        $table = $this->tableByNum($table_num); // get the table from settings array
        if($table === false) {
            return $data;
        }

        $db = DB_B3::getPointer(); // get the db pointer
        $id = (int) $id;

        $query = 'SELECT id, msg_time, msg_type, client_id, client_name, msg 
            FROM '. $table .' WHERE id > ? ORDER BY id DESC LIMIT 25';

        try {
            $stmt = $db->mysql->prepare($query);
            $stmt->bind_param('i', $id);
            $stmt->execute();
        } catch (mysqli_sql_exception $e) {
            return $data;
        }

        $stmt->bind_result($id, $msg_time, $msg_type, $client_id, $client_name, $msg);

        while($stmt->fetch()) :

            $data[] = array(
                'id' => $id,
                'msg_time' => $msg_time,
                'msg_type' => $msg_type,
                'client_id' => $client_id,
                'client_name' => $client_name,
                'msg' => $msg
            );

        endwhile;

        return $data;
    }

    public function getLastChats($table_num, $id) {
        $data = $this->getLastChatsDB($table_num, $id);

        return $this->buildLines($data, 'yes');
    }

    public function talkback($msg, $server_id, $last_id) {

        global $mem;
        global $config; // get the config servers data

        $talkback = cleanvar($msg);
        $srv_id = cleanvar($server_id);

        if($mem->reqLevel('chats_talk_back')) :
            if(!empty($talkback)) {

                // get the servers rcon password
                $rcon_pass = $config['game']['servers'][$srv_id]['rcon_pass'];
                $rcon_ip = $config['game']['servers'][$srv_id]['rcon_ip'];
                $rcon_port = $config['game']['servers'][$srv_id]['rcon_port'];

                $command = "say ^7[^3". $mem->name ."^7]: " . $talkback;
                $return = rcon($rcon_ip, $rcon_port, $rcon_pass, $command);
            } else {
                sendBack('You left the message box empty, please fill in the box to send a message to the server');
            }
        else :	
            sendBack('You do not have the correct privilages to talkback to the server');

        endif;

        $time = time();

        $data[] = array(
            'id' => $last_id,
            'msg_time' => $time,
            'msg_type' => 'TALKBACK',
            'client_id' => 0,
            'client_name' => $mem->name,
            'msg' => $msg
        );

        return $this->buildLines($data, 'tb');
    }
    
    /**
     * Return the chats JS only on the chatlogs plugin page
     */
    public function returnJS() {

        global $page; // get the current page name

        if($page == __CLASS__) { // if this is the chatlogs page, load the JS
            return '<script src="'. PATH .'lib/plugins/'.__CLASS__.'/chats.js"></script>';
        }

    }

    public function editSettings($tables, $names) {

        global $game; // current game id

        $dbl = DBL::getInstance(); // get Echelon db pointer
        $db = DB_B3::getPointer(); // get B3 Db pointer

        $tables_array = self::splitList($tables);
        $names_array = self::splitList($names);

        if(empty($tables_array) || count($tables_array) != count($names_array)) {
            return false;
        }

        foreach($tables_array as $table) : // check each table name is safe and exists in the B3 database
            if(!self::validTableName($table)) {
                return false;
            }
            try {
                $stmt = $db->mysql->prepare("SELECT id FROM $table LIMIT 1"); // throws if the table does not exist
                $stmt->close();
            } catch (mysqli_sql_exception $e) {
                return false;
            }
        endforeach;

        // saveSetting updates the row, or adds it when this game has no chatlogger settings yet
        $dbl->saveSetting('chats_table_'.$game, implode(',', $tables_array));
        $dbl->saveSetting('chats_names_'.$game, implode(',', $names_array));

        return true;
    }

} // end class
