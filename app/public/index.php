<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Http\Router;

(new Router())->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
