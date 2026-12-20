<?php
// Synthetic test transport aliases only. No operator binding or backend implementation.
$fixtures = json_decode(file_get_contents(__DIR__.'/fixtures/private-hook-types.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($fixtures as $target => $fixture) {
    if (class_exists($target, false) || interface_exists($target, false)) {
        if ((new ReflectionClass($target))->getName() !== (new ReflectionClass($fixture))->getName()) throw new RuntimeException('Synthetic hook collision');
    } elseif (! class_alias($fixture, $target)) {
        throw new RuntimeException('Synthetic hook unavailable');
    }
}
return $fixtures;
