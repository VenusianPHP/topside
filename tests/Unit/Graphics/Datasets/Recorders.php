<?php

declare(strict_types=1);

/*
| The drivers every recorder test runs against, by the name the manager knows them under. The same
| tests run for each; a driver whose extension is not loaded has its runs skipped by recorder().
*/
dataset('recorders', ['php', 'c']);

/*
| The recorders that check what each instruction is given. The php driver trusts its caller, so the tests of those
| refusals run for the native one alone.
*/
dataset('native recorder', ['c']);
