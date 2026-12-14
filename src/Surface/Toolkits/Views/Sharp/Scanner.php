<?php

namespace Surface\Toolkits\Views\Sharp;

/**
 * Scans a Sharp @template block into an AST of tag, text, @if, and @foreach nodes.
 */
final class Scanner
{
    private string $templateName = '';

    /**
     * @return list<array<string, mixed>>
     */
    public function parse(string $template, string $templateName): array
    {
        $this->templateName = $templateName;
        $stripped = $this->stripComments($template);
        $len = strlen($stripped);
        $pos = 0;
        $line = 1;

        [$nodes] = $this->parseSequence($stripped, $pos, $len, $line, stopTags: [], stopDirectives: []);

        return $nodes;
    }

    /**
     * Strips {{-- ... --}} comments while preserving line numbers.
     */
    private function stripComments(string $template): string
    {
        return (string) preg_replace_callback(
            '/\{\{--.*?--\}\}/s',
            static fn(array $m): string => str_repeat("\n", substr_count($m[0], "\n")),
            str_replace("\r\n", "\n", $template),
        );
    }

    /**
     * @param list<string> $stopTags
     * @param list<string> $stopDirectives
     * @return array{0: list<array<string, mixed>>, 1: ?string}
     */
    private function parseSequence(
        string $src,
        int &$pos,
        int $len,
        int &$line,
        array $stopTags,
        array $stopDirectives,
    ): array {
        $nodes = [];
        $textBuf = '';
        $textLine = $line;

        $flushText = static function () use (&$nodes, &$textBuf, &$textLine): void {
            if ($textBuf !== '') {
                $nodes[] = ['type' => 'text', 'text' => $textBuf, 'line' => $textLine];
                $textBuf = '';
            }
        };

        while ($pos < $len) {
            $ch = $src[$pos];

            if ($ch === '<') {
                if ($pos + 1 < $len && $src[$pos + 1] === '/') {
                    $flushText();
                    $closeLine = $line;
                    $pos += 2;
                    $this->skipWhitespace($src, $pos, $len, $line);
                    $tagName = $this->readIdentifier($src, $pos, $len);
                    $this->skipWhitespace($src, $pos, $len, $line);
                    if ($pos >= $len || $src[$pos] !== '>') {
                        throw new SharpCompileError("Malformed closing tag </{$tagName}> in [{$this->templateName}] on line {$closeLine}.");
                    }
                    $pos++;

                    if (in_array($tagName, $stopTags, true)) {
                        return [$nodes, "</{$tagName}>"];
                    }

                    throw new SharpCompileError("Unexpected closing tag </{$tagName}> in [{$this->templateName}] on line {$closeLine}.");
                }

                if ($pos + 1 < $len && ctype_alpha($src[$pos + 1])) {
                    $flushText();
                    $nodes[] = $this->parseTag($src, $pos, $len, $line);
                    continue;
                }
            }

            if ($ch === '@') {
                $directive = $this->peekDirective($src, $pos, $len);
                if (!is_null($directive)) {
                    $flushText();

                    if (in_array($directive, $stopDirectives, true)) {
                        return [$nodes, "@{$directive}"];
                    }

                    if ($directive === 'if') {
                        $nodes[] = $this->parseIf($src, $pos, $len, $line);
                        continue;
                    }

                    if ($directive === 'foreach') {
                        $nodes[] = $this->parseForeach($src, $pos, $len, $line);
                        continue;
                    }

                    throw new SharpCompileError("Unexpected directive @{$directive} in [{$this->templateName}] on line {$line}.");
                }
            }

            if ($textBuf === '') {
                $textLine = $line;
            }
            if ($ch === "\n") {
                $line++;
            }
            $textBuf .= $ch;
            $pos++;
        }

        $flushText();

        if ($stopTags !== []) {
            throw new SharpCompileError("Unclosed tag <{$stopTags[0]}> in [{$this->templateName}].");
        }
        if ($stopDirectives !== []) {
            throw new SharpCompileError("Unclosed directive expecting @{$stopDirectives[0]} in [{$this->templateName}].");
        }

        return [$nodes, null];
    }

    /**
     * @return array<string, mixed>
     */
    private function parseTag(string $src, int &$pos, int $len, int &$line): array
    {
        $tagLine = $line;
        $pos++;
        $tag = $this->readIdentifier($src, $pos, $len);

        if ($tag === '') {
            throw new SharpCompileError("Expected tag name after '<' in [{$this->templateName}] on line {$tagLine}.");
        }

        $attrs = [];
        $bound = [];
        $events = [];
        $selfClosing = false;

        while ($pos < $len) {
            $this->skipWhitespace($src, $pos, $len, $line);
            if ($pos >= $len) {
                throw new SharpCompileError("Unclosed opening tag <{$tag}> in [{$this->templateName}] on line {$tagLine}.");
            }

            if ($src[$pos] === '/' && $pos + 1 < $len && $src[$pos + 1] === '>') {
                $selfClosing = true;
                $pos += 2;
                break;
            }

            if ($src[$pos] === '>') {
                $pos++;
                break;
            }

            $prefix = '';
            if ($src[$pos] === ':' || $src[$pos] === '@') {
                $prefix = $src[$pos];
                $pos++;
            }

            $attrName = $this->readAttrName($src, $pos, $len);
            if ($attrName === '') {
                throw new SharpCompileError("Unexpected character '{$src[$pos]}' in <{$tag}> in [{$this->templateName}] on line {$line}.");
            }

            $this->skipWhitespace($src, $pos, $len, $line);

            if ($pos < $len && $src[$pos] === '=') {
                $pos++;
                $this->skipWhitespace($src, $pos, $len, $line);

                if ($pos >= $len || $src[$pos] !== '"') {
                    throw new SharpCompileError("Expected '\"' for attribute [{$prefix}{$attrName}] on <{$tag}> in [{$this->templateName}] on line {$line}.");
                }

                $pos++;
                $valStart = $pos;
                while ($pos < $len && $src[$pos] !== '"') {
                    if ($src[$pos] === "\n") {
                        $line++;
                    }
                    $pos++;
                }

                if ($pos >= $len) {
                    throw new SharpCompileError("Unterminated attribute value for [{$prefix}{$attrName}] on <{$tag}> in [{$this->templateName}] on line {$line}.");
                }

                $val = substr($src, $valStart, $pos - $valStart);
                $pos++;

                if ($prefix === '@') {
                    $events[$attrName] = $val;
                } elseif ($prefix === ':') {
                    $bound[$attrName] = $val;
                } else {
                    $attrs[$attrName] = $val;
                }
            } else {
                if ($prefix !== '') {
                    throw new SharpCompileError("Attribute [{$prefix}{$attrName}] on <{$tag}> requires a value in [{$this->templateName}] on line {$line}.");
                }
                $attrs[$attrName] = true;
            }
        }

        $children = [];
        if (!$selfClosing) {
            [$children] = $this->parseSequence($src, $pos, $len, $line, stopTags: [$tag], stopDirectives: []);
        }

        return [
            'type' => 'tag',
            'tag' => $tag,
            'attrs' => $attrs,
            'bound' => $bound,
            'events' => $events,
            'children' => $children,
            'line' => $tagLine,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function parseIf(string $src, int &$pos, int $len, int &$line): array
    {
        $ifLine = $line;
        $pos += 3;
        $condition = $this->readDirectiveParenthesized($src, $pos, $len, $line, '@if');
        $branches = [];

        [$children, $stopper] = $this->parseSequence($src, $pos, $len, $line, stopTags: [], stopDirectives: ['elseif', 'else', 'endif']);
        $branches[] = ['condition' => $condition, 'children' => $children, 'line' => $ifLine];

        while ($stopper === '@elseif') {
            $branchLine = $line;
            $pos += 7;
            $cond = $this->readDirectiveParenthesized($src, $pos, $len, $line, '@elseif');
            [$children, $stopper] = $this->parseSequence($src, $pos, $len, $line, stopTags: [], stopDirectives: ['elseif', 'else', 'endif']);
            $branches[] = ['condition' => $cond, 'children' => $children, 'line' => $branchLine];
        }

        if ($stopper === '@else') {
            $elseLine = $line;
            $pos += 5;
            [$children, $stopper] = $this->parseSequence($src, $pos, $len, $line, stopTags: [], stopDirectives: ['endif']);
            $branches[] = ['condition' => null, 'children' => $children, 'line' => $elseLine];
        }

        if ($stopper !== '@endif') {
            throw new SharpCompileError("Unclosed @if started on line {$ifLine} in [{$this->templateName}].");
        }
        $pos += 6;

        return [
            'type' => 'if',
            'branches' => $branches,
            'line' => $ifLine,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function parseForeach(string $src, int &$pos, int $len, int &$line): array
    {
        $foreachLine = $line;
        $pos += 8;
        $expr = $this->readDirectiveParenthesized($src, $pos, $len, $line, '@foreach');

        [$children, $stopper] = $this->parseSequence($src, $pos, $len, $line, stopTags: [], stopDirectives: ['endforeach']);
        if ($stopper !== '@endforeach') {
            throw new SharpCompileError("Unclosed @foreach started on line {$foreachLine} in [{$this->templateName}].");
        }
        $pos += 11;

        return [
            'type' => 'foreach',
            'expr' => $expr,
            'children' => $children,
            'line' => $foreachLine,
        ];
    }

    private function peekDirective(string $src, int $pos, int $len): ?string
    {
        foreach (['endforeach', 'foreach', 'elseif', 'endif', 'else', 'if'] as $word) {
            $wlen = strlen($word);
            if ($pos + 1 + $wlen <= $len && substr($src, $pos + 1, $wlen) === $word) {
                $after = $pos + 1 + $wlen;
                if ($after >= $len || (!ctype_alnum($src[$after]) && $src[$after] !== '_')) {
                    return $word;
                }
            }
        }

        return null;
    }

    private function readDirectiveParenthesized(string $src, int &$pos, int $len, int &$line, string $name): string
    {
        $startLine = $line;
        $this->skipWhitespace($src, $pos, $len, $line);

        if ($pos >= $len || $src[$pos] !== '(') {
            throw new SharpCompileError("Expected '(' after {$name} in [{$this->templateName}] on line {$startLine}.");
        }

        $pos++;
        $start = $pos;
        $depth = 1;
        $quote = null;

        while ($pos < $len && $depth > 0) {
            $c = $src[$pos];
            if ($c === "\n") {
                $line++;
            }

            if (!is_null($quote)) {
                if ($c === '\\' && $pos + 1 < $len) {
                    $pos += 2;
                    continue;
                }
                if ($c === $quote) {
                    $quote = null;
                }
                $pos++;
                continue;
            }

            if ($c === "'" || $c === '"') {
                $quote = $c;
            } elseif ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                $depth--;
                if ($depth === 0) {
                    $expr = substr($src, $start, $pos - $start);
                    $pos++;

                    return trim($expr);
                }
            }
            $pos++;
        }

        throw new SharpCompileError("Unclosed '(' in {$name} in [{$this->templateName}] on line {$startLine}.");
    }

    private function skipWhitespace(string $src, int &$pos, int $len, int &$line): void
    {
        while ($pos < $len && ($src[$pos] === ' ' || $src[$pos] === "\t" || $src[$pos] === "\n" || $src[$pos] === "\r")) {
            if ($src[$pos] === "\n") {
                $line++;
            }
            $pos++;
        }
    }

    private function readIdentifier(string $src, int &$pos, int $len): string
    {
        $start = $pos;
        while ($pos < $len && (ctype_alnum($src[$pos]) || $src[$pos] === '_')) {
            $pos++;
        }

        return substr($src, $start, $pos - $start);
    }

    private function readAttrName(string $src, int &$pos, int $len): string
    {
        $start = $pos;
        while ($pos < $len && (ctype_alnum($src[$pos]) || $src[$pos] === '_' || $src[$pos] === '-')) {
            $pos++;
        }

        return substr($src, $start, $pos - $start);
    }
}
