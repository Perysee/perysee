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

namespace Tests\Unit;

use App\Backups\SqlStatements;
use PHPUnit\Framework\TestCase;

class SqlStatementsTest extends TestCase
{
    /** @return list<string> */
    private function split(string $sql): array
    {
        $stream = fopen('php://memory', 'w+b');
        fwrite($stream, $sql);
        rewind($stream);

        return iterator_to_array(SqlStatements::read($stream), false);
    }

    public function test_separators_inside_quotes_and_comments_do_not_split(): void
    {
        $sql = "-- a header; with a separator\nINSERT INTO `a;b` VALUES ('x;\\'y;', \"z;\"\";\", 'multi\nline;\n');\n# another; one\n/* block;\n comment */\nSELECT 1; SELECT '--not a comment', '/*';\n";

        $this->assertSame([
            "INSERT INTO `a;b` VALUES ('x;\\'y;', \"z;\"\";\", 'multi\nline;\n')",
            'SELECT 1',
            "SELECT '--not a comment', '/*'",
        ], $this->split($sql));
    }

    public function test_executable_comments_are_statements_and_the_sandbox_line_is_dropped(): void
    {
        $sql = "/*M!999999\\- enable the sandbox mode */ \n/*!40101 SET NAMES utf8mb4 */;\n/*M!100616 SET @a=0 */;\n";

        $this->assertSame(['/*!40101 SET NAMES utf8mb4 */', '/*M!100616 SET @a=0 */'], $this->split($sql));
    }

    public function test_the_delimiter_of_a_trigger_is_followed(): void
    {
        $sql = "DELIMITER ;;\nCREATE TRIGGER t BEFORE INSERT ON a FOR EACH ROW BEGIN SET @x=1; SET @y=2; END ;;\nDELIMITER ;\nSELECT 1;\n";

        $this->assertSame(['CREATE TRIGGER t BEFORE INSERT ON a FOR EACH ROW BEGIN SET @x=1; SET @y=2; END', 'SELECT 1'], $this->split($sql));
    }

    public function test_a_dump_cut_in_the_middle_of_a_statement_is_refused(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->split("SELECT 1;\nINSERT INTO a VALUES ('unfinished");
    }
}
