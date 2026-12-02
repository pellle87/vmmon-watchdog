<?php
// Configuration from environment variables (see README.md).

// Settings changed with "watchdog config set" live in a small file in /data and win over the container's environment.
// The file is read again whenever it changes, so a new value is used at once, without restarting the container.
function config_file()
{
    $f = getenv('CONFIG_FILE');
    return ($f === false || $f === '') ? '/data/config.env' : $f;
}

function config_overrides()
{
    static $cache = null, $mtime = -1;
    $f = config_file();
    clearstatcache(true, $f);
    $mt = (int)@filemtime($f);
    if ($cache === null || $mt !== $mtime) {
        $cache = [];
        foreach (preg_split('/\R/', (string)@file_get_contents($f)) as $line) {
            if (preg_match('/^\s*([A-Z][A-Z0-9_]*)=(.*)$/', $line, $m)) {
                $cache[$m[1]] = rtrim($m[2], "\r");
            }
        }
        $mtime = $mt;
    }
    return $cache;
}

function env($name, $default = '')
{
    $o = config_overrides();
    if (array_key_exists($name, $o)) {
        return $o[$name] === '' ? $default : $o[$name];
    }
    $v = getenv($name);
    return ($v === false || $v === '') ? $default : $v;
}

function env_bool($name, $default = false)
{
    $v = strtolower((string)env($name, $default ? '1' : '0'));
    return in_array($v, ['1', 'true', 'yes', 'on'], true);
}

function env_list($name)
{
    return array_values(array_filter(array_map('trim', preg_split('/[,;]+/', (string)env($name, '')))));
}

function watchdog_config()
{
    return [
        'url' => rtrim((string)env('VMMON_URL'), '/'),
        'token' => (string)env('VMMON_TOKEN'),
        'name' => (string)env('WATCHDOG_NAME', 'VM Monitor'),
        'interval' => max(10, (int)env('CHECK_INTERVAL', 60)),
        'timeout' => max(3, (int)env('CHECK_TIMEOUT', 10)),
        'fail_after' => max(1, (int)env('FAIL_AFTER', 3)),
        'repeat_minutes' => max(0, (int)env('REPEAT_MINUTES', 60)),
        'checks' => watchdog_checks(),
        'verify_tls' => env_bool('VERIFY_TLS', true),
        'heartbeat_url' => (string)env('HEARTBEAT_URL'),
        'state_file' => (string)env('STATE_FILE', '/data/state.json'),
    ];
}

// CHECKS: which parts of VM Monitor are watched (default all). Names: database, worker, receiver (= syslog/trap), zabbix, disk.
// That VM Monitor answers at all (network, web server, token) is always checked.
function watchdog_checks()
{
    $all = ['database', 'worker', 'receiver', 'zabbix_listener', 'disk'];
    $alias = ['all' => $all, 'database' => ['database'], 'db' => ['database'], 'worker' => ['worker'], 'receiver' => ['receiver'], 'syslog' => ['receiver'], 'trap' => ['receiver'],
        'zabbix' => ['zabbix_listener'], 'zabbix_listener' => ['zabbix_listener'], 'disk' => ['disk']];
    $sel = [];
    foreach (env_list('CHECKS') as $x) {
        $x = strtolower($x);
        foreach ($alias[$x] ?? [] as $n) {
            $sel[$n] = true;
        }
    }
    return $sel ? array_keys($sel) : $all;
}
