---
type: Module
title: Pixel muxing
description: How a painter's pixels reach a host that shows another format — the converter contract, the manager and router that choose drivers or a chain of them, and the muxer a surface keeps.
resource: src/Surface/Muxing/Muxing.php
tags: [muxing, pixels, formats, manager, drivers]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-14T23:30:00Z }
sources:
  - id: contract
    resource: src/Surface/Contracts/Muxing/PixelConverter.php
    title: PixelConverter and PixelConversion
  - id: router
    resource: src/Surface/Muxing/PixelMuxingRouter.php
    title: PixelMuxingRouter
  - id: muxer
    resource: src/Surface/Muxing/SurfaceMuxer.php
    title: SurfaceMuxer
  - id: design
    resource: designs/pixel-muxing.md
    title: Pixel muxing design
---

# Overview

`Surface::present()` converts a painter's frame when the host's format does not `accept()` the painter's. An application's lines do not change. Topside holds no driver and knows neither who converts nor who shows.[^design]

# Drivers

A package adds a `PixelConverter` to `PixelMuxerManager` with `extend()`. It answers `conversions()`, `pitch()` (what its library needs of a buffer made for it), `convert()` over two addresses and a rectangle, and `release()`.[^contract]

`config/muxing.php`: `drivers`, the names used, in order of preference (`PIXEL_MUXERS`, comma separated); `routes`, one driver for a pair, `'ARGB8888:RGB565' => 'name'`.

# Choosing

One driver that converts the pair, then a chain of two, then of three; among equals, config order. A step never holds fewer color bits than the target, nor loses alpha the target has. Each pair is looked up once. No route is logged once, with both formats, and `RoutedPainter::prepare()` refuses.[^router]

# One surface's muxer

Kept by the surface until its geometry or backing changes.[^muxer]

- One step writes into the host's lent memory. If the driver refuses that memory, it writes to a buffer instead. A chain always ends in a buffer.
- A first step in place works on a copy of the painter's rows.
- Rectangles are widened to whole `PixelFormat::block()`s, and every step runs on one before the next.
- The whole frame is written the first time, for another painter, and after a frame that was not shown.
- Buffers are anonymous memory from ext-posi's `mmap()` with `MAP_ANON`.

[^contract]: PixelConverter and PixelConversion
[^router]: PixelMuxingRouter
[^muxer]: SurfaceMuxer
[^design]: Pixel muxing design
