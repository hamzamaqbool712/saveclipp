<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

class DownloadEngineConfigurationService
{
    /**
     * @return array{enabled: bool, url: string, secret: string, masked_secret: string, max_file_size: int, max_duration: int, timeout: int, workers: int, retry_limit: int, file_expiration: int, cleanup_interval: int, mode: string, execution_method: string, default_provider_id: ?int, hybrid_fallback_enabled: bool}
     */
    public function current(): array
    {
        $settings = Schema::hasTable('site_settings') ? SiteSetting::query()->whereIn('key', [
            'download_engine_enabled',
            'download_engine_url',
            'download_engine_api_secret',
            'download_engine_max_file_size',
            'download_engine_max_duration',
            'download_engine_timeout',
            'download_engine_workers',
            'download_engine_retry_limit',
            'download_engine_file_expiration',
            'download_engine_cleanup_interval',
            'download_engine_mode',
            'download_engine_execution_method',
            'download_engine_default_provider_id',
            'download_engine_hybrid_fallback_enabled',
        ])->pluck('value', 'key') : collect();

        $secret = $this->decryptSecret((string) ($settings['download_engine_api_secret'] ?? config('download_engine.secret', '')));

        return [
            'enabled' => ($settings['download_engine_enabled'] ?? (config('download_engine.enabled') ? '1' : '0')) === '1',
            'url' => rtrim((string) ($settings['download_engine_url'] ?? config('download_engine.url', '')), '/'),
            'secret' => $secret,
            'masked_secret' => $secret === '' ? '' : str_repeat('•', min(12, max(8, strlen($secret)))),
            'max_file_size' => (int) ($settings['download_engine_max_file_size'] ?? 500),
            'max_duration' => (int) ($settings['download_engine_max_duration'] ?? 14400),
            'timeout' => (int) ($settings['download_engine_timeout'] ?? 10800),
            'workers' => (int) ($settings['download_engine_workers'] ?? 2),
            'retry_limit' => (int) ($settings['download_engine_retry_limit'] ?? 2),
            'file_expiration' => (int) ($settings['download_engine_file_expiration'] ?? 60),
            'cleanup_interval' => (int) ($settings['download_engine_cleanup_interval'] ?? 60),
            'mode' => (string) ($settings['download_engine_mode'] ?? 'free'),
            'execution_method' => (string) ($settings['download_engine_execution_method'] ?? 'fastapi'),
            'default_provider_id' => ($settings['download_engine_default_provider_id'] ?? '') !== '' ? (int) $settings['download_engine_default_provider_id'] : null,
            'hybrid_fallback_enabled' => ($settings['download_engine_hybrid_fallback_enabled'] ?? '0') === '1',
        ];
    }

    public function save(array $data, ?string $secret): void
    {
        $values = [
            'download_engine_enabled' => $data['enabled'] ? '1' : '0',
            'download_engine_url' => rtrim($data['url'], '/'),
            'download_engine_max_file_size' => (string) $data['max_file_size'],
            'download_engine_max_duration' => (string) $data['max_duration'],
            'download_engine_timeout' => (string) $data['timeout'],
            'download_engine_workers' => (string) $data['workers'],
            'download_engine_retry_limit' => (string) $data['retry_limit'],
            'download_engine_file_expiration' => (string) $data['file_expiration'],
            'download_engine_cleanup_interval' => (string) $data['cleanup_interval'],
            'download_engine_mode' => (string) $data['mode'],
            'download_engine_execution_method' => (string) $data['execution_method'],
            'download_engine_default_provider_id' => (string) ($data['default_provider_id'] ?? ''),
            'download_engine_hybrid_fallback_enabled' => $data['hybrid_fallback_enabled'] ? '1' : '0',
        ];

        foreach ($values as $key => $value) {
            $type = match ($key) {
                'download_engine_enabled', 'download_engine_hybrid_fallback_enabled' => 'boolean',
                'download_engine_mode', 'download_engine_execution_method', 'download_engine_default_provider_id' => 'string',
                default => 'integer',
            };
            SiteSetting::updateOrCreate(['key' => $key], ['value' => $value, 'type' => $type]);
        }

        if ($secret !== null && $secret !== '') {
            SiteSetting::updateOrCreate(['key' => 'download_engine_api_secret'], ['value' => Crypt::encryptString($secret), 'type' => 'encrypted']);
        }
    }

    private function decryptSecret(string $value): string
    {
        if ($value === '') {
            return '';
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return config('download_engine.secret', '');
        }
    }
}
