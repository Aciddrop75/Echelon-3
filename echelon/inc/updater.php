<?php
/**
 * Updating Echelon from the website (Settings > Updates).
 *
 * The newest version is the latest GitHub release of ECH_UPDATE_REPO. An update downloads the release package,
 * checks it, runs the database script (which only adds things), keeps a copy of every file it is about to
 * replace and then swaps the new files in. If a file cannot be replaced, the old ones are put back.
 *
 * Working files live in inc/update/ because no web server ever serves inc/:
 *   installed.txt   checksum and path of every file of the installed version (sha256sum format)
 *   last.json       how the last update went
 *   backup-*        the files that were replaced (the newest ECH_UPDATE_KEEP are kept)
 */
if ('updater.php' === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    die('Please do not load this page directly. Thanks!');
}

const ECH_UPDATE_KEEP = 3;                       // how many backups stay
const ECH_UPDATE_MAX = 300 * 1024 * 1024;        // never download more than this

class UpdateError extends Exception {}

function updDir() { return ECH_ROOT . 'inc/update/'; }
function updPlainVersion($v) { return ltrim(trim((string) $v), 'vV'); }
function updIsNewer($a, $b) { return version_compare(updPlainVersion($a), updPlainVersion($b), '>'); }

/**
 * Files that belong to this installation: an update never writes, removes or checks them.
 * README.txt and .htaccess in the picture and mapcycle folders are part of Echelon and are updated.
 */
function updIsYours($rel) {
    if ($rel === 'inc/config.php' || strpos($rel, 'inc/update/') === 0 || strpos($rel, 'install/') === 0) { return true; }
    if (preg_match('#^(images/maps|images/custom|mapcycle)/(.+)$#', $rel, $m)) { return !in_array($m[2], array('README.txt', '.htaccess'), true); }
    // logs, caches and location databases; the code in lib/ sits in folders of its own
    return (bool) preg_match('#^lib/[^/]+\.(txt|log|dat|mmdb|part|lock|1)$#', $rel)
        || preg_match('#^lib/commands-\d+\.json$#', $rel)
        || in_array($rel, array('lib/map-index.json', 'lib/worldmap-cache.json', 'lib/update-check.json'), true);
}

/* ------------------------------------------------------------------------ asking GitHub */

/**
 * GET an https address, into a file or a string. Redirects are followed (GitHub sends downloads to another host).
 * @return string the body ('' when $dest is given)
 */
function updGet($url, $timeout, $dest = null) {
    if (strpos($url, 'https://') !== 0) { throw new UpdateError('Refusing to download over an unencrypted connection.'); }
    $hint = ' This server must be allowed to connect to api.github.com and github.com.';
    $fp = fopen($dest ?? 'php://temp', 'w+b');
    if (!$fp) { throw new UpdateError('Could not write the download.'); }
    try {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, array(
                CURLOPT_FILE => $fp, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => min(15, $timeout), CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => 'Echelon-3', CURLOPT_NOPROGRESS => false,
                CURLOPT_PROGRESSFUNCTION => function ($r, $total, $got) { return $got > ECH_UPDATE_MAX ? 1 : 0; },
            ));
            $ok = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            unset($ch);
            if ($ok === false) { throw new UpdateError('Could not reach GitHub: ' . ($err !== '' ? $err : 'connection failed') . '.' . $hint); }
        } else {
            $ctx = stream_context_create(array('http' => array('timeout' => min(60, $timeout), 'ignore_errors' => true, 'user_agent' => 'Echelon-3')));
            $in = @fopen($url, 'rb', false, $ctx);
            if (!$in) { throw new UpdateError('Could not reach GitHub.' . $hint . ' PHP also needs the curl extension or "allow_url_fopen".'); }
            $code = 0;
            foreach ((array) (stream_get_meta_data($in)['wrapper_data'] ?? array()) as $h) { // the last status line is the one after the redirects
                if (is_string($h) && preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) { $code = (int) $m[1]; }
            }
            stream_copy_to_stream($in, $fp, ECH_UPDATE_MAX);
            fclose($in);
        }
        if ($code === 403 || $code === 429) { throw new UpdateError('GitHub limits how often a server may ask and that limit is reached. Try again in an hour.'); }
        if ($code === 404) { throw new UpdateError('GitHub has no published release at ' . ECH_UPDATE_REPO . '.'); }
        if ($code !== 200) { throw new UpdateError('GitHub answered with HTTP ' . $code . '. Try again later.'); }
        if ($dest !== null) { return ''; }
        rewind($fp);
        return (string) stream_get_contents($fp);
    } finally {
        fclose($fp);
    }
}

/** What the newest release is, from GitHub's answer. The attached Echelon-X.Y.Z.zip is used, else GitHub's own zip of the code. */
function updParseRelease($json) {
    $r = json_decode($json, true);
    if (!is_array($r) || !preg_match('/^[vV]?\d+(\.\d+){1,3}$/', (string) ($r['tag_name'] ?? ''))) {
        throw new UpdateError('GitHub\'s answer about the newest release could not be read.');
    }
    $v = 'v' . updPlainVersion($r['tag_name']);
    $rel = array('version' => $v, 'date' => substr((string) ($r['published_at'] ?? ''), 0, 10), 'notes' => (string) ($r['body'] ?? ''),
        'page' => 'https://github.com/' . ECH_UPDATE_REPO . '/releases/tag/' . rawurlencode($r['tag_name']),
        'url' => 'https://api.github.com/repos/' . ECH_UPDATE_REPO . '/zipball/' . rawurlencode($r['tag_name']), 'size' => 0, 'sha256' => '');
    foreach ((array) ($r['assets'] ?? array()) as $a) {
        $url = (string) ($a['browser_download_url'] ?? '');
        if (($a['state'] ?? '') === 'uploaded' && preg_match('/^Echelon-[\d.]+\.zip$/i', (string) ($a['name'] ?? ''))
            && stripos($url, 'https://github.com/' . ECH_UPDATE_REPO . '/releases/download/') === 0) {
            $rel['url'] = $url;
            $rel['size'] = (int) ($a['size'] ?? 0);
            $rel['sha256'] = preg_match('/^sha256:([0-9a-f]{64})$/', (string) ($a['digest'] ?? ''), $m) ? $m[1] : '';
            break;
        }
    }
    return $rel;
}

/**
 * The newest release. The answer is remembered for 12 hours (a failure for one hour), so pages stay fast.
 * @param bool $fresh ask GitHub now
 * @return array|null null when only a remembered failure is known; with $fresh a failure throws UpdateError
 */
function updLatest($fresh = false) {
    $cache = ECH_ROOT . 'lib/update-check.json';
    $c = json_decode((string) @file_get_contents($cache), true);
    if (!$fresh && is_array($c) && ($c['repo'] ?? '') === ECH_UPDATE_REPO) {
        $age = time() - (int) ($c['at'] ?? 0);
        if ($age >= 0 && $age < (empty($c['release']) ? 3600 : 43200)) { return $c['release'] ?? null; }
    }
    $rel = null;
    try {
        $rel = updParseRelease(updGet('https://api.github.com/repos/' . ECH_UPDATE_REPO . '/releases/latest', $fresh ? 20 : 3));
        return $rel;
    } catch (UpdateError $e) {
        if ($fresh) { throw $e; }
        return null;
    } finally {
        @file_put_contents($cache, json_encode(array('repo' => ECH_UPDATE_REPO, 'at' => time(), 'release' => $rel), JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX);
    }
}

/* ------------------------------------------------------------------------ what is installed */

/** path => sha256 of the files the installed version shipped; empty when not recorded yet */
function updManifest() {
    $out = array();
    foreach ((array) @file(updDir() . 'installed.txt', FILE_IGNORE_NEW_LINES) as $line) {
        if (is_string($line) && preg_match('#^([0-9a-f]{64}) [ *](?:\./)?(.+)$#', $line, $m) && updSafePath($m[2])) { $out[$m[2]] = $m[1]; }
    }
    return $out;
}

/** Files of the installed version that are missing or were changed */
function updVerify() {
    $res = array('known' => false, 'checked' => 0, 'missing' => array(), 'changed' => array());
    foreach (updManifest() as $rel => $sha) {
        if (updIsYours($rel)) { continue; }
        $res['known'] = true;
        $res['checked']++;
        if (!is_file(ECH_ROOT . $rel)) { $res['missing'][] = $rel; }
        elseif (@hash_file('sha256', ECH_ROOT . $rel) !== $sha) { $res['changed'][] = $rel; }
    }
    return $res;
}

/** Folders of Echelon the web server may not write to. Replacing a file needs write access to its folder, not to the file. */
function updLockedDirs() {
    $dirs = array('.' => true, 'inc' => true, 'inc/update' => true);
    $files = array_filter(array_keys(updManifest()), function ($rel) { return !updIsYours($rel); });
    foreach ($files as $rel) {
        for ($d = dirname($rel); $d !== '.'; $d = dirname($d)) { $dirs[$d] = true; }
    }
    if (!$files) { // not recorded yet: look at every folder
        $walk = function ($rel) use (&$walk, &$dirs) {
            foreach (array_diff((array) @scandir(ECH_ROOT . $rel), array('.', '..')) as $n) {
                $p = $rel . $n;
                if ($n[0] === '.' || $p === 'install' || is_link(ECH_ROOT . $p) || !is_dir(ECH_ROOT . $p)) { continue; }
                $dirs[$p] = true;
                if ($p !== 'inc/update') { $walk($p . '/'); }
            }
        };
        $walk('');
    }
    return array_values(array_filter(array_keys($dirs), function ($d) { return is_dir(ECH_ROOT . $d) && !is_writable(ECH_ROOT . $d); }));
}

/** What stops this server from updating itself, as sentences (empty = ready) */
function updProblems() {
    $p = array();
    if (!class_exists('ZipArchive')) { $p[] = 'PHP\'s zip extension is missing (install php-zip).'; }
    if (!function_exists('curl_init') && !ini_get('allow_url_fopen')) { $p[] = 'PHP cannot download files (install php-curl).'; }
    return $p;
}

/** True while another update is running */
function updRunning() {
    $fp = @fopen(updDir() . 'update.lock', 'cb');
    if (!$fp) { return false; }
    $free = flock($fp, LOCK_EX | LOCK_NB);
    fclose($fp);
    return !$free;
}

function updLast() {
    $l = json_decode((string) @file_get_contents(updDir() . 'last.json'), true);
    return is_array($l) ? $l : null;
}

/* ------------------------------------------------------------------------ updating */

function updSafePath($rel) {
    return $rel !== '' && $rel[0] !== '/' && strpos($rel, '\\') === false && strpos($rel, "\0") === false && strpos($rel, ':') === false
        && !array_intersect(array('', '.', '..'), explode('/', $rel));
}

function updMkdir($dir) {
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) { throw new UpdateError('Could not create the folder ' . $dir . '.'); }
}

/** Delete one of our own working folders */
function updRemoveTree($dir) {
    if (is_link($dir) || !is_dir($dir) || strpos($dir, updDir()) !== 0) { return; }
    foreach (array_diff((array) @scandir($dir), array('.', '..')) as $n) {
        $p = $dir . '/' . $n;
        if (is_dir($p) && !is_link($p)) { updRemoveTree($p); } else { @unlink($p); }
    }
    @rmdir($dir);
}

/**
 * Unpack the site's files from a release package into $stage and check them.
 * @return array ['files' => path => sha256, 'sql' => database script]
 */
function updUnpack($zipfile, $stage, $version) {
    $zip = new ZipArchive();
    if ($zip->open($zipfile, ZipArchive::RDONLY) !== true) { throw new UpdateError('The download is not a valid zip file.'); }
    try {
        // everything sits in one top folder: Echelon-3/ in our package, <owner>-<repo>-<commit>/ in GitHub's own
        $top = null;
        for ($i = 0; $i < $zip->numFiles && $top === null; $i++) {
            if (preg_match('#^([^/]+/)echelon/version\.txt$#', (string) $zip->getNameIndex($i), $m)) { $top = $m[1]; }
        }
        if ($top === null) { throw new UpdateError('The download does not look like Echelon.'); }
        if (updPlainVersion($zip->getFromName($top . 'echelon/version.txt')) !== updPlainVersion($version)) {
            throw new UpdateError('The download is not version ' . $version . '.');
        }
        $sql = $zip->getFromName($top . 'installer/sql/echelon-upgrade.sql');
        if ($sql === false || trim($sql) === '') { throw new UpdateError('The database script is missing from the download.'); }

        $files = array();
        $prefix = $top . 'echelon/';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (strpos($name, $prefix) !== 0 || substr($name, -1) === '/') { continue; }
            $rel = substr($name, strlen($prefix));
            if (!updSafePath($rel)) { throw new UpdateError('The download holds a file with an unsafe name.'); }
            // a file of yours is left alone, except one that is not there at all (the bundled country database)
            if (updIsYours($rel) && !($rel === 'lib/GeoIP.dat' && !file_exists(ECH_ROOT . $rel))) { continue; }
            $body = $zip->getFromIndex($i);
            if ($body === false) { throw new UpdateError('The download is damaged (' . $rel . ').'); }
            if (substr($rel, -4) === '.php' && function_exists('token_get_all')) {
                try {
                    token_get_all($body, TOKEN_PARSE); // must run on this server's PHP before anything is switched
                } catch (Error $e) {
                    throw new UpdateError('The new version does not run on this server\'s PHP ' . PHP_VERSION . ' (' . $rel . '). Update PHP first.');
                }
            }
            updMkdir(dirname($stage . '/' . $rel));
            if (@file_put_contents($stage . '/' . $rel, $body) !== strlen($body)) { throw new UpdateError('Could not unpack the download. Is the disk full?'); }
            $files[$rel] = hash('sha256', $body);
        }
        if (!isset($files['inc.php'], $files['index.php'], $files['inc/defaults.php'])) { throw new UpdateError('The download is not complete.'); }
        return array('files' => $files, 'sql' => $sql);
    } finally {
        $zip->close();
    }
}

/** Run the database script of the new version. It checks every step first and only ever adds things. */
function updDatabase($sql) {
    try {
        $db = new mysqli(DBL_HOSTNAME, DBL_USERNAME, DBL_PASSWORD, DBL_DB);
        $db->multi_query($sql);
        do {
            $r = $db->store_result();
            if ($r instanceof mysqli_result) { $r->free(); }
        } while ($db->more_results() && $db->next_result());
        $db->close();
    } catch (mysqli_sql_exception $e) {
        throw new UpdateError('The database could not be upgraded (' . $e->getMessage() . '). No files were changed.');
    }
}

/**
 * Put the unpacked files in place. Files that are the same are skipped; files the old version shipped and the new
 * one does not have are removed. Everything replaced or removed is copied to $backup first, and put back on failure.
 */
function updSwap(array $files, $stage, $backup) {
    $write = $gone = array();
    foreach ($files as $rel => $sha) {
        if (is_dir(ECH_ROOT . $rel)) { throw new UpdateError('A folder is in the way of the file ' . $rel . '. Nothing was changed.'); }
        if (!is_file(ECH_ROOT . $rel) || @hash_file('sha256', ECH_ROOT . $rel) !== $sha) { $write[] = $rel; }
    }
    foreach (updManifest() as $rel => $sha) {
        if (!isset($files[$rel]) && !updIsYours($rel) && is_file(ECH_ROOT . $rel)) { $gone[] = $rel; }
    }
    // the version number changes last
    usort($write, function ($a, $b) { return ($a === 'inc/defaults.php') <=> ($b === 'inc/defaults.php'); });

    $old = array();
    foreach (array_merge($write, $gone) as $rel) {
        if (!is_file(ECH_ROOT . $rel)) { continue; }
        updMkdir(dirname($backup . '/' . $rel));
        if (!@copy(ECH_ROOT . $rel, $backup . '/' . $rel)) { throw new UpdateError('Could not back up ' . $rel . '. Nothing was changed.'); }
        $old[$rel] = fileperms(ECH_ROOT . $rel) & 0777;
    }

    $done = array();
    try {
        foreach ($write as $rel) {
            updMkdir(dirname(ECH_ROOT . $rel));
            @chmod($stage . '/' . $rel, $old[$rel] ?? 0644);
            if (!@rename($stage . '/' . $rel, ECH_ROOT . $rel)) { throw new UpdateError('Could not replace ' . $rel . '.'); }
            $done[] = $rel;
        }
        foreach ($gone as $rel) {
            if (!@unlink(ECH_ROOT . $rel)) { throw new UpdateError('Could not remove ' . $rel . '.'); }
            $done[] = $rel;
        }
    } catch (UpdateError $e) {
        $stuck = array();
        foreach ($done as $rel) {
            if (!isset($old[$rel])) { @unlink(ECH_ROOT . $rel); continue; }
            $tmp = ECH_ROOT . $rel . '.part';
            if (@copy($backup . '/' . $rel, $tmp) && @chmod($tmp, $old[$rel]) && @rename($tmp, ECH_ROOT . $rel)) { continue; }
            @unlink($tmp);
            $stuck[] = $rel;
        }
        updFreshCode($done);
        if ($stuck) {
            throw new UpdateError($e->getMessage() . ' These files could not be put back: ' . implode(', ', $stuck) . '. Copy them from ' . $backup . ' by hand.');
        }
        updRemoveTree($backup);
        throw new UpdateError($e->getMessage() . ' The old files were put back, so the site is as it was.');
    }
    foreach ($gone as $rel) { // folders that are empty now
        for ($d = dirname($rel); $d !== '.' && @rmdir(ECH_ROOT . $d); $d = dirname($d)) { continue; }
    }
    updFreshCode($done);
    return array('written' => count($write), 'removed' => count($gone));
}

/** PHP keeps compiled scripts in memory: make it read the new ones */
function updFreshCode(array $files) {
    clearstatcache();
    if (!function_exists('opcache_invalidate')) { return; }
    foreach ($files as $rel) {
        if (substr($rel, -4) === '.php') { @opcache_invalidate(ECH_ROOT . $rel, true); }
    }
}

/**
 * Install the package $zipfile (a release of $version) over this site.
 * @return array version, from, written, removed, backup
 */
function updInstall($zipfile, $version) {
    $stamp = date('Ymd-His');
    $stage = updDir() . 'stage-' . $stamp . '-' . bin2hex(random_bytes(3));
    $backup = updDir() . 'backup-' . $stamp . '-from-v' . updPlainVersion(ECH_VERSION);
    try {
        updMkdir($stage);
        $pkg = updUnpack($zipfile, $stage, $version);
        updDatabase($pkg['sql']); // first: the old code runs on the new layout, so a failure further on does no harm
        $res = updSwap($pkg['files'], $stage, $backup);
    } finally {
        updRemoveTree($stage);
    }
    $lines = '';
    foreach ($pkg['files'] as $rel => $sha) { if (!updIsYours($rel)) { $lines .= $sha . '  ' . $rel . "\n"; } }
    // written next to it and renamed: the installer's copy belongs to another user
    if (@file_put_contents(updDir() . 'installed.part', $lines) !== strlen($lines) || !@rename(updDir() . 'installed.part', updDir() . 'installed.txt')) {
        echLog('update', 'The list of installed files could not be saved in ' . updDir());
    }

    $olds = glob(updDir() . 'backup-*', GLOB_ONLYDIR) ?: array();
    sort($olds);
    foreach (array_slice($olds, 0, -ECH_UPDATE_KEEP) as $d) { updRemoveTree($d); }
    return array('version' => $version, 'from' => ECH_VERSION, 'backup' => is_dir($backup) ? $backup : '') + $res;
}

/**
 * Update this site to the newest release.
 * @param bool $repair write the files again even if this is already the newest version
 * @return array what was done; 'written' is 0 when there was nothing to do
 */
function updRun($repair = false) {
    ignore_user_abort(true); // closing the page must not stop it half way
    @set_time_limit(0);
    $problems = updProblems();
    if ($problems) { throw new UpdateError(implode(' ', $problems)); }
    if (updLockedDirs()) { throw new UpdateError('The web server may not replace Echelon\'s files yet. Reload this page to see what to do.'); }
    updMkdir(updDir());
    $lock = fopen(updDir() . 'update.lock', 'cb');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { throw new UpdateError('An update is already running.'); }

    $file = updDir() . 'release.part';
    $last = array('at' => time());
    try {
        $rel = updLatest(true);
        $newer = updIsNewer($rel['version'], ECH_VERSION);
        if (!$newer && !($repair && updPlainVersion($rel['version']) === updPlainVersion(ECH_VERSION))) {
            return array('version' => ECH_VERSION, 'from' => ECH_VERSION, 'written' => 0, 'removed' => 0, 'backup' => '');
        }
        updGet($rel['url'], 900, $file);
        clearstatcache(true, $file);
        if (($rel['size'] && filesize($file) !== $rel['size']) || ($rel['sha256'] !== '' && !hash_equals($rel['sha256'], (string) hash_file('sha256', $file)))) {
            throw new UpdateError('The download is not complete or was changed on the way. Try again.');
        }
        $res = updInstall($file, $rel['version']);
        $last += $res;
        return $res;
    } catch (Throwable $e) {
        $last['error'] = $e instanceof UpdateError ? $e->getMessage() : 'Unexpected error: ' . $e->getMessage();
        echLog('update', $last['error']);
        throw $e instanceof UpdateError ? $e : new UpdateError($last['error']);
    } finally {
        @unlink($file);
        if (count($last) > 1) { @file_put_contents(updDir() . 'last.json', json_encode($last, JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX); }
        fclose($lock);
    }
}
