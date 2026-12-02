API Plugin for CakePHP
======================

[![CI](https://github.com/CakeDC/cakephp-api/actions/workflows/ci.yml/badge.svg)](https://github.com/CakeDC/cakephp-api/actions/workflows/ci.yml)
[![Downloads](https://poser.pugx.org/CakeDC/cakephp-api/d/total.png)](https://packagist.org/packages/CakeDC/cakephp-api)
[![Latest Version](https://poser.pugx.org/CakeDC/cakephp-api/v/stable.png)](https://packagist.org/packages/CakeDC/cakephp-api)
[![License](https://poser.pugx.org/CakeDC/cakephp-api/license.svg)](https://packagist.org/packages/CakeDC/cakephp-api)

The **CakePHP-API** Plugin allows to easily expose a versioned API in a few lines of code.

Versions and branches
---------------------

Two versions are maintained and receive security fixes: 14.x for CakePHP 5 and 11.x for CakePHP 4. All other versions are end of life: they receive no fixes, including security fixes, so upgrade to a maintained version. For the two maintained versions, the CakePHP and PHP columns are the minimum versions that the release and its dependencies require. For the end-of-life rows they are the CakePHP major version and the lowest PHP version in the group.

| Version | Branch | CakePHP | PHP | Notes |
| :-----: | :----- | :-----: | :-: | :---- |
| 14.0.0 | [14.x-cake5.4](https://github.com/cakedc/cakephp-api/tree/14.x-cake5.4) | ^5.4 | >= 8.3 | Active. The only maintained version for CakePHP 5. [Upgrading from 13.x or 12.x](docs/Documentation/upgrading.md) |
| 11.1.3 | [11.next-cake4.5](https://github.com/cakedc/cakephp-api/tree/11.next-cake4.5) | ^4.5 | >= 7.4 | Security fixes. The only maintained version for CakePHP 4. CakePHP 4.5 is required through `cakedc/users` ^13 |
| 13.x, 12.x, 10.x | | 5.x | >= 8.1 | End of life. Upgrade to 14.x |
| 9.x, 8.x | | 4.x | >= 7.2 | End of life. Upgrade to 11.x |
| 7.x and older | | 3.x | >= 5.4.16 | End of life |

The releases of the versions that are end of life stay available through their [tags](https://github.com/CakeDC/cakephp-api/tags).

Documentation
-------------

For documentation, see the [Docs](docs/index.md) directory of this repository. Upgrading from 13.x or 12.x: see [Upgrading to 14.x](docs/Documentation/upgrading.md). For upgrades from 12.x, a [Rector set](docs/Documentation/upgrading.md#automated-upgrade-with-rector) renames the members that lost their leading underscore and adds the native types your overrides need.

Support
-------

For bugs and feature requests, please use the [issues](https://github.com/CakeDC/cakephp-api/issues) section of this repository.

Commercial support is also available, [contact us](https://cakedc.com/contact) for more information.

Contributing
------------

This repository follows the [CakeDC Plugin Standard](https://cakedc.com/plugin-standard). If you'd like to contribute new features, enhancements or bug fixes to the plugin, please read our [Contribution Guidelines](https://cakedc.com/contribution-guidelines) for detailed instructions.

License
-------

Copyright 2016-2026 Cake Development Corporation (CakeDC). All rights reserved.

Licensed under the [MIT](https://www.opensource.org/licenses/mit-license.php) License. Redistributions of the source code included in this repository must retain the copyright notice found in each file.
