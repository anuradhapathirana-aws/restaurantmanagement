<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Pest setup
|--------------------------------------------------------------------------
| Feature tests boot the Laravel app through Tests\TestCase, each in a rolled-back
| transaction on the test database (phpunit.xml). Unit and Arch
| tests stay plain and fast. Existing PHPUnit-style test classes keep working.
*/

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
