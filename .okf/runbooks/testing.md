---
type: Runbook
title: Testing
description: The Pest suite in a workbench built from tracked files, beside the local framework as a path repository; zhp with pcov off, and CI.
resource: tests/
tags: [topside, pest]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-01T00:08:09Z }
sources:
  - id: pest
    resource: tests/Pest.php
    title: tests/Pest.php
  - id: ci
    resource: .github/workflows/tests.yml
    title: tests.yml
---

# Steps

* Each test gets a fresh framework core with topside registered and the fake toolkit installed and selected; nothing touches a native toolkit.[^pest]
* Workbench, never the repo root: the tracked files, `git clone <topside> <scratch>/venusian/topside` (`git archive` leaves `tests/` out, by `.gitattributes`), beside a link `<scratch>/venusian/framework` to the framework checkout.
* In the workbench: `composer config repositories.framework '{"type": "path", "url": "../framework"}'`, then `composer update`. Without the path repository the suite runs against the framework published on Packagist, not the local one. The same for the GPIO contracts the panel tests load, from the scrapyard-io framework checkout: `composer config repositories.gpio '{"type": "path", "url": "<scrapyard-io framework>/src/GeneralPurposeIO/Contracts", "options": {"versions": {"gpio/contracts": "0.11.0"}}}'`, then `composer update gpio/contracts`.
* Mac: `XDEBUG_MODE=off zhp -d pcov.enabled=0 vendor/bin/pest tests/Unit`.
* After: delete the workbench. A run leaves nothing in the repository.
* CI: `tests.yml` checks out topside alone, builds the platform's loop waiter extension with PIE, runs `composer update` against Packagist and then `vendor/bin/pest`, on PHP 8.4 and 8.5, NTS and ZTS, on macOS and Linux arm64 and x86.[^ci]

[^pest]: tests/Pest.php
[^ci]: tests.yml
