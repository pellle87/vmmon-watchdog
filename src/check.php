<?php
// Asks VM Monitor for its health and returns a list of problems (empty list = healthy).

require_once __DIR__ . '/http.php';

function check_vmmon($cfg)
{
    $url = $cfg['url'] . '/api/v1.php?r=health&checks=' . rawurlencode(implode(',', $cfg['checks']));
    [$code, $body, $err] = http_request('GET', $url, [
        'timeout' => $cfg['timeout'],
        'verify' => $cfg['verify_tls'],
        'headers' => ['Authorization: Bearer ' . $cfg['token'], 'Accept: application/json', 'User-Agent: vmmon-watchdog/' . WD_VERSION],
    ]);
    if ($code === 0) {
        return ['unreachable' => 'No answer from ' . $cfg['url'] . ($err !== '' ? ' (' . $err . ')' : '')];
    }
    if ($code === 401 || $code === 403) {
        return ['token' => 'VM Monitor refused the API token (HTTP ' . $code . ')'];
    }
    $GLOBALS['WD_MAINTENANCE'] = false;
    if ($code === 503) {
        $mj = json_decode($body, true);
        if (is_array($mj) && !empty($mj['maintenance'])) {
            $GLOBALS['WD_MAINTENANCE'] = true;
            return [];
        }
    }
    if ($code >= 500) {
        return ['http' => 'VM Monitor answered with HTTP ' . $code . ' (the web server or the application is broken)'];
    }
    if ($code !== 200) {
        return ['http' => 'Unexpected HTTP ' . $code . ' from VM Monitor'];
    }
    $j = json_decode($body, true);
    if (!is_array($j) || !isset($j['services'])) {
        return ['reply' => 'VM Monitor did not return a health reply (is the version at least 3.92?)'];
    }
    $labels = [
        'database' => 'The database does not respond',
        'worker' => 'The background worker has stopped',
        'receiver' => 'The trap/syslog receiver has stopped',
        'zabbix_listener' => 'The Zabbix agent listener has stopped',
        'disk' => 'The disk is almost full',
    ];
    $problems = [];
    foreach ($j['services'] as $name => $s) {
        if (!in_array($name, $cfg['checks'], true) || !empty($s['ok'])) {
            continue;
        }
        $text = $labels[$name] ?? ('Service ' . $name . ' has a problem');
        if (isset($s['age']) && $s['age'] !== null) {
            $text .= ' (last seen ' . (int)$s['age'] . ' s ago)';
        } elseif (array_key_exists('age', $s) && $s['age'] === null) {
            $text .= ' (never seen)';
        }
        if (isset($s['free_percent'])) {
            $text .= ' (' . $s['free_percent'] . ' % free)';
        }
        $problems[$name] = $text;
    }
    return $problems;
}
