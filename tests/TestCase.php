<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\UserTestBuilder;

abstract class TestCase extends BaseTestCase
{
    protected function userFactory(): UserTestBuilder
    {
        return new UserTestBuilder();
    }
}
