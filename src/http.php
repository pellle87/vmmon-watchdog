<?php
// Small HTTP helper built on curl. Returns [status code, body, error text].

function http_request($method, $url, $opt = [])
{
    $ch = curl_init($url);
    $headers = $opt['headers'] ?? [];
    $body = $opt['body'] ?? null;
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $opt['timeout'] ?? 15,
        CURLOPT_CONNECTTIMEOUT => min(8, $opt['timeout'] ?? 15),
        CURLOPT_SSL_VERIFYPEER => $opt['verify'] ?? true,
        CURLOPT_SSL_VERIFYHOST => ($opt['verify'] ?? true) ? 2 : 0,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    if (!empty($opt['userpwd'])) {
        curl_setopt($ch, CURLOPT_USERPWD, $opt['userpwd']);
    }
    $out = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, $out === false ? '' : (string)$out, $err];
}

function http_json($url, $data, $opt = [])
{
    $opt['headers'] = array_merge(['Content-Type: application/json'], $opt['headers'] ?? []);
    $opt['body'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return http_request('POST', $url, $opt);
}
