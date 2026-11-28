<?php

it('runs on PHP 8.4', function () {
    expect(PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION)->toBe('8.4');
});
