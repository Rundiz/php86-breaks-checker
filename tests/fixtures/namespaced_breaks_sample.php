<?php

// Deliberate PHP 8.6 built-in namespaced symbol conflicts for testing.

namespace Time {
    class Duration
    {
    }
}

namespace Uri\WhatWg {
    function url_percent_encode(string $input): string
    {
        return $input;
    }
}
