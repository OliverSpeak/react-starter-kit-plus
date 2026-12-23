<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class DisposableDatabaseTest extends TestCase
{
    #[TestWith([':memory:'])]
    #[TestWith(['test'])]
    #[TestWith(['testing'])]
    #[TestWith(['app_test'])]
    #[TestWith(['app-tests'])]
    #[TestWith(['APP_TEST'])]
    #[TestWith(['app_test_1'])]
    #[TestWith(['/srv/app/database/testing.sqlite'])]
    public function test_test_databases_may_be_wiped(string $database): void
    {
        $this->assertTrue(self::isDisposableDatabase($database));
    }

    #[TestWith([''])]
    #[TestWith(['laravel'])]
    #[TestWith(['latest'])]
    #[TestWith(['app_latest'])]
    #[TestWith(['contest'])]
    #[TestWith(['testimonials'])]
    #[TestWith(['/srv/app/database/latest.sqlite'])]
    #[TestWith(['/srv/test/database/database.sqlite'])]
    public function test_other_databases_are_refused(string $database): void
    {
        $this->assertFalse(self::isDisposableDatabase($database));
    }
}
