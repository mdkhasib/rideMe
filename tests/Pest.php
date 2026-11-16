<?php

use Database\Seeders\ReferenceSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

require_once __DIR__.'/Helpers.php';

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        // Every test starts on Monday 16 November 2026 at 06:00 with roles and reference data in place.
        $this->travelTo(Carbon::parse('2026-11-16 06:00:00'));
        $this->seed([RoleSeeder::class, ReferenceSeeder::class]);
    })
    ->in('Feature');
