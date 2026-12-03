<?php
/**
 * Download missing maps into the game files folder. AJAX, JSON answer. Needs the mapconfig permission.
 *
 *  t=status             which maps in Map Config are missing, per game folder (field "name" = only that map).
 *                       Blacklisted maps are left out of "missing" and named in "blocked".
 *  t=get   name         download that map from the configured sites into the folders that lack it (optional "targets" = folder numbers, comma separated).
 *                       A file of that name that is already there but does not hold the map is only replaced with overwrite=1;
 *                       without it the answer has needs_overwrite / exists so the page can ask first.
 * Header X-CSRF-Token. The sites themselves are set under Settings > Maps & World Map (manage_settings).
 */
$auth_name = 'mapconfig';
$b3_conn = true;
require '../../inc.php';

header('Content-Type: application/json; charset=utf-8');
function mdlJson($ok, $extra = array(), $code = 200) {
    http_response_code($code);
    echo json_encode(array_merge(array('ok' => $ok), $extra), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { mdlJson(false, array('error' => 'POST required.'), 405); }
csrfCheck(true);
session_write_close(); // the work below can take a while: release the session lock so the rest of Echelon keeps responding

$t = $_POST['t'] ?? '';
$servers = $dbl->getServers($game);
$mcfile = !empty($servers) ? trim((string) $servers[0]['mapcyclefile']) : '';
$folders = array_values(array_filter(mapGameFolders($mcfile), function ($f) { return $f['readable']; }));
$dirs = array_map(function ($f) { return $f['path']; }, $folders);
$sources = mapDlSources();

if ($t === 'status') {
    $info = array('sources' => count($sources), 'folder' => $dirs ? $dirs[0] : '', 'writable' => mapDlTargetDir($dirs) !== '', 'curl' => function_exists('curl_init'), 'zip' => class_exists('ZipArchive'));
    if (!$dirs) { mdlJson(true, $info + array('missing' => array(), 'none' => array(), 'folders' => array(), 'blocked' => array())); }
    $names = array(); $blocked = array();
    $one = (string) ($_POST['name'] ?? '');
    if ($one !== '') { $names[] = $one; }
    else { foreach ($db->getMapconfigs() as $m) { $names[] = $m['mapname']; } }
    $names = array_values(array_filter($names, function ($n) use (&$blocked) { if (mapBlacklisted($n) !== null) { $blocked[] = $n; return false; } return true; })); // never offered for download
    $by = mapMissingByFolder($names, $dirs);
    $union = array(); $count = array();
    foreach ($by as $list) { foreach ($list as $n) { $count[strtolower($n)] = ($count[strtolower($n)] ?? 0) + 1; $union[strtolower($n)] = $n; } }
    $none = array();
    foreach ($union as $k => $n) { if ($count[$k] === count($dirs)) { $none[] = $n; } }
    $out = array();
    foreach ($folders as $i => $f) {
        $out[] = array('i' => $i, 'path' => $f['path'], 'name' => mapFolderName($f), 'src' => $f['src'], 'writable' => $f['writable'], 'pk3' => $f['pk3'], 'missing' => $by[$f['path']]);
    }
    $extra = array('missing' => array_values($union), 'none' => $none, 'folders' => $out, 'blocked' => $blocked);
    if ($one !== '') { // the map editor: does this name belong to a file that holds a map with another name?
        mapPk3Catalog($dirs, $per, $alias);
        $k = strtolower($one);
        if (isset($alias[$k])) {
            $twin = false;
            foreach ($db->getMapconfigs() as $m) { if (strcasecmp($m['mapname'], $alias[$k]['map']) === 0) { $twin = $m['mapname']; break; } }
            $extra['alias'] = array('map' => $alias[$k]['map'], 'file' => basename($alias[$k]['file']), 'twin' => $twin);
        }
    }
    mdlJson(true, $info + $extra);
}

if ($t === 'get') {
    $name = trim((string) ($_POST['name'] ?? ''));
    if (!mapNameValid($name)) { mdlJson(false, array('error' => 'That is not a valid map name.'), 400); }
    if (mapBlacklisted($name) !== null) { // checked first: nothing is looked up or fetched for a blacklisted map
        echLog('mapconfig', 'Map download ' . $name . ' refused: blacklisted');
        mdlJson(false, array('error' => MAP_BLACKLIST_TEXT, 'blacklisted' => true, 'map' => $name));
    }
    $known = false;
    foreach ($db->getMapconfigs() as $m) { if (strcasecmp($m['mapname'], $name) === 0) { $known = true; $name = $m['mapname']; break; } }
    if (!$known) { mdlJson(false, array('error' => 'That map is not in Map Config.'), 404); } // only maps the admins listed can be fetched
    if (!$dirs) { mdlJson(false, array('error' => 'Set the game files folder first (Settings > Maps & World Map).')); }
    // optional: only these folders (numbers from the status answer, comma separated); never a path from the request
    $only = null;
    if (isset($_POST['targets']) && trim((string) $_POST['targets']) !== '') {
        $only = array();
        foreach (explode(',', (string) $_POST['targets']) as $ix) {
            if (ctype_digit(trim($ix)) && isset($dirs[(int) $ix])) { $only[] = $dirs[(int) $ix]; }
        }
        if (!$only) { mdlJson(false, array('error' => 'None of the chosen folders exists.'), 400); }
    }
    @set_time_limit(300);
    $r = mapDownload($name, $dirs, $only, !empty($_POST['overwrite']) && $_POST['overwrite'] === '1');
    echLog('mapconfig', 'Map download ' . $name . (!empty($_POST['overwrite']) && $_POST['overwrite'] === '1' ? ' (overwrite confirmed)' : '') . ': ' . ($r['ok'] ? 'saved ' . $r['file'] . ' into ' . implode(', ', $r['dirs']) . ' from ' . $r['host'] : 'failed (' . $r['error'] . ')') . (!empty($r['failed']) && $r['ok'] ? ' (not saved: ' . implode('; ', array_map(function ($f) { return $f[0] . ' - ' . $f[1]; }, $r['failed'])) . ')' : ''));
    if (!$r['ok']) {
        mdlJson(false, array('error' => $r['error'], 'tried' => $r['tried'], 'needs_overwrite' => !empty($r['needs_overwrite']), 'exists' => $r['exists'], 'blacklisted' => !empty($r['blacklisted']), 'bad' => $r['bad'] ?? array(), 'map' => $name));
    }
    mdlJson(true, array('file' => $r['file'], 'host' => $r['host'], 'dirs' => $r['dirs'], 'failed' => $r['failed'], 'exists' => $r['exists'], 'size_mb' => round($r['size'] / 1048576, 1), 'picture' => !empty($r['saved']),
        'inside' => $r['inside'] ?? '', 'replaced' => count($r['replaced'] ?? array()), 'backups' => array_map('basename', $r['backups'] ?? array()), 'map' => $name));
}

mdlJson(false, array('error' => 'Unknown command.'), 400);
