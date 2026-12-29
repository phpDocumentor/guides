..  include:: /include.rst.txt

===============
Mono repository
===============

This project uses a mono repository approach. This means that all the
development happens in a single repository, later split into multiple
repositories for distribution.

Consequences:

- The mono repository is not installable as a Composer package, and its
  ``composer.json`` file is not even valid because there is no package
  name. Its purpose is to help installing development dependencies, and
  dependencies of each component.
- The ``require`` section of the root ``composer.json`` file should only
  contain the list of the components.
- The ``autoload-dev`` section of the root ``composer.json`` file should
  make all the components's test support code available.
- The ``require-dev`` section of the root ``composer.json`` file of
  components should only be used to mention optional dependencies, and
  not actual development dependencies.
- Issues and pull requests should be opened in the mono repository, and
  not in the component repositories.

The components are located under the ``packages`` directory.

Preparing the Guides 2.x release
================================

Before releasing Guides 2.0, add Composer ``conflict`` rules to the 2.x
packages for Guides components earlier than ``1.10.0``. Older component
releases may already declare compatibility with Guides 2.x, so tightening
the constraints on the 1.x branch alone cannot prevent Composer from
installing an incompatible combination.

