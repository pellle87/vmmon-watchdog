<?php
// Minimal SMTP client: STARTTLS or implicit TLS, AUTH PLAIN/LOGIN, one message.

function smtp_send($cfg, $to, $subject, $text)
{
    $host = $cfg['host'];
    $port = (int)$cfg['port'];
    $sec = $cfg['security'];
    if ($sec === 'starttls') {
        $sec = 'tls';
    }
    $remote = ($sec === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx = stream_context_create(['ssl' => ['verify_peer' => $cfg['verify'], 'verify_peer_name' => $cfg['verify']]]);
    $fp = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return 'SMTP connect failed: ' . $errstr;
    }
    stream_set_timeout($fp, 15);

    $read = function () use ($fp) {
        $all = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $all .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $all;
    };
    $cmd = function ($line, $expect) use ($fp, $read) {
        fwrite($fp, $line . "\r\n");
        $r = $read();
        return strpos($r, (string)$expect) === 0 ? null : trim($r);
    };

    $greet = $read();
    if (strpos($greet, '220') !== 0) {
        return 'SMTP greeting: ' . trim($greet);
    }
    $me = gethostname() ?: 'watchdog';
    if ($e = $cmd('EHLO ' . $me, 250)) {
        return 'EHLO: ' . $e;
    }
    if ($sec === 'tls') {
        if ($e = $cmd('STARTTLS', 220)) {
            return 'STARTTLS: ' . $e;
        }
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            return 'STARTTLS handshake failed';
        }
        if ($e = $cmd('EHLO ' . $me, 250)) {
            return 'EHLO: ' . $e;
        }
    }
    if ($cfg['user'] !== '') {
        if ($e = $cmd('AUTH PLAIN ' . base64_encode("\0" . $cfg['user'] . "\0" . $cfg['pass']), 235)) {
            return 'AUTH: ' . $e;
        }
    }
    if ($e = $cmd('MAIL FROM:<' . $cfg['from'] . '>', 250)) {
        return 'MAIL FROM: ' . $e;
    }
    foreach ($to as $rcpt) {
        if ($e = $cmd('RCPT TO:<' . $rcpt . '>', 250)) {
            return 'RCPT TO ' . $rcpt . ': ' . $e;
        }
    }
    if ($e = $cmd('DATA', 354)) {
        return 'DATA: ' . $e;
    }
    $headers = [
        'From: ' . (($cfg['from_name'] ?? '') !== '' ? '=?UTF-8?B?' . base64_encode($cfg['from_name']) . '?= <' . $cfg['from'] . '>' : $cfg['from']),
        'To: ' . implode(', ', $to),
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'Date: ' . date('r'),
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    $body = chunk_split(base64_encode($text), 76, "\r\n");
    fwrite($fp, implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.\r\n");
    $r = $read();
    $cmd('QUIT', 221);
    fclose($fp);
    return strpos($r, '250') === 0 ? null : 'Message rejected: ' . trim($r);
}
