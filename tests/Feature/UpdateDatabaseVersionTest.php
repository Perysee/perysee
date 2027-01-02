<?php

/**
 * This file is part of Perysee.
 *
 * Copyright (C) 2026 Matteo Ribardière
 * SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception
 *
 * Perysee is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3, with the
 * Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
 */

namespace Tests\Feature;

use App\Updates\Preflight;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpdateDatabaseVersionTest extends TestCase
{
    private function staged(?string $series): string
    {
        $staged = $this->installationDirectory.'/staged';
        mkdir($staged.'/app/Installation', 0700, true);
        if ($series !== null) {
            file_put_contents($staged.'/app/Installation/DatabaseVersion.php', "<?php\nfinal class DatabaseVersion\n{\n    public const SERIES = [{$series}];\n}\n");
        }

        return $staged;
    }

    /** @return array<string, array{0: ?string, 1: string, 2: bool}> */
    public static function servers(): array
    {
        return [
            'a series the release supports' => ["'11.4', '11.8'", '11.4.8-MariaDB-ubu2404', true],
            'a series the release dropped' => ["'11.4', '11.8'", '10.11.9-MariaDB', false],
            'a rolling release' => ["'11.4', '11.8'", '11.6.2-MariaDB', false],
            'MySQL' => ["'11.4', '11.8'", '8.4.2', false],
            'a release without the list falls back on the installed one' => [null, '10.11.9-MariaDB', true],
            'the fallback refuses an old server' => [null, '10.6.21-MariaDB', false],
        ];
    }

    #[DataProvider('servers')]
    public function test_the_server_is_checked_against_what_the_new_release_supports(?string $series, string $version, bool $accepted): void
    {
        $problem = app(Preflight::class)->databaseProblem($this->staged($series), $version);

        if ($accepted) {
            $this->assertNull($problem);
        } else {
            $this->assertStringContainsString($version, (string) $problem);
            $this->assertStringContainsString('MariaDB', (string) $problem);
        }
    }

    public function test_the_preflight_refuses_an_update_on_a_server_the_release_does_not_support(): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Needs a MariaDB connection.');
        }
        $staged = $this->staged("'99.9'");
        $archive = $this->installationDirectory.'/a.zip';
        file_put_contents($archive, 'x');

        $problems = app(Preflight::class)->problems($staged, $archive, $this->installationDirectory, $this->installationDirectory.'/previous', '999.0.0');

        $this->assertStringContainsString('supports MariaDB 99.9', implode("\n", $problems));
    }
}
