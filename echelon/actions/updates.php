<?php
/**
 * Settings > Updates (AJAX, JSON answer). Needs the manage_settings permission.
 *  t=check         ask GitHub for the newest release now
 *  t=install       update to it ([repair=1]: write the files of the installed version again)
 *  t=status        is an update running, and how did the last one go
 *  t=notice, on    show or hide the notice on the dashboard
 */
$auth_name = 'manage_settings';
$b3_conn = false;
require '../inc.php';
require_once '../inc/updater.php';

header('Content-Type: application/json; charset=utf-8');
function updJson($ok, array $extra = array(), $code = 200) {
    http_response_code($code);
    echo json_encode(array('ok' => $ok) + $extra, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { updJson(false, array('error' => 'POST required.'), 405); }
csrfCheck(true);
$who = (string) ($_SESSION['username'] ?? '');
session_write_close(); // a download takes a while: do not hold up this admin's other pages

try {
    switch ($_POST['t'] ?? '') {
        case 'check':
            $r = updLatest(true);
            updJson(true, array('version' => $r['version'], 'newer' => updIsNewer($r['version'], ECH_VERSION)));
        case 'install':
            $r = updRun(($_POST['repair'] ?? '') === '1');
            if ($r['written'] || $r['removed']) { echLog('update', 'Echelon ' . $r['from'] . ' -> ' . $r['version'] . ' by ' . $who . ': ' . $r['written'] . ' files written, ' . $r['removed'] . ' removed.'); }
            updJson(true, array('version' => $r['version'], 'written' => $r['written'], 'removed' => $r['removed']));
        case 'status':
            $l = updLast();
            updJson(true, array('running' => updRunning(), 'at' => (int) ($l['at'] ?? 0), 'error' => (string) ($l['error'] ?? '')));
        case 'notice':
            $dbl->saveSetting('update_notice', ($_POST['on'] ?? '') === '1' ? '1' : '0');
            updJson(true);
    }
    updJson(false, array('error' => 'Unknown action.'), 400);
} catch (UpdateError $e) {
    updJson(false, array('error' => $e->getMessage()));
}
