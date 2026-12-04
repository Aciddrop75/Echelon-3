<?php
/**
 * Echelon 3 - one place that sends all e-mail (password reset, registration keys, test mail, installer).
 *
 * How mail is sent is decided by $email_config in inc/config.php:
 *   - smtp_host filled in  -> sent straight to that SMTP server (port 25/587 with STARTTLS, or 465 with SSL)
 *   - smtp_host empty      -> sent with PHP's mail(), which needs a working sendmail/Postfix on this server
 *   - email_enable = false -> nothing is sent
 * Every function here returns a plain, readable error instead of failing silently.
 */
if (!defined('ECH_MAIL_LOADED')) {
    define('ECH_MAIL_LOADED', true);
}

/** Settings that still hold the values from the sample file (so nobody has filled them in yet). */
function echMailIsSample(array $c): bool
{
    $hay = strtolower(($c['board_email'] ?? '') . '|' . ($c['smtp_username'] ?? '') . '|' . ($c['smtp_password'] ?? ''));
    return str_contains($hay, 'something@mail.com') || str_contains($hay, '|username|')
        || str_contains($hay, 'email_password') || str_contains($hay, 'email@address.com');
}

/** The mail settings with every missing value filled in. */
function echMailConfig(): array
{
    global $email_config;
    $host = preg_replace('/^www\./i', '', (string) ($_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost'));
    $host = preg_replace('/[^A-Za-z0-9.\-]/', '', $host) ?: 'localhost';

    $c = array_merge([
        'server_name'            => $host,
        'userid'                 => 0,
        'username'               => 'Echelon',
        'userip'                 => (string) ($_SERVER['SERVER_ADDR'] ?? ''),
        'board_email'            => '',               // the From / return-path address
        'board_contact_name'     => '',
        'email_enable'           => true,
        'smtp_delivery'          => true,
        'smtp_host'              => '',               // empty = use PHP mail()
        'smtp_port'              => '587',
        'smtp_secure'            => '',               // '' = auto (465 = ssl, otherwise STARTTLS if offered), 'ssl' or 'tls'
        'smtp_username'          => '',
        'smtp_password'          => '',
        'smtp_auth_method'       => 'LOGIN',
        'smtp_verify_peer'       => true,
        'smtp_verify_peer_name'  => true,
        'smtp_allow_self_signed' => false,
        'host_ip'                => '',
        'admin_email'            => '',
    ], is_array($email_config ?? null) ? $email_config : []);

    if (trim((string) $c['board_email']) === '' || echMailIsSample($c)) {
        $c['board_email'] = trim((string) $c['board_email']);
        if ($c['board_email'] === '' || stripos($c['board_email'], 'something@mail.com') !== false) {
            $c['board_email'] = 'echelon@' . $host;   // sensible sender when none was configured
        }
    }
    if (trim((string) $c['board_contact_name']) === '' || stripos((string) $c['board_contact_name'], 'something@mail.com') !== false) {
        $c['board_contact_name'] = 'Echelon';
    }
    if ($c['smtp_secure'] === '' && (string) $c['smtp_port'] === '465') {
        $c['smtp_secure'] = 'ssl';
    }
    return $c;
}

/** One line telling the admin how mail will be sent right now (shown next to the Email Test button). */
function echMailMode(): string
{
    $c = echMailConfig();
    if (!filter_var($c['email_enable'], FILTER_VALIDATE_BOOLEAN)) {
        return 'Email is switched off (email_enable is false in inc/config.php).';
    }
    if (trim((string) $c['smtp_host']) === '') {
        return 'Sending with PHP mail() from ' . $c['board_email'] . ' - this server needs a working mail program (sendmail/Postfix). To use an SMTP server instead, set smtp_host in inc/config.php.';
    }
    if (echMailIsSample($c)) {
        return 'The SMTP settings in inc/config.php are still the sample values - edit them first.';
    }
    $sec = $c['smtp_secure'] === 'ssl' ? 'SSL' : 'STARTTLS if the server offers it';
    return 'Sending through SMTP server ' . $c['smtp_host'] . ':' . $c['smtp_port'] . ' (' . $sec . ') as ' . ($c['smtp_username'] !== '' ? $c['smtp_username'] : 'no login') . ', From: ' . $c['board_email'] . '.';
}

/** Absolute address of an Echelon page, e.g. echUrl('register.php?key=...'). Uses https when the site is served over it. */
function echUrl(string $page = ''): string
{
    // A fixed address can be set in inc/config.php (define('ECH_BASE_URL', 'https://echelon.example.com/echelon/');). Then links in
    // e-mails never depend on the Host header of the request, which a visitor can write himself.
    if (defined('ECH_BASE_URL') && ECH_BASE_URL !== '') {
        return rtrim((string) ECH_BASE_URL, '/') . '/' . $page;
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host);
    $path = defined('PATH') ? PATH : '/';
    return ($https ? 'https://' : 'http://') . $host . $path . $page;
}

/**
 * Send one HTML e-mail.
 *
 * @param string      $to      recipient address
 * @param string      $subject subject line
 * @param string      $html    full HTML body
 * @param string|null $error   gets a short, readable reason when sending fails
 * @return bool true only when the mail was handed to the mail server / mail program
 */
function echSendMail(string $to, string $subject, string $html, ?string &$error = null): bool
{
    $ok = echSendMailRaw($to, $subject, $html, $error);
    if (!$ok && function_exists('echLog') && defined('ECH_LOG')) {
        echLog('email', 'Mail to ' . $to . ' (' . $subject . ') not sent: ' . $error);
    }
    return $ok;
}

function echSendMailRaw(string $to, string $subject, string $html, ?string &$error = null): bool
{
    $error = null;
    $to = trim($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to)) {
        $error = 'The recipient address is not valid.';
        return false;
    }
    $subject = str_replace(["\r", "\n"], ' ', $subject);
    $c = echMailConfig();

    if (!filter_var($c['email_enable'], FILTER_VALIDATE_BOOLEAN)) {
        $error = 'Email is switched off (email_enable is false in inc/config.php).';
        return false;
    }

    // ---- PHP mail() --------------------------------------------------------------------------
    if (trim((string) $c['smtp_host']) === '') {
        $headers  = 'From: ' . $c['board_email'] . "\r\n";
        $headers .= 'Reply-To: ' . ($c['admin_email'] !== '' && filter_var($c['admin_email'], FILTER_VALIDATE_EMAIL) ? $c['admin_email'] : $c['board_email']) . "\r\n";
        $headers .= "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n";
        $subj = function_exists('mb_encode_mimeheader') ? mb_encode_mimeheader($subject, 'UTF-8') : $subject;
        $extra = (DIRECTORY_SEPARATOR === '/' && filter_var($c['board_email'], FILTER_VALIDATE_EMAIL)) ? '-f' . escapeshellarg($c['board_email']) : '';
        $ok = $extra !== '' ? @mail($to, $subj, $html, $headers, $extra) : @mail($to, $subj, $html, $headers);
        if (!$ok) {
            $last = error_get_last();
            $error = 'PHP mail() could not hand the message to a mail program'
                . (!empty($last['message']) && stripos($last['message'], 'mail') !== false ? ' (' . preg_replace('/^mail\(\):\s*/i', '', $last['message']) . ')' : '')
                . '. Install/start a mail program on this server, or set the smtp_* values in inc/config.php to use an SMTP server.';
        }
        return $ok;
    }

    // ---- SMTP ----------------------------------------------------------------------------------
    if (echMailIsSample($c)) {
        $error = 'The SMTP settings in inc/config.php are still the sample values - fill in your real mail server, login and From address.';
        return false;
    }
    if (!function_exists('smtpmail')) {
        require_once __DIR__ . '/functions_messenger.php';
    }
    $mgr = new messenger();
    $mgr->setconfigvalues($c);
    $mgr->to($to);
    $mgr->from($c['board_email']);
    $mgr->replyto($c['admin_email'] !== '' && filter_var($c['admin_email'], FILTER_VALIDATE_EMAIL) ? $c['admin_email'] : $c['board_email']);
    $mgr->subject($subject);
    $mgr->msg($html);
    $mgr->anti_abuse_headers();
    try {
        $ok = $mgr->send();
    } catch (Throwable $e) {
        $ok = false;
        $mgr->last_error = $e->getMessage();
    }
    if (!$ok) {
        $error = $mgr->last_error !== '' ? $mgr->last_error : 'The mail server did not accept the message.';
    }
    return $ok;
}

/** Turn an SMTP error (which can contain HTML and a protocol log) into one short plain line with a hint. */
function echMailShortError(string $err): string
{
    $err = preg_replace('#<h1>Backtrace</h1>.*$#s', '', $err);
    $err = trim(html_entity_decode(strip_tags((string) $err), ENT_QUOTES, 'UTF-8'));
    $err = preg_replace('/\s+/', ' ', $err);
    if ($err === '') {
        return 'The mail server did not accept the message.';
    }
    if (preg_match('/Response:\s*(\d{3})\s*(.*)$/', $err, $m)) {
        $hints = [
            '535' => 'The mail server rejected the user name or password (smtp_username / smtp_password).',
            '534' => 'The mail server does not accept this login method - try smtp_auth_method PLAIN or LOGIN.',
            '530' => 'The mail server requires a secure connection or a login first (check smtp_port, smtp_username and smtp_password).',
            '554' => 'The mail server refused the message (relay not allowed, or the From/To address was rejected).',
            '553' => 'The mail server refused the From address - board_email must be a mailbox you are allowed to send from.',
            '550' => 'The mail server refused an address - check board_email and the recipient.',
            '501' => 'The mail server did not understand an address - check board_email.',
        ];
        $detail = trim($m[1] . ' ' . $m[2]);
        return ($hints[$m[1]] ?? 'The mail server answered with an error.') . ' (Server said: ' . $detail . ')';
    }
    return $err;
}
