<?php

use Surface\Painting\PaintingServiceProvider;
use Surface\Painting\Shading\ShaderCompiling;
use Surface\Contracts\Painting\Shading\Shader;
use Surface\Painting\Shading\ShaderSetRepository;
use Surface\Contracts\Painting\Shading\ShaderSet;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Surface\Painting\Shading\ShaderCompilerManager;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\ShaderSource;
use Surface\Contracts\Painting\Shading\ShaderConversion;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestShaderCompiler;
use Venusian\Topside\Tests\Fixtures\Painting\Shading\TestNamedShaderCompiler;

/*
 * Each test does what an application does: a package registers its shader set and its compiler, config
 * names the compilers, and a painter asks for a shader's stage in the language it reads. The languages
 * are made-up names, since topside knows none.
 */

/**
 * Adds each compiler as a package does, and names them in config in that order.
 *
 * @param array<string, TestShaderCompiler> $drivers
 */
function compilers(array $drivers): void
{
    $app = test()->app;
    (new PaintingServiceProvider($app))->register();
    $app['config']['painting.compilers'] = array_keys($drivers);

    foreach ($drivers as $name => $driver) {
        $app->get(ShaderCompilerManager::class)->extend($name, fn () => $driver);
    }
}

/**
 * A shader as an owner ships it: both stages in the portable language, and its fragment stage written
 * by hand for one other.
 */
function shippedShader(): Shader
{
    return new Shader(
        'fill',
        ShaderRole::SOLID,
        [
            new ShaderSource('portable', ShaderStage::VERTEX, 'v'),
            new ShaderSource('portable', ShaderStage::FRAGMENT, 'f'),
        ],
        [new ShaderSource('handmade', ShaderStage::FRAGMENT, 'by hand')],
    );
}

it('keeps the sets packages register, by name, and answers a role with the set\'s shader for it', function () {
    (new PaintingServiceProvider(test()->app))->register();
    $sets = test()->app->get(ShaderSetRepository::class);
    $shader = shippedShader();
    $sets->register(new ShaderSet('widgets', $shader, new Shader('glow')));

    expect($sets->registered('widgets'))->toBeTrue()
        ->and($sets->registered('other'))->toBeFalse()
        ->and($sets->set('other'))->toBeNull()
        ->and($sets->set('widgets')->names())->toBe(['fill', 'glow'])
        ->and($sets->set('widgets')->filling(ShaderRole::SOLID))->toBe($shader)
        ->and($sets->set('widgets')->filling(ShaderRole::IMAGE))->toBeNull()
        ->and($sets->set('widgets')->shader('glow')->role)->toBeNull();
});

it('answers the source written by hand for a language in place of a compiled one', function () {
    $compiler = new TestShaderCompiler(new ShaderConversion('portable', 'handmade'));
    compilers(['one' => $compiler]);
    $shader = shippedShader();

    expect(ShaderCompiling::source($shader, 'handmade', ShaderStage::FRAGMENT)->code)->toBe('by hand')
        ->and(ShaderCompiling::source($shader, 'handmade', ShaderStage::VERTEX)->code)->toBe('handmade(v)')
        ->and($compiler->compiled)->toHaveCount(1);
});

it('answers the portable source as it is to a painter that reads its language', function () {
    compilers([]);
    $shader = shippedShader();

    expect(ShaderCompiling::source($shader, 'portable', ShaderStage::VERTEX))->toBe($shader->portable(ShaderStage::VERTEX))
        ->and(ShaderCompiling::reaches('portable', 'portable'))->toBeTrue();
});

it('compiles through a chain of drivers, once for each language', function () {
    $first = new TestShaderCompiler(new ShaderConversion('portable', 'binary'));
    $second = new TestShaderCompiler(new ShaderConversion('binary', 'native'), new ShaderConversion('binary', 'other'));
    compilers(['first' => $first, 'second' => $second]);
    $shader = shippedShader();

    $native = ShaderCompiling::source($shader, 'native', ShaderStage::VERTEX);

    expect($native->language)->toBe('native')
        ->and($native->code)->toBe('native(binary(v))')
        ->and($native->stage)->toBe(ShaderStage::VERTEX)
        ->and(ShaderCompiling::source($shader, 'native', ShaderStage::VERTEX))->toBe($native)
        ->and($first->compiled)->toHaveCount(1)
        ->and($second->compiled)->toHaveCount(1)
        ->and(ShaderCompiling::reaches('portable', 'other'))->toBeTrue();
});

it('prefers one driver that compiles in one go to a chain, and the driver named first among equals', function () {
    $chain = new TestShaderCompiler(new ShaderConversion('portable', 'binary'), new ShaderConversion('binary', 'native'));
    $direct = new TestShaderCompiler(new ShaderConversion('portable', 'native'));
    $later = new TestShaderCompiler(new ShaderConversion('portable', 'native'));
    compilers(['chain' => $chain, 'direct' => $direct, 'later' => $later]);

    ShaderCompiling::source(shippedShader(), 'native', ShaderStage::VERTEX);

    expect($direct->compiled)->toHaveCount(1)
        ->and($chain->compiled)->toBeEmpty()
        ->and($later->compiled)->toBeEmpty();
});

it('answers null and logs when no named driver reaches the language', function () {
    compilers(['one' => new TestShaderCompiler(new ShaderConversion('portable', 'binary'))]);

    expect(ShaderCompiling::source(shippedShader(), 'native', ShaderStage::VERTEX))->toBeNull()
        ->and(ShaderCompiling::reaches('portable', 'native'))->toBeFalse()
        ->and(test()->app->make('log')->logged('A shader in [portable] cannot be had in [native]'))->toBeTrue()
        ->and(test()->app->make('log')->warnings)->toHaveCount(1);
});

it('answers null and logs what the compiler said when it refuses a source', function () {
    $compiler = new TestShaderCompiler(new ShaderConversion('portable', 'native'));
    $compiler->refuses = ['native'];
    compilers(['strict' => $compiler]);

    expect(ShaderCompiling::source(shippedShader(), 'native', ShaderStage::FRAGMENT))->toBeNull()
        ->and(test()->app->make('log')->logged('Shader compiler [strict] refused a fragment source from [portable] to [native]: line 1: no native for you'))->toBeTrue();
});

it('logs a compiler config names that no package added, and a shader with no source for a stage', function () {
    compilers([]);
    test()->app['config']['painting.compilers'] = ['missing'];

    expect(ShaderCompiling::reaches('portable', 'native'))->toBeFalse()
        ->and(test()->app->make('log')->logged('Shader compiler [missing] is named in config.painting.compilers, and no package added a driver of that name.'))->toBeTrue()
        ->and(ShaderCompiling::source(new Shader('empty'), 'native', ShaderStage::VERTEX))->toBeNull()
        ->and(test()->app->make('log')->logged('Shader [empty] has no vertex source for [native]'))->toBeTrue();
});

it('lets every driver that was used go when compiling is closed', function () {
    $used = new TestShaderCompiler(new ShaderConversion('portable', 'native'));
    compilers(['used' => $used]);
    ShaderCompiling::source(shippedShader(), 'native', ShaderStage::VERTEX);

    ShaderCompiling::close();

    expect($used->released)->toBeTrue();
});

it('compiles nothing on the second boot that the first compiled, until the compiler changes', function () {
    $folder = sys_get_temp_dir().'/shader-cache-'.bin2hex(random_bytes(6)).'/kept';
    $boot = function (string $build) use ($folder): array {
        $first = new TestNamedShaderCompiler(new ShaderConversion('portable', 'middle'));
        $second = new TestNamedShaderCompiler(new ShaderConversion('middle', 'native'));
        $second->build = $build;
        compilers(['first' => $first, 'second' => $second]);
        test()->app['config']['painting.shader-cache'] = $folder;
        $source = ShaderCompiling::source(shippedShader(), 'native', ShaderStage::FRAGMENT);
        ShaderCompiling::close();

        return [$source, count($first->compiled) + count($second->compiled)];
    };

    [$compiled, $first_boot] = $boot('1.0');
    [$kept, $second_boot] = $boot('1.0');
    [, $after_upgrade] = $boot('1.1');

    expect($first_boot)->toBe(2)
        ->and($second_boot)->toBe(0)
        ->and($kept)->toEqual($compiled)
        ->and($kept->code)->toBe('native(middle(f))')
        ->and($after_upgrade)->toBe(2)
        ->and(test()->app->make('log')->warnings)->toBe([]);

    array_map(unlink(...), glob("{$folder}/*"));
    rmdir($folder);
    rmdir(dirname($folder));
});

it('goes on compiling, and logs it once, when the folder cannot be written', function () {
    compilers(['named' => new TestNamedShaderCompiler(new ShaderConversion('portable', 'native'))]);
    test()->app['config']['painting.shader-cache'] = __FILE__;
    $shader = shippedShader();

    expect(ShaderCompiling::source($shader, 'native', ShaderStage::VERTEX)?->code)->toBe('native(v)')
        ->and(ShaderCompiling::source($shader, 'native', ShaderStage::FRAGMENT)?->code)->toBe('native(f)')
        ->and(test()->app->make('log')->warnings)->toHaveCount(1);
});
