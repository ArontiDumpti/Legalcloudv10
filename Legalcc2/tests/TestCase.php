<?php

namespace Tests;

use App\Models\Organization;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Each test boots a fresh application, so the listener must be registered again.
        // Suites that omit a plan keep Pro behavior. Production still defaults to Free.
        Organization::creating(function (Organization $organization): void {
            if ($organization->getAttribute('plan') === null || $organization->getAttribute('plan') === '') {
                $organization->plan = 'pro';
            }
        });
    }
}
