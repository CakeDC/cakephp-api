<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Webauthn\AuthenticateAdapter;

class CustomAuthenticateAdapter extends AuthenticateAdapter
{
    protected $request;
}

?>
-----
<?php

namespace CakeDC\Api\Test\TestCase\Rector\Fixture;

use CakeDC\Api\Webauthn\AuthenticateAdapter;

class CustomAuthenticateAdapter extends AuthenticateAdapter
{
    protected \Cake\Http\ServerRequest $request;
}

?>
