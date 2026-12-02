<?php
// VM Monitor watchdog: asks VM Monitor for its health at an interval and raises an alarm through
// e-mail, webhook, ntfy, Telegram or SMS when it does not answer or one of its services has stopped.
//
//   php watchdog.php            run forever (the container default)
//   php watchdog.php --once     one check, prints the result, exit code 0 = healthy
//   php watchdog.php --test     sends a test message through every configured channel
//   watchdog help               test one channel, show and change the settings (inside the container)

require __DIR__ . '/src/config.php';
require __DIR__ . '/src/check.php';
require __DIR__ . '/src/notify.php';
require __DIR__ . '/src/cli.php';

const WD_VERSION = '1.5.1';

const ALIVE_FILE = '/tmp/wd_alive';

function log_line($msg)
{
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n");
}

function load_state($file)
{
    $j = json_decode((string)@file_get_contents($file), true);
    return is_array($j) ? $j + ['fails' => 0, 'firing' => false, 'keys' => [], 'since' => null, 'last_sent' => 0] : ['fails' => 0, 'firing' => false, 'keys' => [], 'since' => null, 'last_sent' => 0];
}

function save_state($file, $st)
{
    @mkdir(dirname($file), 0777, true);
    @file_put_contents($file, json_encode($st));
}

function duration($sec)
{
    $sec = max(0, (int)$sec);
    if ($sec < 120) {
        return $sec . ' s';
    }
    if ($sec < 7200) {
        return floor($sec / 60) . ' min';
    }
    return floor($sec / 3600) . ' h ' . floor($sec % 3600 / 60) . ' min';
}

function send($cfg, $title, $msg, $level)
{
    $res = notify_all('[' . $cfg['name'] . '] ' . $title, $msg, $level);
    if (!$res) {
        log_line('No alert channel is configured, nothing was sent.');
    }
    foreach ($res as $name => $err) {
        log_line($name . ': ' . ($err === null ? 'sent' : 'FAILED - ' . $err));
    }
    return $res;
}

// One check cycle: updates the state and sends alarms. Returns the list of problems.
function run_cycle($cfg, &$st)
{
    $problems = check_vmmon($cfg);
    $now = time();

    // VM Monitor is being updated (maintenance): not a failure, and the failure counter and any alarm stay as they are
    if (!empty($GLOBALS['WD_MAINTENANCE'])) {
        return [];
    }

    if (!$problems) {
        if ($st['firing']) {
            $down = $st['since'] ? duration($now - $st['since']) : '';
            send($cfg, 'Recovered', 'VM Monitor is healthy again' . ($down !== '' ? ' (problem lasted ' . $down . ')' : '') . '.', 'ok');
        }
        $st = ['fails' => 0, 'firing' => false, 'keys' => [], 'since' => null, 'last_sent' => 0];
        if ($cfg['heartbeat_url'] !== '') {
            http_request('GET', $cfg['heartbeat_url'], ['timeout' => 10]);
        }
        return [];
    }

    $st['fails']++;
    $keys = array_keys($problems);
    sort($keys);
    $text = implode("\n", array_map(fn($p) => '- ' . $p, $problems));

    if (!$st['firing']) {
        if ($st['fails'] >= $cfg['fail_after']) {
            $st['firing'] = true;
            $st['since'] = $now - ($st['fails'] - 1) * $cfg['interval'];
            $st['keys'] = $keys;
            $st['last_sent'] = $now;
            send($cfg, 'ALARM: VM Monitor needs attention', $text . "\n\nChecked from " . (gethostname() ?: 'the watchdog') . ' at ' . date('c') . '.', 'alarm');
        }
        return $problems;
    }

    $changed = $keys !== $st['keys'];
    $repeat = $cfg['repeat_minutes'] > 0 && $now - $st['last_sent'] >= $cfg['repeat_minutes'] * 60;
    if ($changed || $repeat) {
        $st['keys'] = $keys;
        $st['last_sent'] = $now;
        send($cfg, $changed ? 'ALARM (changed): VM Monitor' : 'ALARM (still active): VM Monitor', $text . "\n\nThe problem has lasted " . duration($now - ($st['since'] ?: $now)) . '.', 'alarm');
    }
    return $problems;
}

$cfg = watchdog_config();
$mode = $argv[1] ?? '';

// Commands for a shell in the container: "watchdog test sms", "watchdog config set SMS_TO ..."
switch ($mode) {
    case 'help':
    case '--help':
    case '-h':
        exit(cli_help());
    case 'channels':
        exit(cli_channels());
    case 'test':
        exit(cli_test($cfg, array_slice($argv, 2)));
    case 'config':
        exit(cli_config(array_slice($argv, 2)));
    case 'check':
        $mode = '--once';
        break;
}

// Docker health: the main loop touches this file after every cycle
if ($mode === '--health') {
    $age = time() - (int)@filemtime(ALIVE_FILE);
    exit($age <= max(120, $cfg['interval'] * 3 + $cfg['timeout']) ? 0 : 1);
}

if ($mode === '--test') {
    exit(cli_test($cfg, array_slice($argv, 2)));
}

if ($cfg['url'] === '' || $cfg['token'] === '') {
    fwrite(STDERR, "VMMON_URL and VMMON_TOKEN must be set (see README.md).\n");
    exit(2);
}

if ($mode === '--once') {
    $problems = check_vmmon($cfg);
    echo $problems ? "PROBLEM:\n- " . implode("\n- ", $problems) . "\n" : "OK\n";
    exit($problems ? 1 : 0);
}

log_line('VM Monitor watchdog ' . WD_VERSION . ' started: checking ' . $cfg['url'] . ' every ' . $cfg['interval'] . ' s, alarm after ' . $cfg['fail_after'] . ' failed checks, watching: ' . implode(', ', $cfg['checks']) . ', channels: ' . (implode(', ', array_keys(notify_channels())) ?: 'none'));
$st = load_state($cfg['state_file']);
@touch(ALIVE_FILE);
while (true) {
    $cfg = watchdog_config(); // settings changed with "watchdog config set" apply from the next check
    $problems = run_cycle($cfg, $st);
    save_state($cfg['state_file'], $st);
    if ($problems) {
        log_line('Problem (' . $st['fails'] . '/' . $cfg['fail_after'] . '): ' . implode(' | ', $problems));
    } elseif (!empty($GLOBALS['WD_MAINTENANCE'])) {
        log_line('VM Monitor is under maintenance (being updated) - not counted as a failure');
    } else {
        log_line('Check ok (' . implode(', ', $cfg['checks']) . ')');
    }
    @touch(ALIVE_FILE);
    sleep($cfg['interval']);
}
