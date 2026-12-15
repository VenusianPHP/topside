---
type: Module
title: Media
description: The Media front, the player, sound engine, decoder and sound output managers, what a player's driver answers, how a decoder and an output are joined into a player, how the loop turns players and stays alive for them, and how a video's picture is painted and given back.
resource: src/Surface/Media/Media.php
tags: [media, audio, video, player, sound, manager, drivers]
status: draft
generated: { by: claude-code/claude-opus-5-5, at: 2026-12-15T05:30:00Z }
sources:
  - id: front
    resource: src/Surface/Media/Media.php
    title: Media
  - id: player
    resource: src/Surface/Media/Player.php
    title: Player
  - id: contracts
    resource: src/Surface/Contracts/Media/
    title: Media contracts and mail
  - id: joined
    resource: src/Surface/Media/JoinedPlayer.php
    title: JoinedPlayer
  - id: design
    resource: designs/media.md
    title: Media design
---

# Overview

`Surface\Media\Media` is a static front, made by `MediaServiceProvider` as `Input` is. Topside holds no driver: a library's package adds one with `extend()`, and `config/media.php` names the one used.[^front][^design]

| Call | Answers |
|---|---|
| `Media::player()` | a new `MediaPlayer`, with a driver of its own |
| `Media::sound($file, $stream)` | the `Sound` in a file, loaded once |
| `Media::sounds()` | the sound engine, for the volume over every sound |
| `Media::close()` | called by `TopsideApplicationKernel::shutdown()` after `Painting::close()`, since a painter may still read a picture |

| Config | Manager | Driver contract |
|---|---|---|
| `media.player` (`MEDIA_PLAYER`) | `MediaPlayerManager` | `PlaysMedia` |
| `media.sounds` (`MEDIA_SOUNDS`) | `SoundEngineManager` | `PlaysSounds` |
| `media.decoder` (`MEDIA_DECODER`) | `MediaDecoderManager` | `DecodesMedia` |
| `media.output` (`MEDIA_OUTPUT`) | `SoundOutputManager` | `PlaysSamples` |

A role with no driver named, or a name no package registered, answers null and is logged once.

Every step of the design is built. Players: `avkit` in `jovian/topside-avkit`, on macOS, and `gstreamer` in `jovian/topside-gstreamer` and `vlc` in `jovian/topside-vlc`, on Linux and macOS. Sound engines: `miniaudio` in `jovian/topside-miniaudio` and `soloud` in `jovian/topside-soloud`. A decoder, `ffmpeg` in `jovian/topside-ffmpeg`, and a sound output, `libsoundio` in `jovian/topside-libsoundio`. The widgets play in AppKit, Qt, GTK and Raven.

# A player

- A driver pushes nothing. `Player` asks for its `MediaStatus` each turn and after each call, and posts `MediaReady`, `MediaPlaying`, `MediaPaused`, `MediaEnded` or `MediaFailed` when it changed.[^player]
- `play()` while the source opens is kept until it is ready. `play()` after the end starts over.
- A player plays while the application holds it. Letting go of it closes its source.

# A decoder and an output, joined

With `media.player` empty and both `media.decoder` and `media.output` named, `Media::player()` plays through a `JoinedPlayer`.[^joined]

- The decoder runs on an ext-parallel thread of its own (`ThreadDecodingWorker`) when ext-parallel is loaded, Voyager's `ThreadSupport` finds it usable and `leavesThread()` says yes; otherwise on the loop, a picture at a time (`InlineDecodingWorker`). Only numbers and text cross: the addresses of topside's picture buffers (`FramePool`, six of them) and of the output's memory.
- The sound heard is the clock: the time is the end of the sound given, less `queued()`. A source with no sound goes by the loop's clock. A picture whose time passed before it was asked for is given back unseen.
- A seek pauses and clears the output, gives back what was decoded, and goes on from the first picture at or after the new time. Muted, the decoder writes silence.

# On the loop

`media:poll` turns every open player and the sound engine. While anything is opening, playing or sounding it is a `MediaPoller`, which keeps the loop running. Otherwise it is an `IdleMediaPoller`, a `Background` resource: a paused video still shows the picture it is moved to, and the loop is free to end.[^front]

# The widgets

`<Video>` and `<Audio>` are played by their toolkit's own player; a toolkit that has none on a machine may use the driver named here. `TKVideo` and `TKAudio` extend `TKMedia`: the source, play, pause, seek, position, duration, volume, mute, loop and the player's own controls.

- A package's class makes its widget and player in `bootstrapNative()` with nothing open. `TKMedia` opens the source after it, so a missing player is told by `failed()` in `applySource()` and reaches `@failed`.
- `autoplay` plays a source when it is set. A view rendered again with the same source leaves it as it is.
- A source that failed ignores `play()` until another is set.

# A picture

`MediaPlayer::frame()` answers the picture due now, or null when it is the one answered last. `VideoFrame` is an `Image`, so a painter draws it at any size. It gives its memory back to the library when the last thing holding it lets go: the application, a recording, or the painter's last recording.[^contracts]

[^front]: Media
[^player]: Player
[^contracts]: Media contracts and mail
[^joined]: JoinedPlayer
[^design]: Media design
