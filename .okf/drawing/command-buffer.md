---
type: Module
title: Command buffer
description: CommandBuffer records the fifteen DrawingCommands and the drawer command as one flat list, finishes once, and plays onto any receiver; its refusals and the classes around it.
resource: src/Surface/Drawing/CommandBuffer.php
tags: [drawing, commands, recording]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-12T05:00:53Z }
sources:
  - id: design
    resource: designs/command-buffer.md
    title: Command buffer design
  - id: commands
    resource: src/Surface/Contracts/Drawing/Commands/DrawingCommands.php
    title: DrawingCommands
  - id: drawer
    resource: src/Surface/Contracts/Drawing/Commands/DrawerCommands.php
    title: DrawerCommands
---

# The commands

`DrawingCommands` is shared by everything that records, draws or prints them: `paint`, `fillRect`, `fill`, `stroke`, `glyphs`, `drawImage`, `mask`, `drawBuffer`, `save`, `restore`, `transform`, `clipRect`, `clipPath`, `beginLayer`, `endLayer`.[^commands]

What they refer to are value objects in `Surface\Contracts\Drawing\Commands`: `Path` (built with `PathBuilder`), `Stroke`, `Matrix`, `Rect`, the `Source` kinds (`LinearGradient`, `RadialGradient`, `ImagePattern`, a colour as an int), `Image`, `GlyphRun`, and the enums `BlendMode`, `FillRule`, `Spread`, `StrokeCap`, `StrokeJoin`, `ImageFilter`.

**The sixteenth command** is `drawWith($drawer, $values)`, in a contract of its own, `DrawerCommands`: the painter is handed to the drawer of that name where it runs, in order with the commands around it.[^drawer] It is apart from `DrawingCommands` so a class written against the fifteen still loads. `CommandBuffer`, `CommandDump` and the abstract painter take it; a recording played onto anything else leaves it out.

- **Recorded** as `Command::DRAW_WITH` and one `DrawerCall`, the name and the values. A recording that holds one is taken to paint its whole clip, since what a drawer draws is not known to it. A drawer with no name is refused.
- **Compared** by the name and the values as bytes. **Dumped** as `draw-with <name> values=<length>`.
- **Values** are the drawer's own block for the frame, packed as the drawer lays it out. Data too large for a string is named in it by address, on the caller's word that the memory does not change while a recording holds it.

See [routing](../painting/routing.md) for the drawer itself.

# CommandBuffer

Implements `DrawingCommands` and `RecordedCommands`. It holds no pixels and knows no engine.[^design]

| Call | Does |
|---|---|
| `finish()` | ends recording; open layers and saves are closed |
| `status()` | `RECORDING` or `FINISHED` |
| `play(DrawingCommands $onto)` | calls the matching method of `$onto` for each command, in order |
| `count()`, `equals()` | size; same list and equal tables |

- A finished buffer never changes. New content is a new buffer, so a painter can cache what it built from one in a `WeakMap` keyed by it.
- `play()` is the only reader of the list layout.
- A nested buffer (`drawBuffer`) must be finished, so a buffer cannot contain itself; a receiver draws it between its own `save()` and `restore()`.

# Refusals

Misuse throws `CommandBufferException` and leaves the buffer as it was: drawing on a finished buffer, playing a recording one, an unmatched `restore()` or `endLayer()`, a colour outside `0` to `0xFFFFFFFF`.[^design]

# Other classes

`CommandDump` prints a buffer as text; `PathDasher` turns a dashed stroke into paths for a library that cannot dash.

[^design]: Command buffer design
[^commands]: DrawingCommands
