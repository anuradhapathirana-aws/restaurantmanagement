<?php

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Pest setup
|--------------------------------------------------------------------------
| Feature tests boot the Laravel app through Tests\TestCase. Unit and Arch
| tests stay plain and fast. Existing PHPUnit-style test classes keep working.
*/

pest()->extend(TestCase::class)->in('Feature');
