<?php
$auth_name = 'listmgmt';
require '../inc.php';

csrfCheck();

$lf = "\n";  /// NOTE: using unix LF of just \n.  Windows may need CRLF /r/n

/// The list files live in the same folder as the server action files ($server_action_path in inc/config.php).
$base = (isset($server_action_path) && $server_action_path !== '') ? $server_action_path : '../../echelonv1/files/';
$base = rtrim($base, '/\\') . '/';

/// NOTE: these need to correspond to the names in the listmgmt.php file
$listArray = [
    "banlistvpn" => $base . "banlistvpn.txt",
    "banlistrfa" => $base . "banlistrfa.txt",
    "ipwhitelist" => $base . "ipwhitelist.txt",
    "guidbanlist" => $base . "guidbanlist.txt",
    "banlist" => $base . "banlist.txt"
];

$list = (string) filter_input(INPUT_POST, 'list');
$t = (string) filter_input(INPUT_POST, 't');

// one entry per line: remove anything that could split or break the line, and anything that is not a normal address/guid character
$data = trim((string) filter_input(INPUT_POST, 'data'));
$data = preg_replace('/[\x00-\x1F\x7F]+/', '', $data);

if ($list === '' || !isset($listArray[$list])) {
    sendBack('Please choose one of the lists first.');
}
if ($data === '' || $t === '') {
    sendBack('There is a problem. There was no data to work with.');
}
if (!in_array($t, array('S', 'A', 'D'), true)) {
    sendBack('Unknown action.');
}
if (strlen($data) > 64 || !preg_match('/^[A-Za-z0-9.:\/_\-\[\]]+$/', $data)) {
    sendBack('That value contains characters that are not allowed in a ban/white list (letters, numbers and . : / _ - only).');
}

$file = $listArray[$list];

if ($list === 'banlist' && substr($data, -3) !== ':-1') { // the ban list wants the time (-1 = permanent) on the end
    $data .= ':-1';
}

if (!is_file($file) || !is_readable($file)) {
    sendBack('The ' . $list . ' file could not be read. Check $server_action_path in inc/config.php and that the file exists.');
}

/** Read a list into an array of lines (no trailing empty line). */
function listRead($file, $lf) {
    $raw = file_get_contents($file);
    if ($raw === false) {
        return false;
    }
    $lines = explode($lf, str_replace("\r\n", $lf, $raw));
    if (end($lines) === '') {
        array_pop($lines);
    }
    return $lines;
}

if ($t === 'S') {  // search
    $array = listRead($file, $lf);
    if ($array === false) {
        sendBack('The ' . $list . ' file could not be read.');
    }
    $rec = 1;  // record count, aka row, line number
    foreach ($array as $row) {
        // separate off CIDR range value if present (1.2.3.4/24)
        $rowip = explode("/", $row);
        if ($rowip[0] === $data) {
            sendGood('The data was found: ' . $row . ' is record ' . $rec . ' in list ' . $list . ' of ' . count($array) . ' records.');
        }
        $rec++;
    }
    sendBack('The data was not found in ' . count($array) . ' records.');
}

if (!is_writable($file)) {
    sendBack('The ' . $list . ' file is not writable by the web server, so it can not be changed.');
}

if ($t === 'A') {  // add
    $fh = fopen($file, 'c+');
    if (!$fh || !flock($fh, LOCK_EX)) {
        sendBack('The ' . $list . ' file could not be locked for writing.');
    }
    $size = filesize($file);
    $needs_lf = false;
    if ($size > 0) { // make sure the new entry starts on its own line
        fseek($fh, -1, SEEK_END);
        $needs_lf = (fread($fh, 1) !== $lf);
    }
    fseek($fh, 0, SEEK_END);
    $ok = fwrite($fh, ($needs_lf ? $lf : '') . $data . $lf) !== false;
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    if (!$ok) {
        sendBack('The data could not be written.');
    }
    sendGood('The data has been added.');
}

// delete
$fh = fopen($file, 'c+');
if (!$fh || !flock($fh, LOCK_EX)) {
    sendBack('The ' . $list . ' file could not be locked for writing.');
}
$raw = stream_get_contents($fh);
$array = explode($lf, str_replace("\r\n", $lf, (string) $raw));
$found = false;
$keep = array();
foreach ($array as $row) {
    $rowip = explode("/", $row);
    if ($rowip[0] === $data) {
        $found = true;
        continue;
    }
    $keep[] = $row;
}
if ($found) {
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, implode($lf, $keep));
    fflush($fh);
}
flock($fh, LOCK_UN);
fclose($fh);

if ($found) {
    sendGood('The data has been deleted, now ' . count($keep) . ' records.');
}
sendBack('The data has not been deleted from ' . count($array) . ' records.');
