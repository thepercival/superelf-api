---
description: 'SuperElf workspace map and business-rule documentation workflow'
applyTo: '**'
---

# SuperElf workspace

The workspace contains separate repositories. Make changes in the owning
repository and check its instructions and working tree first:

- `superelf-api`: PHP API, SuperElf domain, synchronizers, Doctrine mappings,
  administrative CLI and business-rule documentation.
- `superelf-frontend`: Angular client and presentation of SuperElf data.
- `php-sports`: shared sports domain.
- `php-sports-helpers`: shared sports types and helpers.
- `php-sports-import`: sports data import.
- `php-sports-planning`: sports planning domain.
- `php-sports-scheduler`: sports scheduling.

For SuperElf tasks, consult the relevant sections of
[`superelf-api/README.md`](../../README.md) and the existing
[API workspace guidelines](../copilot-instructions.md). Trace the relevant code
and data before assuming the documentation describes the current implementation.
The API uses Composer dependencies: check whether a shared package is copied or
linked before validating changes across repositories; do not edit `vendor` as
the source of a fix.

Maintain the README as the shared, evolving reference for business rules.
When the user establishes or changes a rule, update the relevant documentation
alongside the work. Clearly distinguish implemented behavior, agreed future
behavior and unresolved decisions; ask rather than inventing ambiguous rules.
Use a short concrete example when explaining a domain choice.
