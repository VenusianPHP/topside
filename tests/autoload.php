<?php

/*
 * The autoloader topside's tests, their child scripts, their painting threads and their worker
 * processes all start from: the Composer autoloader the suite runs on, with the fixtures' namespace
 * added. Topside keeps no vendor folder of its own, so the suite runs on an application's install,
 * and that install's vendor folder is passed on in TOPSIDE_TEST_VENDOR to whatever the suite starts.
 */

use Composer\Autoload\ClassLoader;

$registered = class_exists(ClassLoader::class, false) ? array_key_first(ClassLoader::getRegisteredLoaders()) : null;
$vendor = getenv('TOPSIDE_TEST_VENDOR') ?: ($registered ?? dirname(__DIR__).'/vendor');
putenv("TOPSIDE_TEST_VENDOR={$vendor}");

$loader = require $vendor.'/autoload.php';
$loader->addPsr4('Venusian\\Topside\\Tests\\', __DIR__.'/');

return $loader;
