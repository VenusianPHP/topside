<?php

use Surface\Toolkits\Views\Sharp;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\MountedView;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp\Compiler;
use Surface\Toolkits\Views\Sharp\SharpCompileError;
use Surface\Contracts\Toolkits\Exceptions\ViewException;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\Contracts\Windowing\WindowOptions;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Drawing\DrawingSurface;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Venusian\Topside\Tests\Fixtures\Toolkits\FakeHybridWindow;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestLabel;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestSpacer;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

function makeSharpLangWindow(string $name, TestWindowBridge $bridge): MixedFunctionWindow
{
    return new FakeHybridWindow($name, $bridge);
}

it('strips {{-- comments --}} before parsing', function () {
    $compiled = (new Compiler())->compile(<<<'SHARP'
@template
<Column>
    {{-- a comment with <BrokenTag> and @if inside --}}
    <Label>Visible</Label>
</Column>
@endtemplate
SHARP, 'CommentTest_'.bin2hex(random_bytes(3)));

    expect($compiled['code'])->toContain("Label::make('Visible')")
        ->and($compiled['code'])->not->toContain('BrokenTag');
});

it('hoists top-level use statements while leaving trait use statements in the class body', function () {
    $compiled = (new Compiler())->compile(<<<'SHARP'
@template
<Column />
@endtemplate
@script
use DateTimeImmutable;
use Closure;

public string $name = 'a';

use SomeTrait;
@endscript
SHARP, 'ScriptUseTest_'.bin2hex(random_bytes(3)));

    $classPos = strpos($compiled['code'], 'class ScriptUseTest_');
    expect(strpos($compiled['code'], 'use DateTimeImmutable;'))->toBeLessThan($classPos)
        ->and(strpos($compiled['code'], 'use Closure;'))->toBeLessThan($classPos)
        ->and(strpos($compiled['code'], '    use SomeTrait;'))->toBeGreaterThan($classPos);
});

it('handles literal, bound, bare attributes and > or single quotes inside values and conditions', function () {
    $compiled = (new Compiler())->compile(<<<'SHARP'
@template
<Column spacing="8">
    @if ($a > 0 && $b !== 'x')
        <Label :text="$a > 1 ? 'many' : 'one'" truncate />
    @endif
</Column>
@endtemplate
SHARP, 'AttrExprTest_'.bin2hex(random_bytes(3)));

    expect($compiled['code'])->toContain("if (\$a > 0 && \$b !== 'x') {")
        ->and($compiled['code'])->toContain("->truncate(true)")
        ->and($compiled['code'])->toContain("} else {\n            \$c1[] = null;");
});

it('pads @if / @elseif / @else branches with nulls to keep positional slots steady', function () {
    $compiled = (new Compiler())->compile(<<<'SHARP'
@template
<Column>
    @if ($mode === 1)
        <Label>A</Label>
        <Label>B</Label>
    @elseif ($mode === 2)
        <Label>C</Label>
    @endif
</Column>
@endtemplate
SHARP, 'IfPadTest_'.bin2hex(random_bytes(3)));

    expect($compiled['code'])->toContain("\$c1[] = Label::make('C');\n            \$c1[] = null;")
        ->and($compiled['code'])->toContain("} else {\n            \$c1[] = null;\n            \$c1[] = null;");
});

it('compiles @foreach with keyed children and rejects unkeyed children in @foreach', function () {
    $compiler = new Compiler();

    $ok = $compiler->compile(<<<'SHARP'
@template
<Column>
    @foreach ($items as $item)
        <Label :key="$item">{{ $item }}</Label>
    @endforeach
</Column>
@endtemplate
SHARP, 'LoopKeyed_'.bin2hex(random_bytes(3)));

    expect($ok['code'])->toContain('foreach ($items as $item) {')
        ->and($ok['code'])->toContain('->key($item)');

    expect(fn() => $compiler->compile(<<<'SHARP'
@template
<Column>
    @foreach ($items as $item)
        <Label>{{ $item }}</Label>
    @endforeach
</Column>
@endtemplate
SHARP, 'LoopUnkeyed', templateName: 'unkeyed.sharp.php'))
        ->toThrow(SharpCompileError::class, 'unkeyed.sharp.php');
});

it('compiles rich text <b> and <span color> inside <Label> and rejects other tags', function () {
    $compiler = new Compiler();

    $ok = $compiler->compile(<<<'SHARP'
@template
<Label><b><span color="#FFFFFF">{{ $lead }}</span></b> {{ $body }}</Label>
@endtemplate
SHARP, 'RichLabel_'.bin2hex(random_bytes(3)));

    expect($ok['code'])->toContain("TextRun::make((string) (\$lead), true, '#FFFFFF')")
        ->and($ok['code'])->toContain("TextRun::make(' ' . (string) (\$body), false, null)");

    expect(fn() => $compiler->compile(<<<'SHARP'
@template
<Label><i>nope</i></Label>
@endtemplate
SHARP, 'BadLabel'))
        ->toThrow(SharpCompileError::class, '<i>');
});

it('compiles all three event handler forms and rejects unknown events', function () {
    $compiler = new Compiler();

    $ok = $compiler->compile(<<<'SHARP'
@template
<Column>
    <Button @click="open">One</Button>
    <Button @click="step(-1)">Two</Button>
    <Button @click="fn () => $this->done = true">Three</Button>
</Column>
@endtemplate
SHARP, 'EventForms_'.bin2hex(random_bytes(3)));

    expect($ok['code'])->toContain('->onClick($this->open(...))')
        ->and($ok['code'])->toContain('->onClick(fn () => $this->step(-1))')
        ->and($ok['code'])->toContain('->onClick(fn () => $this->done = true)');

    expect(fn() => $compiler->compile(<<<'SHARP'
@template
<Button @toggle="bad">X</Button>
@endtemplate
SHARP, 'BadEvent'))
        ->toThrow(SharpCompileError::class, '@toggle');
});

it('rejects unknown attributes on built-in elements', function () {
    expect(fn() => (new Compiler())->compile(<<<'SHARP'
@template
<Label bogus="1">Hi</Label>
@endtemplate
SHARP, 'BadAttr'))
        ->toThrow(SharpCompileError::class, 'bogus');
});

it('resolves component tags across configured folders, fills <Children />, mounts <Spacer />, and rejects children when slot is absent', function () {
    $tmp = sys_get_temp_dir().'/topside-sharp-lang-'.bin2hex(random_bytes(4));
    $res = "{$tmp}/resources";
    $cache = "{$tmp}/cache";
    mkdir("{$res}/components", 0775, true);
    mkdir("{$res}/layouts", 0775, true);

    try {
        file_put_contents("{$res}/layouts/app-shell.sharp.php", <<<'SHARP'
@template
<Column name="shell">
    <Label name="hdr">{{ $title }}</Label>
    <Spacer name="gap" />
    <Children />
</Column>
@endtemplate
@script
public string $title = '';
@endscript
SHARP);

        file_put_contents("{$res}/components/no-slot.sharp.php", <<<'SHARP'
@template
<Label>Leaf</Label>
@endtemplate
SHARP);

        file_put_contents("{$res}/page.sharp.php", <<<'SHARP'
@template
<AppShell title="Hello">
    <Label name="body">World</Label>
</AppShell>
@endtemplate
SHARP);

        file_put_contents("{$res}/bad-slot.sharp.php", <<<'SHARP'
@template
<NoSlot>
    <Label>Should fail</Label>
</NoSlot>
@endtemplate
SHARP);

        file_put_contents("{$res}/missing-tag.sharp.php", <<<'SHARP'
@template
<NoSuchWidget />
@endtemplate
SHARP);

        $sharp = new Sharp($res, $cache, componentFolders: ['components', 'layouts']);

        expect(fn() => $sharp->view('missing-tag'))
            ->toThrow(SharpCompileError::class, 'NoSuchWidget');

        $pageClass = $sharp->view('page');
        $windowBridge = new TestWindowBridge(test()->app);
        $windowBridge->bringOnline();
        $toolkitBridge = new TestToolkitBridge(test()->app);
        $window = makeSharpLangWindow('main', $windowBridge);
        $kit = $toolkitBridge->kit($window);
        $root = $kit->column('root');

        $view = new MountedView(new $pageClass(), $root, new Mount(kit: $kit), test()->app);
        $view->render();

        /** @var TestLabel $hdr */
        $hdr = $root->find('shell.hdr');
        /** @var TestSpacer $gap */
        $gap = $root->find('shell.gap');
        /** @var TestLabel $body */
        $body = $root->find('shell.body');

        expect($hdr->text())->toBe('Hello')
            ->and($gap)->toBeInstanceOf(TestSpacer::class)
            ->and($body->text())->toBe('World');

        $badClass = $sharp->view('bad-slot');
        $badView = new MountedView(new $badClass(), $root, new Mount(kit: $kit), test()->app);
        expect(fn() => $badView->render())->toThrow(ViewException::class, '<Children />');

        $window->close();
    } finally {
        foreach (glob("{$cache}/*") ?: [] as $f) {
            @unlink($f);
        }
        foreach (["{$res}/layouts/app-shell.sharp.php", "{$res}/components/no-slot.sharp.php", "{$res}/page.sharp.php", "{$res}/bad-slot.sharp.php", "{$res}/missing-tag.sharp.php"] as $f) {
            @unlink($f);
        }
        @rmdir("{$res}/layouts");
        @rmdir("{$res}/components");
        @rmdir($res);
        @rmdir($cache);
        @rmdir($tmp);
    }
});
