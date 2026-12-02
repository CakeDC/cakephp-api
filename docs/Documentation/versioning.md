## Versioning


The cakephp-api supports versioning which allows for better management of features or plugins compatibility.

Cakephp-api use URL versioning. With a default semantic style like v1, v2, v3

**With versioning:** _www.example.com/api/**v2**/users_

**Without versioning:** *www.example.com/api/users*



## Enable versioning:

To enable it, you just need to turn true the configuration in the `config/api.php` 

```'useVersioning' => true,```

## Version classes and options

- A version class lives in `src/Service/<version>/`, for example `App\Service\v2\ArticlesService` in `src/Service/v2/ArticlesService.php`.
- A version without its own class for a service is served by the unversioned class (`App\Service\ArticlesService`), and only then by `Api.ServiceFallback`.
- With `Api.defaultVersion` set (a number without the prefix, such as `1`), a URL without a version is served as that version.
- A service reads `Api.Service.<version>.<service>` and `Api.Service.<version>.default`. The default version, and a version without its own service class, also read the unversioned `Api.Service.<service>` keys; keys under the version win. See [Configuration](configuration.md) and [Upgrading](upgrading.md#versioning).

### Testing

If you want to use versioning on testing. Enable it in the  `tests/Config/api.php`

```'useVersioning' => true,```
