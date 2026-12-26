<?php

namespace Surface\Toolkits\Views\Sharp;

use Closure;

/**
 * Compiles a .sharp.php template (@script + @template) into a PHP Component subclass.
 */
final class Compiler
{
    private Scanner $scanner;

    private ElementEmitter $emitter;

    private int $listSerial = 0;

    private string $currentTemplate = '';

    /** @var (Closure(string, string): string)|null */
    private ?Closure $resolveComponent = null;

    public function __construct(?Scanner $scanner = null, ?ElementEmitter $emitter = null)
    {
        $this->scanner = $scanner ?? new Scanner();
        $this->emitter = $emitter ?? new ElementEmitter();
    }

    /**
     * @param (Closure(string, string): string)|null $resolveComponent
     * @return array{namespace: string, shortName: string, fqcn: string, code: string}
     */
    public function compile(
        string $source,
        string $className,
        string $namespace = 'Surface\\Toolkits\\Views\\Sharp\\Compiled',
        ?Closure $resolveComponent = null,
        ?string $templateName = null,
    ): array {
        // Resolving a component tag compiles that component's template with this same compiler, part way
        // through this one. Each compile keeps its own count of child lists, its own template name and
        // its own resolver, and hands the outer compile's back when it is done.
        $outer = [$this->listSerial, $this->currentTemplate, $this->resolveComponent];

        try {
            return $this->compileTemplate($source, $className, $namespace, $resolveComponent, $templateName);
        } finally {
            [$this->listSerial, $this->currentTemplate, $this->resolveComponent] = $outer;
        }
    }

    /**
     * @param (Closure(string, string): string)|null $resolveComponent
     * @return array{namespace: string, shortName: string, fqcn: string, code: string}
     */
    private function compileTemplate(
        string $source,
        string $className,
        string $namespace,
        ?Closure $resolveComponent,
        ?string $templateName,
    ): array {
        $this->listSerial = 0;
        $this->currentTemplate = $templateName ?? $className;
        $this->resolveComponent = $resolveComponent;

        $template = $this->extractSingleBlock($source, 'template', required: true);
        $script = $this->extractSingleBlock($source, 'script', required: false) ?? '';

        if (is_null($template) || trim($template) === '') {
            throw new SharpCompileError("Sharp template [{$this->currentTemplate}] is missing a @template ... @endtemplate block.");
        }

        [$scriptUses, $scriptBody] = $this->splitScript($script);
        $indentedScript = $this->indentScript($scriptBody);

        $nodes = $this->scanner->parse($template, $this->currentTemplate);
        $rootNode = $this->extractSingleRoot($nodes);

        $statements = [];
        $rootExpr = $this->emitNode($rootNode, $statements, indent: 8);

        $renderBody = "        extract(get_object_vars(\$this), EXTR_SKIP);\n";
        if ($statements !== []) {
            $renderBody .= "\n".implode("\n", $statements)."\n";
        }
        $renderBody .= "\n        return {$rootExpr};";

        $extraUses = $scriptUses === [] ? '' : "\n".implode("\n", $scriptUses);
        $fqcn = "{$namespace}\\{$className}";

        $code = <<<PHP
<?php

namespace {$namespace};

use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Elements\Children;
use Surface\Toolkits\Views\Elements\Spacer;
use Surface\Toolkits\Views\Elements\LazyColumn;
use Surface\Toolkits\Views\Elements\Column;
use Surface\Toolkits\Views\Elements\Row;
use Surface\Toolkits\Views\Elements\Flow;
use Surface\Toolkits\Views\Elements\Grid;
use Surface\Toolkits\Views\Elements\Link;
use Surface\Toolkits\Views\Elements\Tree;
use Surface\Toolkits\Views\Elements\Fixed;
use Surface\Toolkits\Views\Elements\Image;
use Surface\Toolkits\Views\Elements\Label;
use Surface\Toolkits\Views\Elements\Table;
use Surface\Toolkits\Views\Elements\Video;
use Surface\Toolkits\Views\Elements\Audio;
use Surface\Toolkits\Views\Elements\Button;
use Surface\Toolkits\Views\Elements\Canvas;
use Surface\Toolkits\Views\Elements\Slider;
use Surface\Toolkits\Views\Elements\Toggle;
use Surface\Toolkits\Views\Elements\Overlay;
use Surface\Toolkits\Views\Elements\Spinner;
use Surface\Toolkits\Views\Elements\Tab;
use Surface\Toolkits\Views\Elements\TabView;
use Surface\Toolkits\Views\Elements\WebView;
use Surface\Toolkits\Views\Elements\Checkbox;
use Surface\Toolkits\Views\Elements\ScrollBar;
use Surface\Toolkits\Views\Elements\ComboBox;
use Surface\Toolkits\Views\Elements\Dropdown;
use Surface\Toolkits\Views\Elements\ListView;
use Surface\Toolkits\Views\Elements\TextArea;
use Surface\Toolkits\Views\Elements\Separator;
use Surface\Toolkits\Views\Elements\SplitView;
use Surface\Toolkits\Views\Elements\TextInput;
use Surface\Toolkits\Views\Elements\Datepicker;
use Surface\Toolkits\Views\Elements\RadioGroup;
use Surface\Toolkits\Views\Elements\ScrollView;
use Surface\Toolkits\Views\Elements\ProgressBar;
use Surface\Toolkits\Views\Elements\ToggleButton;
use Surface\Toolkits\Views\Elements\CollectionView;
use Surface\Toolkits\Views\Elements\SegmentedControl;
use Surface\Contracts\Toolkits\UI\TextRun;{$extraUses}

class {$className} extends Component
{
{$indentedScript}
    public function render(): Element
    {
{$renderBody}
    }
}

PHP;

        return [
            'namespace' => $namespace,
            'shortName' => $className,
            'fqcn' => $fqcn,
            'code' => $code,
        ];
    }

    private function extractSingleBlock(string $source, string $block, bool $required): ?string
    {
        $count = preg_match_all('/@'.$block.'\b(.*?)@end'.$block.'\b/s', $source, $matches);
        if ($count === false || $count === 0) {
            if ($required) {
                throw new SharpCompileError("Sharp template [{$this->currentTemplate}] is missing a @{$block} ... @end{$block} block.");
            }

            return null;
        }

        if ($count > 1) {
            throw new SharpCompileError("Sharp template [{$this->currentTemplate}] has more than one @{$block} block.");
        }

        return $matches[1][0];
    }

    /**
     * @return array{0: list<string>, 1: string}
     */
    private function splitScript(string $script): array
    {
        $lines = explode("\n", str_replace("\r\n", "\n", $script));
        $uses = [];
        $bodyLines = [];
        $inHeader = true;

        foreach ($lines as $line) {
            if (!$inHeader) {
                $bodyLines[] = $line;
                continue;
            }

            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            if (str_starts_with($trimmed, 'use ')) {
                $uses[] = $trimmed;
                continue;
            }

            $inHeader = false;
            $bodyLines[] = $line;
        }

        return [$uses, implode("\n", $bodyLines)];
    }

    private function indentScript(string $script): string
    {
        $trimmed = trim($script);
        if ($trimmed === '') {
            return '';
        }

        $lines = explode("\n", $trimmed);
        $indented = array_map(static fn(string $line): string => $line === '' ? '' : '    '.$line, $lines);

        return implode("\n", $indented)."\n";
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @return array<string, mixed>
     */
    private function extractSingleRoot(array $nodes): array
    {
        $significant = array_values(array_filter(
            $nodes,
            static fn(array $n): bool => !($n['type'] === 'text' && trim($n['text']) === ''),
        ));

        if (count($significant) !== 1 || $significant[0]['type'] !== 'tag') {
            throw new SharpCompileError("Sharp template [{$this->currentTemplate}] must have exactly one root element.");
        }

        return $significant[0];
    }

    /**
     * @param array<string, mixed> $node
     * @param list<string> $statements
     */
    private function emitNode(array $node, array &$statements, int $indent): string
    {
        $tag = $node['tag'];
        $attrs = $node['attrs'];
        $bound = $node['bound'];
        $events = $node['events'];
        $children = $node['children'];
        $line = $node['line'];

        if ($tag === 'Children') {
            if ($attrs !== [] || $bound !== [] || $events !== []) {
                throw new SharpCompileError("<Children /> takes no attributes in [{$this->currentTemplate}] on line {$line}.");
            }

            return 'Children::slot()';
        }

        if ($this->emitter->isBuiltIn($tag)) {
            $expr = $this->emitter->emitBuiltIn($tag, $attrs, $bound, $events, $children, $this->currentTemplate, $line);

            if ($this->emitter->isContainer($tag)) {
                $childVar = $this->emitChildrenList($children, $statements, $indent);
                if (!is_null($childVar)) {
                    $expr .= "->with(...{$childVar})";
                }
            }

            return $expr;
        }

        if (is_null($this->resolveComponent)) {
            throw new SharpCompileError("Unknown Sharp tag [<{$tag}>] in [{$this->currentTemplate}] on line {$line}.");
        }

        $fqcn = ($this->resolveComponent)($tag, $this->currentTemplate);

        return $this->emitComponent($fqcn, $attrs, $bound, $events, $children, $statements, $indent);
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     * @param array<string, string> $events
     * @param list<array<string, mixed>> $children
     * @param list<string> $statements
     */
    private function emitComponent(
        string $fqcn,
        array $attrs,
        array $bound,
        array $events,
        array $children,
        array &$statements,
        int $indent,
    ): string {
        $propArgs = [];
        $commonAttrs = [];
        $commonBound = [];

        foreach ($attrs as $name => $value) {
            if ($this->emitter->isCommonAttribute($name)) {
                $commonAttrs[$name] = $value;
            } else {
                $propArgs[] = "{$name}: ".($value === true ? 'true' : var_export($value, true));
            }
        }

        foreach ($bound as $name => $expr) {
            if ($this->emitter->isCommonAttribute($name)) {
                $commonBound[$name] = $expr;
            } else {
                $propArgs[] = "{$name}: ({$expr})";
            }
        }

        foreach ($events as $event => $handler) {
            $propName = 'on'.ucfirst($event);
            $propArgs[] = "{$propName}: ".$this->emitter->compileHandler($handler);
        }

        $expr = '\\'.ltrim($fqcn, '\\').'::make('.implode(', ', $propArgs).')';
        $expr = $this->emitter->applyCommon($expr, $commonAttrs, $commonBound);

        $childVar = $this->emitChildrenList($children, $statements, $indent);
        if (!is_null($childVar)) {
            $expr .= "->with(...{$childVar})";
        }

        return $expr;
    }

    /**
     * @param list<array<string, mixed>> $children
     * @param list<string> $statements
     */
    private function emitChildrenList(array $children, array &$statements, int $indent): ?string
    {
        $significant = array_values(array_filter(
            $children,
            static fn(array $n): bool => !($n['type'] === 'text' && trim($n['text']) === ''),
        ));

        if ($significant === []) {
            return null;
        }

        $var = '$c'.(++$this->listSerial);
        $pad = str_repeat(' ', $indent);
        $statements[] = "{$pad}{$var} = [];";

        $this->emitChildNodes($significant, $var, $statements, $indent, insideForeach: false);

        return $var;
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @param list<string> $statements
     */
    private function emitChildNodes(
        array $nodes,
        string $listVar,
        array &$statements,
        int $indent,
        bool $insideForeach,
    ): void {
        $pad = str_repeat(' ', $indent);

        foreach ($nodes as $node) {
            if ($node['type'] === 'text') {
                if (trim($node['text']) === '') {
                    continue;
                }
                throw new SharpCompileError("Unexpected text inside container in [{$this->currentTemplate}] on line {$node['line']}.");
            }

            if ($node['type'] === 'tag') {
                if ($insideForeach && !isset($node['attrs']['key']) && !isset($node['bound']['key'])) {
                    throw new SharpCompileError(
                        "Child <{$node['tag']}> inside @foreach must have a [key] attribute in [{$this->currentTemplate}] on line {$node['line']}.",
                    );
                }

                $expr = $this->emitNode($node, $statements, $indent);
                $statements[] = "{$pad}{$listVar}[] = {$expr};";
                continue;
            }

            if ($node['type'] === 'if') {
                $branches = $node['branches'];
                $slotCounts = array_map(fn(array $b): int => $this->positionalSlots($b['children']), $branches);
                $maxSlots = max($slotCounts);
                $hasElse = false;

                foreach ($branches as $idx => $branch) {
                    $cond = $branch['condition'];
                    if ($idx === 0) {
                        $statements[] = "{$pad}if ({$cond}) {";
                    } elseif (!is_null($cond)) {
                        $statements[] = "{$pad}} elseif ({$cond}) {";
                    } else {
                        $hasElse = true;
                        $statements[] = "{$pad}} else {";
                    }

                    $this->emitChildNodes($branch['children'], $listVar, $statements, $indent + 4, $insideForeach);

                    $missing = $maxSlots - $slotCounts[$idx];
                    for ($i = 0; $i < $missing; $i++) {
                        $statements[] = "{$pad}    {$listVar}[] = null;";
                    }
                }

                if (!$hasElse && $maxSlots > 0) {
                    $statements[] = "{$pad}} else {";
                    for ($i = 0; $i < $maxSlots; $i++) {
                        $statements[] = "{$pad}    {$listVar}[] = null;";
                    }
                }

                $statements[] = "{$pad}}";
                continue;
            }

            if ($node['type'] === 'foreach') {
                $statements[] = "{$pad}foreach ({$node['expr']}) {";
                $this->emitChildNodes($node['children'], $listVar, $statements, $indent + 4, insideForeach: true);
                $statements[] = "{$pad}}";
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $nodes
     */
    private function positionalSlots(array $nodes): int
    {
        $count = 0;

        foreach ($nodes as $node) {
            if ($node['type'] === 'tag') {
                if (!isset($node['attrs']['key']) && !isset($node['bound']['key'])) {
                    $count++;
                }
            } elseif ($node['type'] === 'if') {
                $branchSlots = array_map(
                    fn(array $b): int => $this->positionalSlots($b['children']),
                    $node['branches'],
                );
                $count += max($branchSlots);
            }
        }

        return $count;
    }
}
