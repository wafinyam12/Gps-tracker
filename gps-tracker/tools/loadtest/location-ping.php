<?php

// Standalone CLI tool: PHP 8.2+ and ext-curl, without Laravel/Composer/Node.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

class LocationLoadTestInputError extends RuntimeException {}

final class LocationPingLoadTest
{
    public const STAGING_URL = 'https://crm-sales.utomo-dev.xyz/api/v1';

    public function run(array $config, ?callable $onRound = null): array
    {
        $baseUrl = rtrim($config['base_url'] ?? self::STAGING_URL, '/');
        $url = parse_url($baseUrl);
        $host = $url['host'] ?? '';
        if (! in_array($host, ['crm-sales.utomo-dev.xyz', 'localhost', '127.0.0.1', '[::1]'], true)
            || ! in_array($url['scheme'] ?? '', ['http', 'https'], true)
            || ($host === 'crm-sales.utomo-dev.xyz' && $url['scheme'] !== 'https')
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])
            || ($url['path'] ?? '') !== '/api/v1') {
            throw new LocationLoadTestInputError('URL hanya boleh backend staging yang dikenal atau localhost dengan path /api/v1.');
        }
        if (! function_exists('curl_multi_exec')) {
            throw new LocationLoadTestInputError('Ekstensi cURL pada PHP CLI belum tersedia. Aktifkan cURL pada versi PHP terminal.');
        }
        $users = $this->integer($config['users'] ?? 50, 1, 100, 'users');
        $rounds = $this->integer($config['rounds'] ?? 1, 1, 10, 'rounds');
        $pauseMs = $this->integer($config['pause_ms'] ?? 10000, 10000, 300000, 'pause-ms');
        $timeoutMs = $this->integer($config['timeout_ms'] ?? 15000, 100, 60000, 'timeout-ms');
        $actors = $config['actors'] ?? [];
        if (! is_array($actors) || count($actors) < $users) {
            throw new LocationLoadTestInputError("Perlu minimal {$users} token akun uji.");
        }
        $actors = array_values(array_slice($actors, 0, $users));
        foreach ($actors as &$actor) {
            $latitude = $actor['latitude'] ?? -6.2;
            $longitude = $actor['longitude'] ?? 106.8;
            if (! is_array($actor) || ! is_string($actor['token'] ?? null) || trim($actor['token']) === ''
                || ! is_numeric($latitude) || abs((float) $latitude) > 90
                || ! is_numeric($longitude) || abs((float) $longitude) > 180) {
                throw new LocationLoadTestInputError('Token atau koordinat akun uji tidak valid.');
            }
            $actor['token'] = trim($actor['token']);
            $actor['latitude'] = (float) $latitude;
            $actor['longitude'] = (float) $longitude;
        }
        unset($actor);
        if (count(array_unique(array_column($actors, 'token'))) !== $users) {
            throw new LocationLoadTestInputError('Gunakan token dari akun berbeda.');
        }

        $runId = bin2hex(random_bytes(6));
        // Verify identities in small read-only batches before the timed burst.
        for ($offset = 0; $offset < $users; $offset += 5) {
            $batch = array_slice($actors, $offset, 5);
            foreach ($batch as $index => &$candidate) {
                $candidate['_preflight_request_id'] = 'lt-'.$runId.'-pre-'.($offset + $index + 1);
            }
            unset($candidate);
            $responses = $this->parallel($baseUrl.'/auth/me', $batch, $timeoutMs);
            foreach ($responses as $index => $response) {
                $context = 'akun #'.($offset + $index + 1).'; request_id='.$batch[$index]['_preflight_request_id'];
                if ($response['curl_errno'] !== 0) {
                    throw new LocationLoadTestInputError("Gangguan koneksi /auth/me (cURL {$response['curl_errno']}); {$context}. Pengiriman ping belum dimulai.");
                }
                if ($response['status'] >= 500) {
                    throw new LocationLoadTestInputError("Error server /auth/me (HTTP {$response['status']}, cURL 0); {$context}. Periksa log Laravel/hosting. Pengiriman ping belum dimulai.");
                }
                if ($response['status'] !== 200) {
                    $hint = match ($response['status']) {
                        401 => 'Token ditolak atau kedaluwarsa.',
                        403 => 'Akun tidak aktif atau akses ditolak.',
                        429 => 'Batas request tercapai; periksa rate limit.',
                        default => 'Respons endpoint identitas tidak sesuai.',
                    };
                    throw new LocationLoadTestInputError("Preflight /auth/me gagal (HTTP {$response['status']}); {$context}. {$hint}");
                }
                $user = $response['body']['data']['user'] ?? null;
                if (! is_array($user) || ! is_int($user['id'] ?? null)) {
                    throw new LocationLoadTestInputError("Format identitas /auth/me tidak valid; {$context}.");
                }
                if (! str_starts_with($user['username'] ?? '', 'loadtest_')) {
                    throw new LocationLoadTestInputError("Gunakan akun dummy berawalan loadtest_; {$context}.");
                }
                if (($user['is_active'] ?? false) !== true) {
                    throw new LocationLoadTestInputError("Akun dummy tidak aktif; {$context}.");
                }
                if (! in_array($user['role'] ?? '', ['sales', 'spv'], true)) {
                    throw new LocationLoadTestInputError("Role akun dummy harus sales/spv; {$context}.");
                }
                $actors[$offset + $index]['user_id'] = $user['id'];
            }
        }
        if (count(array_unique(array_column($actors, 'user_id'))) !== $users) {
            throw new LocationLoadTestInputError('Token harus milik akun berbeda, bukan beberapa token satu akun.');
        }

        $startedAt = gmdate('Y-m-d\TH:i:s\Z');
        $results = [];
        $bursts = [];
        for ($wave = 1; $wave <= $rounds; $wave++) {
            $started = hrtime(true);
            $waveResults = [];
            foreach ($this->parallel($baseUrl.'/location/ping', $actors, $timeoutMs, $runId, $wave) as $index => $response) {
                $data = is_array($response['body']['data'] ?? null) ? $response['body']['data'] : [];
                $pingId = is_int($data['ping_id'] ?? null) ? $data['ping_id'] : null;
                $ok = $response['curl_errno'] === 0 && $response['status'] === 201
                    && ($response['body']['success'] ?? false) === true && ($data['trusted'] ?? false) === true && $pingId !== null;
                $reason = null;
                if (! $ok) {
                    $reason = $response['curl_errno'] === CURLE_OPERATION_TIMEDOUT ? 'timeout'
                        : ($response['curl_errno'] !== 0 ? 'network_error' : ($response['status'] !== 201 ? 'http_'.$response['status']
                            : (preg_match('/^[a-z_]{1,60}$/', $data['integrity_reason'] ?? '') ? $data['integrity_reason'] : 'invalid_or_untrusted_response')));
                }
                $waveResults[] = [
                    'request_id' => "lt-{$runId}-{$wave}-{$actors[$index]['user_id']}",
                    'user_id' => $actors[$index]['user_id'], 'wave' => $wave,
                    'status' => $response['status'] ?: null, 'ok' => $ok, 'ping_id' => $pingId,
                    'reason' => $reason, 'curl_errno' => $response['curl_errno'], 'duration_ms' => $response['duration_ms'],
                ];
            }
            array_push($results, ...$waveResults);
            $burst = ['wave' => $wave, 'wall_ms' => round((hrtime(true) - $started) / 1_000_000, 2)] + $this->summarize($waveResults);
            $bursts[] = $burst;
            if ($onRound) {
                $onRound($burst);
            }
            if ($wave < $rounds) {
                usleep($pauseMs * 1000);
            }
        }

        return [
            'run_id' => $runId, 'base_url' => $baseUrl, 'started_at' => $startedAt, 'finished_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'users' => $users, 'planned_rounds' => $rounds, 'summary' => $this->summarize($results), 'bursts' => $bursts, 'results' => $results,
        ];
    }

    private function parallel(string $url, array $actors, int $timeoutMs, ?string $runId = null, int $wave = 0): array
    {
        $multi = curl_multi_init();
        $handles = [];
        try {
            curl_multi_setopt($multi, CURLMOPT_MAX_HOST_CONNECTIONS, count($actors));
            curl_multi_setopt($multi, CURLMOPT_MAX_TOTAL_CONNECTIONS, count($actors));
            foreach ($actors as $actor) {
                $handle = curl_init($url);
                $headers = ['Accept: application/json', 'Authorization: Bearer '.$actor['token']];
                if ($runId === null && isset($actor['_preflight_request_id'])) {
                    $headers[] = 'X-Request-ID: '.$actor['_preflight_request_id'];
                }
                $options = [
                    CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_TIMEOUT_MS => $timeoutMs, CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
                    CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                ];
                if ($runId !== null) {
                    $headers[] = 'Content-Type: application/json';
                    $headers[] = "X-Request-ID: lt-{$runId}-{$wave}-{$actor['user_id']}";
                    $options[CURLOPT_POST] = true;
                    $options[CURLOPT_POSTFIELDS] = json_encode([
                        'latitude' => $actor['latitude'], 'longitude' => $actor['longitude'], 'accuracy' => 10, 'speed' => 0,
                        'is_moving' => false, 'is_mock_location' => false, 'recorded_at' => gmdate('Y-m-d\TH:i:s\Z'),
                    ], JSON_THROW_ON_ERROR);
                }
                $options[CURLOPT_HTTPHEADER] = $headers;
                curl_setopt_array($handle, $options);
                curl_multi_add_handle($multi, $handle);
                $handles[] = $handle;
            }
            do {
                $code = curl_multi_exec($multi, $running);
                if ($code !== CURLM_OK) {
                    throw new LocationLoadTestInputError('cURL multi gagal, kode '.(int) $code.'.');
                }
                if ($running && curl_multi_select($multi, 0.2) === -1) {
                    usleep(1000);
                }
            } while ($running);

            $errors = [];
            while (($message = curl_multi_info_read($multi)) !== false) {
                if ($message['msg'] === CURLMSG_DONE) {
                    $errors[spl_object_id($message['handle'])] = (int) $message['result'];
                }
            }

            return array_map(function ($handle) use ($errors) {
                $body = json_decode(curl_multi_getcontent($handle), true);

                return [
                    'status' => (int) curl_getinfo($handle, CURLINFO_HTTP_CODE), 'curl_errno' => $errors[spl_object_id($handle)] ?? curl_errno($handle),
                    'duration_ms' => round(curl_getinfo($handle, CURLINFO_TOTAL_TIME) * 1000, 2), 'body' => is_array($body) ? $body : null,
                ];
            }, $handles);
        } finally {
            foreach ($handles as $handle) {
                curl_multi_remove_handle($multi, $handle);
            }
            curl_multi_close($multi);
        }
    }

    private function integer(mixed $value, int $min, int $max, string $label): int
    {
        if ((! is_int($value) && ! is_string($value)) || ! ctype_digit((string) $value) || (int) $value < $min || (int) $value > $max) {
            throw new LocationLoadTestInputError("{$label} harus bilangan bulat {$min}–{$max}.");
        }

        return (int) $value;
    }

    private function summarize(array $results): array
    {
        $times = array_column($results, 'duration_ms');
        sort($times, SORT_NUMERIC);
        $percentile = fn (float $fraction) => $times === [] ? null : $times[max(0, (int) ceil(count($times) * $fraction) - 1)];
        $statuses = [];
        $ids = [];
        foreach ($results as $result) {
            $key = (string) ($result['status'] ?? $result['reason']);
            $statuses[$key] = ($statuses[$key] ?? 0) + 1;
            if ($result['ok']) {
                $ids[] = $result['ping_id'];
            }
        }

        return [
            'total' => count($results), 'success' => count($ids), 'failed' => count($results) - count($ids), 'statuses' => $statuses,
            'latency_ms' => ['min' => $times[0] ?? null, 'p50' => $percentile(0.5), 'p95' => $percentile(0.95), 'max' => $times === [] ? null : $times[count($times) - 1]],
            'duplicate_ping_ids' => count($ids) - count(array_unique($ids)),
        ];
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $options = getopt('', ['tokens:', 'url:', 'users:', 'rounds:', 'pause-ms:', 'timeout-ms:', 'out:', 'help']);
        if (isset($options['help'])) {
            echo "php tools/loadtest/location-ping.php --tokens=storage/app/private/location-loadtest-RUN_ID.json --users=50 --rounds=1\n";
            echo "Opsional: --rounds=3 --pause-ms=10000 --timeout-ms=15000 --out=storage/app/private/report.json\n";
            exit(0);
        }
        if (! is_string($options['tokens'] ?? null)) {
            throw new LocationLoadTestInputError('Isi --tokens dengan lokasi file JSON akun dummy.');
        }
        $raw = @file_get_contents($options['tokens']);
        $fixture = $raw === false ? null : json_decode($raw, true);
        if (! is_array($fixture)) {
            throw new LocationLoadTestInputError('File token tidak dapat dibaca atau format JSON tidak valid.');
        }
        $report = (new LocationPingLoadTest)->run([
            'actors' => $fixture['users'] ?? $fixture, 'base_url' => $options['url'] ?? LocationPingLoadTest::STAGING_URL,
            'users' => $options['users'] ?? 50, 'rounds' => $options['rounds'] ?? 1,
            'pause_ms' => $options['pause-ms'] ?? 10000, 'timeout_ms' => $options['timeout-ms'] ?? 15000,
        ], function (array $burst) {
            printf("Gelombang %d: %d/%d sukses; gagal %d; p95 %.2f ms; HTTP %s\n", $burst['wave'], $burst['success'], $burst['total'], $burst['failed'], $burst['latency_ms']['p95'], json_encode($burst['statuses']));
        });
        $output = $options['out'] ?? 'storage/app/private/location-loadtest-report-'.$report['run_id'].'.json';
        if (! is_string($output) || (! is_dir(dirname($output)) && ! @mkdir(dirname($output), 0700, true))) {
            throw new LocationLoadTestInputError('Folder laporan tidak dapat dibuat. Periksa izin storage.');
        }
        $file = @fopen($output, 'x');
        if ($file === false) {
            throw new LocationLoadTestInputError('Laporan tidak dapat ditulis atau nama file sudah ada. Pilih --out yang baru.');
        }
        @chmod($output, 0600);
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n";
        $written = fwrite($file, $json);
        fclose($file);
        if ($written !== strlen($json)) {
            throw new LocationLoadTestInputError('Laporan tidak tertulis lengkap. Periksa ruang disk.');
        }
        printf("Run ID: %s\nHasil: %s\nTotal: %d/%d sukses; p50 %.2f ms; p95 %.2f ms; max %.2f ms.\n", $report['run_id'], $output, $report['summary']['success'], $report['summary']['total'], $report['summary']['latency_ms']['p50'], $report['summary']['latency_ms']['p95'], $report['summary']['latency_ms']['max']);
        exit($report['summary']['failed'] || $report['summary']['duplicate_ping_ids'] ? 1 : 0);
    } catch (Throwable $exception) {
        fwrite(STDERR, ($exception instanceof LocationLoadTestInputError ? $exception->getMessage() : 'Pengujian gagal disiapkan; periksa PHP/cURL, file token, parameter, dan koneksi staging.')."\n");
        exit(1);
    }
}
