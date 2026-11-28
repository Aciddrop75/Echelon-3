<?php
/**
 * Fill in map pictures from the maps' own .pk3 files (their level shots). AJAX, JSON answer.
 *
 *  t=scan    look through the .pk3 files on the server (every game folder: the saved list, MAP_PK3_DIR, the servers' Mapcycle File folders)
 *  t=upload  take the pictures from an uploaded .pk3 / .zip (field "pk3")
 *  t=folders list the game folders (saved, found through the servers) and suggestions of folders to add
 *  t=setdir  save the list of game folders (field "folders" = JSON [{label, path}]; or "dirs" = paths to add); scan=1 also extracts
 * Optional: id (only this map), replace=1 (replace pictures that exist already). Header X-CSRF-Token.
 */
$auth_name = 'mapconfig';
$b3_conn = true;
require '../../inc.php';

header('Content-Type: application/json; charset=utf-8');
function mcxJson($ok, $extra = array(), $code = 200) {
    http_response_code($code);
    echo json_encode(array_merge(array('ok' => $ok), $extra), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    mcxJson(false, array('error' => 'POST required.'), 405);
}
csrfCheck(true);
session_write_close(); // the work below can take a while: release the session lock so the rest of Echelon keeps responding

$t = $_POST['t'] ?? '';

if ($t === 'folders') { // the list for Settings: what is saved, what Echelon found by itself, and what could be added
    $servers = $dbl->getServers($game);
    $mc = !empty($servers) ? trim((string) $servers[0]['mapcyclefile']) : '';
    $out = array();
    foreach (mapGameFolders($mc) as $f) { $out[] = $f + array('name' => mapFolderName($f)); }
    mcxJson(true, array('folders' => $out, 'suggest' => mapPk3Suggestions($mc)));
}

if ($t === 'setdir') {
    // "folders" = JSON [{label, path}, ...]; "dirs" = plain text, one path per line (the quick box on the Map Config page)
    $items = array();
    if (isset($_POST['folders'])) {
        $j = json_decode((string) $_POST['folders'], true);
        if (!is_array($j)) { mcxJson(false, array('error' => 'The folder list was not understood.'), 400); }
        foreach ($j as $row) {
            if (!is_array($row)) { continue; }
            $items[] = array('label' => (string) ($row['label'] ?? ''), 'path' => (string) ($row['path'] ?? ''));
        }
    } else {
        foreach (preg_split('/\r\n|\r|\n|\|/', (string) ($_POST['dirs'] ?? '')) as $l) { $items[] = array('label' => '', 'path' => $l); }
        // the quick box adds to the list (it must not drop the folders that have names)
        $keep = mapFolderStore();
        $items = array_merge($keep, $items);
    }
    $clean = array(); $seen = array();
    foreach ($items as $it) {
        if (trim($it['path']) === '' && trim($it['label']) === '') { continue; }
        if (trim($it['path']) === '') { continue; }
        list($p, $err) = mapPathClean($it['path']);
        if ($p === null) { mcxJson(false, array('error' => htmlspecialchars(trim($it['path']), ENT_QUOTES) . ': ' . $err)); }
        $key = DIRECTORY_SEPARATOR === '\\' ? strtolower($p) : $p;
        if (isset($seen[$key])) { continue; }
        $seen[$key] = true;
        $clean[] = array('label' => $it['label'], 'path' => $p);
    }
    if (count($clean) > MAP_FOLDERS_MAX) { mcxJson(false, array('error' => 'Too many folders: the most Echelon keeps is ' . MAP_FOLDERS_MAX . '.')); }
    mapFolderSave($clean);
    echLog('mapconfig', 'Game folders saved: ' . implode(' | ', array_map(function ($c) { return $c['path']; }, $clean)));
    $dirs = array(); $paths = array();
    foreach ($clean as $c) { $dirs[] = array('path' => $c['path'], 'pk3' => count((array) glob($c['path'] . '/*.[pP][kK]3'))); $paths[] = $c['path']; }
    if (!empty($_POST['scan'])) {
        $names = array();
        foreach ($db->getMapconfigs() as $m) { $names[] = $m['mapname']; }
        $r = mapPk3Scan(mapPk3Dirs(''), $names, false); // every folder, including the ones found through the servers
        mcxJson(true, array('dirs' => $dirs, 'saved' => $r['saved'], 'missing' => $r['missing'], 'errors' => $r['errors'], 'files' => $r['files']));
    }
    mcxJson(true, array('dirs' => $dirs));
}

// which maps may get a picture
$names = array();
$id = $_POST['id'] ?? '';
if ($id !== '' && $id !== '0') {
    $map = (is_string($id) && ctype_digit($id)) ? $db->getMapconfig((int) $id) : null;
    if (!$map) { mcxJson(false, array('error' => 'That map no longer exists.'), 404); }
    $names[] = $map['mapname'];
} else {
    foreach ($db->getMapconfigs() as $m) { $names[] = $m['mapname']; }
}
$replace = !empty($_POST['replace']);

if ($t === 'scan') {
    $servers = $dbl->getServers($game);
    $dirs = mapPk3Dirs(!empty($servers) ? trim((string) $servers[0]['mapcyclefile']) : '');
    if (!$dirs) {
        mcxJson(false, array('error' => 'No readable map folder was found. Set MAP_PK3_DIR in inc/config.php to the folder that holds your .pk3 files, or upload a .pk3 instead.'));
    }
    $r = mapPk3Scan($dirs, $names, $replace);
    mcxJson(true, array('saved' => $r['saved'], 'missing' => $r['missing'], 'errors' => $r['errors'], 'files' => $r['files']));
}

if ($t === 'upload') {
    $f = $_FILES['pk3'] ?? null;
    if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        mcxJson(false, array('error' => 'The file was not received. Large .pk3 files can exceed the upload_max_filesize / post_max_size limits of this server (currently ' . ini_get('upload_max_filesize') . ' / ' . ini_get('post_max_size') . ').'), 400);
    }
    if (!preg_match('/\.(pk3|zip)$/i', (string) $f['name']) || !is_uploaded_file($f['tmp_name'])) {
        mcxJson(false, array('error' => 'Please choose a .pk3 (or .zip) file.'), 400);
    }
    $wanted = array();
    foreach ($names as $n) { $wanted[mapSlug($n)] = $n; }
    @set_time_limit(120);
    $r = mapPk3Extract($f['tmp_name'], $wanted, $replace);
    mcxJson(true, array('saved' => $r['saved'], 'skipped' => $r['skipped'], 'errors' => $r['errors']));
}

mcxJson(false, array('error' => 'Unknown command.'), 400);
