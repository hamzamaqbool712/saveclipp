<?php

namespace Tests\Unit;

use App\Services\DownloadErrorPresenter;
use PHPUnit\Framework\TestCase;

class DownloadErrorPresenterTest extends TestCase
{
    public function test_error_messages_are_classified_without_claiming_unverified_reasons(): void
    {
        $presenter = new DownloadErrorPresenter;

        $this->assertSame('private_video', $presenter->classify('Private video is not permitted.'));
        $this->assertSame('age_restricted', $presenter->classify('Age-restricted video is not permitted.'));
        $this->assertSame('drm_protected', $presenter->classify('DRM-protected content is not permitted.'));
        $this->assertSame('engine_unavailable', $presenter->classify('The download engine is unavailable.'));
        $this->assertSame('processing_failure', $presenter->classify('FFmpeg could not create the requested resolution.', 'download'));
    }

    public function test_explicit_codes_are_preserved(): void
    {
        $defaults = DownloadErrorPresenter::defaults()['restricted_video'];

        $this->assertFalse($defaults['retryable']);
        $this->assertSame('shield-ban', $defaults['icon']);
    }

    public function test_dynamic_mix_failures_are_specific_and_retryable(): void
    {
        $presenter = new DownloadErrorPresenter;

        $error = DownloadErrorPresenter::defaults()['dynamic_mix_unsupported'];

        $this->assertSame('dynamic_mix_unsupported', $presenter->classify('This dynamic mix could not be retrieved as a playlist snapshot.'));
        $this->assertTrue($error['retryable']);
        $this->assertSame('Try Again', $error['action_label']);
    }
}
