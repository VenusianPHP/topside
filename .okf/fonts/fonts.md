---
type: Module
title: Fonts and text
description: How an application lists a font, sets a line or a paragraph in it and draws it, and who draws the text on a CPU painter and on a graphics card.
resource: src/Surface/Fonts/
tags: [fonts, text]
status: draft
generated: { by: claude-opus/5.6, at: 2027-01-02T02:00:00Z }
sources:
  - id: text
    resource: src/Surface/Fonts/Text.php
    title: Text
  - id: repository
    resource: src/Surface/Fonts/FontRepository.php
    title: FontRepository
  - id: manager
    resource: src/Surface/Fonts/TextSettingManager.php
    title: TextSettingManager
  - id: config
    resource: config/fonts.php
    title: config/fonts.php
---

This is text an application draws itself, in a command buffer. The text of a label, a button or a field is the toolkit's and uses none of it.

# Put words on a surface

Put the font's file in `storage/fonts` and list it in `config/fonts.php` under a name of your own:

```php
'fonts' => [
    'body' => ['file' => 'Inter-Regular.ttf'],
],
```

Set a line, then draw it. `$y` is the baseline, so a line that is to sit at the top of a box goes `ascent()` below it:

```php
use Surface\Fonts\Text;

$line = Text::line('Hello, Saturn', 'body', 28.0);

if (!is_null($line)) {
    $buffer->glyphs($line, 40.0, 40.0 + $line->ascent(), 0xFFFFCC00);
}
```

Keep the line and draw it again for as long as its words, font and size are the same. Setting it is the costly part, and a painter keeps what it made for a line it has seen.

# Which fonts there are

Only the fonts `fonts.fonts` lists. The name is yours, and each entry says where the file is:[^config]

| Entry | The file is |
|---|---|
| `'body' => ['file' => 'Inter-Regular.ttf']` | in the first folder of `fonts.paths` that has it, `storage/fonts` unless you change it. A path that begins with `/` is taken as it is |
| `'menu' => ['file' => 'Menlo.ttc', 'face' => 1]` | the same, and the second face of that collection |
| `'heading' => ['family' => 'Helvetica:bold']` | whatever the system has for that family |
| `'Helvetica' => []` | whatever the system has for the entry's own name |

The last two need a font finder: a package that asks the system, named in `FONT_FINDER`. The same finder is asked when a listed `file` is in none of the folders. When the system has no such family and offers another in its place, that one is used and the log says which.[^repository]

A kernel that opens a window or a display finds every listed font before it opens, and opens each in the library that sets the text. A font that is missing, or that the library refuses, is in the log at boot.

# Measure and place

| You have | Measures | To place it |
|---|---|---|
| `Text::line($text, $font, $size)` | `advance()`, `ascent()`, `descent()` | its box is `advance()` wide and `ascent() + descent()` tall |
| `Text::paragraph($text, $font, $size, $width, $align)` | `width()`, `height()`, `lines()`, `ascent()` | its box is `width()` by `height()`, and `$y` is the first line's baseline, `ascent()` below the top |

A paragraph is broken into lines no wider than `$width`. `TextAlign` places each line across it, left unless you say otherwise, and a line break in the text ends a line. Not every library breaks lines: with one that does not, `Text::paragraph()` answers null and logs it.[^text]

# Who sets it and who draws it

| The painter | Sets the text | Draws it |
|---|---|---|
| a CPU library with a font engine | that library | that library |
| one that draws with shaders | the package `painting.text` names, `PAINTING_TEXT_LIBRARY` in `.env` | the graphics card, from the shapes of the glyphs that package hands over |

- A painting library that sets its own text never reads `painting.text`.[^manager]
- A painter with shaders needs a package that supplies shapes. With one that does not, or with none, it draws no text and logs why once.
- No default is chosen for you: Topside names no text library.

What a package does to be one is in [Glyph shapes](/fonts/glyph-shapes.md).

# When nothing shows

`Text::line()` and `Text::paragraph()` answer null and log the reason. They do not throw.

| The log says | Do this |
|---|---|
| `Font [x] is not loaded` | list `x` in `fonts.fonts`, or look for the line from boot that says why its file was not found |
| `no font finder is online` | put the file in a folder of `fonts.paths`, or install a font finder and name it in `FONT_FINDER` |
| `config.painting.default names no painting library` | set `DEFAULT_PAINTING_ENGINE` |
| `config.painting.text names [x], but no package has added` | install the package that adds `x`, or correct the name |
| `Painter [x] drew no text` | the line goes on to say what was missing: a text package that supplies shapes, or a font shader that compiled |

[^text]: Text
[^repository]: FontRepository
[^manager]: TextSettingManager
[^config]: config/fonts.php
