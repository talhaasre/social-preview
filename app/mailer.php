<?php
// app/mailer.php
// A small SMTP client (no Composer needed on shared hosting).
//
// Mail goes out through the mailbox's own SMTP server with a login
// (smtp_* settings in private/config.php), so receiving servers see it come
// from the mail provider that SPF and DKIM vouch for. PHP's mail() is never
// used: on shared hosting it sends from the web server and often fails
// DMARC or lands in spam.



class SmtpError extends RuntimeException
{
    /** True when the server refused the recipient for good (5xx on RCPT/DATA). */
    public $permanent = false;
    /** True when the server says we are sending too fast (stop this batch). */
    public $rateLimited = false;
    public $smtpCode = 0;
}

/** True when SMTP settings are filled in. */
function mailer_configured()
{
    $c = sp_config();
    return trim((string) $c['smtp_host']) !== '' && trim((string) $c['smtp_user']) !== ''
        && (string) $c['smtp_pass'] !== '' && filter_var(mailer_from_address(), FILTER_VALIDATE_EMAIL);
}

function mailer_from_address()
{
    $c = sp_config();
    return trim((string) ($c['mail_from'] !== '' ? $c['mail_from'] : $c['smtp_user']));
}

class SmtpMailer
{
    private $sock = null;
    private $host;
    private $port;
    private $secure;
    private $user;
    private $pass;
    private $timeout = 25;

    public function __construct(array $config)
    {
        $this->host = trim((string) $config['smtp_host']);
        $this->port = (int) $config['smtp_port'];
        $this->secure = strtolower((string) $config['smtp_secure']);
        $this->user = (string) $config['smtp_user'];
        $this->pass = (string) $config['smtp_pass'];
    }

    public function __destruct()
    {
        $this->close();
    }

    private function connect()
    {
        if ($this->sock) {
            return;
        }
        $context = stream_context_create(['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $this->host,
            'SNI_enabled' => true,
        ]]);
        $remote = ($this->secure === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client($remote, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $context);
        if (!$sock) {
            throw new SmtpError('Cannot connect to ' . $this->host . ':' . $this->port . ' (' . $errstr . ')');
        }
        stream_set_timeout($sock, $this->timeout);
        $this->sock = $sock;

        $this->expect([220]);
        $ehloHost = $this->ehloName();
        $this->command('EHLO ' . $ehloHost, [250]);

        if ($this->secure === 'tls') {
            $this->command('STARTTLS', [220]);
            $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                $method |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            }
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $method |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }
            if (!@stream_socket_enable_crypto($this->sock, true, $method)) {
                throw new SmtpError('STARTTLS failed with ' . $this->host);
            }
            $this->command('EHLO ' . $ehloHost, [250]);
        }

        $this->command('AUTH LOGIN', [334]);
        $this->command(base64_encode($this->user), [334], true);
        $this->command(base64_encode($this->pass), [235], true);
    }

    private function ehloName()
    {
        $domain = substr(strrchr(mailer_from_address(), '@') ?: '@localhost', 1);
        return preg_replace('/[^A-Za-z0-9.\-]/', '', $domain) ?: 'localhost';
    }

    public function close()
    {
        if ($this->sock) {
            @fwrite($this->sock, "QUIT\r\n");
            @fclose($this->sock);
            $this->sock = null;
        }
    }

    /**
     * Send one message. $headers is the full header block (without the
     * envelope); $body is the encoded MIME body. Throws SmtpError.
     */
    public function send($from, $to, $headers, $body)
    {
        $this->connect();
        try {
            $this->command('MAIL FROM:<' . $from . '>', [250]);
            $this->command('RCPT TO:<' . $to . '>', [250, 251]);
            $this->command('DATA', [354]);
            $data = str_replace(["\r\n", "\r"], "\n", $headers . "\n\n" . $body);
            $data = str_replace("\n", "\r\n", $data);
            // Dot-stuffing: a line starting with "." gets a second one.
            $data = preg_replace('/^\./m', '..', $data);
            $this->write($data . "\r\n.\r\n");
            $this->expect([250]);
        } catch (SmtpError $e) {
            // Leave the connection usable for the next recipient.
            if ($this->sock) {
                try {
                    $this->command('RSET', [250]);
                } catch (SmtpError $ignored) {
                    $this->close();
                }
            }
            throw $e;
        }
    }

    private function write($line)
    {
        if (@fwrite($this->sock, $line) === false) {
            $this->close();
            throw new SmtpError('Lost the connection to the mail server.');
        }
    }

    private function command($line, array $okCodes, $secret = false)
    {
        $this->write($line . "\r\n");
        return $this->expect($okCodes, $secret ? '(credentials)' : $line);
    }

    private function expect(array $okCodes, $what = 'greeting')
    {
        $response = '';
        while (true) {
            $line = @fgets($this->sock, 1024);
            if ($line === false) {
                $this->close();
                throw new SmtpError('The mail server did not answer (' . $what . ').');
            }
            $response .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $okCodes, true)) {
            $verb = strtoupper(strtok($what, ' :'));
            $err = new SmtpError(trim(preg_replace('/\s+/', ' ', $response)) . ' [' . $verb . ']');
            $err->smtpCode = $code;
            $text = strtolower($response);
            $err->rateLimited = ($code === 421 || $code === 451 || $code === 452 || $code === 450)
                && preg_match('/rate|limit|too many|quota|exceed|try again later/', $text);
            if (!$err->rateLimited && preg_match('/(sending|daily|hourly) (limit|quota)|limit exceeded|quota exceeded/', $text)) {
                $err->rateLimited = true;
            }
            // A 5xx on the recipient or the message means this address will
            // not work (unknown user, mailbox disabled, rejected). Auth or
            // sender errors are our problem, not the recipient's.
            $err->permanent = $code >= 500 && in_array($verb, ['RCPT', 'DATA'], true) && !$err->rateLimited;
            if ($verb === '(CREDENTIALS)' || $verb === 'AUTH') {
                $err = new SmtpError('The mail server refused the login. Check smtp_user and smtp_pass in private/config.php. (' . trim($response) . ')');
            }
            throw $err;
        }
        return $response;
    }
}

/** Encode a header value (subject, display name) as UTF-8 when needed. */
function mail_encode_header($text)
{
    $text = str_replace(["\r", "\n"], ' ', (string) $text);
    if (preg_match('/[^\x20-\x7E]/', $text)) {
        return '=?UTF-8?B?' . base64_encode($text) . '?=';
    }
    return $text;
}

/** "Name" <address> with the name safely quoted or encoded. */
function mail_format_address($email, $name = '')
{
    $email = str_replace(["\r", "\n", '<', '>'], '', (string) $email);
    if ($name === '') {
        return '<' . $email . '>';
    }
    if (preg_match('/[^\x20-\x7E]/', $name)) {
        return mail_encode_header($name) . ' <' . $email . '>';
    }
    return '"' . addcslashes(str_replace(["\r", "\n"], ' ', $name), '"\\') . '" <' . $email . '>';
}

/**
 * Build a multipart/alternative message (plain text + HTML).
 * Returns [headers, body]. $extraHeaders is name => value.
 */
function mail_build_message($to, $subject, $html, $text, array $extraHeaders = [])
{
    $c = sp_config();
    $from = mailer_from_address();
    $domain = substr(strrchr($from, '@'), 1);
    $boundary = 'b' . bin2hex(random_bytes(12));

    $headers = [
        'Date' => date('r'),
        'From' => mail_format_address($from, (string) $c['mail_from_name']),
        'To' => mail_format_address($to),
        'Subject' => mail_encode_header($subject),
        'Message-ID' => '<' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
        'MIME-Version' => '1.0',
        'Content-Type' => 'multipart/alternative; boundary="' . $boundary . '"',
    ];
    $replyTo = trim((string) $c['mail_reply_to']);
    if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $headers['Reply-To'] = mail_format_address($replyTo);
    }
    foreach ($extraHeaders as $k => $v) {
        $headers[$k] = str_replace(["\r", "\n"], ' ', (string) $v);
    }

    $head = '';
    foreach ($headers as $k => $v) {
        $head .= $k . ': ' . $v . "\n";
    }

    $body = "This is a multi-part message in MIME format.\n\n"
        . '--' . $boundary . "\n"
        . "Content-Type: text/plain; charset=UTF-8\n"
        . "Content-Transfer-Encoding: base64\n\n"
        . rtrim(chunk_split(base64_encode($text), 76, "\n")) . "\n\n"
        . '--' . $boundary . "\n"
        . "Content-Type: text/html; charset=UTF-8\n"
        . "Content-Transfer-Encoding: base64\n\n"
        . rtrim(chunk_split(base64_encode($html), 76, "\n")) . "\n\n"
        . '--' . $boundary . "--\n";

    return [rtrim($head, "\n"), $body];
}
