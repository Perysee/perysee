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

use App\Goals\PathMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PathMatcherTest extends TestCase
{
    /** @return array<string, array{string, string, string, bool}> */
    public static function cases(): array
    {
        return [
            'exact equal' => ['exact', '/thanks', '/thanks', true],
            'exact is strict' => ['exact', '/thanks', '/thanks/', false],
            'exact ignores stars' => ['exact', '/a/*', '/a/b', false],
            'prefix itself' => ['prefix', '/blog', '/blog', true],
            'prefix below' => ['prefix', '/blog/', '/blog/post', true],
            'prefix is a string prefix' => ['prefix', '/blog', '/blogroll', true],
            'prefix other' => ['prefix', '/blog/', '/shop/blog/', false],
            'prefix keeps % literal' => ['prefix', '/100%', '/100%25', true],
            'prefix keeps % literal, not a joker' => ['prefix', '/a%b', '/axxb', false],
            'prefix keeps _ literal' => ['prefix', '/a_b', '/axb', false],
            'wildcard one segment' => ['wildcard', '/thanks/*', '/thanks/order', true],
            'wildcard several segments' => ['wildcard', '/thanks/*', '/thanks/a/b', true],
            'wildcard trailing slash' => ['wildcard', '/thanks/*', '/thanks/order/', true],
            'wildcard needs a segment' => ['wildcard', '/thanks/*', '/thanks/', false],
            'wildcard needs a segment, no slash' => ['wildcard', '/thanks/*', '/thanks', false],
            'wildcard in the middle' => ['wildcard', '/products/*/reviews', '/products/shoes/reviews', true],
            'wildcard in the middle, deeper' => ['wildcard', '/products/*/reviews', '/products/men/shoes/reviews', true],
            'wildcard in the middle, wrong end' => ['wildcard', '/products/*/reviews', '/products/shoes/specs', false],
            'wildcard anchored at the start' => ['wildcard', '/products/*', '/fr/products/a', false],
            'wildcard keeps _ literal' => ['wildcard', '/a_b/*', '/axb/c', false],
            'wildcard keeps regex characters literal' => ['wildcard', '/a.b/*', '/axb/c', false],
            'unknown mode never matches' => ['regex', '/.*', '/a', false],
        ];
    }

    #[DataProvider('cases')]
    public function test_matches(string $mode, string $pattern, string $path, bool $expected): void
    {
        $this->assertSame($expected, PathMatcher::matches($mode, $pattern, $path));
    }

    public function test_like_patterns_escape_jokers_with_an_exclamation_mark(): void
    {
        $this->assertNull(PathMatcher::like('exact', '/a'));
        $this->assertSame('/100!%!_x!!%', PathMatcher::like('prefix', '/100%_x!'));
        $this->assertSame('/p!_1/%/reviews', PathMatcher::like('wildcard', '/p_1/*/reviews'));
    }

    /** The SQL pre-filter must keep every path the matcher accepts: it is a superset, the matcher decides. */
    #[DataProvider('cases')]
    public function test_the_like_pattern_keeps_every_match(string $mode, string $pattern, string $path, bool $expected): void
    {
        $like = PathMatcher::like($mode, $pattern);
        if (! $expected || $like === null) {
            $this->assertTrue(true);

            return;
        }
        $regex = '/^'.preg_replace_callback('/!(.)|%|_|[^!%_]+/s', fn (array $m): string => match (true) {
            isset($m[1]) && $m[1] !== '' => preg_quote($m[1], '/'),
            $m[0] === '%' => '.*',
            $m[0] === '_' => '.',
            default => preg_quote($m[0], '/'),
        }, $like).'$/s';
        $this->assertMatchesRegularExpression($regex, $path);
    }

    public function test_a_wildcard_pattern_has_stars_only_as_whole_segments(): void
    {
        $this->assertTrue(PathMatcher::validPattern('wildcard', '/a/*/b/*'));
        $this->assertFalse(PathMatcher::validPattern('wildcard', '/a*'));
        $this->assertFalse(PathMatcher::validPattern('wildcard', '/a/b'));
        $this->assertTrue(PathMatcher::validPattern('prefix', '/a*'));
        $this->assertFalse(PathMatcher::validPattern('regex', '/a'));
    }
}
