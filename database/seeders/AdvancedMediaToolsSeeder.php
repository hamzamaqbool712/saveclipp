<?php

namespace Database\Seeders;

use App\Models\AdvancedMediaDevicePreset;
use App\Models\AdvancedMediaPreset;
use App\Models\AdvancedMediaTool;
use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AdvancedMediaToolsSeeder extends Seeder
{
    public function run(): void
    {
        $definitions = [
            ['video-trimmer', 'Smart Video Trimmer', 'video', 'scissors', 'trim', 'Cut a precise section from a video.', 'registered', ['mp4', 'webm', 'mkv', 'mov']],
            ['video-compressor', 'Video Compressor', 'video', 'file-down', 'compress', 'Reduce file size with transparent quality controls.', 'premium', ['mp4', 'webm']],
            ['device-optimizer', 'Device Optimizer', 'conversion', 'smartphone', 'device', 'Prepare media for a supported device preset.', 'premium', ['mp4', 'webm']],
            ['batch-manager', 'Batch Manager', 'conversion', 'layers-3', 'batch', 'Process multiple authorized media files in one queue.', 'plans', ['zip']],
            ['video-converter', 'Video Converter', 'conversion', 'repeat-2', 'convert_video', 'Convert video using installed local codecs.', 'registered', ['mp4', 'webm', 'mkv', 'mov', 'm4v', 'avi']],
            ['audio-converter', 'Audio Converter', 'audio', 'audio-lines', 'convert_audio', 'Convert audio to a compatible format and bitrate.', 'registered', ['mp3', 'wav', 'aac', 'm4a', 'flac', 'ogg', 'opus']],
            ['audio-extractor', 'Audio Extractor', 'audio', 'music-2', 'extract_audio', 'Extract an audio track from a video file.', 'everyone', ['mp3', 'm4a', 'wav']],
            ['video-resizer', 'Video Resizer', 'video', 'maximize-2', 'resize', 'Resize video with aspect-ratio-safe output.', 'registered', ['mp4', 'webm']],
            ['video-cropper', 'Video Cropper', 'video', 'crop', 'crop', 'Crop video using validated coordinates.', 'registered', ['mp4', 'webm']],
            ['video-rotator', 'Rotation & Flip', 'video', 'rotate-cw', 'rotate', 'Rotate or flip a media file.', 'everyone', ['mp4', 'webm']],
            ['video-speed', 'Speed Controller', 'video', 'gauge', 'speed', 'Change playback speed with validated filters.', 'registered', ['mp4', 'webm']],
            ['audio-volume', 'Volume Controller', 'audio', 'volume-2', 'volume', 'Adjust audio volume safely.', 'registered', ['mp3', 'mp4', 'webm', 'wav']],
            ['audio-normalizer', 'Audio Normalizer', 'audio', 'sliders-horizontal', 'normalize', 'Normalize loudness using FFmpeg loudnorm.', 'premium', ['mp3', 'mp4', 'webm', 'wav']],
            ['frame-rate-converter', 'Frame Rate Converter', 'video', 'frames', 'fps', 'Convert frame rate explicitly.', 'premium', ['mp4', 'webm']],
            ['video-enhancer', 'Basic Video Enhancer', 'video', 'sparkles', 'enhance', 'Apply conservative FFmpeg enhancement filters.', 'premium', ['mp4', 'webm']],
            ['thumbnail-extractor', 'Thumbnail Extractor', 'conversion', 'image', 'thumbnail', 'Extract a still image at a timestamp.', 'everyone', ['jpg', 'png', 'webp']],
            ['subtitle-embedder', 'Subtitle Tool', 'video', 'captions', 'subtitle', 'Attach an authorized subtitle file.', 'premium', ['mp4', 'mkv', 'webm']],
            ['video-to-gif', 'Video to GIF', 'conversion', 'film', 'gif', 'Create a short GIF from a permitted section.', 'registered', ['gif']],
            ['remove-audio', 'Remove Audio', 'audio', 'volume-x', 'remove_audio', 'Create a video-only copy.', 'registered', ['mp4', 'webm']],
            ['video-information', 'Video Information', 'conversion', 'info', 'information', 'Inspect media streams and metadata.', 'everyone', []],
        ];

        foreach ($definitions as $order => [$slug, $name, $category, $icon, $operation, $description, $access, $formats]) {
            $tool = AdvancedMediaTool::query()->firstOrNew(['slug' => $slug]);
            if (! $tool->exists) {
                $tool->fill(['name' => $name, 'category' => $category, 'icon' => $icon, 'operation' => $operation, 'description' => $description, 'access_mode' => $access, 'allowed_formats' => $formats, 'settings_schema' => $this->schemaFor($operation), 'is_enabled' => true, 'show_on_landing' => true, 'show_in_download_card' => true, 'sort_order' => ($order + 1) * 10])->save();
            }
        }

        $presets = [
            ['auto', 'Auto', 'settings', ['mode' => 'native']],
            ['original', 'Original quality', 'circle-dot', ['mode' => 'native']],
            ['iphone', 'iPhone', 'smartphone', ['mode' => 'device', 'width' => 1920, 'height' => 1080, 'video_codec' => 'libx264', 'audio_codec' => 'aac']],
            ['android', 'Android', 'smartphone', ['mode' => 'device', 'width' => 1920, 'height' => 1080, 'video_codec' => 'libx264', 'audio_codec' => 'aac']],
            ['windows', 'Windows', 'monitor', ['mode' => 'device', 'width' => 1920, 'height' => 1080, 'video_codec' => 'libx264', 'audio_codec' => 'aac']],
            ['mac', 'Mac', 'laptop', ['mode' => 'device', 'width' => 2560, 'height' => 1440, 'video_codec' => 'libx264', 'audio_codec' => 'aac']],
            ['tablet', 'Tablet', 'tablet', ['mode' => 'device', 'width' => 1280, 'height' => 800, 'video_codec' => 'libx264', 'audio_codec' => 'aac']],
            ['smart-tv', 'Smart TV', 'tv', ['mode' => 'device', 'width' => 1920, 'height' => 1080, 'video_codec' => 'libx264', 'audio_codec' => 'aac']],
            ['instagram', 'Instagram', 'instagram', ['mode' => 'device', 'width' => 1080, 'height' => 1920, 'video_codec' => 'libx264', 'audio_codec' => 'aac']],
            ['tiktok', 'TikTok', 'music-2', ['mode' => 'device', 'width' => 1080, 'height' => 1920, 'video_codec' => 'libx264', 'audio_codec' => 'aac']],
            ['youtube', 'YouTube', 'youtube', ['mode' => 'device', 'width' => 3840, 'height' => 2160, 'video_codec' => 'libx264', 'audio_codec' => 'aac']],
        ];
        foreach ($presets as $order => [$slug, $name, $icon, $settings]) {
            AdvancedMediaDevicePreset::query()->firstOrCreate(['slug' => $slug], ['name' => $name, 'icon' => $icon, 'settings' => $settings, 'is_enabled' => true, 'sort_order' => ($order + 1) * 10]);
            AdvancedMediaPreset::query()->firstOrCreate(['type' => 'device', 'slug' => $slug], ['name' => $name, 'icon' => $icon, 'settings' => $settings, 'value' => $slug, 'access_mode' => 'everyone', 'is_enabled' => true, 'sort_order' => ($order + 1) * 10]);
        }

        $genericPresets = [
            'compression' => [['balanced', 'Balanced', 'medium'], ['high-quality', 'High quality', 'slow'], ['small-file', 'Small file', 'fast']],
            'target_size' => [['25mb', '25 MB', '25'], ['100mb', '100 MB', '100'], ['500mb', '500 MB', '500']],
            'video_format' => [['mp4', 'MP4', 'mp4'], ['webm', 'WebM', 'webm'], ['mkv', 'MKV', 'mkv']],
            'audio_format' => [['mp3', 'MP3', 'mp3'], ['m4a', 'M4A', 'm4a'], ['wav', 'WAV', 'wav']],
            'resolution' => [['720p', '720p HD', '720p'], ['1080p', '1080p FHD', '1080p'], ['2160p', '2160p 4K', '2160p']],
            'audio_bitrate' => [['128k', '128 kbps', '128'], ['192k', '192 kbps', '192'], ['320k', '320 kbps', '320']],
            'frame_rate' => [['24', '24 fps', '24'], ['30', '30 fps', '30'], ['60', '60 fps', '60']],
            'aspect_ratio' => [['16-9', '16:9', '16:9'], ['9-16', '9:16', '9:16'], ['1-1', '1:1', '1:1']],
        ];
        foreach ($genericPresets as $type => $values) {
            foreach ($values as $order => [$slug, $name, $value]) {
                AdvancedMediaPreset::query()->firstOrCreate(['type' => $type, 'slug' => $slug], ['name' => $name, 'value' => $value, 'access_mode' => 'everyone', 'is_enabled' => true, 'sort_order' => ($order + 1) * 10]);
            }
        }

        $free = Plan::query()->where('is_free', true)->first();
        $premium = Plan::query()->where('premium_eligible', true)->where('is_free', false)->orderBy('monthly_price')->first();
        foreach (AdvancedMediaTool::all() as $tool) {
            if ($tool->plans()->exists()) {
                continue;
            }
            $plans = match ($tool->access_mode) {
                'everyone' => Plan::query()->where('is_active', true)->whereNull('archived_at')->pluck('id'),
                'premium', 'plans' => $premium ? collect([$premium->id]) : collect(),
                default => $free ? collect([$free->id]) : collect(),
            };
            $tool->plans()->sync($plans->all());
        }

        foreach (['enabled' => true, 'landing_heading' => 'Advanced Media Tools', 'landing_description' => 'Edit, convert and prepare authorized media locally.', 'max_concurrent_jobs' => 2, 'max_upload_bytes' => 1073741824, 'retention_hours' => 24] as $key => $value) {
            $settingKey = 'advanced_media_'.$key;
            if (! DB::table('advanced_media_settings')->where('key', $settingKey)->exists()) {
                DB::table('advanced_media_settings')->insert(['key' => $settingKey, 'value' => json_encode($value), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function schemaFor(string $operation): array
    {
        return match ($operation) {
            'trim' => ['start' => ['type' => 'number', 'min' => 0, 'step' => 0.1], 'end' => ['type' => 'number', 'min' => 0, 'step' => 0.1]],
            'resize' => ['width' => ['type' => 'number', 'min' => 1, 'max' => 16384], 'height' => ['type' => 'number', 'min' => 1, 'max' => 16384]],
            'crop' => ['width' => ['type' => 'number', 'min' => 1], 'height' => ['type' => 'number', 'min' => 1], 'x' => ['type' => 'number', 'min' => 0], 'y' => ['type' => 'number', 'min' => 0]],
            'speed' => ['speed' => ['type' => 'number', 'min' => 0.25, 'max' => 4, 'step' => 0.05]],
            'volume' => ['volume' => ['type' => 'number', 'min' => 0, 'max' => 4, 'step' => 0.05]],
            'fps' => ['fps' => ['type' => 'number', 'min' => 1, 'max' => 240]],
            'rotate' => ['direction' => ['type' => 'select', 'options' => ['90', '180', '270', 'flip-horizontal', 'flip-vertical']]],
            default => [],
        };
    }
}
