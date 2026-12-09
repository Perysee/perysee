<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\Website;

/**
 * The product name an e-mail signs with: the brand a module gives the site (or the instance when there is no site),
 * else the application name.
 */
final class BrandName
{
    public function __construct(private ModuleExtensions $extensions) {}

    public function for(?Website $site): string
    {
        $name = $this->extensions->branding($site)['name'];

        return $name !== ModuleExtensions::DEFAULT_BRANDING['name'] ? $name : (string) config('app.name');
    }
}
