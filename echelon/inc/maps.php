<?php
/**
 * Map config helpers: game types, map thumbnails, input validation.
 *
 * Thumbnails live in images/maps/<slug>.<ext> where <slug> is the map name lower-cased with anything
 * outside [a-z0-9_.-] replaced by "_". Dropping a file named like the map (ut4_turnpike.jpg) in that
 * folder is enough - no database change needed (the B3 mapconfig table is owned by B3).
 */

if ('maps.php' === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    die('Please do not load this page directly. Thanks!');
}

/** The game types B3 / Urban Terror use in mapconfig.gamemodes. code => label */
function mapBuiltinGameModes() {
    return array(
        'bm'   => 'Bomb',
        'cah'  => 'Capture and Hold',
        'ctf'  => 'Capture the Flag',
        'ffa'  => 'Free for All',
        'ft'   => 'Freeze Tag',
        'ftl'  => 'Follow the Leader',
        'gun'  => 'Gun Game',
        'jump' => 'Jump',
        'lms'  => 'Last Man Standing',
        'tdm'  => 'Team Deathmatch',
        'ts'   => 'Team Survivor',
    );
}

/** Every game type: the built-in ones, then the custom ones the site owner added (Settings > Maps & World Map). code => label */
function mapGameModes() {
    return mapBuiltinGameModes() + mapcycleCustomTypes();
}

/** A colour for a game type's pill: built-in types have one in the stylesheet, custom ones get a steady colour of their own */
function mapModeColor($code) {
    if (array_key_exists($code, mapBuiltinGameModes())) { return 'var(--m-' . $code . ', #868e96)'; }
    return 'hsl(' . (crc32((string) $code) % 360) . ', 58%, 46%)';
}

/** Split a "ctf, ts,tdm" string into a clean, de-duplicated list of codes */
function mapParseModes($str) {
    $out = array();
    foreach (explode(',', strtolower((string) $str)) as $m) {
        $m = trim($m);
        if ($m !== '' && !in_array($m, $out, true)) {
            $out[] = $m;
        }
    }
    return $out;
}

/** File-name safe version of a map name */
function mapSlug($mapname) {
    return preg_replace('/[^a-z0-9_.\-]/', '_', strtolower(trim((string) $mapname)));
}

/** Valid map name? (letters, digits, underscore, dot, dash - what the game engine allows in practice) */
function mapNameValid($mapname) {
    return (bool) preg_match('/^[A-Za-z0-9_.\-]{1,50}$/', (string) $mapname);
}

/** "ut4_turnpike" -> "Turnpike" for display */
function mapPrettyName($mapname) {
    $n = preg_replace('/^ut4_/i', '', (string) $mapname);
    return ucwords(str_replace('_', ' ', $n));
}

/** Stable hue 0-359 for a map name (used for the placeholder tile colour) */
function mapHue($mapname) {
    return crc32(strtolower((string) $mapname)) % 360;
}

const MAP_IMG_EXT = array('webp', 'jpg', 'jpeg', 'png', 'gif');

/**
 * One scan of the thumbnails folder -> [slug => ['file' => 'x.jpg', 'v' => mtime]].
 * (Doing a file_exists() per map is a stat() call per tile; this is one directory read.)
 */
function mapImageIndex() {
    static $idx = null;
    if ($idx !== null) {
        return $idx;
    }
    $idx = array();
    if (!is_dir(MAP_IMG_DIR)) {
        return $idx;
    }
    foreach (new FilesystemIterator(MAP_IMG_DIR, FilesystemIterator::SKIP_DOTS) as $f) {
        if (!$f->isFile()) { continue; }
        $ext = strtolower($f->getExtension());
        if (!in_array($ext, MAP_IMG_EXT, true)) { continue; }
        $slug = strtolower($f->getBasename('.' . $f->getExtension()));
        // if several formats exist for one map, the newest wins
        if (!isset($idx[$slug]) || $f->getMTime() > $idx[$slug]['v']) {
            $idx[$slug] = array('file' => $f->getFilename(), 'v' => $f->getMTime());
        }
    }
    return $idx;
}

/** Public URL of the thumbnail for a map, or null when there is none */
function mapImageUrl($mapname) {
    $idx = mapImageIndex();
    $slug = mapSlug($mapname);
    if (!isset($idx[$slug])) {
        return null;
    }
    return PATH . 'images/maps/' . rawurlencode($idx[$slug]['file']) . '?v=' . $idx[$slug]['v'];
}

/** Remove every stored thumbnail for a map */
function mapImageDelete($mapname) {
    $slug = mapSlug($mapname);
    foreach (MAP_IMG_EXT as $ext) {
        $p = MAP_IMG_DIR . $slug . '.' . $ext;
        if (is_file($p)) { @unlink($p); }
    }
}

/** Keep the thumbnail when a map is renamed */
function mapImageRename($old, $new) {
    $o = mapSlug($old);
    $n = mapSlug($new);
    if ($o === $n) { return; }
    foreach (MAP_IMG_EXT as $ext) {
        $p = MAP_IMG_DIR . $o . '.' . $ext;
        if (is_file($p)) {
            @rename($p, MAP_IMG_DIR . $n . '.' . $ext);
        }
    }
}

/** PHP ini size ("128M") in bytes; -1 = unlimited */
function mapIniBytes($v) {
    $v = trim((string) $v);
    if ($v === '' || $v === '-1') { return -1; }
    $n = (float) $v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
        case 'm': $n *= 1024;
        case 'k': $n *= 1024;
    }
    return (int) $n;
}

/**
 * Read the size of a Targa (.tga) picture from its 18 byte header, or null when it is not one we can read.
 * (A Targa file has no magic number, so every field of the header is checked.)
 * @return array|null [width, height]
 */
function mapTgaInfo($head) {
    if (strlen($head) < 18) { return null; }
    $h = unpack('CidLen/CcmType/Ctype/vcmFirst/vcmLen/CcmBits/vxo/vyo/vw/vh/Cbpp/Cdesc', $head);
    if (!in_array($h['type'], array(1, 2, 3, 9, 10, 11), true) || $h['cmType'] > 1 || $h['w'] < 1 || $h['h'] < 1) { return null; }
    $isMap = $h['type'] === 1 || $h['type'] === 9;
    if ($isMap && ($h['cmType'] !== 1 || $h['bpp'] !== 8 || $h['cmLen'] < 1 || !in_array($h['cmBits'], array(15, 16, 24, 32), true))) { return null; }
    if (!$isMap && !in_array($h['bpp'], ($h['type'] === 3 || $h['type'] === 11) ? array(8, 16) : array(15, 16, 24, 32), true)) { return null; }
    return array($h['w'], $h['h']);
}

/**
 * Turn the bytes of a Targa picture into a PNG (returned as a string) that every GD build can read.
 * Handles what Quake 3 / Urban Terror level shots use and then some: 8-bit colour-mapped, 15/16/24/32-bit true
 * colour and 8/16-bit grey, plain or run-length coded, either way up. The alpha channel is ignored: a level shot
 * is a plain picture, and many tools write 0 in the alpha bytes.
 *
 * @return array [png string|null, error message]
 */
function mapTgaToPng($data) {
    $info = mapTgaInfo(substr($data, 0, 18));
    if (!$info) { return array(null, 'That file is not a Targa picture this server can read.'); }
    list($w, $h) = $info;
    if ($w * $h > 6000000) { return array(null, "That picture is too large to process ({$w}x{$h}). Please resize it to under about 2400 pixels wide and try again."); }
    $hd = unpack('CidLen/CcmType/Ctype/vcmFirst/vcmLen/CcmBits/vxo/vyo/vw/vh/Cbpp/Cdesc', $data);
    $type = $hd['type']; $bpp = $hd['bpp']; $rle = $type >= 9;
    $bytes = (int) (($bpp + 7) >> 3);
    $pos = 18 + $hd['idLen'];

    // colour map: index => 3 bytes R,G,B
    $pal = array();
    $isMap = $type === 1 || $type === 9;
    if ($hd['cmType'] === 1) {
        $eb = (int) (($hd['cmBits'] + 7) >> 3);
        if ($isMap) {
            for ($i = 0; $i < $hd['cmLen']; $i++) {
                $e = substr($data, $pos + $i * $eb, $eb);
                if (strlen($e) < $eb) { return array(null, 'The Targa picture is damaged (its colour table is cut short).'); }
                $pal[$hd['cmFirst'] + $i] = mapTgaRgb($e, $hd['cmBits']);
            }
        }
        $pos += $hd['cmLen'] * $eb;
    }

    // pixel bytes: w * h * $bytes, expanded from run-length packets when needed
    $need = $w * $h * $bytes;
    if (!$rle) {
        $raw = substr($data, $pos, $need);
    } else {
        $raw = ''; $len = strlen($data); $have = 0;
        while ($have < $need && $pos < $len) {
            $c = ord($data[$pos++]);
            $n = ($c & 0x7F) + 1;
            if ($c & 0x80) { $px = substr($data, $pos, $bytes); $pos += $bytes; if (strlen($px) < $bytes) { break; } $raw .= str_repeat($px, $n); $have += $n * $bytes; }
            else           { $chunk = substr($data, $pos, $n * $bytes); $pos += $n * $bytes; $raw .= $chunk; $have += strlen($chunk); }
        }
        if (strlen($raw) > $need) { $raw = substr($raw, 0, $need); }
    }
    if (strlen($raw) < $need) { return array(null, 'The Targa picture is damaged (the picture data is cut short).'); }

    $topDown = ($hd['desc'] & 0x20) !== 0;
    $rtl = ($hd['desc'] & 0x10) !== 0;
    $rowLen = $w * $bytes;
    $rows = array();
    for ($y = 0; $y < $h; $y++) {
        $src = substr($raw, $y * $rowLen, $rowLen);
        if ($bytes === 3 && !$isMap && $bpp === 24) {
            $o = $src;
            for ($i = 0; $i < $rowLen; $i += 3) { $o[$i] = $src[$i + 2]; $o[$i + 2] = $src[$i]; } // BGR -> RGB
        } elseif ($bytes === 4 && !$isMap) {
            $o = '';
            for ($i = 0; $i < $rowLen; $i += 4) { $o .= $src[$i + 2] . $src[$i + 1] . $src[$i]; } // BGRA -> RGB
        } else {
            $o = '';
            for ($i = 0; $i < $rowLen; $i += $bytes) {
                if ($isMap) { $k = ord($src[$i]); if (!isset($pal[$k])) { return array(null, 'The Targa picture is damaged (a pixel points outside its colour table).'); } $o .= $pal[$k]; }
                elseif ($type === 3 || $type === 11) { $o .= str_repeat($src[$i], 3); }
                else { $o .= mapTgaRgb(substr($src, $i, 2), 16); } // 15/16 bit
            }
        }
        if ($rtl) { $o = implode('', array_reverse(str_split($o, 3))); }
        $rows[$y] = "\0" . $o; // PNG row: filter type 0, then R G B
    }
    if (!$topDown) { $rows = array_reverse($rows); }
    unset($raw);

    $idat = gzcompress(implode('', $rows), 6);
    unset($rows);
    if ($idat === false) { return array(null, 'The picture could not be converted.'); }
    $chunk = function ($type, $body) { return pack('N', strlen($body)) . $type . $body . pack('N', crc32($type . $body)); };
    return array("\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)) . $chunk('IDAT', $idat) . $chunk('IEND', ''), '');
}

/** One Targa colour (little endian bytes: 15/16 bit 0RRRRRGGGGGBBBBB, or B G R [A]) as 3 bytes R G B */
function mapTgaRgb($e, $bits) {
    if ($bits <= 16) {
        $v = ord($e[0]) | (ord($e[1]) << 8);
        $r = ($v >> 10) & 31; $g = ($v >> 5) & 31; $b = $v & 31;
        return chr(($r << 3) | ($r >> 2)) . chr(($g << 3) | ($g >> 2)) . chr(($b << 3) | ($b >> 2));
    }
    return $e[2] . $e[1] . $e[0];
}

/**
 * Validate an uploaded picture and store it as an 800x450 thumbnail (cover-cropped to 16:9).
 *
 * Memory: a decoded image costs about width*height*4 bytes in GD, so a 9000x6000 photo would need
 * >200MB. We read the dimensions from the header first (cheap) and refuse anything that would not fit.
 *
 * @return array [bool ok, string message]
 */
function mapImageSave($tmp_file, $mapname, $client_size = 0, $orig_name = '') {
    if (!is_uploaded_file($tmp_file)) {
        return array(false, 'No file was uploaded.');
    }
    // a Targa file cannot be recognised by its mime type, so the name the browser sent decides
    $hint = strtolower(pathinfo((string) $orig_name, PATHINFO_EXTENSION)) === 'tga' ? 'tga' : '';
    return mapImageProcess($tmp_file, $mapname, $hint);
}

/**
 * Same as mapImageSave() for any readable file (an upload, or a picture taken out of a .pk3).
 * $hint = 'tga' for Targa files, which cannot be recognised by mime type.
 */
function mapImageProcess($tmp_file, $mapname, $hint = '') {
    if (!extension_loaded('gd')) {
        return array(false, 'The PHP GD extension is not installed, so images cannot be processed (install php-gd).');
    }
    $size = (int) @filesize($tmp_file);
    $loader = '';
    $mime = '';
    if ($hint !== 'tga') {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp_file);
        $known = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');
        if (!in_array($mime, $known, true) && mapTgaInfo((string) @file_get_contents($tmp_file, false, null, 0, 18))) { $hint = 'tga'; } // a Targa file without the .tga name
    }
    $max = ($hint === 'tga') ? 16 * 1048576 : 8 * 1048576; // Targa pictures are not compressed, so they are bigger
    if ($size <= 0 || $size > $max) {
        return array(false, 'The image must be smaller than ' . ($max / 1048576) . ' MB.');
    }

    $extra = 0; // memory needed beyond the decoded picture
    if ($hint === 'tga') {
        $dim = mapTgaInfo((string) @file_get_contents($tmp_file, false, null, 0, 18));
        if (!$dim || $dim[0] < 16 || $dim[1] < 16) { return array(false, 'That file is not a readable image.'); }
        list($w, $h) = $dim;
        $extra = (int) ($w * $h * 3 * 3) + $size; // the converted rows, the compressed copy and the file itself
    } else {
        $loaders = array('image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/gif' => 'imagecreatefromgif', 'image/webp' => 'imagecreatefromwebp');
        if (!isset($loaders[$mime]) || !function_exists($loaders[$mime])) {
            return array(false, 'Unsupported image type. Use JPEG, PNG, GIF, WebP or TGA.');
        }
        $info = @getimagesize($tmp_file);
        if (!$info || $info[0] < 16 || $info[1] < 16) {
            return array(false, 'That file is not a readable image.');
        }
        list($w, $h) = $info;
        $loader = $loaders[$mime];
    }

    $limit = mapIniBytes(ini_get('memory_limit'));
    $need = (int) ($w * $h * 4 * 1.8) + (800 * 450 * 4) + $extra + memory_get_usage(true); // source + working copy + target
    if (($limit > 0 && $need > $limit) || $w * $h > 40000000) {
        return array(false, "That image is too large to process ({$w}x{$h}). Please resize it to under about 4000 pixels wide and try again.");
    }

    if ($hint === 'tga') {
        $src = false;
        $data = (string) @file_get_contents($tmp_file);
        list($png, $why) = mapTgaToPng($data);
        unset($data);
        if ($png !== null) { $src = @imagecreatefromstring($png); }
        unset($png);
        if (!$src && function_exists('imagecreatefromtga')) { $src = @imagecreatefromtga($tmp_file); } // the PHP build's own reader as a second chance
        if (!$src) { return array(false, $why !== '' ? $why : 'The image could not be decoded.'); }
    } else {
        $src = @$loader($tmp_file);
        if (!$src) {
            return array(false, 'The image could not be decoded.');
        }
    }

    // cover-crop to 16:9, then scale to at most 800x450
    $tw = 800; $th = 450;
    $ratio = $tw / $th;
    if ($w / $h > $ratio) { $sh = $h; $sw = (int) round($h * $ratio); $sx = (int) (($w - $sw) / 2); $sy = 0; }
    else                  { $sw = $w; $sh = (int) round($w / $ratio); $sx = 0; $sy = (int) (($h - $sh) / 2); }
    if ($sw < $tw) { $tw = $sw; $th = $sh; } // never upscale

    $dst = imagecreatetruecolor($tw, $th);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 18, 22, 29)); // flatten transparency on the app's dark colour
    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $tw, $th, $sw, $sh);
    imagedestroy($src);

    if (!is_dir(MAP_IMG_DIR) && !@mkdir(MAP_IMG_DIR, 0775, true)) {
        imagedestroy($dst);
        return array(false, 'The folder images/maps/ does not exist and could not be created.');
    }
    if (!is_writable(MAP_IMG_DIR)) {
        imagedestroy($dst);
        return array(false, 'The folder images/maps/ is not writable by the web server user.');
    }

    mapImageDelete($mapname); // replace, do not accumulate formats
    $slug = mapSlug($mapname);
    if (function_exists('imagewebp')) {
        $ok = imagewebp($dst, MAP_IMG_DIR . $slug . '.webp', 80);
    } else {
        $ok = imagejpeg($dst, MAP_IMG_DIR . $slug . '.jpg', 84);
    }
    imagedestroy($dst);

    return $ok ? array(true, 'Image saved.') : array(false, 'The image could not be written to disk.');
}

/**
 * Read + validate the map form fields from $_POST. Returns [array|null $clean, array $errors].
 * Everything is stored raw (no HTML-entity encoding) and escaped on output.
 */
function mapReadForm() {
    $err = array();
    $p = function ($k, $d = '') { $v = $_POST[$k] ?? $d; return is_string($v) ? trim($v) : $d; };

    $mapname = $p('mapname');
    if (!mapNameValid($mapname)) {
        $err[] = 'Map name is required and may only contain letters, numbers, "_", "-" and "." (max 50 characters).';
    }

    $int = function ($key, $label, $min, $max, $default) use ($p, &$err) {
        $v = $p($key, (string) $default);
        if ($v === '') { return $default; }
        if (!preg_match('/^-?\d+$/', $v) || (int) $v < $min || (int) $v > $max) {
            $err[] = "$label must be a whole number between $min and $max.";
            return $default;
        }
        return (int) $v;
    };

    $clean = array(
        'mapname'        => $mapname,
        'capturelimit'   => $int('capturelimit', 'Capture limit', 0, 99, 0),
        'g_suddendeath'  => $int('g_suddendeath', 'Sudden death', 0, 1, 0),
        'g_gravity'      => $int('g_gravity', 'Gravity', 0, 9999, 800),
        'g_friendlyfire' => $int('g_friendlyfire', 'Friendly fire', 0, 3, 0),
        'skiprandom'     => $int('skiprandom', 'Skip random', 0, 1, 0),
        'timelimit'      => $int('timelimit', 'Time limit', 0, 999, 20),
        'bot'            => $int('bot', 'Bot support', 0, 1, 0),
    );

    $gear = $p('g_gear', '0');
    if ($gear === '') { $gear = '0'; }
    if (!preg_match('/^[A-Za-z0-9]{1,100}$/', $gear)) {
        $err[] = 'Gear may only contain letters and numbers (max 100 characters).';
        $gear = '0';
    }
    $clean['g_gear'] = $gear;

    $msg = preg_replace('/[\x00-\x1F\x7F]/', '', strip_tags($p('startmessage')));
    if (mb_strlen($msg) > 75) {
        $err[] = 'Start message can be at most 75 characters.';
        $msg = mb_substr($msg, 0, 75);
    }
    $clean['startmessage'] = $msg;

    $d = DateTime::createFromFormat('Y-m-d', $p('datelastadd', '2000-01-01'));
    $dl = DateTime::getLastErrors();
    $clean['datelastadd'] = ($d && (!$dl || ($dl['warning_count'] + $dl['error_count']) === 0)) ? $d->format('Y-m-d') : '2000-01-01';

    // game types: ticked boxes + an optional free-text list for modes this site does not know about
    $modes = array();
    $ticked = $_POST['gamemode'] ?? array();
    if (is_array($ticked)) {
        foreach (array_keys(mapGameModes()) as $code) { // canonical order
            if (in_array($code, $ticked, true)) { $modes[] = $code; }
        }
    }
    foreach (mapParseModes($p('gamemodes_other')) as $m) {
        if (preg_match('/^[a-z0-9_]{1,12}$/', $m)) {
            if (!in_array($m, $modes, true)) { $modes[] = $m; }
        } else {
            $err[] = 'Other game types may only contain letters, numbers and underscores.';
        }
    }
    $clean['gamemodes'] = implode(',', $modes);
    if (strlen($clean['gamemodes']) > 50) {
        $err[] = 'Too many game types: the list must fit in 50 characters ("' . $clean['gamemodes'] . '").';
    }

    return array($clean, $err);
}


/* ------------------------------------------------------------------------------------------------------
 * Map blacklist
 *
 * Map names that may not be added to Map Config, downloaded, or written into a mapcycle. Kept in the table
 * ech_map_blacklist and edited under Settings > Maps & World Map. An entry is a map name or a pattern with
 * * (any characters) and ? (one character), for example ut4_oldmap_* . Matching ignores upper/lower case.
 * ---------------------------------------------------------------------------------------------------- */

const MAP_BLACKLIST_MAX = 500;
const MAP_BLACKLIST_TEXT = 'This map is blacklisted on the server(s).';

/** "Maps/UT4_Old.bsp", "ut4_old.pk3" -> "ut4_old" (also used for what is typed into the blacklist) */
function mapBlacklistNormalize($s) {
    $s = strtolower(trim((string) $s));
    $s = preg_replace('#^.*[/\\\\]#', '', $s);
    return (string) preg_replace('/\.(pk3|bsp|zip)$/', '', $s);
}

/** A name or pattern that may be kept in the blacklist: letters, digits and _ - . with optional * and ? */
function mapBlacklistPatternOk($p) {
    return (bool) preg_match('/^[a-z0-9_.\-*?]{1,60}$/', (string) $p) && strlen(str_replace(array('*', '?'), '', (string) $p)) >= 3;
}

/** The blacklist as [pattern => note]. Loaded once per request; $reload = true reads it again after a change. */
function mapBlacklist($reload = false, &$ok = null) {
    global $dbl;
    static $list = null, $loaded = true;
    if ($list === null || $reload) {
        $rows = (isset($dbl) && $dbl) ? $dbl->getMapBlacklist() : null;
        $loaded = $rows !== null;
        $list = array();
        foreach ((array) $rows as $r) { $list[(string) $r['name']] = (string) $r['note']; }
    }
    $ok = $loaded;
    return $list;
}

/** The blacklist entry a map name matches, or null when the map is allowed */
function mapBlacklisted($name) {
    $n = mapBlacklistNormalize($name);
    if ($n === '') { return null; }
    foreach (mapBlacklist() as $p => $note) {
        $p = (string) $p;
        if ($p === $n) { return $p; }
        if (strpbrk($p, '*?') !== false && preg_match('/^' . str_replace(array('\*', '\?'), array('.*', '.'), preg_quote($p, '/')) . '$/D', $n)) { return $p; }
    }
    return null;
}

/** Of these map names, the blacklisted ones (original spelling kept) */
function mapBlacklistedAmong(array $names) {
    $out = array();
    foreach ($names as $n) { if (mapBlacklisted($n) !== null) { $out[] = $n; } }
    return $out;
}

/** Map names written in a mapcycle text: the first word of each line outside { } blocks */
function mapcycleTextNames($text) {
    $out = array(); $depth = 0;
    foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
        $t = trim($line);
        if ($depth === 0 && $t !== '' && $t[0] !== '{' && $t[0] !== '}' && strncmp($t, '//', 2) !== 0 && $t[0] !== '#') {
            $out[] = preg_split('/\s+/', $t, 2)[0];
        }
        $depth = max(0, $depth + substr_count($t, '{') - substr_count($t, '}'));
    }
    return $out;
}

/* ------------------------------------------------------------------------------------------------------
 * Pictures from map files (.pk3)
 *
 * Urban Terror / Quake 3 maps ship as .pk3 files (zip archives). Each map has a "level shot" inside,
 * levelshots/<mapname>.jpg (or .tga), which is the picture shown on the game's map selection screen.
 * ---------------------------------------------------------------------------------------------------- */

/* ------------------------------------------------------------------------------------------------------
 * Game folders
 *
 * A machine can run several game servers, each with its own folder of .pk3 files. Echelon keeps a list of
 * them (up to MAP_FOLDERS_MAX), each with an optional name such as "Server 2 - CTF". Folders come from:
 *  1. the list an admin saved (Settings > Maps & World Map, section 1); each entry is one row map_dir_N = "name<TAB>path"
 *     (the old single setting map_pk3_dir, one path per "|", is still read when no list has been saved)
 *  2. MAP_PK3_DIR in inc/config.php (a path, or an array of paths)
 *  3. the folder of every game server's Mapcycle File (all servers, all games) when it holds .pk3 files
 * Only folders the web server can read are used for scanning.
 * ---------------------------------------------------------------------------------------------------- */
const MAP_FOLDERS_MAX = 12;

/** The saved list: [[label, path], ...] */
function mapFolderStore() {
    $out = array();
    for ($i = 1; $i <= MAP_FOLDERS_MAX; $i++) {
        $v = (string) geoCfg('map_dir_' . $i, '');
        if (trim($v) === '') { continue; }
        $parts = explode("\t", $v, 2);
        $label = count($parts) === 2 ? $parts[0] : '';
        $path = rtrim(trim(count($parts) === 2 ? $parts[1] : $parts[0]), '/\\');
        if ($path !== '') { $out[] = array('label' => trim($label), 'path' => $path); }
    }
    if (!$out) { // older versions kept one setting with the paths separated by |
        foreach (explode('|', (string) geoCfg('map_pk3_dir', '')) as $p) {
            $p = rtrim(trim($p), '/\\');
            if ($p !== '') { $out[] = array('label' => '', 'path' => $p); }
        }
    }
    return $out;
}

/** Save the list (already checked with mapPathClean). Each item: ['label' => text, 'path' => clean path] */
function mapFolderSave(array $list) {
    global $dbl, $config;
    $list = array_slice(array_values($list), 0, MAP_FOLDERS_MAX);
    for ($i = 1; $i <= MAP_FOLDERS_MAX; $i++) {
        $key = 'map_dir_' . $i;
        $label = isset($list[$i - 1]) ? trim(preg_replace('/[\x00-\x1f|]+/', ' ', (string) $list[$i - 1]['label'])) : '';
        $label = function_exists('mb_substr') ? mb_substr($label, 0, 40) : substr($label, 0, 40);
        $val = isset($list[$i - 1]) ? $label . "\t" . $list[$i - 1]['path'] : '';
        if ($val !== '' || (string) geoCfg($key, '') !== '') {
            $dbl->saveSetting($key, $val);
            $config['cosmos'][$key] = $val;
        }
    }
    if ((string) geoCfg('map_pk3_dir', '') !== '') { // the old single setting is replaced by the list
        $dbl->saveSetting('map_pk3_dir', '');
        $config['cosmos']['map_pk3_dir'] = '';
    }
}

/**
 * Every game folder Echelon knows about, in order: [['path','label','src','exists','readable','writable','pk3'], ...]
 * src is 'saved', 'config' (MAP_PK3_DIR) or 'server' (found through a game server's Mapcycle File).
 */
function mapGameFolders($mapcycleFile = '') {
    global $dbl;
    $list = array(); $seen = array();
    $add = function ($path, $label, $src) use (&$list, &$seen) {
        $path = rtrim(trim((string) $path), '/\\');
        if ($path === '') { return; }
        $key = (string) (@realpath($path) ?: $path);
        if (DIRECTORY_SEPARATOR === '\\') { $key = strtolower($key); }
        if (isset($seen[$key])) { return; }
        $seen[$key] = true;
        $isdir = @is_dir($path);
        $read = $isdir && @is_readable($path);
        $list[] = array(
            'path' => $path, 'label' => $label, 'src' => $src, 'exists' => $isdir, 'readable' => $read,
            'writable' => $read && @is_writable($path),
            'pk3' => $read ? count((array) @glob($path . '/*.[pP][kK]3')) : 0,
        );
    };
    foreach (mapFolderStore() as $f) { $add($f['path'], $f['label'], 'saved'); }
    if (defined('MAP_PK3_DIR')) {
        foreach ((array) MAP_PK3_DIR as $c) { $add($c, '', 'config'); }
    }
    $have = count($list);
    $servers = array();
    if (isset($dbl) && is_object($dbl) && method_exists($dbl, 'getAllServerFiles')) { $servers = (array) $dbl->getAllServerFiles(); }
    if ($mapcycleFile !== '') { array_unshift($servers, array('name' => '', 'mapcyclefile' => $mapcycleFile)); }
    foreach ($servers as $sv) {
        $mc = trim((string) ($sv['mapcyclefile'] ?? ''));
        if ($mc === '') { continue; }
        $d = rtrim(dirname($mc), '/\\');
        if ($d === '' || $d === '.') { continue; }
        // beside a mapcycle file that is not in a game folder (e.g. a web folder) there are no maps: only use it when it has some, or when nothing else is known
        if ($have === 0 || count((array) @glob($d . '/*.[pP][kK]3')) > 0) {
            $nm = trim((string) ($sv['name'] ?? ''));
            $add($d, $nm !== '' ? 'Server: ' . $nm : '', 'server');
        }
    }
    return $list;
}

/** Paths of the readable game folders (what scans and the map list use) */
function mapPk3Dirs($mapcycleFile = '') {
    $out = array();
    foreach (mapGameFolders($mapcycleFile) as $f) { if ($f['readable']) { $out[] = $f['path']; } }
    return $out;
}

/** The name to show for a folder: its label, or the last parts of its path */
function mapFolderName(array $f) {
    if (!empty($f['label'])) { return $f['label']; }
    $parts = preg_split('#[/\\\\]+#', trim($f['path'], '/\\'));
    return implode('/', array_slice($parts, -2));
}

/**
 * Check a folder an admin typed. Returns [string|null cleaned path, string error].
 * Must be an absolute path to a folder this web server can read; no URLs, no "..".
 */
function mapPathClean($p) {
    $p = trim((string) $p);
    if ($p === '' || preg_match('/[\x00-\x1f]/', $p) || strlen($p) > 200) { return array(null, 'Please enter the full path of the folder.'); }
    if (strpos($p, '://') !== false || preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $p)) { return array(null, 'Please enter a plain folder path (no web addresses and no "..").'); }
    if (!preg_match('#^(/|[A-Za-z]:[/\\\\]|\\\\\\\\)#', $p)) { return array(null, 'The path must be absolute, for example /home/urt/.q3a/q3ut4 or C:\\UrbanTerror\\q3ut4.'); }
    $p = rtrim($p, '/\\');
    if (!@is_dir($p)) { return array(null, 'That folder was not found on the server that runs this website. (If your game server is on another machine, use "From a .pk3 file" instead.)'); }
    if (!@is_readable($p)) { return array(null, 'That folder exists but the web server user is not allowed to read it. Give that user read access to it.'); }
    return array($p, '');
}

/**
 * Game folders running on this machine that are not in the list yet. Looks at the game servers that are running
 * right now (their command line says where their files are) and at the usual install places.
 * Returns [['path', 'why', 'pk3'], ...]
 */
function mapPk3Suggestions($mapcycleFile = '') {
    $known = array();
    foreach (mapGameFolders($mapcycleFile) as $f) { $known[(string) (@realpath($f['path']) ?: $f['path'])] = true; }
    $cand = array(); // path => why
    $put = function ($p, $why) use (&$cand) { $p = rtrim((string) $p, '/\\'); if ($p !== '' && ($r = @realpath($p))) { $p = $r; } if ($p !== '' && !isset($cand[$p])) { $cand[$p] = $why; } };

    // 1. game servers that are running (Linux): fs_homepath / fs_basepath / fs_game on their command line
    foreach ((array) @glob('/proc/[0-9]*/cmdline') as $cf) {
        $raw = @file_get_contents($cf);
        if ($raw === false || $raw === '' || !preg_match('/ioq3ded|ioUrT|Quake3-UrT|urbanterror|ioquake3/i', $raw)) { continue; }
        $a = explode("\0", rtrim($raw, "\0"));
        $o = array();
        for ($i = 0; $i < count($a) - 2; $i++) {
            if (strtolower($a[$i]) === '+set' && in_array(strtolower($a[$i + 1]), array('fs_homepath', 'fs_basepath', 'fs_game'), true)) { $o[strtolower($a[$i + 1])] = $a[$i + 2]; }
        }
        $game = preg_replace('/[^A-Za-z0-9_\-]/', '', $o['fs_game'] ?? '') ?: 'q3ut4';
        $why = 'a game server is running here';
        foreach (array('fs_homepath', 'fs_basepath') as $k) { if (!empty($o[$k])) { $put($o[$k] . '/' . $game, $why); } }
        $dir = dirname($cf);
        if (function_exists('posix_getpwuid') && ($uid = @fileowner($dir)) !== false && ($pw = @posix_getpwuid($uid)) && !empty($pw['dir'])) {
            $put($pw['dir'] . '/.q3a/' . $game, $why);
        }
    }
    // 2. the usual places
    $globs = array('/home/*/.q3a/q3ut4', '/home/*/.config/UrbanTerror/q3ut4', '/home/*/UrbanTerror*/q3ut4', '/home/*/*/q3ut4', '/home/*/*/*/q3ut4',
        '/opt/*/q3ut4', '/opt/*/*/q3ut4', '/srv/*/q3ut4', '/srv/*/*/q3ut4', '/usr/lib/urbanterror/q3ut4', '/usr/share/urbanterror/q3ut4',
        '/usr/local/games/*/q3ut4', '/var/lib/*/q3ut4', '/var/games/*/q3ut4', '/root/.q3a/q3ut4');
    if (DIRECTORY_SEPARATOR === '\\') { $globs = array('C:/UrbanTerror*/q3ut4', 'C:/Games/*/q3ut4', 'C:/*/q3ut4', 'D:/*/q3ut4', 'C:/Program Files*/UrbanTerror*/q3ut4'); }
    foreach ($globs as $g) { foreach ((array) @glob($g) as $d) { $put($d, 'found in a usual place'); } }

    $out = array();
    foreach ($cand as $d => $why) {
        $key = (string) (@realpath($d) ?: $d);
        if (isset($known[$key]) || !@is_dir($d) || !@is_readable($d)) { continue; }
        $n = count((array) @glob($d . '/*.[pP][kK]3'));
        if ($n > 0) { $out[] = array('path' => $d, 'why' => $why, 'pk3' => $n); $known[$key] = true; }
    }
    return array_slice($out, 0, 12);
}

/** Every .pk3 in the folders (not recursive; Quake 3 keeps them flat) */
function mapPk3Files(array $dirs) {
    $files = array();
    foreach ($dirs as $d) {
        foreach ((array) @glob($d . '/*.[pP][kK]3') as $f) {
            if (is_file($f)) { $files[] = $f; }
        }
    }
    sort($files);
    return $files;
}

/**
 * Pull level shots out of one .pk3 and store them as map pictures.
 *
 * @param string $pk3     path of the archive
 * @param array  $wanted  [slug => mapname] of the maps that may be given a picture
 * @param bool   $replace replace pictures that already exist
 * @return array [saved => [mapname...], skipped => [mapname...], errors => [string...]]
 */
function mapPk3Extract($pk3, array $wanted, $replace = false) {
    $res = array('saved' => array(), 'skipped' => array(), 'errors' => array());
    if (!class_exists('ZipArchive')) {
        $res['errors'][] = 'The PHP zip extension is not installed (install php-zip), so map files cannot be opened.';
        return $res;
    }
    $zip = new ZipArchive();
    if ($zip->open($pk3, ZipArchive::RDONLY) !== true) {
        $res['errors'][] = basename($pk3) . ' could not be opened.';
        return $res;
    }
    $have = mapImageIndex();
    $n = min($zip->numFiles, 20000);
    $best = array(); // slug => [index, rank] (jpg preferred over tga: smaller, same picture)
    for ($i = 0; $i < $n; $i++) {
        $name = $zip->getNameIndex($i);
        if ($name === false || !preg_match('#^levelshots/([^/]+)\.(jpe?g|png|tga)$#i', $name, $m)) { continue; }
        $slug = mapSlug($m[1]);
        if (!isset($wanted[$slug])) { continue; }
        if (!$replace && isset($have[$slug])) { $res['skipped'][$slug] = $wanted[$slug]; continue; }
        $rank = strtolower($m[2]) === 'tga' ? 1 : 0;
        if (!isset($best[$slug]) || $rank < $best[$slug][1]) { $best[$slug] = array($i, $rank, strtolower($m[2])); }
    }
    foreach ($best as $slug => $b) {
        $st = $zip->statIndex($b[0]);
        if (!$st || $st['size'] < 64 || $st['size'] > ($b[2] === 'tga' ? 16 : 8) * 1024 * 1024) { // also stops zip bombs
            $res['errors'][] = $wanted[$slug] . ': the picture in ' . basename($pk3) . ' has an unusual size.';
            continue;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'mapimg');
        $in = $zip->getStream($zip->getNameIndex($b[0]));
        $out = $in ? fopen($tmp, 'wb') : false;
        if (!$in || !$out) { @unlink($tmp); if ($in) { fclose($in); } continue; }
        stream_copy_to_stream($in, $out, ($b[2] === 'tga' ? 16 : 8) * 1024 * 1024);
        fclose($in); fclose($out);
        list($ok, $msg) = mapImageProcess($tmp, $wanted[$slug], $b[2] === 'tga' ? 'tga' : '');
        @unlink($tmp);
        if ($ok) { $res['saved'][] = $wanted[$slug]; } else { $res['errors'][] = $wanted[$slug] . ': ' . $msg; }
    }
    $zip->close();
    $res['skipped'] = array_values($res['skipped']);
    return $res;
}

/**
 * Look through all .pk3 files of the folders for maps that have no picture yet.
 *
 * @param array $maps   mapnames to look for (default: nothing)
 * @return array [saved, missing, errors, files]
 */
function mapPk3Scan(array $dirs, array $maps, $replace = false) {
    @set_time_limit(120);
    $wanted = array();
    foreach ($maps as $m) { $wanted[mapSlug($m)] = $m; }
    if (!$replace) {
        foreach (mapImageIndex() as $slug => $x) { unset($wanted[$slug]); }
    }
    // a map named after its .pk3 file (ut4_foo_v2.pk3 holding ut4_foo): its level shot is named after the map inside
    if ($wanted) {
        mapPk3Catalog($dirs, $perDir, $alias);
        foreach ($wanted as $slug => $m) {
            if (isset($alias[$slug]) && !isset($wanted[mapSlug($alias[$slug]['map'])])) { $wanted[mapSlug($alias[$slug]['map'])] = $m; }
        }
    }
    $out = array('saved' => array(), 'missing' => array(), 'errors' => array(), 'files' => 0);
    $files = mapPk3Files($dirs);
    $out['files'] = count($files);
    foreach ($files as $f) {
        if (!$wanted) { break; }
        $r = mapPk3Extract($f, $wanted, $replace);
        foreach ($r['saved'] as $name) {
            $out['saved'][] = $name;
            foreach (array_keys($wanted, $name, true) as $k) { unset($wanted[$k]); } // every slug that stood for this map
        }
        $out['errors'] = array_merge($out['errors'], $r['errors']);
        if (count($out['errors']) > 20) { break; }
    }
    $out['missing'] = array_values(array_unique($wanted));
    return $out;
}


/* ==========================================================================
   Mapcycle files
   Each game type (and "default") can have a mapcycle file. The real file lives wherever the
   game server keeps it; Echelon keeps a symbolic link to it in its own mapcycle/ folder
   (mapcycle/ctf.txt -> /home/urt/.q3a/q3ut4/mapcycle_ctf.txt) and reads and writes through
   that link, so the link stays where it is and the real file is rewritten in place.
   The link is required: if it cannot be made the user is told why (no silent fallback). A path saved
   by an older version (mc_<slot> setting) is still used until the file is chosen again.
   ========================================================================== */

/** extensions a mapcycle file may have */
function mapcycleExtOk($path) {
    return in_array(strtolower(pathinfo((string) $path, PATHINFO_EXTENSION)), array('txt', 'cfg'), true);
}

function mapcycleDir() { return rtrim(ECH_ROOT, '/\\') . DIRECTORY_SEPARATOR . 'mapcycle'; }

/* ---- custom game types: the site owner's own game types, each with its own mapcycle file ---- */

const MAPCYCLE_CUSTOM_MAX = 24;

/** codes that can never be a custom game type */
function mapcycleReservedCodes() { return array('default', 'none', 'all', 'any', 'other', 'custom'); }

/** custom game types, code => label (stored as JSON in the ech_config setting mc_custom_types) */
function mapcycleCustomTypes() {
    $raw = (string) geoCfg('mc_custom_types', '');
    $list = $raw !== '' ? json_decode($raw, true) : null;
    $out = array();
    if (is_array($list)) {
        $builtin = mapBuiltinGameModes();
        foreach ($list as $code => $label) {
            if (is_string($code) && preg_match('/^[a-z][a-z0-9_]{0,11}$/', $code) && is_string($label) && $label !== ''
                && !isset($builtin[$code]) && !in_array($code, mapcycleReservedCodes(), true)) {
                $out[$code] = $label;
            }
        }
    }
    return $out;
}

/** the most characters the list of custom game types may take (the ech_config.value column holds 500) */
const MAPCYCLE_CUSTOM_CHARS = 500;

/**
 * Save the custom game types. Returns [ok, error]: a list that does not fit is refused with a plain message
 * instead of failing inside the database. A database that still has the old 255 character column is widened
 * first (the same change the database upgrade makes).
 */
function mapcycleCustomStore($list) {
    global $dbl, $config;
    $json = $list ? json_encode($list, JSON_UNESCAPED_UNICODE) : '';
    if (strlen($json) > MAPCYCLE_CUSTOM_CHARS) {
        return array(false, 'There is no room for that: the list of custom game types may take ' . MAPCYCLE_CUSTOM_CHARS . ' characters and this would need ' . strlen($json) . '. Use shorter names or short codes, or delete a game type you no longer use.');
    }
    if (strlen($json) > $dbl->configValueLimit() && !$dbl->widenConfigValue()) {
        return array(false, 'Your Echelon database still limits a setting to 255 characters. Run the database upgrade (installer/sql/echelon-upgrade.sql, or the Echelon 3 installer) once, then try again.');
    }
    $dbl->saveSetting('mc_custom_types', $json);
    $config['cosmos']['mc_custom_types'] = $json;
    return array(true, '');
}

/** a clean display name: no tags or control characters, 1-40 characters */
function mapcycleCustomLabel($label) {
    $label = trim((string) preg_replace('/[\x00-\x1F\x7F<>"]+/u', ' ', strip_tags((string) $label)));
    $label = trim((string) preg_replace('/\s+/u', ' ', $label));
    return mb_substr($label, 0, 40);
}

/** a code from what was typed: lower-case letters, digits and underscores, starting with a letter, up to 12 */
function mapcycleCustomCode($input) {
    $c = strtolower(trim((string) $input));
    $c = trim((string) preg_replace('/[^a-z0-9]+/', '_', $c), '_');
    return substr($c, 0, 12);
}

/** add a custom game type. @return array ok, error?, code?, label? */
function mapcycleCustomAdd($label, $codeInput = '') {
    $label = mapcycleCustomLabel($label);
    if ($label === '') { return array('ok' => false, 'error' => 'Give the game type a name, for example "Instagib CTF".'); }
    $code = mapcycleCustomCode(trim((string) $codeInput) !== '' ? $codeInput : $label);
    if ($code === '' || !preg_match('/^[a-z][a-z0-9_]{0,11}$/', $code)) {
        return array('ok' => false, 'error' => 'The short code must start with a letter and use only letters, numbers and underscores (up to 12), for example instactf.');
    }
    if (isset(mapBuiltinGameModes()[$code])) { return array('ok' => false, 'error' => '"' . $code . '" is already a built-in game type. Choose another code.'); }
    if (in_array($code, mapcycleReservedCodes(), true)) { return array('ok' => false, 'error' => '"' . $code . '" is reserved. Choose another code.'); }
    $list = mapcycleCustomTypes();
    if (isset($list[$code])) { return array('ok' => false, 'error' => 'You already have a game type with the code "' . $code . '".'); }
    if (count($list) >= MAPCYCLE_CUSTOM_MAX) { return array('ok' => false, 'error' => 'That is the most custom game types Echelon keeps (' . MAPCYCLE_CUSTOM_MAX . ').'); }
    $list[$code] = $label;
    list($saved, $why) = mapcycleCustomStore($list);
    if (!$saved) { return array('ok' => false, 'error' => $why); }
    return array('ok' => true, 'code' => $code, 'label' => $label);
}

/** change the name of a custom game type (the code never changes) */
function mapcycleCustomRename($code, $label) {
    $list = mapcycleCustomTypes();
    if (!is_string($code) || !isset($list[$code])) { return array('ok' => false, 'error' => 'That is not one of your custom game types.'); }
    $label = mapcycleCustomLabel($label);
    if ($label === '') { return array('ok' => false, 'error' => 'Give the game type a name.'); }
    $list[$code] = $label;
    list($saved, $why) = mapcycleCustomStore($list);
    if (!$saved) { return array('ok' => false, 'error' => $why); }
    return array('ok' => true, 'code' => $code, 'label' => $label);
}

/** remove a custom game type and its link in mapcycle/. The real mapcycle file and the maps' own game type tags are left alone. */
function mapcycleCustomRemove($code) {
    $list = mapcycleCustomTypes();
    if (!is_string($code) || !isset($list[$code])) { return array('ok' => false, 'error' => 'That is not one of your custom game types.'); }
    $r = mapcycleUnlink($code);
    if (!$r['ok']) { return $r; }
    $prev = mapcycleDir() . DIRECTORY_SEPARATOR . $code . '.previous';
    if (is_file($prev)) { @unlink($prev); }
    unset($list[$code]);
    mapcycleCustomStore($list);
    return array('ok' => true);
}

/** slot code => label. "default" is used for any game type that has no file of its own */
function mapcycleSlots() {
    return array('default' => 'All game types (one file)') + mapGameModes();
}

function mapcycleSlotValid($slot) {
    return is_string($slot) && array_key_exists($slot, mapcycleSlots());
}

function mapcycleLinkPath($slot) { return mapcycleDir() . DIRECTORY_SEPARATOR . $slot . '.txt'; }

/** create mapcycle/ (with a .htaccess that keeps browsers out) */
function mapcycleEnsureDir() {
    $d = mapcycleDir();
    if (!is_dir($d) && !@mkdir($d, 0755, true) && !is_dir($d)) { return false; }
    $ht = $d . DIRECTORY_SEPARATOR . '.htaccess';
    if (!file_exists($ht)) {
        @file_put_contents($ht, "# mapcycle files are read and written by Echelon only\nRequire all denied\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
    }
    return true;
}

/**
 * What Echelon uses for a slot.
 * @return array path (what to open; '' if nothing), via (link|setting|server|''), target (the real file), plus file facts
 */
function mapcycleTarget($slot, $serverFile = '') {
    $out = array('slot' => $slot, 'via' => '', 'path' => '', 'target' => '', 'broken' => false);
    $lp = mapcycleLinkPath($slot);
    $direct = trim((string) geoCfg('mc_' . $slot, ''));
    if (is_link($lp)) {
        $out['via'] = 'link'; $out['path'] = $lp;
        $t = @readlink($lp);
        $out['target'] = ($t !== false) ? $t : '';
        $out['broken'] = !file_exists($lp);
    } elseif ($direct !== '') {
        $out['via'] = 'setting'; $out['path'] = $direct; $out['target'] = $direct;
    } elseif ($slot === 'default' && trim((string) $serverFile) !== '') {
        $out['via'] = 'server'; $out['path'] = trim((string) $serverFile); $out['target'] = $out['path'];
    }
    if ($out['path'] !== '') {
        $out['exists']   = file_exists($out['path']);
        $out['readable'] = $out['exists'] && is_readable($out['path']);
        $out['writable'] = $out['exists'] ? is_writable($out['path']) : false;
    } else {
        $out['exists'] = $out['readable'] = $out['writable'] = false;
    }
    return $out;
}

/** Make slot -> real file. Returns array(ok, error?, via?) */
function mapcycleLink($slot, $realInput) {
    global $dbl;
    if (!mapcycleSlotValid($slot)) { return array('ok' => false, 'error' => 'Unknown game type.'); }
    $realInput = trim((string) $realInput);
    if ($realInput === '' || strpos($realInput, "\0") !== false) { return array('ok' => false, 'error' => 'Choose a file first.'); }
    $real = @realpath($realInput);
    if ($real === false || !is_file($real)) {
        return array('ok' => false, 'error' => 'That file was not found (or the web server is not allowed to look there).');
    }
    if (!mapcycleExtOk($real)) { return array('ok' => false, 'error' => 'A mapcycle file ends in .txt or .cfg.'); }
    if (!is_readable($real)) { return array('ok' => false, 'error' => 'The web server cannot read that file. Give the web server user read access to it.'); }
    $root = @realpath(ECH_ROOT);
    if ($root !== false && strpos($real . DIRECTORY_SEPARATOR, rtrim($root, '/\\') . DIRECTORY_SEPARATOR) === 0) {
        return array('ok' => false, 'error' => 'That file is part of Echelon itself. Pick the mapcycle file of your game server.');
    }
    if (!mapcycleEnsureDir()) { return array('ok' => false, 'error' => 'Echelon cannot create its mapcycle folder. Make the Echelon folder writable by the web server, or create a folder named mapcycle yourself.'); }

    $lp = mapcycleLinkPath($slot);
    if (is_link($lp)) {
        if (!@unlink($lp)) { return array('ok' => false, 'error' => 'The existing link could not be replaced (permissions on the mapcycle folder).'); }
    } elseif (file_exists($lp)) {
        return array('ok' => false, 'error' => 'There is already a real file named ' . basename($lp) . ' in the mapcycle folder. Move it away first so it is not overwritten.');
    }
    // The link is required: Echelon always works through mapcycle/<slot>.txt. No silent fallback.
    $err = '';
    $made = false;
    if (function_exists('symlink')) {
        $made = @symlink($real, $lp);
        if (!$made) { $e = error_get_last(); $err = $e ? (string) $e['message'] : ''; }
    } else {
        $err = 'symlink() is disabled in PHP (disable_functions).';
    }
    if (!$made && DIRECTORY_SEPARATOR === '\\' && function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
        // Windows: PHP may lack the privilege while cmd can still make the link (needs Developer Mode or an elevated service)
        $o = array(); $rc = 1;
        @exec('cmd /c mklink ' . escapeshellarg($lp) . ' ' . escapeshellarg($real) . ' 2>&1', $o, $rc);
        $made = ($rc === 0 && is_link($lp));
        if (!$made && $o) { $err = trim(implode(' ', $o)); }
    }
    if (!$made) {
        $dir = mapcycleDir();
        $hint = !function_exists('symlink')
            ? 'Remove symlink from disable_functions in php.ini and restart the web server.'
            : (DIRECTORY_SEPARATOR === '\\'
            ? 'On Windows the web server needs the "Create symbolic links" right (or Windows Developer Mode switched on); see INSTALL-WINDOWS.md.'
            : 'Check that the web server user (' . mapcycleWebUser() . ') can write to ' . $dir . ' (for example: sudo chown ' . mapcycleWebUser() . ' ' . $dir . ').');
        return array('ok' => false, 'error' => 'The symbolic link could not be created in the mapcycle folder' . ($err !== '' && function_exists('symlink') ? ' (' . $err . ')' : '') . '. ' . $hint);
    }
    // a link now exists, so any older "saved location" for this slot is obsolete
    $dbl->saveSetting('mc_' . $slot, '');
    global $config;
    $config['cosmos']['mc_' . $slot] = '';
    return array('ok' => true, 'via' => 'link');
}

/** remove a slot's link (only ever a link, never a real file) */
function mapcycleUnlink($slot) {
    global $dbl, $config;
    if (!mapcycleSlotValid($slot)) { return array('ok' => false, 'error' => 'Unknown game type.'); }
    $lp = mapcycleLinkPath($slot);
    if (is_link($lp) && !@unlink($lp)) { return array('ok' => false, 'error' => 'The link could not be removed (permissions on the mapcycle folder).'); }
    $dbl->saveSetting('mc_' . $slot, '');
    $config['cosmos']['mc_' . $slot] = '';
    return array('ok' => true);
}

/** every slot with its current target, for the pages */
function mapcycleOverview($serverFile = '') {
    $out = array();
    $custom = mapcycleCustomTypes();
    foreach (mapcycleSlots() as $slot => $label) {
        $t = mapcycleTarget($slot, $serverFile);
        $t['label'] = $label;
        $t['custom'] = isset($custom[$slot]);
        $out[] = $t;
    }
    return $out;
}

/** the web server's user name, for permission hints */
function mapcycleWebUser() {
    if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
        $u = @posix_getpwuid(posix_geteuid());
        if (!empty($u['name'])) { return $u['name']; }
    }
    return get_current_user();
}

/**
 * List one folder for the file picker: folders and .txt/.cfg files only.
 * @return array ok, path, parent, sep, entries[name,path,type,size], roots (Windows drives)
 */
function mapcycleBrowse($path, $startHint = '') {
    $sep = DIRECTORY_SEPARATOR;
    $path = trim((string) $path);
    if ($path === '' || strpos($path, "\0") !== false) { $path = $startHint; }
    $cands = array($path, $startHint, dirname(ECH_ROOT), $sep);
    $dir = false;
    foreach ($cands as $c) {
        if ($c === '' || $c === null) { continue; }
        $r = @realpath($c);
        if ($r === false) { continue; }
        if (is_file($r)) { $r = dirname($r); }
        if (is_dir($r)) { $dir = $r; break; }
    }
    if ($dir === false) { return array('ok' => false, 'error' => 'That folder cannot be opened (it does not exist or the web server is not allowed to look there).'); }
    if (!is_readable($dir)) { return array('ok' => false, 'error' => 'The web server cannot read that folder.', 'path' => $dir); }
    $names = @scandir($dir);
    if ($names === false) { return array('ok' => false, 'error' => 'The web server cannot list that folder.', 'path' => $dir); }
    $dirs = array(); $files = array(); $more = false;
    foreach ($names as $n) {
        if ($n === '.' || $n === '..' || $n[0] === '.') { continue; }
        $full = rtrim($dir, '/\\') . $sep . $n;
        if (is_dir($full)) { $dirs[] = array('name' => $n, 'path' => $full, 'type' => 'dir'); }
        elseif (is_file($full) && mapcycleExtOk($n)) { $files[] = array('name' => $n, 'path' => $full, 'type' => 'file', 'size' => (int) @filesize($full), 'writable' => is_writable($full)); }
        if (count($dirs) + count($files) >= 800) { $more = true; break; }
    }
    $by = function ($a, $b) { return strnatcasecmp($a['name'], $b['name']); };
    usort($dirs, $by); usort($files, $by);
    $parent = dirname($dir);
    $roots = array();
    if ($sep === '\\') { foreach (range('A', 'Z') as $L) { if (@is_dir($L . ':\\')) { $roots[] = $L . ':\\'; } } }
    return array('ok' => true, 'path' => $dir, 'parent' => ($parent !== $dir ? $parent : ''), 'sep' => $sep,
        'entries' => array_merge($dirs, $files), 'roots' => $roots, 'truncated' => $more);
}


/**
 * Gear calculator data: the letters Urban Terror 4.x uses in g_gear (and in a player's own gear setting).
 * g_gear lists the letters of the items that are NOT allowed; "0" allows everything.
 * group => label => [letter => item name]
 */
function mapGearItems() {
    return array(
        'Sidearms' => array('F' => 'Beretta 92G', 'G' => 'Desert Eagle', 'f' => 'Glock 18', 'g' => 'Colt 1911'),
        'Primary and secondary weapons' => array(
            'H' => 'SPAS-12', 'I' => 'MP5K', 'J' => 'UMP45', 'h' => 'MAC-11', 'K' => 'HK69', 'L' => 'LR300ML',
            'M' => 'G36', 'e' => 'M4A1', 'a' => 'AK-103', 'c' => 'Negev', 'N' => 'PSG-1', 'Z' => 'SR-8',
        ),
        'Grenades' => array('O' => 'HE grenade', 'Q' => 'Smoke grenade'),
        'Items' => array('R' => 'Kevlar vest', 'W' => 'Kevlar helmet', 'U' => 'Silencer', 'V' => 'Laser sight', 'T' => 'Medkit', 'S' => 'NVGs', 'X' => 'Extra ammo'),
    );
}


/* ==========================================================================
   Map downloads
   When a map in Map Config has no .pk3 in the game files folder, Echelon can fetch it from the
   download sites an administrator has entered (Settings > Maps & World Map > Map downloads).
   A source is an address with {map} in it, e.g. https://fastdl.example.com/q3ut4/{map}.pk3.
   Safety: only http(s); addresses that point at this machine or its network are refused unless
   the administrator allows them; redirects are followed by hand and checked at every step; the
   size is capped; the result must be a zip that really contains maps/<name>.bsp; an existing
   file is never overwritten.
   ========================================================================== */

/** The configured sources, one address per entry */
function mapDlSources() {
    $out = array();
    foreach (preg_split('/\r\n|\r|\n/', (string) geoCfg('map_dl_sources', '')) as $l) {
        $l = trim($l);
        if ($l !== '' && mapDlSourceClean($l)[0] !== null) { $out[] = $l; }
    }
    return array_slice($out, 0, 8);
}

/** Check one source line typed by an admin. Returns [clean|null, error] */
function mapDlSourceClean($line) {
    $line = trim((string) $line);
    if ($line === '' || strlen($line) > 250 || preg_match('/[\x00-\x20"<>\\\\^`|]/', $line)) { return array(null, 'is not a plain web address.'); }
    if (substr_count($line, '{map}') !== 1) { return array(null, 'must contain {map} once, where the map name goes (for example https://example.com/maps/{map}.pk3).'); }
    $test = str_replace('{map}', 'ut4_test', $line);
    $p = parse_url($test);
    if (!$p || empty($p['host']) || !in_array(strtolower($p['scheme'] ?? ''), array('http', 'https'), true)) { return array(null, 'must start with http:// or https://.'); }
    if (isset($p['user']) || isset($p['pass'])) { return array(null, 'must not contain a user name or password.'); }
    if (isset($p['port']) && ($p['port'] < 1 || $p['port'] > 65535)) { return array(null, 'has an invalid port.'); }
    if (strpos((string) ($p['host'] ?? ''), '{') !== false) { return array(null, 'cannot have {map} in the host name.'); }
    return array($line, '');
}

function mapDlMaxBytes() {
    $mb = (int) geoCfg('map_dl_max_mb', '200');
    return max(5, min(1000, $mb ?: 200)) * 1048576;
}

/** Folder new maps go into: the first folder the web server may write to */
function mapDlTargetDir(array $dirs) {
    foreach ($dirs as $d) { if (@is_dir($d) && @is_writable($d)) { return $d; } }
    return '';
}

/** Resolve a host to a public IPv4 address. Returns [ip|null, error] */
function mapDlResolve($host) {
    $host = trim($host, '[]');
    $lan = geoCfg('map_dl_lan', '0') === '1';
    if (filter_var($host, FILTER_VALIDATE_IP)) { $ips = array($host); }
    else {
        $ips = (array) @gethostbynamel($host);
        if (!$ips) { return array(null, 'The address of ' . $host . ' could not be looked up.'); }
    }
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) { continue; } // IPv4 only: simple to check, and what game sites use
        $long = ip2long($ip);
        $cgnat = ($long !== false) && ($long >= ip2long('100.64.0.0') && $long <= ip2long('100.127.255.255'));
        $public = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false && !$cgnat;
        if ($public || $lan) { return array($ip, ''); }
    }
    return array(null, $host . ' points to this computer or a private network. Tick "Allow addresses on my own network" in the settings if that is intended.');
}

/**
 * Fetch $url. With $dest the body is written there (only for a 200 answer); with $dest === null only the
 * headers are fetched (a test). Redirects are followed by hand, each one checked like the first address.
 * Returns [ok, message, httpCode]
 */
function mapDlFetch($url, $dest, $maxBytes) {
    if (!function_exists('curl_init')) { return array(false, 'Downloading needs the PHP curl extension (install php-curl).', 0); }
    $code = 0;
    for ($hop = 0; $hop < 4; $hop++) {
        $p = parse_url($url);
        $scheme = strtolower($p['scheme'] ?? '');
        if (!$p || empty($p['host']) || !in_array($scheme, array('http', 'https'), true) || isset($p['user']) || isset($p['pass'])) {
            return array(false, 'The download address is not valid.', 0);
        }
        $host = $p['host'];
        $port = (int) ($p['port'] ?? ($scheme === 'https' ? 443 : 80));
        list($ip, $err) = mapDlResolve($host);
        if ($ip === null) { return array(false, $err, 0); }

        $fp = null; $status = 0; $loc = ''; $len = -1; $tooBig = false;
        if ($dest !== null) { $fp = fopen($dest, 'wb'); if (!$fp) { return array(false, 'Echelon could not write a temporary file.', 0); } }
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RESOLVE => array($host . ':' . $port . ':' . $ip), // the address that was checked is the address used
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 12, CURLOPT_TIMEOUT => 280,
            CURLOPT_USERAGENT => 'Echelon-3 map downloader',
            CURLOPT_NOBODY => ($dest === null),
            CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$status, &$loc, &$len) {
                if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) { $status = (int) $m[1]; $loc = ''; $len = -1; }
                elseif (stripos($h, 'Location:') === 0) { $loc = trim(substr($h, 9)); }
                elseif (stripos($h, 'Content-Length:') === 0) { $len = (int) trim(substr($h, 15)); }
                return strlen($h);
            },
            CURLOPT_WRITEFUNCTION => function ($c, $data) use (&$fp, &$status, &$tooBig, $maxBytes) {
                if ($fp === null || $status !== 200) { return strlen($data); } // redirect/error pages are thrown away
                if (ftell($fp) + strlen($data) > $maxBytes) { $tooBig = true; return 0; }
                return fwrite($fp, $data);
            },
        ));
        $ok = curl_exec($ch);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($fp) { fclose($fp); }
        if ($tooBig) { return array(false, 'The file is larger than the limit of ' . round($maxBytes / 1048576) . ' MB.', $status); }
        if ($ok === false) { return array(false, 'Could not connect to ' . $host . ($cerr !== '' ? ' (' . $cerr . ')' : '') . '.', 0); }
        $code = $status;
        if (in_array($status, array(301, 302, 303, 307, 308), true) && $loc !== '') {
            if (!preg_match('#^https?://#i', $loc)) { // relative redirect
                $base = $scheme . '://' . $host . (isset($p['port']) ? ':' . $p['port'] : '');
                $loc = $loc[0] === '/' ? $base . $loc : $base . rtrim(dirname($p['path'] ?? '/'), '/') . '/' . $loc;
            }
            $url = $loc;
            continue;
        }
        if ($status === 200) { return array(true, '', 200); }
        if ($status === 404 || $status === 410) { return array(false, 'Not found there (HTTP ' . $status . ').', $status); }
        if ($status === 403 || $status === 401) { return array(false, 'The site refused the download (HTTP ' . $status . ').', $status); }
        return array(false, 'The site answered HTTP ' . $status . '.', $status);
    }
    return array(false, 'Too many redirects.', $code);
}

/** Turn the "type" text of an .arena entry (or a readme's game type list) into Echelon's game type codes */
function mapArenaModes($text) {
    $alias = array(
        'ffa' => 'ffa', 'freeforall' => 'ffa', 'dm' => 'ffa', 'deathmatch' => 'ffa',
        'tdm' => 'tdm', 'team' => 'tdm', 'teamdeathmatch' => 'tdm',
        'ts' => 'ts', 'survivor' => 'ts', 'teamsurvivor' => 'ts',
        'ftl' => 'ftl', 'followtheleader' => 'ftl', 'leader' => 'ftl',
        'cah' => 'cah', 'ch' => 'cah', 'c&h' => 'cah', 'captureandhold' => 'cah', 'capturehold' => 'cah',
        'ctf' => 'ctf', 'captureflag' => 'ctf', 'capturetheflag' => 'ctf',
        'bm' => 'bm', 'bomb' => 'bm', 'bombdefuse' => 'bm',
        'ft' => 'ft', 'freeze' => 'ft', 'freezetag' => 'ft',
        'gun' => 'gun', 'gungame' => 'gun', 'gg' => 'gun',
        'jump' => 'jump', 'jumpmode' => 'jump',
        'lms' => 'lms', 'laststanding' => 'lms', 'lastmanstanding' => 'lms',
    );
    $out = array();
    foreach (preg_split('/[\s,;\/|]+/', strtolower((string) $text)) as $tok) {
        $tok = preg_replace('/^ut[_\-]?/', '', trim($tok, " \t\"'()"));
        if ($tok === '') { continue; }
        $k = preg_replace('/[^a-z0-9&]/', '', $tok);
        if (isset($alias[$k]) && !in_array($alias[$k], $out, true)) { $out[] = $alias[$k]; }
    }
    return $out;
}

/** Entries of a .arena file: [mapname(lower) => [long, modes[]]] */
function mapArenaParse($text) {
    $res = array();
    $text = preg_replace('#//[^\n]*#', '', (string) $text);
    if (!preg_match_all('/\{([^{}]*)\}/s', $text, $blocks)) { return $res; }
    foreach ($blocks[1] as $b) {
        if (!preg_match('/\bmap\s+"([^"]{1,60})"/i', $b, $m)) { continue; }
        $long = preg_match('/\blongname\s+"([^"]{0,80})"/i', $b, $l) ? trim($l[1]) : '';
        $type = preg_match('/\btype\s+"([^"]*)"/i', $b, $t) ? $t[1] : '';
        $res[strtolower(trim($m[1]))] = array('long' => $long, 'modes' => mapArenaModes($type));
    }
    return $res;
}

/** Game types mentioned in a map's readme text ("Gametypes: CTF, TS, FFA"), if it has such a line */
function mapReadmeModes($text) {
    if (preg_match('/^[ \t\*\-]*(?:supported\s+)?(?:game[\s_\-]*(?:modes?|types?)|modes?)[ \t]*[:=\-][ \t]*(.{2,120})$/im', (string) $text, $m)) {
        return mapArenaModes($m[1]);
    }
    return array();
}

/**
 * Everything the game files say about their maps, from one pass over the .pk3 files (cached by file date and size):
 * name(lower) => [name, file, modes[], src ('arena'|'readme'|''), long]
 * Game types come from scripts/*.arena (inside the .pk3 files, and loose in <folder>/scripts), and failing that from
 * a readme line inside a map's .pk3. A map with neither is still listed, with no game types.
 *
 * $perDir (out): folder => [map name => file], the maps each game folder has.
 * $alias  (out): a .pk3 that holds exactly one map whose name is not the file's name (ut4_foo_v2.pk3 holding
 *   maps/ut4_foo.bsp): file name (lower case, without .pk3) => [map => the name inside, file]. The game knows the map
 *   by the name inside, but the file name is what people and download sites use, so both are accepted as "present".
 *   The file name is also entered in $perDir, so that folder counts as having it.
 */
function mapPk3Catalog(array $dirs, &$perDir = null, &$alias = null) {
    $perDir = array(); $alias = array(); $aliasCand = array();
    $cacheFile = rtrim(ECH_ROOT, '/\\') . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'map-index.json';
    $cache = is_file($cacheFile) ? json_decode((string) @file_get_contents($cacheFile), true) : array();
    if (!is_array($cache)) { $cache = array(); }
    $fresh = array(); $cat = array(); $arena = array();
    if (!class_exists('ZipArchive')) { return $cat; }
    @set_time_limit(180);
    foreach (mapPk3Files($dirs) as $f) {
        $m = (int) @filemtime($f); $s = (int) @filesize($f);
        if (isset($cache[$f]) && ($cache[$f]['v'] ?? 0) === 2 && $cache[$f]['m'] === $m && $cache[$f]['s'] === $s) { $e = $cache[$f]; }
        else {
            $e = array('v' => 2, 'm' => $m, 's' => $s, 'n' => array(), 'a' => array(), 'r' => array());
            $z = new ZipArchive();
            if ($z->open($f, ZipArchive::RDONLY) === true) {
                $n = min($z->numFiles, 20000);
                $texts = array();
                for ($i = 0; $i < $n; $i++) {
                    $nm = $z->getNameIndex($i);
                    if ($nm === false) { continue; }
                    if (preg_match('#^maps/([^/]+)\.bsp$#i', $nm, $mm)) { $e['n'][] = $mm[1]; }
                    elseif (preg_match('#^scripts/[^/]+\.arena$#i', $nm)) {
                        $st = $z->statIndex($i);
                        if ($st && $st['size'] > 0 && $st['size'] <= 262144) { $e['a'] = array_merge($e['a'], mapArenaParse((string) $z->getFromIndex($i))); }
                    } elseif (count($texts) < 4 && preg_match('#^(?:[^/]*readme[^/]*|maps/[^/]+|[^/]+)\.txt$#i', $nm) && !preg_match('#(shaderlist|mapcycle)#i', $nm)) {
                        $st = $z->statIndex($i);
                        if ($st && $st['size'] > 0 && $st['size'] <= 65536) { $texts[] = $i; }
                    }
                }
                if (count($e['n']) === 1 && !isset($e['a'][strtolower($e['n'][0])])) { // a readme is only trusted when the file holds one map
                    foreach ($texts as $i) {
                        $modes = mapReadmeModes((string) $z->getFromIndex($i));
                        if ($modes) { $e['r'] = $modes; break; }
                    }
                }
                $z->close();
            }
        }
        $fresh[$f] = $e;
        foreach ($e['a'] as $k => $a) { $arena[$k] = $a; } // later files override earlier ones, as the game does
        foreach ($e['n'] as $nm) {
            $k = strtolower($nm);
            $perDir[dirname($f)][$k] = $f; // which folder has which map
            if (!isset($cat[$k])) { $cat[$k] = array('name' => $nm, 'file' => $f, 'modes' => array(), 'src' => '', 'long' => '', 'r' => $e['r']); }
        }
        $base = strtolower((string) preg_replace('/\.pk3$/i', '', basename($f)));
        if (count($e['n']) === 1 && strtolower($e['n'][0]) !== $base) { $aliasCand[$base][] = array('map' => $e['n'][0], 'file' => $f); } // one per game folder that has such a file
    }
    foreach ($aliasCand as $base => $list) {
        if (isset($cat[$base])) { continue; } // a real map of that name exists: the file name is not an alias then
        foreach ($list as $a) {
            $alias[$base] = $a; // the last one wins, as the game does
            $perDir[dirname($a['file'])][$base] = $a['file'];
        }
    }
    if ($fresh !== $cache) { @file_put_contents($cacheFile, json_encode($fresh), LOCK_EX); }
    foreach ($dirs as $d) { // loose scripts/*.arena next to the game files override everything
        foreach ((array) @glob(rtrim($d, '/\\') . '/scripts/*.arena') as $af) {
            if (is_file($af) && filesize($af) <= 262144) { foreach (mapArenaParse((string) @file_get_contents($af)) as $k => $a) { $arena[$k] = $a; } }
        }
    }
    foreach ($cat as $k => &$c) {
        if (isset($arena[$k]) && $arena[$k]['modes']) { $c['modes'] = $arena[$k]['modes']; $c['src'] = 'arena'; }
        elseif ($c['r']) { $c['modes'] = $c['r']; $c['src'] = 'readme'; }
        if (isset($arena[$k]) && $arena[$k]['long'] !== '') { $c['long'] = $arena[$k]['long']; }
        unset($c['r']);
    }
    unset($c);
    ksort($cat);
    return $cat;
}

/** map name (lower case) => pk3 file, for every maps/*.bsp in the folders */
function mapPk3Index(array $dirs) {
    $map = array();
    foreach (mapPk3Catalog($dirs, $per, $alias) as $k => $c) { $map[$k] = $c['file']; }
    foreach ($alias as $k => $a) { if (!isset($map[$k])) { $map[$k] = $a['file']; } } // a file name that differs from the map inside
    return $map;
}

/** Drop the cached index (after a download) */
function mapPk3IndexForget() {
    @unlink(rtrim(ECH_ROOT, '/\\') . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'map-index.json');
}

/** Of these map names, the ones that are in none of the folders' .pk3 files */
function mapMissingFiles(array $names, array $dirs) {
    $have = mapPk3Index($dirs);
    $out = array();
    foreach ($names as $n) { if (!isset($have[strtolower($n)])) { $out[] = $n; } }
    return $out;
}

/** For each folder: the map names (of $names) that are not in its .pk3 files. [path => [names]] */
function mapMissingByFolder(array $names, array $dirs) {
    $per = array();
    mapPk3Catalog($dirs, $per);
    $out = array();
    foreach ($dirs as $d) {
        $have = $per[$d] ?? array();
        $out[$d] = array();
        foreach ($names as $n) { if (!isset($have[strtolower($n)])) { $out[$d][] = $n; } }
    }
    return $out;
}

/**
 * What is inside an existing .pk3 that should hold the map $slug?
 * state: ok (it holds the map) | other (a readable archive with other maps, not this one) | nobsp (readable, no map at all)
 *        | damaged (not a readable zip archive) | empty | notfile
 * why:   a plain sentence for the person ("it is damaged ..."), others: the map names inside, if any
 */
function mapPk3Probe($file, $slug) {
    $r = array('state' => 'damaged', 'why' => '', 'others' => array());
    if (!is_file($file)) { $r['state'] = 'notfile'; $r['why'] = 'it is not a file'; return $r; }
    if ((int) @filesize($file) === 0) { $r['state'] = 'empty'; $r['why'] = 'it is empty (0 bytes), probably from a download that stopped'; return $r; }
    $z = new ZipArchive();
    if ($z->open($file, ZipArchive::RDONLY) !== true) { $r['why'] = 'it is damaged (it cannot be read as a map file)'; return $r; }
    $n = min($z->numFiles, 20000);
    $bsps = array();
    for ($i = 0; $i < $n; $i++) {
        $nm = $z->getNameIndex($i);
        if ($nm !== false && preg_match('#^maps/([^/]+)\.bsp$#i', $nm, $m)) { $bsps[] = $m[1]; }
    }
    $z->close();
    if (in_array(strtolower($slug), array_map('strtolower', $bsps), true)) { $r['state'] = 'ok'; return $r; }
    if ($bsps) {
        $r['state'] = 'other'; $r['others'] = $bsps;
        $r['why'] = 'it does not contain ' . $slug . ' but ' . (count($bsps) === 1 ? 'a different map (' . $bsps[0] . ')' : count($bsps) . ' other maps (' . implode(', ', array_slice($bsps, 0, 4)) . (count($bsps) > 4 ? ', ...' : '') . ')');
        return $r;
    }
    $r['state'] = 'nobsp';
    $r['why'] = 'it does not contain the map (maps/' . $slug . '.bsp is missing), so it is damaged or incomplete';
    return $r;
}

/**
 * Put the downloaded file $tmp at $final. With $old (a mapPk3Probe() of the file that is there) the old file is
 * replaced: the new one is written next to it first and moved into place, so a failure leaves the old file as it was.
 * An old file that held other maps is kept as <name>.pk3.bak. Returns '' or a sentence saying why not.
 */
function mapPk3Place($tmp, $final, $old = null) {
    if ($old === null) {
        return @copy($tmp, $final) ? '' : 'the file could not be saved - check the permissions of that folder';
    }
    $new = $final . '.new';
    if (!@copy($tmp, $new)) { @unlink($new); return 'the new file could not be written - check the permissions of that folder'; }
    if (!empty($old['others'])) {
        @unlink($final . '.bak');
        if (!@rename($final, $final . '.bak')) { @unlink($new); return 'the old file could not be moved aside - is the game server using it? Stop the server or close the game and try again'; }
        if (!@rename($new, $final)) { @rename($final . '.bak', $final); @unlink($new); return 'the new file could not be put in place'; }
        return '';
    }
    if (!@rename($new, $final)) { // Windows will not replace a file that a running game server has open
        @unlink($new);
        return 'the old file could not be replaced - is the game server using it? Stop the server or close the game and try again';
    }
    return '';
}

/**
 * Download one map from the configured sources and save it into every game folder that does not have it yet
 * (or only into the folders in $only). It is fetched once and copied. A folder the web server cannot write to is
 * skipped with a reason.
 *
 * A folder that already has a file of that name which does not hold the map (damaged, cut short, wrong content) is
 * not touched unless $overwrite is true: it is listed in "exists" so the person can be asked. With $overwrite the old
 * file is replaced (see mapPk3Place).
 *
 * The map name may be the .pk3 file name rather than the name inside the file: a download that holds exactly one map
 * is accepted whatever that map is called ("inside"). A blacklisted map is refused, also when it is inside the file.
 *
 * Returns [ok, error, file, dir (first folder), dirs (all folders saved), failed => [[folder, why]...],
 *          exists => [[i (folder number), dir, file, why, others]...], blacklisted?, inside?, tried => [[host, result]...]]
 */
function mapDownload($name, array $dirs, $only = null, $overwrite = false) {
    $res = array('ok' => false, 'error' => '', 'tried' => array(), 'dirs' => array(), 'failed' => array(), 'exists' => array());
    $slug = strtolower((string) $name);
    if (!preg_match('/^[a-z0-9_\-]{1,50}$/', $slug)) { $res['error'] = 'This map name cannot be downloaded (only letters, numbers, _ and - are allowed).'; return $res; }
    if (mapBlacklisted($slug) !== null) { $res['blacklisted'] = true; $res['error'] = $slug . ': ' . MAP_BLACKLIST_TEXT; return $res; }
    $sources = mapDlSources();
    if (!$sources) { $res['error'] = 'No download site is set up. Add one under Settings > Maps & World Map > Map downloads.'; return $res; }
    if (!class_exists('ZipArchive')) { $res['error'] = 'The PHP zip extension is not installed (install php-zip), so the download cannot be checked.'; return $res; }
    if (!$dirs) { $res['error'] = 'No game folder is set. Add one under Settings > Maps & World Map.'; return $res; }

    // which folders get the map
    $per = array();
    mapPk3Catalog($dirs, $per);
    $targets = array(); $replace = array();
    foreach ($dirs as $i => $d) {
        if (is_array($only) && !in_array($d, $only, true)) { continue; }
        if (isset($per[$d][$slug])) { continue; } // that folder has it
        if (!@is_writable($d)) { $res['failed'][] = array($d, 'the web server (' . mapcycleWebUser() . ') may not write there'); continue; }
        $there = $d . DIRECTORY_SEPARATOR . $slug . '.pk3';
        if (file_exists($there)) {
            $probe = mapPk3Probe($there, $slug);
            if ($probe['state'] === 'ok') { continue; } // it is fine after all (the list of files was out of date)
            if ($probe['state'] === 'notfile') { $res['failed'][] = array($d, $slug . '.pk3 is a folder, not a file - remove or rename it'); continue; }
            if (!$overwrite) { $res['exists'][] = array('i' => $i, 'dir' => $d, 'file' => $slug . '.pk3', 'why' => $probe['why'], 'others' => $probe['others']); continue; }
            $replace[$d] = $probe;
        }
        $targets[] = $d;
    }
    if (!$targets) {
        if ($res['exists']) {
            $res['needs_overwrite'] = true;
            $res['error'] = $slug . '.pk3 is already in ' . (count($res['exists']) === 1 ? $res['exists'][0]['dir'] : count($res['exists']) . ' folders') . ', but ' . $res['exists'][0]['why'] . '. It can be replaced with a fresh download.';
        } else {
            $res['error'] = $res['failed'] ? $slug . ' could not be saved: ' . implode('; ', array_map(function ($f) { return $f[0] . ' - ' . $f[1]; }, $res['failed'])) . '.'
                : $slug . ' is already in ' . (is_array($only) && count($only) !== count($dirs) ? 'the chosen folders.' : 'every game folder.');
        }
        return $res;
    }

    $max = mapDlMaxBytes();
    foreach ($sources as $src) {
        $url = str_replace('{map}', rawurlencode($slug), $src);
        $host = (string) parse_url($url, PHP_URL_HOST);
        $tmp = tempnam(sys_get_temp_dir(), 'mapdl');
        list($ok, $msg) = mapDlFetch($url, $tmp, $max);
        $inside = '';
        if ($ok) {
            $size = (int) @filesize($tmp);
            $z = new ZipArchive();
            if ($size < 1024 || $z->open($tmp, ZipArchive::RDONLY) !== true) { $ok = false; $msg = 'That is not a map file (not a zip archive).'; }
            else {
                $bsps = array();
                $n = min($z->numFiles, 20000);
                for ($i = 0; $i < $n; $i++) {
                    $nm = $z->getNameIndex($i);
                    if ($nm !== false && preg_match('#^maps/([^/]+)\.bsp$#i', $nm, $m)) { $bsps[] = $m[1]; }
                }
                $z->close();
                $low = array_map('strtolower', $bsps);
                if (in_array($slug, $low, true)) { /* the map is inside under its own name */ }
                elseif (count($bsps) === 1) { $inside = $bsps[0]; } // the file name is not the map's name: fine, it holds one map
                else { $ok = false; $msg = 'The file does not contain the map ' . $slug . ($bsps ? ' (it holds ' . count($bsps) . ' other maps).' : '.'); }
                if ($ok) {
                    $bad = mapBlacklistedAmong($bsps);
                    if ($bad) { $ok = false; $res['blacklisted'] = true; $res['bad'] = array_slice($bad, 0, 3); $msg = 'The file contains ' . implode(', ', array_slice($bad, 0, 3)) . ': ' . MAP_BLACKLIST_TEXT; }
                }
            }
        }
        if ($ok) {
            $first = '';
            $res['backups'] = array();
            foreach ($targets as $d) {
                $final = $d . DIRECTORY_SEPARATOR . $slug . '.pk3';
                $why = mapPk3Place($tmp, $final, $replace[$d] ?? null);
                if ($why !== '') { $res['failed'][] = array($d, $why); continue; }
                @chmod($final, 0644);
                $res['dirs'][] = $d;
                if (!empty($replace[$d]['others'])) { $res['backups'][] = $final . '.bak'; }
                if ($first === '') { $first = $final; }
            }
            @unlink($tmp);
            mapPk3IndexForget();
            $res['tried'][] = array($host, $res['dirs'] ? 'ok' : 'could not save');
            if (!$res['dirs']) { $res['error'] = 'Could not save ' . $slug . ' into any folder: ' . implode('; ', array_map(function ($f) { return $f[0] . ' - ' . $f[1]; }, $res['failed'])) . '.'; return $res; }
            $res['ok'] = true; $res['file'] = basename($first); $res['dir'] = $res['dirs'][0]; $res['size'] = $size; $res['host'] = $host;
            if ($inside !== '') { $res['inside'] = $inside; }
            $res['replaced'] = array_keys($replace);
            // use the picture inside it for the map tile, if the map has none
            $res['saved'] = mapPk3Extract($first, array(mapSlug($inside !== '' ? $inside : $name) => $name), false)['saved'];
            return $res;
        }
        @unlink($tmp);
        $res['tried'][] = array($host, $msg);
        if (!empty($res['blacklisted'])) { break; } // another site would send the same map
    }
    $why = array();
    foreach ($res['tried'] as $t) { $why[] = $t[0] . ': ' . $t[1]; }
    $res['error'] = $slug . ' could not be downloaded. ' . implode(' ', $why);
    return $res;
}
