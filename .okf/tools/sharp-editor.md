---
type: Tool
title: Sharp editor extension
description: The Cursor and VS Code extension in editors/sharp that highlights .sharp.php views, held to what the Sharp compiler accepts; how to build and install it.
resource: editors/sharp/
tags: [tools, editor, sharp, grammar]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: manifest
    resource: editors/sharp/package.json
    title: Extension manifest
  - id: build
    resource: editors/sharp/build.php
    title: build.php
  - id: emitter
    resource: src/Surface/Toolkits/Views/Sharp/ElementEmitter.php
    title: ElementEmitter
---

# What it is

`sharp` 0.1.1, "Sharp (Venusian Topside)": a TextMate grammar (`syntaxes/sharp.tmLanguage.json`) and language configuration (folding, brackets, indenting) for `*.sharp.php`. It is export-ignored, so it never ships in the Composer package.[^manifest]

# Held to the compiler

- Built-in tags are exactly the keys of `ElementEmitter::$elementAttributes`; any other PascalCase tag shows as a component.[^emitter]
- `<b>` and `<span color="…">` are valid inline tags; other lowercase tags are marked as errors.
- Single-quoted attribute values are marked invalid; Sharp has no `@php`, `@{{` or `@@`.

When the compiler gains a tag or form, the grammar changes with it and every real template is re-tokenized with no error marks.

# Build and install

```
php editors/sharp/build.php
cursor --install-extension editors/sharp/sharp-0.1.1.vsix
```

`build.php` packs the folder into `sharp-<version>.vsix` (ignored by git), escaping what it writes into the manifest. Bump `version` in `package.json` so the editor tells a new build from the installed one.[^build]

[^manifest]: Extension manifest
[^build]: build.php
[^emitter]: ElementEmitter
