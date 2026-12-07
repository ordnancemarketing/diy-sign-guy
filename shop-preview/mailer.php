<?php
// Mail helpers copied from send-lead.php (SMTP via ../private/smtp-config.php, falls back to mail()).
declare(strict_types=1);
const FROM = 'leads@diysignguy.com';
function smtp_config(): ?array {
    $path = dirname(__DIR__, 2) . '/private/smtp-config.php';
    if (!is_file($path) || !is_readable($path)) return null;
    $c = @include $path;
    if (!is_array($c) || empty($c['host']) || empty($c['user']) || empty($c['pass'])) return null;
    $c['port'] = (int)($c['port'] ?? 465);
    return $c;
}
function smtp_send(array $c, string $to, string $subject, string $body, string $headers): bool {
    $fp = @stream_socket_client('ssl://' . $c['host'] . ':' . $c['port'], $en, $es, 15);
    if (!$fp) return false;
    stream_set_timeout($fp, 20);
    $read = function () use ($fp): string {
        $out = '';
        while (($line = fgets($fp, 1024)) !== false) { $out .= $line; if (isset($line[3]) && $line[3] === ' ') break; }
        return $out;
    };
    $cmd = function (string $line, string $expect) use ($fp, $read): bool {
        fwrite($fp, $line . "\r\n");
        return strncmp($read(), $expect, strlen($expect)) === 0;
    };
    $ok = strncmp($read(), '220', 3) === 0
        && $cmd('EHLO diysignguy.com', '250')
        && $cmd('AUTH LOGIN', '334')
        && $cmd(base64_encode($c['user']), '334')
        && $cmd(base64_encode($c['pass']), '235')
        && $cmd('MAIL FROM:<' . $c['user'] . '>', '250')
        && $cmd('RCPT TO:<' . $to . '>', '250')
        && $cmd('DATA', '354');
    if ($ok) {
        $domain = substr((string)strrchr($c['user'], '@'), 1);
        $msg = 'Date: ' . date('r') . "\r\n"
             . 'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . ">\r\n"
             . 'To: ' . $to . "\r\n"
             . 'Subject: ' . $subject . "\r\n"
             . $headers . "\r\n\r\n" . $body;
        $msg = preg_replace('/\r\n|\r|\n/', "\r\n", $msg);
        $msg = preg_replace('/^\./m', '..', $msg);
        fwrite($fp, $msg . "\r\n");
        $ok = $cmd('.', '250');
    }
    @fwrite($fp, "QUIT\r\n");
    @fclose($fp);
    return $ok;
}
// $fromName is the display name; the address is the SMTP mailbox when SMTP is used, else FROM.
function send_mail(string $to, string $subject, string $body, string $fromName, string $extraHeaders): bool {
    $c = smtp_config();
    if ($c !== null) {
        $h = 'From: ' . $fromName . ' <' . $c['user'] . ">\r\n" . $extraHeaders;
        if (smtp_send($c, $to, $subject, $body, $h)) return true;
    }
    return mail($to, $subject, $body, 'From: ' . $fromName . ' <' . FROM . ">\r\n" . $extraHeaders, '-f' . FROM);
}
