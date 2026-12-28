<?php

use Surface\Toolkits\Kit;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Label;
use Surface\Toolkits\Views\Elements\Button;
use Surface\Toolkits\Views\Elements\Column;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Elements\Checkbox;
use Surface\Toolkits\Views\Elements\TextInput;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Contracts\Toolkits\UI\TKPrimitive;
use Surface\Contracts\Toolkits\Mail\PrimitiveMail;
use Surface\Contracts\Toolkits\Mail\WindowClosed;
use Surface\Contracts\Toolkits\Exceptions\ViewException;
use Surface\Contracts\Toolkits\Mail\Windows\DialogAnswered;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestNativeDialog;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

class DialogPageView extends Component
{
    /** @var list<DialogAnswered> */
    public array $heard = [];

    public int $pressed = 0;

    public function render(): Element
    {
        return Column::make()->with(Button::make('Ask')->name('ask')->onClick(function (): void {
            $this->pressed++;
        }));
    }

    /**
     * @param array<string, mixed> $props
     */
    public function ask(string|Component $view = DialogOptionsView::class, array $props = []): void
    {
        $this->presentDialog($view, $props, function (DialogAnswered $answer): void {
            $this->heard[] = $answer;
        });
    }
}

class DialogOptionsView extends Component
{
    public string $title = 'Options';

    public bool $deep = false;

    public string $name = '';

    public ?string $answers = null;

    public bool $fails = false;

    public function mounted(): void
    {
        parent::mounted();

        if (!is_null($this->answers)) {
            $this->answerDialog($this->answers);
        }
    }

    public function render(): Element
    {
        if ($this->fails) {
            throw new LogicException('from the view');
        }

        return Column::make()->with(
            Label::make($this->title)->name('title'),
            TextInput::make()->name('off')->disabled(),
            Column::make()->name('hidden')->visible(false)->with(TextInput::make()->name('unseen')),
            Checkbox::make('Deep', $this->deep)->name('deep')->onChange(function (bool $on): void {
                $this->deep = $on;
            }),
            TextInput::make($this->name)->name('name')->enabled()->onChange(function (string $name): void {
                $this->name = $name;
            }),
            Checkbox::make('Deeper')->name('deeper')->enabled($this->deep),
            Button::make('Cancel')->name('cancel')->role('cancel'),
            Button::make('Start')->name('start')->role(ButtonRole::DEFAULT)->onClick(function (): void {
                $this->answerDialog(['deep' => $this->deep, 'name' => $this->name]);
            }),
        );
    }
}

/**
 * A window the test toolkit holds open, with a view on screen by way of the navigator. No window comes on
 * screen.
 *
 * @return array{Kit, TestToolkitBridge, DialogPageView, Navigator, FakeHybridWindow}
 */
function dialogPage(): array
{
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();
    $toolkit = new TestToolkitBridge(test()->app);
    $window = new FakeHybridWindow('main', $windowBridge);
    $kit = $toolkit->kit($window);
    $navigator = new Navigator(test()->app);
    $navigator->attach($kit);
    $navigator->render($page = new DialogPageView());

    return [$kit, $toolkit, $page, $navigator, $window];
}

/** Gives each piece of mail to the window's view, as an application does, and answers the rest. */
function dialogDeliver(TestToolkitBridge $toolkit, Navigator $navigator): array
{
    $rest = [];

    foreach ($toolkit->mailbox()->drain() as $mail) {
        $mail instanceof PrimitiveMail ? $navigator->mountedView('main')?->dispatch($mail) : $rest[] = $mail;
    }

    return $rest;
}

function dialogPart(TestNativeDialog $dialog, string $name): TKPrimitive
{
    return $dialog->content->children()[0]->find($name);
}

it('presents a view over the window, which renders again by itself, and answers once with what it gives', function () {
    [$kit, $toolkit, $page, $navigator] = dialogPage();
    $page->ask(props: ['title' => 'How to compare']);

    /** @var TestNativeDialog $dialog */
    [$dialog] = $toolkit->api()->dialogs;
    expect($dialog->window)->toBe('main')
        ->and($dialog->told)->toBe(['show'])
        ->and($kit->dialog()?->isOpen())->toBeTrue()
        ->and(dialogPart($dialog, 'title')->text())->toBe('How to compare')
        ->and(dialogPart($dialog, 'title')->path())->toStartWith('dialog.')
        // The first field a person can type in.
        ->and($dialog->focus)->toBe(dialogPart($dialog, 'name'))
        ->and(dialogPart($dialog, 'start')->node->role)->toBe(ButtonRole::DEFAULT)
        ->and(dialogPart($dialog, 'cancel')->node->role)->toBe(ButtonRole::CANCEL)
        ->and(dialogPart($dialog, 'deeper')->isEnabled())->toBeFalse()
        ->and($page->heard)->toBe([]);

    // One control enables another, and the dialog is sized again. The window's view goes on hearing its own.
    dialogPart($dialog, 'deep')->simulateToggle(true);
    dialogPart($dialog, 'name')->simulateChange('Work');
    $kit->content()->children()[0]->find('ask')->simulateClick();
    expect(dialogDeliver($toolkit, $navigator))->toBe([])
        ->and(dialogPart($dialog, 'deeper')->isEnabled())->toBeTrue()
        ->and($dialog->told)->toBe(['show', 'fit', 'fit'])
        ->and($page->pressed)->toBe(1);

    // Two clicks before the first is heard are one answer.
    $start = dialogPart($dialog, 'start');
    $start->simulateClick();
    $start->simulateClick();
    $answer = new DialogAnswered('main', false, ['deep' => true, 'name' => 'Work']);
    expect(dialogDeliver($toolkit, $navigator))->toBe([])
        ->and($page->heard)->toEqual([$answer])
        ->and($toolkit->mailbox()->drain())->toEqual([$answer])
        ->and($dialog->told)->toBe(['show', 'fit', 'fit', 'close'])
        ->and($dialog->heldAtClose)->toBe(1)
        ->and($dialog->content->isRemoved())->toBeTrue()
        ->and($start->isRemoved())->toBeTrue()
        ->and($kit->dialog())->toBeNull()
        ->and($kit->content()->isRemoved())->toBeFalse();
});

it('is cancelled by a cancel button nobody listens to, or by its view', function () {
    [, $toolkit, $page, $navigator] = dialogPage();

    $page->ask();
    dialogPart($toolkit->api()->dialogs[0], 'cancel')->simulateClick();
    dialogDeliver($toolkit, $navigator);
    expect($page->heard)->toEqual([new DialogAnswered('main', true)]);

    $page->ask($view = new DialogOptionsView());
    $view->cancelDialog();
    $view->cancelDialog();
    $view->answerDialog('late');
    expect($page->heard)->toHaveCount(2)
        ->and($page->heard[1]->cancelled)->toBeTrue();

    // Null is an answer too.
    $page->ask($view = new DialogOptionsView());
    $view->answerDialog();
    expect($page->heard[2])->toEqual(new DialogAnswered('main', false, null));
});

it('renders the dialog alone on refresh, and never once it is closed', function () {
    [, $toolkit, $page] = dialogPage();
    $page->ask($view = new DialogOptionsView());
    [$dialog] = $toolkit->api()->dialogs;

    $view->title = 'Changed';
    $view->refresh();
    expect(dialogPart($dialog, 'title')->text())->toBe('Changed')
        ->and($dialog->told)->toBe(['show', 'fit']);

    $view->cancelDialog();
    $view->refresh();
    expect($dialog->told)->toBe(['show', 'fit', 'close']);
});

it('refuses a second while one is open, and opens one from the closure that hears the first', function () {
    [$kit, $toolkit, $page] = dialogPage();
    $page->ask($first = new DialogOptionsView());
    $page->ask();
    expect($toolkit->api()->dialogs)->toHaveCount(1)
        ->and($page->heard)->toEqual([new DialogAnswered('main', true)])
        ->and($kit->dialog()?->isOpen())->toBeTrue()
        ->and(test()->app->make('log')->warnings)->toHaveCount(1);
    $first->cancelDialog();

    $steps = [];
    $second = new DialogOptionsView();
    $page->presentDialog($one = new DialogOptionsView(), answered: function (DialogAnswered $answer) use (&$steps, $page, $second): void {
        $steps[] = $answer->answer;
        $page->presentDialog($second, answered: function (DialogAnswered $answer) use (&$steps): void {
            $steps[] = $answer->answer;
        });
    });
    $one->answerDialog('one');
    $second->answerDialog('two');
    expect($steps)->toBe(['one', 'two'])
        ->and($kit->dialog())->toBeNull()
        ->and($toolkit->api()->dialogs)->toHaveCount(3);
});

it('answers as cancelled on a toolkit that has none, logged once', function () {
    [$kit, $toolkit, $page] = dialogPage();
    $toolkit->api()->hasDialogs = false;
    $page->ask();
    $page->ask();

    expect($page->heard)->toEqual([new DialogAnswered('main', true), new DialogAnswered('main', true)])
        ->and($toolkit->mailbox()->drain())->toHaveCount(2)
        ->and($kit->dialog())->toBeNull()
        ->and(test()->app->make('log')->warnings)->toHaveCount(1);
});

it('closes with nothing said when the view that asked is replaced, or its window closes', function () {
    [$kit, $toolkit, $page, $navigator, $window] = dialogPage();
    $page->ask();
    $navigator->render($next = new DialogPageView());
    expect($toolkit->api()->dialogs[0]->told)->toBe(['show', 'close'])
        ->and($kit->dialog())->toBeNull()
        ->and($page->heard)->toBe([])
        ->and($toolkit->mailbox()->drain())->toBe([]);

    $next->ask();
    $window->close();
    expect($toolkit->api()->dialogs[1]->told)->toBe(['show', 'close'])
        ->and($toolkit->api()->dialogs[1]->content->isRemoved())->toBeTrue()
        ->and($next->heard)->toBe([])
        ->and($toolkit->mailbox()->drain())->toEqual([new WindowClosed('main')]);
});

it('takes a view that answers as it is mounted, and one that fails, without showing either', function () {
    [$kit, $toolkit, $page] = dialogPage();
    $page->ask(props: ['answers' => 'at once']);
    expect($page->heard)->toEqual([new DialogAnswered('main', false, 'at once')])
        ->and($toolkit->api()->dialogs[0]->told)->toBe(['close'])
        ->and($toolkit->api()->dialogs[0]->content->isRemoved())->toBeTrue();

    expect(fn () => $page->ask(props: ['fails' => true]))->toThrow(LogicException::class, 'from the view')
        ->and($toolkit->api()->dialogs[1]->told)->toBe(['close'])
        ->and($kit->dialog())->toBeNull()
        ->and($page->heard)->toHaveCount(1);
});

it('finds a view\'s own primitives by name, and refuses an answer from a view in no dialog', function () {
    [, $toolkit, $page] = dialogPage();
    $page->ask($view = new DialogOptionsView());
    $view->contextMenu(Surface\Toolkits\Menus\Menu::make('Name', Surface\Toolkits\Menus\Item::make('Clear', 'name.clear')), 'name', 0.0, 0.0);
    expect($toolkit->api()->contextMenus[0]['on'])->toBe(dialogPart($toolkit->api()->dialogs[0], 'name'))
        ->and(fn () => $page->answerDialog())->toThrow(ViewException::class, 'is not in a dialog')
        ->and(fn () => $page->presentDialog('no.such.view'))->toThrow(ViewException::class);
});

it('is cancelled by the button that both Return and Escape press', function () {
    [, $toolkit, $page, $navigator] = dialogPage();

    $page->ask();
    $cancel = dialogPart($dialog = $toolkit->api()->dialogs[0], 'cancel');
    $cancel->setRole(ButtonRole::parse('default-cancel'));
    $cancel->simulateClick();
    dialogDeliver($toolkit, $navigator);

    expect($page->heard)->toEqual([new DialogAnswered('main', true)])
        ->and(ButtonRole::DEFAULT_CANCEL->isDefault())->toBeTrue()
        ->and(ButtonRole::DEFAULT_CANCEL->isCancel())->toBeTrue()
        ->and(ButtonRole::DEFAULT->isCancel())->toBeFalse()
        ->and(ButtonRole::CANCEL->isDefault())->toBeFalse();
});
