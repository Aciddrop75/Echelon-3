<?php
$page = "appearance";
$page_title = "Appearance";
$auth_name = 'login';
$b3_conn = false; // this page needs to connect to the B3 database
$pagination = false; // this page requires the pagination part of the footer
require 'inc.php';

$is_admin = $mem->reqLevel('manage_settings');
$problems = array();
$themes = echThemes($problems);
$uid = (int) $mem->id;

$default_slug = echThemeSlug($config['cosmos']['theme_default'] ?? '');
if ($default_slug === '' || !isset($themes[$default_slug])) {
    $default_slug = ECH_THEME_DEFAULT;
}
$mine = echThemeSlug($config['cosmos']['skin_u' . $uid] ?? '');
if ($mine !== '' && !isset($themes[$mine])) {
    $mine = ''; // their pick was removed: they follow the site default again
}
$in_use = $mine !== '' ? $mine : $default_slug;

/** A tiny picture of the interface in one mode, painted with that theme's colours. */
function apMock($theme, $mode, $label = true) {
    $vars = echThemeVars(echThemePalette($theme[$mode], $mode));
    $radius = (int) $theme['radius'];
    return '<div class="ap-prev" style="' . htmlspecialchars($vars, ENT_QUOTES) . '--r:' . $radius . 'px" role="img" aria-label="' . htmlspecialchars($theme['name'] . ', ' . $mode . ' mode', ENT_QUOTES) . '">'
        . '<div class="ap-side"><i class="ap-logo"></i><i class="ap-nav on"></i><i class="ap-nav"></i><i class="ap-nav"></i></div>'
        . '<div class="ap-main"><div class="ap-top"><i></i></div>'
        . '<div class="ap-card"><b class="ap-h"></b><i class="ap-t"></i><i class="ap-t s"></i><span class="ap-btn"></span></div></div>'
        . ($label ? '<em class="ap-tag">' . ($mode === 'dark' ? 'Dark' : 'Light') . '</em>' : '')
        . '</div>';
}

// what the editor needs to start from
$editor = array(
    'themes' => array(),
    'fonts' => array(),
    'keys' => echThemeColorKeys(),
    'custom' => isset($themes[ECH_THEME_CUSTOM]) ? $themes[ECH_THEME_CUSTOM] : $themes[ECH_THEME_DEFAULT],
);
foreach ($themes as $slug => $t) {
    $editor['themes'][$slug] = array('name' => $t['name'], 'light' => $t['light'], 'dark' => $t['dark'], 'radius' => $t['radius'], 'font' => $t['font']);
}
foreach (echThemeFonts() as $k => $f) {
    $editor['fonts'][$k] = $f['css'];
}

require 'inc/header.php';
$csrf = htmlspecialchars(csrfToken(), ENT_QUOTES);
?>

<div class="container my-2" style="max-width:1100px">

    <div class="card ap-card-box">
        <h5 class="card-header">Light or dark</h5>
        <div class="card-body">
            <p class="text-muted mb-3">This is saved in this browser. &ldquo;Automatic&rdquo; follows your device and switches by itself at sunset if your device does.</p>
            <div class="ap-mode" role="group" aria-label="Light or dark">
                <button type="button" data-theme-set="light" aria-pressed="false"><i class="fas fa-sun"></i> Light</button>
                <button type="button" data-theme-set="dark" aria-pressed="false"><i class="fas fa-moon"></i> Dark</button>
                <button type="button" data-theme-set="system" aria-pressed="false"><i class="fas fa-desktop"></i> Automatic</button>
            </div>
        </div>
    </div>

    <div class="card ap-card-box">
        <h5 class="card-header">Theme
            <small class="float-sm-right text-muted">Each theme has a light and a dark version, shown below</small>
        </h5>
        <div class="card-body">
            <?php if ($mine !== '') : ?>
            <form method="post" action="actions/appearance.php" class="ap-follow">
                <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                <input type="hidden" name="t" value="me">
                <input type="hidden" name="skin" value="">
                You chose <strong><?php echo echClean($themes[$mine]['name']); ?></strong> for yourself.
                <button type="submit" class="btn btn-light btn-sm ml-2">Use the site default (<?php echo echClean($themes[$default_slug]['name']); ?>) instead</button>
            </form>
            <?php else : ?>
            <p class="text-muted ap-follow">You are using the site default, <strong><?php echo echClean($themes[$default_slug]['name']); ?></strong>. Pick another theme to change it just for you.</p>
            <?php endif; ?>

            <div class="ap-grid">
            <?php foreach ($themes as $slug => $t) :
                $is_use = ($slug === $in_use);
                $is_def = ($slug === $default_slug);
            ?>
                <div class="ap-theme<?php echo $is_use ? ' is-current' : ''; ?>" data-theme-slug="<?php echo echClean($slug); ?>">
                    <div class="ap-previews"><?php echo apMock($t, 'light'); echo apMock($t, 'dark'); ?></div>
                    <div class="ap-theme-body">
                        <h6>
                            <?php echo echClean($t['name']); ?>
                            <?php if ($is_use) : ?><span class="ap-badge use">In use</span><?php endif; ?>
                            <?php if ($is_def) : ?><span class="ap-badge def">Site default</span><?php endif; ?>
                        </h6>
                        <?php if ($t['description'] !== '') : ?><p class="ap-desc"><?php echo echClean($t['description']); ?></p><?php endif; ?>
                        <?php if ($t['author'] !== '' || $t['version'] !== '') : ?>
                        <p class="ap-meta"><?php echo $t['author'] !== '' ? 'by ' . echClean($t['author']) : ''; ?><?php echo ($t['author'] !== '' && $t['version'] !== '') ? ' &middot; ' : ''; ?><?php echo $t['version'] !== '' ? 'v' . echClean($t['version']) : ''; ?></p>
                        <?php endif; ?>
                        <div class="ap-actions">
                            <form method="post" action="actions/appearance.php">
                                <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                                <input type="hidden" name="t" value="me">
                                <input type="hidden" name="skin" value="<?php echo echClean($slug); ?>">
                                <?php if ($is_use && $mine === $slug) : ?>
                                    <button type="button" class="btn btn-light btn-sm" disabled>Your theme</button>
                                <?php else : ?>
                                    <button type="submit" class="btn btn-primary btn-sm">Use this theme</button>
                                <?php endif; ?>
                            </form>
                            <?php if ($is_admin && !$is_def) : ?>
                            <form method="post" action="actions/appearance.php">
                                <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                                <input type="hidden" name="t" value="default">
                                <input type="hidden" name="skin" value="<?php echo echClean($slug); ?>">
                                <button type="submit" class="btn btn-light btn-sm" title="Everyone who has not picked their own theme will see this one">Make site default</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php if ($is_admin) :
        $logo = echLogoCustom();
        $logo_problem = echLogoWritableProblem();
        $brand_now = echBrand();
        $upl_max = ECH_LOGO_MAX_BYTES; // the smaller of our limit and what php.ini allows
        foreach (array('upload_max_filesize', 'post_max_size') as $ini) {
            $b = function_exists('mapIniBytes') ? mapIniBytes(ini_get($ini)) : -1;
            if ($b > 0) { $upl_max = min($upl_max, $b); }
        }
    ?>
    <div class="card ap-card-box" id="site-logo">
        <h5 class="card-header">Your logo
            <span class="ap-badge def" style="vertical-align:middle">Whole site</span>
        </h5>
        <div class="card-body">
            <p class="text-muted">Put your own logo in the menu and on the sign-in page. It is the same for everybody and works with every theme, so it replaces a theme&rsquo;s own logo. A PNG with a transparent background looks best; a square icon or a wide name both work. The picture is scaled down to fit <?php echo (int) ECH_LOGO_MAX_W; ?> &times; <?php echo (int) ECH_LOGO_MAX_H; ?> pixels (never enlarged) and saved again as a PNG.</p>
            <?php if ($logo_problem !== '') : ?>
            <div class="alert alert-warning"><?php echo echClean($logo_problem); ?></div>
            <?php endif; ?>
            <div class="ap-logo-row">
                <div class="ap-logo-prev ap-logo-dark" title="How it looks in the menu"><img id="ap-logo-img-dark" src="<?php echo htmlspecialchars($brand_now['url'], ENT_QUOTES); ?>" alt="Logo preview on a dark background"></div>
                <div class="ap-logo-prev ap-logo-light" title="How it looks on a light page"><img id="ap-logo-img-light" src="<?php echo htmlspecialchars($brand_now['url'], ENT_QUOTES); ?>" alt="Logo preview on a light background"></div>
                <div class="ap-logo-note text-muted">
                    <span id="ap-logo-state"><?php echo $logo ? 'Your logo is in use.' : 'No logo uploaded: the ' . ($brand_now['url'] === PATH . 'images/logo.png' ? 'Echelon' : 'theme&rsquo;s') . ' logo is shown.'; ?></span><br>
                    Pick one that is readable on dark <em>and</em> light backgrounds: the menu is always dark, the sign-in page follows light/dark mode.
                </div>
            </div>
            <form method="post" action="actions/appearance.php" enctype="multipart/form-data" class="mt-3">
                <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                <input type="hidden" name="t" value="logo">
                <input type="hidden" name="MAX_FILE_SIZE" value="<?php echo (int) $upl_max; ?>">
                <div class="form-group mb-2">
                    <label for="ap-logo-file" class="font-weight-bold mb-1">Choose a picture</label>
                    <input type="file" class="form-control-file" id="ap-logo-file" name="logo" accept="image/png,image/jpeg,image/gif,image/webp"<?php echo $logo_problem !== '' ? ' disabled' : ''; ?>>
                    <small class="form-text text-muted">PNG, JPEG, GIF or WebP, up to <?php echo (int) round($upl_max / 1048576); ?> MB.</small>
                    <div class="text-danger small" id="ap-logo-msg" role="alert"></div>
                </div>
                <div class="custom-control custom-checkbox mb-3">
                    <input type="checkbox" class="custom-control-input" id="ap-logo-only" name="logo_only" value="1"<?php echo ($logo && $logo['only']) ? ' checked' : ''; ?>>
                    <label class="custom-control-label" for="ap-logo-only">My logo already contains my name: hide the &ldquo;Echelon&rdquo; text next to it</label>
                    <small class="form-text text-muted" id="ap-logo-hint">Tick this for a wide logo; a small square icon looks best next to the name.</small>
                </div>
                <button type="submit" class="btn btn-primary btn-sm" id="ap-logo-save"<?php echo ($logo_problem !== '' && !$logo) ? ' disabled' : ''; ?>><?php echo $logo ? 'Save logo' : 'Upload logo'; ?></button>
            </form>
            <?php if ($logo) : ?>
            <form method="post" action="actions/appearance.php" class="mt-2" onsubmit="return confirm('Remove your logo? The theme logo, or the Echelon logo, comes back.');">
                <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                <input type="hidden" name="t" value="logo-delete">
                <button type="submit" class="btn btn-outline-danger btn-sm">Remove my logo</button>
            </form>
            <?php endif; ?>
        </div>
    </div>

        <div class="card ap-card-box" id="custom-theme">
        <h5 class="card-header">Make your own theme
            <small class="float-sm-right text-muted">Site-wide &middot; appears in the list above as &ldquo;Custom&rdquo;</small>
        </h5>
        <div class="card-body">
            <p class="text-muted">Pick five colours for the light look and five for the dark look. Echelon works out the borders, hover colours and the rest from them, and the preview updates as you go.
                To keep a theme in a file (or share it), use <strong>Export</strong> and drop the file into a folder under <code>themes/</code> &mdash; see <code>themes/README.md</code>.</p>

            <form method="post" action="actions/appearance.php" id="ap-form" autocomplete="off">
                <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                <input type="hidden" name="t" value="custom">

                <div class="ap-editor">
                    <?php foreach (array('light' => 'Light', 'dark' => 'Dark') as $mode => $mlabel) : ?>
                    <div class="ap-col" data-mode="<?php echo $mode; ?>">
                        <h6><?php echo $mlabel; ?> colours</h6>
                        <?php foreach (echThemeColorKeys() as $k => $klabel) : $id = 'ap-' . $mode . '-' . $k; ?>
                        <div class="ap-field">
                            <label for="<?php echo $id; ?>"><?php echo echClean($klabel); ?></label>
                            <span class="ap-pick">
                                <input type="color" id="<?php echo $id; ?>" data-mode="<?php echo $mode; ?>" data-key="<?php echo $k; ?>" value="<?php echo echClean($editor['custom'][$mode][$k]); ?>">
                                <input type="text" class="form-control form-control-sm ap-hex" name="<?php echo $mode[0] . '_' . $k; ?>" data-mode="<?php echo $mode; ?>" data-key="<?php echo $k; ?>" value="<?php echo echClean($editor['custom'][$mode][$k]); ?>" maxlength="7" spellcheck="false" aria-label="<?php echo echClean($mlabel . ' ' . $klabel); ?> as a hex colour">
                            </span>
                        </div>
                        <?php endforeach; ?>
                        <div class="ap-prevbox"><?php echo apMock($editor['custom'], $mode, false); ?></div>
                        <ul class="ap-checks" data-checks="<?php echo $mode; ?>"></ul>
                    </div>
                    <?php endforeach; ?>

                    <div class="ap-col ap-col-misc">
                        <h6>Shape and type</h6>
                        <div class="ap-field">
                            <label for="ap-radius">Corner roundness</label>
                            <span class="ap-pick"><input type="range" id="ap-radius" name="radius" min="0" max="24" step="1" value="<?php echo (int) $editor['custom']['radius']; ?>"><output id="ap-radius-out"><?php echo (int) $editor['custom']['radius']; ?></output></span>
                        </div>
                        <div class="ap-field">
                            <label for="ap-font">Font</label>
                            <select id="ap-font" name="font" class="form-control form-control-sm">
                                <?php foreach (echThemeFonts() as $k => $f) : ?>
                                <option value="<?php echo echClean($k); ?>"<?php echo $editor['custom']['font'] === $k ? ' selected' : ''; ?>><?php echo echClean($f['label']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="ap-sample" id="ap-sample">The quick brown fox jumps over the lazy dog 0123456789</div>

                        <h6 class="mt-4">Start from</h6>
                        <div class="ap-field">
                            <select id="ap-from" class="form-control form-control-sm">
                                <?php foreach ($themes as $slug => $t) : ?>
                                <option value="<?php echo echClean($slug); ?>"<?php echo $slug === ECH_THEME_CUSTOM ? ' selected' : ''; ?>><?php echo echClean($t['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="btn btn-light btn-sm mt-2" id="ap-copy">Copy its colours into the editor</button>
                        </div>
                    </div>
                </div>

                <div class="ap-bar">
                    <button type="submit" class="btn btn-primary">Save custom theme</button>
                    <button type="button" class="btn btn-light" id="ap-export" title="Download this design as a theme.json file"><i class="fas fa-download mr-1"></i>Export</button>
                    <label class="btn btn-light mb-0" for="ap-import" title="Load a theme.json file into the editor"><i class="fas fa-upload mr-1"></i>Import</label>
                    <input type="file" id="ap-import" accept="application/json,.json" hidden>
                    <span class="ap-msg" id="ap-msg" role="status" aria-live="polite"></span>
                </div>
            </form>

            <?php if (isset($themes[ECH_THEME_CUSTOM])) : ?>
            <form method="post" action="actions/appearance.php" class="mt-3" onsubmit="return confirm('Delete the custom theme? Anyone using it goes back to the site default.');">
                <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                <input type="hidden" name="t" value="custom-delete">
                <button type="submit" class="btn btn-outline-danger btn-sm">Delete the custom theme</button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card ap-card-box">
        <h5 class="card-header">Add a theme from a file</h5>
        <div class="card-body">
            <p class="mb-2">Themes are folders in the <code>themes/</code> directory of your Echelon install. To add one, copy its folder there (for example <code>themes/midnight/theme.json</code>) and reload this page &mdash; it appears in the list above. To make your own, copy <code>themes/_template</code>, rename the folder and edit <code>theme.json</code>.</p>
            <p class="text-muted mb-0">A theme can also include <code>theme.css</code> (extra styling) and <code>logo.png</code> (replaces the Echelon logo unless you uploaded your own above); both are switched on in its <code>theme.json</code>. Only install themes you trust: <code>theme.css</code> is part of the page.</p>
            <?php if (!empty($problems)) : ?>
            <div class="alert alert-warning mt-3 mb-0">
                <strong>Some theme folders were skipped:</strong>
                <ul class="mb-0">
                    <?php foreach ($problems as $pr) : ?><li><?php echo echClean($pr); ?></li><?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

</div>

<?php if ($is_admin) : ?>
<script>window.APPEARANCE = <?php echo json_encode($editor, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
<script src="<?php echo PATH; ?>js/appearance.js?v=<?php echo $asset_v; ?>"></script>
<script>
(function () {
    var f = document.getElementById('ap-logo-file');
    if (!f) { return; }
    var dark = document.getElementById('ap-logo-img-dark'), light = document.getElementById('ap-logo-img-light');
    var msg = document.getElementById('ap-logo-msg'), state = document.getElementById('ap-logo-state'), btn = document.getElementById('ap-logo-save');
    var only = document.getElementById('ap-logo-only'), hint = document.getElementById('ap-logo-hint'), defaultHint = hint.textContent, auto = false;
    var max = <?php echo (int) $upl_max; ?>, url = null;
    only.addEventListener('click', function () { auto = false; });
    f.addEventListener('change', function () {
        var file = f.files && f.files[0];
        msg.textContent = '';
        if (url) { URL.revokeObjectURL(url); url = null; }
        if (!file) { return; }
        if (file.size > max) {
            msg.textContent = 'That file is too large (' + (file.size / 1048576).toFixed(1) + ' MB). The limit is ' + Math.round(max / 1048576) + ' MB.';
            f.value = '';
            return;
        }
        if (!/^image\/(png|jpeg|gif|webp)$/.test(file.type)) {
            msg.textContent = 'Use a PNG, JPEG, GIF or WebP picture.';
            f.value = '';
            return;
        }
        url = URL.createObjectURL(file);
        dark.src = url; light.src = url;
        var probe = new Image();
        probe.onload = function () {
            var wide = probe.naturalHeight > 0 && probe.naturalWidth / probe.naturalHeight >= 2;
            if (wide && !only.checked) { only.checked = true; auto = true; }
            else if (!wide && auto) { only.checked = false; auto = false; }
            hint.textContent = wide ? 'This is a wide picture, so the \u201cEchelon\u201d text next to it will be hidden. Untick the box to keep the text.' : defaultHint;
        };
        probe.src = url;
        state.textContent = 'Preview of the chosen picture (not saved yet).';
        btn.disabled = false;
    });
})();
</script>
<?php endif; ?>

<?php require 'inc/footer.php'; ?>
