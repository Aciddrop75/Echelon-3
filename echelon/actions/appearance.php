<?php
$auth_name = 'login';
require '../inc.php';

// a picture bigger than post_max_size arrives as an empty request: say so instead of "session expired"
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    sendBack('That upload is larger than the server allows (post_max_size in php.ini). Use a smaller picture.');
}

csrfCheck();

$t = (string) filter_input(INPUT_POST, 't');
$themes = echThemes();
$is_admin = $mem->reqLevel('manage_settings');

/** Settings rows are saved with the same helper the other settings pages use. */
function apSave($dbl, $name, $value) {
    $dbl->saveSetting($name, $value);
}

switch ($t) {

    case 'me': // my own theme ("" = follow the site default)
        $skin = trim((string) filter_input(INPUT_POST, 'skin'));
        if ($skin !== '') {
            $skin = echThemeSlug($skin);
            if ($skin === '' || !isset($themes[$skin])) {
                sendBack('That theme does not exist (any more).');
            }
        }
        apSave($dbl, 'skin_u' . (int) $mem->id, $skin);
        if ($skin === '') {
            sendGood('You are now using the site default theme.');
        }
        sendGood('Theme changed to ' . echClean($themes[$skin]['name']) . '.');
        break;

    case 'default': // the site default
        if (!$is_admin) {
            echLog('hack', 'Appearance: site default without permission');
            sendBack('You do not have permission to change the site default theme.');
        }
        $skin = echThemeSlug((string) filter_input(INPUT_POST, 'skin'));
        if ($skin === '' || !isset($themes[$skin])) {
            sendBack('That theme does not exist (any more).');
        }
        apSave($dbl, 'theme_default', $skin);
        echLog('appearance', 'Site default theme set to ' . $skin);
        sendGood(echClean($themes[$skin]['name']) . ' is now the site default theme.');
        break;

    case 'custom': // save the custom theme
        if (!$is_admin) {
            echLog('hack', 'Appearance: custom theme without permission');
            sendBack('You do not have permission to change the custom theme.');
        }
        $raw = array('name' => 'Custom', 'radius' => filter_input(INPUT_POST, 'radius'), 'font' => (string) filter_input(INPUT_POST, 'font'));
        $labels = echThemeColorKeys();
        foreach (array('l' => 'light', 'd' => 'dark') as $short => $mode) {
            $raw[$mode] = array();
            foreach ($labels as $k => $label) {
                $hex = echThemeHex((string) filter_input(INPUT_POST, $short . '_' . $k), null);
                if ($hex === null) {
                    sendBack('The ' . $mode . ' &ldquo;' . echClean($label) . '&rdquo; colour is not a valid colour. Use a value like #1971c2.');
                }
                $raw[$mode][$k] = $hex;
            }
        }
        $clean = echThemeClean($raw, ECH_THEME_CUSTOM);
        $value = echThemeCustomEncode($clean);
        if (strlen($value) > 250) { // can not happen with 10 colours, but the column is 255 characters
            sendBack('The custom theme could not be saved (too long).');
        }
        apSave($dbl, 'theme_custom', $value);
        echLog('appearance', 'Custom theme saved');
        sendGood('Your custom theme is saved. Choose &ldquo;Custom&rdquo; in the list to use it.');
        break;

    case 'custom-delete':
        if (!$is_admin) {
            echLog('hack', 'Appearance: custom theme delete without permission');
            sendBack('You do not have permission to change the custom theme.');
        }
        apSave($dbl, 'theme_custom', '');
        if (echThemeSlug($config['cosmos']['theme_default'] ?? '') === ECH_THEME_CUSTOM) {
            apSave($dbl, 'theme_default', '');
        }
        echLog('appearance', 'Custom theme deleted');
        sendGood('The custom theme was deleted.');
        break;

    case 'logo': // upload / replace the site logo, and its "hide the Echelon text" option
        if (!$is_admin) {
            echLog('hack', 'Appearance: logo without permission');
            sendBack('You do not have permission to change the logo.');
        }
        $only = filter_input(INPUT_POST, 'logo_only') ? '1' : '';
        $f = $_FILES['logo'] ?? null;
        $has_file = is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$has_file) {
            if (!echLogoCustom()) {
                sendBack('Choose a picture to upload first.');
            }
            apSave($dbl, 'site_logo_only', $only);
            sendGood('Logo option saved.');
        }
        if (!is_array($f) || !is_string($f['tmp_name'] ?? null) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $msgs = array(
                UPLOAD_ERR_INI_SIZE => 'The picture is larger than the server allows (upload_max_filesize in php.ini).',
                UPLOAD_ERR_FORM_SIZE => 'The picture is too large.',
                UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please try again.',
                UPLOAD_ERR_NO_TMP_DIR => 'The server has no temporary folder for uploads.',
                UPLOAD_ERR_CANT_WRITE => 'The server could not store the upload.',
            );
            sendBack($msgs[$f['error'] ?? 0] ?? 'The upload failed.');
        }
        list($ok, $msg) = echLogoSave($f['tmp_name']);
        if (!$ok) {
            sendBack(echClean($msg));
        }
        apSave($dbl, 'site_logo', (string) time());
        apSave($dbl, 'site_logo_only', $only);
        echLog('appearance', 'Site logo uploaded');
        sendGood('Your logo is in place. It shows in the menu and on the sign-in page.');
        break;

    case 'logo-delete':
        if (!$is_admin) {
            echLog('hack', 'Appearance: logo delete without permission');
            sendBack('You do not have permission to change the logo.');
        }
        apSave($dbl, 'site_logo', '');   // first: from now on the logo is not used, even if the file cannot be deleted
        apSave($dbl, 'site_logo_only', '');
        if (!echLogoRemoveFile()) {
            sendBack('Your logo is switched off, but the file images/custom/logo.png could not be deleted (permissions). You can delete it by hand.');
        }
        echLog('appearance', 'Site logo removed');
        sendGood('Your logo was removed. The theme&rsquo;s own logo, or the Echelon logo, is back.');
        break;

    default:
        sendBack('Unknown request.');
}
