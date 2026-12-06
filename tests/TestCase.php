<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    /** Files written during a test (signatures, photos, attachments) never touch the real storage folder. */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }
}
