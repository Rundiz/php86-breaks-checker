<?php

// This file lives inside ignored_dir and should be skipped when --ignore matches.
$x = mb_ereg('foo', 'bar');
define('IGNORED_CONST', 1, true);
