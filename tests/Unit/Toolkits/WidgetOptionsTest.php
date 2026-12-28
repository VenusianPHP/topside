<?php

use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\MountedView;
use Surface\Contracts\Toolkits\UI\Justify;
use Surface\Contracts\Toolkits\UI\OptionIcon;
use Surface\Contracts\Toolkits\UI\ButtonStyle;
use Surface\Contracts\Toolkits\UI\IconPosition;
use Surface\Contracts\Toolkits\UI\ImageScaling;
use Surface\Contracts\Toolkits\UI\TKPrimitiveGroup;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

/**
 * Compiles Sharp templates written to a folder of their own, mounts the one named `page`, and
 * removes the folder. No window comes on screen.
 *
 * @param array<string, string> $templates each template's source, by its path under the folder
 * @return array{Component, MountedView, TKPrimitiveGroup}
 */
function optionsView(array $templates): array
{
    $tmp = sys_get_temp_dir().'/topside-options-'.bin2hex(random_bytes(4));
    foreach ($templates as $path => $source) {
        is_dir(dirname("{$tmp}/views/{$path}")) || mkdir(dirname("{$tmp}/views/{$path}"), 0777, true);
        file_put_contents("{$tmp}/views/{$path}", $source);
    }

    $class = (new Sharp("{$tmp}/views", "{$tmp}/cache", componentFolders: ['components']))->view('page');

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($tmp);

    $windows = new TestWindowBridge(test()->app);
    $windows->bringOnline();
    $kit = (new TestToolkitBridge(test()->app))->kit(new FakeHybridWindow('main', $windows));

    $component = new $class();
    $root = $kit->column('root');
    $view = new MountedView($component, $root, new Mount(kit: $kit), test()->app);
    $view->render();

    return [$component, $view, $root];
}

it('gives a button its style and icon, an image its scaling, and a dropdown, a text input, a label, a scroll view, a row and a column their options', function () {
    [$component, $view, $root] = optionsView(['page.sharp.php' => <<<'SHARP'
@template
<Column name="page">
    <Button name="go" style="borderless" symbol="star" :icon="$icon" iconPosition="trailing">Go</Button>
    <Button name="plain">Plain</Button>
    <Image name="cover" src="cover.png" :scaling="$scaling" />
    <Image name="still" src="still.png" />
    <Dropdown name="kind" iconOnly :options="['All', 'Images', 'Audio']" :icons="[['symbol' => 'magnifyingglass'], 'photo', ['file' => 'audio.png']]" />
    <TextInput name="key" secret borderless placeholder="Key" />
    <TextInput name="find" search placeholder="Search" />
    <Label name="title" truncate>A long title</Label>
    <ScrollView name="list" spacing="12" />
    <Row name="cards" homogeneous justify="end" />
    <Column name="pill" justify="center" />
</Column>
@endtemplate

@script
public ?string $icon = null;
public string $scaling = 'fill';
@endscript
SHARP]);

    $go = $root->find('page.go');
    $kind = $root->find('page.kind');
    $key = $root->find('page.key');

    expect($go->buttonStyle())->toBe(ButtonStyle::BORDERLESS)
        ->and($go->symbol())->toBe('star')
        ->and($go->icon())->toBeNull()
        ->and($go->iconPosition())->toBe(IconPosition::TRAILING)
        ->and($go->native()->style)->toBe(ButtonStyle::BORDERLESS)
        ->and($go->native()->icon)->toBe(['star', null, IconPosition::TRAILING])
        // A button that asks for nothing is the toolkit's own, and is told nothing.
        ->and($root->find('page.plain')->buttonStyle())->toBe(ButtonStyle::PUSH)
        ->and(isset($root->find('page.plain')->native()->style))->toBeFalse()
        ->and($root->find('page.cover')->scaling())->toBe(ImageScaling::FILL)
        ->and($root->find('page.cover')->native()->scaling)->toBe(ImageScaling::FILL)
        ->and($root->find('page.still')->scaling())->toBe(ImageScaling::FIT)
        ->and($kind->iconOnly())->toBeTrue()
        ->and($kind->icons())->toEqual([new OptionIcon(symbol: 'magnifyingglass'), new OptionIcon(symbol: 'photo'), new OptionIcon(file: 'audio.png')])
        ->and($kind->native()->iconOnly)->toBeTrue()
        ->and($key->secret())->toBeTrue()
        ->and($key->borderless())->toBeTrue()
        ->and($key->native())->toMatchObject(['secret' => true, 'borderless' => true])
        ->and($key->search())->toBeFalse()
        ->and(isset($key->native()->search))->toBeFalse()
        ->and($root->find('page.find')->search())->toBeTrue()
        ->and($root->find('page.find')->native()->search)->toBeTrue()
        ->and($root->find('page.title')->truncated())->toBeTrue()
        ->and($root->find('page.title')->native()->truncated)->toBeTrue()
        ->and($root->find('page.list')->spacing())->toBe(12)
        ->and($root->find('page.list')->native()->spacing)->toBe(12)
        ->and($root->find('page.cards')->homogeneous())->toBeTrue()
        ->and($root->find('page.cards')->native()->homogeneous)->toBeTrue()
        ->and($root->find('page.cards')->justify())->toBe(Justify::END)
        ->and($root->find('page.pill')->justify())->toBe(Justify::CENTER)
        ->and($root->find('page.pill')->native()->justify)->toBe(Justify::CENTER)
        ->and($root->find('page')->justify())->toBe(Justify::START);

    // The next render changes only what differs: the same button now shows a file, the same image fits.
    $component->icon = 'go.png';
    $component->scaling = 'fit';
    $view->render();

    expect($root->find('page.go'))->toBe($go)
        ->and($go->icon())->toBe('go.png')
        ->and($go->native()->icon)->toBe(['star', 'go.png', IconPosition::TRAILING])
        ->and($root->find('page.cover')->scaling())->toBe(ImageScaling::FIT);
});

it('puts a button\'s icon over its label, and beside it again', function () {
    [$component, $view, $root] = optionsView(['page.sharp.php' => <<<'SHARP'
@template
<Row name="page">
    <Button name="find" style="borderless" symbol="magnifyingglass" :iconPosition="$where" color="#FF0000">Find</Button>
</Row>
@endtemplate

@script
public string $where = 'above';
@endscript
SHARP]);

    $find = $root->find('page.find');
    expect($find->iconPosition())->toBe(IconPosition::ABOVE)
        ->and($find->native()->icon)->toBe(['magnifyingglass', null, IconPosition::ABOVE]);

    $component->where = 'leading';
    $view->render();

    expect($root->find('page.find'))->toBe($find)
        ->and($find->native()->icon)->toBe(['magnifyingglass', null, IconPosition::LEADING]);
});

it('refuses a button style, an icon position, an image scaling, a justify and an option icon it does not know', function () {
    expect(fn () => ButtonStyle::parse('ghost'))->toThrow(InvalidArgumentException::class, 'expected push, borderless, link, or help')
        ->and(fn () => IconPosition::parse('under'))->toThrow(InvalidArgumentException::class, 'expected leading, trailing, or above')
        ->and(fn () => ImageScaling::parse('cover'))->toThrow(InvalidArgumentException::class, 'expected fit, fill, stretch, or none')
        ->and(fn () => Justify::parse('between'))->toThrow(InvalidArgumentException::class, 'expected start, center, or end')
        ->and(fn () => OptionIcon::parse(['name' => 'star']))->toThrow(InvalidArgumentException::class, 'expected symbol or file')
        ->and(ButtonStyle::parse(null))->toBe(ButtonStyle::PUSH)
        ->and(OptionIcon::parse(''))->toBeNull()
        ->and(OptionIcon::parse(['symbol' => null, 'file' => null]))->toBeNull();
});

it('keeps each component its own children when one template holds several components that have them', function () {
    [, , $root] = optionsView([
        'components/group.sharp.php' => <<<'SHARP'
@template
<Column>
    <Label>{{ $title }}</Label>
    <Column>
        <Children />
    </Column>
</Column>
@endtemplate

@script
public string $title = '';
@endscript
SHARP,
        'components/option.sharp.php' => <<<'SHARP'
@template
<Row>
    <Label>{{ $label }}</Label>
</Row>
@endtemplate

@script
public string $label = '';
@endscript
SHARP,
        // Each <Group> is compiled part way through this page, and each holds a child list of its own.
        'page.sharp.php' => <<<'SHARP'
@template
<Column name="page">
    <Label name="heading">Settings</Label>
    <Group name="general" title="General">
        <Option label="Time Zone" />
    </Group>
    <Group name="api" title="API">
        <Option label="NASA API Key" />
    </Group>
    <Group name="misc" title="Misc">
        <Option label="Credits" />
    </Group>
    <Label name="footer">Made here</Label>
</Column>
@endtemplate
SHARP,
    ]);

    $texts = static function (object $primitive) use (&$texts): array {
        $found = method_exists($primitive, 'text') && ! method_exists($primitive, 'children') ? [$primitive->text()] : [];
        foreach (method_exists($primitive, 'children') ? $primitive->children() : [] as $child) {
            array_push($found, ...$texts($child));
        }

        return $found;
    };

    expect(array_map(static fn (object $child): string => $child->name(), $root->find('page')->children()))
        ->toBe(['heading', 'general', 'api', 'misc', 'footer'])
        ->and($texts($root->find('page')))
        ->toBe(['Settings', 'General', 'Time Zone', 'API', 'NASA API Key', 'Misc', 'Credits', 'Made here']);
});

it('tells a lazy list\'s page the size of what is seen of it', function () {
    [$component, $view, $root] = optionsView(['page.sharp.php' => <<<'SHARP'
@template
<Column name="page">
    <LazyColumn name="list" :count="3" :rowHeight="40" @resized="seen">
        <Label key="row-0">One</Label>
    </LazyColumn>
</Column>
@endtemplate

@script
public array $sizes = [];

public function seen(int $width, int $height): void { $this->sizes[] = [$width, $height]; }
@endscript
SHARP]);

    $root->find('page.list')->simulateScroll(0, 0, 640, 480);
    foreach ($root->kit()->mailbox()->drain() as $mail) {
        $view->dispatch($mail);
    }

    expect($component->sizes)->toBe([[640, 480]]);
});

it('tells a text input\'s page of Escape, and as the field takes and gives up the keyboard focus, once per change', function () {
    [$component, $view, $root] = optionsView(['page.sharp.php' => <<<'SHARP'
@template
<Column name="page">
    <TextInput name="find" placeholder="Search" @focus="fn () => $this->heard[] = 'focus'" @blur="fn () => $this->heard[] = 'blur'" @cancel="fn () => $this->heard[] = 'cancel'" />
</Column>
@endtemplate

@script
public array $heard = [];
@endscript
SHARP]);

    $find = $root->find('page.find');
    expect($find->focused())->toBeFalse();

    $find->simulateFocus(true);
    $find->simulateFocus(true);
    $find->simulateCancel();
    $find->simulateFocus(false);
    foreach ($root->kit()->mailbox()->drain() as $mail) {
        $view->dispatch($mail);
    }

    expect($component->heard)->toBe(['focus', 'cancel', 'blur'])
        ->and($find->focused())->toBeFalse();
});

it('gives a view its aspect ratio, written as a number or as two, beside its least and most sizes', function () {
    [$component, $view, $root] = optionsView(['page.sharp.php' => <<<'SHARP'
@template
<Column name="page">
    <Column name="wide" aspectRatio="16:9" minSize="0 100" maxSize="0 400" />
    <Column name="band" :aspectRatio="$shape" />
    <Column name="free" />
</Column>
@endtemplate

@script
public float $shape = 2.5;
@endscript
SHARP]);

    $wide = $root->find('page.wide')->style();

    expect(round($wide->aspectRatio, 4))->toBe(1.7778)
        ->and($wide->minSize->height)->toBe(100)
        ->and($wide->maxSize->height)->toBe(400)
        ->and($root->find('page.band')->style()->aspectRatio)->toBe(2.5)
        ->and($root->find('page.free')->style()->aspectRatio)->toBeNull();

    $component->shape = 1.0;
    $view->render();

    expect($root->find('page.band')->style()->aspectRatio)->toBe(1.0);
});

it('plays a view\'s appear as it is built on show, and hides one built hidden with no transition', function () {
    [$component, $view, $root] = optionsView(['page.sharp.php' => <<<'SHARP'
@template
<Column name="page">
    <Column name="shown" appear="fade 0.2" disappear="fade 0.2" />
    <Column name="hidden" :visible="$open" appear="slide-down" disappear="slide-down" />
    @if ($more)
        <Column name="later" appear="move-right 0.3" />
    @endif
</Column>
@endtemplate

@script
public bool $open = false;
public bool $more = false;
@endscript
SHARP]);

    $begun = fn () => array_map(
        static fn (array $t): array => [$t['primitive']->name(), $t['appearing']],
        $root->kit()->api()->begunTransitions,
    );

    // Built on show: its appear plays. Built hidden: nothing plays, and it is hidden already.
    expect($begun())->toBe([['shown', true]])
        ->and($root->find('page.hidden')->isVisible())->toBeFalse()
        ->and($root->find('page.hidden')->native()->visible)->toBeFalse();

    // A view added by a later render plays its appear as well; one shown later plays it once.
    $component->more = true;
    $component->open = true;
    $view->render();

    expect($begun())->toBe([['shown', true], ['hidden', true], ['later', true]]);
});

it('marks the row of a list that a view says is selected, and none for one that says nothing', function () {
    [$component, $view, $root] = optionsView(['page.sharp.php' => <<<'SHARP'
@template
<Column name="page">
    <ListView name="fixed" :rows="$this->rows()" selected="two" />
    <ListView name="bound" :rows="$this->rows()" :selected="$row" />
    <ListView name="plain" :rows="$this->rows()" />
</Column>
@endtemplate

@script
use Surface\Contracts\Toolkits\UI\ListRow;

public ?string $row = 'one';

public function rows(): array
{
    return [new ListRow('one', 'One'), new ListRow('two', 'Two')];
}
@endscript
SHARP]);

    expect($root->find('page.fixed')->selected())->toBe('two')
        ->and($root->find('page.bound')->selected())->toBe('one')
        ->and($root->find('page.plain')->selected())->toBeNull();

    $component->row = null;
    $view->render();

    expect($root->find('page.bound')->selected())->toBeNull();
});
