# Contributing to RunDef

Thanks for contributing. RunDef is maintained by Gerardo Hess and is distributed under the GNU Affero General Public License, version 3 (AGPL-3.0-only).

## Authorship and licensing

By submitting a pull request or contribution, you confirm that you have the right to submit the content, that it is original or compatible with its licenses, and that it may be distributed under AGPL-3.0-only. Contributions remain attributed to their authors; no general copyright assignment is required.

1. Create a branch from `main`.
2. Keep universal runtime capabilities separate from application definitions.
3. Do not add application-specific business logic to the core.
4. Add or update tests when changing behavior.
5. Run `python3 scripts/test_isolated.py` and PHP 8.2 syntax checks before opening a pull request. The runner requires Python 3 and local administrative access through `sudo -n mysql` to create and remove its disposable database and user. Do not run the scripts in `tests/` directly against an installation containing real data.
6. Document changes to the model, migrations, and compatibility.

Changes should be reviewable, traceable, and compatible with existing installations.

## Copyright notice

The main project is copyrighted by:

```text
Copyright (C) 2026 Gerardo Hess
```

Files incorporated from third parties retain their own notices and license terms.
