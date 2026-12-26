<?php
/**
 * The bot's command list: read it, show it to players, and put it on a website.
 *
 * B3 and B4 write a "user documentation" file each time they start and on !reconfig ([autodoc] in the bot's
 * main config; by default b3doc.html in the bot's conf folder). It holds every command with the level the bot
 * really asks for, so Echelon reads that file instead of guessing from the plugin configs.
 *
 * Settings, one set per game (<id> = game id), stored as JSON in ech_config:
 *   cmds_src_<id>    type (file|upload), path
 *   cmds_page_<id>   public, max (highest level shown to players), title, intro
 *   cmds_dest_<id>   how (folder|ftps|sftp|ftp), host, port, user, dir, file, url, anycert, key
 *   cmds_pass_<id>   p: the password for the website, for: the account it belongs to
 *   cmds_last_<id>   at, hash, url: the last time the page was published
 * The list itself is remembered in lib/commands-<id>.json.
 */
if ('commands.php' === basename($_SERVER['SCRIPT_FILENAME'] ?? '') && !defined('ECH_ROOT')) {
    die('Please do not load this page directly. Thanks!');
}

class CommandsError extends Exception {}
/** The target file exists and Echelon did not make it: the admin has to agree before it is replaced */
class CommandsOverwrite extends CommandsError {}
/** The folder on this machine is missing or closed: Echelon can create it ($path), or the server's owner has to run $cmd */
class CommandsFolder extends CommandsError {
    public $path, $cmd;
    public function __construct($text, $path = '', $cmd = '') { parent::__construct($text); $this->path = $path; $this->cmd = $cmd; }
}

const CMD_MAX_BYTES = 5242880;                          // no bot writes a list anywhere near 5 MB
const CMD_MARK = '<meta name="generator" content="Echelon bot commands">'; // how Echelon recognises its own page
const CMD_HOW = array('folder', 'ftps', 'sftp', 'ftp');

/* ------------------------------------------------------------------------ settings */

function cmdGet($what, $game) {
    global $config;
    $v = json_decode((string) ($config['cosmos']['cmds_' . $what . '_' . (int) $game] ?? ''), true);
    return is_array($v) ? $v : array();
}

function cmdSet($what, $game, array $value) {
    global $config, $dbl;
    $json = json_encode($value, JSON_UNESCAPED_SLASHES); // other characters stay escaped: the column is latin1
    if (strlen($json) > 255) { $dbl->widenConfigValue(); }
    if (strlen($json) > $dbl->configValueLimit()) { throw new CommandsError('That is too long to save. Use shorter texts.'); }
    $name = 'cmds_' . $what . '_' . (int) $game;
    $dbl->saveSetting($name, $json);
    $config['cosmos'][$name] = $json;
}

function cmdPage($game) {
    return cmdGet('page', $game) + array('public' => 0, 'max' => 100, 'title' => '', 'intro' => '');
}

function cmdIsPublic($game) { return !empty(cmdGet('page', $game)['public']); }

/* ------------------------------------------------------------------------ reading the bot's file */

/** Text from the bot's file: entities decoded, game colour codes and odd characters removed */
function cmdText($v, $max = 1000) {
    $v = html_entity_decode((string) (is_scalar($v) ? $v : ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $v = mb_convert_encoding($v, 'UTF-8', 'UTF-8');
    $v = preg_replace(array('/\^[0-9]/', '/[^\P{C}\n]+/u', '/[ \t]+/', '/ *\n\s*/'), array('', ' ', ' ', "\n"), $v);
    return trim(mb_substr((string) $v, 0, $max));
}

/**
 * Read any of the formats the bot can write (html, oldhtml, htmltable, json, xml).
 * @return array commands: list of name, alias, plugin, usage, text, min, max; levels: level => name
 */
function cmdParse($raw) {
    $rows = array();
    $levels = array();
    $json = null;
    if (preg_match('/^\s*(?:\xEF\xBB\xBF)?\s*\{/', $raw)) {
        $json = json_decode(preg_replace('/^\s*\xEF\xBB\xBF/', '', $raw), true);
    } elseif (preg_match('/\bb[34]doc_data\s*=\s*(\{.*\})\s*;\s*$/m', $raw, $m)) {
        $json = json_decode($m[1], true);
    }
    if (is_array($json)) {
        $rows = is_array($json['commands'] ?? null) ? $json['commands'] : array();
        foreach ((array) ($json['level_info'] ?? array()) as $l) {
            if (isset($l['level'], $l['name'])) { $levels[(int) $l['level']] = cmdText($l['name'], 40); }
        }
    } elseif (preg_match_all('/<b[34]command\s([^>]*)>/', $raw, $tags)) {
        foreach ($tags[1] as $t) {
            preg_match_all('/(\w+)="([^"]*)"/', $t, $a);
            $a = array_combine($a[1], $a[2]);
            // the xml writer escapes the already escaped help text once more
            $rows[] = array('description' => html_entity_decode($a['help'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8')) + $a;
        }
    } elseif (preg_match_all('/<tr class="b[34]command">(.*?)<\/tr>/s', $raw, $trs)) {
        foreach ($trs[1] as $tr) {
            $cell = function ($c) use ($tr) { return preg_match('/<td class="b[34]' . $c . '">(.*?)<\/td>/s', $tr, $m) ? $m[1] : ''; };
            $lvl = function ($c) use ($cell) { return preg_match('/title="(\d+)/', $cell($c), $m) ? $m[1] : trim(strip_tags($cell($c))); };
            $rows[] = array('name' => $cell('Name'), 'alias' => $cell('Alias'), 'plugin' => $cell('Plugin'),
                'description' => $cell('Desc'), 'minlevel' => $lvl('MinLevel'), 'maxlevel' => $lvl('MaxLevel'));
        }
    }

    $out = array();
    foreach ($rows as $r) {
        if (!is_array($r)) { continue; }
        $name = cmdText($r['name'] ?? '', 60);
        if ($name === '' || !is_numeric($r['minlevel'] ?? null)) { continue; }
        $alias = cmdText($r['alias'] ?? '', 60);
        $text = ltrim(cmdText($r['description'] ?? ''), '- ');
        $usage = '';
        if (preg_match('/^([<\[][^\n]*?[>\]]) - (.*)$/s', $text, $m)) { $usage = $m[1]; $text = $m[2]; } // "<name> [<reason>] - kick a player"
        $out[] = array('name' => $name, 'alias' => $alias === $name ? '' : $alias, 'plugin' => cmdText($r['plugin'] ?? '', 60),
            'usage' => $usage, 'text' => mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1),
            'min' => max(0, (int) $r['minlevel']), 'max' => is_numeric($r['maxlevel'] ?? null) ? (int) $r['maxlevel'] : 100);
    }
    if (!$out) { throw new CommandsError('That file is not a command list made by B3 or B4 (no commands were found in it).'); }
    usort($out, function ($a, $b) { return array($a['min'], strtolower($a['name'])) <=> array($b['min'], strtolower($b['name'])); });
    // the older formats carry no group names: use the ones B3 starts with
    if (!$levels) { $levels = array(0 => 'Guest', 1 => 'User', 2 => 'Regular', 20 => 'Moderator', 40 => 'Admin', 60 => 'Full Admin', 80 => 'Senior Admin', 100 => 'Super Admin'); }
    ksort($levels);
    return array('commands' => $out, 'levels' => $levels);
}

function cmdReadFile($path) {
    clearstatcache(true, $path);
    if (!@is_file($path)) { throw new CommandsError('The file ' . $path . ' was not found, or the web server (' . mapcycleWebUser() . ') may not look in that folder.'); }
    if (!@is_readable($path)) { throw new CommandsError('The web server (' . mapcycleWebUser() . ') may not read ' . $path . '.'); }
    if (@filesize($path) > CMD_MAX_BYTES) { throw new CommandsError('That file is too large to be a command list.'); }
    return cmdParse((string) @file_get_contents($path));
}

function cmdCacheFile($game) { return ECH_ROOT . 'lib/commands-' . (int) $game . '.json'; }

function cmdCacheSave($game, array $doc) {
    return @file_put_contents(cmdCacheFile($game), json_encode($doc, JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX) !== false;
}

/**
 * The command list of a game, read again whenever the bot has written a new file.
 * @return array|null commands, levels, at (when the bot wrote it), problem ('' or why the file cannot be read now)
 */
function cmdDoc($game) {
    static $seen = array();
    if (array_key_exists($game, $seen)) { return $seen[$game]; }
    $src = cmdGet('src', $game);
    if (!$src) { return $seen[$game] = null; }
    $doc = json_decode((string) @file_get_contents(cmdCacheFile($game)), true);
    if (!is_array($doc) || empty($doc['commands']) || ($doc['src'] ?? '') !== ($src['path'] ?? '')) { $doc = null; }
    $problem = '';
    if ($src['type'] === 'file') {
        $at = (int) @filemtime($src['path']);
        if (!$doc || $at !== $doc['at']) {
            try {
                $doc = cmdReadFile($src['path']) + array('at' => $at, 'src' => $src['path']);
                cmdCacheSave($game, $doc);
            } catch (CommandsError $e) {
                $problem = $e->getMessage(); // keep showing the last good list (the bot may be writing the file right now)
            }
        }
    }
    return $seen[$game] = $doc ? $doc + array('problem' => $problem) : null;
}

/** Command lists on this machine: next to the config of a running bot, and in the usual places */
function cmdFindFiles() {
    $dirs = array();
    foreach ((array) @glob('/proc/[0-9]*/cmdline') as $f) {
        $a = explode("\0", (string) @file_get_contents($f));
        if (!preg_match('/b[34](_run|\.exe|$)|bigbrotherbot/i', implode(' ', array_slice($a, 0, 3)))) { continue; }
        foreach ($a as $v) { if (preg_match('#^(?:--?[\w-]+=)?(/.+)/[^/]+\.(?:xml|ini)$#i', $v, $m)) { $dirs[] = $m[1]; } }
    }
    $roots = DIRECTORY_SEPARATOR === '\\' ? array('C:/*', 'C:/*/*', 'D:/*', 'D:/*/*') : array('/home/*', '/home/*/*', '/home/*/*/*', '/opt/*', '/opt/*/*', '/srv/*', '/srv/*/*', '/usr/local/*');
    foreach ($roots as $r) { array_push($dirs, $r . '/conf', $r . '/.b3', $r . '/.b4'); }
    $out = array();
    foreach ($dirs as $d) {
        foreach ((array) @glob($d . '/b[34]doc.*') as $f) {
            $f = @realpath($f) ?: $f;
            if (@is_readable($f) && preg_match('/\.(html?|json|xml)$/i', $f)) { $out[$f] = (int) @filemtime($f); }
        }
    }
    arsort($out);
    return array_slice(array_keys($out), 0, 8);
}

/* ------------------------------------------------------------------------ showing it */

/** Name of the group a level belongs to: the lowest group that reaches it */
function cmdLevelName(array $levels, $level) {
    if ($level <= 0) { return 'Everyone'; }
    foreach ($levels as $l => $name) { if ($l >= $level) { return $name; } }
    return 'Level ' . $level;
}

/** The commands players may see */
function cmdForPlayers(array $doc, $max) {
    $doc['commands'] = array_values(array_filter($doc['commands'], function ($c) use ($max) { return $c['min'] <= $max; }));
    return $doc;
}

/** Search box, level picker and the list. The same HTML is used inside Echelon and on the published page. */
function cmdListHtml(array $doc) {
    $e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };
    $by = array();
    foreach ($doc['commands'] as $c) { $by[$c['min']][] = $c; }
    $pick = array();
    foreach ($doc['levels'] as $l => $name) { $pick[$l] = $name; }
    foreach (array_keys($by) as $l) { $pick += array($l => 'Level ' . $l); }
    ksort($pick);

    $h = '<div class="cmd-tools"><label>Search <input type="search" id="cmd-search" placeholder="kick, map, stats ..." autocomplete="off"></label>'
       . '<label>Your level <select id="cmd-level"><option value="">Show all commands</option>';
    foreach ($pick as $l => $name) { $h .= '<option value="' . (int) $l . '">' . $e($name) . ' (' . (int) $l . ')</option>'; }
    $h .= '</select></label><span id="cmd-count" class="cmd-count" role="status">' . count($doc['commands']) . ' commands</span></div>';

    foreach ($by as $l => $list) {
        $h .= '<section class="cmd-group"><h2>' . $e(cmdLevelName($doc['levels'], $l)) . ' <small>' . ($l > 0 ? 'level ' . (int) $l . ' and up' : 'no level needed') . '</small></h2><ul class="cmd-list">';
        foreach ($list as $c) {
            $parts = explode("\n", $c['text'], 2);
            $h .= '<li data-min="' . (int) $c['min'] . '" data-max="' . (int) $c['max'] . '"><div class="cmd-name"><code>' . $e($c['name']) . ($c['usage'] !== '' ? ' <span>' . $e($c['usage']) . '</span>' : '') . '</code>'
                . ($c['alias'] !== '' ? '<small>or <code>' . $e($c['alias']) . '</code></small>' : '') . '</div>'
                . '<div class="cmd-text">' . $e($parts[0]) . (isset($parts[1]) ? '<small>' . nl2br($e($parts[1])) . '</small>' : '')
                . ($c['max'] < 100 ? '<small>Only up to level ' . (int) $c['max'] . '</small>' : '') . '</div>'
                . '<div class="cmd-plugin">' . $e($c['plugin']) . '</div></li>';
        }
        $h .= '</ul></section>';
    }
    return $h . '<p id="cmd-none" class="cmd-none" hidden>No command matches. Try another word or level.</p>';
}

/** Title players see */
function cmdTitle(array $page, $game_name) { return $page['title'] !== '' ? $page['title'] : trim($game_name . ' bot commands'); }

/** Fingerprint of what players would see, to tell when the copy on the website is out of date */
function cmdHash(array $doc, array $page, $game_name) {
    $d = cmdForPlayers($doc, $page['max']);
    return substr(sha1(json_encode(array($d['commands'], $d['levels'], cmdTitle($page, $game_name), $page['intro']))), 0, 16);
}

/** The page for a website: one file that needs nothing else (no scripts, fonts or pictures from anywhere) */
function cmdStandalone(array $doc, array $page, $game_name) {
    $e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };
    $title = $e(cmdTitle($page, $game_name));
    $css = file_get_contents(ECH_ROOT . 'css/commands-page.css') . file_get_contents(ECH_ROOT . 'css/commands.css');
    return "<!doctype html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n" . CMD_MARK . "\n"
        . '<meta name="echelon-build" content="' . cmdHash($doc, $page, $game_name) . "\">\n"
        . "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n<title>$title</title>\n<style>\n$css</style>\n</head>\n<body>\n<main>\n"
        . "<h1>$title</h1>\n" . ($page['intro'] !== '' ? '<p class="intro">' . nl2br($e($page['intro'])) . "</p>\n" : '')
        . cmdListHtml(cmdForPlayers($doc, $page['max'])) . "\n<footer>Updated " . $e(date('j F Y', $doc['at'])) . "</footer>\n</main>\n<script>\n"
        . file_get_contents(ECH_ROOT . 'js/commands.js') . "</script>\n</body>\n</html>\n";
}

/* ------------------------------------------------------------------------ putting it on a website */

/** Check what the admin typed about the website. Returns the cleaned settings; throws with what is wrong. */
function cmdDestClean(array $in) {
    $s = function ($k) use ($in) { return trim((string) (is_scalar($in[$k] ?? '') ? ($in[$k] ?? '') : '')); };
    $d = array('how' => $s('how'), 'dir' => $s('dir'), 'file' => $s('file') !== '' ? $s('file') : 'commands.html', 'url' => $s('url'));
    if (!in_array($d['how'], CMD_HOW, true)) { throw new CommandsError('Choose how Echelon reaches your website.'); }
    if (preg_match('/[\x00-\x1f\x7f]/', implode('', $d))) { throw new CommandsError('One of the fields has a character that cannot be used.'); }
    if (!preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.\-]{0,60}\.html?$/i', $d['file'])) { throw new CommandsError('The page name must end in .html and use only letters, numbers, dots, dashes and underscores, for example commands.html.'); }
    if ($d['url'] !== '') {
        if (!preg_match('#^https?://#i', $d['url'])) { $d['url'] = 'https://' . $d['url']; }
        $p = parse_url($d['url']);
        if (!$p || empty($p['host']) || isset($p['user']) || preg_match('/[\s"<>\\\\]/', $d['url'])) { throw new CommandsError('The web address of the page is not valid. Example: https://www.example.com/commands.html'); }
    }
    if (in_array('..', preg_split('#[/\\\\]#', $d['dir']), true)) { throw new CommandsError('The folder may not contain "..".'); }
    if ($d['how'] === 'folder') {
        $d['dir'] = cmdFolderPath($d['dir']);
        return $d;
    }
    $d['host'] = preg_replace('#^\w+://|/.*$#', '', $s('host'));
    if (!preg_match('/^[A-Za-z0-9]([A-Za-z0-9.\-]{0,250}[A-Za-z0-9])?$/', $d['host'])) { throw new CommandsError('Enter the server name your web host gave you, for example ftp.example.com.'); }
    $d['port'] = $s('port') === '' ? ($d['how'] === 'sftp' ? 22 : 21) : (int) $s('port');
    if ($d['port'] < 1 || $d['port'] > 65535) { throw new CommandsError('The port must be a number from 1 to 65535.'); }
    $d['user'] = $s('user');
    if ($d['user'] === '') { throw new CommandsError('Enter the user name for ' . $d['host'] . '.'); }
    $d['anycert'] = $d['how'] === 'ftps' && !empty($in['anycert']) ? 1 : 0;
    return $d;
}

/** What the saved password belongs to: it is never sent anywhere else */
function cmdDestAccount(array $d) { return implode('|', array($d['how'] ?? '', strtolower($d['host'] ?? ''), $d['port'] ?? '', $d['user'] ?? '')); }

/** Check and save what the admin typed. An empty password keeps the saved one, as long as the account is the same. */
function cmdDestSave($game, array $in) {
    $d = cmdDestClean($in);
    if ($d['how'] !== 'folder') {
        $old = cmdGet('dest', $game);
        $same = ($old['host'] ?? '') === $d['host'] && (int) ($old['port'] ?? 0) === $d['port'];
        $d['key'] = $d['how'] === 'sftp' && $same && empty($in['forget_key']) ? (string) ($old['key'] ?? '') : '';
        $pass = (string) (is_scalar($in['pass'] ?? '') ? ($in['pass'] ?? '') : '');
        if ($pass !== '') { cmdSet('pass', $game, array('p' => $pass, 'for' => cmdDestAccount($d))); }
        elseif (!cmdHasPass($game, $d)) { throw new CommandsError('Enter the password for ' . $d['user'] . ' at ' . $d['host'] . '.'); }
    }
    cmdSet('dest', $game, $d);
}

function cmdHasPass($game, array $d) { return ($d['how'] ?? 'folder') !== 'folder' && (cmdGet('pass', $game)['for'] ?? null) === cmdDestAccount($d); }

/** The saved website settings and password. The first contact with an SFTP server records its key, so a different server is noticed later. */
function cmdDest($game) {
    $d = cmdGet('dest', $game);
    if (!$d) { throw new CommandsError('Fill in how Echelon reaches your website first.'); }
    if ($d['how'] === 'sftp' && empty($d['key'])) {
        $d['key'] = cmdSshKey($d);
        cmdSet('dest', $game, $d);
    }
    return array($d, cmdHasPass($game, $d) ? (string) cmdGet('pass', $game)['p'] : '');
}

function cmdHasSftp() { return function_exists('curl_version') && in_array('sftp', curl_version()['protocols'], true); }

/**
 * One FTP, FTPS or SFTP transfer.
 * @param string $file     '' = list the folder, else the file to read or write
 * @param string|null $put what to write, null = read
 * @return string|null what was read; null when the file does not exist
 */
function cmdRemote(array $d, $pass, $file, $put = null) {
    if (!function_exists('curl_init')) { throw new CommandsError('This needs the PHP curl extension (install php-curl).'); }
    $sftp = $d['how'] === 'sftp';
    if ($sftp && !cmdHasSftp()) { throw new CommandsError('This server\'s PHP cannot do SFTP (its curl was built without it). Use FTPS, or publish to a folder.'); }
    // a folder that starts with / is counted from the top of the server, any other from where the login starts
    $abs = $d['dir'] !== '' && $d['dir'][0] === '/';
    $dir = implode('/', array_map('rawurlencode', array_filter(explode('/', $d['dir']), 'strlen')));
    $path = ($abs ? ($sftp ? '/' : '/%2F') : ($sftp ? '/~/' : '/')) . ($dir !== '' ? $dir . '/' : '') . rawurlencode($file);
    $implicit = $d['how'] === 'ftps' && (int) $d['port'] === 990;
    $url = ($sftp ? 'sftp' : ($implicit ? 'ftps' : 'ftp')) . '://' . $d['host'] . ':' . (int) $d['port'] . $path;

    $got = '';
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_PROTOCOLS => $sftp ? CURLPROTO_SFTP : (CURLPROTO_FTP | CURLPROTO_FTPS),
        CURLOPT_USERNAME => $d['user'], CURLOPT_PASSWORD => $pass,
        CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 60,
        CURLOPT_WRITEFUNCTION => function ($c, $data) use (&$got) {
            if (strlen($got) + strlen($data) > CMD_MAX_BYTES) { return 0; }
            $got .= $data;
            return strlen($data);
        },
    ));
    if ($d['how'] === 'ftps') {
        curl_setopt($ch, CURLOPT_USE_SSL, CURLUSESSL_ALL); // refuse to send the password when the server does not encrypt
        if (!empty($d['anycert'])) { curl_setopt_array($ch, array(CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0)); }
    }
    if ($sftp) {
        curl_setopt($ch, CURLOPT_SSH_AUTH_TYPES, CURLSSH_AUTH_PASSWORD | CURLSSH_AUTH_KEYBOARD);
        if (!empty($d['key'])) { curl_setopt($ch, CURLOPT_SSH_HOST_PUBLIC_KEY_MD5, $d['key']); }
    }
    $fp = null;
    if ($put !== null) {
        $fp = fopen('php://temp', 'w+b');
        fwrite($fp, $put);
        rewind($fp);
        curl_setopt_array($ch, array(CURLOPT_UPLOAD => true, CURLOPT_INFILE => $fp, CURLOPT_INFILESIZE => strlen($put)));
    } elseif ($file === '') {
        curl_setopt($ch, CURLOPT_DIRLISTONLY, true);
    }
    $ok = curl_exec($ch);
    $no = curl_errno($ch);
    $err = curl_error($ch);
    unset($ch);
    if ($fp) { fclose($fp); }
    if ($ok !== false) { return $got; }
    if ($no === 78 && $file !== '' && $put === null) { return null; }  // the file is not there yet

    $where = $d['host'];
    if ($no === 6) { throw new CommandsError('The server name ' . $where . ' does not exist. Check it for typing errors.'); }
    if ($no === 7 || $no === 28) { throw new CommandsError('No answer from ' . $where . ' on port ' . $d['port'] . '. Check the server name and port, and that this web server may connect to it.'); }
    if ($no === 67) { throw new CommandsError($where . ' refused the user name or password.'); }
    if ($no === 64) { throw new CommandsError($where . ' does not offer encrypted FTP. Choose SFTP if your host has it, or plain FTP.'); }
    if (stripos($err, 'fingerprint') !== false) { throw new CommandsError($where . ' identifies itself with a different key than before. If your host moved or reinstalled the server, tick "Forget the saved key" and try again; otherwise ask your host first.'); }
    if ($no === 60 || $no === 51) { throw new CommandsError('The security certificate of ' . $where . ' could not be verified (' . $err . '). Hosts often use one certificate for all customers: use the server name on it, or tick "Accept any certificate".'); }
    if ($no === 9 || $no === 78) { throw new CommandsError('The folder "' . $d['dir'] . '" was not found on ' . $where . ', or this user may not open it.'); }
    if ($put !== null && ($no === 25 || $no === 70)) { throw new CommandsError($where . ' did not accept the file. The user may not write to that folder, or the disk is full.'); }
    throw new CommandsError('The connection to ' . $where . ' failed: ' . ($err !== '' ? $err : 'error ' . $no) . '.');
}

/** The fingerprint an SFTP server shows, '' when it cannot be learned. No password is sent for this. */
function cmdSshKey(array $d) {
    if (!cmdHasSftp()) { return ''; }
    $ch = curl_init('sftp://' . $d['host'] . ':' . (int) $d['port'] . '/');
    curl_setopt_array($ch, array(CURLOPT_PROTOCOLS => CURLPROTO_SFTP, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 20,
        CURLOPT_USERNAME => 'x', CURLOPT_SSH_HOST_PUBLIC_KEY_MD5 => str_repeat('0', 32))); // never matches, so curl stops and names the real one
    curl_exec($ch);
    $err = curl_error($ch);
    unset($ch);
    return preg_match('/Remote ([0-9a-f]{32}) is not equal/i', $err, $m) ? strtolower($m[1]) : '';
}

/** A full path as the admin typed it, without the slash at the end; throws when it is not one */
function cmdFolderPath($dir) {
    $dir = trim((string) $dir);
    if (preg_match('/[\x00-\x1f\x7f]/', $dir)) { throw new CommandsError('The folder has a character that cannot be used.'); }
    if (in_array('..', preg_split('#[/\\\\]#', $dir), true)) { throw new CommandsError('The folder may not contain "..".'); }
    // a path of the other system would be taken as a name inside Echelon's own folder
    if (!preg_match(DIRECTORY_SEPARATOR === '/' ? '#^/#' : '#^(/|[A-Za-z]:[/\\\\])#', $dir)) { throw new CommandsError('Enter the full path of the website\'s folder, for example /var/www/html.'); }
    $cut = rtrim($dir, '/\\');
    return $cut === '' ? '/' : (preg_match('/^[A-Za-z]:$/', $cut) ? $cut . '\\' : $cut); // "/" and "C:\" keep theirs
}

/** The nearest folder above (or at) this path that exists */
function cmdFolderAbove($dir) {
    while (!@is_dir($dir) && dirname($dir) !== $dir) { $dir = dirname($dir); }
    return $dir;
}

/**
 * Can Echelon put a page in this folder of this machine? Returns when it can, else throws what is wrong and what helps.
 * @param bool $create make the folder (and those above it) when it is missing: owned by the web server, readable for all
 */
function cmdFolderCheck($dir, $create = false) {
    $dir = cmdFolderPath($dir);
    $user = mapcycleWebUser();
    $unix = DIRECTORY_SEPARATOR === '/';
    $q = "'" . str_replace("'", "'\\''", $dir) . "'"; // escapeshellarg() drops letters such as an umlaut in some locales
    $g = $unix && function_exists('posix_getgrgid') ? @posix_getgrgid(posix_getegid()) : false;
    $group = !empty($g['name']) ? $g['name'] : $user;
    $windows = ' Give ' . $user . ' the right to change it (Properties, Security).';
    clearstatcache();
    if (@is_dir($dir)) {
        if (@is_writable($dir)) { return; }
        throw new CommandsFolder('The web server (' . $user . ') may not write to ' . $dir . '.' . ($unix ? ' A folder just for this page is safest, for example ' . rtrim($dir, '/') . '/commands. To open this one anyway, run this on the server once, then test again:' : $windows),
            '', $unix ? 'sudo chgrp ' . $group . ' ' . $q . ' && sudo chmod g+w ' . $q : '');
    }
    if (@file_exists($dir)) { throw new CommandsError($dir . ' is a file, not a folder.'); }
    $up = cmdFolderAbove($dir);
    if (!@is_dir($up) || ($unix && !@is_executable($up))) { throw new CommandsError('The web server (' . $user . ') may not look in ' . $up . ', so Echelon cannot tell whether ' . $dir . ' is there.'); }
    $todo = array();
    for ($d = $dir; $d !== $up; $d = dirname($d)) { array_unshift($todo, $d); }
    if (@file_exists($todo[0])) { throw new CommandsError($todo[0] . ' is a file, not a folder.'); }
    $text = 'The folder ' . $dir . ' does not exist' . (count($todo) > 1 ? ' (there is no ' . $todo[0] . ', so check the spelling)' : '') . '.';
    if (!@is_writable($up)) {
        throw new CommandsFolder($text . ' The web server (' . $user . ') may not create it in ' . $up . '.' . ($unix ? ' Run this on the server once, then test again:' : $windows),
            '', $unix ? 'sudo install -d -o ' . $user . ' -g ' . $group . ' -m 755 ' . $q : '');
    }
    if (!$create) { throw new CommandsFolder($text, $dir); }
    foreach ($todo as $d) {
        if (!@mkdir($d, 0755) && !@is_dir($d)) { throw new CommandsError('The folder ' . $d . ' could not be created.'); }
        @chmod($d, 0755); // whatever the umask says: the website has to be able to read it
    }
}

/** Log in and open the folder; nothing is changed. Returns the page that is there now, null when there is none. */
function cmdTargetRead(array $d, $pass) {
    if ($d['how'] === 'folder') {
        cmdFolderCheck($d['dir']);
        $f = rtrim($d['dir'], '/\\') . DIRECTORY_SEPARATOR . $d['file'];
        return file_exists($f) ? (string) @file_get_contents($f, false, null, 0, 4096) : null;
    }
    cmdRemote($d, $pass, ''); // says clearly when the folder is wrong
    return cmdRemote($d, $pass, $d['file']);
}

/** Does the web address show the page we just wrote? '' = yes, else what is wrong. */
function cmdLiveProblem($url, $hash) {
    if (!function_exists('curl_init')) { return ''; }
    $got = '';
    $ch = curl_init($url . (strpos($url, '?') === false ? '?' : '&') . 'v=' . $hash); // past any cache
    curl_setopt_array($ch, array(
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 4, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => 'Echelon-3',
        CURLOPT_WRITEFUNCTION => function ($c, $data) use (&$got) { $got .= $data; return strlen($got) > 4096 ? 0 : strlen($data); }, // the mark is at the top
    ));
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    unset($ch);
    if (strpos($got, 'content="' . $hash . '"') !== false) { return ''; }
    if ($code === 0) { return 'Echelon could not open the web address to check it. Open it yourself to be sure.'; }
    return $code === 200 ? 'The web address shows something else. Check that the folder and the web address belong together.'
        : 'The web address answers "HTTP ' . $code . '". Check that the folder and the web address belong together.';
}

/**
 * Put the page on the website.
 * @param bool $replace the admin agreed to replace a file that Echelon did not make
 * @return array url, warning
 */
function cmdPublish($game, $game_name, $replace = false) {
    $doc = cmdDoc($game);
    if (!$doc) { throw new CommandsError('There is no command list yet. Do step 1 first.'); }
    list($d, $pass) = cmdDest($game);
    $page = cmdPage($game);
    $html = cmdStandalone($doc, $page, $game_name);
    $old = cmdTargetRead($d, $pass);
    if ($old !== null && !$replace && strpos($old, CMD_MARK) === false) {
        throw new CommandsOverwrite('There is already a file named ' . $d['file'] . ' in that folder and Echelon did not make it. Replace it?');
    }
    if ($d['how'] === 'folder') {
        $f = rtrim($d['dir'], '/\\') . DIRECTORY_SEPARATOR . $d['file'];
        $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.part';
        if (@file_put_contents($tmp, $html) !== strlen($html) || !@chmod($tmp, 0644) || !@rename($tmp, $f)) {
            @unlink($tmp);
            throw new CommandsError('The page could not be written to ' . $f . '.');
        }
    } else {
        cmdRemote($d, $pass, $d['file'], $html);
    }
    $hash = cmdHash($doc, $page, $game_name);
    cmdSet('last', $game, array('at' => time(), 'hash' => $hash, 'url' => $d['url']));
    return array('url' => $d['url'], 'warning' => $d['url'] !== '' ? cmdLiveProblem($d['url'], $hash) : '');
}

/** Is the copy on the website older than the bot's commands or the page texts? */
function cmdOutdated($game, $game_name) {
    $last = cmdGet('last', $game);
    $doc = $last ? cmdDoc($game) : null;
    return $doc && $last['hash'] !== cmdHash($doc, cmdPage($game), $game_name);
}
