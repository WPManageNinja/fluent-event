<?php

namespace FluentEvent\App\Utils;

use FluentEvent\Framework\Support\Facade;

// A real class: for a facade it cannot find, the framework writes a PHP class into uploads and loads it from there.
class DB extends Facade
{
    protected static function getFacadeAccessor()
    {
        return 'db';
    }
}
