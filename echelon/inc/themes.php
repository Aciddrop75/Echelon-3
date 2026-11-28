<?php
/**
 * Echelon 3 - theme engine
 *
 * A theme is a folder in themes/ with a small theme.json:
 *
 *   {
 *     "name": "Ocean", "author": "You", "version": "1.0", "description": "Cool blue.",
 *     "light": { "accent": "#1c7ed6", "bg": "#f1f4f9", "card": "#ffffff", "text": "#17202e", "sidebar": "#0f1a2b" },
 *     "dark":  { "accent": "#4dabf7", "bg": "#0b1018", "card": "#131b27", "text": "#e3e9f2", "sidebar": "#080d14" },
 *     "radius": 10, "font": "system", "css": false, "logo": false
 *   }
 *
 * From those five colours per mode the engine works out every other colour the interface uses
 * (borders, hover rows, soft accent backgrounds, sidebar shades, text on the accent colour...),
 * so a theme stays readable without anybody tuning thirty values. A theme that needs more can
 * ship a theme.css next to the json ("css": true) and/or a logo.png ("logo": true).
 *
 * The site can also have one "custom" theme, edited on the Appearance page and kept in the
 * ech_config table (setting "theme_custom"), so it needs no writable folder.
 *
 * Choice order: the user's own pick (setting skin_u<id>) -> the site default (theme_default) -> "echelon".
 *
 * Nothing from a theme.json is ever printed as-is: slugs, colours, numbers and fonts are validated
 * and only known values are written into the stylesheet.
 */

if (!defined('ECH_ROOT')) {
    define('ECH_ROOT', dirname(__DIR__) . '/');
}

const ECH_THEME_DEFAULT = 'echelon';
const ECH_THEME_CUSTOM = 'custom';

/** Fonts a theme may ask for (by key). */
function echThemeFonts() {
    return array(
        'system'   => array('label' => 'System (default)', 'css' => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif'),
        'humanist' => array('label' => 'Humanist',         'css' => '"Segoe UI", "Gill Sans", Seravek, Candara, "Trebuchet MS", sans-serif'),
        'rounded'  => array('label' => 'Rounded',          'css' => 'ui-rounded, "SF Pro Rounded", Nunito, "Varela Round", "Segoe UI", system-ui, sans-serif'),
        'serif'    => array('label' => 'Serif',            'css' => 'Georgia, Cambria, "Times New Roman", Times, serif'),
        'mono'     => array('label' => 'Monospace',        'css' => 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace'),
    );
}

/** The five colours every theme sets, per mode. */
function echThemeColorKeys() {
    return array(
        'accent'  => 'Accent (buttons, links, highlights)',
        'bg'      => 'Page background',
        'card'    => 'Panels and tables',
        'text'    => 'Text',
        'sidebar' => 'Sidebar',
    );
}

/* ------------------------------------------------------------------ colour helpers */

/** '#abc' / '#aabbcc' / 'aabbcc' -> '#aabbcc' (lower case), or $fallback when it is not a colour. */
function echThemeHex($v, $fallback = null) {
    if (!is_string($v)) {
        return $fallback;
    }
    $v = strtolower(trim($v));
    if (preg_match('/^#?([0-9a-f]{3})$/', $v, $m)) {
        $c = $m[1];
        return '#' . $c[0] . $c[0] . $c[1] . $c[1] . $c[2] . $c[2];
    }
    if (preg_match('/^#?([0-9a-f]{6})$/', $v, $m)) {
        return '#' . $m[1];
    }
    return $fallback;
}

function echThemeRgb($hex) {
    $hex = ltrim($hex, '#');
    return array(hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
}

function echThemeFromRgb($r, $g, $b) {
    $f = function ($n) { return str_pad(dechex(max(0, min(255, (int) round($n)))), 2, '0', STR_PAD_LEFT); };
    return '#' . $f($r) . $f($g) . $f($b);
}

/** Mix colour $a toward colour $b by $t (0 = a, 1 = b). */
function echThemeMix($a, $b, $t) {
    $x = echThemeRgb($a);
    $y = echThemeRgb($b);
    return echThemeFromRgb($x[0] + ($y[0] - $x[0]) * $t, $x[1] + ($y[1] - $x[1]) * $t, $x[2] + ($y[2] - $x[2]) * $t);
}

/** WCAG relative luminance, 0 (black) .. 1 (white). */
function echThemeLum($hex) {
    $c = echThemeRgb($hex);
    $l = array();
    foreach ($c as $v) {
        $v /= 255;
        $l[] = ($v <= 0.03928) ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
    }
    return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
}

function echThemeContrast($a, $b) {
    $x = echThemeLum($a);
    $y = echThemeLum($b);
    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}

/** Walk $fg toward $toward until it reads at least $min:1 on $bg (so links stay legible whatever the accent is). */
function echThemeReadable($fg, $bg, $toward, $min = 4.5) {
    for ($i = 0; $i <= 20; $i++) {
        $c = echThemeMix($fg, $toward, $i / 20);
        if (echThemeContrast($c, $bg) >= $min) {
            return $c;
        }
    }
    return $toward;
}

/** White or near-black, whichever reads better on $bg. */
function echThemeOn($bg) {
    $dark = '#14100c';
    return (echThemeContrast($bg, '#ffffff') >= echThemeContrast($bg, $dark)) ? '#ffffff' : $dark;
}

/* ------------------------------------------------------------------ palette */

/**
 * The five base colours -> every colour token the stylesheet uses.
 * (assets/js/appearance.js has the same arithmetic for the live preview - keep them in step.)
 *
 * @param array  $c    accent,bg,card,text,sidebar (hex)
 * @param string $mode 'light' | 'dark'
 * @return array token name (without --) => value
 */
function echThemePalette(array $c, $mode) {
    $dark = ($mode === 'dark');
    $A = $c['accent'];
    $bg = $c['bg'];
    $card = $c['card'];
    $tx = $c['text'];
    $sb = $c['sidebar'];

    $p = array();
    $p['accent'] = $A;
    $p['accent-hover'] = $dark ? echThemeMix($A, '#ffffff', 0.18) : echThemeMix($A, '#000000', 0.14);
    $p['accent-soft'] = echThemeMix($card, $A, $dark ? 0.16 : 0.10);
    $p['accent-line'] = echThemeMix($card, $A, $dark ? 0.38 : 0.32);
    $rgb = echThemeRgb($A);
    $p['accent-rgb'] = $rgb[0] . ',' . $rgb[1] . ',' . $rgb[2];
    $p['on-accent'] = echThemeOn($A);
    $p['accent-text'] = echThemeReadable($A, $card, $tx); // the accent as text/link colour
    $p['accent-text-hover'] = echThemeMix($p['accent-text'], $tx, 0.30);

    $p['bg'] = $bg;
    $p['card'] = $card;
    $p['text'] = $tx;
    $p['muted'] = echThemeMix($tx, $card, $dark ? 0.38 : 0.42);
    $p['line'] = echThemeMix($card, $tx, $dark ? 0.14 : 0.11);
    $p['line-soft'] = echThemeMix($card, $tx, $dark ? 0.09 : 0.06);
    $p['surface-2'] = echThemeMix($card, $tx, $dark ? 0.04 : 0.03);
    $p['row-alt'] = echThemeMix($card, $tx, $dark ? 0.025 : 0.015);
    $p['row-hover'] = echThemeMix($card, $A, $dark ? 0.07 : 0.05);
    $p['line-input'] = echThemeMix($card, $tx, $dark ? 0.24 : 0.20);
    $p['line-hover'] = echThemeMix($card, $tx, $dark ? 0.32 : 0.27);
    $p['dash'] = $p['line-input'];
    $p['slider-off'] = echThemeMix($card, $tx, $dark ? 0.26 : 0.22);
    $p['sort-link'] = echThemeMix($card, $tx, 0.32);
    $p['disabled-text'] = echThemeMix($card, $tx, 0.40);
    $p['thumb-bg'] = $p['surface-2'];
    $b = echThemeRgb($card);
    $p['topbar-bg'] = 'rgba(' . $b[0] . ',' . $b[1] . ',' . $b[2] . ',.92)';
    $g = echThemeRgb($bg);
    $p['sticky-bg'] = 'rgba(' . $g[0] . ',' . $g[1] . ',' . $g[2] . ',.94)';

    // sidebar: a dark one gets lighter shades, a light one darker shades
    $p['ink'] = $sb;
    if (echThemeLum($sb) < 0.40) {
        $p['ink-2'] = echThemeMix($sb, '#ffffff', 0.06);
        $p['ink-3'] = echThemeMix($sb, '#ffffff', 0.14);
        $p['ink-text'] = echThemeMix($sb, '#ffffff', 0.66);
        $p['ink-bright'] = echThemeMix($sb, '#ffffff', 0.95);
        $p['ink-mute'] = echThemeMix($sb, '#ffffff', 0.42);
        $p['accent-bright'] = (echThemeContrast($A, $sb) >= 3.5) ? $A : echThemeMix($A, '#ffffff', 0.38);
    } else {
        $p['ink-2'] = echThemeMix($sb, '#000000', 0.06);
        $p['ink-3'] = echThemeMix($sb, '#000000', 0.13);
        $p['ink-text'] = echThemeMix($sb, '#000000', 0.62);
        $p['ink-bright'] = echThemeMix($sb, '#000000', 0.92);
        $p['ink-mute'] = echThemeMix($sb, '#000000', 0.45);
        $p['accent-bright'] = (echThemeContrast($A, $sb) >= 3.5) ? $A : echThemeMix($A, '#000000', 0.25);
    }
    return $p;
}

/* ------------------------------------------------------------------ validation / loading */

function echThemeSlug($s) {
    $s = is_string($s) ? strtolower(trim($s)) : '';
    return preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', $s) ? $s : '';
}

/** Defaults used when a theme leaves a colour out (the Echelon palette). */
function echThemeBase($mode) {
    return ($mode === 'dark')
        ? array('accent' => '#ff7a3d', 'bg' => '#0d1015', 'card' => '#161a21', 'text' => '#e4e8ef', 'sidebar' => '#0a0d12')
        : array('accent' => '#d9480f', 'bg' => '#f2f3f6', 'card' => '#ffffff', 'text' => '#1b2230', 'sidebar' => '#12161d');
}

/**
 * Check and clean a raw theme definition (decoded JSON). Returns the clean theme or null when it is unusable.
 * A missing "dark" block is made from the light one (same accent, lifted a little), a missing colour falls back to Echelon's.
 */
function echThemeClean($raw, $slug) {
    if (!is_array($raw)) {
        return null;
    }
    $name = trim(strip_tags((string) ($raw['name'] ?? '')));
    if ($name === '') {
        $name = ucfirst($slug);
    }
    $t = array(
        'slug'        => $slug,
        'name'        => mb_substr($name, 0, 40),
        'author'      => mb_substr(trim(strip_tags((string) ($raw['author'] ?? ''))), 0, 60),
        'version'     => mb_substr(trim(strip_tags((string) ($raw['version'] ?? ''))), 0, 12),
        'description' => mb_substr(trim(strip_tags((string) ($raw['description'] ?? ''))), 0, 140),
        'radius'      => max(0, min(24, is_numeric($raw['radius'] ?? null) ? (int) $raw['radius'] : 10)),
        'font'        => (is_string($raw['font'] ?? null) && isset(echThemeFonts()[$raw['font']])) ? $raw['font'] : 'system',
        'css'         => !empty($raw['css']),
        'logo'        => !empty($raw['logo']),
    );
    foreach (array('light', 'dark') as $mode) {
        $src = (isset($raw[$mode]) && is_array($raw[$mode])) ? $raw[$mode] : null;
        $base = echThemeBase($mode);
        $set = array();
        foreach (array_keys(echThemeColorKeys()) as $k) {
            $set[$k] = echThemeHex($src[$k] ?? null, null);
        }
        if ($src === null && $mode === 'dark') { // derive a dark mode from the light one
            $set = array('accent' => null, 'bg' => null, 'card' => null, 'text' => null, 'sidebar' => null);
        }
        foreach ($set as $k => $v) {
            if ($v === null) {
                $set[$k] = $base[$k];
            }
        }
        if ($src === null && $mode === 'dark' && !empty($t['light']['accent'])) {
            $set['accent'] = echThemeMix($t['light']['accent'], '#ffffff', 0.22);
        }
        $t[$mode] = $set;
    }
    return $t;
}

/** The "custom" theme from the settings table, or null when none has been saved. */
function echThemeCustom() {
    global $config;
    $json = $config['cosmos']['theme_custom'] ?? '';
    if ($json === '' || !is_string($json)) {
        return null;
    }
    $d = json_decode($json, true);
    if (!is_array($d)) {
        return null;
    }
    // stored compactly: l / d = [accent,bg,card,text,sidebar], r = radius, f = font
    $keys = array_keys(echThemeColorKeys());
    $raw = array('name' => 'Custom', 'author' => 'This site', 'description' => 'Colours chosen on the Appearance page.',
        'radius' => $d['r'] ?? 10, 'font' => $d['f'] ?? 'system');
    foreach (array('l' => 'light', 'd' => 'dark') as $short => $mode) {
        if (isset($d[$short]) && is_array($d[$short])) {
            $raw[$mode] = array();
            foreach ($keys as $i => $k) {
                $raw[$mode][$k] = $d[$short][$i] ?? null;
            }
        }
    }
    return echThemeClean($raw, ECH_THEME_CUSTOM);
}

/** Encode a clean theme for the settings table (kept short: the value column holds 255 characters). */
function echThemeCustomEncode(array $t) {
    $pack = function ($set) {
        $o = array();
        foreach (array_keys(echThemeColorKeys()) as $k) {
            $o[] = $set[$k];
        }
        return $o;
    };
    return json_encode(array('l' => $pack($t['light']), 'd' => $pack($t['dark']), 'r' => (int) $t['radius'], 'f' => $t['font']), JSON_UNESCAPED_SLASHES);
}

/**
 * Every usable theme, [slug => theme]. The default first, the rest by name, "custom" last.
 * Folders starting with "_" or "." are ignored (themes/_template is the example to copy).
 * Problems are collected in $problems (shown to admins on the Appearance page) and never stop the site.
 */
function echThemes(&$problems = null) {
    static $cache = null, $cache_problems = array();
    if ($cache === null) {
        $cache = array();
        $dirs = @scandir(ECH_ROOT . 'themes');
        foreach ((array) $dirs as $d) {
            if ($d === '' || $d[0] === '.' || $d[0] === '_' || $d === 'README.md') {
                continue;
            }
            $slug = echThemeSlug($d);
            $file = ECH_ROOT . 'themes/' . $d . '/theme.json';
            if ($slug === '' || $slug !== $d) {
                if (is_dir(ECH_ROOT . 'themes/' . $d)) {
                    $cache_problems[] = 'themes/' . $d . ': the folder name must be lower case letters, numbers, - or _ (max 32).';
                }
                continue;
            }
            if (!is_file($file)) {
                continue;
            }
            if (filesize($file) > 8192) {
                $cache_problems[] = 'themes/' . $d . '/theme.json is larger than 8 KB.';
                continue;
            }
            $raw = json_decode((string) @file_get_contents($file), true);
            $t = echThemeClean($raw, $slug);
            if ($t === null) {
                $cache_problems[] = 'themes/' . $d . '/theme.json is not valid JSON.';
                continue;
            }
            if ($t['css'] && !is_file(ECH_ROOT . 'themes/' . $d . '/theme.css')) {
                $t['css'] = false;
                $cache_problems[] = 'themes/' . $d . ': "css" is true but theme.css is missing.';
            }
            if ($t['logo'] && !is_file(ECH_ROOT . 'themes/' . $d . '/logo.png')) {
                $t['logo'] = false;
                $cache_problems[] = 'themes/' . $d . ': "logo" is true but logo.png is missing.';
            }
            $cache[$slug] = $t;
        }
        uasort($cache, function ($a, $b) {
            if ($a['slug'] === ECH_THEME_DEFAULT) { return -1; }
            if ($b['slug'] === ECH_THEME_DEFAULT) { return 1; }
            return strcasecmp($a['name'], $b['name']);
        });
        if (!isset($cache[ECH_THEME_DEFAULT])) { // the stock look must always exist, even if its folder was deleted
            $cache = array(ECH_THEME_DEFAULT => echThemeClean(array('name' => 'Echelon', 'description' => 'The standard Echelon look.'), ECH_THEME_DEFAULT)) + $cache;
        }
        $custom = echThemeCustom();
        if ($custom !== null) {
            $cache[ECH_THEME_CUSTOM] = $custom;
        }
    }
    $problems = $cache_problems;
    return $cache;
}

/** Which theme applies to the current visitor. */
function echThemeActive() {
    global $config, $mem;
    $themes = echThemes();
    $uid = (isset($mem) && is_object($mem) && !empty($mem->id) && $mem->loggedIn()) ? (int) $mem->id : 0;
    $pick = '';
    if ($uid > 0) {
        $pick = echThemeSlug($config['cosmos']['skin_u' . $uid] ?? '');
    }
    if ($pick === '' || !isset($themes[$pick])) {
        $pick = echThemeSlug($config['cosmos']['theme_default'] ?? '');
    }
    if ($pick === '' || !isset($themes[$pick])) {
        $pick = ECH_THEME_DEFAULT;
    }
    return $themes[$pick];
}

/* ------------------------------------------------------------------ output */

/** CSS custom properties for one mode as "--a:b;--c:d;" (used in the stylesheet and as inline preview styles). */
function echThemeVars(array $palette) {
    $o = '';
    foreach ($palette as $k => $v) {
        $o .= '--' . $k . ':' . $v . ';';
    }
    return $o;
}

/**
 * The stylesheet for a theme (empty for the stock Echelon look, which the main stylesheet already is).
 * Everything in it comes from validated values: hex colours, a number and a font from the allow list.
 */
function echThemeCss(array $t) {
    if ($t['slug'] === ECH_THEME_DEFAULT) {
        return '';
    }
    $fonts = echThemeFonts();
    $sel = 'html[data-skin="' . $t['slug'] . '"]';
    $common = '--radius:' . (int) $t['radius'] . 'px;--radius-sm:' . max(2, (int) round($t['radius'] * 0.7)) . 'px;--font:' . $fonts[$t['font']]['css'] . ';';
    $css = $sel . '{' . $common . '}';
    foreach (array('light', 'dark') as $mode) {
        $css .= $sel . '[data-theme="' . $mode . '"]{' . echThemeVars(echThemePalette($t[$mode], $mode)) . '}';
    }
    return $css;
}

function echThemeLogoUrl() {
    $b = echBrand();
    return $b['url'];
}

/* ------------------------------------------------------------------ site logo (uploaded on the Appearance page) */

const ECH_LOGO_FILE = 'logo.png';      // the one stored copy, always a PNG that Echelon wrote itself
const ECH_LOGO_MAX_W = 480;            // the picture is scaled down to fit this box (never enlarged)
const ECH_LOGO_MAX_H = 160;
const ECH_LOGO_MAX_BYTES = 4194304;    // 4 MB upload limit

function echLogoDir() {
    return ECH_ROOT . 'images/custom/';
}

/** The uploaded site logo, or null. Needs the setting AND the file, so removing either one switches it off. */
function echLogoCustom() {
    global $config;
    $v = (string) ($config['cosmos']['site_logo'] ?? '');
    if ($v === '' || !is_file(echLogoDir() . ECH_LOGO_FILE)) {
        return null;
    }
    return array('url' => PATH . 'images/custom/' . ECH_LOGO_FILE . '?v=' . rawurlencode(preg_replace('/[^0-9]/', '', $v)), 'only' => !empty($config['cosmos']['site_logo_only']));
}

/**
 * What the sidebar and the sign-in bar show: the uploaded logo, else the theme's logo.png, else the Echelon globe.
 * 'only' = hide the "Echelon" text next to a custom logo (for logos that already contain a name).
 */
function echBrand() {
    $c = echLogoCustom();
    if ($c) {
        return array('url' => $c['url'], 'custom' => true, 'only' => $c['only']);
    }
    $t = echThemeActive();
    if (!empty($t['logo']) && $t['slug'] !== ECH_THEME_CUSTOM && is_file(ECH_ROOT . 'themes/' . $t['slug'] . '/logo.png')) {
        return array('url' => PATH . 'themes/' . $t['slug'] . '/logo.png', 'custom' => false, 'only' => false);
    }
    return array('url' => PATH . 'images/logo.png', 'custom' => false, 'only' => false);
}

/** Can Echelon write the logo? Returns '' when yes, else a sentence saying what to fix. */
function echLogoWritableProblem() {
    $dir = echLogoDir();
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        return 'The folder images/custom/ does not exist and Echelon could not create it. Create it next to images/maps/ and let the web server user write to it.';
    }
    if (!is_writable($dir)) {
        return 'The folder images/custom/ is not writable by the web server user. Give that user write access to it (the installer does this for you).';
    }
    return '';
}

/**
 * Turn an uploaded picture into the site logo.
 * The upload is decoded by GD and written again as a fresh PNG, so nothing from the original file
 * (scripts hidden in a picture, metadata, odd formats) is ever served. Transparency is kept.
 *
 * @return array [bool ok, string message]
 */
function echLogoSave($tmp_file) {
    if (!is_uploaded_file($tmp_file)) {
        return array(false, 'No file was uploaded.');
    }
    if (!extension_loaded('gd')) {
        return array(false, 'The PHP GD extension is not installed, so the picture cannot be processed (install php-gd).');
    }
    $size = (int) @filesize($tmp_file);
    if ($size <= 0 || $size > ECH_LOGO_MAX_BYTES) {
        return array(false, 'The logo must be smaller than 4 MB.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmp_file);
    $loaders = array('image/png' => 'imagecreatefrompng', 'image/jpeg' => 'imagecreatefromjpeg', 'image/gif' => 'imagecreatefromgif', 'image/webp' => 'imagecreatefromwebp');
    if (!isset($loaders[$mime]) || !function_exists($loaders[$mime])) {
        return array(false, 'Unsupported picture type. Use a PNG, JPEG, GIF or WebP file (SVG is not supported).');
    }
    $info = @getimagesize($tmp_file);
    if (!$info || $info[0] < 8 || $info[1] < 8) {
        return array(false, 'That file is not a readable picture.');
    }
    list($w, $h) = $info;
    $limit = function_exists('mapIniBytes') ? mapIniBytes(ini_get('memory_limit')) : -1;
    if ($w * $h > 25000000 || ($limit > 0 && (int) ($w * $h * 4 * 2.2) + memory_get_usage(true) > $limit)) {
        return array(false, "That picture is too large to process ({$w}x{$h}). Please shrink it to under about 2000 pixels wide and try again.");
    }
    $problem = echLogoWritableProblem();
    if ($problem !== '') {
        return array(false, $problem);
    }

    $src = @$loaders[$mime]($tmp_file);
    if (!$src) {
        return array(false, 'The picture could not be decoded.');
    }
    $scale = min(1, ECH_LOGO_MAX_W / $w, ECH_LOGO_MAX_H / $h);
    $tw = max(1, (int) round($w * $scale));
    $th = max(1, (int) round($h * $scale));
    $dst = imagecreatetruecolor($tw, $th);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
    imagedestroy($src);

    $dir = echLogoDir();
    $tmp = $dir . 'upload-' . bin2hex(random_bytes(6)) . '.tmp';
    $ok = @imagepng($dst, $tmp, 9);
    imagedestroy($dst);
    if (!$ok || !@rename($tmp, $dir . ECH_LOGO_FILE)) {
        @unlink($tmp);
        return array(false, 'The logo could not be written to images/custom/.');
    }
    @chmod($dir . ECH_LOGO_FILE, 0664);
    return array(true, 'Logo saved (' . $tw . ' x ' . $th . ').');
}

/** Delete the uploaded logo. The setting is cleared first, so even a file that cannot be deleted stops being used. */
function echLogoRemoveFile() {
    $f = echLogoDir() . ECH_LOGO_FILE;
    if (is_file($f) && !@unlink($f)) {
        return false;
    }
    return true;
}
