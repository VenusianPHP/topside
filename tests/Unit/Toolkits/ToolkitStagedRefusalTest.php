<?php

use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Venusian\Topside\Tests\Fixtures\Toolkits\TestToolkitBridge;
use Venusian\Topside\Tests\Fixtures\Windowing\TestWindowBridge;

it('refuses and logs when attaching a Kit to a STAGED window', function () {
    $windowBridge = new TestWindowBridge(test()->app);
    $windowBridge->bringOnline();

    $staged = $windowBridge->window('canvas')->stage();
    $toolkitBridge = new TestToolkitBridge(test()->app);

    expect($staged->status())->toBe(ProvisioningStatus::STAGED)
        ->and($staged->nativeWindow())->toBeNull()
        ->and($toolkitBridge->kit($staged))->toBeNull()
        ->and(test()->app->make('log')->warnings)->toHaveCount(1);

    $staged->close();
});
