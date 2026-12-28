---
type: Module
title: Dialogs, the clipboard and the trash
description: The open dialog asked for files, folders or either, one or several, the save dialog and alerts, a dialog that holds a view of its own, how a view hears their answers, the clipboard a view writes text to and reads as a paste is carried out, and the system's trash.
resource: src/Surface/Toolkits/Kit.php
tags: [toolkits, dialogs, open, save, folders, alert, clipboard, paste, trash]
status: draft
generated: { by: claude/fable-5.2, at: 2026-12-27T00:00:00Z }
sources:
  - id: kit
    resource: src/Surface/Toolkits/Kit.php
    title: Kit
  - id: requests
    resource: src/Surface/Contracts/Toolkits/Dialogs/
    title: OpenRequest, OpenKind, SaveRequest, Alert
  - id: clipboard
    resource: src/Surface/Contracts/Toolkits/Clipboard.php
    title: Clipboard contract
  - id: guard
    resource: src/Surface/Toolkits/ToolkitClipboard.php
    title: ToolkitClipboard
  - id: trash
    resource: src/Surface/Contracts/Toolkits/Trash.php
    title: Trash contract, and ToolkitTrash before it
  - id: api
    resource: src/Surface/Toolkits/ToolkitAPI.php
    title: ToolkitAPI
  - id: tests
    resource: tests/Unit/Toolkits/
    title: DialogsTest, ViewDialogsTest, ClipboardTest, TrashTest
  - id: dialog
    resource: src/Surface/Toolkits/Dialogs/Dialog.php
    title: Dialog, NativeDialog
---

# Dialogs

A view asks, and is answered once: by its closure, and by the same object as [mail](/toolkits/mail.md).[^kit]

| A view calls | With | Is answered with |
|---|---|---|
| `openFile()` | `OpenRequest`: title, folder to start in, extensions, what to choose, whether several | `OpenAnswered`: `$paths`, and `$path`, the first |
| `saveFile()` | `SaveRequest`: name, title, folder | `SaveAnswered`: `$path` |
| `alert()` | `Alert`: message, detail, buttons, style | `AlertAnswered`: the button's index |

| `presentDialog()` | [another view](#a-dialog-that-holds-a-view), and its properties | `DialogAnswered`: `$answer`, and whether it was `$cancelled` |

Cancelled, `$path` is null and `$paths` is empty. A view that changes in the closure calls `refresh()`.

# A dialog that holds a view

```php
$this->presentDialog('views.how', ['way' => 1], function (DialogAnswered $answer): void {
    $this->way = $answer->cancelled ? $this->way : $answer->answer;
    $this->refresh();
});
```

```
<Column spacing="12" padding="20" minSize="360 0">
    <RadioGroup :options="['By size', 'By content']" :selected="$way" @change="choose" />
    <Button role="cancel">Cancel</Button>
    <Button role="default" @click="answerDialog($this->way)">Start</Button>
</Column>
```

Return presses the button whose role is `default` and Escape the one whose role is `cancel`. With `default-cancel` one button has both, for a dialog whose safe answer is to do nothing.

The dialog's view is a view like any other: its own properties and handlers, `refresh()`, `alert()`, `contextMenu()`. It ends the dialog with `answerDialog($answer)` or `cancelDialog()`. The window takes no input meanwhile, and the loop goes on turning.[^dialog]

- **Its size is its content's**, and follows as the view renders again. A label that wraps takes the width it is given, so give the content a least width.
- **Return presses the button with the role `default`, Escape the one with `cancel`**, as a click would, also while a text input has the focus. The text input posts its `TextSubmitted` first. In a text area Return is a new line.
- **A cancel button with no `@click` cancels the dialog.** Without a cancel button, Escape does nothing.
- **The focus starts** in the first text input, text area or combo box that is shown and enabled.
- **It is answered once**, with the dialog closed, so the closure may present the next one. A later answer does nothing.
- **One at a time.** A second is refused, logged, and answered as cancelled.
- **It closes unanswered** when the window's view is replaced or the window closes: the program did it, and the view that asked is gone.
- **An alert, or an open or save dialog, asked for meanwhile** stands over it.
- **`menu()` is not asked** of a dialog's view.

Its primitives are in a column named `dialog` and post their mail in the window's name. The window's `MountedView` hands on what it has no handler for. With no view in the window, `$kit->dialog()?->dispatch($mail)` does it.

A package makes its `NativeDialog` in `ToolkitAPI::makeDialog()`, null by default, which is logged once and answered as cancelled. It has `show()`, `fit()` and `close()`; the package binds the two keys in `TKButton::applyRole()`. AppKit has taken it up.[^api]

# Files, folders or either

```php
$this->openFile(
    new OpenRequest('Choose folders', choose: OpenKind::FOLDERS, several: true),
    fn (OpenAnswered $answer) => $this->chosen($answer->paths),
);
```

- `OpenKind` is `FILES`, `FOLDERS` or `EITHER`. A request that says nothing asks for one file.
- **Extensions are kinds of file.** They have no say over folders.
- **A toolkit whose dialog cannot ask for it opens none.** It is logged once for each kind of request, and answered as cancelled: another dialog in its place would answer with something that was not asked for.

A package says what its dialog can ask for in `ToolkitAPI::canOpen()`, which by default is one file. `showOpenDialog()` is called only for a request it can, and answers with a path, a list of paths, or null.[^api] AppKit asks for all of them.

# The clipboard

`$this->clipboard()` in a view, or `$kit->clipboard()`: `writeText(string): bool` and `readText(): ?string`. It is the person's clipboard, shared with every application and the same from every window.[^clipboard]

- **Read it only as a paste is carried out.** A system may ask the person before it lets a program read what another one copied.
- **There is no question whether text is available**, since a system may count that as reading. A Paste command stays enabled while what has the focus can take text. With no text there, `readText()` is null and it does nothing.
- **Text is UTF-8.** Anything else is refused and logged before the clipboard is touched, so what the person had on it stays.
- **Empty text is text:** it is written, and read back as `''`.
- **The text is never logged.**
- A write the library refuses is logged and answered false. A toolkit with no clipboard is logged once; it answers false, and null.

A package hands over its own `Clipboard` from `ToolkitAPI::clipboard()`, null by default. `ToolkitClipboard` stands before it and does the refusing and logging.[^guard] AppKit has one.

# The trash

`$kit->trash()`: `available(): bool` and `put(string $path): ?string`. It is the system's trash, the same from every window, from which the person can bring back what was put there.[^trash]

- **`put()` moves one file, link or folder**, a folder with all that is in it and a link by itself. It answers null when it is in the trash, and otherwise the reason, in the system's words where it gave any; what was not moved is where it was.
- **The path is an absolute one.** A relative one is refused and logged before the trash is asked.
- **A path is never logged.**
- **`available()`** says whether the toolkit can reach a trash at all. A disk may still have none of its own, which `put()` then says for what is on it.
- A toolkit with no trash is logged once; `available()` is false and `put()` answers with a reason.

A package hands over its own `Trash` from `ToolkitAPI::trash()`, null by default. `ToolkitTrash` stands before it and does the refusing and logging. AppKit has one.

# Tested

`DialogsTest`, `ViewDialogsTest`, `ClipboardTest` and `TrashTest`, on fakes.[^tests]

[^kit]: Kit
[^dialog]: Dialog, NativeDialog
[^clipboard]: Clipboard contract
[^guard]: ToolkitClipboard
[^trash]: Trash contract, and ToolkitTrash before it
[^api]: ToolkitAPI
[^tests]: DialogsTest, ViewDialogsTest, ClipboardTest, TrashTest
