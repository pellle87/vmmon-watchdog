<?php
// Alert channels. Every channel is enabled by its environment variables and returns null on success or an error text.

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/smtp.php';

// Returns the list of configured channels: [name => callable(title, message, level)].
function notify_channels()
{
    $ch = [];

    if (env('SMTP_HOST') !== '' && env_list('MAIL_TO')) {
        $ch['email'] = function ($title, $msg) {
            return smtp_send([
                'host' => env('SMTP_HOST'),
                'port' => (int)env('SMTP_PORT', 587),
                'security' => strtolower((string)env('SMTP_SECURITY', 'starttls')),
                'user' => (string)env('SMTP_USER'),
                'pass' => (string)env('SMTP_PASS'),
                'from' => (string)env('MAIL_FROM', env('SMTP_USER', 'watchdog@localhost')),
                'from_name' => (string)env('MAIL_FROM_NAME', 'VM Monitor'),
                'verify' => env_bool('SMTP_VERIFY_TLS', true),
            ], env_list('MAIL_TO'), $title, $msg);
        };
    }

    if (env('WEBHOOK_URL') !== '') {
        $ch['webhook'] = function ($title, $msg, $level) {
            $url = env('WEBHOOK_URL');
            $fmt = strtolower((string)env('WEBHOOK_FORMAT', 'auto'));
            if ($fmt === 'auto') {
                $fmt = 'json';
                if (preg_match('~discord(app)?\.com/api/webhooks~', $url)) {
                    $fmt = 'discord';
                } elseif (strpos($url, 'hooks.slack.com') !== false) {
                    $fmt = 'slack';
                } elseif (preg_match('~webhook\.office\.com|logic\.azure\.com|powerplatform\.com~', $url)) {
                    $fmt = 'teams';
                }
            }
            $text = $title . "\n" . $msg;
            if ($fmt === 'discord') {
                $payload = ['content' => mb_substr($text, 0, 1900)];
            } elseif ($fmt === 'slack') {
                $payload = ['text' => $text];
            } elseif ($fmt === 'teams') {
                $payload = ['@type' => 'MessageCard', '@context' => 'https://schema.org/extensions', 'summary' => $title, 'themeColor' => $level === 'ok' ? '2E7D32' : 'C62828', 'title' => $title, 'text' => str_replace("\n", "\n\n", $msg)];
            } else {
                $payload = ['level' => $level, 'title' => $title, 'message' => $msg, 'text' => $text, 'time' => date('c')];
            }
            [$code, $body, $err] = http_json($url, $payload, ['headers' => header_pair('WEBHOOK_HEADER_NAME', 'WEBHOOK_HEADER_VALUE')]);
            return ($code >= 200 && $code < 300) ? null : ('HTTP ' . $code . ' ' . $err . ' ' . substr(trim($body), 0, 100));
        };
    }

    if (env('NTFY_URL') !== '') {
        $ch['ntfy'] = function ($title, $msg, $level) {
            $h = ['Title: ' . $title, 'Priority: ' . ($level === 'ok' ? 'default' : 'urgent'), 'Tags: ' . ($level === 'ok' ? 'white_check_mark' : 'rotating_light')];
            if (env('NTFY_TOKEN') !== '') {
                $h[] = 'Authorization: Bearer ' . env('NTFY_TOKEN');
            }
            [$code, , $err] = http_request('POST', env('NTFY_URL'), ['headers' => $h, 'body' => $msg]);
            return ($code >= 200 && $code < 300) ? null : ('HTTP ' . $code . ' ' . $err);
        };
    }

    if (env('TELEGRAM_TOKEN') !== '' && env_list('TELEGRAM_CHAT')) {
        $ch['telegram'] = function ($title, $msg) {
            $api = rtrim((string)env('TELEGRAM_API', 'https://api.telegram.org'), '/');
            $url = $api . '/bot' . env('TELEGRAM_TOKEN') . '/sendMessage';
            $errs = [];
            foreach (env_list('TELEGRAM_CHAT') as $chat) {
                $data = ['chat_id' => $chat, 'text' => mb_substr($title . "\n" . $msg, 0, 4000), 'disable_web_page_preview' => true];
                if (env('TELEGRAM_THREAD') !== '') {
                    $data['message_thread_id'] = env('TELEGRAM_THREAD');
                }
                [$code, $body, $err] = http_json($url, $data);
                $j = json_decode($body, true);
                if ($code !== 200 || empty($j['ok'])) {
                    $errs[] = $chat . ': ' . ($err !== '' ? $err : ($j['description'] ?? 'HTTP ' . $code));
                }
            }
            return $errs ? implode('; ', $errs) : null;
        };
    }

    if (env('SIGNAL_URL') !== '' && env('SIGNAL_FROM') !== '' && env_list('SIGNAL_TO')) {
        $ch['signal'] = function ($title, $msg) {
            $url = rtrim(env('SIGNAL_URL'), '/') . '/v2/send';
            [$code, $body, $err] = http_json($url, [
                'message' => mb_substr($title . "\n" . $msg, 0, 1800),
                'number' => env('SIGNAL_FROM'),
                'recipients' => env_list('SIGNAL_TO'),
            ], ['headers' => header_pair('SIGNAL_HEADER_NAME', 'SIGNAL_HEADER_VALUE')]);
            if ($code >= 200 && $code < 300) {
                return null;
            }
            $j = json_decode($body, true);
            return $err !== '' ? $err : ('HTTP ' . $code . ' ' . ($j['error'] ?? substr(trim($body), 0, 150)));
        };
    }

    $sms = sms_settings();
    if ($sms['url'] !== '' && env_list('SMS_TO')) {
        $ch['sms'] = function ($title, $msg) use ($sms) {
            return sms_send($sms, $title . ' - ' . str_replace("\n", ' ', $msg));
        };
    }

    return $ch;
}

// "Header-Name: value" from two variables, as a list for curl (empty when not set).
function header_pair($nameVar, $valueVar)
{
    $n = trim((string)env($nameVar));
    $v = (string)env($valueVar);
    return ($n !== '' && $v !== '') ? [$n . ': ' . $v] : [];
}

// SMS through any provider with an HTTP API. SMS_PRESET fills in the settings of 46elks or Twilio;
// every variable can still be set by hand to override the preset.
function sms_settings()
{
    $preset = strtolower((string)env('SMS_PRESET', env('SMS_PROVIDER', '')));
    $d = ['url' => '', 'method' => 'POST', 'format' => 'form', 'body' => ''];
    if ($preset === '46elks') {
        $d = ['url' => 'https://api.46elks.com/a1/sms', 'method' => 'POST', 'format' => 'form', 'body' => 'from={from}&to={to}&message={message}'];
    } elseif ($preset === 'twilio') {
        $d = ['url' => 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode((string)env('SMS_USER', env('TWILIO_SID', ''))) . '/Messages.json', 'method' => 'POST', 'format' => 'form', 'body' => 'From={from}&To={to}&Body={message}'];
    }
    return [
        'url' => (string)env('SMS_URL', $d['url']),
        'method' => strtoupper((string)env('SMS_METHOD', $d['method'])),
        'format' => strtolower((string)env('SMS_FORMAT', $d['format'])),
        'body' => (string)env('SMS_BODY', $d['body']),
        'from' => (string)env('SMS_FROM', 'VMMonitor'),
        'max' => max(1, (int)env('SMS_MAX', 300)),
        'user' => (string)env('SMS_USER', env('TWILIO_SID', '')),
        'pass' => (string)env('SMS_PASS', env('TWILIO_TOKEN', '')),
    ];
}

// Sends one SMS per recipient. {to}, {from} and {message} in the URL (GET) or the body (POST) are replaced.
function sms_send($sms, $text)
{
    $text = mb_substr($text, 0, $sms['max']);
    $json = $sms['format'] === 'json';
    $get = $sms['method'] === 'GET';
    $enc = function ($v, $mode) {
        return $mode === 'url' ? rawurlencode($v) : ($mode === 'json' ? substr(json_encode($v, JSON_UNESCAPED_UNICODE), 1, -1) : $v);
    };
    $errs = [];
    foreach (env_list('SMS_TO') as $to) {
        $rep = function ($s, $mode) use ($enc, $to, $sms, $text) {
            return str_replace(['{to}', '{from}', '{message}', '{text}'], [$enc($to, $mode), $enc($sms['from'], $mode), $enc($text, $mode), $enc($text, $mode)], $s);
        };
        $headers = header_pair('SMS_HEADER_NAME', 'SMS_HEADER_VALUE');
        $opt = ['headers' => $headers, 'timeout' => 15];
        if ($sms['user'] !== '') {
            $opt['userpwd'] = $sms['user'] . ':' . $sms['pass'];
        }
        if ($get) {
            [$code, $body, $err] = http_request('GET', $rep($sms['url'], 'url'), $opt);
        } else {
            $opt['headers'][] = 'Content-Type: ' . ($json ? 'application/json' : 'application/x-www-form-urlencoded');
            $opt['body'] = $rep($sms['body'], $json ? 'json' : 'url');
            [$code, $body, $err] = http_request('POST', $sms['url'], $opt);
        }
        if ($code < 200 || $code >= 300) {
            $errs[] = $to . ': ' . ($err !== '' ? $err : 'HTTP ' . $code . ' ' . substr(trim($body), 0, 120));
        }
    }
    return $errs ? implode('; ', $errs) : null;
}

// Sends to every channel, or only to the channels named in $only. Returns [channel => error text or null].
function notify_all($title, $msg, $level, $only = null)
{
    $res = [];
    foreach (notify_channels() as $name => $fn) {
        if ($only !== null && !in_array($name, $only, true)) {
            continue;
        }
        try {
            $res[$name] = $fn($title, $msg, $level);
        } catch (Throwable $e) {
            $res[$name] = $e->getMessage();
        }
    }
    return $res;
}
