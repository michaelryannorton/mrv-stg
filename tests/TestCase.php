<?php

namespace Tests;

use App\Support\Safety\SafetySettings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Collecting a feed writes its responses to private storage; a test must not leave them there.
        Storage::fake('local');

        // The limits on how fast a new account may post would trip tests that post many times in a row as a fresh
        // account. Tests of the limits themselves ask for the real values with useRealPostingLimits().
        config(['safety.limits.tiers' => array_map(
            fn () => array_fill_keys(['topic', 'reply', 'photo'], ['burst' => 1000, 'refill_seconds' => 1, 'per_hour' => 100000, 'per_day' => 100000]),
            array_flip(['new', 'established', 'trusted']),
        )]);
    }

    /** Puts back the posting limits the site starts with, for a test of the limits. */
    protected function useRealPostingLimits(): void
    {
        config(['safety.limits.tiers' => (require base_path('config/safety.php'))['limits']['tiers']]);
        SafetySettings::forget();
    }
}
