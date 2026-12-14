# Stargazer Reference Templates Fixture

Copied from `dev/apps/stargazer/stargazer0_11/resources/` (32 `.sharp.php` templates) for Gate G1 and Gate G2 verification.

## Edits from upstream (repository coding rules only)

Per `designs/toolkits-views.md`, only repository-rule edits were applied:

- Class-level `const` declarations in `@script` blocks were converted to `static` properties (and `self::NAME` references updated to `self::$NAME`, with property default initializers set to their literal values where PHP requires constant expressions):
  - `apod/index.sharp.php`: `FILTERS`, `ALL`, `FAVORITES`, `DISCOVERED`, `ROW_HEIGHT`, `FIRST_ROWS`, `OVERSCAN`
  - `library/index.sharp.php`: `KINDS`, `ROW_HEIGHT`, `FIRST_ROWS`
  - `search/index.sharp.php`: `KINDS`, `ROW_HEIGHT`, `FIRST_ROWS`
  - `settings/index.sharp.php`: `MADE_BY`, `WEBSITE`
  - `settings/timezone.sharp.php`: `INTRO`
  - `components/search-bar.sharp.php`: `KINDS`, `ICONS`
  - `components/library-drawer.sharp.php`: `FIRST_HEIGHT`, `LEAST_HEIGHT`, `UNDER_FRAME`
  - `components/story-drawer.sharp.php`: `FIRST_WIDTH`
- Enum case uppercased to match repository rules:
  - `settings/api-key.sharp.php`: `AlertStyle::Warning` -> `AlertStyle::WARNING`
- `<Video>` tags in `components/story-drawer.sharp.php` and `components/library-drawer.sharp.php` are kept intact so mounting exercises the unregistered-primitive path.
