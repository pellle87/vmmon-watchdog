<?php
// Configuration from environment variables (see README.md).

function env($name, $default = '')
{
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
