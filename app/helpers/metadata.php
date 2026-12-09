<?php

declare(strict_types=1);

function ec2_metadata(): array
{
    $result = [
        'instance_id' => 'Unavailable',
        'instance_type' => 'Unavailable',
        'availability_zone' => 'Unavailable',
        'private_ip' => 'Unavailable',
        'region' => 'Unavailable',
        'hostname' => gethostname() ?: 'Unknown'
    ];

    if (!function_exists('curl_init')) {
        return $result;
    }

    $base = 'http://169.254.169.254/latest/';

    $ch = curl_init($base . 'api/token');

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => 'PUT',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT_MS => 500,
        CURLOPT_TIMEOUT_MS => 1000,
        CURLOPT_PROXY => '',
        CURLOPT_HTTPHEADER => [
            'X-aws-ec2-metadata-token-ttl-seconds: 60'
        ]
    ]);

    $token = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($code !== 200 || !is_string($token) || $token === '') {
        return $result;
    }

    $paths = [
        'instance_id' => 'instance-id',
        'instance_type' => 'instance-type',
        'availability_zone' => 'placement/availability-zone',
        'private_ip' => 'local-ipv4',
        'region' => 'placement/region'
    ];

    foreach ($paths as $key => $path) {

        $ch = curl_init($base . 'meta-data/' . $path);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => 500,
            CURLOPT_TIMEOUT_MS => 1000,
            CURLOPT_PROXY => '',
            CURLOPT_HTTPHEADER => [
                'X-aws-ec2-metadata-token: ' . $token
            ]
        ]);

        $value = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($code === 200 && is_string($value)) {
            $result[$key] = trim($value);
        }
    }

    return $result;
}
