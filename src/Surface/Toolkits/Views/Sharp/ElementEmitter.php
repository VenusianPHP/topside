<?php

namespace Surface\Toolkits\Views\Sharp;

/**
 * Validates built-in Sharp element tags/attributes/events and emits PHP expressions for them.
 */
final class ElementEmitter
{
    /** @var list<string> */
    private array $commonAttributes = [
        'key', 'name', 'visible', 'enabled',
        'fill', 'align', 'minSize', 'maxSize', 'aspectRatio', 'margin', 'padding',
        'background', 'cornerRadius', 'border', 'clip', 'cursor',
        'tooltip', 'appear', 'disappear',
    ];

    /** @var array<string, list<string>> */
    private array $elementAttributes = [
        'Children' => [],
        'Spacer' => [],
        'LazyColumn' => ['count', 'rowHeight', 'spacing', 'overscan', 'first', 'last'],
        'Column' => ['spacing', 'justify'],
        'Row' => ['spacing', 'justify', 'homogeneous'],
        'Flow' => ['spacing'],
        'Grid' => ['columns', 'spacing'],
        'Fixed' => [],
        'Overlay' => [],
        'ScrollView' => ['horizontal', 'vertical', 'spacing', 'position'],
        'ScrollBar' => ['horizontal', 'maximum', 'page', 'value'],
        'SplitView' => ['horizontal', 'position'],
        'TabView' => ['titles', 'selected'],
        'Tab' => ['title', 'changed', 'closable', 'spacing'],
        'Label' => ['text', 'font', 'color', 'textAlign', 'wrap', 'truncate'],
        'Button' => ['label', 'font', 'color', 'textAlign', 'style', 'role', 'symbol', 'icon', 'iconPosition'],
        'Link' => ['text', 'url', 'font', 'color'],
        'TextInput' => ['value', 'placeholder', 'font', 'color', 'secret', 'borderless', 'search'],
        'TextArea' => ['value', 'readOnly', 'font', 'color', 'wrap'],
        'Checkbox' => ['label', 'checked'],
        'Toggle' => ['on'],
        'ToggleButton' => ['label', 'pressed'],
        'SegmentedControl' => ['options', 'selected'],
        'RadioGroup' => ['options', 'selected', 'disabledOptions', 'horizontal'],
        'Dropdown' => ['options', 'selected', 'icons', 'iconOnly'],
        'ComboBox' => ['value', 'options', 'completions'],
        'Datepicker' => ['date'],
        'Slider' => ['min', 'max', 'value'],
        'ProgressBar' => ['fraction'],
        'Spinner' => ['spinning'],
        'Separator' => ['horizontal'],
        'Image' => ['src', 'file', 'scaling'],
        'ListView' => ['rows', 'selected'],
        'CollectionView' => ['items'],
        'Table' => ['columns', 'rows'],
        'Tree' => ['nodes'],
        'WebView' => ['url', 'html', 'baseUrl'],
        'Video' => ['source', 'controls', 'autoplay', 'paused', 'muted', 'loop', 'volume'],
        'Audio' => ['source', 'controls', 'autoplay', 'paused', 'muted', 'loop', 'volume'],
        'Canvas' => ['surface', 'cursors', 'tooltips', 'focusable', 'takesTab', 'focus'],
    ];

    /** @var array<string, array<string, string>> */
    private array $elementEvents = [
        'Button' => ['click' => 'onClick'],
        'Link' => ['click' => 'onClick'],
        'Column' => ['click' => 'onClick'],
        'Row' => ['click' => 'onClick'],
        'Overlay' => ['click' => 'onClick'],
        'TextInput' => ['change' => 'onChange', 'submit' => 'onSubmit', 'cancel' => 'onCancel', 'focus' => 'onFocus', 'blur' => 'onBlur'],
        'TextArea' => ['change' => 'onChange'],
        'ComboBox' => ['change' => 'onChange', 'submit' => 'onSubmit'],
        'Checkbox' => ['change' => 'onChange'],
        'Toggle' => ['change' => 'onChange'],
        'ToggleButton' => ['change' => 'onChange'],
        'Slider' => ['change' => 'onChange'],
        'Dropdown' => ['change' => 'onChange'],
        'SegmentedControl' => ['change' => 'onChange'],
        'RadioGroup' => ['change' => 'onChange'],
        'TabView' => ['change' => 'onChange', 'close' => 'onClose', 'reorder' => 'onReorder'],
        'Datepicker' => ['change' => 'onChange'],
        'SplitView' => ['change' => 'onChange'],
        'Table' => ['select' => 'onSelect'],
        'Tree' => ['select' => 'onSelect'],
        'ListView' => ['select' => 'onSelect', 'activate' => 'onActivate'],
        'CollectionView' => ['select' => 'onSelect', 'activate' => 'onActivate'],
        'WebView' => ['loaded' => 'onLoaded', 'failed' => 'onFailed'],
        'Video' => ['playing' => 'onPlaying', 'paused' => 'onPaused', 'ended' => 'onEnded', 'failed' => 'onFailed'],
        'Audio' => ['playing' => 'onPlaying', 'paused' => 'onPaused', 'ended' => 'onEnded', 'failed' => 'onFailed'],
        'ScrollView' => ['scroll' => 'onScroll', 'resized' => 'onResized'],
        'ScrollBar' => ['change' => 'onChange'],
        'Canvas' => [
            'attached' => 'onAttached', 'resized' => 'onResized',
            'press' => 'onPress', 'release' => 'onRelease', 'move' => 'onMove',
            'enter' => 'onEnter', 'leave' => 'onLeave', 'scroll' => 'onScroll',
            'focus' => 'onFocus', 'blur' => 'onBlur', 'keyPress' => 'onKeyPress', 'keyRelease' => 'onKeyRelease',
            'text' => 'onText', 'command' => 'onCommand',
        ],
        'LazyColumn' => ['window' => 'onWindow', 'nearEnd' => 'onNearEnd', 'resized' => 'onResized'],
    ];

    /** @var array<string, string> what every element but <Children> hears: files dropped on it, and the drag before their drop */
    private array $commonEvents = [
        'drop' => 'onDrop', 'dragEnter' => 'onDragEnter', 'dragMove' => 'onDragMove', 'dragLeave' => 'onDragLeave',
    ];

    public function isBuiltIn(string $tag): bool
    {
        return array_key_exists($tag, $this->elementAttributes);
    }

    public function isCommonAttribute(string $name): bool
    {
        return in_array($name, $this->commonAttributes, true);
    }

    public function isContainer(string $tag): bool
    {
        return in_array($tag, [
            'Column', 'Row', 'Flow', 'Grid', 'Fixed', 'Overlay',
            'ScrollView', 'SplitView', 'TabView', 'Tab', 'LazyColumn',
        ], true);
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     * @param array<string, string> $events
     * @param list<array<string, mixed>> $children
     */
    public function emitBuiltIn(
        string $tag,
        array $attrs,
        array $bound,
        array $events,
        array $children,
        string $template,
        int $line,
    ): string {
        $this->validateAttributes($tag, $attrs, $bound, $template, $line);
        $this->validateEvents($tag, $events, $template, $line);

        $text = $this->directText($children);

        $expr = match ($tag) {
            'Spacer' => 'Spacer::make()',
            'Column' => $this->buildStack('Column', $attrs, $bound),
            'Row' => $this->buildStack('Row', $attrs, $bound),
            'LazyColumn' => $this->buildLazyColumn($attrs, $bound, $template, $line),
            'Label' => $this->buildLabel($attrs, $bound, $children, $template, $line),
            'Button' => $this->buildButton($attrs, $bound, $text),
            'TextInput' => $this->buildTextInput($attrs, $bound),
            'TextArea' => 'TextArea::make('.$this->textExpr($bound['value'] ?? null, $this->strAttr($attrs, 'value', $text)).', '.$this->boolExpr($bound['readOnly'] ?? null, $attrs['readOnly'] ?? 'false').')',
            'Checkbox' => 'Checkbox::make('.$this->textExpr($bound['label'] ?? null, $this->strAttr($attrs, 'label', $text)).', '.$this->boolExpr($bound['checked'] ?? null, $attrs['checked'] ?? 'false').')',
            'Toggle' => 'Toggle::make('.$this->boolExpr($bound['on'] ?? null, $attrs['on'] ?? 'false').')',
            'ToggleButton' => 'ToggleButton::make('.$this->textExpr($bound['label'] ?? null, $this->strAttr($attrs, 'label', $text)).', '.$this->boolExpr($bound['pressed'] ?? null, $attrs['pressed'] ?? 'false').')',
            'SegmentedControl' => 'SegmentedControl::make('.($bound['options'] ?? '[]').', '.$this->intExpr($bound['selected'] ?? null, $attrs['selected'] ?? '0').')',
            'RadioGroup' => $this->buildRadioGroup($attrs, $bound),
            'ComboBox' => 'ComboBox::make('.$this->textExpr($bound['value'] ?? null, $this->strAttr($attrs, 'value', '')).', '.($bound['completions'] ?? $bound['options'] ?? '[]').')',
            'Datepicker' => 'Datepicker::make('.($bound['date'] ?? 'null').')',
            'Spinner' => 'Spinner::make('.$this->boolExpr($bound['spinning'] ?? null, $attrs['spinning'] ?? 'true').')',
            'Separator' => 'Separator::make('.$this->boolExpr($bound['horizontal'] ?? null, $attrs['horizontal'] ?? 'true').')',
            'Slider' => 'Slider::make('.$this->floatExpr($bound['min'] ?? null, $attrs['min'] ?? '0.0').', '.$this->floatExpr($bound['max'] ?? null, $attrs['max'] ?? '100.0').', '.$this->floatExpr($bound['value'] ?? null, $attrs['value'] ?? '0.0').')',
            'ProgressBar' => 'ProgressBar::make('.$this->nullableFloatExpr($bound['fraction'] ?? null, $attrs['fraction'] ?? '0.0').')',
            'Dropdown' => $this->buildDropdown($attrs, $bound),
            'Link' => 'Link::make('.$this->textExpr($bound['text'] ?? null, $this->strAttr($attrs, 'text', $text)).', '.$this->textExpr($bound['url'] ?? null, $this->strAttr($attrs, 'url', '')).')',
            'Image' => $this->buildImage($attrs, $bound),
            'ScrollView' => $this->buildScrollView($attrs, $bound, $template, $line),
            'ScrollBar' => 'ScrollBar::make('.$this->boolExpr($bound['horizontal'] ?? null, $attrs['horizontal'] ?? 'false').', '.$this->floatExpr($bound['maximum'] ?? null, $attrs['maximum'] ?? '0.0').', '.$this->floatExpr($bound['page'] ?? null, $attrs['page'] ?? '0.0').', '.$this->floatExpr($bound['value'] ?? null, $attrs['value'] ?? '0.0').')',
            'SplitView' => 'SplitView::make('.$this->boolExpr($bound['horizontal'] ?? null, $attrs['horizontal'] ?? 'true').', '.$this->floatExpr($bound['position'] ?? null, $attrs['position'] ?? '0.5').')',
            'TabView' => 'TabView::make('.($bound['titles'] ?? '[]').', '.$this->intExpr($bound['selected'] ?? null, $attrs['selected'] ?? '0').')',
            'Tab' => $this->buildTab($attrs, $bound),
            'Grid' => 'Grid::make('.$this->intExpr($bound['columns'] ?? null, $attrs['columns'] ?? '2').', '.$this->intExpr($bound['spacing'] ?? null, $attrs['spacing'] ?? '0').')',
            'Flow' => 'Flow::make('.$this->intExpr($bound['spacing'] ?? null, $attrs['spacing'] ?? '0').')',
            'Fixed' => 'Fixed::make()',
            'Overlay' => 'Overlay::make()',
            'ListView' => 'ListView::make('.($bound['rows'] ?? '[]').', '.($bound['selected'] ?? (isset($attrs['selected']) ? var_export((string) $attrs['selected'], true) : 'null')).')',
            'CollectionView' => 'CollectionView::make('.($bound['items'] ?? '[]').')',
            'Table' => 'Table::make('.($bound['columns'] ?? '[]').', '.($bound['rows'] ?? '[]').')',
            'Tree' => 'Tree::make('.($bound['nodes'] ?? '[]').')',
            'WebView' => $this->buildWebView($attrs, $bound),
            'Video', 'Audio' => $this->buildMedia($tag, $attrs, $bound),
            'Canvas' => $this->buildCanvas($attrs, $bound, $template, $line),
            default => throw new SharpCompileError("Unknown Sharp tag [<{$tag}>] in [{$template}] on line {$line}."),
        };

        $expr = $this->applyTextExtras($expr, $attrs, $bound);
        $expr = $this->applyCommon($expr, $attrs, $bound);

        $allowedEvents = $this->eventsOf($tag);
        foreach ($events as $event => $handler) {
            $expr .= '->'.$allowedEvents[$event].'('.$this->compileHandler($handler).')';
        }

        return $expr;
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    public function applyCommon(string $expr, array $attrs, array $bound): string
    {
        if (isset($bound['key'])) {
            $expr .= "->key({$bound['key']})";
        } elseif (isset($attrs['key'])) {
            $expr .= '->key('.var_export((string) $attrs['key'], true).')';
        }

        if (isset($bound['name'])) {
            $expr .= "->name({$bound['name']})";
        } elseif (isset($attrs['name'])) {
            $expr .= '->name('.var_export((string) $attrs['name'], true).')';
        }

        if (isset($bound['visible'])) {
            $expr .= "->visible((bool) ({$bound['visible']}))";
        } elseif (isset($attrs['visible'])) {
            $expr .= '->visible('.$this->boolExpr(null, $attrs['visible']).')';
        }

        if (isset($bound['enabled'])) {
            $expr .= "->enabled((bool) ({$bound['enabled']}))";
        } elseif (isset($attrs['enabled'])) {
            $expr .= '->enabled('.$this->boolExpr(null, $attrs['enabled']).')';
        }

        if (isset($bound['fill'])) {
            $expr .= "->fill({$bound['fill']})";
        } elseif (isset($attrs['fill'])) {
            $expr .= $attrs['fill'] === true ? '->fill()' : '->fill('.var_export((string) $attrs['fill'], true).')';
        }

        foreach (['align', 'minSize', 'maxSize', 'aspectRatio', 'margin', 'padding', 'background', 'cornerRadius', 'border', 'cursor', 'tooltip', 'appear', 'disappear'] as $attr) {
            if (isset($bound[$attr])) {
                $expr .= "->{$attr}({$bound[$attr]})";
            } elseif (isset($attrs[$attr])) {
                $val = $attrs[$attr] === true ? 'true' : var_export((string) $attrs[$attr], true);
                $expr .= "->{$attr}({$val})";
            }
        }

        if (isset($bound['clip'])) {
            $expr .= "->clip((bool) ({$bound['clip']}))";
        } elseif (isset($attrs['clip'])) {
            $expr .= '->clip('.$this->boolExpr(null, $attrs['clip']).')';
        }

        return $expr;
    }

    public function compileHandler(string $handler): string
    {
        $trimmed = trim($handler);

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $trimmed) === 1) {
            return '$this->'.$trimmed.'(...)';
        }

        if (preg_match('/^(?:static\s+)?(?:fn|function)\s*\(/', $trimmed) === 1) {
            return $trimmed;
        }

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*\s*\(.*\)$/s', $trimmed) === 1) {
            return 'fn () => $this->'.$trimmed;
        }

        return $trimmed;
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function validateAttributes(string $tag, array $attrs, array $bound, string $template, int $line): void
    {
        $allowed = [...$this->commonAttributes, ...($this->elementAttributes[$tag] ?? [])];

        foreach ([...array_keys($attrs), ...array_keys($bound)] as $name) {
            if (!in_array($name, $allowed, true)) {
                $known = implode(', ', $allowed);
                throw new SharpCompileError("Unknown attribute [{$name}] on <{$tag}> in [{$template}] on line {$line}; allowed: {$known}.");
            }
        }
    }

    /**
     * @return array<string, string> each event the element has and the method that takes its handler
     */
    private function eventsOf(string $tag): array
    {
        return [...($this->elementEvents[$tag] ?? []), ...$this->commonEvents];
    }

    /**
     * An element accepts files while it has a handler for their drop, so one that hears only the drag
     * would never hear it.
     *
     * @param array<string, string> $events
     */
    private function validateEvents(string $tag, array $events, string $template, int $line): void
    {
        $allowed = $this->eventsOf($tag);

        foreach (array_keys($events) as $event) {
            if (!isset($allowed[$event])) {
                $known = implode(', ', array_keys($allowed));
                throw new SharpCompileError("Unknown event [@{$event}] on <{$tag}> in [{$template}] on line {$line}; allowed: {$known}.");
            }

            if (isset($this->commonEvents[$event]) && !isset($events['drop'])) {
                throw new SharpCompileError("<{$tag}> hears [@{$event}] and has no [@drop] in [{$template}] on line {$line}: it accepts files only with one.");
            }
        }
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function buildStack(string $class, array $attrs, array $bound): string
    {
        $expr = "{$class}::make(".$this->intExpr($bound['spacing'] ?? null, $attrs['spacing'] ?? '0').')';
        $expr = $this->chainString($expr, 'justify', $attrs, $bound);
        if ($class === 'Row') {
            $expr = $this->chainBool($expr, 'homogeneous', $attrs, $bound);
        }

        return $expr;
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function buildLazyColumn(array $attrs, array $bound, string $template, int $line): string
    {
        if (!isset($bound['count']) && !isset($attrs['count'])) {
            throw new SharpCompileError("<LazyColumn> requires [count] in [{$template}] on line {$line}.");
        }
        if (!isset($bound['rowHeight']) && !isset($attrs['rowHeight'])) {
            throw new SharpCompileError("<LazyColumn> requires [rowHeight] in [{$template}] on line {$line}.");
        }

        $expr = 'LazyColumn::make('.$this->intExpr($bound['count'] ?? null, $attrs['count'] ?? '0').', '.$this->intExpr($bound['rowHeight'] ?? null, $attrs['rowHeight'] ?? '0').')';

        foreach (['spacing', 'overscan', 'first', 'last'] as $prop) {
            if (isset($bound[$prop])) {
                $expr .= "->{$prop}((int) ({$bound[$prop]}))";
            } elseif (isset($attrs[$prop])) {
                $expr .= "->{$prop}(".((int) $attrs[$prop]).')';
            }
        }

        return $expr;
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     * @param list<array<string, mixed>> $children
     */
    private function buildLabel(array $attrs, array $bound, array $children, string $template, int $line): string
    {
        $hasTags = false;
        foreach ($children as $child) {
            if ($child['type'] === 'tag') {
                $hasTags = true;
                break;
            }
            if ($child['type'] !== 'text') {
                throw new SharpCompileError("Directives are not allowed inside <Label> in [{$template}] on line {$line}.");
            }
        }

        if (!$hasTags) {
            $expr = 'Label::make('.$this->textExpr($bound['text'] ?? null, $this->strAttr($attrs, 'text', $this->directText($children))).')';
        } else {
            $runs = [];
            $this->collectLabelRuns($children, false, null, $runs, $template);
            $runCode = [];
            $plain = [];
            foreach ($runs as $run) {
                $te = $this->textExpr(null, $run['text']);
                $plain[] = $te;
                $runCode[] = 'TextRun::make('.$te.', '.($run['bold'] ? 'true' : 'false').', '.($run['color'] ?? 'null').')';
            }
            $expr = 'Label::make('.($plain === [] ? "''" : implode(' . ', $plain)).')->runs(['.implode(', ', $runCode).'])';
        }

        return $this->chainBool($expr, 'truncate', $attrs, $bound);
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @param list<array{text: string, bold: bool, color: ?string}> $runs
     */
    private function collectLabelRuns(array $nodes, bool $bold, ?string $color, array &$runs, string $template): void
    {
        foreach ($nodes as $node) {
            if ($node['type'] === 'text') {
                if ($node['text'] !== '') {
                    $runs[] = ['text' => $node['text'], 'bold' => $bold, 'color' => $color];
                }
                continue;
            }

            if ($node['type'] === 'tag') {
                if ($node['tag'] === 'b') {
                    if ($node['attrs'] !== [] || $node['bound'] !== [] || $node['events'] !== []) {
                        throw new SharpCompileError("<b> inside <Label> takes no attributes in [{$template}] on line {$node['line']}.");
                    }
                    $this->collectLabelRuns($node['children'], true, $color, $runs, $template);
                    continue;
                }

                if ($node['tag'] === 'span') {
                    $nextColor = $color;
                    foreach ($node['attrs'] as $k => $v) {
                        if ($k !== 'color') {
                            throw new SharpCompileError("Unknown attribute [{$k}] on <span> in [{$template}] on line {$node['line']}.");
                        }
                        $nextColor = var_export((string) $v, true);
                    }
                    foreach ($node['bound'] as $k => $v) {
                        if ($k !== 'color') {
                            throw new SharpCompileError("Unknown attribute [:{$k}] on <span> in [{$template}] on line {$node['line']}.");
                        }
                        $nextColor = "({$v})";
                    }
                    $this->collectLabelRuns($node['children'], $bold, $nextColor, $runs, $template);
                    continue;
                }

                throw new SharpCompileError("Tag [<{$node['tag']}>] is not allowed inside <Label> in [{$template}] on line {$node['line']}; only <b> and <span> are allowed.");
            }

            throw new SharpCompileError("Unexpected node inside <Label> in [{$template}] on line {$node['line']}.");
        }
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function buildButton(array $attrs, array $bound, string $text): string
    {
        $expr = 'Button::make('.$this->textExpr($bound['label'] ?? null, $this->strAttr($attrs, 'label', $text)).')';
        if (isset($bound['style'])) {
            $expr .= "->buttonStyle({$bound['style']})";
        } elseif (isset($attrs['style'])) {
            $expr .= '->buttonStyle('.var_export((string) $attrs['style'], true).')';
        }
        $expr = $this->chainString($expr, 'role', $attrs, $bound);
        $expr = $this->chainString($expr, 'symbol', $attrs, $bound);
        $expr = $this->chainString($expr, 'icon', $attrs, $bound);

        return $this->chainString($expr, 'iconPosition', $attrs, $bound);
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function buildRadioGroup(array $attrs, array $bound): string
    {
        $expr = 'RadioGroup::make('.($bound['options'] ?? '[]').', '
            .$this->intExpr($bound['selected'] ?? null, $attrs['selected'] ?? '0').', '
            .$this->boolExpr($bound['horizontal'] ?? null, $attrs['horizontal'] ?? 'false').')';

        return isset($bound['disabledOptions']) ? "{$expr}->disabledOptions({$bound['disabledOptions']})" : $expr;
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function buildTextInput(array $attrs, array $bound): string
    {
        $val = $this->textExpr($bound['value'] ?? null, $this->strAttr($attrs, 'value', ''));
        $ph = isset($bound['placeholder'])
            ? "({$bound['placeholder']})"
            : (isset($attrs['placeholder']) ? var_export((string) $attrs['placeholder'], true) : 'null');
        $expr = "TextInput::make({$val}, {$ph})";
        $expr = $this->chainBool($expr, 'secret', $attrs, $bound);

        $expr = $this->chainBool($expr, 'borderless', $attrs, $bound);

        return $this->chainBool($expr, 'search', $attrs, $bound);
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function buildDropdown(array $attrs, array $bound): string
    {
        $expr = 'Dropdown::make('.($bound['options'] ?? '[]').', '.$this->intExpr($bound['selected'] ?? null, $attrs['selected'] ?? '0').')';
        if (isset($bound['icons'])) {
            $expr .= "->icons({$bound['icons']})";
        }

        return $this->chainBool($expr, 'iconOnly', $attrs, $bound);
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function buildImage(array $attrs, array $bound): string
    {
        $file = isset($bound['src'])
            ? "({$bound['src']})"
            : (isset($bound['file'])
                ? "({$bound['file']})"
                : (isset($attrs['src'])
                    ? var_export((string) $attrs['src'], true)
                    : (isset($attrs['file']) ? var_export((string) $attrs['file'], true) : 'null')));

        return $this->chainString("Image::make({$file})", 'scaling', $attrs, $bound);
    }

    /**
     * Its position is a handle the view keeps, so it can only be bound.
     *
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function buildScrollView(array $attrs, array $bound, string $template, int $line): string
    {
        if (isset($attrs['position'])) {
            throw new SharpCompileError("<ScrollView> takes [position] only bound, as [:position], in [{$template}] on line {$line}.");
        }

        $expr = 'ScrollView::make('.$this->boolExpr($bound['horizontal'] ?? null, $attrs['horizontal'] ?? 'false').', '.$this->boolExpr($bound['vertical'] ?? null, $attrs['vertical'] ?? 'true').')';
        if (isset($bound['spacing'])) {
            $expr .= "->spacing((int) ({$bound['spacing']}))";
        } elseif (isset($attrs['spacing'])) {
            $expr .= '->spacing('.((int) $attrs['spacing']).')';
        }
        if (isset($bound['position'])) {
            $expr .= "->position({$bound['position']})";
        }

        return $expr;
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function buildTab(array $attrs, array $bound): string
    {
        $expr = 'Tab::make('.$this->textExpr($bound['title'] ?? null, $this->strAttr($attrs, 'title', '')).')';
        $expr = $this->chainBool($expr, 'changed', $attrs, $bound);
        $expr = $this->chainBool($expr, 'closable', $attrs, $bound);

        return (isset($bound['spacing']) || isset($attrs['spacing']))
            ? "{$expr}->spacing(".$this->intExpr($bound['spacing'] ?? null, $attrs['spacing'] ?? '0').')'
            : $expr;
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function buildWebView(array $attrs, array $bound): string
    {
        $url = isset($bound['url']) ? "({$bound['url']})" : (isset($attrs['url']) ? var_export((string) $attrs['url'], true) : 'null');
        $expr = "WebView::make({$url})";
        $base = isset($bound['baseUrl']) ? "({$bound['baseUrl']})" : (isset($attrs['baseUrl']) ? var_export((string) $attrs['baseUrl'], true) : 'null');
        if (isset($bound['html'])) {
            $expr .= "->html(({$bound['html']}), {$base})";
        } elseif (isset($attrs['html'])) {
            $expr .= '->html('.var_export((string) $attrs['html'], true).", {$base})";
        }

        return $expr;
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function buildMedia(string $class, array $attrs, array $bound): string
    {
        $source = isset($bound['source']) ? "({$bound['source']})" : (isset($attrs['source']) ? var_export((string) $attrs['source'], true) : 'null');

        $expr = "{$class}::make({$source})";
        foreach (['controls', 'autoplay', 'paused', 'muted', 'loop'] as $prop) {
            $expr = $this->chainBool($expr, $prop, $attrs, $bound);
        }

        if (isset($bound['volume']) || isset($attrs['volume'])) {
            $expr .= '->volume('.$this->floatExpr($bound['volume'] ?? null, $attrs['volume'] ?? '1.0').')';
        }

        return $expr;
    }

    /**
     * A surface is an object, so it can only be bound: surface="..." names nothing a canvas can host.
     * Its cursor and tooltip areas are lists of objects, and its focus handle is one, so they are only bound too.
     *
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function buildCanvas(array $attrs, array $bound, string $template, int $line): string
    {
        if (!isset($bound['surface'])) {
            throw new SharpCompileError("<Canvas> requires a bound [:surface] in [{$template}] on line {$line}.");
        }

        $expr = "Canvas::make({$bound['surface']})";

        foreach (['cursors', 'tooltips', 'focus'] as $given) {
            if (isset($attrs[$given])) {
                throw new SharpCompileError("<Canvas> takes [{$given}] only bound, as [:{$given}], in [{$template}] on line {$line}.");
            }

            if (isset($bound[$given])) {
                $expr .= "->{$given}({$bound[$given]})";
            }
        }

        $expr = $this->chainBool($expr, 'focusable', $attrs, $bound);

        return $this->chainBool($expr, 'takesTab', $attrs, $bound);
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function applyTextExtras(string $expr, array $attrs, array $bound): string
    {
        $expr = $this->chainString($expr, 'font', $attrs, $bound);
        $expr = $this->chainString($expr, 'color', $attrs, $bound);
        $expr = $this->chainString($expr, 'textAlign', $attrs, $bound);

        return $this->chainBool($expr, 'wrap', $attrs, $bound);
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function chainString(string $expr, string $prop, array $attrs, array $bound): string
    {
        if (isset($bound[$prop])) {
            return "{$expr}->{$prop}({$bound[$prop]})";
        }
        if (isset($attrs[$prop])) {
            return "{$expr}->{$prop}(".var_export((string) $attrs[$prop], true).')';
        }

        return $expr;
    }

    /**
     * @param array<string, string|true> $attrs
     * @param array<string, string> $bound
     */
    private function chainBool(string $expr, string $prop, array $attrs, array $bound): string
    {
        if (isset($bound[$prop])) {
            return "{$expr}->{$prop}((bool) ({$bound[$prop]}))";
        }
        if (isset($attrs[$prop])) {
            return "{$expr}->{$prop}(".$this->boolExpr(null, $attrs[$prop]).')';
        }

        return $expr;
    }

    private function textExpr(?string $boundExpr, string $raw): string
    {
        if (!is_null($boundExpr)) {
            return "(string) ({$boundExpr})";
        }
        if (!str_contains($raw, '{{')) {
            return var_export($raw, true);
        }

        $parts = preg_split('/(\{\{.*?\}\})/s', $raw, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $chunks = [];
        foreach ($parts as $part) {
            if (str_starts_with($part, '{{') && str_ends_with($part, '}}')) {
                $chunks[] = '(string) ('.trim(substr($part, 2, -2)).')';
            } else {
                $chunks[] = var_export($part, true);
            }
        }

        return implode(' . ', $chunks);
    }

    /**
     * @param array<string, string|true> $attrs
     */
    private function strAttr(array $attrs, string $name, string $default): string
    {
        if (!isset($attrs[$name])) {
            return $default;
        }

        return $attrs[$name] === true ? 'true' : $attrs[$name];
    }

    private function boolExpr(?string $bound, string|bool $literal): string
    {
        if (!is_null($bound)) {
            return "(bool) ({$bound})";
        }
        if (is_bool($literal)) {
            return $literal ? 'true' : 'false';
        }

        return in_array(strtolower(trim($literal)), ['true', '1', 'yes'], true) ? 'true' : 'false';
    }

    private function intExpr(?string $bound, string|bool $literal): string
    {
        return !is_null($bound) ? "(int) ({$bound})" : (string) ((int) $literal);
    }

    private function floatExpr(?string $bound, string|bool $literal): string
    {
        return !is_null($bound) ? "(float) ({$bound})" : var_export((float) $literal, true);
    }

    private function nullableFloatExpr(?string $bound, string|bool $literal): string
    {
        if (!is_null($bound)) {
            return "({$bound})";
        }

        return is_string($literal) && strtolower(trim($literal)) === 'null' ? 'null' : var_export((float) $literal, true);
    }

    /**
     * @param list<array<string, mixed>> $children
     */
    private function directText(array $children): string
    {
        $text = '';
        foreach ($children as $child) {
            if ($child['type'] === 'text') {
                $text .= $child['text'];
            }
        }

        return trim($text);
    }
}
