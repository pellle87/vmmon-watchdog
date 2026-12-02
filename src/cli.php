<?php
// Command line for the person who has opened a shell in the container:
//
//   watchdog channels                 which alarm channels are set up
//   watchdog test [channel ...]       send a test message (every channel, or only the ones named)
//   watchdog config                   show the settings (secrets are masked) and where each comes from
//   watchdog config set KEY VALUE     change a setting, used at once without a restart
//   watchdog config unset KEY         remove a change, the container's own value is used again
//   watchdog check                    one check of VM Monitor

// Every setting that can be changed: 0 = plain, 1 = secret (masked), 2 = address that may contain a secret
const WD_KEYS = [
    'VMMON_URL' => 0, 'VMMON_TOKEN' => 1, 'WATCHDOG_NAME' => 0, 'CHECK_INTERVAL' => 0, 'CHECK_TIMEOUT' => 0,
    'FAIL_AFTER' => 0, 'REPEAT_MINUTES' => 0, 'CHECKS' => 0, 'VERIFY_TLS' => 0, 'HEARTBEAT_URL' => 2,
    'SMTP_HOST' => 0, 'SMTP_PORT' => 0, 'SMTP_SECURITY' => 0, 'SMTP_USER' => 0, 'SMTP_PASS' => 1,
    'MAIL_FROM' => 0, 'MAIL_FROM_NAME' => 0, 'MAIL_TO' => 0, 'SMTP_VERIFY_TLS' => 0,
    'TELEGRAM_TOKEN' => 1, 'TELEGRAM_CHAT' => 0, 'TELEGRAM_THREAD' => 0,
    'WEBHOOK_URL' => 2, 'WEBHOOK_FORMAT' => 0, 'WEBHOOK_HEADER_NAME' => 0, 'WEBHOOK_HEADER_VALUE' => 1,
    'SIGNAL_URL' => 0, 'SIGNAL_FROM' => 0, 'SIGNAL_TO' => 0, 'SIGNAL_HEADER_NAME' => 0, 'SIGNAL_HEADER_VALUE' => 1,
    'SMS_PRESET' => 0, 'SMS_URL' => 2, 'SMS_METHOD' => 0, 'SMS_FORMAT' => 0, 'SMS_BODY' => 0, 'SMS_FROM' => 0,
    'SMS_TO' => 0, 'SMS_MAX' => 0, 'SMS_USER' => 0, 'SMS_PASS' => 1, 'SMS_HEADER_NAME' => 0, 'SMS_HEADER_VALUE' => 1,
    'NTFY_URL' => 2, 'NTFY_TOKEN' => 1,
];

// What each channel needs before it is active
const WD_CHANNEL_NEEDS = [
    'email' => 'SMTP_HOST and MAIL_TO',
    'webhook' => 'WEBHOOK_URL',
    'ntfy' => 'NTFY_URL',
    'telegram' => 'TELEGRAM_TOKEN and TELEGRAM_CHAT',
    'signal' => 'SIGNAL_URL, SIGNAL_FROM and SIGNAL_TO',
    'sms' => 'SMS_TO and SMS_URL (or SMS_PRESET=46elks / twilio)',
];

function cli_mask($key, $value)
{
    $kind = WD_KEYS[$key] ?? 0;
    if ($value === '' || $kind === 0) {
        return $value;
    }
    if ($kind === 2 && preg_match('~^([a-z]+://[^/?#]+)~i', $value, $m)) {
        return $m[1] . '/…';
    }
    return strlen($value) <= 6 ? '••••' : substr($value, 0, 3) . '…(' . strlen($value) . ' chars)';
}

function cli_source($key)
{
    if (array_key_exists($key, config_overrides())) {
        return 'config.env';
    }
    $v = getenv($key);
    return ($v === false || $v === '') ? '' : 'container';
}

function cli_write_overrides($o)
{
    $f = config_file();
    @mkdir(dirname($f), 0777, true);
    $out = '';
    foreach ($o as $k => $v) {
        $out .= $k . '=' . $v . "\n";
    }
    $tmp = $f . '.tmp';
    if (@file_put_contents($tmp, $out, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0600);
    return @rename($tmp, $f);
}

function cli_channels()
{
    $active = notify_channels();
    foreach (WD_CHANNEL_NEEDS as $name => $needs) {
        if (isset($active[$name])) {
            echo "  [x] $name\n";
        } else {
            echo "  [ ] $name   (needs $needs)\n";
        }
    }
    if (!$active) {
        echo "\nNo alarm channel is set up. Example: watchdog config set NTFY_URL https://ntfy.sh/my-topic\n";
    }
    return 0;
}

function cli_test($cfg, $names)
{
    $active = notify_channels();
    $names = array_values(array_unique(array_map('strtolower', $names)));
    foreach ($names as $n) {
        if (!isset(WD_CHANNEL_NEEDS[$n])) {
            fwrite(STDERR, "Unknown channel '$n'. Channels: " . implode(', ', array_keys(WD_CHANNEL_NEEDS)) . "\n");
            return 2;
        }
        if (!isset($active[$n])) {
            fwrite(STDERR, "The channel '$n' is not set up (needs " . WD_CHANNEL_NEEDS[$n] . "). See: watchdog config\n");
            return 2;
        }
    }
    $res = notify_all('[' . $cfg['name'] . '] Test', 'This is a test message from the VM Monitor watchdog ' . WD_VERSION . '.', 'ok', $names ?: null);
    if (!$res) {
        fwrite(STDERR, "No alarm channel is set up, nothing was sent. See: watchdog channels\n");
        return 2;
    }
    $bad = 0;
    foreach ($res as $name => $err) {
        echo str_pad($name, 9) . ($err === null ? 'sent' : 'FAILED - ' . $err) . "\n";
        $bad += $err === null ? 0 : 1;
    }
    return $bad ? 1 : 0;
}

function cli_config($args)
{
    $sub = strtolower($args[0] ?? 'show');
    if ($sub === 'show' || $sub === 'list') {
        echo str_pad('SETTING', 22) . str_pad('VALUE', 44) . "FROM\n";
        $any = false;
        foreach (WD_KEYS as $k => $kind) {
            $src = cli_source($k);
            if ($src === '') {
                continue;
            }
            $any = true;
            $v = array_key_exists($k, config_overrides()) ? config_overrides()[$k] : (string)getenv($k);
            echo str_pad($k, 22) . str_pad(cli_mask($k, $v) === '' ? '(empty = off)' : cli_mask($k, $v), 44) . $src . "\n";
        }
        if (!$any) {
            echo "(nothing is set)\n";
        }
        echo "\nChange: watchdog config set KEY VALUE   Remove a change: watchdog config unset KEY   File: " . config_file() . "\n";
        return 0;
    }
    if ($sub === 'set') {
        $key = strtoupper((string)($args[1] ?? ''));
        if (!isset(WD_KEYS[$key]) || count($args) < 3 && !array_key_exists(2, $args)) {
            fwrite(STDERR, "Usage: watchdog config set KEY VALUE   (a value of \"\" switches the setting off)\nKnown settings: " . implode(', ', array_keys(WD_KEYS)) . "\n");
            return 2;
        }
        $val = trim(implode(' ', array_slice($args, 2)));
        if (preg_match('/[\r\n]/', $val)) {
            fwrite(STDERR, "The value cannot contain a line break.\n");
            return 2;
        }
        $o = config_overrides();
        $o[$key] = $val;
        if (!cli_write_overrides($o)) {
            fwrite(STDERR, 'Could not write ' . config_file() . " (is /data a volume the watchdog user can write to?)\n");
            return 1;
        }
        echo "$key = " . (cli_mask($key, $val) === '' ? '(empty = off)' : cli_mask($key, $val)) . "  (used at once, no restart needed)\n";
        return 0;
    }
    if ($sub === 'unset') {
        $key = strtoupper((string)($args[1] ?? ''));
        $o = config_overrides();
        if (!isset($o[$key])) {
            fwrite(STDERR, "$key has no change in " . config_file() . ".\n");
            return 1;
        }
        unset($o[$key]);
        if (!cli_write_overrides($o)) {
            fwrite(STDERR, 'Could not write ' . config_file() . "\n");
            return 1;
        }
        echo "$key removed from config.env" . (getenv($key) !== false && getenv($key) !== '' ? ' (the value from the container is used again)' : '') . "\n";
        return 0;
    }
    fwrite(STDERR, "Usage: watchdog config [show | set KEY VALUE | unset KEY]\n");
    return 2;
}

function cli_help()
{
    echo "VM Monitor watchdog " . WD_VERSION . "\n\n"
        . "  watchdog channels                 which alarm channels are set up\n"
        . "  watchdog test [channel ...]       test every channel, or only the ones named (email, webhook, ntfy, telegram, signal, sms)\n"
        . "  watchdog config                   show the settings (secrets masked) and where each comes from\n"
        . "  watchdog config set KEY VALUE     change a setting, used at once\n"
        . "  watchdog config unset KEY         go back to the container's own value\n"
        . "  watchdog check                    one check of VM Monitor (exit code 0 = healthy)\n\n"
        . "Settings that can be changed with config set:\n"
        . "  General   VMMON_URL VMMON_TOKEN WATCHDOG_NAME CHECK_INTERVAL CHECK_TIMEOUT FAIL_AFTER REPEAT_MINUTES CHECKS VERIFY_TLS HEARTBEAT_URL\n"
        . "  email     SMTP_HOST SMTP_PORT SMTP_SECURITY SMTP_USER SMTP_PASS MAIL_FROM MAIL_FROM_NAME MAIL_TO SMTP_VERIFY_TLS\n"
        . "  telegram  TELEGRAM_TOKEN TELEGRAM_CHAT TELEGRAM_THREAD\n"
        . "  webhook   WEBHOOK_URL WEBHOOK_FORMAT WEBHOOK_HEADER_NAME WEBHOOK_HEADER_VALUE\n"
        . "  signal    SIGNAL_URL SIGNAL_FROM SIGNAL_TO SIGNAL_HEADER_NAME SIGNAL_HEADER_VALUE\n"
        . "  sms       SMS_PRESET SMS_URL SMS_METHOD SMS_FORMAT SMS_BODY SMS_FROM SMS_TO SMS_MAX SMS_USER SMS_PASS SMS_HEADER_NAME SMS_HEADER_VALUE\n"
        . "  ntfy      NTFY_URL NTFY_TOKEN\n\n"
        . "Example: watchdog config set SMS_TO +46701234567 && watchdog test sms\n";
    return 0;
}
