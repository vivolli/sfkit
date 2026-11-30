<?php

declare(strict_types=1);

namespace SfKit\Laravel;

use Illuminate\Support\Facades\Facade as BaseFacade;
use SfKit\Salesforce;

/** @mixin Salesforce */
final class Facade extends BaseFacade
{
    protected static function getFacadeAccessor(): string
    {
        return Salesforce::class;
    }
}
