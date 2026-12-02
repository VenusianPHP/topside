<?php

declare(strict_types=1);

use Surface\Contracts\Targets\Dither;

describe('Dither', function (): void {
    it('has three cases, spelled as the config spells them', function (): void {
        expect(array_column(Dither::cases(), 'value', 'name'))
            ->toBe(['NONE' => 'none', 'ORDERED' => 'ordered', 'DIFFUSED' => 'diffused']);
    });

    it('is ordered where the application sets none', function (): void {
        expect(Dither::from(config('targets.dither')))->toBe(Dither::ORDERED)
            ->and(config('targets.muxer'))->toBe('auto');
    });
});
