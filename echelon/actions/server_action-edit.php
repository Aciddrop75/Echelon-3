<?php
$auth_name = 'server_action';
require '../inc.php';

csrfCheck();

$action = (string) filter_input(INPUT_POST, 't');
$map = trim((string) filter_input(INPUT_POST, 'map'));

# which "job" file each action writes (the job on the game server picks the file up)
$files = array(
    'restartb3'  => 'restartb3.txt',
    'restarturt' => 'restarturt.txt',
    'restartts3' => 'restartts3.txt',
    'removemap'  => 'removemap.txt'
);

if ($action === '' || !isset($files[$action])) {
    sendBack('There is a problem. There was no valid action specified.');
}

if (empty($server_action_path)) {
    sendBack('Server actions are not set up. Set $server_action_path in inc/config.php to a folder the web server can write to.');
}
$dir = rtrim($server_action_path, '/\\') . '/';
if (!is_dir($dir) || !is_writable($dir)) {
    sendBack('The server action folder is missing or not writable by the web server: ' . htmlspecialchars($dir, ENT_QUOTES));
}

if ($action === 'removemap') {
    // the map name ends up in a file that another program acts on, so only a plain file name is accepted
    if ($map === '' || strlen($map) > 50 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_\-\.]*$/', $map) || strpos($map, '..') !== false) {
        sendBack('A map name like ut4_abbey.pk3 is needed (letters, numbers, _ - and . only).');
    }
    $content = $map;
} else {
    $content = 'text'; // the restart jobs only look at whether the file exists
}

if (file_put_contents($dir . $files[$action], $content, LOCK_EX) === false) {
    sendBack('The job file could not be written.');
}

sendGood('The file was created. The job will pick it up.');
