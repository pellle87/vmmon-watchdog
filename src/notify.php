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
                'security' => strtolower((string)env('SMTP_SECURITY', 'tls')),
                'user' => (string)env('SMTP_USER'),
                'pass' => (string)env('SMTP_PASS'),
                'from' => (string)env('MAIL_FROM', env('SMTP_USER', 'watchdog@localhost')),
                'verify' => env_bool('SMTP_VERIFY_TLS', true),
            ], env_list('MAIL_TO'), $title, $msg);
        };
    }

    if (env('WEBHOOK_URL') !== '') {
        $ch['webhook'] = function ($title, $msg, $level) {
            $url = env('WEBHOOK_URL');
            $text = $title . "\n" . $msg;
            if (strpos($url, 'discord.com/api/webhooks') !== false || strpos($url, 'discordapp.com/api/webhooks') !== false) {
                $payload = ['content' => mb_substr($text, 0, 1900)];
            } elseif (strpos($url, 'hooks.slack.com') !== false) {
                $payload = ['text' => $text];
            } elseif (strpos($url, 'webhook.office.com') !== false || strpos($url, 'logic.azure.com') !== false || strpos($url, 'powerplatform.com') !== false) {
                $payload = ['@type' => 'MessageCard', '@context' => 'https://schema.org/extensions', 'summary' => $title, 'themeColor' => $level === 'ok' ? '2E7D32' : 'C62828', 'title' => $title, 'text' => str_replace("\n", "\n\n", $msg)];
            } else {
                $payload = ['level' => $level, 'title' => $title, 'message' => $msg, 'text' => $text, 'time' => date('c')];
            }
            [$code, , $err] = http_json($url, $payload);
            return ($code >= 200 && $code < 300) ? null : ('HTTP ' . $code . ' ' . $err);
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

    if (env('TELEGRAM_TOKEN') !== '' && env('TELEGRAM_CHAT') !== '') {
        $ch['telegram'] = function ($title, $msg) {
            $url = 'https://api.telegram.org/bot' . env('TELEGRAM_TOKEN') . '/sendMessage';
            [$code, $body, $err] = http_json($url, ['chat_id' => env('TELEGRAM_CHAT'), 'text' => $title . "\n" . $msg]);
            return $code === 200 ? null : ('HTTP ' . $code . ' ' . $err . ' ' . substr($body, 0, 120));
        };
    }

    $smsTo = env_list('SMS_TO');
    if ($smsTo && strtolower((string)env('SMS_PROVIDER')) === '46elks' && env('SMS_USER') !== '') {
        $ch['sms'] = function ($title, $msg) use ($smsTo) {
            $errs = [];
            foreach ($smsTo as $to) {
                [$code, $body, $err] = http_request('POST', 'https://api.46elks.com/a1/sms', [
                    'userpwd' => env('SMS_USER') . ':' . env('SMS_PASS'),
                    'body' => http_build_query(['from' => env('SMS_FROM', 'VMMonitor'), 'to' => $to, 'message' => mb_substr($title . ' ' . $msg, 0, 600)]),
                    'headers' => ['Content-Type: application/x-www-form-urlencoded'],
                ]);
                if ($code < 200 || $code >= 300) {
                    $errs[] = $to . ': HTTP ' . $code . ' ' . $err . ' ' . substr($body, 0, 100);
                }
            }
            return $errs ? implode('; ', $errs) : null;
        };
    } elseif ($smsTo && strtolower((string)env('SMS_PROVIDER')) === 'twilio' && env('TWILIO_SID') !== '') {
        $ch['sms'] = function ($title, $msg) use ($smsTo) {
            $errs = [];
            foreach ($smsTo as $to) {
                [$code, $body, $err] = http_request('POST', 'https://api.twilio.com/2010-04-01/Accounts/' . env('TWILIO_SID') . '/Messages.json', [
                    'userpwd' => env('TWILIO_SID') . ':' . env('TWILIO_TOKEN'),
                    'body' => http_build_query(['From' => env('SMS_FROM'), 'To' => $to, 'Body' => mb_substr($title . ' ' . $msg, 0, 600)]),
                    'headers' => ['Content-Type: application/x-www-form-urlencoded'],
                ]);
                if ($code < 200 || $code >= 300) {
                    $errs[] = $to . ': HTTP ' . $code . ' ' . $err . ' ' . substr($body, 0, 100);
                }
            }
            return $errs ? implode('; ', $errs) : null;
        };
    }

    return $ch;
}

// Sends to every channel. Returns [channel => error text or null].
function notify_all($title, $msg, $level)
{
    $res = [];
    foreach (notify_channels() as $name => $fn) {
        try {
            $res[$name] = $fn($title, $msg, $level);
        } catch (Throwable $e) {
            $res[$name] = $e->getMessage();
        }
    }
    return $res;
}
