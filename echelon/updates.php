<?php
$page = "updates";
$page_title = "Updates";
$auth_name = 'manage_settings';
$b3_conn = false;
$pagination = false;
$query_normal = false;
$page_js = array('js/updates.js');
require 'inc.php';
require_once 'inc/updater.php';

$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };

$latest = updLatest();
$newer = $latest && updIsNewer($latest['version'], ECH_VERSION);
$current = $latest && !$newer && !updIsNewer(ECH_VERSION, $latest['version']);
$check = updVerify();
$broken = count($check['missing']) + count($check['changed']);
$problems = updProblems();
$locked = updLockedDirs();
$ready = !$problems && !$locked;
$last = updLast();
$notice_on = ($config['cosmos']['update_notice'] ?? '1') !== '0';

$root = rtrim((string) (realpath(ECH_ROOT) ?: ECH_ROOT), '/\\');
$windows = DIRECTORY_SEPARATOR === '\\';
$group = 'www-data';
if (function_exists('posix_getegid')) { $gi = posix_getgrgid(posix_getegid()); $group = $gi['name'] ?? (string) posix_getegid(); }
$allow_cmd = $windows
    ? 'icacls "' . $root . '" /grant "IIS_IUSRS:(OI)(CI)M"'
    : 'sudo find ' . escapeshellarg($root) . ' -type d -exec chgrp ' . escapeshellarg($group) . ' {} + -exec chmod g+w {} +';

require 'inc/header.php';
?>
<div class="container ech-page">

<div class="card my-2">
    <div class="card-header"><h5 class="my-auto">Echelon version<small class="my-1 float-sm-right">Installed: <?php echo $e(ECH_VERSION); ?></small></h5></div>
    <div class="card-body">
        <?php if ($newer) : ?>
            <div class="alert alert-info"><strong>Echelon <?php echo $e($latest['version']); ?> is available</strong><?php echo $latest['date'] !== '' ? ' (released ' . $e($latest['date']) . ')' : ''; ?>. You are running <?php echo $e(ECH_VERSION); ?>.</div>
        <?php elseif ($latest) : ?>
            <p><i class="fas fa-check-circle text-success mr-1"></i> <?php echo $current ? 'You have the newest version.' : 'You are running a version newer than the latest release (' . $e($latest['version']) . ').'; ?></p>
        <?php else : ?>
            <p class="text-muted">The newest version is not known: GitHub could not be reached. Press <em>Check for updates</em> to try again.</p>
        <?php endif; ?>

        <?php if ($newer && $latest['notes'] !== '') : ?>
            <details class="mb-3" open><summary><strong>What is new</strong></summary>
                <div class="border rounded p-3 mt-2" style="white-space:pre-wrap;max-height:320px;overflow:auto;font-size:13px"><?php echo $e($latest['notes']); ?></div>
                <a class="small" href="<?php echo $e($latest['page']); ?>" target="_blank" rel="noopener">Read it on GitHub</a>
            </details>
        <?php endif; ?>

        <p>
            <?php if (!$check['known']) : ?><span class="text-muted">Files: not checked yet. The first update from this page records a checksum of every file.</span>
            <?php elseif (!$broken) : ?><i class="fas fa-check-circle text-success mr-1"></i> All <?php echo (int) $check['checked']; ?> program files are the ones this version shipped.
            <?php else : ?><i class="fas fa-exclamation-triangle text-warning mr-1"></i> Program files that are not as this version shipped them: <?php echo count($check['missing']); ?> missing, <?php echo count($check['changed']); ?> changed. An update writes them again.<?php endif; ?>
        </p>
        <?php if ($broken) : ?>
            <details class="mb-3 small"><summary>Show them</summary><ul class="mb-0 mt-1">
                <?php foreach (array('missing' => $check['missing'], 'changed' => $check['changed']) as $what => $list) { foreach (array_slice($list, 0, 50) as $f) { echo '<li>' . $what . ': <code>' . $e($f) . '</code></li>'; } } ?>
            </ul></details>
        <?php endif; ?>

        <?php foreach ($problems as $p) : ?><div class="alert alert-warning"><?php echo $e($p); ?></div><?php endforeach; ?>
        <?php if ($locked) : ?>
            <div class="alert alert-warning" id="upd-locked">
                <strong>One step first:</strong> the web server may not replace Echelon's files yet. Run this once <?php echo $windows ? 'in an administrator Command Prompt' : 'on the server'; ?>, then reload this page:
                <pre class="mt-2 mb-2 p-2 border rounded" style="white-space:pre-wrap;user-select:all"><?php echo $e($allow_cmd); ?></pre>
                <small>It lets the website replace its own program files, which updating from here needs. If you would rather keep them read-only, update with <code>installer/install.sh</code> as before.</small>
            </div>
        <?php endif; ?>

        <div id="upd-msg" class="alert" role="status" aria-live="polite" hidden></div>

        <div class="d-flex flex-wrap" style="gap:10px">
            <button type="button" class="btn btn-<?php echo $newer ? 'outline-secondary' : 'primary'; ?>" id="upd-check"><i class="fas fa-sync mr-1"></i> Check for updates</button>
            <?php if ($newer) : ?>
                <button type="button" class="btn btn-primary" id="upd-install" data-version="<?php echo $e($latest['version']); ?>"<?php echo $ready ? '' : ' disabled'; ?>><i class="fas fa-download mr-1"></i> Update to <?php echo $e($latest['version']); ?></button>
            <?php elseif ($current && $broken) : ?>
                <button type="button" class="btn btn-outline-secondary" id="upd-install" data-repair="1" data-version="<?php echo $e(ECH_VERSION); ?>"<?php echo $ready ? '' : ' disabled'; ?>><i class="fas fa-wrench mr-1"></i> Write the program files again</button>
            <?php endif; ?>
        </div>
        <p class="small text-muted mt-3 mb-0">Your settings, users, map pictures, logo, mapcycle links, and your own themes and plugins are kept. If you edited one of Echelon's own files, your copy is saved but the new one is used. The replaced files go to <code>inc/update/</code> (the last <?php echo ECH_UPDATE_KEEP; ?> updates), and if a file cannot be replaced the old ones are put back. The database is only added to; it is not backed up here.</p>
    </div>
</div>

<div class="card my-2">
    <h5 class="card-header">Options</h5>
    <div class="card-body">
        <div class="d-flex align-items-center" style="gap:12px">
            <label class="my-1 switch"><input type="checkbox" id="upd-notice"<?php echo $notice_on ? ' checked' : ''; ?> aria-label="Tell admins on the dashboard when there is a new version"><span class="slider round"></span></label>
            <span>Tell admins on the dashboard when there is a new version <small class="text-muted d-block">Asks GitHub at most twice a day. Only the groups with the <em>see_update_msg</em> permission see it.</small></span>
        </div>
    </div>
</div>

<?php if ($last) : ?>
<div class="card my-2">
    <h5 class="card-header">Last update</h5>
    <div class="card-body">
        <?php if (!empty($last['error'])) : ?>
            <p class="mb-0"><i class="fas fa-times-circle text-danger mr-1"></i> <?php echo $e(date('Y-m-d H:i', (int) $last['at'])); ?>: <?php echo $e($last['error']); ?></p>
        <?php else : ?>
            <p class="mb-0"><i class="fas fa-check-circle text-success mr-1"></i> <?php echo $e(date('Y-m-d H:i', (int) $last['at'])); ?>: <?php echo $e($last['from'] ?? ''); ?> to <?php echo $e($last['version'] ?? ''); ?>, <?php echo (int) ($last['written'] ?? 0); ?> files written, <?php echo (int) ($last['removed'] ?? 0); ?> removed.
            <?php if (!empty($last['backup'])) : ?><br><small class="text-muted">Replaced files: <code><?php echo $e($last['backup']); ?></code></small><?php endif; ?></p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

</div>
<?php require 'inc/footer.php'; ?>
