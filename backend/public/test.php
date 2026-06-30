<?php

header("Content-Type: text/plain");

echo "PHP Version: ".PHP_VERSION.PHP_EOL;
echo "File: ".__FILE__.PHP_EOL;
echo "SAPI: ".php_sapi_name().PHP_EOL;
echo "GD Loaded: ";
var_dump(extension_loaded('gd'));

echo "Function imagecreatefromwebp: ";
var_dump(function_exists('imagecreatefromwebp'));

echo "Extensions:".PHP_EOL;
print_r(get_loaded_extensions());