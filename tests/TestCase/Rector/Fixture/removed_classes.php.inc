<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

class Bootstrap
{
    public function middleware(): array
    {
        return [\CakeDC\Api\Middleware\RequestHandlerMiddleware::class, new \CakeDC\Api\Plugin()];
    }
}

?>
-----
<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

class Bootstrap
{
    public function middleware(): array
    {
        return [\Cake\Http\Middleware\BodyParserMiddleware::class, new \CakeDC\Api\ApiPlugin()];
    }
}

?>
