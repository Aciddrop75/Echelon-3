<?php
$auth_user_here = false; // players can open this page when an admin made it public (Settings > Commands Page)
$page = "commands";
$page_title = "Bot Commands";
$b3_conn = false;
$pagination = false;
$query_normal = false;
$page_css = array('css/commands.css');
$page_js = array('js/commands.js');
require 'inc.php';

checkBL(); // check the blacklist for the users IP (this is needed because this is a public page)

$member = $mem->loggedIn();
if (!$member && !cmdIsPublic($game)) {
    sendLogin();
    exit;
}
$can_setup = $member && $mem->reqLevel('manage_settings');
$opts = cmdPage($game);
$doc = empty($no_games) ? cmdDoc($game) : null;
if ($doc && !$can_setup) { $doc = cmdForPlayers($doc, $opts['max']); }

$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };
$others = array(); // the sidebar has the game picker; visitors get links to the other public lists
if (!$member) {
    foreach ($dbl->getGamesList() as $g) { if ((int) $g['id'] !== $game && cmdIsPublic($g['id'])) { $others[] = $g; } }
}

require 'inc/header.php';
?>
<div class="page-head">
    <div>
        <h1><?php echo $e(cmdTitle($opts, $game_name)); ?></h1>
        <?php if ($opts['intro'] !== '') : ?><p><?php echo nl2br($e($opts['intro'])); ?></p><?php endif; ?>
        <?php if ($others) : ?><p>Other servers:<?php foreach ($others as $g) : ?> <a class="ml-2" href="commands.php?game=<?php echo (int) $g['id']; ?>"><?php echo $e($g['name']); ?></a><?php endforeach; ?></p><?php endif; ?>
    </div>
    <?php if ($can_setup) : ?><div class="actions"><a class="btn btn-primary" href="settings-commands.php"><i class="fas fa-share-square mr-1"></i> Set up and publish</a></div><?php endif; ?>
</div>

<?php if (!$doc) : ?>
    <div class="alert alert-info">There is no command list for this game yet.<?php if ($can_setup) : ?> <a href="settings-commands.php">Set it up</a><?php endif; ?></div>
<?php else : ?>
    <?php if ($can_setup && $doc['problem'] !== '') : ?><div class="alert alert-warning">This is the last list Echelon could read. <?php echo $e($doc['problem']); ?></div><?php endif; ?>
    <?php echo cmdListHtml($doc); ?>
    <p class="small text-muted">Written by the bot on <?php echo $e(date('j F Y, H:i', $doc['at'])); ?>.</p>
<?php endif; ?>

<?php require 'inc/footer.php'; ?>
