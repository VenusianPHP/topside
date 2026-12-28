<?php

use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\MountedView;
use Surface\Toolkits\Views\Elements\Row;
use Surface\Toolkits\Views\Elements\Label;
use Surface\Toolkits\Views\Elements\Button;
use Surface\Toolkits\Views\Elements\Column;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Surface\Contracts\Toolkits\Mail\Views\ButtonClicked;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestButton;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestLabel;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

function makeViewWindow(string $name, TestWindowBridge $bridge): MixedFunctionWindow
{
    return new FakeHybridWindow($name, $bridge);
}

it('mounts a root TKColumn on Kit, builds widget trees, and tears down cleanly on close', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = makeViewWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);

    $root = $kit->column('root', spacing: 12, padding: 8);
    $header = $root->row('header', spacing: 4);
    $title = $header->label('title', 'Hello');
    $btn = $header->button('go', 'Click Me');

    expect($toolkitBridge->api()->mounted['main'])->toBe($root)
        ->and($root->find('header.title'))->toBe($title)
        ->and($root->find('header.go'))->toBe($btn)
        ->and($title->path())->toBe('root.header.title');

    $btn->simulateClick();
    $mail = $toolkitBridge->mailbox()->drain();
    expect($mail)->toHaveCount(1)
        ->and($mail[0])->toBeInstanceOf(ButtonClicked::class)
        ->and($mail[0]->path)->toBe('root.header.go');

    $window->close();

    expect($root->isRemoved())->toBeTrue()
        ->and($title->isRemoved())->toBeTrue()
        ->and($toolkitBridge->api()->mounted)->toBe([]);
});

it('reconciles Elements with Mounter, keeps unchanged primitives, and dispatches MountedView handlers', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = makeViewWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);
    $root = $kit->column('root');

    $component = new class extends Component {
        public int $count = 0;

        public function increment(): void
        {
            $this->count++;
        }

        public function render(): Element
        {
            return Column::make(8)->name('counter')->with(
                Label::make("Count: {$this->count}")->name('status'),
                Button::make('Add')->name('add')->onClick($this->increment(...)),
            );
        }
    };

    $view = new MountedView($component, $root, new Mount(kit: $kit), test()->app);
    $view->render();

    /** @var TestLabel $label */
    $label = $root->find('counter.status');
    /** @var TestButton $button */
    $button = $root->find('counter.add');

    expect($component->wasMounted())->toBeTrue()
        ->and($label->text())->toBe('Count: 0');

    $button->simulateClick();
    $mail = $toolkitBridge->mailbox()->drain();
    expect($view->dispatch($mail[0]))->toBeTrue();

    // Same label primitive was patched in place rather than recreated.
    expect($root->find('counter.status'))->toBe($label)
        ->and($label->text())->toBe('Count: 1');

    $view->unmount();
    expect($root->children())->toBe([]);
    $window->close();
});

it('compiles a Sharp template into a Component class, mounts it, and handles clicks', function () {
    $tmp = sys_get_temp_dir().'/topside-sharp-'.bin2hex(random_bytes(4));
    $resources = "{$tmp}/resources";
    $cache = "{$tmp}/cache";
    mkdir($resources, 0775, true);

    file_put_contents("{$resources}/counter.sharp.php", <<<'SHARP'
@script
public int $count = 0;

public function add(): void
{
    $this->count++;
}
@endscript

@template
<Column spacing="12" name="page">
    <Label name="readout">Clicked {{ $count }} times</Label>
    <Button name="inc" @click="add">Add</Button>
</Column>
@endtemplate
SHARP);

    $sharp = new Sharp($resources, $cache);
    $class = $sharp->view('counter');

    expect(is_subclass_of($class, Component::class))->toBeTrue()
        ->and($sharp->compileAll())->toHaveCount(1);

    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $toolkitBridge = new TestToolkitBridge(test()->app);
    $window = makeViewWindow('main', $windowBridge);
    $kit = $toolkitBridge->kit($window);
    $root = $kit->column('root');

    $view = new MountedView(new $class(), $root, new Mount(kit: $kit), test()->app);
    $view->render();

    /** @var TestLabel $readout */
    $readout = $root->find('page.readout');
    /** @var TestButton $inc */
    $inc = $root->find('page.inc');

    expect($readout->text())->toBe('Clicked 0 times');

    $inc->simulateClick();
    $mail = $toolkitBridge->mailbox()->drain();
    $view->dispatch($mail[0]);

    expect($readout->text())->toBe('Clicked 1 times');

    $window->close();
    array_map('unlink', glob("{$cache}/*") ?: []);
    @unlink("{$resources}/counter.sharp.php");
    @rmdir($cache);
    @rmdir($resources);
    @rmdir($tmp);
});

it('puts a compiled view in the cache whole, and leaves one that is there as it should be', function () {
    $folder = sys_get_temp_dir().'/sharp-cache-'.bin2hex(random_bytes(4));
    [$resources, $cache] = ["{$folder}/resources", "{$folder}/cache"];
    mkdir($resources, 0777, true);
    file_put_contents("{$resources}/page.sharp.php", "@template\n<Column name=\"page\" />\n@endtemplate\n");

    [$file] = new Sharp($resources, $cache)->compileAll();
    $whole = file_get_contents($file);
    $first = fileinode($file);
    new Sharp($resources, $cache)->compileAll();
    clearstatcache();
    expect(fileinode($file))->toBe($first);

    // As another process may have left it. What reads the old file goes on reading that one.
    file_put_contents($file, substr($whole, 0, 40));
    $reading = fopen($file, 'rb');
    new Sharp($resources, $cache)->compileAll();
    clearstatcache();
    expect(file_get_contents($file))->toBe($whole)
        ->and(stream_get_contents($reading))->toBe(substr($whole, 0, 40))
        ->and(scandir($cache))->toHaveCount(3);

    fclose($reading);
    array_map('unlink', [$file, "{$resources}/page.sharp.php"]);
    array_map('rmdir', [$cache, $resources, $folder]);
});
