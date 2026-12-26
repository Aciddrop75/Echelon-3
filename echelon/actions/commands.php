<?php
/**
 * Settings > Commands Page. Needs the manage_settings permission; the game is named in the address (?game=N).
 *  GET  t=preview | t=download   the page as it would be published
 *  POST a JSON object with t:    (JSON because the old word filter in inc/ctracker.php refuses form fields with
 *                                 harmless texts such as "/home/www", ".json" or "example.pl")
 *   src_file  path               read the list from a file on this machine
 *   src_text  text               use a list the admin picked on his own computer
 *   page      public, max, title, intro
 *   browse    path               the folders in a folder of this machine
 *   mkdir     path               create a folder on this machine
 *   check     + website fields   save them, log in and look, change nothing
 *   publish   + website fields   save them and put the page there; replace=1: also over a file Echelon did not make
 */
$auth_name = 'manage_settings';
$b3_conn = false;
require '../inc.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $doc = cmdDoc($game);
    if (!$doc) { sendBack('There is no command list yet.'); exit; }
    header('Content-Type: text/html; charset=utf-8');
    if (($_GET['t'] ?? '') === 'download') { header('Content-Disposition: attachment; filename="' . (cmdGet('dest', $game)['file'] ?? 'commands.html') . '"'); }
    echo cmdStandalone($doc, cmdPage($game), $game_name);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
function cmdJson($ok, array $extra = array(), $code = 200) {
    http_response_code($code);
    echo json_encode(array('ok' => $ok) + $extra, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
csrfCheck(true);
$in = json_decode((string) file_get_contents('php://input', false, null, 0, CMD_MAX_BYTES * 2), true);
if (!is_array($in) || !empty($no_games)) { cmdJson(false, array('error' => 'The request could not be read.'), 400); }
$who = (string) ($_SESSION['username'] ?? '');
session_write_close(); // a slow web host must not hold up this admin's other pages

$str = function ($k, $max) use ($in) { return mb_substr(trim((string) (is_scalar($in[$k] ?? '') ? ($in[$k] ?? '') : '')), 0, $max); };

try {
    switch ($in['t'] ?? '') {
        case 'src_file':
            $path = $str('path', 220);
            if (!preg_match('#^(/|[A-Za-z]:[/\\\\])#', $path)) { throw new CommandsError('Enter the full path of the file, for example /home/b3/b4/conf/b3doc.html.'); }
            $doc = cmdReadFile($path) + array('at' => (int) @filemtime($path), 'src' => $path);
            cmdCacheSave($game, $doc);
            cmdSet('src', $game, array('type' => 'file', 'path' => $path));
            cmdJson(true, array('count' => count($doc['commands'])));
        case 'src_text':
            $doc = cmdParse(is_string($in['text'] ?? null) ? $in['text'] : '') + array('at' => time(), 'src' => '');
            if (!cmdCacheSave($game, $doc)) { throw new CommandsError('Echelon could not save the list: the web server (' . mapcycleWebUser() . ') may not write to the lib folder.'); }
            cmdSet('src', $game, array('type' => 'upload', 'path' => ''));
            cmdJson(true, array('count' => count($doc['commands'])));
        case 'page':
            cmdSet('page', $game, array('public' => empty($in['public']) ? 0 : 1, 'max' => max(0, min(100, (int) $str('max', 3))), 'title' => $str('title', 80), 'intro' => $str('intro', 280)));
            cmdJson(true);
        case 'browse':
            $path = $str('path', 400);
            $r = mapcycleBrowse($path === '' ? '' : cmdFolderAbove(cmdFolderPath($path)));
            if (isset($r['path'])) { $r += array('parent' => dirname($r['path']) !== $r['path'] ? dirname($r['path']) : ''); }
            if ($r['ok']) {
                $r['entries'] = array_values(array_filter($r['entries'], function ($f) { return $f['type'] === 'dir'; }));
                $r['writable'] = is_writable($r['path']);
            }
            cmdJson($r['ok'], $r);
        case 'mkdir':
            $path = cmdFolderPath($str('path', 400));
            $new = !@is_dir($path);
            cmdFolderCheck($path, true);
            if ($new) { echLog('commands', 'Folder ' . $path . ' created by ' . $who . '.'); }
            cmdJson(true, array('path' => $path));
        case 'check':
        case 'publish':
            cmdDestSave($game, $in);
            if ($in['t'] === 'check') {
                list($d, $pass) = cmdDest($game);
                $there = cmdTargetRead($d, $pass);
                cmdJson(true, array('exists' => $there !== null, 'ours' => $there !== null && strpos($there, CMD_MARK) !== false));
            }
            $r = cmdPublish($game, $game_name, !empty($in['replace']));
            echLog('commands', 'Commands page of ' . $game_name . ' published by ' . $who . '.');
            cmdJson(true, $r);
    }
    cmdJson(false, array('error' => 'Unknown request.'), 400);
} catch (CommandsOverwrite $e) {
    cmdJson(false, array('error' => $e->getMessage(), 'replace' => true));
} catch (CommandsFolder $e) {
    cmdJson(false, array('error' => $e->getMessage(), 'mkdir' => $e->path, 'cmd' => $e->cmd));
} catch (CommandsError $e) {
    cmdJson(false, array('error' => $e->getMessage()));
}
