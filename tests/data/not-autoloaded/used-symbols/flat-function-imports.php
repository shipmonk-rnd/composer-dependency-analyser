<?php
namespace My\App;

use function strlen as First, trim as Second, substr;
use function PHPUnit\Framework\{assertTrue, assertFalse};
use PHPUnit\Framework\{function assertSame, Exception as MixedClass};
use DateTimeImmutable, stdClass as After;

First('');
Second('');
substr('', 0);
assertTrue(true);
assertFalse(false);
assertSame('', '');
new MixedClass();
new DateTimeImmutable();
new After();
