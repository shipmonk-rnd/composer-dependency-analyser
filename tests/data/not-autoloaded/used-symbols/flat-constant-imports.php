<?php
namespace My\App;

use const PHP_INT_SIZE as First, PHP_INT_MAX as Second, PHP_EOL;
use const My\Symbols\{FIRST as GroupFirst, SECOND as GroupSecond};
use My\Symbols\{const MIXED as Mixed, SomeClass as MixedClass};
use DateTimeImmutable as After;

$first = First;
$second = Second;
$third = PHP_EOL;
$groupFirst = GroupFirst;
$groupSecond = GroupSecond;
$mixed = Mixed;
new MixedClass();
new After();
