<?php

namespace {
    UnknownClass::class;
    UnknownClass::method();
    UnknownClass::CONSTANT;
    new PDO();
    Vendor\GlobalClass::class;

    use Vendor\Imported as Alias;

    Alias::class;
}

namespace App {
    UnknownClass::class;
    new PDO();
    Vendor\GlobalClass::class;
    Alias::class;
}

namespace /* comment */ {
    UnknownClass::class;
    new PDO();
    Vendor\GlobalClass::class;
    Alias::class;
}
