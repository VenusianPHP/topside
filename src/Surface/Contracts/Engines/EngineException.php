<?php

namespace Surface\Contracts\Engines;

use RuntimeException;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;

class EngineException extends RuntimeException
{
    /**
     * @param class-string $form
     * @param list<class-string> $gives
     */
    public static function formNotGiven(string $form, array $gives): self
    {
        return new self("This frame is not given as {$form}. It gives: ".(implode(', ', $gives) ?: 'nothing').'.');
    }

    /**
     * @param list<class-string> $lends
     */
    public static function notLent(string $form, array $lends): self
    {
        return new self("This surface does not lend its place as {$form}. It lends: ".(implode(', ', $lends) ?: 'nothing').'.');
    }

    public static function notMiddleware(string $name): self
    {
        return new self("'{$name}' is neither a drawing middleware alias nor a class that implements DrawingMiddleware.");
    }

    /**
     * @param list<class-string> $takes
     * @param list<class-string> $reach
     */
    public static function cannotWork(string $name, array $takes, array $reach): self
    {
        return new self("Drawing middleware '{$name}' can never work here. It takes: ".(implode(', ', $takes) ?: 'nothing').'. What can reach it: '.(implode(', ', $reach) ?: 'nothing').'.');
    }

    public static function nextCalledTwice(string $name): self
    {
        return new self("Drawing middleware '{$name}' called \$next a second time. The lists are drawn once.");
    }

    /**
     * @param list<class-string> $gives
     * @param list<class-string> $accepts
     */
    public static function notAccepted(array $gives, array $accepts): self
    {
        return new self('The frame is in no form that was accepted, so it is dropped. It gives: '.(implode(', ', $gives) ?: 'nothing').'. Accepted: '.implode(', ', $accepts).'.');
    }

    /** @param list<class-string> $accepts */
    public static function formatsWithoutMemory(array $accepts): self
    {
        return new self('A request names formats only when it accepts '.PixelMemory::class.'; it accepts: '.(implode(', ', $accepts) ?: 'any form').'.');
    }

    public static function notPixelMemory(object $given): self
    {
        return new self('Asked for '.PixelMemory::class.', the frame gave '.$given::class.'.');
    }

    /** @param list<FormatSpec> $formats */
    public static function formatNotAccepted(FormatSpec $format, array $formats): self
    {
        return new self("The frame's memory is in {$format->describe()}, so it is dropped. Asked for: ".implode('; ', array_map(static fn (FormatSpec $wanted): string => $wanted->describe(), $formats)).'.');
    }

    /** @param list<string> $registered */
    public static function noEngineNamed(array $registered): self
    {
        return new self('No engine is named in engines.default. Registered: '.(implode(', ', $registered) ?: 'none').'.');
    }
}