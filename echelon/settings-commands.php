<?php
$page = "settings-commands";
$page_title = "Commands Page";
$auth_name = 'manage_settings';
$b3_conn = false;
$pagination = false;
$query_normal = false;
$page_js = array('js/settings-commands.js');
require 'inc.php';
if (!empty($no_games)) { sendHome(); exit; }

$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };

$src = cmdGet('src', $game);
$doc = cmdDoc($game);
$opts = cmdPage($game);
$dest = cmdGet('dest', $game) + array('how' => '', 'host' => '', 'port' => '', 'user' => '', 'dir' => '', 'file' => 'commands.html', 'url' => '', 'anycert' => 0, 'key' => '');
$last = cmdGet('last', $game);
$found = array_values(array_diff(cmdFindFiles(), array($src['path'] ?? '')));
$has_pass = cmdHasPass($game, $dest);
$plugins_n = $doc ? count(array_unique(array_column($doc['commands'], 'plugin'))) : 0;
$link = echUrl('commands.php?game=' . $game);
$ways = array(
    'folder' => array('Same machine', 'My website runs on this server'),
    'ftps' => array('FTP, encrypted', 'What most web hosts offer (FTPS)'),
    'sftp' => array('SFTP', 'Login over SSH, port 22'),
    'ftp' => array('Plain FTP', 'Only if the host has nothing else'),
);
if (!cmdHasSftp()) { unset($ways['sftp']); }

require 'inc/header.php';
?>
<div class="page-head">
    <div>
        <h1>Commands Page</h1>
        <p>Show players what they can type in the game and which level each command needs.</p>
    </div>
    <?php if ($doc) : ?><div class="actions">
        <a class="btn btn-outline-secondary" href="actions/commands.php?t=preview&amp;game=<?php echo (int) $game; ?>" target="_blank" rel="noopener"><i class="fas fa-eye mr-1"></i> Preview</a>
        <a class="btn btn-outline-secondary" href="actions/commands.php?t=download&amp;game=<?php echo (int) $game; ?>"><i class="fas fa-download mr-1"></i> Download the page</a>
    </div><?php endif; ?>
</div>

<section class="card" id="cs-source">
    <div class="card-header"><h5>1. The bot's command list <small class="ml-2"><?php echo $e($game_name); ?></small></h5></div>
    <div class="card-body">
        <?php if ($doc) : ?>
            <p><i class="fas fa-check-circle text-success mr-1"></i> <?php echo count($doc['commands']); ?> commands from <?php echo $plugins_n; ?> plugin<?php echo $plugins_n === 1 ? '' : 's'; ?>, <?php echo $src['type'] === 'file' ? 'written by the bot on ' : 'picked by you on '; ?><?php echo $e(date('j F Y, H:i', $doc['at'])); ?>. <?php echo $src['type'] === 'file' ? 'Echelon reads the file again whenever the bot writes a new one.' : 'Pick the file again when the bot\'s commands change.'; ?></p>
            <?php if ($doc['problem'] !== '') : ?><div class="alert alert-warning"><?php echo $e($doc['problem']); ?> The last good list is still used.</div><?php endif; ?>
        <?php else : ?>
            <p>B3 and B4 write a list of all their commands each time they start, normally <code>b3doc.html</code> in the folder of the bot's main config file. Tell Echelon where it is.</p>
            <?php if ($src) : ?><div class="alert alert-warning">The list could not be read from <code><?php echo $e($src['path']); ?></code>. Check the path, or pick the file below.</div><?php endif; ?>
        <?php endif; ?>

        <?php if ($found) : ?>
        <div class="mb-3"><span class="text-muted mr-2">Found on this server:</span>
            <?php foreach ($found as $f) : ?><button type="button" class="mc-chip cs-found" data-path="<?php echo $e($f); ?>" style="--c:#0ca678"><?php echo $e($f); ?></button> <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="field">
            <label for="cs-path">The bot runs on this machine: path of the file</label>
            <div class="input-group">
                <input type="text" class="form-control" id="cs-path" spellcheck="false" maxlength="220" placeholder="/home/b3/b4/conf/b3doc.html" value="<?php echo $e($src['path'] ?? ''); ?>">
                <div class="input-group-append"><button type="button" class="btn btn-<?php echo $doc ? 'outline-secondary' : 'primary'; ?>" id="cs-read">Read this file</button></div>
            </div>
            <small class="form-hint">The web server (<?php echo $e(mapcycleWebUser()); ?>) must be allowed to read it.</small>
        </div>
        <div class="field mb-0">
            <label for="cs-pick">The bot runs somewhere else: pick a copy of the file</label>
            <input type="file" class="form-control-file" id="cs-pick" accept=".html,.htm,.json,.xml">
        </div>
        <details class="mt-3"><summary>The bot does not write the file</summary>
            <p class="mt-2 mb-0">The bot's main config needs an <code>autodoc</code> section with <code>type</code> set to <code>html</code>. Without a <code>destination</code> the file goes next to the config. Restart the bot, or type <code>!reconfig</code> in the game as super admin, and it is written again.</p>
        </details>
        <div class="alert mt-3 mb-0" id="cs-source-msg" role="status" hidden></div>
    </div>
</section>

<section class="card" id="cs-page">
    <div class="card-header"><h5>2. What players see</h5></div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-7 field">
                <label for="cs-title">Title</label>
                <input type="text" class="form-control" id="cs-title" maxlength="80" placeholder="<?php echo $e(cmdTitle(array('title' => ''), $game_name)); ?>" value="<?php echo $e($opts['title']); ?>">
            </div>
            <div class="col-md-5 field">
                <label for="cs-max">Show commands up to</label>
                <select class="custom-select" id="cs-max">
                    <?php
                    $lv = $doc ? $doc['levels'] : array(100 => 'Super Admin');
                    if (!isset($lv[$opts['max']])) { $lv[$opts['max']] = 'Level'; }
                    ksort($lv);
                    foreach ($lv as $l => $n) : ?><option value="<?php echo (int) $l; ?>"<?php echo (int) $l === (int) $opts['max'] ? ' selected' : ''; ?>><?php echo $e($n) . ' (' . (int) $l . ')'; ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="field">
            <label for="cs-intro">Text above the list <small class="text-muted">(optional)</small></label>
            <textarea class="form-control" id="cs-intro" rows="2" maxlength="280" placeholder="Type these in the game chat. Ask an admin if you want to register."><?php echo $e($opts['intro']); ?></textarea>
        </div>
        <div class="d-flex align-items-center mb-3" style="gap:12px">
            <label class="my-1 switch"><input type="checkbox" id="cs-public"<?php echo $opts['public'] ? ' checked' : ''; ?> aria-label="Everyone may open the list on this Echelon site"><span class="slider round"></span></label>
            <span>Everyone may open the list on this Echelon site, without signing in
                <small class="text-muted d-block">Always up to date. The link to share: <a href="<?php echo $e($link); ?>"><?php echo $e($link); ?></a></small></span>
        </div>
        <button type="button" class="btn btn-primary" id="cs-page-save"><i class="fas fa-save mr-1"></i> Save</button>
        <div class="alert mt-3 mb-0" id="cs-page-msg" role="status" hidden></div>
    </div>
</section>

<section class="card" id="cs-dest">
    <div class="card-header"><h5>3. Put it on your website</h5></div>
    <div class="card-body">
        <?php if ($last) : ?>
            <p><?php if (!$doc) : ?><i class="fas fa-question-circle text-muted mr-1"></i> Without the bot's command list Echelon cannot tell whether the page on your website is up to date.
            <?php elseif (cmdOutdated($game, $game_name)) : ?><i class="fas fa-exclamation-triangle text-warning mr-1"></i> The page on your website is out of date. Publish it again.
            <?php else : ?><i class="fas fa-check-circle text-success mr-1"></i> The page on your website is up to date.<?php endif; ?>
            Last published on <?php echo $e(date('j F Y, H:i', (int) $last['at'])); ?><?php if ($last['url'] !== '') : ?>: <a href="<?php echo $e($last['url']); ?>" target="_blank" rel="noopener"><?php echo $e($last['url']); ?></a><?php else : ?>.<?php endif; ?></p>
        <?php else : ?>
            <p>Echelon makes one ready page and puts it in your website's folder. If you would rather upload it yourself, use <em>Download the page</em> at the top.</p>
        <?php endif; ?>

        <fieldset class="field">
            <legend style="font-size:inherit;font-weight:600">How does Echelon reach your website?</legend>
            <div class="mode-picker">
                <?php foreach ($ways as $k => $w) : ?>
                <label class="mode-opt" style="--c:var(--accent)"><input type="radio" name="cs-how" value="<?php echo $k; ?>"<?php echo $dest['how'] === $k ? ' checked' : ''; ?>><span><?php echo $e($w[0]); ?><small class="d-block text-muted"><?php echo $e($w[1]); ?></small></span></label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div id="cs-fields" hidden>
            <div data-for="ftp" class="alert alert-warning">Plain FTP sends the password and the page unprotected. Use FTPS or SFTP if your host offers one of them.</div>
            <div class="row" data-for="ftps sftp ftp">
                <div class="col-md-8 field"><label for="cs-host">Server name</label>
                    <input type="text" class="form-control" id="cs-host" spellcheck="false" placeholder="ftp.example.com" value="<?php echo $e($dest['host']); ?>">
                    <small class="form-hint">Your web host lists this with the FTP or SFTP login, often in its control panel.</small></div>
                <div class="col-md-4 field"><label for="cs-port">Port</label>
                    <input type="number" class="form-control" id="cs-port" min="1" max="65535" value="<?php echo $e($dest['port']); ?>"></div>
            </div>
            <div class="row" data-for="ftps sftp ftp">
                <div class="col-md-6 field"><label for="cs-user">User name</label>
                    <input type="text" class="form-control" id="cs-user" spellcheck="false" autocomplete="off" value="<?php echo $e($dest['user']); ?>"></div>
                <div class="col-md-6 field"><label for="cs-pass">Password</label>
                    <input type="password" class="form-control" id="cs-pass" autocomplete="new-password" placeholder="<?php echo $has_pass ? 'Saved. Leave empty to keep it' : ''; ?>">
                    <small class="form-hint">Kept in Echelon's database. A login that can only reach the website's folder is safest.</small></div>
            </div>
            <div class="row">
                <div class="col-md-8 field"><label for="cs-dir">Folder of the website</label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="cs-dir" spellcheck="false" value="<?php echo $e($dest['dir']); ?>">
                        <div class="input-group-append" data-for="folder"><button type="button" class="btn btn-outline-secondary" id="cs-browse"><i class="fas fa-folder-open mr-1"></i> Browse&hellip;</button></div>
                    </div>
                    <small class="form-hint" data-for="folder">The full path on this server. If the folder does not exist yet, <em>Save and test the connection</em> offers to create it.</small>
                    <small class="form-hint" data-for="ftps sftp ftp">Often <code>public_html</code>, <code>www</code> or <code>htdocs</code>. Leave it empty if the login already starts in the right folder.</small></div>
                <div class="col-md-4 field"><label for="cs-file">Name of the page</label>
                    <input type="text" class="form-control" id="cs-file" spellcheck="false" value="<?php echo $e($dest['file']); ?>"></div>
            </div>
            <div class="field"><label for="cs-url">Web address of the page <small class="text-muted">(optional)</small></label>
                <input type="text" class="form-control" id="cs-url" spellcheck="false" placeholder="https://www.example.com/commands.html" value="<?php echo $e($dest['url']); ?>">
                <small class="form-hint">Where players will find it. Echelon opens it after publishing to check that the page is really there.</small></div>
            <div class="field" data-for="ftps"><label class="mb-0"><input type="checkbox" id="cs-anycert"<?php echo $dest['anycert'] ? ' checked' : ''; ?>> Accept any certificate <small class="text-muted">(only if your host's certificate has another name on it)</small></label></div>
            <?php if ($dest['key'] !== '') : ?><div class="field" data-for="sftp"><label class="mb-0"><input type="checkbox" id="cs-forget"> Forget the saved key <small class="text-muted">(only if your host moved or reinstalled the server; now <?php echo $e($dest['key']); ?>)</small></label></div><?php endif; ?>
            <div class="d-flex flex-wrap" style="gap:10px">
                <button type="button" class="btn btn-primary" id="cs-publish"<?php echo $doc ? '' : ' disabled'; ?>><i class="fas fa-share-square mr-1"></i> Publish now</button>
                <button type="button" class="btn btn-outline-secondary" id="cs-check">Save and test the connection</button>
            </div>
            <?php if (!$doc) : ?><small class="form-hint d-block mt-2">Publishing needs the bot's command list from step 1.</small><?php endif; ?>
        </div>
        <div class="alert mt-3 mb-0" id="cs-dest-msg" role="status" hidden></div>
    </div>
</section>

<div class="modal fade mcf-pick" id="csf-modal" tabindex="-1" role="dialog" aria-labelledby="csf-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="csf-title">Choose the folder of the website</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>
            <div class="modal-body">
                <div class="mcf-bar">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="csf-up" title="Up one folder" aria-label="Up one folder"><i class="fas fa-level-up-alt"></i></button>
                    <input type="text" class="form-control form-control-sm" id="csf-path" spellcheck="false" autocomplete="off" aria-label="Folder">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="csf-go">Go</button>
                </div>
                <div class="mcf-list" id="csf-list" aria-label="Folders"></div>
                <div class="mcf-bar" style="border-bottom:0;border-top:1px solid var(--line-soft)">
                    <input type="text" class="form-control form-control-sm" id="csf-name" spellcheck="false" autocomplete="off" maxlength="80" placeholder="Name of a new folder in here" aria-label="Name of a new folder">
                    <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap" id="csf-new"><i class="fas fa-folder-plus mr-1"></i> Create folder</button>
                </div>
                <div class="px-3 pb-3"><div class="alert mb-0" id="csf-msg" role="status" hidden></div></div>
            </div>
            <div class="modal-footer">
                <span class="mcf-chosen" id="csf-state"></span>
                <button type="button" class="btn btn-light" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="csf-use" disabled>Use this folder</button>
            </div>
        </div>
    </div>
</div>
<script type="application/json" id="cs-data"><?php echo json_encode(array('game' => $game)); ?></script>
<?php require 'inc/footer.php'; ?>
